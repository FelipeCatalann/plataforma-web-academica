<?php

namespace Tests\Support\E2E;

use Illuminate\Support\Facades\DB;
use LogicException;

final class Guardas
{
    public static function entorno(): array
    {
        $worker = (string) getenv('E2E_WORKER');
        $marca = (string) getenv('E2E_CYPRESS_RUN');
        $base = (string) getenv('DB_DATABASE');
        $host = (string) getenv('DB_HOST');
        $puerto = (string) getenv('DB_PORT');

        if (
            getenv('APP_ENV') !== 'testing'
            || getenv('E2E_ENABLED') !== 'true'
            || getenv('DB_CONNECTION') !== 'pgsql'
            || ! in_array(getenv('DB_URL'), [false, '', '(null)'], true)
            || ! in_array($host, ['127.0.0.1', 'localhost'], true)
            || ! ctype_digit($puerto)
            || (int) $puerto < 1
            || (int) $puerto > 65535
            || preg_match('/\A[1-9][0-9]{0,18}\z/', $worker) !== 1
            || preg_match('/\A[0-9a-f]{32}\z/', $marca) !== 1
            || $base !== 'sape_e2e_worker_'.$worker
        ) {
            throw new LogicException('El modo E2E requiere una base de ensayo PostgreSQL local y exclusiva del worker.');
        }

        return ['worker' => $worker, 'marca' => $marca, 'base' => $base, 'host' => $host, 'puerto' => $puerto];
    }

    public static function verificarConexion(array $entorno): void
    {
        $config = config('database.connections.pgsql');
        if (
            ! app()->environment('testing')
            || config('database.default') !== 'pgsql'
            || ($config['driver'] ?? null) !== 'pgsql'
            || ($config['database'] ?? null) !== $entorno['base']
            || ($config['host'] ?? null) !== $entorno['host']
            || (string) ($config['port'] ?? '') !== $entorno['puerto']
            || ! in_array($config['url'] ?? null, [null, ''], true)
            || ($config['search_path'] ?? null) !== 'public'
            || isset($config['read'])
            || isset($config['write'])
        ) {
            throw new LogicException('La conexión efectiva de Laravel debe coincidir con la base de ensayo.');
        }
    }

    public static function verificarMarca(array $entorno, bool $bloquear = false): void
    {
        $scope = DB::selectOne("select current_database() as nombre, to_regclass('public.cypress_fixture_scope') as tabla");
        if ($scope->nombre === $entorno['base'] && $scope->tabla !== null) {
            $marca = DB::table('public.cypress_fixture_scope')->where('run_id', $entorno['marca']);
            if ($bloquear) {
                $marca->lockForUpdate();
            }
            if ($marca->first() !== null) {
                return;
            }
        }

        throw new LogicException('La base de ensayo no tiene la marca de ejecución esperada.');
    }
}
