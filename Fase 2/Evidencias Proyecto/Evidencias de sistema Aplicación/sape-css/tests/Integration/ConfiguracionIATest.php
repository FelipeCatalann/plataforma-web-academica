<?php

namespace Tests\Integration;

use App\Imports\ImportadorSyscol;
use App\Models\Curso;
use App\Models\User;
use App\Services\ConexionIA;
use App\Services\ConfiguracionIAService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ConfiguracionIATest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_conexion_rechaza_destino_no_aprobado_antes_de_enviar_credenciales(): void
    {
        Http::fake();
        try {
            ConexionIA::cliente('https://sin-aprobar.example.test/v1', [], 8);
            $this->fail('La conexión aceptó un destino fuera de la lista aprobada.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('base_url', $error->errors());
        }
        Http::assertNothingSent();
    }

    public function test_destino_https_aprobado_no_sigue_redirecciones(): void
    {
        config(['services.ia.bases_aprobadas' => ['https://proveedor.example.test/v1']]);
        $opciones = ConexionIA::cliente('https://proveedor.example.test/v1', [], 8)->getOptions();
        $this->assertFalse($opciones['allow_redirects']);
        $this->assertNotFalse($opciones['verify'] ?? true);

        Http::fake(['proveedor.example.test/*' => Http::response([], 302, ['Location' => 'https://otro.example.test/v1/models'])]);
        $respuesta = ConexionIA::cliente('https://proveedor.example.test/v1', [], 8)->get('models');
        $this->assertSame(302, $respuesta->status());
        Http::assertSentCount(1);
    }

    public function test_preferencias_anteriores_conservan_el_tono_y_comparten_el_modelo_del_colegio(): void
    {
        $llamaRetirado = 'llama-3.3-70b-versatile';
        $user = User::factory()->make(['configuracion_ia' => [
            'modelo_activo_id' => $llamaRetirado,
            'usar_mismo_modelo_agentes' => false,
            'modelo_chat_id' => $llamaRetirado,
            'modelo_informes_id' => $llamaRetirado,
            'tono_ia' => 'ejecutivo_breve',
        ]]);
        $servicio = app(ConfiguracionIAService::class);
        $publica = $servicio->obtenerConfiguracionPublica($user);

        $this->assertSame(['Uso diario'], array_column($publica['modelos_sistema'], 'nombre'));
        $this->assertSame(ConfiguracionIAService::MODELO_INSTITUCIONAL_ID, $publica['modelo_chat_id']);
        $this->assertSame($publica['modelo_chat_id'], $publica['modelo_informes_id']);
        $this->assertSame('ejecutivo_breve', $publica['tono_ia']);
        $this->assertSame('openai/gpt-oss-120b', $servicio->resolverCredencialesAgente($user, 'chat', ['modelo_id' => $llamaRetirado])['model']);
        $this->assertSame('openai/gpt-oss-120b', $servicio->resolverCredencialesAgente($user, 'informes')['model']);
    }

    public function test_usuario_no_puede_registrar_una_clave_personal(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'agregar_modelo',
            'api_key' => 'sk-or-clave-personal-de-ensayo',
        ])->assertForbidden();

        $this->assertEmpty($user->fresh()->configuracion_ia['modelos_personalizados'] ?? []);
        Http::assertNothingSent();
    }

    public function test_diagnostico_sin_clave_del_colegio_no_usa_claves_del_formulario(): void
    {
        config(['services.ia.openrouter_api_key' => null]);

        $this->actingAs($this->crearDirector())->postJson(route('configuracion.probar-ia'), [
            'api_key' => 'sk-or-clave-personal-de-ensayo',
        ])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_openrouter_verifica_clave_y_devuelve_modelos_de_texto_mas_alla_de_los_primeros_cuarenta(): void
    {
        $modelos = array_map(static fn (int $i): array => [
            'id' => "autor/modelo-{$i}",
            'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']],
        ], range(1, 42));
        $modelos[] = [
            'id' => 'autor/modelo-visual',
            'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['image']],
        ];
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
            'https://openrouter.ai/api/v1/models?*' => Http::response(['data' => $modelos]),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'OK']]],
            ]),
        ]);
        config(['services.ia.openrouter_api_key' => 'sk-or-clave-ficticia']);
        $this->actingAs($this->crearDirector());

        $this->postJson(route('configuracion.probar-ia'), [
            'proveedor' => 'openrouter',
            'api_key' => 'sk-or-clave-ficticia',
            'model_id' => 'autor/modelo-42',
            'verificar_respuesta' => true,
        ])->assertOk()
            ->assertJsonCount(42, 'models')
            ->assertJsonPath('models.41', 'autor/modelo-42')
            ->assertJsonPath('modelsCount', 42)
            ->assertJsonPath('respuestaVerificada', true);

        Http::assertSentCount(3);
        Http::assertSent(static fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/key'
            && $request->hasHeader('Authorization', 'Bearer sk-or-clave-ficticia'));
        Http::assertSent(static fn ($request): bool => str_starts_with($request->url(), 'https://openrouter.ai/api/v1/models?')
            && str_contains($request->url(), 'zdr=true'));
        Http::assertSent(static fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
            && $request['model'] === ConfiguracionIAService::MODELO_CHAT_DEFAULT
            && $request['provider']['data_collection'] === 'deny'
            && $request['provider']['zdr'] === true);
    }

    public function test_openrouter_rechaza_clave_invalida_antes_de_cargar_catalogo(): void
    {
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['error' => ['message' => 'Detalle privado']], 401),
        ]);
        config(['services.ia.openrouter_api_key' => 'sk-or-clave-ficticia']);
        $this->actingAs($this->crearDirector());

        $this->postJson(route('configuracion.probar-ia'), [
            'proveedor' => 'openrouter',
            'api_key' => 'sk-or-clave-ficticia',
        ])->assertStatus(502)
            ->assertJsonPath('ok', false)
            ->assertDontSee('Detalle privado');

        Http::assertSentCount(1);
    }

    public function test_guardar_clave_no_cambia_los_modelos_con_los_campos_del_formulario_anterior(): void
    {
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
        ]);
        $this->actingAs($this->crearDirector());

        $this->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'api_key' => 'sk-or-clave-ficticia',
            'modelo_chat' => 'autor/modelo-chat',
            'modelo_informes' => 'autor/modelo-informes',
        ])->assertOk()
            ->assertJsonPath('configuracionInstitucional.modelo_chat', ConfiguracionIAService::MODELO_CHAT_DEFAULT)
            ->assertJsonPath('configuracionInstitucional.modelo_informes', ConfiguracionIAService::MODELO_CHAT_DEFAULT)
            ->assertDontSee('sk-or-clave-ficticia');

        Http::assertSentCount(1);
    }

    public function test_chatbot_utiliza_modelo_del_colegio_y_preferencias_del_usuario(): void
    {
        $archivo = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026',
            '--alumnos' => '6', '--seed' => '2026', '--salida' => $archivo,
        ])->assertSuccessful();
        Excel::import(new ImportadorSyscol, $archivo);

        $curso = DB::table('cursos')->first();
        $user = $this->crearProfesorJefe($curso->id);
        $this->actingAs($user);

        config(['services.ia.openrouter_api_key' => 'sk-or-ensayo-del-colegio']);

        $this->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'actualizar_preferencias',
            'tono_ia' => 'ejecutivo_breve',
            'extension_ia' => 'breve',
            'precision_ia' => 'estricto',
            'formato_visual_ia' => 'texto_plano',
            'instrucciones_ia' => 'Priorizar estrategias PIE',
        ])->assertOk();

        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => ' Estrategia ejecutiva lista.'],
                ]],
            ], 200),
        ]);

        $respuestaChat = $this->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Dame un resumen de riesgo.',
            'curso_id' => $curso->id,
            'tipo_profesor' => 'Profesor Jefe',
        ]);

        $respuestaChat->assertOk()
            ->assertJsonPath('modelo', ConfiguracionIAService::MODELO_CHAT_DEFAULT)
            ->assertJsonPath('proveedor', 'OpenRouter');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer sk-or-ensayo-del-colegio')
                && ($request['model'] ?? '') === ConfiguracionIAService::MODELO_CHAT_DEFAULT
                && ($request['temperature'] ?? null) === 0.2;
        });

        // Verificar que la conversación quedó guardada en sesion_chats y se lista correctamente
        $sesionId = $respuestaChat->json('sesion_id');
        $this->assertNotEmpty($sesionId);

        $listado = $this->getJson(route('chat.sesiones', ['curso_id' => $curso->id]));
        $listado->assertOk()
            ->assertJsonPath('sesiones.0.id', $sesionId)
            ->assertJsonCount(2, 'sesiones.0.mensajes');

        // Eliminar sesión guardada
        $this->deleteJson(route('chat.sesiones.eliminar', $sesionId))->assertOk();
    }

    public function test_chatbot_limpia_tablas_markdown_con_barras_en_la_respuesta(): void
    {
        $archivo = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026',
            '--alumnos' => '6', '--seed' => '2026', '--salida' => $archivo,
        ])->assertSuccessful();
        Excel::import(new ImportadorSyscol, $archivo);

        $curso = Curso::with(['estudiantes' => fn ($query) => $query->where('matriculas.vigente', true)])->firstOrFail();
        $primerAlumno = $curso->estudiantes->first();
        $nombreRealPrimero = trim($primerAlumno->nombres.' '.$primerAlumno->apellidos);
        $rutRealPrimero = $primerAlumno->identificadorInterno;
        $this->actingAs($this->crearProfesorJefe($curso->id));

        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => "Criterio | Cómo se determina | Resultado | |----------|-------------------|-----------| | Promedio general < 4,0 | Promedio anual del estudiante | 2 estudiantes |\nEl Estudiante 1 (RUT: [RUT_1]) requiere apoyo.",
                    ],
                ]],
            ], 200),
        ]);

        $respuesta = $this->postJson(route('chat.pedagogico'), [
            'mensaje' => "Resumen de alumnos bajo 4.0 y situación de {$nombreRealPrimero} ({$rutRealPrimero})",
            'curso_id' => $curso->id,
            'tipo_profesor' => 'Profesor Jefe',
        ]);

        $respuesta->assertOk();
        $texto = $respuesta->json('respuesta');
        $this->assertStringNotContainsString('|----------|', $texto);
        $this->assertStringContainsString('### Promedio general < 4,0', $texto);
        $this->assertStringContainsString('- **Cómo se determina:** Promedio anual del estudiante', $texto);
        $this->assertStringContainsString('- **Resultado:** 2 estudiantes', $texto);
        $this->assertStringNotContainsString('Estudiante 1', $texto);
        $this->assertStringContainsString($nombreRealPrimero, $texto);
        $this->assertStringContainsString($rutRealPrimero, $texto);

    }

    public function test_chatbot_registra_consumo_de_tokens_y_cuota_del_modelo_en_configuracion(): void
    {
        $archivo = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026',
            '--alumnos' => '4', '--seed' => '2026', '--salida' => $archivo,
        ])->assertSuccessful();
        Excel::import(new ImportadorSyscol, $archivo);

        $curso = DB::table('cursos')->first();
        $user = $this->crearProfesorJefe($curso->id);
        $this->actingAs($user);

        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => 'Análisis listo.'],
                ]],
                'usage' => [
                    'prompt_tokens' => 420,
                    'completion_tokens' => 180,
                    'total_tokens' => 600,
                ],
            ], 200, [
                'x-ratelimit-limit-requests' => '14400',
                'x-ratelimit-remaining-requests' => '14399',
                'x-ratelimit-limit-tokens' => '6000',
                'x-ratelimit-remaining-tokens' => '5400',
            ]),
        ]);

        $this->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Consulta de prueba tokens',
            'curso_id' => $curso->id,
            'tipo_profesor' => 'Profesor Jefe',
        ])->assertOk();

        $user->refresh();
        $metricas = $user->configuracion_ia['metricas_consumo'] ?? [];
        $this->assertSame(1, $metricas['total_consultas']);
        $this->assertSame(420, $metricas['prompt_tokens']);
        $this->assertSame(180, $metricas['completion_tokens']);
        $this->assertSame(600, $metricas['total_tokens']);
        $this->assertSame(
            14399,
            $metricas['por_modelo']['institucional']['cuota']['remaining_requests'] ?? null
        );
        $this->assertSame(
            5400,
            $metricas['por_modelo']['institucional']['cuota']['remaining_tokens'] ?? null
        );

        // Reiniciar métricas desde Configuración
        $resetResponse = $this->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'reiniciar_metricas',
        ]);
        $resetResponse->assertOk()
            ->assertJsonPath('configuracionIA.metricas_consumo.total_tokens', 0)
            ->assertJsonPath('configuracionIA.metricas_consumo.total_consultas', 0);

    }

    public function test_admin_puede_guardar_clave_institucional_y_docentes_la_usan_en_chat(): void
    {
        $archivo = $this->archivoExcelTemporal();
        $this->artisan('sape:generar-sinteticos', [
            'grado' => '1', 'letra' => 'A', 'ano' => '2026',
            '--alumnos' => '4', '--seed' => '2027', '--salida' => $archivo,
        ])->assertSuccessful();
        Excel::import(new ImportadorSyscol, $archivo);
        $curso = DB::table('cursos')->first();

        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        $claveColegio = 'sk-or-clave-colegio-9988';
        Http::fake([
            'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
        ]);
        $this->actingAs($admin)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'api_key' => $claveColegio,
        ])->assertOk()
            ->assertJsonPath('configuracionInstitucional.plan_activo', 'pago_openrouter')
            ->assertJsonPath('configuracionInstitucional.api_key_masked', 'sk-o••••••9988');

        $valorCrudo = DB::table('configuracion_ia_institucional')->where('clave', 'principal')->value('api_key_cifrada');
        $this->assertNotEmpty($valorCrudo);
        $this->assertStringNotContainsString($claveColegio, $valorCrudo);

        $docente = $this->crearProfesorJefe($curso->id);
        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Plan pedagógico con OpenAI.']]],
                'usage' => ['prompt_tokens' => 1200, 'completion_tokens' => 300, 'total_tokens' => 1500],
            ], 200),
        ]);

        $this->actingAs($docente)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Sugiere apoyo para el curso.',
            'curso_id' => $curso->id,
        ])->assertOk()
            ->assertJsonPath('modelo', ConfiguracionIAService::MODELO_CHAT_DEFAULT)
            ->assertJsonPath('proveedor', 'OpenRouter');

        Http::assertSent(fn ($request) => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer '.$claveColegio)
            && ($request['model'] ?? '') === ConfiguracionIAService::MODELO_CHAT_DEFAULT);

        $inst = app(ConfiguracionIAService::class)->obtenerConfiguracionInstitucionalPublica(true);
        $this->assertSame(1, $inst['metricas_mensuales']['total_consultas']);
        $this->assertSame(1500, $inst['metricas_mensuales']['total_tokens']);
        $this->assertGreaterThan(0, $inst['metricas_mensuales']['costo_estimado_usd']);
    }

    public function test_docente_no_puede_modificar_plan_institucional(): void
    {
        $docente = User::factory()->create();
        $docente->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $this->actingAs($docente)->postJson(route('configuracion.guardar-ia'), [
            'accion' => 'guardar_institucional',
            'plan_activo' => 'pago_groq_developer',
            'proveedor' => 'groq',
            'api_key' => 'gsk-intento-docente-1234',
            'modelo_chat' => 'openai/gpt-oss-120b',
        ])->assertForbidden();
    }

    public function test_evaluacion_alertas_presupuesto_mensual(): void
    {
        $servicio = app(ConfiguracionIAService::class);

        $this->assertSame('gratuito', $servicio->evaluarEstadoPresupuesto('gratuito', 0, 0, 80)['nivel']);
        $this->assertSame('normal', $servicio->evaluarEstadoPresupuesto('pago', 3.0, 20.0, 80)['nivel']);
        $this->assertSame('aviso', $servicio->evaluarEstadoPresupuesto('pago', 16.5, 20.0, 80)['nivel']);
        $this->assertSame('critico', $servicio->evaluarEstadoPresupuesto('pago', 18.5, 20.0, 80)['nivel']);
        $this->assertSame('excedido', $servicio->evaluarEstadoPresupuesto('pago', 22.0, 20.0, 80)['nivel']);
    }

    public function test_chat_informa_limites_y_saldo_con_el_modelo_institucional(): void
    {
        $cursoId = (string) Str::uuid();
        DB::table('cursos')->insert(['id' => $cursoId, 'nivel' => '4', 'letra' => 'A', 'anioEscolar' => 2026]);
        $docente = $this->crearProfesorJefe($cursoId);

        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::sequence()
                ->push(['error' => ['code' => 'rate_limit_exceeded', 'message' => 'Detalle reservado']], 429, ['Retry-After' => '22'])
                ->push(['error' => ['code' => 'insufficient_quota', 'message' => 'Detalle reservado']], 429),
        ]);
        $this->actingAs($docente)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Consulta de prueba.',
            'curso_id' => $cursoId,
        ])->assertStatus(429)->assertSee('22 segundos')->assertDontSee('Detalle reservado');

        $this->actingAs($docente)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Segunda consulta de prueba.',
            'curso_id' => $cursoId,
        ])->assertStatus(429)
            ->assertJsonPath('respuesta', 'La cuenta de OpenRouter no tiene saldo o alcanzó su límite de gasto. Revisa facturación o cambia de plan.')
            ->assertDontSee('Detalle reservado');

        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame(ConfiguracionIAService::MODELO_CHAT_DEFAULT, $request['model']);
        }
    }

    private function crearDirector(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        return $admin;
    }

    private function crearProfesorJefe(string $cursoId): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));
        DB::table('cursos')->where('id', $cursoId)->update(['profesor_jefe_id' => $user->id]);

        return $user;
    }
}
