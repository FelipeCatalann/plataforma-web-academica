<?php

namespace Tests\Support\E2E;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use LogicException;
use SensitiveParameter;
use Spatie\Permission\Models\Role;
use Tests\Fixtures\E2E\CuentasReferencia;

final class PreparadorCuentas
{
    public function preparar(string $worker, #[SensitiveParameter] string $password): array
    {
        if (trim($password) === '') {
            throw new InvalidArgumentException('Configura E2E_ACCOUNT_PASSWORD para preparar las cuentas.');
        }

        $catalogo = CuentasReferencia::catalogo($worker);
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
        $baseConectada = $conexion->selectOne('select current_database() as nombre', [], false);
        if ($baseConectada->nombre !== $baseEsperada) {
            throw new LogicException('La base conectada no coincide con la base de ensayo esperada.');
        }

        return $conexion->transaction(static function () use ($conexion, $catalogo, $worker, $password): array {
            // Serializa preparaciones concurrentes de las mismas cuentas hasta el fin de la transacción.
            $conexion->selectOne('select pg_advisory_xact_lock(hashtext(?))', ['sape-e2e-cuentas'], false);
            $roles = [];
            $manifest = [];

            foreach ($catalogo as $clave => $cuenta) {
                $user = User::firstOrNew(['email' => $cuenta['email']]);
                $user->name = $cuenta['name'];
                $user->email_verified_at = $cuenta['verified']
                    ? ($user->email_verified_at ?? now())
                    : null;

                if (! $user->exists || ! Hash::check($password, $user->password) || Hash::needsRehash($user->password)) {
                    $user->password = Hash::make($password);
                }

                $user->save();

                $rolesCuenta = [];
                foreach ($cuenta['roles'] as $rol) {
                    $rolesCuenta[] = $roles[$rol] ??= Role::findOrCreate($rol, 'web');
                }
                $user->syncRoles($rolesCuenta);

                $manifest[$clave] = ['id' => $user->getKey(), ...$cuenta];
            }

            return ['worker' => $worker, 'accounts' => $manifest];
        });
    }
}
