<?php

namespace Tests\Unit;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\E2E\Guardas;

/**
 * T05 del anexo Cypress: autorizar el entorno antes de preparar o restaurar datos.
 * Solo usa configuraciones en memoria; no arranca Laravel ni abre conexiones.
 */
class E2EGuardasTest extends TestCase
{
    #[DataProvider('basesPermitidas')]
    public function test_autoriza_testing_con_bandera_y_base_e2e_permitida(string $database): void
    {
        $this->assertTrue(Guardas::verificar('testing', true, self::conexion([
            'database' => $database,
        ])));
    }

    public static function basesPermitidas(): array
    {
        return [
            'base local dedicada' => ['sape_e2e'],
            'primer worker aislado' => ['sape_e2e_worker_1'],
            'segundo worker aislado' => ['sape_e2e_worker_2'],
        ];
    }

    #[DataProvider('entornosConModoDesactivado')]
    public function test_bandera_desactivada_no_habilita_soporte_e2e(string $entorno): void
    {
        $this->assertFalse(Guardas::verificar($entorno, false, self::conexion([
            'database' => 'sape_ajena_al_ensayo',
            'url' => 'pgsql://usuario_ficticio@127.0.0.1/sape_ajena_al_ensayo',
        ])));
    }

    public static function entornosConModoDesactivado(): array
    {
        return [
            'aplicacion en produccion' => ['production'],
            'desarrollo habitual' => ['local'],
            'otras pruebas sin modo e2e' => ['testing'],
        ];
    }

    #[DataProvider('entornosNoPermitidos')]
    public function test_rechaza_activacion_fuera_de_testing(string $entorno): void
    {
        $this->expectException(LogicException::class);

        Guardas::verificar($entorno, true, self::conexion());
    }

    public static function entornosNoPermitidos(): array
    {
        return [
            'produccion' => ['production'],
            'desarrollo' => ['local'],
            'preproduccion' => ['staging'],
            'entorno no identificado' => [''],
        ];
    }

    #[DataProvider('conexionesNoPermitidas')]
    public function test_rechaza_conexion_ajena_o_ambigua_antes_de_preparar_datos(array $cambios): void
    {
        $this->expectException(LogicException::class);

        Guardas::verificar('testing', true, self::conexion($cambios));
    }

    public static function conexionesNoPermitidas(): array
    {
        return [
            'base ajena' => [['database' => 'sape_ajena_al_ensayo']],
            'base phpunit habitual' => [['database' => 'sape_test']],
            'base administrativa postgres' => [['database' => 'postgres']],
            'base vacia' => [['database' => '']],
            'base no declarada' => [['database' => null]],
            'nombre que solo comparte prefijo' => [['database' => 'sape_e2e_respaldo']],
            'sufijo posterior al worker' => [['database' => 'sape_e2e_worker_1_operativa']],
            'worker cero no valido' => [['database' => 'sape_e2e_worker_0']],
            'nombre con espacios' => [['database' => ' sape_e2e ']],
            'otro motor' => [['driver' => 'sqlite']],
            'motor mysql' => [['driver' => 'mysql']],
            'url puede reemplazar el destino declarado' => [[
                'url' => 'pgsql://usuario_ficticio@127.0.0.1/sape_ajena_al_ensayo',
            ]],
            'conexion de lectura alternativa' => [[
                'read' => ['database' => 'sape_ajena_al_ensayo'],
            ]],
            'conexion de escritura alternativa' => [[
                'write' => ['database' => 'sape_ajena_al_ensayo'],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function conexion(array $cambios = []): array
    {
        return array_replace([
            'driver' => 'pgsql',
            'database' => 'sape_e2e',
            'host' => '127.0.0.1',
            'port' => '5432',
            'url' => null,
        ], $cambios);
    }
}
