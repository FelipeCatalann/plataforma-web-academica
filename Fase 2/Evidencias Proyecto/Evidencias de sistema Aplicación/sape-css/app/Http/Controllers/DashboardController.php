<?php

namespace App\Http\Controllers;

use App\Models\Asignatura;
use App\Models\Curso;
use App\Models\User;
use App\Services\AsignacionDocenteService;
use App\Services\TemporadaEscolarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request, TemporadaEscolarService $temporadas)
    {
        $user = $request->user();

        // 1. Cargar profesores, cursos enriquecidos, catálogo disponible y asignaturas cuando el Administrador ingresa a /dashboard
        if ($user->hasRole('Administrador')) {
            $anioQuery = $request->filled('anio') && is_numeric($request->input('anio'))
                ? (int) $request->input('anio')
                : null;

            return Inertia::render('Director/Dashboard', $this->armarPropsDirector($temporadas, $anioQuery));
        }

        if ($user->hasRole('Profesor Jefe') || $user->hasRole('Profesor de Asignatura')) {
            return Inertia::render('Profesor/Dashboard');
        }

        return Inertia::render('Dashboard');
    }

    public function panelDirector(Request $request, TemporadaEscolarService $temporadas)
    {
        $anioQuery = $request->filled('anio') && is_numeric($request->input('anio'))
            ? (int) $request->input('anio')
            : null;

        return Inertia::render('Director/Dashboard', $this->armarPropsDirector($temporadas, $anioQuery));
    }

    /**
     * Construye todas las propiedades para el Panel de Dirección / Administración
     * estrictamente acotadas al año escolar seleccionado, más la comparativa interanual.
     */
    private function armarPropsDirector(TemporadaEscolarService $temporadas, ?int $anioQuery = null): array
    {
        $temporada = $temporadas->resolverTemporada($anioQuery);
        $anioSeleccionado = (int) $temporada['anio'];

        $cursosModel = Curso::with(['asignaturas', 'profesorJefe'])
            ->where('anioEscolar', $anioSeleccionado)
            ->orderBy('nivel')
            ->orderBy('letra')
            ->get();

        $cursoIds = $cursosModel->pluck('id')->all();

        // Conteo de matrículas por curso (solo del año seleccionado)
        $matriculasPorCurso = $cursoIds !== []
            ? DB::table('matriculas')
                ->whereIn('curso_id', $cursoIds)
                ->select('curso_id', DB::raw('COUNT(*) as total_estudiantes'))
                ->groupBy('curso_id')
                ->pluck('total_estudiantes', 'curso_id')
            : collect();

        // Conteo y promedio de calificaciones numéricas (> 0) por curso
        $statsCalificacionesPorCurso = $cursoIds !== []
            ? DB::table('calificaciones')
                ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
                ->whereIn('matriculas.curso_id', $cursoIds)
                ->select(
                    'matriculas.curso_id',
                    DB::raw('COUNT(calificaciones.id) as total_calificaciones'),
                    DB::raw('AVG(CASE WHEN calificaciones.valor > 0 THEN calificaciones.valor ELSE NULL END) as promedio_curso')
                )
                ->groupBy('matriculas.curso_id')
                ->get()
                ->keyBy('curso_id')
            : collect();

        // Promedios por estudiante y asignatura en cada curso (evita hidratar 26.000+ modelos Eloquent en memoria)
        $promediosPorEstudianteAsig = $cursoIds !== []
            ? DB::table('calificaciones')
                ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
                ->whereIn('matriculas.curso_id', $cursoIds)
                ->where('calificaciones.valor', '>', 0)
                ->select(
                    'matriculas.curso_id',
                    'matriculas.estudiante_id',
                    'calificaciones.asignatura_curso_id',
                    DB::raw('AVG(calificaciones.valor) as promedio_asignatura')
                )
                ->groupBy('matriculas.curso_id', 'matriculas.estudiante_id', 'calificaciones.asignatura_curso_id')
                ->get()
            : collect();

        $estudiantesResumenPorCurso = [];
        foreach ($promediosPorEstudianteAsig as $fila) {
            $cursoId = $fila->curso_id;
            $estId = $fila->estudiante_id;
            if (! isset($estudiantesResumenPorCurso[$cursoId][$estId])) {
                $estudiantesResumenPorCurso[$cursoId][$estId] = [
                    'id' => $estId,
                    'calificaciones' => [],
                ];
            }
            $estudiantesResumenPorCurso[$cursoId][$estId]['calificaciones'][] = [
                'asignatura_id' => $fila->asignatura_curso_id,
                'valor' => round((float) $fila->promedio_asignatura, 4),
            ];
        }
        foreach ($estudiantesResumenPorCurso as $cursoId => $mapaEstudiantes) {
            $estudiantesResumenPorCurso[$cursoId] = array_values($mapaEstudiantes);
        }

        // Vínculo exacto de archivos Excel por curso mediante tabla pivote (con respaldo para cargas heredadas)
        $importacionesPorCursoId = $cursoIds !== []
            ? DB::table('importacion_excel_curso')
                ->join('importacion_excels', 'importacion_excel_curso.importacion_excel_id', '=', 'importacion_excels.id')
                ->whereIn('importacion_excel_curso.curso_id', $cursoIds)
                ->where('importacion_excels.estadoImportacion', 'PROCESADA')
                ->orderByDesc('importacion_excels.finalizadaEn')
                ->orderByDesc('importacion_excels.created_at')
                ->get([
                    'importacion_excel_curso.curso_id',
                    'importacion_excels.id as importacion_id',
                    'importacion_excels.archivoOriginal',
                    'importacion_excels.finalizadaEn',
                    'importacion_excels.created_at',
                    'importacion_excels.filasProcesadas',
                ])
                ->groupBy('curso_id')
            : collect();

        $importacionesConPivote = DB::table('importacion_excel_curso')
            ->distinct()
            ->pluck('importacion_excel_id')
            ->map(static fn ($id) => (string) $id)
            ->flip();

        $importacionesProcesadas = DB::table('importacion_excels')
            ->where('estadoImportacion', 'PROCESADA')
            ->orderByDesc('finalizadaEn')
            ->orderByDesc('created_at')
            ->get(['id', 'archivoOriginal', 'finalizadaEn', 'created_at', 'filasProcesadas']);

        // Eventos de borrado de Excel registrados en bitácora para la temporada seleccionada
        $borradosPorCodigoCurso = [];
        $borradosTemporada = [];
        $registrosBorrado = DB::table('registro_bitacoras')
            ->leftJoin('users', 'registro_bitacoras.user_id', '=', 'users.id')
            ->where('registro_bitacoras.accion', 'ELIMINAR_EXCEL_CURSO')
            ->orderByDesc('registro_bitacoras.creadoEn')
            ->orderByDesc('registro_bitacoras.created_at')
            ->get([
                'registro_bitacoras.id',
                'registro_bitacoras.metadatos',
                'registro_bitacoras.creadoEn',
                'registro_bitacoras.created_at',
                'users.name as usuario_nombre',
            ]);

        foreach ($registrosBorrado as $regBorrado) {
            $meta = is_string($regBorrado->metadatos)
                ? json_decode($regBorrado->metadatos, true)
                : (is_array($regBorrado->metadatos) ? $regBorrado->metadatos : []);
            if (! is_array($meta) || (int) ($meta['anio_escolar'] ?? 0) !== $anioSeleccionado) {
                continue;
            }

            $codigoCursoBorrado = trim((string) ($meta['curso_codigo'] ?? ''));
            if ($codigoCursoBorrado === '' && isset($meta['nivel'], $meta['letra'])) {
                $codigoCursoBorrado = "{$meta['nivel']}° Medio ".strtoupper((string) $meta['letra']);
            }
            if ($codigoCursoBorrado === '') {
                continue;
            }

            $fechaCruda = $regBorrado->creadoEn ?? $regBorrado->created_at;
            $eventoBorrado = [
                'id' => (string) $regBorrado->id,
                'tipo' => 'borrado',
                'archivo' => (string) ($meta['archivo'] ?? 'Planilla Excel eliminada'),
                'fecha' => $this->formatearFechaIso($fechaCruda ? (string) $fechaCruda : null),
                'fecha_orden' => (string) ($fechaCruda ?? ''),
                'filas_procesadas' => (int) ($meta['calificaciones_borradas'] ?? 0),
                'estudiantes_afectados' => (int) ($meta['estudiantes_borrados'] ?? 0),
                'usuario' => $regBorrado->usuario_nombre ? (string) $regBorrado->usuario_nombre : null,
                'cursos' => [$codigoCursoBorrado],
                'es_ultima_algun_curso' => false,
            ];

            $borradosTemporada[] = $eventoBorrado;
            $borradosPorCodigoCurso[$codigoCursoBorrado][] = $eventoBorrado;
        }

        $cursosEnriquecidos = $cursosModel->map(function (Curso $curso) use (
            $matriculasPorCurso,
            $statsCalificacionesPorCurso,
            $importacionesPorCursoId,
            $importacionesConPivote,
            $importacionesProcesadas,
            $borradosPorCodigoCurso
        ) {
            $estudiantesCount = (int) ($matriculasPorCurso[$curso->id] ?? 0);
            $statCal = $statsCalificacionesPorCurso->get($curso->id);
            $calificacionesCount = (int) ($statCal->total_calificaciones ?? 0);
            $promedio = $statCal && $statCal->promedio_curso !== null
                ? round((float) $statCal->promedio_curso, 1)
                : null;

            $registrosHistorial = [];
            $filasPivote = $importacionesPorCursoId->get($curso->id, collect());
            foreach ($filasPivote as $fila) {
                $impId = (string) $fila->importacion_id;
                $fechaCruda = $fila->finalizadaEn ?? $fila->created_at;
                $registrosHistorial[$impId] = [
                    'id' => $impId,
                    'tipo' => 'subida',
                    'archivo' => (string) $fila->archivoOriginal,
                    'fecha' => $this->formatearFechaIso($fechaCruda ? (string) $fechaCruda : null),
                    'fecha_orden' => (string) ($fechaCruda ?? ''),
                    'filas_procesadas' => (int) ($fila->filasProcesadas ?? 0),
                    'estudiantes_afectados' => null,
                    'usuario' => null,
                ];
            }

            // Respaldo para importaciones heredadas sin registro en tabla pivote
            $patronAnio1 = strtoupper("{$curso->anioEscolar}_{$curso->nivel}M{$curso->letra}");
            $patronAnio2 = strtoupper("{$curso->anioEscolar}_{$curso->nivel}{$curso->letra}");
            $patron1 = strtoupper("_{$curso->nivel}M{$curso->letra}");
            $patron2 = strtoupper("_{$curso->nivel}{$curso->letra}");

            $coincidenciasHeredadas = $importacionesProcesadas->filter(function ($imp) use (
                $importacionesConPivote,
                $patronAnio1,
                $patronAnio2
            ) {
                if ($importacionesConPivote->has((string) $imp->id)) {
                    return false;
                }
                $nombre = strtoupper((string) $imp->archivoOriginal);

                return str_contains($nombre, $patronAnio1) || str_contains($nombre, $patronAnio2);
            });

            if ($registrosHistorial === [] && $coincidenciasHeredadas->isEmpty()) {
                $coincidenciasHeredadas = $importacionesProcesadas->filter(function ($imp) use (
                    $importacionesConPivote,
                    $patron1,
                    $patron2
                ) {
                    if ($importacionesConPivote->has((string) $imp->id)) {
                        return false;
                    }
                    $nombre = strtoupper((string) $imp->archivoOriginal);

                    return str_contains($nombre, $patron1) || str_contains($nombre, $patron2);
                });
            }

            foreach ($coincidenciasHeredadas as $imp) {
                $impId = (string) $imp->id;
                if (isset($registrosHistorial[$impId])) {
                    continue;
                }
                $fechaCruda = $imp->finalizadaEn ?? $imp->created_at;
                $registrosHistorial[$impId] = [
                    'id' => $impId,
                    'tipo' => 'subida',
                    'archivo' => (string) $imp->archivoOriginal,
                    'fecha' => $this->formatearFechaIso($fechaCruda ? (string) $fechaCruda : null),
                    'fecha_orden' => (string) ($fechaCruda ?? ''),
                    'filas_procesadas' => (int) ($imp->filasProcesadas ?? 0),
                    'estudiantes_afectados' => null,
                    'usuario' => null,
                ];
            }

            $subidasCurso = array_values($registrosHistorial);
            usort($subidasCurso, static fn (array $a, array $b) => strcmp($b['fecha_orden'], $a['fecha_orden']));
            $importacionReciente = $subidasCurso[0] ?? null;

            $codigoCursoActual = "{$curso->nivel}° Medio ".strtoupper((string) $curso->letra);
            $eventosCurso = array_merge($subidasCurso, $borradosPorCodigoCurso[$codigoCursoActual] ?? []);
            usort($eventosCurso, static fn (array $a, array $b) => strcmp((string) ($b['fecha_orden'] ?? ''), (string) ($a['fecha_orden'] ?? '')));

            $historialCurso = array_map(static fn (array $item) => [
                'id' => $item['id'],
                'tipo' => $item['tipo'] ?? 'subida',
                'archivo' => $item['archivo'],
                'fecha' => $item['fecha'],
                'filas_procesadas' => (int) ($item['filas_procesadas'] ?? 0),
                'estudiantes_afectados' => $item['estudiantes_afectados'] ?? null,
                'usuario' => $item['usuario'] ?? null,
            ], $eventosCurso);

            $curso->setAttribute('estudiantes_count', $estudiantesCount);
            $curso->setAttribute('calificaciones_count', $calificacionesCount);
            $curso->setAttribute('promedio_curso', $promedio);
            $curso->setAttribute('profesor_jefe_nombre', $curso->profesorJefe?->name);
            $curso->setAttribute('profesor_jefe_email', $curso->profesorJefe?->email);
            $curso->setAttribute('archivo_excel', $importacionReciente['archivo'] ?? null);
            $curso->setAttribute(
                'fecha_importacion',
                $importacionReciente['fecha'] ?? $this->formatearFechaIso($curso->updated_at?->toDateTimeString())
            );
            $curso->setAttribute('historial_importaciones', $historialCurso);

            return $curso;
        })
            // Solo considerar cursos que realmente tienen datos cargados como "subidos"
            ->filter(fn ($c) => $c->estudiantes_count > 0 || $c->calificaciones_count > 0)
            ->values();

        // Historial consolidado de subidas y borrados del año seleccionado (ordenado de más reciente a más antiguo)
        $historialConsolidadoMapa = [];
        foreach ($cursosEnriquecidos as $cursoItem) {
            $codigoCurso = "{$cursoItem->nivel}° Medio ".strtoupper((string) $cursoItem->letra);
            $listaHistorial = is_array($cursoItem->historial_importaciones) ? $cursoItem->historial_importaciones : [];
            $marcoUltimaSubida = false;
            foreach ($listaHistorial as $reg) {
                if (($reg['tipo'] ?? 'subida') !== 'subida') {
                    continue;
                }
                $impId = (string) $reg['id'];
                if (! isset($historialConsolidadoMapa[$impId])) {
                    $historialConsolidadoMapa[$impId] = [
                        'id' => $impId,
                        'tipo' => 'subida',
                        'archivo' => $reg['archivo'],
                        'fecha' => $reg['fecha'],
                        'filas_procesadas' => (int) ($reg['filas_procesadas'] ?? 0),
                        'estudiantes_afectados' => null,
                        'usuario' => null,
                        'cursos' => [],
                        'es_ultima_algun_curso' => false,
                    ];
                }
                if (! in_array($codigoCurso, $historialConsolidadoMapa[$impId]['cursos'], true)) {
                    $historialConsolidadoMapa[$impId]['cursos'][] = $codigoCurso;
                }
                if (! $marcoUltimaSubida) {
                    $historialConsolidadoMapa[$impId]['es_ultima_algun_curso'] = true;
                    $marcoUltimaSubida = true;
                }
            }
        }
        foreach ($borradosTemporada as $eventoBorrado) {
            $historialConsolidadoMapa['borrado:'.$eventoBorrado['id']] = [
                'id' => $eventoBorrado['id'],
                'tipo' => 'borrado',
                'archivo' => $eventoBorrado['archivo'],
                'fecha' => $eventoBorrado['fecha'],
                'filas_procesadas' => $eventoBorrado['filas_procesadas'],
                'estudiantes_afectados' => $eventoBorrado['estudiantes_afectados'],
                'usuario' => $eventoBorrado['usuario'],
                'cursos' => $eventoBorrado['cursos'],
                'es_ultima_algun_curso' => false,
            ];
        }
        $historialImportaciones = array_values($historialConsolidadoMapa);
        usort($historialImportaciones, static fn (array $a, array $b) => strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? '')));

        // Catálogo oficial de los 12 cursos de Enseñanza Media (1° a 4° Medio, letras A, B, C) para el año seleccionado
        $catalogoCursos = [];
        $niveles = ['1', '2', '3', '4'];
        $letras = ['A', 'B', 'C'];

        foreach ($niveles as $nivel) {
            foreach ($letras as $letra) {
                $cursoSubido = $cursosEnriquecidos->first(
                    fn ($c) => (int) $c->anioEscolar === $anioSeleccionado
                        && (string) $c->nivel === $nivel && strtoupper((string) $c->letra) === $letra
                );

                $catalogoCursos[] = [
                    'codigo' => "{$nivel}° Medio {$letra}",
                    'nivel' => $nivel,
                    'letra' => $letra,
                    'subido' => $cursoSubido !== null,
                    'curso_id' => $cursoSubido?->id,
                    'anioEscolar' => $cursoSubido?->anioEscolar ?? $anioSeleccionado,
                    'estudiantes_count' => $cursoSubido?->estudiantes_count ?? 0,
                    'calificaciones_count' => $cursoSubido?->calificaciones_count ?? 0,
                    'asignaturas_count' => $cursoSubido ? $cursoSubido->asignaturas->count() : 0,
                    'promedio_curso' => $cursoSubido?->promedio_curso,
                    'profesor_jefe_nombre' => $cursoSubido?->profesor_jefe_nombre,
                    'profesor_jefe_email' => $cursoSubido?->profesor_jefe_email,
                    'archivo_excel' => $cursoSubido?->archivo_excel,
                    'fecha_importacion' => $cursoSubido?->fecha_importacion,
                    'historial_importaciones' => $cursoSubido?->historial_importaciones ?? [],
                    'estudiantes' => $cursoSubido ? ($estudiantesResumenPorCurso[$cursoSubido->id] ?? []) : [],
                ];
            }
        }

        // Si hubiera algún curso extra fuera de A/B/C subido en el año seleccionado, también lo agregamos
        foreach ($cursosEnriquecidos as $cursoExtra) {
            $existeEnCatalogo = collect($catalogoCursos)->contains(
                fn ($item) => $item['curso_id'] === $cursoExtra->id
            );
            if (! $existeEnCatalogo) {
                $catalogoCursos[] = [
                    'codigo' => "{$cursoExtra->nivel}° Medio {$cursoExtra->letra} ({$cursoExtra->anioEscolar})",
                    'nivel' => (string) $cursoExtra->nivel,
                    'letra' => strtoupper((string) $cursoExtra->letra),
                    'subido' => true,
                    'curso_id' => $cursoExtra->id,
                    'anioEscolar' => $cursoExtra->anioEscolar ?? $anioSeleccionado,
                    'estudiantes_count' => $cursoExtra->estudiantes_count,
                    'calificaciones_count' => $cursoExtra->calificaciones_count,
                    'asignaturas_count' => $cursoExtra->asignaturas->count(),
                    'promedio_curso' => $cursoExtra->promedio_curso,
                    'profesor_jefe_nombre' => $cursoExtra->profesor_jefe_nombre,
                    'profesor_jefe_email' => $cursoExtra->profesor_jefe_email,
                    'archivo_excel' => $cursoExtra->archivo_excel,
                    'fecha_importacion' => $cursoExtra->fecha_importacion,
                    'historial_importaciones' => $cursoExtra->historial_importaciones ?? [],
                    'estudiantes' => $estudiantesResumenPorCurso[$cursoExtra->id] ?? [],
                ];
            }
        }

        return [
            'profesores' => $this->obtenerProfesores(),
            'cursos' => $cursosEnriquecidos,
            'catalogoCursos' => $catalogoCursos,
            'historialImportaciones' => $historialImportaciones,
            'asignaturas' => Asignatura::all(),
            'temporadaActual' => [
                'anio' => $anioSeleccionado,
                'anio_activo' => (int) $temporada['anio_activo'],
                'estado' => (string) $temporada['estado'],
                'es_actual' => (bool) $temporada['es_actual'],
                'es_cerrado' => (bool) $temporada['es_cerrado'],
                'es_historico' => (bool) $temporada['es_historico'],
            ],
            'aniosDisponibles' => $temporada['anios_disponibles'],
            'comparativaAnual' => $this->construirComparativaAnual($temporada['anios_disponibles']),
            'rangoAniosPermitidos' => $temporadas->rangoAniosPermitidos(),
        ];
    }

    /**
     * Calcula la serie agregada interanual (matrícula, promedio institucional y riesgo Decreto 67 por año).
     *
     * @param  list<array<string, mixed>>  $aniosDisponibles
     * @return list<array<string, mixed>>
     */
    private function construirComparativaAnual(array $aniosDisponibles): array
    {
        if ($aniosDisponibles === []) {
            return [];
        }

        $aniosOrdenados = collect($aniosDisponibles)
            ->sortBy('anio')
            ->values();

        $aniosLista = $aniosOrdenados->pluck('anio')->all();

        $totalesPorAnio = DB::table('calificaciones')
            ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
            ->join('cursos', 'matriculas.curso_id', '=', 'cursos.id')
            ->whereIn('cursos.anioEscolar', $aniosLista)
            ->where('calificaciones.valor', '>', 0)
            ->select(
                'cursos.anioEscolar as anio',
                DB::raw('COUNT(calificaciones.id) as total_calificaciones'),
                DB::raw('AVG(calificaciones.valor) as promedio_general')
            )
            ->groupBy('cursos.anioEscolar')
            ->get()
            ->keyBy(static fn ($r) => (int) $r->anio);

        // Promedio por estudiante y asignatura en cada año para aplicar regla Decreto 67 de repitencia
        $promediosEstAsig = DB::table('calificaciones')
            ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
            ->join('cursos', 'matriculas.curso_id', '=', 'cursos.id')
            ->whereIn('cursos.anioEscolar', $aniosLista)
            ->where('calificaciones.valor', '>', 0)
            ->select(
                'cursos.anioEscolar as anio',
                'matriculas.id as matricula_id',
                'calificaciones.asignatura_curso_id',
                DB::raw('AVG(calificaciones.valor) as prom_asig')
            )
            ->groupBy('cursos.anioEscolar', 'matriculas.id', 'calificaciones.asignatura_curso_id')
            ->get();

        $agrupadoEst = [];
        foreach ($promediosEstAsig as $fila) {
            $a = (int) $fila->anio;
            $m = (string) $fila->matricula_id;
            $agrupadoEst[$a][$m][] = (float) $fila->prom_asig;
        }

        $riesgoPorAnio = [];
        foreach ($agrupadoEst as $anio => $matriculas) {
            $enRiesgo = 0;
            foreach ($matriculas as $promediosAsigs) {
                $countAsig = count($promediosAsigs);
                if ($countAsig === 0) {
                    continue;
                }
                $rojas = count(array_filter($promediosAsigs, static fn (float $p) => $p < 4.0));
                $promFinal = round(array_sum($promediosAsigs) / $countAsig, 1);

                if (
                    $rojas >= 3
                    || ($rojas === 2 && $promFinal < 5.0)
                    || ($rojas === 1 && $promFinal < 4.5)
                    || $promFinal < 4.0
                ) {
                    $enRiesgo++;
                }
            }
            $riesgoPorAnio[$anio] = $enRiesgo;
        }

        return $aniosOrdenados->map(static function (array $item) use ($totalesPorAnio, $riesgoPorAnio): array {
            $anio = (int) $item['anio'];
            $tot = $totalesPorAnio->get($anio);
            $estCount = (int) ($item['estudiantes_count'] ?? 0);
            $riesgo = (int) ($riesgoPorAnio[$anio] ?? 0);

            return [
                'anio' => $anio,
                'etiqueta' => (string) $anio,
                'estado' => (string) $item['estado'],
                'es_actual' => (bool) $item['es_actual'],
                'cursos_count' => (int) ($item['cursos_count'] ?? 0),
                'estudiantes_count' => $estCount,
                'calificaciones_count' => (int) ($tot->total_calificaciones ?? 0),
                'promedio_institucional' => $tot && $tot->promedio_general !== null
                    ? round((float) $tot->promedio_general, 1)
                    : null,
                'alumnos_riesgo' => $riesgo,
                'porcentaje_riesgo' => $estCount > 0 ? round(($riesgo / $estCount) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    public function abrirTemporada(Request $request, TemporadaEscolarService $temporadas)
    {
        $anioActual = $temporadas->anioActivo();
        $anioSiguiente = $anioActual + 1;

        $validado = $request->validate(
            [
                'anio' => ['required', 'integer'],
                'confirmacion_anio' => ['required', 'digits:4'],
            ],
            [
                'anio.required' => "Solo puedes pasar hacia el año escolar siguiente ({$anioSiguiente}).",
                'anio.integer' => 'El año escolar debe ser un número válido.',
                'confirmacion_anio.required' => "Escribe {$anioSiguiente} para confirmar el cambio de año.",
                'confirmacion_anio.digits' => "Escribe exactamente {$anioSiguiente} para confirmar.",
            ]
        );

        $anio = (int) $validado['anio'];
        if ((int) $validado['confirmacion_anio'] !== $anio) {
            throw ValidationException::withMessages([
                'confirmacion_anio' => "Debes escribir exactamente {$anio} para confirmar el cambio de temporada.",
            ]);
        }

        $temporadas->abrirTemporada($request->user(), $anio);

        return back()->with(
            'success',
            "Sistema actualizado al año {$anio}. La temporada {$anioActual} quedó cerrada en modo histórico; puedes traspasar profesores desde Asignar Profesores."
        );
    }

    public function deshacerAvanceTemporada(Request $request, TemporadaEscolarService $temporadas)
    {
        $validado = $request->validate(
            [
                'confirmacion_texto' => ['required', 'string'],
            ],
            [
                'confirmacion_texto.required' => 'Escribe "confirmar" para deshacer el cambio de año.',
            ]
        );

        if (mb_strtolower(trim((string) $validado['confirmacion_texto'])) !== 'confirmar') {
            throw ValidationException::withMessages([
                'confirmacion_texto' => 'Debes escribir exactamente "confirmar" para volver al año anterior.',
            ]);
        }

        $restaurado = $temporadas->deshacerUltimoAvance($request->user());

        return back()->with(
            'success',
            "Se deshizo el cambio. El sistema volvió a la temporada {$restaurado->anio} como año actual."
        );
    }

    public function cambiarEstadoTemporada(Request $request, int $anio, TemporadaEscolarService $temporadas)
    {
        $validado = $request->validate([
            'estado' => ['required', 'in:activo,cerrado'],
        ]);

        $temporadas->cambiarEstado($request->user(), $anio, (string) $validado['estado']);

        $mensaje = $validado['estado'] === 'cerrado'
            ? "Temporada {$anio} cerrada nuevamente en modo histórico (solo lectura)."
            : "Temporada {$anio} reabierta temporalmente para corrección (el año actual sigue intacto).";

        return back()->with('success', $mensaje);
    }

    public function clonarAsignacionesTemporada(Request $request, int $anio, AsignacionDocenteService $asignacionService)
    {
        $validado = $request->validate([
            'anio_origen' => ['required', 'integer', 'min:2020', 'max:2100'],
            'sobrescribir' => ['nullable', 'boolean'],
        ]);

        $anioOrigen = (int) $validado['anio_origen'];
        $sobrescribir = (bool) ($validado['sobrescribir'] ?? false);

        $res = $asignacionService->clonarCargaDesdeAnio(
            $request->user(),
            $anioOrigen,
            $anio,
            $sobrescribir
        );

        $totalCopiadas = $res['jefaturas_copiadas'] + $res['asignaturas_copiadas'];
        $mensaje = $totalCopiadas > 0
            ? "Se copiaron {$res['jefaturas_copiadas']} jefatura(s) y {$res['asignaturas_copiadas']} asignatura(s) desde {$anioOrigen} hacia {$anio}."
            : "No hubo vacantes nuevas por copiar desde {$anioOrigen} hacia {$anio} (las asignaciones ya estaban cubiertas o faltan cursos por subir).";

        return back()->with('success', $mensaje);
    }

    /**
     * Consulta flexible para obtener los profesores/usuarios de la base de datos
     */
    private function obtenerProfesores()
    {
        if (method_exists(User::class, 'role')) {
            $profesores = User::role(['Profesor Jefe', 'Profesor de Asignatura'])
                ->select('id', 'name', 'email')
                ->orderBy('name')
                ->get();
            if ($profesores->isNotEmpty()) {
                return $profesores;
            }
        }

        return User::select('id', 'name', 'email')->orderBy('name')->get();
    }

    public function crearProfesor(Request $request, AsignacionDocenteService $asignacionService)
    {
        $validated = $request->validate(
            [
                'rol_inicial' => ['required', 'in:Profesor Jefe,Profesor de Asignatura'],
                'nombre' => ['required', 'string', 'max:60', 'regex:/^[\pL\s]+$/u'],
                'primer_apellido' => ['required', 'string', 'max:60', 'regex:/^[\pL\s]+$/u'],
                'segundo_apellido' => ['nullable', 'string', 'max:60', 'regex:/^[\pL\s]+$/u'],
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
                'password' => [
                    'required',
                    'string',
                    'min:6',
                    'max:100',
                    'regex:/[A-ZÁÉÍÓÚÑ]/',
                    'regex:/[a-záéíóúñ]/',
                    'regex:/[0-9]/',
                    'regex:/[^A-Za-z0-9\s]/',
                ],
            ],
            [
                'rol_inicial.required' => 'Selecciona primero el rol del profesor.',
                'rol_inicial.in' => 'El rol seleccionado no es válido.',
                'nombre.required' => 'Ingresa el nombre del profesor.',
                'nombre.regex' => 'El nombre solo puede contener letras.',
                'primer_apellido.required' => 'Ingresa el primer apellido del profesor.',
                'primer_apellido.regex' => 'El primer apellido solo puede contener letras.',
                'segundo_apellido.regex' => 'El segundo apellido solo puede contener letras.',
                'email.required' => 'Completa el nombre y primer apellido para generar el correo electrónico.',
                'email.email' => 'El formato del correo electrónico generado no es válido.',
                'email.unique' => 'Ya existe un usuario registrado con este correo electrónico.',
                'password.required' => 'Ingresa una contraseña de acceso para el profesor.',
                'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
                'password.regex' => 'La contraseña debe incluir mayúsculas, minúsculas, números y al menos un signo especial.',
            ]
        );

        $profesor = $asignacionService->crearDocente(
            $validated['nombre'],
            $validated['primer_apellido'],
            (string) ($validated['segundo_apellido'] ?? ''),
            $validated['email'],
            $validated['password'],
            $validated['rol_inicial']
        );

        return back()->with(
            'success',
            "Docente \"{$profesor->name}\" registrado correctamente. Ya puedes asignarle cursos o asignaturas."
        );
    }

    public function asignarCurso(Request $request, AsignacionDocenteService $asignacionService)
    {
        $validado = $request->validate([
            'profesor_id' => ['required', 'exists:users,id'],
            'tipo_rol' => ['required', 'in:jefe,asignatura'],
            'curso_id' => ['required_without:curso_ids', 'nullable', 'exists:cursos,id'],
            'curso_ids' => ['required_without:curso_id', 'nullable', 'array', 'min:1'],
            'curso_ids.*' => ['string', 'exists:cursos,id'],
            'asignatura_id' => ['nullable', 'exists:asignaturas,id'],
            'asignatura_ids' => ['nullable', 'array'],
            'asignatura_ids.*' => ['string', 'exists:asignaturas,id'],
            'asignatura_nombres' => ['nullable', 'array'],
            'asignatura_nombres.*' => ['string', 'max:150'],
        ]);

        $profesor = User::findOrFail($validado['profesor_id']);
        $cursoIds = ! empty($validado['curso_ids'])
            ? $validado['curso_ids']
            : [$validado['curso_id']];

        $asignaturaIds = ! empty($validado['asignatura_ids'])
            ? $validado['asignatura_ids']
            : (! empty($validado['asignatura_id']) ? [$validado['asignatura_id']] : []);

        $asignaturaNombres = $validado['asignatura_nombres'] ?? [];

        $resultado = $asignacionService->aplicarAsignacionMultiple(
            $request->user(),
            $profesor,
            $cursoIds,
            $validado['tipo_rol'],
            $asignaturaIds,
            $asignaturaNombres
        );

        if ($resultado['aplicadas'] > 1) {
            $mensaje = "Se guardaron {$resultado['aplicadas']} asignaciones en {$resultado['cursos_afectados']} cursos para {$profesor->name}.";
            if ($resultado['omitidas'] > 0) {
                $mensaje .= " ({$resultado['omitidas']} combinaciones no dictadas en algún curso se omitieron).";
            }

            return back()->with('success', $mensaje);
        }

        return back()->with('success', '¡Asignación de carga académica guardada correctamente!');
    }

    private function formatearFechaIso(?string $valor): ?string
    {
        if ($valor === null || trim($valor) === '') {
            return null;
        }

        return Carbon::parse($valor, config('app.timezone'))->toIso8601String();
    }
}
