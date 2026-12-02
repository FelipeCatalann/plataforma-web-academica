<?php

namespace App\Http\Controllers;

use App\Models\Apoderado;
use App\Models\ComunicacionCorreo;
use App\Models\Curso;
use App\Services\RendimientoAcademico;
use App\Services\TemporadaEscolarService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ProfesorController extends Controller
{
    public function panelJefe(Request $request, TemporadaEscolarService $temporadas)
    {
        $profesorId = $request->user()->id;
        $anioQuery = $request->filled('anio') && is_numeric($request->input('anio'))
            ? (int) $request->input('anio')
            : null;

        $aniosJefe = Curso::where('profesor_jefe_id', $profesorId)
            ->whereHas('estudiantes', fn ($query) => $query->where('matriculas.vigente', true))
            ->distinct()
            ->orderByDesc('anioEscolar')
            ->pluck('anioEscolar')
            ->map(static fn ($a) => (int) $a)
            ->values()
            ->all();

        $temporada = $temporadas->resolverTemporada($anioQuery, $aniosJefe);

        $cursoBase = $aniosJefe !== []
            ? Curso::where('profesor_jefe_id', $profesorId)
                ->where('anioEscolar', (int) $temporada['anio'])
                ->whereHas('estudiantes', fn ($query) => $query->where('matriculas.vigente', true))
                ->orderByDesc('anioEscolar')
                ->first()
            : null;

        $curso = null;

        if ($cursoBase) {
            $cursoId = $cursoBase->id;
            $curso = Curso::with([
                'asignaturas:id,nombre',
                'estudiantes' => fn ($query) => $query->where('matriculas.vigente', true),
                'estudiantes.calificaciones' => function ($query) use ($cursoId) {
                    $query->select(
                        'calificaciones.*',
                        'asignaturas.nombre as asignatura_nombre',
                        'asignatura_curso.asignatura_id',
                        'asignatura_curso.curso_id as curso_id'
                    )
                        ->join('asignatura_curso', 'calificaciones.asignatura_curso_id', '=', 'asignatura_curso.id')
                        ->join('asignaturas', 'asignatura_curso.asignatura_id', '=', 'asignaturas.id')
                        ->where('asignatura_curso.curso_id', $cursoId)
                        ->where('matriculas.curso_id', $cursoId)
                        ->where('matriculas.vigente', true);
                },
            ])->find($cursoId);
        }

        if ($curso && $curso->estudiantes->isNotEmpty()) {
            $apoderadoIds = $curso->estudiantes
                ->pluck('pivot.apoderado_id')
                ->filter()
                ->unique()
                ->values();

            $apoderadosPorId = Apoderado::whereIn('id', $apoderadoIds)
                ->get()
                ->keyBy('id');

            $matriculaIds = $curso->estudiantes
                ->pluck('pivot.id')
                ->filter()
                ->unique()
                ->values();

            $correosPorMatricula = ComunicacionCorreo::whereIn('matricula_id', $matriculaIds)
                ->orderByDesc('generado_en')
                ->get()
                ->groupBy('matricula_id');
            $seguimientos = DB::table('seguimientos_pedagogicos')
                ->whereIn('matricula_id', $matriculaIds)
                ->get(['matricula_id', 'acuerdo', 'fecha_revision'])
                ->keyBy('matricula_id');

            $asistenciaPorMatricula = $this->asistenciaAnual($matriculaIds, (int) $curso->anioEscolar);
            $historialPorEstudiante = $this->historialAnualEstudiantes(
                $curso->estudiantes->pluck('id')->filter()->unique()->values(),
                (int) $curso->anioEscolar,
                true,
                null
            );

            $curso->estudiantes->each(function ($estudiante) use ($apoderadosPorId, $correosPorMatricula, $asistenciaPorMatricula, $historialPorEstudiante, $seguimientos) {
                $apoderadoId = $estudiante->pivot?->apoderado_id;
                $matriculaId = $estudiante->pivot?->id;
                $apoderado = $apoderadoId ? $apoderadosPorId->get($apoderadoId) : null;
                $correos = $matriculaId ? ($correosPorMatricula->get($matriculaId) ?? collect()) : collect();
                $ultimoCorreo = $correos->first();

                $estudiante->setAttribute('matricula_id', $matriculaId);
                $estudiante->setAttribute('asistencia_anual', $asistenciaPorMatricula->get($matriculaId));
                $estudiante->setAttribute('apoderado_nombre', $apoderado?->nombre ?? 'Apoderado Titular');
                $estudiante->setAttribute('apoderado_correo', $apoderado?->correo ?? '');
                $estudiante->setAttribute('total_correos', $correos->count());
                $estudiante->setAttribute('historial_anios', $historialPorEstudiante[(string) $estudiante->id] ?? []);
                $rendimiento = RendimientoAcademico::resumir($estudiante->calificaciones);
                $estudiante->setAttribute('rendimiento', [
                    'promedio' => $rendimiento['promedio'],
                    'alertas' => $rendimiento['alertas'],
                ]);
                $estudiante->setAttribute('seguimiento', $seguimientos->get($matriculaId));
                $estudiante->setAttribute('ultimo_correo', $ultimoCorreo ? [
                    'id' => $ultimoCorreo->id,
                    'correo' => $ultimoCorreo->correo_destino,
                    'asunto' => $ultimoCorreo->asunto,
                    'origen' => $ultimoCorreo->origen,
                    'tipo_destinatario' => $ultimoCorreo->tipo_destinatario,
                    'fecha' => $ultimoCorreo->generado_en?->toIso8601String(),
                ] : null);
            });
        }

        return Inertia::render('Profesor/PanelJefe', [
            'curso' => $curso,
            'temporadaActual' => [
                'anio' => (int) $temporada['anio'],
                'anio_activo' => (int) $temporada['anio_activo'],
                'estado' => (string) $temporada['estado'],
                'es_actual' => (bool) $temporada['es_actual'],
                'es_cerrado' => (bool) $temporada['es_cerrado'],
                'es_historico' => (bool) $temporada['es_historico'],
            ],
            'aniosDisponibles' => $temporada['anios_disponibles'],
        ]);
    }

    private function asistenciaAnual(Collection $matriculaIds, int $anio): Collection
    {
        $importada = DB::table('matriculas')->whereIn('id', $matriculaIds)
            ->whereNotNull('asistencia_pct')
            ->pluck('asistencia_pct', 'id')
            ->map(fn ($porcentaje) => (float) $porcentaje);

        $sinAsistencia = $matriculaIds->diff($importada->keys());
        if ($sinAsistencia->isEmpty()) {
            return $importada;
        }

        $desdeRegistros = DB::table('registro_asistencias')->whereIn('matricula_id', $sinAsistencia)
            ->whereBetween('fecha', ["$anio-01-01", "$anio-12-31"])
            ->whereIn('estado', ['PRESENTE', 'ATRASO', 'AUSENTE', 'JUSTIFICADA'])
            ->selectRaw("matricula_id, count(*) as total, sum(case when estado in ('PRESENTE', 'ATRASO') then 1 else 0 end) as presentes")
            ->groupBy('matricula_id')
            ->get()
            ->mapWithKeys(fn ($registro) => [$registro->matricula_id => round(100 * $registro->presentes / $registro->total, 2)]);

        return $importada->union($desdeRegistros);
    }

    public function panelAsignatura(Request $request, TemporadaEscolarService $temporadas)
    {
        $profesorId = $request->user()->id;
        $anioQuery = $request->filled('anio') && is_numeric($request->input('anio'))
            ? (int) $request->input('anio')
            : null;

        $aniosAsig = Curso::whereHas('estudiantes', fn ($query) => $query->where('matriculas.vigente', true))
            ->whereHas('asignaturas', fn ($query) => $query->where('asignatura_curso.profesor_id', $profesorId))
            ->distinct()
            ->orderByDesc('anioEscolar')
            ->pluck('anioEscolar')
            ->map(static fn ($a) => (int) $a)
            ->values()
            ->all();

        $temporada = $temporadas->resolverTemporada($anioQuery, $aniosAsig);
        $anioSeleccionado = (int) $temporada['anio'];

        $cursos = $aniosAsig !== []
            ? Curso::where('anioEscolar', $anioSeleccionado)
                ->whereHas('estudiantes', fn ($query) => $query->where('matriculas.vigente', true))
                ->whereHas('asignaturas', function ($query) use ($profesorId) {
                    $query->where('asignatura_curso.profesor_id', $profesorId);
                })
                ->with([
                    'profesorJefe:id,name,email',
                    'estudiantes' => fn ($query) => $query->where('matriculas.vigente', true),
                    'asignaturas' => function ($q) use ($profesorId) {
                        $q->where('asignatura_curso.profesor_id', $profesorId);
                    },
                    'estudiantes.calificaciones' => function ($query) use ($profesorId) {
                        $query->select(
                            'calificaciones.*',
                            'asignaturas.nombre as asignatura_nombre',
                            'asignatura_curso.asignatura_id',
                            'asignatura_curso.curso_id as curso_id'
                        )
                            ->join('asignatura_curso', 'calificaciones.asignatura_curso_id', '=', 'asignatura_curso.id')
                            ->join('asignaturas', 'asignatura_curso.asignatura_id', '=', 'asignaturas.id')
                            ->where('asignatura_curso.profesor_id', $profesorId)
                            ->whereColumn('matriculas.curso_id', 'asignatura_curso.curso_id')
                            ->where('matriculas.vigente', true);
                    },
                ])
                ->orderBy('nivel')
                ->orderBy('letra')
                ->get()
            : collect();

        $apoderadoIds = $cursos
            ->flatMap(fn ($c) => $c->estudiantes->pluck('pivot.apoderado_id'))
            ->filter()
            ->unique()
            ->values();
        $apoderadosPorId = $apoderadoIds->isNotEmpty()
            ? Apoderado::whereIn('id', $apoderadoIds)->get()->keyBy('id')
            : collect();

        $estudianteIdsTodos = $cursos
            ->flatMap(fn ($c) => $c->estudiantes->pluck('id'))
            ->filter()
            ->unique()
            ->values();

        $nombresAsigsDocente = $cursos
            ->flatMap(fn ($c) => $c->asignaturas->pluck('nombre'))
            ->map(static fn ($n) => Str::lower(Str::ascii(trim((string) $n))))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $historialPorEstudiante = $this->historialAnualEstudiantes(
            $estudianteIdsTodos,
            $anioSeleccionado,
            false,
            $nombresAsigsDocente !== [] ? $nombresAsigsDocente : null
        );

        // La misma persona puede tener matrículas en varios cursos del docente.
        foreach ($cursos as $curso) {
            $curso->setAttribute('profesor_jefe_nombre', $curso->profesorJefe?->name);
            $curso->setAttribute('profesor_jefe_email', $curso->profesorJefe?->email);

            foreach ($curso->estudiantes as $estudiante) {
                $apoderadoId = $estudiante->pivot?->apoderado_id;
                $apoderado = $apoderadoId ? $apoderadosPorId->get($apoderadoId) : null;
                $estudiante->setAttribute('apoderado_nombre', $apoderado?->nombre ?? 'Apoderado Titular');
                $estudiante->setAttribute('apoderado_correo', $apoderado?->correo ?? '');
                $estudiante->setAttribute('historial_anios', $historialPorEstudiante[(string) $estudiante->id] ?? []);
                $estudiante->setRelation('calificaciones', $estudiante->calificaciones->where('curso_id', $curso->id)->values());
                $estudiante->makeHidden('pivot');
            }
        }

        return Inertia::render('Profesor/PanelAsignatura', [
            'cursos' => $cursos,
            'temporadaActual' => [
                'anio' => $anioSeleccionado,
                'anio_activo' => (int) $temporada['anio_activo'],
                'estado' => (string) $temporada['estado'],
                'es_actual' => (bool) $temporada['es_actual'],
                'es_cerrado' => (bool) $temporada['es_cerrado'],
                'es_historico' => (bool) $temporada['es_historico'],
            ],
            'aniosDisponibles' => $temporada['anios_disponibles'],
        ]);
    }

    /**
     * Construye el resumen longitudinal de años distintos al consultado para un conjunto de estudiantes (sin N+1).
     *
     * @param  ?list<string>  $nombresAsignaturasPermitidas
     * @return array<string, list<array<string, mixed>>>
     */
    private function historialAnualEstudiantes(
        Collection $estudianteIds,
        int $anioActual,
        bool $incluirAsistencia,
        ?array $nombresAsignaturasPermitidas = null
    ): array {
        if ($estudianteIds->isEmpty()) {
            return [];
        }

        $matriculasPrevias = DB::table('matriculas')
            ->join('cursos', 'matriculas.curso_id', '=', 'cursos.id')
            ->whereIn('matriculas.estudiante_id', $estudianteIds->all())
            ->where('cursos.anioEscolar', '!=', $anioActual)
            ->orderByDesc('cursos.anioEscolar')
            ->select(
                'matriculas.id as matricula_id',
                'matriculas.estudiante_id',
                'matriculas.estado',
                'matriculas.asistencia_pct',
                'cursos.anioEscolar',
                'cursos.nivel',
                'cursos.letra'
            )
            ->get();

        if ($matriculasPrevias->isEmpty()) {
            return [];
        }

        $matriculaIds = $matriculasPrevias->pluck('matricula_id')->all();
        $calificacionesPorMat = DB::table('calificaciones')
            ->join('asignatura_curso', 'calificaciones.asignatura_curso_id', '=', 'asignatura_curso.id')
            ->join('asignaturas', 'asignatura_curso.asignatura_id', '=', 'asignaturas.id')
            ->whereIn('calificaciones.matricula_id', $matriculaIds)
            ->whereBetween('calificaciones.valor', [1.0, 7.0])
            ->select(
                'calificaciones.matricula_id',
                'calificaciones.valor',
                'asignaturas.nombre as asignatura_nombre'
            )
            ->get()
            ->groupBy('matricula_id');

        $mapa = [];
        foreach ($matriculasPrevias as $mat) {
            $notas = $calificacionesPorMat->get($mat->matricula_id, collect());
            $porAsig = [];
            $valores = [];

            foreach ($notas as $nota) {
                $nombreAsig = trim((string) ($nota->asignatura_nombre ?? 'General')) ?: 'General';
                if ($nombresAsignaturasPermitidas !== null) {
                    $norm = Str::lower(Str::ascii($nombreAsig));
                    if (! in_array($norm, $nombresAsignaturasPermitidas, true)) {
                        continue;
                    }
                }
                $v = (float) $nota->valor;
                $valores[] = $v;
                $porAsig[$nombreAsig][] = $v;
            }

            $asignaturasRojas = [];
            foreach ($porAsig as $asig => $lista) {
                $promAsig = round(array_sum($lista) / count($lista), 1);
                if ($promAsig < 4.0) {
                    $asignaturasRojas[] = "{$asig} ({$promAsig})";
                }
            }

            $item = [
                'anio' => (int) $mat->anioEscolar,
                'curso' => "{$mat->nivel}° Medio {$mat->letra}",
                'estado' => (string) ($mat->estado ?? 'ACTIVO'),
                'promedio' => count($valores) > 0 ? round(array_sum($valores) / count($valores), 1) : null,
                'total_notas' => count($valores),
                'asignaturas_rojas' => $asignaturasRojas,
            ];

            if ($incluirAsistencia && is_numeric($mat->asistencia_pct)) {
                $item['asistencia_anual'] = round((float) $mat->asistencia_pct, 1);
            }

            $mapa[(string) $mat->estudiante_id][] = $item;
        }

        return $mapa;
    }
}
