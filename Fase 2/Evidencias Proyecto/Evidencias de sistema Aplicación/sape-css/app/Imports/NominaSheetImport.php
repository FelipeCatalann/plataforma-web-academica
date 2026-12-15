<?php

namespace App\Imports;

use App\Services\TemporadaEscolarService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class NominaSheetImport implements ToCollection, WithHeadingRow
{
    private const TAMANO_LOTE = 500;

    /**
     * @var array<string, array{curso_id: string, estudiante_id: string, matricula_id: string}|bool>
     */
    private array $matriculasPlanilla = [];

    /**
     * @var array<string, bool>
     */
    private array $cursosProcesados = [];

    public function __construct(private bool $soloCompletarAsistencia = false) {}

    public function incluyeMatricula(array $identidad): bool
    {
        return isset($this->matriculasPlanilla[$this->clave($identidad)]);
    }

    /**
     * @return array{curso_id: string, estudiante_id: string, matricula_id: string}|null
     */
    public function matriculaImportada(array $identidad): ?array
    {
        $registro = $this->matriculasPlanilla[$this->clave($identidad)] ?? null;

        return is_array($registro) ? $registro : null;
    }

    /**
     * @return list<string>
     */
    public function cursosProcesados(): array
    {
        return array_values(array_keys($this->cursosProcesados));
    }

    private function clave(array $identidad): string
    {
        return implode(':', $identidad['curso']).':'.$identidad['run'];
    }

    public function collection(Collection $rows): void
    {
        $this->matriculasPlanilla = [];
        $this->cursosProcesados = [];

        $rangoPermitido = app(TemporadaEscolarService::class)->rangoAniosPermitidos();
        $filasValidas = [];
        $clavesVistas = [];
        $cursosIdentidades = [];
        $runsUnicos = [];
        $correosUnicos = [];
        $telefonosUnicos = [];

        // 1. Validación y normalización en memoria respetando el orden exacto de las filas
        foreach ($rows as $indice => $row) {
            if ($row->filter(fn ($valor) => $valor !== null && $valor !== '')->isEmpty()) {
                continue;
            }

            $numero = $indice + 2;
            $identidad = IdentidadSyscol::datos($row, 'NOMINA', $numero, $rangoPermitido);
            $runToken = $identidad['run'];
            $asistencia = $this->asistencia($row['asistencia_pct'] ?? null);
            $claveMatricula = $this->clave($identidad);
            $nombres = trim((string) ($row['nombres'] ?? ''));
            $apellidos = trim((string) ($row['apellidos'] ?? ''));

            if (isset($clavesVistas[$claveMatricula]) || $nombres === '' || $apellidos === '') {
                IdentidadSyscol::rechazar('NOMINA', $numero, 'Falta el nombre, el apellido o la matrícula está repetida en la planilla.');
            }
            $clavesVistas[$claveMatricula] = true;

            $telefonoApoderado = ! empty($row['telefono_apoderado']) ? trim((string) $row['telefono_apoderado']) : null;
            $correoApoderadoRaw = $row['correo_apoderado'] ?? $row['email_apoderado'] ?? null;
            $correoApoderado = ! empty($correoApoderadoRaw)
                ? strtolower(trim((string) $correoApoderadoRaw))
                : null;
            if ($correoApoderado !== null && ! filter_var($correoApoderado, FILTER_VALIDATE_EMAIL)) {
                $correoApoderado = null;
            }

            $claveCurso = IdentidadSyscol::claveCurso($identidad['curso']);
            $cursosIdentidades[$claveCurso] = $identidad['curso'];
            $runsUnicos[$runToken] = true;
            if ($correoApoderado !== null) {
                $correosUnicos[$correoApoderado] = true;
            }
            if ($telefonoApoderado !== null) {
                $telefonosUnicos[$telefonoApoderado] = true;
            }

            $filasValidas[] = [
                'numero' => $numero,
                'clave_matricula' => $claveMatricula,
                'clave_curso' => $claveCurso,
                'curso' => $identidad['curso'],
                'run' => $runToken,
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'asistencia' => $asistencia,
                'telefono_apoderado' => $telefonoApoderado,
                'correo_apoderado' => $correoApoderado,
                'retirado' => ! empty($row['fecha_retiro']),
                'fecha_incorporacion' => $row['fecha_incorporacion'] ?? null,
            ];
        }

        if ($filasValidas === []) {
            return;
        }

        $now = now();

        // 2. Precarga en lote de cursos existentes
        $cursosExistentes = [];
        $cursosDuplicados = [];
        $cursosEnBd = DB::table('cursos')
            ->where(function ($query) use ($cursosIdentidades) {
                foreach ($cursosIdentidades as $cursoIdData) {
                    $query->orWhere(function ($sub) use ($cursoIdData) {
                        $sub->where('anioEscolar', $cursoIdData['anioEscolar'])
                            ->where('nivel', $cursoIdData['nivel'])
                            ->where('letra', $cursoIdData['letra']);
                    });
                }
            })
            ->get(['id', 'anioEscolar', 'nivel', 'letra']);

        foreach ($cursosEnBd as $cursoBd) {
            $claveCurso = IdentidadSyscol::claveCurso([
                'anioEscolar' => (int) $cursoBd->anioEscolar,
                'nivel' => (string) $cursoBd->nivel,
                'letra' => (string) $cursoBd->letra,
            ]);
            if (isset($cursosExistentes[$claveCurso])) {
                $cursosDuplicados[$claveCurso] = true;
            } else {
                $cursosExistentes[$claveCurso] = (string) $cursoBd->id;
            }
        }

        // Modo solo completar asistencia (reimportación de archivo ya procesado)
        if ($this->soloCompletarAsistencia) {
            $this->completarAsistenciasEnLote($filasValidas, $cursosExistentes, $cursosDuplicados, array_keys($runsUnicos), $now);

            return;
        }

        // 3. Precarga en lote de estudiantes, apoderados y matrículas existentes
        $estudiantesPorRun = [];
        foreach (array_chunk(array_keys($runsUnicos), self::TAMANO_LOTE) as $loteRuns) {
            $encontrados = DB::table('estudiantes')
                ->whereIn('identificadorInterno', $loteRuns)
                ->get(['id', 'identificadorInterno']);
            foreach ($encontrados as $est) {
                $estudiantesPorRun[(string) $est->identificadorInterno] = (string) $est->id;
            }
        }

        $apoderadosPorCorreo = [];
        $apoderadosPorTelefono = [];
        if ($correosUnicos !== [] || $telefonosUnicos !== []) {
            $listaCorreos = array_keys($correosUnicos);
            $listaTelefonos = array_keys($telefonosUnicos);
            $apoderadosVistos = [];

            foreach (array_chunk($listaCorreos, self::TAMANO_LOTE) as $loteCorreos) {
                $filasAp = DB::table('apoderados')
                    ->whereIn('correo', $loteCorreos)
                    ->get(['id', 'correo', 'telefono']);
                foreach ($filasAp as $ap) {
                    $apoderadosVistos[(string) $ap->id] = $ap;
                }
            }
            foreach (array_chunk($listaTelefonos, self::TAMANO_LOTE) as $loteTelefonos) {
                $filasAp = DB::table('apoderados')
                    ->whereIn('telefono', $loteTelefonos)
                    ->get(['id', 'correo', 'telefono']);
                foreach ($filasAp as $ap) {
                    $apoderadosVistos[(string) $ap->id] = $ap;
                }
            }

            foreach ($apoderadosVistos as $ap) {
                $registro = (object) [
                    'id' => (string) $ap->id,
                    'correo' => $ap->correo !== null ? strtolower(trim((string) $ap->correo)) : null,
                    'telefono' => $ap->telefono !== null ? trim((string) $ap->telefono) : null,
                    'es_nuevo' => false,
                ];
                if ($registro->correo !== null && $registro->correo !== '' && ! isset($apoderadosPorCorreo[$registro->correo])) {
                    $apoderadosPorCorreo[$registro->correo] = $registro;
                }
                if ($registro->telefono !== null && $registro->telefono !== '') {
                    $apoderadosPorTelefono[$registro->telefono][] = $registro;
                }
            }
        }

        $matriculasPorPar = [];
        $matriculasDuplicadas = [];
        $cursoIdsExistentes = array_values($cursosExistentes);
        $estudianteIdsExistentes = array_values($estudiantesPorRun);
        if ($cursoIdsExistentes !== [] && $estudianteIdsExistentes !== []) {
            foreach (array_chunk($estudianteIdsExistentes, self::TAMANO_LOTE) as $loteEstIds) {
                $filasMat = DB::table('matriculas')
                    ->whereIn('curso_id', $cursoIdsExistentes)
                    ->whereIn('estudiante_id', $loteEstIds)
                    ->get(['id', 'curso_id', 'estudiante_id', 'apoderado_id', 'vigente', 'asistencia_pct']);

                foreach ($filasMat as $mat) {
                    $par = "{$mat->curso_id}:{$mat->estudiante_id}";
                    if (isset($matriculasPorPar[$par])) {
                        $matriculasDuplicadas[$par] = true;
                    } else {
                        $matriculasPorPar[$par] = $mat;
                    }
                }
            }
        }

        // 4. Resolución en memoria de inserciones y actualizaciones
        $cursosNuevos = [];
        $apoderadosNuevos = [];
        $apoderadosNuevosIndices = [];
        $apoderadosCorreoActualizar = [];
        $estudiantesNuevos = [];
        $matriculasNuevas = [];
        $matriculasActualizar = [];

        foreach ($filasValidas as $fila) {
            $claveCurso = $fila['clave_curso'];
            if (isset($cursosDuplicados[$claveCurso])) {
                IdentidadSyscol::rechazar('NOMINA', $fila['numero'], 'El año, grado y letra coinciden con más de un curso.');
            }

            if (isset($cursosExistentes[$claveCurso])) {
                $cursoId = $cursosExistentes[$claveCurso];
            } else {
                $cursoId = (string) Str::uuid();
                $cursosExistentes[$claveCurso] = $cursoId;
                $cursosNuevos[] = [
                    'id' => $cursoId,
                    ...$fila['curso'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            $this->cursosProcesados[$cursoId] = true;

            // Apoderado (respetando la regla de no colisionar por teléfono cuando el correo difiere)
            $apoderadoId = null;
            $correoApoderado = $fila['correo_apoderado'];
            $telefonoApoderado = $fila['telefono_apoderado'];
            if ($correoApoderado || $telefonoApoderado) {
                $apoderado = $correoApoderado ? ($apoderadosPorCorreo[$correoApoderado] ?? null) : null;
                if (! $apoderado && $telefonoApoderado && isset($apoderadosPorTelefono[$telefonoApoderado])) {
                    foreach ($apoderadosPorTelefono[$telefonoApoderado] as $candidato) {
                        if ($correoApoderado !== null && ! empty($candidato->correo)) {
                            continue;
                        }
                        $apoderado = $candidato;
                        break;
                    }
                }

                if (! $apoderado) {
                    $apoderadoId = (string) Str::uuid();
                    $nuevoRegistro = (object) [
                        'id' => $apoderadoId,
                        'correo' => $correoApoderado,
                        'telefono' => $telefonoApoderado,
                        'es_nuevo' => true,
                    ];
                    $apoderadosNuevosIndices[$apoderadoId] = count($apoderadosNuevos);
                    $apoderadosNuevos[] = [
                        'id' => $apoderadoId,
                        'nombre' => 'Apoderado no registrado',
                        'correo' => $correoApoderado,
                        'telefono' => $telefonoApoderado,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if ($correoApoderado !== null) {
                        $apoderadosPorCorreo[$correoApoderado] = $nuevoRegistro;
                    }
                    if ($telefonoApoderado !== null) {
                        $apoderadosPorTelefono[$telefonoApoderado][] = $nuevoRegistro;
                    }
                } else {
                    $apoderadoId = $apoderado->id;
                    if ($correoApoderado && empty($apoderado->correo)) {
                        $apoderado->correo = $correoApoderado;
                        $apoderadosPorCorreo[$correoApoderado] = $apoderado;
                        if ($apoderado->es_nuevo) {
                            $apoderadosNuevos[$apoderadosNuevosIndices[$apoderadoId]]['correo'] = $correoApoderado;
                        } else {
                            $apoderadosCorreoActualizar[$apoderadoId] = $correoApoderado;
                        }
                    }
                }
            }

            // Estudiante
            $runToken = $fila['run'];
            if (isset($estudiantesPorRun[$runToken])) {
                $estudianteId = $estudiantesPorRun[$runToken];
            } else {
                $estudianteId = (string) Str::uuid();
                $estudiantesPorRun[$runToken] = $estudianteId;
                $estudiantesNuevos[] = [
                    'id' => $estudianteId,
                    'nombres' => $fila['nombres'],
                    'apellidos' => $fila['apellidos'],
                    'identificadorInterno' => $runToken,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // Matrícula
            $parMatricula = "{$cursoId}:{$estudianteId}";
            if (isset($matriculasDuplicadas[$parMatricula])) {
                IdentidadSyscol::rechazar('NOMINA', $fila['numero'], 'El estudiante tiene más de una matrícula en ese curso.');
            }

            $matriculaExistente = $matriculasPorPar[$parMatricula] ?? null;
            $retirado = $fila['retirado'];
            $asistencia = $fila['asistencia'];

            if (! $matriculaExistente) {
                $matriculaId = (string) Str::uuid();
                $fechaIngreso = $this->parsearFechaIngreso($fila['fecha_incorporacion'], $fila['curso']['anioEscolar']);
                $matriculasNuevas[] = [
                    'id' => $matriculaId,
                    'estudiante_id' => $estudianteId,
                    'curso_id' => $cursoId,
                    'apoderado_id' => $apoderadoId,
                    'fechaIngreso' => $fechaIngreso,
                    'estado' => $retirado ? 'RETIRADO' : 'ACTIVO',
                    'vigente' => ! $retirado,
                    'asistencia_pct' => $asistencia,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $matriculasPorPar[$parMatricula] = (object) [
                    'id' => $matriculaId,
                    'curso_id' => $cursoId,
                    'estudiante_id' => $estudianteId,
                    'apoderado_id' => $apoderadoId,
                    'vigente' => ! $retirado,
                    'asistencia_pct' => $asistencia,
                ];
            } else {
                $matriculaId = (string) $matriculaExistente->id;
                $cambios = [];
                if ($retirado && $matriculaExistente->vigente) {
                    $cambios = ['estado' => 'RETIRADO', 'vigente' => false];
                }
                if ($asistencia !== null && (float) ($matriculaExistente->asistencia_pct ?? -1) !== $asistencia) {
                    $cambios['asistencia_pct'] = $asistencia;
                }
                if ($apoderadoId !== null && $matriculaExistente->apoderado_id !== $apoderadoId) {
                    $cambios['apoderado_id'] = $apoderadoId;
                }
                if ($cambios !== []) {
                    $matriculasActualizar[] = ['id' => $matriculaId, 'cambios' => $cambios];
                }
            }

            $this->matriculasPlanilla[$fila['clave_matricula']] = [
                'curso_id' => $cursoId,
                'estudiante_id' => $estudianteId,
                'matricula_id' => $matriculaId,
            ];
        }

        // 5. Escritura por lotes respetando dependencias de llaves foráneas
        foreach (array_chunk($cursosNuevos, self::TAMANO_LOTE) as $lote) {
            DB::table('cursos')->insert($lote);
        }
        foreach (array_chunk($apoderadosNuevos, self::TAMANO_LOTE) as $lote) {
            DB::table('apoderados')->insert($lote);
        }
        foreach ($apoderadosCorreoActualizar as $apoderadoId => $correoNuevo) {
            DB::table('apoderados')
                ->where('id', $apoderadoId)
                ->update(['correo' => $correoNuevo, 'updated_at' => $now]);
        }
        foreach (array_chunk($estudiantesNuevos, self::TAMANO_LOTE) as $lote) {
            DB::table('estudiantes')->insert($lote);
        }
        foreach (array_chunk($matriculasNuevas, self::TAMANO_LOTE) as $lote) {
            DB::table('matriculas')->insert($lote);
        }
        foreach ($matriculasActualizar as $actualizacion) {
            DB::table('matriculas')
                ->where('id', $actualizacion['id'])
                ->update([...$actualizacion['cambios'], 'updated_at' => $now]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $filasValidas
     * @param  array<string, string>  $cursosExistentes
     * @param  array<string, bool>  $cursosDuplicados
     * @param  list<string>  $runs
     */
    private function completarAsistenciasEnLote(
        array $filasValidas,
        array $cursosExistentes,
        array $cursosDuplicados,
        array $runs,
        mixed $now
    ): void {
        $estudiantesPorRun = [];
        foreach (array_chunk($runs, self::TAMANO_LOTE) as $loteRuns) {
            $encontrados = DB::table('estudiantes')
                ->whereIn('identificadorInterno', $loteRuns)
                ->get(['id', 'identificadorInterno']);
            foreach ($encontrados as $est) {
                $estudiantesPorRun[(string) $est->identificadorInterno] = (string) $est->id;
            }
        }

        $matriculasSinAsistencia = [];
        $cursoIds = array_values($cursosExistentes);
        $estudianteIds = array_values($estudiantesPorRun);
        if ($cursoIds !== [] && $estudianteIds !== []) {
            foreach (array_chunk($estudianteIds, self::TAMANO_LOTE) as $loteEstIds) {
                $filasMat = DB::table('matriculas')
                    ->whereIn('curso_id', $cursoIds)
                    ->whereIn('estudiante_id', $loteEstIds)
                    ->whereNull('asistencia_pct')
                    ->get(['id', 'curso_id', 'estudiante_id']);
                foreach ($filasMat as $mat) {
                    $matriculasSinAsistencia["{$mat->curso_id}:{$mat->estudiante_id}"][] = (string) $mat->id;
                }
            }
        }

        foreach ($filasValidas as $fila) {
            $claveCurso = $fila['clave_curso'];
            if (isset($cursosDuplicados[$claveCurso])) {
                IdentidadSyscol::rechazar('NOMINA', $fila['numero'], 'El año, grado y letra coinciden con más de un curso.');
            }
            $this->matriculasPlanilla[$fila['clave_matricula']] = true;

            $cursoId = $cursosExistentes[$claveCurso] ?? null;
            $estudianteId = $estudiantesPorRun[$fila['run']] ?? null;
            if (! $cursoId || ! $estudianteId || $fila['asistencia'] === null) {
                continue;
            }

            $idsActualizar = $matriculasSinAsistencia["{$cursoId}:{$estudianteId}"] ?? [];
            if ($idsActualizar !== []) {
                DB::table('matriculas')
                    ->whereIn('id', $idsActualizar)
                    ->whereNull('asistencia_pct')
                    ->update(['asistencia_pct' => $fila['asistencia'], 'updated_at' => $now]);
            }
        }
    }

    private function parsearFechaIngreso(mixed $valor, int $anioEscolar): string
    {
        if (empty($valor)) {
            return $anioEscolar.'-01-01';
        }
        if (is_numeric($valor)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject($valor))->toDateString();
        }
        $fechaTexto = trim((string) $valor);
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $fechaTexto, $m) === 1) {
            return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
        }

        return Carbon::parse($fechaTexto)->toDateString();
    }

    private function asistencia(mixed $valor): ?float
    {
        $valor = str_replace(',', '.', trim(rtrim(trim((string) $valor), '%')));
        if (! is_numeric($valor) || (float) $valor < 0 || (float) $valor > 100) {
            return null;
        }

        return round((float) $valor, 2);
    }
}
