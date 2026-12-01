<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AutorizacionAdministrativaTest extends TestCase
{
    use RefreshDatabase;

    public static function rutasAdministrativas(): array
    {
        return [
            'crear profesor' => ['POST', '/admin/profesores'],
            'asignar curso' => ['POST', '/admin/asignar-curso'],
            'formulario de importación' => ['GET', '/admin/importar'],
            'importar Excel' => ['POST', '/admin/importar'],
            'revisar Excel' => ['POST', '/admin/importar/revisar'],
            'eliminar curso' => ['DELETE', '/admin/cursos/00000000-0000-4000-8000-000000000001/excel'],
            'panel de dirección' => ['GET', '/panel-director'],
            'diagnóstico de modelos' => ['GET', '/ver-modelos-groq'],
        ];
    }

    public function test_cuenta_sin_verificacion_de_correo_puede_entrar_a_rutas_protegidas_segun_su_rol(): void
    {
        $admin = User::factory()->unverified()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        $this->actingAs($admin)->get('/panel-director')->assertOk();
        $this->get('/dashboard')->assertOk();

        $profJefe = User::factory()->unverified()->create();
        $profJefe->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $this->actingAs($profJefe)->get(route('dashboard'))->assertOk();
        $this->get(route('profesor.jefe'))->assertOk();
        $this->getJson(route('admin.director'))->assertForbidden();

        $profAsignatura = User::factory()->unverified()->create();
        $profAsignatura->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $this->actingAs($profAsignatura)->get(route('dashboard'))->assertOk();
        $this->get(route('profesor.asignatura'))->assertOk();
        $this->getJson(route('profesor.jefe'))->assertForbidden();
        $this->getJson(route('admin.director'))->assertForbidden();
    }

    public function test_panel_docente_bloquea_asignacion_con_rol_revocado(): void
    {
        $user = User::factory()->create();
        $rol = Role::findOrCreate('Profesor Jefe', 'web');
        $user->assignRole($rol);
        DB::table('cursos')->insert([
            'id' => (string) Str::uuid(), 'nivel' => '1', 'letra' => 'A',
            'anioEscolar' => 2026, 'profesor_jefe_id' => $user->id,
        ]);
        $this->actingAs($user)->get(route('profesor.jefe'))->assertOk();
        $user->removeRole($rol);
        $this->getJson(route('profesor.jefe'))->assertForbidden();
    }

    public static function rolesDocentes(): array
    {
        return [
            'solo jefatura' => [['Profesor Jefe'], true, false],
            'solo asignatura' => [['Profesor de Asignatura'], false, true],
            'ambos roles' => [['Profesor Jefe', 'Profesor de Asignatura'], true, true],
        ];
    }

    #[DataProvider('rolesDocentes')]
    public function test_portal_docente_informa_los_roles_y_permite_ver_el_aviso_de_asignaturas(array $roles, bool $jefatura, bool $asignaturas): void
    {
        $docente = User::factory()->create();
        foreach ($roles as $rol) {
            $docente->assignRole(Role::findOrCreate($rol, 'web'));
        }

        $this->actingAs($docente)->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
            ->component('Profesor/Dashboard')
            ->where('auth.accesosDocente.jefatura', $jefatura)
            ->where('auth.accesosDocente.asignaturas', $asignaturas));

        $respuesta = $this->get(route('profesor.jefe'));
        if ($jefatura) {
            $respuesta->assertOk();
        } else {
            $respuesta->assertForbidden()->assertInertia(fn (Assert $pagina) => $pagina
                ->component('Profesor/AccesoRestringido')
                ->has('mensaje')
                ->has('auth.user'));
            $this->getJson(route('profesor.jefe'))->assertForbidden();
        }

        $this->get(route('profesor.asignatura'))->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
            ->component('Profesor/PanelAsignatura')
            ->has('cursos', 0));
    }

    public function test_cuenta_sin_rol_docente_no_puede_entrar_a_asignaturas(): void
    {
        $this->actingAs(User::factory()->create())->getJson(route('profesor.asignatura'))->assertForbidden();
    }

    #[DataProvider('rutasAdministrativas')]
    public function test_invitado_no_puede_acceder_a_funciones_administrativas(string $metodo, string $ruta): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $this->json($metodo, $ruta)->assertUnauthorized();

        Http::assertNothingSent();
    }

    #[DataProvider('rutasAdministrativas')]
    public function test_usuario_sin_rol_administrador_recibe_403_antes_de_procesar_la_solicitud(string $metodo, string $ruta): void
    {
        Http::preventStrayRequests();
        Http::fake();

        foreach ([null, 'Profesor Jefe', 'Profesor de Asignatura'] as $rol) {
            $user = User::factory()->create();
            if ($rol) {
                $user->assignRole(Role::findOrCreate($rol, 'web'));
            }

            $this->actingAs($user)->json($metodo, $ruta)->assertForbidden();
        }

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('cursos', 0);
        $this->assertDatabaseCount('importacion_excels', 0);
        Http::assertNothingSent();
    }

    public function test_administrador_puede_ver_panel_e_importador(): void
    {
        $admin = $this->crearAdministrador();

        $this->actingAs($admin)->get('/panel-director')->assertOk();
        $this->get('/admin/importar')->assertOk();
    }

    public function test_administrador_puede_crear_docente_y_asignar_jefatura(): void
    {
        $admin = $this->crearAdministrador();
        $cursoId = (string) Str::uuid();
        DB::table('cursos')->insert([
            'id' => $cursoId, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2026,
        ]);

        $this->actingAs($admin)->post('/admin/profesores', [
            'rol_inicial' => 'Profesor Jefe',
            'nombre' => 'Docente',
            'primer_apellido' => 'Sintético',
            'segundo_apellido' => 'Prueba',
            'email' => 'docente.sintetico@example.test',
            'password' => 'ClavePrueba123',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $docente = User::where('email', 'docente.sintetico@example.test')->firstOrFail();
        $this->assertTrue($docente->hasRole('Profesor Jefe'));
        $this->assertFalse($docente->tieneAccesoPorAltaDocente());

        $this->post('/admin/asignar-curso', [
            'profesor_id' => $docente->id,
            'curso_id' => $cursoId,
            'tipo_rol' => 'jefe',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cursos', ['id' => $cursoId, 'profesor_jefe_id' => $docente->id]);
    }

    public static function rolesCreacionDocente(): array
    {
        return [
            'Profesor Jefe' => ['Profesor Jefe', 'profesor.jefe'],
            'Profesor de Asignatura' => ['Profesor de Asignatura', 'profesor.asignatura'],
        ];
    }

    #[DataProvider('rolesCreacionDocente')]
    public function test_docente_creado_por_administrador_se_marca_verificado_e_ingresa_sin_notificacion_de_verificacion(string $rolInicial, string $rutaPanel): void
    {
        Notification::fake();
        Event::fake([Registered::class]);

        $correo = Str::slug($rolInicial).'.sintetico@example.test';
        $clave = 'ClaveDocente123';

        $this->actingAs($this->crearAdministrador())->post(route('admin.profesores.store'), [
            'rol_inicial' => $rolInicial,
            'nombre' => 'Docente',
            'primer_apellido' => 'Sintético',
            'segundo_apellido' => 'Prueba',
            'email' => $correo,
            'password' => $clave,
        ])->assertSessionHasNoErrors();

        $docente = User::where('email', $correo)->firstOrFail();
        $this->assertNotNull($docente->email_verified_at);
        $this->assertTrue($docente->hasVerifiedEmail());
        Notification::assertNothingSent();
        Event::assertNotDispatched(Registered::class);

        $this->post(route('logout'));

        $this->post(route('login'), ['email' => $correo, 'password' => 'incorrecta'])->assertSessionHasErrors('password');
        $this->assertGuest();

        $this->post(route('login'), ['email' => $correo, 'password' => $clave])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($docente);

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
            ->component('Profesor/Dashboard'));
        $this->get(route($rutaPanel))->assertOk();
        $this->get(route('verification.notice'))->assertRedirect(route('dashboard', absolute: false));
        $this->getJson(route('admin.director'))->assertForbidden();
    }

    public function test_docente_no_puede_borrar_un_curso_existente(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));
        $cursoId = (string) Str::uuid();
        DB::table('cursos')->insert([
            'id' => $cursoId, 'nivel' => '1', 'letra' => 'A', 'anioEscolar' => 2026,
            'profesor_jefe_id' => $docente->id,
        ]);

        $this->actingAs($docente)->deleteJson("/admin/cursos/{$cursoId}/excel")->assertForbidden();

        $this->assertDatabaseHas('cursos', ['id' => $cursoId]);
    }

    private function crearAdministrador(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }
}
