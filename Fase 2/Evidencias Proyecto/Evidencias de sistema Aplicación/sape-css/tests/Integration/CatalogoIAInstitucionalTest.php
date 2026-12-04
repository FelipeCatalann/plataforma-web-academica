<?php

namespace Tests\Integration;

use App\Models\ConfiguracionIAInstitucional;
use App\Models\User;
use App\Services\ConfiguracionIAService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CatalogoIAInstitucionalTest extends TestCase
{
    use RefreshDatabase;

    private const URL_OPENROUTER = 'https://openrouter.ai/api/v1/models';

    private const URL_CATALOGO = '/configuracion/ia/catalogo';

    private const DEEPSEEK = 'deepseek/deepseek-v4.1-flash-1017';

    private const GLM = 'z-ai/glm-5.3-flash';

    private const GPT = 'openai/gpt-oss-120b';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.ia.openrouter_api_key' => 'sk-or-catalogo-ensayo']);
    }

    public function test_direccion_recibe_hasta_tres_candidatos_disponibles_con_costo_comparable(): void
    {
        $gpt = $this->modelo(self::GPT, '0.00000003', '0.00000015');
        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response(['data' => [
                $this->modelo('otro/modelo-barato', '0.00000001', '0.00000001'),
                $this->modelo(self::GLM, '0.0000000356', '0.0000000815'),
                $gpt,
                $this->modelo(self::DEEPSEEK, '0.00000002', '0.00000020'),
                $gpt,
            ]]),
        ]);

        $respuesta = $this->actingAs($this->direccion())->getJson(self::URL_CATALOGO)
            ->assertOk()
            ->assertJsonCount(3, 'modelos')
            ->assertDontSee('sk-or-catalogo-ensayo');

        $modelos = collect($respuesta->json('modelos'))->keyBy('id');
        $this->assertEqualsCanonicalizing([self::DEEPSEEK, self::GLM, self::GPT], $modelos->keys()->all());
        $this->assertSame('GPT-OSS 120B', $modelos[self::GPT]['nombre_tecnico']);
        $this->assertSame('GLM 5.3 Flash', $modelos[self::GLM]['nombre_tecnico']);
        $this->assertSame('DeepSeek V4.1 Flash 1017', $modelos[self::DEEPSEEK]['nombre_tecnico']);
        $this->assertEqualsWithDelta(0.056, $modelos[self::DEEPSEEK]['costo_estimado_usd_100'], 0.000001);
        $this->assertEqualsWithDelta(0.04478, $modelos[self::GLM]['costo_estimado_usd_100'], 0.000001);
        $this->assertEqualsWithDelta(0.054, $modelos[self::GPT]['costo_estimado_usd_100'], 0.000001);
        $this->assertSame('bajo', $modelos[self::DEEPSEEK]['nivel_gasto']);

        Http::assertSent(static function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $filtros);

            return $request->method() === 'GET'
                && str_starts_with($request->url(), self::URL_OPENROUTER.'?')
                && ($filtros['zdr'] ?? null) === 'true'
                && ($filtros['input_modalities'] ?? null) === 'text'
                && ($filtros['output_modalities'] ?? null) === 'text'
                && $request->hasHeader('Authorization', 'Bearer sk-or-catalogo-ensayo');
        });
        Http::assertSentCount(1);
    }

    public function test_acepta_el_tope_de_gasto_y_excluye_los_precios_incompletos_o_mayores(): void
    {
        $sinPrecioDeSalida = $this->modelo(self::GLM, '0.00000003', '0.00000008');
        unset($sinPrecioDeSalida['pricing']['completion']);

        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response(['data' => [
                $this->modelo(self::GPT, '0.00000025', '0.00000050'),
                $this->modelo(self::DEEPSEEK, '0.00000025', '0.000000501'),
                $sinPrecioDeSalida,
            ]]),
        ]);

        $respuesta = $this->actingAs($this->direccion())->getJson(self::URL_CATALOGO)
            ->assertOk()
            ->assertJsonCount(1, 'modelos')
            ->assertJsonPath('modelos.0.id', self::GPT);

        $this->assertEqualsWithDelta(0.30, $respuesta->json('modelos.0.costo_estimado_usd_100'), 0.000001);
    }

    public function test_devuelve_lista_vacia_cuando_no_hay_candidatos_compatibles(): void
    {
        $sinHerramientas = $this->modelo(self::DEEPSEEK, '0.00000002', '0.00000020');
        $sinHerramientas['supported_parameters'] = ['temperature'];
        $soloImagen = $this->modelo(self::GLM, '0.00000003', '0.00000008');
        $soloImagen['architecture']['output_modalities'] = ['image'];

        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response(['data' => [$sinHerramientas, $soloImagen]]),
        ]);

        $this->actingAs($this->direccion())->getJson(self::URL_CATALOGO)
            ->assertOk()
            ->assertJsonPath('modelos', []);
    }

    public function test_fallo_del_catalogo_no_cambia_el_modelo_activo_ni_expone_el_error_del_proveedor(): void
    {
        $activa = ConfiguracionIAInstitucional::create([
            'plan_activo' => 'pago_openrouter',
            'proveedor' => 'openrouter',
            'api_key_cifrada' => 'sk-or-activa-ensayo',
            'modelo_chat' => self::GPT,
            'modelo_informes' => self::GPT,
            'permitir_clave_personal_docentes' => false,
        ]);
        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response([
                'error' => ['message' => 'Detalle privado del proveedor'],
            ], 503),
        ]);

        $this->actingAs($this->direccion())->getJson(self::URL_CATALOGO)
            ->assertStatus(502)
            ->assertJsonStructure(['message'])
            ->assertDontSee('Detalle privado del proveedor')
            ->assertDontSee('sk-or-activa-ensayo');

        $this->assertSame(self::GPT, $activa->fresh()->modelo_chat);
        $this->assertSame(self::GPT, $activa->fresh()->modelo_informes);
        $this->assertSame('sk-or-activa-ensayo', $activa->fresh()->api_key_cifrada);
    }

    public function test_sin_clave_institucional_no_consulta_openrouter(): void
    {
        config(['services.ia.openrouter_api_key' => '']);

        $this->actingAs($this->direccion())->getJson(self::URL_CATALOGO)
            ->assertUnprocessable()
            ->assertJsonStructure(['message']);

        Http::assertNothingSent();
    }

    public function test_docente_no_puede_consultar_el_catalogo_administrativo(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $this->actingAs($docente)->getJson(self::URL_CATALOGO)->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_direccion_activa_un_modelo_del_catalogo_para_todo_el_colegio(): void
    {
        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response(['data' => [
                $this->modelo(self::DEEPSEEK, '0.00000002', '0.00000020'),
            ]]),
        ]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_modelo_institucional',
            'modelo_id' => self::DEEPSEEK,
        ])->assertOk()
            ->assertJsonPath('configuracionInstitucional.modelo_chat', self::DEEPSEEK)
            ->assertJsonPath('configuracionInstitucional.modelo_nombre_tecnico', 'DeepSeek V4.1 Flash 1017')
            ->assertJsonPath('configuracionInstitucional.modelo_informes', self::DEEPSEEK)
            ->assertDontSee('sk-or-catalogo-ensayo');

        $this->assertDatabaseHas('configuracion_ia_institucional', [
            'proveedor' => 'openrouter',
            'modelo_chat' => self::DEEPSEEK,
            'modelo_informes' => self::DEEPSEEK,
        ]);
        $docente = User::factory()->create();
        $servicio = app(ConfiguracionIAService::class);
        $this->assertSame(self::DEEPSEEK, $servicio->resolverCredencialesAgente($docente, 'chat')['model']);
        $this->assertSame(self::DEEPSEEK, $servicio->resolverCredencialesAgente($docente, 'informes')['model']);
        Http::assertSentCount(1);
    }

    public function test_conserva_modelo_y_clave_si_la_opcion_ya_no_esta_disponible(): void
    {
        $activa = ConfiguracionIAInstitucional::create([
            'plan_activo' => 'pago_openrouter',
            'proveedor' => 'openrouter',
            'api_key_cifrada' => 'sk-or-activa-ensayo',
            'modelo_chat' => self::GPT,
            'modelo_informes' => self::GPT,
            'permitir_clave_personal_docentes' => false,
        ]);
        Http::fake([
            self::URL_OPENROUTER.'?*' => Http::response(['data' => [
                $this->modelo(self::GPT, '0.00000003', '0.00000015'),
            ]]),
        ]);

        $this->actingAs($this->direccion())->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_modelo_institucional',
            'modelo_id' => self::GLM,
        ])->assertUnprocessable()->assertJsonValidationErrors('modelo_id');

        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk-or-activa-ensayo'));
        $this->assertSame(self::GPT, $activa->fresh()->modelo_chat);
        $this->assertSame(self::GPT, $activa->fresh()->modelo_informes);
        $this->assertSame('sk-or-activa-ensayo', $activa->fresh()->api_key_cifrada);
    }

    public function test_docente_no_puede_cambiar_el_modelo_del_colegio(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor de Asignatura', 'web'));

        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_modelo_institucional',
            'modelo_id' => self::DEEPSEEK,
        ])->assertForbidden();

        $this->assertDatabaseCount('configuracion_ia_institucional', 0);
        Http::assertNothingSent();
    }

    private function direccion(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }

    private function modelo(string $id, string $precioEntrada, string $precioSalida): array
    {
        return [
            'id' => $id,
            'name' => $id,
            'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']],
            'supported_parameters' => ['temperature', 'tools', 'tool_choice'],
            'context_length' => 128000,
            'top_provider' => ['max_completion_tokens' => 8192],
            'pricing' => ['prompt' => $precioEntrada, 'completion' => $precioSalida, 'request' => '0'],
        ];
    }
}
