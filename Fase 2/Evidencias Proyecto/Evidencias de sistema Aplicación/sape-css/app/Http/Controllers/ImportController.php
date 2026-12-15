<?php

namespace App\Http\Controllers;

use App\Imports\ImportadorSyscol;
use App\Models\RegistroBitacora;
use App\Services\TemporadaEscolarService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ImportController extends Controller
{
    private const REGLAS_ARCHIVO = ['archivo_excel' => 'required|file|mimes:xlsx,xls|max:10240'];

    private const DIR_TEMPORALES_REVISION = 'app/private/importaciones_revisadas';

    private const EXPIRACION_TEMPORALES_SEGUNDOS = 1800;

    // Muestra el formulario de importación (GET).
    public function index()
    {
        return Inertia::render('Admin/ImportarNotas');
    }

    public function revisar(Request $request, TemporadaEscolarService $temporadas)
    {
        $this->limpiarArchivoTemporal($request->session()->pull('importacion_revisada'));
        $request->validate(self::REGLAS_ARCHIVO);
        $archivo = $request->file('archivo_excel');
        $hash = hash_file('sha256', $archivo->getRealPath());

        $registroPrevio = DB::table('importacion_excels')
            ->where('checksum', $hash)
            ->where('estadoImportacion', 'PROCESADA')
            ->first();

        $temporadas->sincronizarDesdeCursos();
        $anioActivo = $temporadas->anioActivo();
        $anioDetectado = null;
        $cursosEsperados = [];

        $resumen = [
            'anio_escolar' => null,
            'anio_activo' => $anioActivo,
            'difiere_anio_activo' => false,
            'cursos' => [],
            'estudiantes' => 0,
            'calificaciones' => 0,
            'ya_procesada' => false,
        ];

        // El importador valida contra los datos reales y simula toda la escritura.
        DB::beginTransaction();
        try {
            $importador = new ImportadorSyscol;
            Excel::import($importador, $archivo);

            $cursosIds = $importador->cursosProcesados();
            if ($cursosIds === []) {
                throw ValidationException::withMessages([
                    'archivo_excel' => 'No se detectó ningún curso ni año escolar válido en la hoja NOMINA.',
                ]);
            }

            $cursosDetectados = DB::table('cursos')
                ->whereIn('id', $cursosIds)
                ->orderBy('anioEscolar')
                ->orderBy('nivel')
                ->orderBy('letra')
                ->get(['id', 'anioEscolar', 'nivel', 'letra']);

            $aniosDetectados = $cursosDetectados
                ->pluck('anioEscolar')
                ->map(static fn ($a) => (int) $a)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if (count($aniosDetectados) !== 1) {
                throw ValidationException::withMessages([
                    'archivo_excel' => 'La planilla mezcla más de un año escolar ('.implode(', ', $aniosDetectados).'). Sube un archivo por año escolar.',
                ]);
            }

            $anioDetectado = (int) $aniosDetectados[0];
            $temporadas->validarTemporadaHabilitadaParaImportacion($anioDetectado);

            $cursosEsperados = $cursosDetectados
                ->map(fn ($curso) => [
                    'anioEscolar' => (int) $curso->anioEscolar,
                    'nivel' => (string) $curso->nivel,
                    'letra' => (string) $curso->letra,
                ])
                ->values()
                ->all();

            $resumen['anio_escolar'] = $anioDetectado;
            $resumen['difiere_anio_activo'] = $anioDetectado !== $anioActivo;
            $resumen['cursos'] = $cursosDetectados
                ->map(fn ($curso) => "{$curso->nivel}° Medio {$curso->letra} ({$curso->anioEscolar})")
                ->values()
                ->all();

            $resumen['estudiantes'] = DB::table('matriculas')
                ->whereIn('curso_id', $cursosIds)
                ->count();

            $resumen['calificaciones'] = DB::table('calificaciones')
                ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
                ->whereIn('matriculas.curso_id', $cursosIds)
                ->count();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::warning('Falló la revisión de la planilla.', ['tipo' => $e::class]);
            throw ValidationException::withMessages([
                'archivo_excel' => 'No se pudo revisar la planilla. Comprueba las hojas NOMINA y CALIFICACIONES.',
            ]);
        } finally {
            DB::rollBack();
        }

        $resumen['ya_procesada'] = $registroPrevio !== null
            && $this->todosLosCursosEsperadosPresentes($cursosEsperados);

        $tokenRevision = (string) Str::uuid();
        $rutaTemporal = $this->guardarArchivoTemporalRevision($archivo, $tokenRevision);

        $request->session()->put('importacion_revisada', [
            'hash' => $hash,
            'anio' => $anioDetectado,
            'cursos_esperados' => $cursosEsperados,
            'expira' => now()->addMinutes(15)->timestamp,
            'token' => $tokenRevision,
            'archivo_temporal' => $rutaTemporal,
            'nombre_original' => $archivo->getClientOriginalName(),
        ]);

        return response()->json([
            'message' => 'Planilla revisada. Puedes confirmar la importación.',
            'resumen' => $resumen,
            'revision_token' => $rutaTemporal !== null ? $tokenRevision : null,
        ]);
    }

    public function importar(Request $request, TemporadaEscolarService $temporadas)
    {
        // 1. AUMENTAR EL TIEMPO LÍMITE A 5 MINUTOS (300 segundos)
        set_time_limit(300);

        $responderJson = $request->header('X-SAPE-Import-Async') === '1';
        $usarToken = ! $request->hasFile('archivo_excel') && $request->filled('revision_token');
        $revision = null;

        if ($usarToken) {
            $request->validate(['revision_token' => ['required', 'uuid']]);
            $revisionCandidata = $request->session()->get('importacion_revisada');
            $tokenRecibido = (string) $request->input('revision_token');

            if (
                ! is_array($revisionCandidata)
                || ($revisionCandidata['expira'] ?? 0) <= now()->timestamp
                || ! is_string($revisionCandidata['token'] ?? null)
                || ! hash_equals($revisionCandidata['token'], $tokenRecibido)
            ) {
                $this->limpiarArchivoTemporal($request->session()->pull('importacion_revisada'));
                throw ValidationException::withMessages([
                    'archivo_excel' => 'Revisa esta planilla antes de confirmar la importación.',
                ]);
            }

            $rutaTemporal = (string) ($revisionCandidata['archivo_temporal'] ?? '');
            if ($rutaTemporal === '' || ! is_file($rutaTemporal)) {
                return response()->json([
                    'code' => 'temporal_expirado',
                    'message' => 'La copia temporal ya no está disponible. Reenviando planilla para confirmar.',
                ], 409);
            }

            $hash = hash_file('sha256', $rutaTemporal);
            if ($hash !== ($revisionCandidata['hash'] ?? null)) {
                $this->limpiarArchivoTemporal($request->session()->pull('importacion_revisada'));
                throw ValidationException::withMessages([
                    'archivo_excel' => 'Revisa esta planilla antes de confirmar la importación.',
                ]);
            }

            $revision = $request->session()->pull('importacion_revisada');
            $origenExcel = $rutaTemporal;
            $nombreOriginal = (string) ($revision['nombre_original'] ?? 'planilla.xlsx');
        } else {
            $request->validate(self::REGLAS_ARCHIVO);

            $archivo = $request->file('archivo_excel');
            $hash = hash_file('sha256', $archivo->getRealPath());
            $revision = $request->session()->pull('importacion_revisada');
            if (! $revision || $revision['hash'] !== $hash || $revision['expira'] <= now()->timestamp) {
                $this->limpiarArchivoTemporal($revision);
                throw ValidationException::withMessages([
                    'archivo_excel' => 'Revisa esta planilla antes de confirmar la importación.',
                ]);
            }

            $origenExcel = $archivo;
            $nombreOriginal = $archivo->getClientOriginalName();
        }

        try {
            $temporadas->sincronizarDesdeCursos();
            $anioRevision = isset($revision['anio']) ? (int) $revision['anio'] : null;
            if ($anioRevision !== null) {
                $temporadas->validarTemporadaHabilitadaParaImportacion($anioRevision);
            }

            // CA-2 (INDG-15/INDG-16), hash idempotencia: la re-carga idéntica no duplica
            // siempre y cuando todos los cursos de la planilla sigan existiendo con calificaciones.
            $registroPrevio = DB::table('importacion_excels')
                ->where('checksum', $hash)
                ->where('estadoImportacion', 'PROCESADA')
                ->first();
            $cursosEsperados = is_array($revision['cursos_esperados'] ?? null) ? $revision['cursos_esperados'] : [];
            $yaProcesadaCompleta = $registroPrevio !== null
                && $this->todosLosCursosEsperadosPresentes($cursosEsperados);

            // Limpiar cualquier registro previo con el mismo checksum (ej. REPETIDO o curso borrado previamente)
            $importacionId = $registroPrevio ? (string) $registroPrevio->id : (string) Str::uuid();
            $calificacionesAntes = DB::table('calificaciones')->count();

            try {
                DB::beginTransaction();

                if ($yaProcesadaCompleta) {
                    Excel::import(new ImportadorSyscol(soloCompletarAsistencia: true), $origenExcel);
                    DB::commit();

                    $mensaje = 'El archivo ya fue importado anteriormente. Se completaron los datos de asistencia disponibles.';

                    return $responderJson
                        ? response()->json(['message' => $mensaje])
                        : back()->with('success', $mensaje);
                }

                if ($registroPrevio) {
                    DB::table('importacion_excels')->where('id', $importacionId)->update([
                        'archivoOriginal' => $nombreOriginal,
                        'iniciadaEn' => now(),
                        'estadoImportacion' => 'PROCESANDO',
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('importacion_excels')->where('checksum', $hash)
                        ->where('estadoImportacion', '!=', 'PROCESADA')->delete();

                    DB::table('importacion_excels')->insert([
                        'id' => $importacionId,
                        'archivoOriginal' => $nombreOriginal,
                        'checksum' => $hash,
                        'iniciadaEn' => now(),
                        'estadoImportacion' => 'PROCESANDO',
                        'filasProcesadas' => 0,
                        'filasRechazadas' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $importador = new ImportadorSyscol;
                Excel::import($importador, $origenExcel);

                $cursosProcesados = $importador->cursosProcesados();
                $aniosProcesados = DB::table('cursos')
                    ->whereIn('id', $cursosProcesados)
                    ->distinct()
                    ->pluck('anioEscolar')
                    ->map(static fn ($a) => (int) $a)
                    ->unique()
                    ->values()
                    ->all();

                if (count($aniosProcesados) !== 1) {
                    throw ValidationException::withMessages([
                        'archivo_excel' => 'No se pudo identificar un único año escolar en la planilla.',
                    ]);
                }

                $anioImportado = (int) $aniosProcesados[0];
                $temporadas->validarTemporadaHabilitadaParaImportacion($anioImportado);

                foreach ($cursosProcesados as $cursoProcesadoId) {
                    DB::table('importacion_excel_curso')->insertOrIgnore([
                        'importacion_excel_id' => $importacionId,
                        'curso_id' => $cursoProcesadoId,
                    ]);
                }

                DB::table('importacion_excels')->where('id', $importacionId)->update([
                    'estadoImportacion' => 'PROCESADA',
                    'finalizadaEn' => now(),
                    'filasProcesadas' => max(0, DB::table('calificaciones')->count() - $calificacionesAntes),
                    'updated_at' => now(),
                ]);

                DB::commit();

                $mensaje = "El archivo ha sido procesado e importado exitosamente en la temporada {$anioImportado}.";

                return $responderJson
                    ? response()->json(['message' => $mensaje])
                    : back()->with('success', $mensaje);
            } catch (ValidationException $e) {
                DB::rollBack();

                throw $e;
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::warning('Falló la importación de calificaciones.', ['tipo' => $e::class]);

                $mensaje = 'No se pudo importar el archivo. Revisa el formato y las calificaciones.';

                return $responderJson
                    ? response()->json(['message' => $mensaje, 'errors' => ['archivo_excel' => [$mensaje]]], 422)
                    : back()->withErrors(['archivo_excel' => $mensaje]);
            }
        } finally {
            $this->limpiarArchivoTemporal($revision);
        }
    }

    /**
     * Elimina de forma íntegra los datos importados por Excel de un curso específico
     * (calificaciones, matrículas, asignaturas asociadas al curso, estudiantes/apoderados
     * huérfanos y registro de checksum de importación) para que no queden datos fantasma
     * en los gráficos ni bloqueos al volver a subir el archivo.
     */
    public function eliminarDatosCurso(Request $request, string $cursoId, TemporadaEscolarService $temporadas)
    {
        $curso = DB::table('cursos')->where('id', $cursoId)->first();

        if (! $curso) {
            return back()->withErrors(['curso' => 'El curso seleccionado ya no existe o fue eliminado.']);
        }

        if ($temporadas->esCerrado((int) $curso->anioEscolar)) {
            return back()->withErrors([
                'curso' => "La temporada escolar {$curso->anioEscolar} está cerrada (modo histórico). Reábrela primero si necesitas eliminar un archivo.",
            ]);
        }

        $etiquetaCurso = "{$curso->nivel}° Medio ".strtoupper((string) $curso->letra);

        try {
            DB::beginTransaction();

            $matriculas = DB::table('matriculas')->where('curso_id', $curso->id)->get();
            $matriculaIds = $matriculas->pluck('id')->all();
            $estudianteIds = $matriculas->pluck('estudiante_id')->filter()->unique()->values()->all();
            $apoderadoIds = $matriculas->pluck('apoderado_id')->filter()->unique()->values()->all();

            $asignaturaCursoIds = DB::table('asignatura_curso')
                ->where('curso_id', $curso->id)
                ->pluck('id')
                ->all();

            $calificacionesBorradas = 0;

            if (! empty($matriculaIds)) {
                $calificacionesBorradas += DB::table('calificaciones')
                    ->whereIn('matricula_id', $matriculaIds)
                    ->delete();

                DB::table('enlace_whats_apps')->whereIn('matricula_id', $matriculaIds)->delete();
                DB::table('indicador_riesgos')->whereIn('matricula_id', $matriculaIds)->delete();
                DB::table('registro_asistencias')->whereIn('matricula_id', $matriculaIds)->delete();
            }

            if (! empty($asignaturaCursoIds)) {
                $calificacionesBorradas += DB::table('calificaciones')
                    ->whereIn('asignatura_curso_id', $asignaturaCursoIds)
                    ->delete();
            }

            $importacionesVinculadas = DB::table('importacion_excel_curso')
                ->where('curso_id', $curso->id)
                ->pluck('importacion_excel_id')
                ->all();

            $archivoEliminado = null;
            if (! empty($importacionesVinculadas)) {
                $archivoEliminado = DB::table('importacion_excels')
                    ->whereIn('id', $importacionesVinculadas)
                    ->where('estadoImportacion', 'PROCESADA')
                    ->orderByDesc('finalizadaEn')
                    ->orderByDesc('created_at')
                    ->value('archivoOriginal');
            }
            if (! $archivoEliminado) {
                $patronAnio1 = "{$curso->anioEscolar}_{$curso->nivel}M{$curso->letra}";
                $patronAnio2 = "{$curso->anioEscolar}_{$curso->nivel}{$curso->letra}";
                $patron1 = "_{$curso->nivel}M{$curso->letra}";
                $patron2 = "_{$curso->nivel}{$curso->letra}";
                $archivoEliminado = DB::table('importacion_excels')
                    ->where('estadoImportacion', 'PROCESADA')
                    ->where(function ($query) use ($patronAnio1, $patronAnio2, $patron1, $patron2) {
                        $query->where('archivoOriginal', 'like', "%{$patronAnio1}%")
                            ->orWhere('archivoOriginal', 'like', "%{$patronAnio2}%")
                            ->orWhere('archivoOriginal', 'like', "%{$patron1}%")
                            ->orWhere('archivoOriginal', 'like', "%{$patron2}%");
                    })
                    ->orderByDesc('finalizadaEn')
                    ->orderByDesc('created_at')
                    ->value('archivoOriginal');
            }
            $archivoEliminado = $archivoEliminado
                ? (string) $archivoEliminado
                : "nomina_calificaciones_{$curso->anioEscolar}_{$curso->nivel}M".strtoupper((string) $curso->letra).'.xlsx';

            $sesionesCursoIds = DB::table('sesion_chats')
                ->where('curso_id', $curso->id)
                ->pluck('id')
                ->all();
            if (! empty($sesionesCursoIds)) {
                DB::table('mensaje_chats')->whereIn('sesion_id', $sesionesCursoIds)->delete();
                DB::table('sesion_chats')->whereIn('id', $sesionesCursoIds)->delete();
            }

            DB::table('importacion_excel_curso')->where('curso_id', $curso->id)->delete();
            DB::table('cuartil_detalle_curriculars')->where('curso_id', $curso->id)->delete();
            DB::table('matriculas')->where('curso_id', $curso->id)->delete();
            DB::table('asignatura_curso')->where('curso_id', $curso->id)->delete();
            DB::table('cursos')->where('id', $curso->id)->delete();

            // Limpiar estudiantes que ya no tengan matrícula en ningún otro curso
            if (! empty($estudianteIds)) {
                $estudiantesConOtraMatricula = DB::table('matriculas')
                    ->whereIn('estudiante_id', $estudianteIds)
                    ->pluck('estudiante_id')
                    ->all();
                $estudiantesHuerfanos = array_values(array_diff($estudianteIds, $estudiantesConOtraMatricula));
                if (! empty($estudiantesHuerfanos)) {
                    DB::table('estudiantes')->whereIn('id', $estudiantesHuerfanos)->delete();
                }
            }

            // Limpiar apoderados que ya no tengan matrícula en ningún otro curso
            if (! empty($apoderadoIds)) {
                $apoderadosConOtraMatricula = DB::table('matriculas')
                    ->whereIn('apoderado_id', $apoderadoIds)
                    ->pluck('apoderado_id')
                    ->all();
                $apoderadosHuerfanos = array_values(array_diff($apoderadoIds, $apoderadosConOtraMatricula));
                if (! empty($apoderadosHuerfanos)) {
                    DB::table('apoderados')->whereIn('id', $apoderadosHuerfanos)->delete();
                }
            }

            // Limpiar únicamente el historial de importación asociado a este curso (sin afectar otros cursos)
            $borradosPorRelacion = 0;
            if (! empty($importacionesVinculadas)) {
                $importacionesCompartidas = DB::table('importacion_excel_curso')
                    ->whereIn('importacion_excel_id', $importacionesVinculadas)
                    ->pluck('importacion_excel_id')
                    ->all();
                $importacionesExclusivas = array_values(array_diff($importacionesVinculadas, $importacionesCompartidas));
                if (! empty($importacionesExclusivas)) {
                    $borradosPorRelacion = DB::table('importacion_excels')
                        ->whereIn('id', $importacionesExclusivas)
                        ->delete();
                }
            }

            // Respaldo acotado para registros históricos previos a la tabla pivote (solo por nombre y sin vínculo a otros cursos)
            if ($borradosPorRelacion === 0) {
                $patron1 = "_{$curso->nivel}M{$curso->letra}";
                $patron2 = "_{$curso->nivel}{$curso->letra}";
                DB::table('importacion_excels')
                    ->whereNotIn('id', DB::table('importacion_excel_curso')->select('importacion_excel_id'))
                    ->where(function ($query) use ($patron1, $patron2) {
                        $query->where('archivoOriginal', 'like', "%{$patron1}%")
                            ->orWhere('archivoOriginal', 'like', "%{$patron2}%");
                    })
                    ->delete();
            }

            // Si ya no quedan cursos en la BD, limpiamos cualquier registro remanente en importacion_excels
            if (DB::table('cursos')->count() === 0) {
                DB::table('importacion_excels')->delete();
            }

            // Registrar auditoría del borrado para el historial de subidas (sin bloquear el checksum SHA-256)
            $ahora = now();
            $metadatosBorrado = [
                'anio_escolar' => (int) $curso->anioEscolar,
                'curso_codigo' => $etiquetaCurso,
                'nivel' => (string) $curso->nivel,
                'letra' => strtoupper((string) $curso->letra),
                'archivo' => $archivoEliminado,
                'estudiantes_borrados' => $matriculas->count(),
                'calificaciones_borradas' => $calificacionesBorradas,
            ];
            RegistroBitacora::create([
                'id' => (string) Str::uuid(),
                'user_id' => $request->user()?->id,
                'accion' => 'ELIMINAR_EXCEL_CURSO',
                'recursoTipo' => 'ImportacionExcel',
                'recursoId' => (string) $curso->id,
                'metadatos' => $metadatosBorrado,
                'hashIntegridad' => hash('sha256', (json_encode($metadatosBorrado, JSON_UNESCAPED_UNICODE) ?: '{}').'|'.$ahora->toIso8601String()),
                'creadoEn' => $ahora,
            ]);

            DB::commit();

            return back()->with('success', "Se eliminaron correctamente los datos Excel del curso {$etiquetaCurso} ({$matriculas->count()} estudiantes y {$calificacionesBorradas} calificaciones).");
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Falló la eliminación de datos del curso.', ['tipo' => $e::class]);

            return back()->withErrors(['curso' => 'No se pudieron eliminar los datos del curso. Intenta nuevamente.']);
        }
    }

    /**
     * Comprueba que todos los cursos presentes en la planilla revisada existan actualmente
     * en la base de datos y tengan al menos una calificación cargada.
     *
     * @param  list<array{anioEscolar: int, nivel: string, letra: string}>  $cursosEsperados
     */
    private function todosLosCursosEsperadosPresentes(array $cursosEsperados): bool
    {
        if ($cursosEsperados === []) {
            return DB::table('calificaciones')->count() > 0;
        }

        foreach ($cursosEsperados as $esperado) {
            $cursoId = DB::table('cursos')
                ->where('anioEscolar', (int) $esperado['anioEscolar'])
                ->where('nivel', (string) $esperado['nivel'])
                ->where('letra', (string) $esperado['letra'])
                ->value('id');

            if (! $cursoId) {
                return false;
            }

            $tieneCalificaciones = DB::table('calificaciones')
                ->join('matriculas', 'calificaciones.matricula_id', '=', 'matriculas.id')
                ->where('matriculas.curso_id', $cursoId)
                ->exists();

            if (! $tieneCalificaciones) {
                return false;
            }
        }

        return true;
    }

    private function guardarArchivoTemporalRevision(UploadedFile $archivo, string $token): ?string
    {
        try {
            $directorio = storage_path(self::DIR_TEMPORALES_REVISION);
            if (! is_dir($directorio) && ! @mkdir($directorio, 0775, true) && ! is_dir($directorio)) {
                return null;
            }

            $this->limpiarArchivosTemporalesExpirados($directorio);

            $extension = strtolower($archivo->getClientOriginalExtension()) === 'xls' ? 'xls' : 'xlsx';
            $destino = $directorio.DIRECTORY_SEPARATOR."{$token}.{$extension}";

            return @copy($archivo->getRealPath(), $destino) ? $destino : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function limpiarArchivoTemporal(mixed $revision): void
    {
        if (! is_array($revision)) {
            return;
        }

        $ruta = $revision['archivo_temporal'] ?? null;
        if (! is_string($ruta) || $ruta === '' || ! is_file($ruta)) {
            return;
        }

        $directorioBase = realpath(storage_path(self::DIR_TEMPORALES_REVISION));
        $rutaReal = realpath($ruta);
        if ($directorioBase !== false && $rutaReal !== false && str_starts_with($rutaReal, $directorioBase.DIRECTORY_SEPARATOR)) {
            @unlink($rutaReal);
        }
    }

    private function limpiarArchivosTemporalesExpirados(string $directorio): void
    {
        $limite = time() - self::EXPIRACION_TEMPORALES_SEGUNDOS;
        foreach (glob($directorio.DIRECTORY_SEPARATOR.'*.{xlsx,xls}', GLOB_BRACE) ?: [] as $ruta) {
            $mtime = @filemtime($ruta);
            if ($mtime !== false && $mtime < $limite) {
                @unlink($ruta);
            }
        }
    }
}
