<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\E2E\CuentasReferencia;
use Tests\Support\E2E\Guardas;
use Tests\Support\E2E\PreparadorCuentas;
use Tests\TestCase;

#[Group('e2e-fixtures')]
class E2ECuentasReferenciaPersistenciaTest extends TestCase
{
    private const MARCADOR = 'MARCADOR_FICTICIO_PARA_CUENTAS_E2E';

    protected function setUp(): void
    {
        parent::setUp();

        if (config('e2e.enabled') !== true) {
            $this->markTestSkipped('Requiere el perfil E2E y PostgreSQL de ensayo preparado.');
        }

        Guardas::verificar($this->app->environment(), true, config('database.connections.'.config('database.default')));

        // Esta suite solo admite conexiones permitidas, incluso si cambia la configuración.
        $this->app['db']->extend('pgsql', function (array $configuracion, string $nombre) {
            Guardas::verificar($this->app->environment(), true, $configuracion);

            return $this->app['db.factory']->make($configuracion, $nombre);
        });
        $conexion = $this->app['db']->connection();
        $this->assertSame('sape_e2e', $conexion->selectOne('select current_database() as nombre')->nombre);
        $conexion->beginTransaction();
        $this->beforeApplicationDestroyed(static function () use ($conexion): void {
            while ($conexion->transactionLevel() > 0) {
                $conexion->rollBack();
            }
        });
    }

    public function test_prepara_las_ocho_cuentas_con_roles_y_verificacion_correctos(): void
    {
        $manifest = $this->preparador()->preparar('local', self::MARCADOR);
        $catalogo = CuentasReferencia::catalogo('local');

        $this->assertSame('local', $manifest['worker']);
        $this->assertCount(8, $manifest['accounts']);
        foreach ($catalogo as $clave => $esperado) {
            $user = User::where('email', $esperado['email'])->sole();
            $this->assertSame($esperado['name'], $user->name);
            $this->assertSame($esperado['verified'], $user->email_verified_at !== null);
            $this->assertEqualsCanonicalizing($esperado['roles'], $user->getRoleNames()->all(), $clave);
            $this->assertTrue(Hash::check(self::MARCADOR, $user->password));
            $this->assertNotSame(self::MARCADOR, $user->getRawOriginal('password'));
        }
        foreach (['sin_carga', 'revocado'] as $clave) {
            $user = User::where('email', $catalogo[$clave]['email'])->sole();
            $this->assertFalse($user->cursos()->exists());
            $this->assertFalse($user->jefaturas()->exists());
        }
    }

    public function test_repetir_la_preparacion_no_duplica_cuentas_ni_roles(): void
    {
        $primero = $this->preparador()->preparar('local', self::MARCADOR);
        $segundo = $this->preparador()->preparar('local', self::MARCADOR);

        $this->assertSame(array_column($primero['accounts'], 'id'), array_column($segundo['accounts'], 'id'));
        $correos = array_column(CuentasReferencia::catalogo('local'), 'email');
        $this->assertSame(8, User::whereIn('email', $correos)->count());
        foreach (['Administrador', 'Profesor Jefe', 'Profesor de Asignatura'] as $rol) {
            $this->assertSame(1, Role::where('name', $rol)->where('guard_name', 'web')->count());
        }
    }

    public function test_no_modifica_una_cuenta_que_no_pertenece_al_fixture(): void
    {
        $this->preparador()->preparar('local', self::MARCADOR);
        $control = User::factory()->create(['email' => 'control@sape-e2e.test']);
        $control->assignRole('Administrador');
        $antes = $control->fresh()->getAttributes();

        $this->preparador()->preparar('local', self::MARCADOR);

        $this->assertTrue($antes === $control->fresh()->getAttributes(), 'La cuenta de control no debe cambiar.');
        $this->assertSame(['Administrador'], $control->fresh()->getRoleNames()->all());
    }

    public function test_el_manifiesto_omite_la_credencial_y_los_campos_privados(): void
    {
        $manifest = $this->preparador()->preparar('local', self::MARCADOR);
        $texto = json_encode($manifest, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString(self::MARCADOR, $texto);
        foreach ($manifest['accounts'] as $cuenta) {
            foreach (['password', 'password_hash', 'remember_token', 'token'] as $campo) {
                $this->assertArrayNotHasKey($campo, $cuenta);
            }
        }
    }

    public function test_restaurar_cuentas_corrige_roles_y_verificacion_alterados(): void
    {
        $this->preparador()->preparar('local', self::MARCADOR);
        $catalogo = CuentasReferencia::catalogo('local');
        User::where('email', $catalogo['asignatura']['email'])->sole()->assignRole('Administrador');
        User::where('email', $catalogo['sin_rol']['email'])->sole()->assignRole('Profesor Jefe');
        User::where('email', $catalogo['no_verificado']['email'])->update(['email_verified_at' => now()]);

        $this->preparador()->preparar('local', self::MARCADOR);

        $this->assertSame(['Profesor de Asignatura'], User::where('email', $catalogo['asignatura']['email'])->sole()->getRoleNames()->all());
        $this->assertSame([], User::where('email', $catalogo['sin_rol']['email'])->sole()->getRoleNames()->all());
        $this->assertNull(User::where('email', $catalogo['no_verificado']['email'])->sole()->email_verified_at);
    }

    public function test_rechaza_credencial_vacia_antes_de_hacer_consultas(): void
    {
        $preparador = $this->preparador();
        $queries = [];
        $this->app['db']->listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->expectException(InvalidArgumentException::class);

        try {
            $preparador->preparar('local', '');
        } finally {
            $this->assertSame([], $queries);
        }
    }

    public function test_rechaza_el_modo_revocado_antes_de_hacer_consultas(): void
    {
        $preparador = $this->preparador();
        config(['e2e.enabled' => false]);
        $queries = [];
        $this->app['db']->listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->expectException(LogicException::class);

        try {
            $preparador->preparar('local', self::MARCADOR);
        } finally {
            $this->assertSame([], $queries);
        }
    }

    public function test_rechaza_el_worker_ajeno_antes_de_hacer_consultas(): void
    {
        $preparador = $this->preparador();
        $queries = [];
        $this->app['db']->listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $this->expectException(LogicException::class);

        try {
            $preparador->preparar('2', self::MARCADOR);
        } finally {
            $this->assertSame([], $queries);
        }
    }

    private function preparador(): PreparadorCuentas
    {
        return $this->app->make(PreparadorCuentas::class);
    }
}
