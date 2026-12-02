<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Config\Repository;
use Illuminate\Console\Application as ArtisanApplication;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\E2E\Console\PrepararDatosCommand;

/**
 * T07 del anexo Cypress: comprobar el destino antes de preparar datos.
 * Contenedor en memoria; cualquier acceso a BD, migraciones o seeder falla.
 */
class E2EPrepararDatosCommandTest extends TestCase
{
    private const MARCADOR = 'MARCADOR_FICTICIO_SIN_VALOR_DE_CREDENCIAL';

    private Application $app;

    private Container $contenedorAnterior;

    private int $accionesDeDatos = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->contenedorAnterior = Container::getInstance();
        ArtisanApplication::forgetBootstrappers();
        $this->app = new Application(dirname(__DIR__, 2));
        $this->app->instance('env', 'testing');
        $this->app->instance('events', new Dispatcher($this->app));
        $this->app->instance('config', new Repository([
            'app' => ['name' => 'SAPE E2E', 'env' => 'testing'],
            'e2e' => ['enabled' => true, 'record_key' => self::MARCADOR],
            'database' => [
                'default' => 'pgsql',
                'connections' => [
                    'pgsql' => [
                        'driver' => 'pgsql',
                        'host' => '127.0.0.1',
                        'port' => '5432',
                        'database' => 'sape_e2e',
                        'username' => 'e2e_ficticio',
                        'password' => self::MARCADOR,
                        'url' => null,
                    ],
                ],
            ],
        ]));

