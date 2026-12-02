<?php

namespace Tests\Support\E2E;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Ramsey\Uuid\Uuid;
use Tests\Fixtures\E2E\Academico\AcademicoReferencia;

final class PreparadorAcademico
{
    public function preparar(string $worker): array
    {
        $nombreConexion = config('database.default');
        $configuracion = config('database.connections.'.$nombreConexion, []);

        if (! Guardas::verificar(app()->environment(), config('e2e.enabled') === true, $configuracion)) {
            throw new LogicException('El modo E2E está desactivado.');
        }

        $baseEsperada = $worker === 'local' ? 'sape_e2e' : 'sape_e2e_worker_'.$worker;
        if ($configuracion['database'] !== $baseEsperada) {
            throw new LogicException('El worker no corresponde a la base E2E configurada.');
        }

        $conexion = DB::connection($nombreConexion);
        if ($conexion->selectOne('select current_database() as nombre', [], false)->nombre !== $baseEsperada) {
            throw new LogicException('La base conectada no coincide con la base de ensayo esperada.');
        }

        $datos = AcademicoReferencia::catalogo();
        $anio = $datos['year'];
        $id = static fn (string $tipo, string $clave): string => Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/$anio/$tipo/$clave")->toString();

        return $conexion->transaction(function () use ($conexion, $datos, $anio, $worker, $id): array {
            $conexion->selectOne('select pg_advisory_xact_lock(hashtext(?))', ['sape-e2e-academico'], false);
            $fechaIngreso = $anio.'-03-02';
            $fechas = ['created_at' => $fechaIngreso, 'updated_at' => $fechaIngreso];
            $cursos = [];
            $estudiantes = [];
            $apoderados = [];
            $materiasPorCurso = [];

            foreach ($datos['courses'] as $clave => $curso) {
                $cursos[$clave] = $id('curso', $clave);
                $this->guardar($conexion, 'cursos', $cursos[$clave], [
                    'nivel' => $curso['level'],
                    'letra' => $curso['letter'],
                    'anioEscolar' => $anio,
                ], $fechas);
            }

            foreach ($datos['subjects'] as $codigo => $nombre) {
                // Reutiliza la asignatura si el código ya existe en la base de ensayo.
                $conexion->table('asignaturas')->insertOrIgnore([
                    'id' => $id('asignatura', $codigo), 'codigo' => $codigo, 'nombre' => $nombre, ...$fechas,
                ]);
                $asignaturaId = $conexion->table('asignaturas')->where('codigo', $codigo)->sole()->id;

                foreach ($cursos as $clave => $cursoId) {
                    $materiasPorCurso[$clave][$codigo] = $id('asignatura-curso', "$clave/$codigo");
                    $this->guardar($conexion, 'asignatura_curso', $materiasPorCurso[$clave][$codigo], [
                        'asignatura_id' => $asignaturaId,
                        'curso_id' => $cursoId,
                        'ponderacion' => 1.0,
                        'activa' => true,
                    ], $fechas);
                }
            }

            foreach ($datos['students'] as $clave => $nombre) {
                $estudiantes[$clave] = $id('estudiante', $clave);
                $this->guardar($conexion, 'estudiantes', $estudiantes[$clave], [
                    'nombres' => $nombre,
                    'apellidos' => 'Ensayo SAPE',
                    'identificadorInterno' => "E2E-$worker-$clave",
                    'activo' => true,
                ], $fechas);
            }

            foreach ($datos['guardians'] as $clave => $apoderado) {
                $apoderados[$clave] = $id('apoderado', $clave);
                $this->guardar($conexion, 'apoderados', $apoderados[$clave], [
                    'nombre' => $apoderado['name'],
                    'correo' => $apoderado['email'],
                    'telefono' => null,
                    'telefonoVigente' => false,
                ], $fechas);
            }

            $matriculas = [];
            foreach ($datos['enrollments'] as $clave => $matricula) {
                $matriculas[$clave] = $id('matricula', $clave);
                $this->guardar($conexion, 'matriculas', $matriculas[$clave], [
                    'estudiante_id' => $estudiantes[$matricula['student']],
                    'curso_id' => $cursos[$matricula['course']],
                    'apoderado_id' => $matricula['guardian'] === null ? null : $apoderados[$matricula['guardian']],
                    'fechaIngreso' => $fechaIngreso,
                    'estado' => $matricula['status'],
                    'vigente' => $matricula['active'],
                    'asistencia_pct' => $matricula['attendance'],
                ], $fechas);
            }

            foreach ($datos['grades'] as $nota) {
                $matricula = $nota['enrollment'];
                $asignatura = $nota['subject'];
                $semestre = $nota['semester'];
                $curso = $datos['enrollments'][$matricula]['course'];
                $this->guardar($conexion, 'calificaciones', $id('nota', "$matricula/$asignatura/$semestre"), [
                    'matricula_id' => $matriculas[$matricula],
                    'asignatura_curso_id' => $materiasPorCurso[$curso][$asignatura],
                    'valor' => $nota['value'],
                    'ponderacion' => 1.0,
                    'evaluacion' => $nota['evaluation'],
                    'semestre' => $semestre,
                    'fecha' => $anio.($semestre === 1 ? '-05-15' : '-10-15'),
                ], $fechas);
            }

            return [
                'year' => $anio,
                'worker' => $worker,
                'courses' => $cursos,
                'students' => $estudiantes,
                'expected' => AcademicoReferencia::esperados(),
            ];
        });
    }

    private function guardar(Connection $conexion, string $tabla, string $id, array $campos, array $fechas): void
    {
        $conexion->table($tabla)->upsert(
            ['id' => $id, ...$campos, ...$fechas],
            ['id'],
            [...array_keys($campos), 'updated_at'],
        );
    }
}
