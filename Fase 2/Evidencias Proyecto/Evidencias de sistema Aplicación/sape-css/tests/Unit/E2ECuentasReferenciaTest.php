<?php

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\E2E\CuentasReferencia;

class E2ECuentasReferenciaTest extends TestCase
{
    #[DataProvider('perfilesEsperados')]
    public function test_define_el_estado_y_los_roles_oficiales_de_cada_cuenta(string $clave, array $roles, bool $verified): void
    {
        $cuentas = CuentasReferencia::catalogo('local');

        $this->assertArrayHasKey($clave, $cuentas);
        $this->assertSame($roles, $cuentas[$clave]['roles']);
        $this->assertSame($verified, $cuentas[$clave]['verified']);
        $this->assertNotSame('', $cuentas[$clave]['name']);
    }

    public static function perfilesEsperados(): array
    {
        return [
            'director' => ['director', ['Administrador'], true],
            'solo jefe' => ['jefe', ['Profesor Jefe'], true],
            'solo asignatura' => ['asignatura', ['Profesor de Asignatura'], true],
            'docente dual' => ['dual', ['Profesor Jefe', 'Profesor de Asignatura'], true],
            'sin carga' => ['sin_carga', ['Profesor de Asignatura'], true],
            'sin rol' => ['sin_rol', [], true],
            'no verificado' => ['no_verificado', [], false],
            'revocado' => ['revocado', [], true],
        ];
    }

    public function test_el_catalogo_es_reproducible_y_no_contiene_cuentas_adicionales(): void
    {
        $cuentas = CuentasReferencia::catalogo('local');

        $this->assertSame($cuentas, CuentasReferencia::catalogo('local'));
        $this->assertCount(8, $cuentas);
        $this->assertSame(array_keys(array_column(self::perfilesEsperados(), 0, 0)), array_keys($cuentas));
    }

    public function test_los_correos_son_sinteticos_unicos_y_separados_por_worker(): void
    {
        $locales = array_column(CuentasReferencia::catalogo('local'), 'email');
        $worker = array_column(CuentasReferencia::catalogo('1'), 'email');

        $this->assertCount(8, array_unique($locales));
        $this->assertCount(8, array_unique($worker));
        $this->assertSame([], array_values(array_intersect($locales, $worker)));
        foreach (array_merge($locales, $worker) as $email) {
            $this->assertNotFalse(filter_var($email, FILTER_VALIDATE_EMAIL));
            $this->assertStringEndsWith('@sape-e2e.test', $email);
        }
    }

    public function test_el_catalogo_no_incluye_contrasenas_hashes_ni_tokens(): void
    {
        foreach (CuentasReferencia::catalogo('local') as $cuenta) {
            foreach (['password', 'password_hash', 'remember_token', 'token'] as $campo) {
                $this->assertArrayNotHasKey($campo, $cuenta);
            }
        }
    }

    #[DataProvider('workersInvalidos')]
    public function test_rechaza_un_worker_invalido(string $worker): void
    {
        $this->expectException(InvalidArgumentException::class);

        CuentasReferencia::catalogo($worker);
    }

    public static function workersInvalidos(): array
    {
        return [
            'vacio' => [''],
            'cero' => ['0'],
            'negativo' => ['-1'],
            'cero inicial' => ['01'],
            'ruta' => ['../1'],
            'instruccion ajena' => ['1;whoami'],
        ];
    }
}
