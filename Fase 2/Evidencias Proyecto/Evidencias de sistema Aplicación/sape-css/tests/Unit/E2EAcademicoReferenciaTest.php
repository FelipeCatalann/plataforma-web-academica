<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Fixtures\E2E\Academico\AcademicoReferencia;

class E2EAcademicoReferenciaTest extends TestCase
{
    public function test_el_catalogo_usa_un_anio_fijo_y_referencias_validas(): void
    {
        $datos = AcademicoReferencia::catalogo();

        $this->assertSame($datos, AcademicoReferencia::catalogo());
        $this->assertSame(2026, $datos['year']);
        $this->assertSame(['1MA', '1MB'], array_keys($datos['courses']));
        $this->assertSame(['MAT', 'LEN'], array_keys($datos['subjects']));
        $this->assertCount(6, $datos['students']);
        $this->assertCount(6, $datos['enrollments']);
        $this->assertCount(13, $datos['grades']);

        foreach ($datos['enrollments'] as $matricula) {
            $this->assertArrayHasKey($matricula['student'], $datos['students']);
            $this->assertArrayHasKey($matricula['course'], $datos['courses']);
            if ($matricula['guardian'] !== null) {
                $this->assertArrayHasKey($matricula['guardian'], $datos['guardians']);
            }
        }

        foreach ($datos['grades'] as $nota) {
            $this->assertArrayHasKey($nota['enrollment'], $datos['enrollments']);
            $this->assertArrayHasKey($nota['subject'], $datos['subjects']);
            $this->assertContains($nota['semester'], [1, 2]);
        }
    }

    public function test_incluye_limites_retiro_y_evaluaciones_no_numericas(): void
    {
        $datos = AcademicoReferencia::catalogo();
        $notas = array_map('floatval', array_column($datos['grades'], 'value'));

        foreach ([1.0, 3.9, 4.0, 7.0] as $limite) {
            $this->assertContains($limite, $notas);
        }

        $noNumericas = array_filter($datos['grades'], static fn (array $nota): bool => (float) $nota['value'] === 0.0);
        $this->assertEqualsCanonicalizing(['MB', 'EXIMIDO'], array_column($noNumericas, 'evaluation'));
        $this->assertSame(['RETIRADO'], array_values(array_column(
            array_filter($datos['enrollments'], static fn (array $matricula): bool => ! $matricula['active']),
            'status',
        )));
    }

    public function test_las_asistencias_y_los_contactos_incluyen_ausencias_reales_de_dato(): void
    {
        $datos = AcademicoReferencia::catalogo();
        $asistencias = array_column($datos['enrollments'], 'attendance');

        $this->assertContains(null, $asistencias);
        $this->assertSame(92.5, (float) $datos['enrollments']['lucia']['attendance']);
        $this->assertNull($datos['enrollments']['sofia']['attendance']);
        $this->assertNull($datos['enrollments']['sofia']['guardian']);
        $this->assertNotEmpty($datos['guardians']);

        foreach ($datos['guardians'] as $apoderado) {
            if ($apoderado['email'] !== null) {
                $this->assertStringEndsWith('@sape-e2e.test', $apoderado['email']);
            }
        }

        $this->assertNotNull($datos['enrollments']['lucia']['guardian']);
        $this->assertNotNull($datos['guardians'][$datos['enrollments']['lucia']['guardian']]['email']);
    }

    public function test_el_manifiesto_contiene_los_resultados_calculados_a_mano_por_panel(): void
    {
        // Dirección. 1MA: 28,1 / 7 = 4,0. 1MB: 22 / 4 = 5,5.
        // Jefatura. 1MA activo: 21,1 / 6 = 3,5. Matemática activa: 11,6 / 4 = 2,9.
        // Mateo: Matemática 1,0 y 2,8 → 1,9. Lenguaje 4,0 → promedio general 3,0.
        // Lucía: Matemática 3,9 y Lenguaje 5,5 → 4,7. Alerta del jefe, fuera del riesgo de Dirección.
        $esperados = AcademicoReferencia::esperados();

        $this->assertSame([
            '1MA' => ['enrollments' => 4, 'grade_count' => 9, 'average' => 4.0],
            '1MB' => ['enrollments' => 2, 'grade_count' => 4, 'average' => 5.5],
        ], $esperados['director']['courses']);
        $this->assertSame([
            'enrollments' => 6,
            'grade_count' => 13,
            'average' => 4.8,
            'at_risk' => 1,
            'risk_percent' => 16.7,
        ], $esperados['director']['totals']);
        $this->assertSame(['mateo'], $esperados['director']['students_at_risk']);

        $this->assertSame(['lucia', 'mateo', 'sofia'], $esperados['jefe']['active_students']);
        $this->assertSame(['lucia', 'mateo'], $esperados['jefe']['students_in_alert']);
        $this->assertSame(3.5, $esperados['jefe']['average']);
        $this->assertSame(92.5, $esperados['jefe']['students']['lucia']['attendance']);
        $this->assertSame(['semester_1' => 1.0, 'semester_2' => 2.8], $esperados['jefe']['students']['mateo']['math']);
        $this->assertNull($esperados['jefe']['students']['sofia']['average']);
        $this->assertNull($esperados['jefe']['students']['sofia']['attendance']);
        $this->assertSame(['1MA' => 2.9, '1MB' => 5.5], $esperados['asignatura']['math_course_averages']);
    }

    public function test_las_notas_respaldan_el_oraculo_con_sumas_y_denominadores_fijos(): void
    {
        $datos = AcademicoReferencia::catalogo();
        $numericas = ['1MA' => [], '1MB' => []];
        $matematicasActivas = ['1MA' => [], '1MB' => []];
        $activas1MA = [];

        foreach ($datos['grades'] as $nota) {
            $matricula = $datos['enrollments'][$nota['enrollment']];
            $valor = (float) $nota['value'];
            if ($valor <= 0) {
                continue;
            }

            $numericas[$matricula['course']][] = $valor;
            if ($matricula['active'] && $matricula['course'] === '1MA') {
                $activas1MA[] = $valor;
            }
            if ($matricula['active'] && $nota['subject'] === 'MAT') {
                $matematicasActivas[$matricula['course']][] = $valor;
            }
        }

        foreach ([
            [$numericas['1MA'], 7, 28.1],
            [$numericas['1MB'], 4, 22.0],
            [$activas1MA, 6, 21.1],
            [$matematicasActivas['1MA'], 4, 11.6],
            [$matematicasActivas['1MB'], 2, 11.0],
        ] as [$notas, $conteo, $suma]) {
            $this->assertCount($conteo, $notas);
            $this->assertEqualsWithDelta($suma, array_sum($notas), 0.00001);
        }
    }
}
