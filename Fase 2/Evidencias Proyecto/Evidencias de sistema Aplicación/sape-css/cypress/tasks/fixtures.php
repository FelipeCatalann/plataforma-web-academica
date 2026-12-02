<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Fixtures\E2E\CuentasReferencia;
use Tests\Support\E2E\Guardas;
use Tests\Support\E2E\PreparadorAcademico;

require __DIR__.'/../../vendor/autoload.php';

try {
    $entorno = Guardas::entorno();
    $accion = $argv[1] ?? '';
    $password = (string) getenv('E2E_ACCOUNT_PASSWORD');
    if (! in_array($accion, ['reset', 'academico', 'conteos'], true) || ($accion === 'reset' && $password === '')) {
        throw new LogicException('La acción de ensayo no está disponible o falta la contraseña sintética.');
    }

    $app = require __DIR__.'/../../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    Guardas::verificarConexion($entorno);

    $resultado = DB::transaction(static function () use ($app, $entorno, $accion, $password): array {
        Guardas::verificarMarca($entorno, bloquear: true);
        if ($accion === 'conteos') {
            return [
                'cursos' => DB::table('cursos')->count(),
                'matriculas' => DB::table('matriculas')->count(),
                'calificaciones' => DB::table('calificaciones')->count(),
            ];
        }
        if ($accion === 'academico') {
            return PreparadorAcademico::preparar($entorno['worker']);
        }

        DB::statement('truncate table public.users, public.roles, public.sessions, public.cache, public.password_reset_tokens,
            public.cursos, public.estudiantes, public.apoderados, public.asignaturas, public.importacion_excels restart identity cascade');
        $app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $hash = Hash::make($password);
        $correos = [];
        foreach (CuentasReferencia::catalogo($entorno['worker']) as $perfil => $cuenta) {
            $user = new User;
            $user->forceFill([
                'name' => $cuenta['name'],
                'email' => $cuenta['email'],
                'email_verified_at' => now(),
                'password' => $hash,
            ])->save();
            $roles = array_map(static fn (string $rol): Role => Role::findOrCreate($rol, 'web'), $cuenta['roles']);
            $user->syncRoles($roles);
            $correos[$perfil] = $user->email;
        }

        return $correos;
    });

    echo json_encode($resultado, JSON_THROW_ON_ERROR).PHP_EOL;
} catch (LogicException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "No se pudo preparar o consultar el estado sintético de Cypress.\n");
    exit(1);
}
