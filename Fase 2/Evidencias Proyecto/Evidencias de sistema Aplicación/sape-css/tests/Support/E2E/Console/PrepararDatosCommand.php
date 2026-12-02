<?php

namespace Tests\Support\E2E\Console;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\E2E\Guardas;
use Tests\Support\E2E\PreparadorAcademico;
use Tests\Support\E2E\PreparadorCuentas;

final class PrepararDatosCommand extends Command
{
    protected $signature = 'e2e:preparar
                            {--dry-run : Comprobar el destino sin cargar datos}
                            {--scenario=base : Escenario de ensayo}
                            {--worker=local : Worker local o número positivo}';

    protected $description = 'Comprueba el destino o prepara las cuentas y los datos académicos de ensayo E2E';

    public function handle(): int
    {
        $configuracion = $this->laravel['config'];
        $nombreConexion = $configuracion->get('database.default');
        $conexion = $configuracion->get('database.connections.'.$nombreConexion, []);

        try {
            if (! Guardas::verificar(
                $this->laravel->environment(),
                $configuracion->get('e2e.enabled', false) === true,
                $conexion,
            )) {
                $this->error('El modo E2E está desactivado.');

                return self::FAILURE;
            }
        } catch (LogicException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $scenario = $this->option('scenario');
        $worker = $this->option('worker');

        if ($scenario !== 'base') {
            $this->error('El escenario no está declarado para la preparación E2E.');

            return self::INVALID;
        }

        if ($worker !== 'local' && preg_match('/\A[1-9][0-9]*\z/', $worker) !== 1) {
            $this->error('El worker debe ser local o un entero positivo sin ceros iniciales.');

            return self::INVALID;
        }

        $baseEsperada = $worker === 'local' ? 'sape_e2e' : 'sape_e2e_worker_'.$worker;

        if ($conexion['database'] !== $baseEsperada) {
            $this->error('El worker no corresponde a la base E2E configurada.');

            return self::INVALID;
        }

        $modoSeco = (bool) $this->option('dry-run');
        $resultado = [];

        if (! $modoSeco) {
            try {
                $password = (string) getenv('E2E_ACCOUNT_PASSWORD');
                if (trim($password) === '') {
                    $this->error('Configura E2E_ACCOUNT_PASSWORD para preparar las cuentas.');

                    return self::FAILURE;
                }

                $resultado = DB::connection($nombreConexion)->transaction(function () use ($worker, $password): array {
                    $cuentas = $this->laravel->make(PreparadorCuentas::class)->preparar($worker, $password);
                    $academico = $this->laravel->make(PreparadorAcademico::class)->preparar($worker);

                    return [...$cuentas, 'academic' => $academico];
                });
            } catch (QueryException) {
                $this->error('No se pudieron preparar los datos en la base de ensayo.');

                return self::FAILURE;
            } catch (LogicException $error) {
                $this->error($error->getMessage());

                return self::FAILURE;
            }
        }

        $this->line(json_encode([
            'mode' => $modoSeco ? 'dry-run' : 'apply',
            'environment' => $this->laravel->environment(),
            'scenario' => $scenario,
            'worker' => $worker,
            'changes_applied' => ! $modoSeco,
            ...$resultado,
            'target' => [
                'connection' => $nombreConexion,
                'host' => $conexion['host'],
                'port' => (int) ($conexion['port'] ?? 5432),
                'database' => $conexion['database'],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
