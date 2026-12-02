<?php

namespace Tests\Support\E2E;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Fixtures\E2E\CuentasReferencia;

final class PreparadorAcademico
{
    public static function preparar(string $worker): array
    {
        $cuentas = CuentasReferencia::catalogo($worker);
        $jefe = DB::table('users')->where('email', $cuentas['jefe']['email'])->sole();
        $profesor = DB::table('users')->where('email', $cuentas['asignatura']['email'])->sole();
        $ahora = now();
        $fechas = ['created_at' => $ahora, 'updated_at' => $ahora];
        $cursoId = (string) Str::uuid();
        DB::table('cursos')->insert([
            'id' => $cursoId, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2026,
            'profesor_jefe_id' => $jefe->id, ...$fechas,
        ]);

        $asignaturaId = (string) Str::uuid();
        $asignacionId = (string) Str::uuid();
        DB::table('asignaturas')->insert([
            'id' => $asignaturaId, 'codigo' => 'E2E-MAT', 'nombre' => 'Matemática', ...$fechas,
        ]);
        DB::table('asignatura_curso')->insert([
            'id' => $asignacionId, 'curso_id' => $cursoId, 'asignatura_id' => $asignaturaId,
            'profesor_id' => $profesor->id, ...$fechas,
        ]);

        $estudianteId = (string) Str::uuid();
        $retiradoId = (string) Str::uuid();
        $apellido = 'Ensayo SAPE';
        $alumnos = [
            [$estudianteId, 'Lucía', true],
            [$retiradoId, 'Alex', false],
        ];
        foreach ($alumnos as [$id, $nombre, $vigente]) {
            DB::table('estudiantes')->insert([
                'id' => $id, 'nombres' => $nombre, 'apellidos' => $apellido,
                'identificadorInterno' => "E2E-$worker-$id", ...$fechas,
            ]);
            $matricula = (string) Str::uuid();
            DB::table('matriculas')->insert([
                'id' => $matricula, 'estudiante_id' => $id, 'curso_id' => $cursoId,
                'fechaIngreso' => '2026-03-02', 'estado' => $vigente ? 'ACTIVO' : 'RETIRADO',
                'vigente' => $vigente, ...$fechas,
            ]);
            DB::table('calificaciones')->insert([
                'id' => (string) Str::uuid(), 'matricula_id' => $matricula, 'asignatura_curso_id' => $asignacionId,
                'valor' => 3.5, 'ponderacion' => 1, 'evaluacion' => 'Ensayo', 'semestre' => 1,
                'fecha' => '2026-05-15', ...$fechas,
            ]);
        }

        return [
            'cursoId' => $cursoId,
            'curso' => '1° Medio A',
            'estudianteId' => $estudianteId,
            'nombre' => "Lucía $apellido",
            'retirado' => "Alex $apellido",
        ];
    }
}
