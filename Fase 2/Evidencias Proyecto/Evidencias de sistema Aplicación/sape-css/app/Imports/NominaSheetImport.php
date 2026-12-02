<?php

namespace App\Imports;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class NominaSheetImport implements ToCollection, WithHeadingRow
{
    private array $matriculasPlanilla = [];

    private array $cursosProcesados = [];

    public function __construct(private bool $soloCompletarAsistencia = false) {}

    public function incluyeMatricula(array $identidad): bool
    {
        return isset($this->matriculasPlanilla[$this->clave($identidad)]);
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
        foreach ($rows as $indice => $row) {
            if ($row->filter(fn ($valor) => $valor !== null && $valor !== '')->isEmpty()) {
                continue;
            }

            $numero = $indice + 2;
            $identidad = IdentidadSyscol::datos($row, 'NOMINA', $numero);
            $runToken = $identidad['run'];
            $asistencia = $this->asistencia($row['asistencia_pct'] ?? null);
            if (
                $this->incluyeMatricula($identidad)
                || trim((string) ($row['nombres'] ?? '')) === ''
                || trim((string) ($row['apellidos'] ?? '')) === ''
            ) {
                IdentidadSyscol::rechazar('NOMINA', $numero, 'Falta el nombre, el apellido o la matrícula está repetida en la planilla.');
            }
            $this->matriculasPlanilla[$this->clave($identidad)] = true;
            $now = now();

            // Limpieza básica de texto
            $telefonoApoderado = ! empty($row['telefono_apoderado']) ? trim((string) $row['telefono_apoderado']) : null;
            $correoApoderadoRaw = $row['correo_apoderado'] ?? $row['email_apoderado'] ?? null;
            $correoApoderado = ! empty($correoApoderadoRaw)
                ? strtolower(trim((string) $correoApoderadoRaw))
                : null;
            if ($correoApoderado !== null && ! filter_var($correoApoderado, FILTER_VALIDATE_EMAIL)) {
                $correoApoderado = null;
            }

            // 1. Buscar o crear el Curso
            $curso = IdentidadSyscol::curso($identidad['curso'], 'NOMINA', $numero);

            if ($this->soloCompletarAsistencia) {
                if ($curso && $asistencia !== null) {
                    DB::table('matriculas')->where('curso_id', $curso->id)
                        ->whereIn('estudiante_id', DB::table('estudiantes')->where('identificadorInterno', $runToken)->select('id'))
                        ->whereNull('asistencia_pct')
                        ->update(['asistencia_pct' => $asistencia, 'updated_at' => $now]);
                }

                continue;
            }

            $cursoId = $curso ? $curso->id : (string) Str::uuid();

            if (! $curso) {
                DB::table('cursos')->insert([
                    'id' => $cursoId,
                    ...$identidad['curso'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->cursosProcesados[$cursoId] = true;

            // 2. Buscar o crear el Apoderado
            $apoderadoId = null;
            if ($correoApoderado || $telefonoApoderado) {
                $apoderado = $correoApoderado
                    ? DB::table('apoderados')->where('correo', $correoApoderado)->first()
                    : null;
                if (! $apoderado && $telefonoApoderado) {
                    $consultaTelefono = DB::table('apoderados')->where('telefono', $telefonoApoderado);
                    if ($correoApoderado !== null) {
                        // Evitar colisionar con otro apoderado que ya tiene un correo distinto asignado
                        $consultaTelefono->whereNull('correo');
                    }
                    $apoderado = $consultaTelefono->first();
                }
                $apoderadoId = $apoderado ? $apoderado->id : (string) Str::uuid();

                if (! $apoderado) {
                    DB::table('apoderados')->insert([
                        'id' => $apoderadoId,
                        'nombre' => 'Apoderado no registrado',
                        'correo' => $correoApoderado,
                        'telefono' => $telefonoApoderado,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } elseif ($correoApoderado && empty($apoderado->correo)) {
                    DB::table('apoderados')
                        ->where('id', $apoderado->id)
                        ->update(['correo' => $correoApoderado, 'updated_at' => $now]);
                }
            }

            // 3. Buscar o crear el Estudiante
            $estudiante = DB::table('estudiantes')->where('identificadorInterno', $runToken)->first();
            $estudianteId = $estudiante ? $estudiante->id : (string) Str::uuid();

            if (! $estudiante) {
                DB::table('estudiantes')->insert([
                    'id' => $estudianteId,
                    'nombres' => trim((string) ($row['nombres'] ?? '')),
                    'apellidos' => trim((string) ($row['apellidos'] ?? '')),
                    'identificadorInterno' => $runToken,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            // 4. Conectar todo en la Matrícula
            $matriculas = DB::table('matriculas')
                ->where('estudiante_id', $estudianteId)
                ->where('curso_id', $cursoId)
                ->limit(2)->get();
            if ($matriculas->count() > 1) {
                IdentidadSyscol::rechazar('NOMINA', $numero, 'El estudiante tiene más de una matrícula en ese curso.');
            }
            $matriculaExistente = $matriculas->first();
            $retirado = ! empty($row['fecha_retiro']);

            if (! $matriculaExistente) {
                // Formatear correctamente la fecha desde Excel
                $fechaIngreso = $identidad['curso']['anioEscolar'].'-01-01';
                if (! empty($row['fecha_incorporacion'])) {
                    if (is_numeric($row['fecha_incorporacion'])) {
                        $fechaIngreso = Carbon::instance(ExcelDate::excelToDateTimeObject($row['fecha_incorporacion']))->toDateString();
                    } else {
                        $fechaTexto = trim((string) $row['fecha_incorporacion']);
                        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $fechaTexto, $m) === 1) {
                            $fechaIngreso = Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
                        } else {
                            $fechaIngreso = Carbon::parse($fechaTexto)->toDateString();
                        }
                    }
                }

                DB::table('matriculas')->insert([
                    'id' => (string) Str::uuid(),
                    'estudiante_id' => $estudianteId,
                    'curso_id' => $cursoId,
                    'apoderado_id' => $apoderadoId,
                    'fechaIngreso' => $fechaIngreso,
                    'estado' => $retirado ? 'RETIRADO' : 'ACTIVO',
                    'vigente' => ! $retirado,
                    'asistencia_pct' => $asistencia,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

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
                DB::table('matriculas')->where('id', $matriculaExistente->id)
                    ->update([...$cambios, 'updated_at' => $now]);
            }
        }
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
