<?php

use App\Models\EnlaceWhatsApp;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Tests\Fixtures\E2E\CuentasReferencia;
use Tests\Support\E2E\Guardas;
use Tests\Support\E2E\PreparadorAcademico;
use Tests\Support\E2E\PreparadorCuentas;

$worker = getenv('E2E_WORKER');
if (getenv('APP_ENV') !== 'testing' || getenv('E2E_ENABLED') !== 'true'
    || ! is_string($worker) || preg_match('/\A[1-9][0-9]*\z/', $worker) !== 1
    || getenv('DB_DATABASE') !== 'sape_e2e_worker_'.$worker) {
    fwrite(STDERR, "Se requiere una base de ensayo de la ejecución Cypress actual.\n");
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->addAbsoluteCachePathPrefix('C:');
$app->make(Kernel::class)->bootstrap();
$config = config('database.connections.'.config('database.default'), []);
$run = getenv('E2E_CYPRESS_RUN');
if (
    ! is_string($run)
    || preg_match('/\A[a-f0-9]{32}\z/', $run) !== 1
    || ! Guardas::verificar($app->environment(), config('e2e.enabled') === true, $config)
    || $config['database'] !== 'sape_e2e_worker_'.$worker
    || DB::selectOne('select current_database() as nombre')->nombre !== $config['database']
) {
    fwrite(STDERR, "Se requiere una base de ensayo de la ejecución Cypress actual.\n");
    exit(1);
}

if (DB::table('cypress_fixture_scope')->value('run_id') !== $run) {
    fwrite(STDERR, "La marca de ejecución Cypress no coincide con la base de ensayo.\n");
    exit(1);
}

$action = $argv[1] ?? '';
$arg = $argv[2] ?? '';
$catalogo = CuentasReferencia::catalogo($worker);
$account = static function () use ($catalogo, $arg): User {
    if (! array_key_exists($arg, $catalogo)) {
        throw new InvalidArgumentException('Cuenta de ensayo desconocida.');
    }

    return User::where('email', $catalogo[$arg]['email'])->sole();
};
$academic = static fn (): array => app(PreparadorAcademico::class)->preparar($worker);
$response = match ($action) {
    'reset' => DB::transaction(static function () use ($run, $worker, $academic): array {
        DB::statement('set local synchronous_commit to off');
        DB::selectOne('select pg_advisory_xact_lock(hashtext(?))', ['cypress-fixtures-'.$run]);
        // La marca única de arriba limita este reinicio a la base desechable de esta corrida.
        DB::statement('truncate table users, roles, apoderados, estudiantes, cursos, asignaturas, anios_escolares, importacion_excels, sessions, cache, password_reset_tokens, configuracion_ia_institucional restart identity cascade');
        $cuentas = app(PreparadorCuentas::class)->preparar($worker, (string) getenv('E2E_ACCOUNT_PASSWORD'))['accounts'];
        $datos = $academic();
        $cursos = $datos['courses'];
        DB::table('cursos')->where('id', $cursos['1MA'])->update(['profesor_jefe_id' => $cuentas['jefe']['id']]);
        DB::table('cursos')->where('id', $cursos['1MB'])->update(['profesor_jefe_id' => $cuentas['dual']['id']]);
        $materia = DB::table('asignaturas')->where('codigo', 'MAT')->value('id');
        DB::table('asignatura_curso')->whereIn('curso_id', $cursos)->where('asignatura_id', $materia)->update(['profesor_id' => $cuentas['asignatura']['id']]);
        DB::table('asignatura_curso')->where('curso_id', $cursos['1MA'])->where('asignatura_id', '!=', $materia)->update(['profesor_id' => $cuentas['dual']['id']]);
        DB::table('anios_escolares')->insert([
            ['anio' => 2025, 'estado' => 'cerrado', 'es_actual' => false, 'cerrado_en' => '2025-12-31', 'cerrado_por' => $cuentas['director']['id']],
            ['anio' => 2026, 'estado' => 'activo', 'es_actual' => true, 'cerrado_en' => null, 'cerrado_por' => null],
        ]);
        $pasado = Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/2025/curso/1MA")->toString();
        $mat = Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/2025/curso-materia/1MA-MAT")->toString();
        $enrollment = Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/2025/matricula/lucia")->toString();
        DB::table('cursos')->insert(['id' => $pasado, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2025, 'profesor_jefe_id' => $cuentas['jefe']['id']]);
        DB::table('asignatura_curso')->insert(['id' => $mat, 'curso_id' => $pasado, 'asignatura_id' => $materia, 'profesor_id' => $cuentas['asignatura']['id']]);
        DB::table('matriculas')->insert(['id' => $enrollment, 'curso_id' => $pasado, 'estudiante_id' => $datos['students']['lucia'], 'fechaIngreso' => '2025-03-03', 'estado' => 'ACTIVO', 'vigente' => true, 'asistencia_pct' => 90]);
        DB::table('calificaciones')->insert([
            'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/2025/nota/lucia")->toString(),
            'matricula_id' => $enrollment, 'asignatura_curso_id' => $mat, 'valor' => 6.0,
            'ponderacion' => 1.0, 'evaluacion' => 'REGULAR', 'semestre' => 1, 'fecha' => '2025-05-02',
        ]);

        return ['accounts' => $cuentas, 'academic' => $datos, 'historical' => $pasado, 'math' => $materia];
    }),
    'clear-login-limit' => (static function () use ($account): bool {
        RateLimiter::clear(Str::transliterate(Str::lower($account()->email).'|127.0.0.1'));

        return true;
    })(),
    'clear-ia-limit' => (static function () use ($account): bool {
        RateLimiter::clear(md5('iacuenta-minuto:'.$account()->id));

        return true;
    })(),
    'expire-session' => DB::table('sessions')->where('user_id', $account()->id)->update(['last_activity' => 1]),
    'grant-jefe' => (static function () use ($account): bool {
        $account()->assignRole('Profesor Jefe');

        return true;
    })(),
    'revoke-roles' => (static function () use ($account): bool {
        $account()->syncRoles([]);

        return true;
    })(),
    'account-status' => (static function () use ($account): array {
        $user = $account();

        return ['verified' => (bool) $user->email_verified_at, 'roles' => $user->getRoleNames()->all()];
    })(),
    'verification-link' => (static function () use ($account): string {
        $user = $account();
        $expires = ($GLOBALS['argv'][3] ?? '') === 'expired' ? now()->subMinute() : now()->addMinutes(10);

        return URL::temporarySignedRoute('verification.verify', $expires, ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]);
    })(),
    'reset-token' => (static function () use ($account): string {
        $user = $account();
        $token = Password::createToken($user);
        if (($GLOBALS['argv'][3] ?? '') === 'expired') {
            DB::table('password_reset_tokens')->where('email', $user->email)->update(['created_at' => now()->subDay()]);
        }

        return $token;
    })(),
    'counts' => array_map(static fn (string $tabla): int => DB::table($tabla)->count(), array_combine(
        ['users', 'cursos', 'matriculas', 'calificaciones', 'importacion_excels', 'comunicaciones_correo', 'sesion_chats', 'mensaje_chats', 'password_reset_tokens'],
        ['users', 'cursos', 'matriculas', 'calificaciones', 'importacion_excels', 'comunicaciones_correo', 'sesion_chats', 'mensaje_chats', 'password_reset_tokens'],
    )),
    'seasons' => DB::table('anios_escolares')->orderBy('anio')->get(['anio', 'estado', 'es_actual'])->all(),
    'whatsapp-count' => DB::table((new EnlaceWhatsApp)->getTable())->count(),
    'dense-course' => DB::transaction(static function () use ($worker): int {
        $course = DB::table('cursos')->where('anioEscolar', 2026)->where('letra', 'A')->sole();
        $subject = DB::table('asignatura_curso as ac')->join('asignaturas as a', 'a.id', '=', 'ac.asignatura_id')
            ->where('ac.curso_id', $course->id)->where('a.codigo', 'MAT')->sole(['ac.id']);
        $students = $enrollments = $grades = [];
        foreach (range(1, 30) as $number) {
            $student = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/nomina/estudiante/$number");
            $enrollment = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/nomina/matricula/$number");
            $students[] = [
                'id' => $student, 'nombres' => sprintf('Ensayo%02d', $number), 'apellidos' => 'Nómina sintética',
                'identificadorInterno' => "E2E-$worker-nomina-$number", 'activo' => true,
            ];
            $enrollments[] = [
                'id' => $enrollment, 'estudiante_id' => $student, 'curso_id' => $course->id,
                'fechaIngreso' => '2026-03-02', 'estado' => 'ACTIVO', 'vigente' => true, 'asistencia_pct' => 90,
            ];
            $grades[] = [
                'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "sape-css/e2e/$worker/nomina/nota/$number"),
                'matricula_id' => $enrollment, 'asignatura_curso_id' => $subject->id, 'valor' => 5.0,
                'ponderacion' => 1.0, 'evaluacion' => 'REGULAR', 'semestre' => 1, 'fecha' => '2026-05-13',
            ];
        }
        DB::table('estudiantes')->insert($students);
        DB::table('matriculas')->insert($enrollments);
        DB::table('calificaciones')->insert($grades);

        return count($students);
    }),
    'assignments' => DB::table('asignatura_curso as ac')->join('cursos as c', 'c.id', '=', 'ac.curso_id')
        ->join('asignaturas as a', 'a.id', '=', 'ac.asignatura_id')
        ->orderBy('c.anioEscolar')->orderBy('c.letra')->orderBy('a.codigo')
        ->get(['c.id as course_id', 'c.anioEscolar as year', 'c.profesor_jefe_id as jefe', 'ac.profesor_id as teacher', 'a.codigo as code'])->all(),
    'institutional-key-protected' => (static function (): array {
        $raw = (string) DB::table('configuracion_ia_institucional')->where('clave', 'principal')->value('api_key_cifrada');

        return ['stored' => $raw !== '', 'masked' => ! str_contains($raw, 'MUESTRA_FICTICIA_IA_921')];
    })(),
    default => throw new InvalidArgumentException('Acción Cypress no permitida.'),
};
echo json_encode($response, JSON_THROW_ON_ERROR);
