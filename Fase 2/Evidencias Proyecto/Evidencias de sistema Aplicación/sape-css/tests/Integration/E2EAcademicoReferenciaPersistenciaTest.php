<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\E2E\Guardas;
use Tests\Support\E2E\PreparadorAcademico;
use Tests\TestCase;

#[Group('e2e-fixtures')]
class E2EAcademicoReferenciaPersistenciaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (config('e2e.enabled') !== true) {
            $this->markTestSkipped('Requiere el perfil E2E y PostgreSQL de ensayo preparado.');
        }

        Guardas::verificar($this->app->environment(), true, config('database.connections.'.config('database.default')));
        $this->assertSame('sape_e2e', DB::selectOne('select current_database() as nombre')->nombre);
        $conexion = DB::connection();
        $conexion->beginTransaction();
        $this->beforeApplicationDestroyed(static function () use ($conexion): void {
            while ($conexion->transactionLevel() > 0) {
                $conexion->rollBack();
            }
        });
    }

    public function test_persiste_cursos_y_notas_con_la_matricula_y_asignatura_correctas(): void
    {
        $manifiesto = $this->app->make(PreparadorAcademico::class)->preparar('local');
        $this->assertSame(2026, $manifiesto['year']);
        $this->assertSame('local', $manifiesto['worker']);
        $this->assertSame(['1MA', '1MB'], array_keys($manifiesto['courses']));

        $cursoA = $manifiesto['courses']['1MA'];
        $cursoB = $manifiesto['courses']['1MB'];
        $this->assertDatabaseHas('cursos', ['id' => $cursoA, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2026]);
        $this->assertDatabaseHas('cursos', ['id' => $cursoB, 'nivel' => '1', 'letra' => 'B', 'anioEscolar' => 2026]);
        $matriculas = DB::table('matriculas')->whereIn('curso_id', [$cursoA, $cursoB]);
        $this->assertSame(6, (clone $matriculas)->count());
        $this->assertSame(5, (clone $matriculas)->where('vigente', true)->count());
        $this->assertSame(1, (clone $matriculas)->where('estado', 'RETIRADO')->where('vigente', false)->count());
        $this->assertSame(1, (clone $matriculas)->whereNull('asistencia_pct')->count());

        $notas = DB::table('calificaciones as n')
            ->join('matriculas as m', 'n.matricula_id', '=', 'm.id')
            ->join('asignatura_curso as ac', 'n.asignatura_curso_id', '=', 'ac.id')
            ->join('asignaturas as a', 'ac.asignatura_id', '=', 'a.id')
            ->whereIn('m.curso_id', [$cursoA, $cursoB]);
        $this->assertSame(13, (clone $notas)->count());
        $this->assertSame(0, (clone $notas)->whereColumn('ac.curso_id', '!=', 'm.curso_id')->count());
        $this->assertEqualsCanonicalizing(['MB', 'EXIMIDO'], (clone $notas)->where('n.valor', 0)->pluck('n.evaluacion')->all());
        $this->assertEqualsWithDelta(28.1, (float) (clone $notas)->where('m.curso_id', $cursoA)->sum('n.valor'), 0.001);
        $this->assertEqualsWithDelta(21.1, (float) (clone $notas)->where('m.curso_id', $cursoA)->where('m.vigente', true)->sum('n.valor'), 0.001);
        $this->assertEqualsWithDelta(22.0, (float) (clone $notas)->where('m.curso_id', $cursoB)->sum('n.valor'), 0.001);

        $this->assertSame([1.0, 2.8], (clone $notas)->where('m.curso_id', $cursoA)
            ->where('a.codigo', 'MAT')->whereIn('n.valor', [1.0, 2.8])
            ->orderBy('n.semestre')->pluck('n.valor')->map(static fn ($valor) => (float) $valor)->all());
    }

    public function test_relaciona_solo_contactos_ficticios_con_las_matriculas_que_los_tienen(): void
    {
        $manifiesto = $this->app->make(PreparadorAcademico::class)->preparar('local');
        $matriculas = DB::table('matriculas as m')
            ->leftJoin('apoderados as p', 'm.apoderado_id', '=', 'p.id')
            ->whereIn('m.curso_id', array_values($manifiesto['courses']));
        $this->assertGreaterThan(0, (clone $matriculas)->whereNull('m.apoderado_id')->count());
        $correos = (clone $matriculas)->whereNotNull('p.correo')->pluck('p.correo')->all();
        $this->assertNotEmpty($correos);
        foreach ($correos as $correo) {
            $this->assertStringEndsWith('@sape-e2e.test', $correo);
        }
    }

    public function test_repetir_la_preparacion_conserva_ids_y_no_duplica_matriculas_o_notas(): void
    {
        $preparador = $this->app->make(PreparadorAcademico::class);
        $primero = $preparador->preparar('local');
        $segundo = $preparador->preparar('local');

        $this->assertSame($primero['courses'], $segundo['courses']);
        $matriculas = DB::table('matriculas')->whereIn('curso_id', array_values($segundo['courses']));
        $this->assertSame(6, (clone $matriculas)->count());
        $this->assertSame(13, DB::table('calificaciones')->whereIn('matricula_id', $matriculas->select('id'))->count());
    }

    public function test_el_worker_de_otra_base_se_rechaza_antes_de_consultar(): void
    {
        $preparador = $this->app->make(PreparadorAcademico::class);
        $consultas = [];
        DB::listen(static function ($evento) use (&$consultas): void {
            $consultas[] = $evento->sql;
        });
        $this->expectException(LogicException::class);

        try {
            $preparador->preparar('2');
        } finally {
            $this->assertSame([], $consultas);
        }
    }
}
