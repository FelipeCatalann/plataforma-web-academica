<?php

namespace App\Imports;

use App\Services\TemporadaEscolarService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class CalificacionesSheetImport implements ToCollection, WithHeadingRow
{
    private const TAMANO_LOTE = 500;

    public function __construct(private NominaSheetImport $nomina) {}

    public function collection(Collection $rows): void
    {
        $now = now();
        $rangoPermitido = app(TemporadaEscolarService::class)->rangoAniosPermitidos();
        $filasValidas = [];
        $codigosAsignaturas = [];
        $cursoIdsUnicos = [];
        $matriculaIdsUnicos = [];

        // 1. Validación estricta fila por fila en memoria (mismas reglas y mensajes exactos)
        foreach ($rows as $indice => $row) {
            if ($row->filter(fn ($valor) => $valor !== null && $valor !== '')->isEmpty()) {
                continue;
            }

            $numero = $indice + 2;
            $identidad = IdentidadSyscol::datos($row, 'CALIFICACIONES', $numero, $rangoPermitido);
            if (! $this->nomina->incluyeMatricula($identidad)) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'La matrícula de ese curso y año debe aparecer en la nómina de la planilla.');
            }

            $matriculaInfo = $this->nomina->matriculaImportada($identidad);
            if ($matriculaInfo === null) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'Se requiere una matrícula única para el estudiante, curso y año indicados.');
            }

            if (empty($row['cod_subsector']) || empty($row['subsector'])) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'Falta el código o nombre de la asignatura.');
            }

            // Validar regla de negocio de eximición
            $notaCruda = str_replace(',', '.', trim((string) ($row['nota_final'] ?? '')));
            $tieneNota = $notaCruda !== '';
            $tieneConceptual = ! empty($row['nota_conceptual']);
            $esEximido = (strtoupper((string) ($row['eximido'] ?? '')) === 'EX');

            if ((int) $tieneNota + (int) $tieneConceptual + (int) $esEximido === 0) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'Cada fila debe indicar una nota numérica, una evaluación conceptual o eximición.');
            }
            if ((int) $tieneNota + (int) $tieneConceptual + (int) $esEximido > 1) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'Indica solo un tipo de evaluación: nota, concepto o eximición.');
            }
            if ($tieneNota && (! is_numeric($notaCruda) || (float) $notaCruda < 1 || (float) $notaCruda > 7)) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'La calificación numérica debe estar entre 1 y 7.');
            }

            $semestreExcel = trim((string) ($row['semestre'] ?? ''));
            if (! in_array($semestreExcel, ['1', '2'], true)) {
                IdentidadSyscol::rechazar('CALIFICACIONES', $numero, 'El semestre debe ser 1 o 2.');
            }

            $codigoSubsector = (string) $row['cod_subsector'];
            $nombreSubsector = (string) $row['subsector'];
            if (! isset($codigosAsignaturas[$codigoSubsector])) {
                $codigosAsignaturas[$codigoSubsector] = $nombreSubsector;
            }

            $cursoIdsUnicos[$matriculaInfo['curso_id']] = true;
            $matriculaIdsUnicos[$matriculaInfo['matricula_id']] = true;

            $filasValidas[] = [
                'curso_id' => $matriculaInfo['curso_id'],
                'matricula_id' => $matriculaInfo['matricula_id'],
                'cod_subsector' => $codigoSubsector,
                'subsector' => $nombreSubsector,
                'valor' => is_numeric($notaCruda) ? (float) $notaCruda : 0.0,
                'evaluacion' => $esEximido ? 'EXIMIDO' : ($row['nota_conceptual'] ?? 'REGULAR'),
                'semestre' => (int) $semestreExcel,
            ];
        }

        if ($filasValidas === []) {
            return;
        }

        // 2. Resolver asignaturas en bloque (1 SELECT + 1 INSERT por lote)
        $asignaturasPorCodigo = [];
        foreach (array_chunk(array_keys($codigosAsignaturas), self::TAMANO_LOTE) as $loteCodigos) {
            $existentes = DB::table('asignaturas')
                ->whereIn('codigo', $loteCodigos)
                ->get(['id', 'codigo']);
            foreach ($existentes as $asig) {
                $asignaturasPorCodigo[(string) $asig->codigo] = (string) $asig->id;
            }
        }

        $asignaturasNuevas = [];
        foreach ($codigosAsignaturas as $codigo => $nombre) {
            if (! isset($asignaturasPorCodigo[$codigo])) {
                $asignaturaId = (string) Str::uuid();
                $asignaturasPorCodigo[$codigo] = $asignaturaId;
                $asignaturasNuevas[] = [
                    'id' => $asignaturaId,
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($asignaturasNuevas, self::TAMANO_LOTE) as $lote) {
            DB::table('asignaturas')->insert($lote);
        }

        // 3. Resolver asignatura_curso en bloque (preservando docentes preasignados por nombre)
        $asigCursoPorClave = [];
        $asigCursoPorNombre = [];
        $existentesAsigCurso = DB::table('asignatura_curso')
            ->join('asignaturas', 'asignatura_curso.asignatura_id', '=', 'asignaturas.id')
            ->whereIn('asignatura_curso.curso_id', array_keys($cursoIdsUnicos))
            ->orderByRaw('CASE WHEN asignatura_curso.profesor_id IS NOT NULL THEN 0 ELSE 1 END')
            ->get([
                'asignatura_curso.id',
                'asignatura_curso.curso_id',
                'asignatura_curso.asignatura_id',
                'asignaturas.nombre as asignatura_nombre',
            ]);

        foreach ($existentesAsigCurso as $ac) {
            $claveAc = "{$ac->curso_id}:{$ac->asignatura_id}";
            if (! isset($asigCursoPorClave[$claveAc])) {
                $asigCursoPorClave[$claveAc] = (string) $ac->id;
            }
            $nombreNorm = mb_strtolower(trim((string) $ac->asignatura_nombre));
            if ($nombreNorm !== '') {
                $claveNombre = "{$ac->curso_id}:{$nombreNorm}";
                if (! isset($asigCursoPorNombre[$claveNombre])) {
                    $asigCursoPorNombre[$claveNombre] = (string) $ac->id;
                }
            }
        }

        $asigCursoActualizar = [];
        $asigCursoNuevos = [];
        $paresPorLimpiar = [];
        $calificacionesNuevas = [];

        foreach ($filasValidas as $fila) {
            $cursoId = $fila['curso_id'];
            $asignaturaId = $asignaturasPorCodigo[$fila['cod_subsector']];
            $claveAc = "{$cursoId}:{$asignaturaId}";

            if (! isset($asigCursoPorClave[$claveAc])) {
                $nombreNorm = mb_strtolower(trim($fila['subsector']));
                $claveNombre = "{$cursoId}:{$nombreNorm}";

                if ($nombreNorm !== '' && isset($asigCursoPorNombre[$claveNombre])) {
                    $asigCursoId = $asigCursoPorNombre[$claveNombre];
                    $asigCursoPorClave[$claveAc] = $asigCursoId;
                    $asigCursoActualizar[$asigCursoId] = $asignaturaId;
                    unset($asigCursoPorNombre[$claveNombre]);
                } else {
                    $asigCursoId = (string) Str::uuid();
                    $asigCursoPorClave[$claveAc] = $asigCursoId;
                    $asigCursoNuevos[] = [
                        'id' => $asigCursoId,
                        'asignatura_id' => $asignaturaId,
                        'curso_id' => $cursoId,
                        'ponderacion' => 1.00,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            $asigCursoId = $asigCursoPorClave[$claveAc];
            $claveGrupo = "{$asigCursoId}:{$fila['semestre']}";
            $paresPorLimpiar[$claveGrupo][$fila['matricula_id']] = true;

            $calificacionesNuevas[] = [
                'id' => (string) Str::uuid(),
                'matricula_id' => $fila['matricula_id'],
                'asignatura_curso_id' => $asigCursoId,
                'valor' => $fila['valor'],
                'ponderacion' => 1.00,
                'evaluacion' => $fila['evaluacion'],
                'semestre' => $fila['semestre'],
                'fecha' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($asigCursoActualizar as $asigCursoId => $nuevoAsignaturaId) {
            DB::table('asignatura_curso')
                ->where('id', $asigCursoId)
                ->update([
                    'asignatura_id' => $nuevoAsignaturaId,
                    'updated_at' => $now,
                ]);
        }

        foreach (array_chunk($asigCursoNuevos, self::TAMANO_LOTE) as $lote) {
            DB::table('asignatura_curso')->insert($lote);
        }

        // 4. Reemplazo en lote de calificaciones previas (se omite si el curso es nuevo sin notas)
        $hayPrevias = false;
        foreach (array_chunk(array_keys($matriculaIdsUnicos), self::TAMANO_LOTE) as $loteMatIds) {
            if (DB::table('calificaciones')->whereIn('matricula_id', $loteMatIds)->exists()) {
                $hayPrevias = true;
                break;
            }
        }

        if ($hayPrevias) {
            foreach ($paresPorLimpiar as $claveGrupo => $mapaMatriculas) {
                [$asigCursoId, $semestre] = explode(':', $claveGrupo, 2);
                foreach (array_chunk(array_keys($mapaMatriculas), self::TAMANO_LOTE) as $loteMatriculas) {
                    DB::table('calificaciones')
                        ->where('asignatura_curso_id', $asigCursoId)
                        ->where('semestre', (int) $semestre)
                        ->whereIn('matricula_id', $loteMatriculas)
                        ->delete();
                }
            }
        }

        // 5. Inserción masiva de calificaciones en bloques de 500 filas
        foreach (array_chunk($calificacionesNuevas, self::TAMANO_LOTE) as $lote) {
            DB::table('calificaciones')->insert($lote);
        }
    }
}
