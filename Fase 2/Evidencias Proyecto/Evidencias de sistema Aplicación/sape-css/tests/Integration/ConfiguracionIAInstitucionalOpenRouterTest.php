<?php

namespace Tests\Integration;

use App\Models\ConfiguracionIAInstitucional;
use App\Models\User;
use App\Services\ConfiguracionIAService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfiguracionIAInstitucionalOpenRouterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_usa_openrouter_del_servidor_aunque_exista_un_plan_groq_anterior(): void
    {
        config(['services.ia.openrouter_api_key' => 'sk-or-institucional-ensayo']);
        ConfiguracionIAInstitucional::create([
            'proveedor' => 'groq',
            'plan_activo' => 'gratuito_groq',
            'api_key_cifrada' => 'clave-groq-anterior',
            'modelo_chat' => 'modelo-anterior',
        ]);
        $docente = User::factory()->create();
        $servicio = app(ConfiguracionIAService::class);

        $chat = $servicio->resolverCredencialesAgente($docente, 'chat');
        $informes = $servicio->resolverCredencialesAgente($docente, 'informes');

        $this->assertSame('openrouter', $chat['proveedor']);
        $this->assertSame('https://openrouter.ai/api/v1', $chat['base_url']);
        $this->assertSame('sk-or-institucional-ensayo', $chat['api_key']);
        $this->assertSame($chat['api_key'], $informes['api_key']);
        $this->assertNotEmpty($chat['model']);
        $this->assertSame($chat['model'], $informes['model']);
        Http::assertNothingSent();
    }

    #[DataProvider('clavesPendientes')]
    public function test_sin_clave_openrouter_la_conexion_queda_pendiente(?string $clave): void
    {
        config([
            'services.ia.openrouter_api_key' => $clave,
            'services.ia.groq_api_key' => 'clave-groq-anterior',
        ]);
        ConfiguracionIAInstitucional::create([
            'proveedor' => 'groq',
            'plan_activo' => 'gratuito_groq',
            'api_key_cifrada' => 'clave-del-plan-anterior',
        ]);

        $servicio = app(ConfiguracionIAService::class);
        $docente = User::factory()->create();
        $chat = $servicio->resolverCredencialesAgente($docente, 'chat');
        $informes = $servicio->resolverCredencialesAgente($docente, 'informes');

        $this->assertSame('openrouter', $chat['proveedor']);
        $this->assertSame('', $chat['api_key']);
        $this->assertSame('openrouter', $informes['proveedor']);
        $this->assertSame('', $informes['api_key']);
        $this->assertFalse($servicio->obtenerConfiguracionInstitucionalPublica()['configurada']);
        Http::assertNothingSent();
    }

    public static function clavesPendientes(): array
    {
        return [
            'sin variable' => [null],
            'variable vacía' => [''],
        ];
    }

    public function test_direccion_verifica_y_guarda_una_clave_sin_exponerla(): void
    {
        $clave = 'sk-or-nueva-ensayo';
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
        ]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'api_key' => $clave,
        ])->assertSuccessful()->assertDontSee($clave);

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/key'
            && $request->hasHeader('Authorization', 'Bearer '.$clave));

        $guardada = ConfiguracionIAInstitucional::vigente();
        $this->assertNotNull($guardada);
        $this->assertSame('openrouter', $guardada->proveedor);
        $this->assertSame($clave, $guardada->api_key_cifrada);
        $this->assertNotSame($clave, $guardada->getRawOriginal('api_key_cifrada'));
    }

    public function test_clave_rechazada_conserva_la_configuracion_activa(): void
    {
        $anterior = ConfiguracionIAInstitucional::create([
            'plan_activo' => 'pago_openrouter',
            'proveedor' => 'openrouter',
            'api_key_cifrada' => 'sk-or-anterior-ensayo',
            'modelo_chat' => 'autor/modelo-activo',
            'modelo_informes' => 'autor/modelo-activo',
        ]);
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['error' => ['message' => 'Detalle privado de ensayo']], 401),
        ]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'api_key' => 'sk-or-rechazada-ensayo',
        ])->assertUnprocessable()->assertJsonValidationErrors('api_key')->assertDontSee('Detalle privado de ensayo');

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/key'
            && $request->hasHeader('Authorization', 'Bearer sk-or-rechazada-ensayo'));
        $this->assertSame('sk-or-anterior-ensayo', $anterior->fresh()->api_key_cifrada);
        $this->assertSame('autor/modelo-activo', $anterior->fresh()->modelo_chat);
    }

    public function test_docente_no_puede_reemplazar_la_clave_institucional(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'api_key' => 'sk-or-docente-ensayo',
        ])->assertForbidden();

        $this->assertDatabaseCount('configuracion_ia_institucional', 0);
        Http::assertNothingSent();
    }

    public function test_selector_anterior_no_puede_cambiar_el_proveedor_institucional_activo(): void
    {
        $activa = ConfiguracionIAInstitucional::create([
            'plan_activo' => 'pago_openrouter',
            'proveedor' => 'openrouter',
            'api_key_cifrada' => 'sk-or-activa-ensayo',
            'modelo_chat' => 'autor/modelo-activo',
            'permitir_clave_personal_docentes' => false,
        ]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'plan_activo' => 'gratuito_groq',
            'proveedor' => 'groq',
            'modelo_chat' => 'otro-modelo',
            'limpiar_api_key' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('api_key');

        $guardada = $activa->fresh();
        $this->assertSame('openrouter', $guardada->proveedor);
        $this->assertSame('sk-or-activa-ensayo', $guardada->api_key_cifrada);
        $this->assertSame('autor/modelo-activo', $guardada->modelo_chat);
        Http::assertNothingSent();
    }

    public function test_direccion_no_puede_activar_un_plan_anterior_si_la_conexion_esta_pendiente(): void
    {
        config(['services.ia.openrouter_api_key' => null]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'plan_activo' => 'gratuito_groq',
            'proveedor' => 'groq',
            'modelo_chat' => 'autor/modelo-anterior',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('configuracion_ia_institucional', 0);
        Http::assertNothingSent();
    }

    public function test_diagnostico_de_direccion_utiliza_el_modelo_guardado_y_la_clave_del_colegio(): void
    {
        $this->simularDiagnosticoInstitucional();

        $this->actingAs($this->direccion())->postJson(route('configuracion.probar-ia'), [
            'probar_institucional' => true,
            'verificar_respuesta' => true,
            'model_id' => 'autor/otro-modelo-de-ensayo',
        ])->assertOk()->assertJsonPath('activeModel', 'autor/modelo-del-colegio');

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
            && $request['model'] === 'autor/modelo-del-colegio'
            && $request->hasHeader('Authorization', 'Bearer sk-or-diagnostico-ensayo')
            && $request['provider']['zdr'] === true);
    }

    public function test_docente_no_puede_usar_el_diagnostico_con_la_clave_del_colegio(): void
    {
        $this->simularDiagnosticoInstitucional();
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $this->actingAs($docente)->postJson(route('configuracion.probar-ia'), [
            'verificar_respuesta' => true,
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    private function simularDiagnosticoInstitucional(): void
    {
        ConfiguracionIAInstitucional::create([
            'proveedor' => 'openrouter',
            'plan_activo' => 'pago_openrouter',
            'api_key_cifrada' => 'sk-or-diagnostico-ensayo',
            'modelo_chat' => 'autor/modelo-del-colegio',
            'permitir_clave_personal_docentes' => false,
        ]);

        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
            'https://openrouter.ai/api/v1/models?*' => Http::response(['data' => [[
                'id' => 'autor/modelo-del-colegio',
                'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']],
            ]]]),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OK']]],
            ]),
        ]);
    }

    private function direccion(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }
}
