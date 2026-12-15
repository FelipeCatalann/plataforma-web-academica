<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Services\AgenteAsignacionIAService;
use App\Services\AsignacionDocenteService;
use App\Services\ExtractorExcelDocenteService;
use App\Services\TemporadaEscolarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class AsignacionDocenteIAController extends Controller
{
    private const SESSION_KEY_EXCEL = 'asignacion_ia_excel_contexto';

    public function descargarPlantilla(
        Request $request,
        ExtractorExcelDocenteService $extractor,
        TemporadaEscolarService $temporadas
    ): Response {
        $anio = $request->filled('anio') ? (int) $request->input('anio') : $temporadas->anioActivo();
        $cursos = Curso::with('asignaturas')
            ->where('anioEscolar', $anio)
            ->orderBy('nivel')
            ->orderBy('letra')
            ->get();

        $binario = $extractor->generarPlantillaXlsx($cursos);

        return response($binario, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"Plantilla_Carga_Docente_SAPE_{$anio}.xlsx\"",
            'Cache-Control' => 'no-store',
        ]);
    }

    public function analizarExcel(Request $request, AgenteAsignacionIAService $agente): JsonResponse
    {
        set_time_limit(180);

        $request->validate(
            [
                'archivo_excel' => ['required', 'file', 'mimes:xlsx,xls', 'max:5120'],
                'nota_contexto' => ['nullable', 'string', 'max:600'],
                'anio_escolar' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            ],
            [
                'archivo_excel.required' => 'Selecciona un archivo Excel de profesores (.xlsx o .xls).',
                'archivo_excel.mimes' => 'Solo se admiten archivos Excel en formato .xlsx o .xls.',
                'archivo_excel.max' => 'El archivo Excel no debe superar los 5 MB.',
            ]
        );

        $anioEscolar = $request->filled('anio_escolar') ? (int) $request->input('anio_escolar') : null;
        $resultado = $agente->analizarExcel(
            $request->user(),
            $request->file('archivo_excel'),
            $request->input('nota_contexto'),
            $anioEscolar
        );

        $request->session()->put(self::SESSION_KEY_EXCEL, [
            'contexto' => $resultado['contexto_sesion'],
            'anio_escolar' => $anioEscolar,
            'expira' => now()->addMinutes(15)->timestamp,
        ]);

        return response()
            ->json($resultado['propuesta'])
            ->header('Cache-Control', 'no-store');
    }

    public function analizar(Request $request, AgenteAsignacionIAService $agente): JsonResponse
    {
        set_time_limit(150);

        $validado = $request->validate(
            [
                'instrucciones' => ['required', 'string', 'min:4', 'max:12000'],
                'propuesta_actual' => ['nullable', 'array'],
                'reanalizar_excel' => ['nullable', 'boolean'],
                'anio_escolar' => ['nullable', 'integer', 'min:2020', 'max:2100'],
                'docente_nuevo' => ['sometimes', 'array:nombre,primer_apellido'],
                'docente_nuevo.nombre' => ['required_with:docente_nuevo', 'string', 'max:80'],
                'docente_nuevo.primer_apellido' => ['required_with:docente_nuevo', 'string', 'max:80'],
            ],
            [
                'instrucciones.required' => 'Escribe o pega las instrucciones de asignación docente.',
                'instrucciones.min' => 'Ingresa al menos una instrucción breve para analizar.',
                'docente_nuevo.nombre.required_with' => 'Escribe el nombre del docente.',
                'docente_nuevo.primer_apellido.required_with' => 'Escribe el primer apellido del docente.',
            ]
        );

        $contextoExcel = null;
        if (! empty($validado['reanalizar_excel'])) {
            $guardado = $request->session()->get(self::SESSION_KEY_EXCEL);
            if (! is_array($guardado) || ($guardado['expira'] ?? 0) <= now()->timestamp) {
                throw ValidationException::withMessages([
                    'archivo_excel' => 'La sesión temporal del Excel expiró. Vuelve a subir el archivo para re-analizarlo.',
                ]);
            }
            $contextoExcel = $guardado['contexto'] ?? null;
        }

        $instrucciones = (string) $validado['instrucciones'];
        $marcadoresPlantilla = $agente->detectarMarcadoresPlantilla($instrucciones);
        if ($marcadoresPlantilla !== []) {
            throw ValidationException::withMessages([
                'instrucciones' => 'Reemplaza los textos de ejemplo entre corchetes ('.implode(', ', $marcadoresPlantilla).') por nombres reales antes de analizar.',
            ]);
        }

        $propuestaActual = $validado['propuesta_actual'] ?? null;
        $solicitaIdentidad = empty($validado['reanalizar_excel'])
            && $propuestaActual === null
            && $agente->requiereIdentidadDocente($instrucciones);
        $identidad = $solicitaIdentidad ? ($validado['docente_nuevo'] ?? null) : null;
        if ($solicitaIdentidad && empty($identidad)) {
            return response()->json([
                'codigo' => 'IDENTIDAD_DOCENTE_REQUERIDA',
                'message' => '¿Cuál es el nombre y primer apellido del docente que quieres crear?',
            ], 422)->header('Cache-Control', 'no-store');
        }

        $anioEscolar = isset($validado['anio_escolar']) ? (int) $validado['anio_escolar'] : null;
        $propuesta = $agente->analizarTexto(
            $request->user(),
            $instrucciones,
            $propuestaActual,
            $contextoExcel,
            $anioEscolar,
            $identidad,
        );

        return response()
            ->json($propuesta)
            ->header('Cache-Control', 'no-store');
    }

    public function confirmar(Request $request, AsignacionDocenteService $servicio): JsonResponse
    {
        $validado = $request->validate([
            'docentes_nuevos' => ['nullable', 'array', 'max:200'],
            'docentes_nuevos.*.temp_id' => ['required', 'string', 'max:60'],
            'docentes_nuevos.*.nombre' => ['required', 'string', 'max:80'],
            'docentes_nuevos.*.primer_apellido' => ['required', 'string', 'max:80'],
            'docentes_nuevos.*.segundo_apellido' => ['nullable', 'string', 'max:80'],
            'docentes_nuevos.*.email' => ['nullable', 'email', 'max:255'],
            'docentes_nuevos.*.origen_email' => ['nullable', 'string', 'in:excel,autogenerado,manual'],
            'docentes_nuevos.*.rol_inicial' => ['required', 'string', 'in:Profesor Jefe,Profesor de Asignatura'],
            'asignaciones' => ['nullable', 'array', 'max:500'],
            'asignaciones.*.profesor_ref' => ['required', 'string', 'max:64'],
            'asignaciones.*.curso_id' => ['required', 'string', 'max:64'],
            'asignaciones.*.tipo_rol' => ['required', 'string', 'in:jefe,asignatura'],
            'asignaciones.*.asignatura_id' => ['nullable', 'string', 'max:64'],
            'metadatos_origen' => ['nullable', 'array'],
        ]);

        $resultado = $servicio->aplicarLoteConfirmado(
            $request->user(),
            $validado['docentes_nuevos'] ?? [],
            $validado['asignaciones'] ?? [],
            $validado['metadatos_origen'] ?? []
        );

        $request->session()->forget(self::SESSION_KEY_EXCEL);

        return response()
            ->json([
                'ok' => true,
                'resumen' => $resultado['resumen'],
                'credenciales_creadas' => $resultado['credenciales_creadas'],
            ])
            ->header('Cache-Control', 'no-store');
    }
}