        foreach (['db', 'db.connection', 'migrator', DatabaseSeeder::class] as $servicio) {
            $this->app->bind($servicio, function () {
                $this->accionesDeDatos++;

                throw new LogicException('El modo seco intentó acceder a datos.');
            });
        }
    }

    protected function tearDown(): void
    {
        try {
            $this->assertSame(0, $this->accionesDeDatos, 'No debe acceder a la base, migrar ni sembrar datos.');
        } finally {
            ArtisanApplication::forgetBootstrappers();
            Container::setInstance($this->contenedorAnterior);
            parent::tearDown();
        }
    }

    public function test_modo_seco_identifica_destino_escenario_y_worker_sin_cargar_datos(): void
    {
        $tester = $this->tester();

        $this->assertSame(Command::SUCCESS, $this->ejecutar($tester));
        $manifest = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('dry-run', $manifest['mode']);
        $this->assertSame('testing', $manifest['environment']);
        $this->assertSame('base', $manifest['scenario']);
        $this->assertSame('local', $manifest['worker']);
        $this->assertFalse($manifest['changes_applied']);
        $this->assertSame('pgsql', $manifest['target']['connection']);
        $this->assertSame('127.0.0.1', $manifest['target']['host']);
        $this->assertSame(5432, $manifest['target']['port']);
        $this->assertSame('sape_e2e', $manifest['target']['database']);
    }

    #[DataProvider('workersPermitidos')]
    public function test_modo_seco_identifica_el_worker_y_su_base_aislada(string $worker): void
    {
        $this->app['config']->set('database.connections.pgsql.database', 'sape_e2e_worker_'.$worker);
        $tester = $this->tester();

        $this->assertSame(Command::SUCCESS, $this->ejecutar($tester, ['--worker' => $worker]));
        $manifest = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($worker, $manifest['worker']);
        $this->assertSame('sape_e2e_worker_'.$worker, $manifest['target']['database']);
        $this->assertFalse($manifest['changes_applied']);
    }

    public static function workersPermitidos(): array
    {
        return ['primer worker' => ['1'], 'segundo worker' => ['2']];
    }

    public function test_la_salida_omite_credenciales_y_claves_de_configuracion(): void
    {
        $tester = $this->tester();

        $this->assertSame(Command::SUCCESS, $this->ejecutar($tester));
        $salida = $tester->getDisplay();
        $manifest = json_decode($salida, true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString(self::MARCADOR, $salida);
        $this->assertArrayNotHasKey('password', $manifest['target']);
        $this->assertArrayNotHasKey('url', $manifest['target']);
        $this->assertArrayNotHasKey('record_key', $manifest);
    }

    #[DataProvider('workersInvalidos')]
    public function test_rechaza_un_worker_invalido_antes_de_acceder_a_datos(string $worker): void
    {
        $tester = $this->tester();

        $this->assertNotSame(Command::SUCCESS, $this->ejecutar($tester, ['--worker' => $worker]));
        $this->assertStringContainsString('worker', strtolower($tester->getDisplay()));
    }

    public static function workersInvalidos(): array
    {
        return [
            'vacio' => [''],
            'cero' => ['0'],
            'negativo' => ['-1'],
            'cero inicial ambiguo' => ['01'],
            'ruta' => ['../1'],
            'instruccion ajena' => ['1;whoami'],
        ];
    }

    #[DataProvider('escenariosInvalidos')]
    public function test_rechaza_escenarios_no_declarados(string $scenario): void
    {
        $tester = $this->tester();

        $this->assertNotSame(Command::SUCCESS, $this->ejecutar($tester, ['--scenario' => $scenario]));
        $this->assertStringContainsString('escenario', strtolower($tester->getDisplay()));
    }

    public static function escenariosInvalidos(): array
    {
        return [
            'vacio' => [''],
            'escenario inexistente' => ['no_existe'],
            'ruta de configuracion' => ['../../.env'],
        ];
    }

    #[DataProvider('workersConBaseDistinta')]
    public function test_rechaza_un_worker_que_no_corresponde_a_la_base(string $database, string $worker): void
    {
        $this->app['config']->set('database.connections.pgsql.database', $database);
        $tester = $this->tester();

        $this->assertNotSame(Command::SUCCESS, $this->ejecutar($tester, ['--worker' => $worker]));
        $this->assertStringContainsString('worker', strtolower($tester->getDisplay()));
    }

    public static function workersConBaseDistinta(): array
    {
        return [
            'worker numerico con base local' => ['sape_e2e', '1'],
            'worker local con base numerica' => ['sape_e2e_worker_1', 'local'],
            'base de otro worker' => ['sape_e2e_worker_2', '1'],
        ];
    }

    #[DataProvider('configuracionesRevocadas')]
    public function test_revalida_las_guardas_al_ejecutarse_y_no_solo_al_registrar_el_comando(string $clave, mixed $valor): void
    {
        $tester = $this->tester();
        $this->app['config']->set($clave, $valor);

        $this->assertNotSame(Command::SUCCESS, $this->ejecutar($tester));
        $this->assertStringNotContainsString(self::MARCADOR, $tester->getDisplay());
        $this->assertNotSame('', trim($tester->getDisplay()));
    }

    public static function configuracionesRevocadas(): array
    {
        return [
            'bandera apagada' => ['e2e.enabled', false],
            'base ajena' => ['database.connections.pgsql.database', 'sape_test'],
            'url que cambia el destino' => ['database.connections.pgsql.url', 'pgsql://ficticio:'.self::MARCADOR.'@127.0.0.1/sape_ajena'],
        ];
    }

    public function test_rechaza_si_el_entorno_cambia_despues_de_crear_el_comando(): void
    {
        $tester = $this->tester();
        $this->app->instance('env', 'production');

        $this->assertNotSame(Command::SUCCESS, $this->ejecutar($tester));
        $this->assertStringContainsString('testing', $tester->getDisplay());
    }

    public function test_el_proveedor_registra_el_comando_en_el_modo_e2e_autorizado(): void
    {
        $this->app->register(AppServiceProvider::class);
        $artisan = new ArtisanApplication($this->app, $this->app['events'], 'ensayo');

        $this->assertTrue($artisan->has('e2e:preparar'));
    }

    public function test_el_comando_no_esta_disponible_cuando_el_modo_e2e_esta_desactivado(): void
    {
        $this->app['config']->set('e2e.enabled', false);
        $this->app->register(AppServiceProvider::class);
        $artisan = new ArtisanApplication($this->app, $this->app['events'], 'ensayo');

        $this->assertFalse($artisan->has('e2e:preparar'));
    }

    private function tester(): CommandTester
    {
        $comando = new PrepararDatosCommand;
        $comando->setLaravel($this->app);

        return new CommandTester($comando);
    }

    private function ejecutar(CommandTester $tester, array $opciones = []): int
    {
        return $tester->execute(array_replace(['--dry-run' => true], $opciones), ['interactive' => false]);
    }
}
