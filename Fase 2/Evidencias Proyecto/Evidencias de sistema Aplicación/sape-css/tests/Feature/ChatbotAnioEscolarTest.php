<?php

namespace Tests\Feature;

use App\Models\MensajeChat;
use App\Models\SesionChat;
use App\Models\User;
use App\Services\HerramientasPedagogicasService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChatbotAnioEscolarTest extends TestCase
{
    use RefreshDatabase;

    private string $curso2026Id;

    private string $curso2025Id;

    private User $admin;

    private User $profesorJefe;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.ia.groq_api_key', 'gsk_prueba_multi_anio_999999');

        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('Administrador', 'web'));

        $this->profesorJefe = User::factory()->create();
        $this->profesorJefe->assignRole(Role::findOrCreate('Profesor Jefe', 'web'));

        $this->curso2025Id = (string) Str::uuid();
        $this->curso2026Id = (string) Str::uuid();

        DB::table('cursos')->insert([
            [
                'id' => $this->curso2025Id,
                'nivel' => '1',
                'letra' => 'B',
                'anioEscolar' => 2025,
                'profesor_jefe_id' => $this->profesorJefe->id,
            ],
            [
                'id' => $this->curso2026Id,
                'nivel' => '2',
                'letra' => 'B',
                'anioEscolar' => 2026,
                'profesor_jefe_id' => $this->profesorJefe->id,
            ],
        ]);

        $asigMateId = (string) Str::uuid();
        DB::table('asignaturas')->insert([
            ['id' => $asigMateId, 'codigo' => 'MAT', 'nombre' => 'Matemática'],
        ]);

        $ac2025Id = (string) Str::uuid();
        $ac2026Id = (string) Str::uuid();
        DB::table('asignatura_curso')->insert([
            ['id' => $ac2025Id, 'asignatura_id' => $asigMateId, 'curso_id' => $this->curso2025Id, 'profesor_id' => $this->profesorJefe->id, 'ponderacion' => 1, 'activa' => true],
            ['id' => $ac2026Id, 'asignatura_id' => $asigMateId, 'curso_id' => $this->curso2026Id, 'profesor_id' => $this->profesorJefe->id, 'ponderacion' => 1, 'activa' => true],
        ]);

        $estId = (string) Str::uuid();
        DB::table('estudiantes')->insert([
            ['id' => $estId, 'nombres' => 'Valentina', 'apellidos' => 'Mendoza Silva', 'identificadorInterno' => '21.111.111-1', 'activo' => true],
        ]);

        $mat2025Id = (string) Str::uuid();
        $mat2026Id = (string) Str::uuid();
        DB::table('matriculas')->insert([
            ['id' => $mat2025Id, 'estudiante_id' => $estId, 'curso_id' => $this->curso2025Id, 'fechaIngreso' => '2025-03-01', 'estado' => 'ACTIVA', 'vigente' => true, 'asistencia_pct' => 92.5],
            ['id' => $mat2026Id, 'estudiante_id' => $estId, 'curso_id' => $this->curso2026Id, 'fechaIngreso' => '2026-03-01', 'estado' => 'ACTIVA', 'vigente' => true, 'asistencia_pct' => 81.0],
        ]);

        DB::table('calificaciones')->insert([
            ['id' => (string) Str::uuid(), 'matricula_id' => $mat2025Id, 'asignatura_curso_id' => $ac2025Id, 'valor' => 5.8, 'ponderacion' => 1, 'evaluacion' => 'REGULAR', 'semestre' => 1, 'fecha' => '2025-05-10'],
            ['id' => (string) Str::uuid(), 'matricula_id' => $mat2026Id, 'asignatura_curso_id' => $ac2026Id, 'valor' => 3.6, 'ponderacion' => 1, 'evaluacion' => 'REGULAR', 'semestre' => 1, 'fecha' => '2026-05-10'],
        ]);
    }

    public function test_ia_asume_anio_actual_en_prompt_y_declara_herramientas_interanuales(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'En 2026 el promedio del curso es 3.6.']]],
            ], 200),
        ]);

        $this->actingAs($this->profesorJefe)->postJson(route('chat.pedagogico'), [
            'mensaje' => '¿Cómo va el rendimiento del curso?',
            'curso_id' => $this->curso2026Id,
        ])->assertOk();

        $req = Http::recorded()[0][0]->data();
        $systemPrompt = $req['messages'][0]['content'];
        $nombresTools = array_map(fn ($t) => $t['function']['name'], $req['tools']);

        $this->assertStringContainsString('Año escolar 2026', $systemPrompt);
        $this->assertStringContainsString('el año escolar actual en consulta es 2026', $systemPrompt);
        $this->assertStringContainsString('2026, 2025', $systemPrompt);
        $this->assertEqualsCanonicalizing(array_keys(HerramientasPedagogicasService::ETIQUETAS), $nombresTools);
    }

    public static function temasSeguimientoAnual(): array
    {
        return [
            'promedio del curso' => [
                '¿Cuál fue el promedio general del curso este año?',
                'El promedio general del curso este año fue 3,6.',
                'consultar_anio_escolar',
                ['anio' => 2025],
            ],
            'historial individual' => [
                '¿Cómo le fue a Valentina Mendoza este año?',
                'Valentina Mendoza tuvo un promedio de 3,6 este año.',
                'historial_estudiante_anios',
                ['token_alumno' => '[ALUMNO_1]', 'anio' => 2025],
            ],
        ];
    }

    #[DataProvider('temasSeguimientoAnual')]
    public function test_seguimiento_usa_solo_la_herramienta_anual_que_corresponde_al_tema_previo(
        string $consultaPrevia,
        string $respuestaPrevia,
        string $herramienta,
        array $argumentos,
    ): void {
        $matriculas = DB::table('matriculas')->where('curso_id', $this->curso2026Id)
            ->where('vigente', true)->orderBy('id')->pluck('id')->all();
        $sesion = SesionChat::create([
            'user_id' => $this->profesorJefe->id,
            'curso_id' => $this->curso2026Id,
            'alcance_academico' => hash('sha256', json_encode([null, $matriculas], JSON_THROW_ON_ERROR)),
            'titulo' => 'Seguimiento anual',
            'estado' => 'ACTIVA',
        ]);
        foreach ([
            ['DOCENTE', $consultaPrevia, now()->subMinutes(2)],
            ['ASISTENTE_IA', $respuestaPrevia, now()->subMinute()],
        ] as [$autor, $contenido, $fecha]) {
            (new MensajeChat)->forceFill([
                'sesion_id' => $sesion->id,
                'autor' => $autor,
                'contenido' => $contenido,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ])->save();
        }

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'tool_calls',
                        'message' => [
                            'tool_calls' => [[
                                'id' => 'call_seguimiento',
                                'type' => 'function',
                                'function' => [
                                    'name' => $herramienta,
                                    'arguments' => json_encode($argumentos, JSON_THROW_ON_ERROR),
                                ],
                            ]],
                        ],
                    ]],
                ])
                ->push([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => 'En 2025 el promedio fue 5.8.'],
                    ]],
                ]),
        ]);

        $this->actingAs($this->profesorJefe)->postJson(route('chat.pedagogico'), [
            'mensaje' => '¿Y el año pasado?',
            'curso_id' => $this->curso2026Id,
            'sesion_id' => $sesion->id,
        ])->assertOk()->assertJsonPath('sesion_id', $sesion->id)
            ->assertJsonPath('herramientas_usadas', [HerramientasPedagogicasService::etiquetaPublica($herramienta)]);

        Http::assertSentCount(2);
        $primera = Http::recorded()[0][0]->data();
        $segunda = Http::recorded()[1][0]->data();
        $tool = collect($segunda['messages'])->firstWhere('role', 'tool');
        $this->assertStringContainsString('5.8', $tool['content']);
        $this->assertStringNotContainsString('Valentina', json_encode($primera, JSON_THROW_ON_ERROR));
        $this->assertSame([$herramienta], array_column(array_column($primera['tools'], 'function'), 'name'));
    }

    public function test_ia_verifica_otro_anio_existente_y_responde_con_datos_reales_sin_pii(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'tool_calls',
                        'message' => [
                            'role' => 'assistant',
                            'content' => '',
                            'tool_calls' => [[
                                'id' => 'call_anio_2025',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'consultar_anio_escolar',
                                    'arguments' => json_encode(['anio' => 2025]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => 'En 2025 el colegio registró un promedio general de 5.8 en 1° Medio B.'],
                    ]],
                ], 200),
        ]);

        $resp = $this->actingAs($this->admin)->postJson(route('chat.pedagogico'), [
            'mensaje' => '¿Cómo estuvo el rendimiento en el año 2025?',
            'curso_id' => $this->curso2026Id,
        ])->assertOk();

        $resp->assertJsonPath('herramientas_usadas', ['Consulta por año escolar']);

        $segunda = Http::recorded()[1][0]->data();
        $toolMsg = collect($segunda['messages'])->firstWhere('role', 'tool');
        $payload = json_decode($toolMsg['content'], true);

        $this->assertTrue($payload['existe_en_sistema']);
        $this->assertSame(2025, $payload['anio_solicitado']);
        $this->assertEquals(5.8, $payload['promedio_general']);
        $this->assertStringNotContainsString('Valentina', $toolMsg['content']);
    }

    public function test_ia_reporta_ausencia_de_datos_para_anio_inexistente(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'tool_calls',
                        'message' => [
                            'role' => 'assistant',
                            'content' => '',
                            'tool_calls' => [[
                                'id' => 'call_anio_2023',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'consultar_anio_escolar',
                                    'arguments' => json_encode(['anio' => 2023]),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => 'No existen registros en el sistema para el año escolar 2023.'],
                    ]],
                ], 200),
        ]);

        $this->actingAs($this->admin)->postJson(route('chat.pedagogico'), [
            'mensaje' => 'Muéstrame el resumen de 2023.',
            'curso_id' => $this->curso2026Id,
        ])->assertOk();

        $segunda = Http::recorded()[1][0]->data();
        $toolMsg = collect($segunda['messages'])->firstWhere('role', 'tool');
        $payload = json_decode($toolMsg['content'], true);

        $this->assertFalse($payload['existe_en_sistema']);
        $this->assertSame(2023, $payload['anio_solicitado']);
        $this->assertSame([2026, 2025], $payload['anios_disponibles']);
    }

    public function test_ia_consulta_historial_anual_de_estudiante_anonimizado_y_restaura_nombre(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'finish_reason' => 'tool_calls',
                        'message' => [
                            'role' => 'assistant',
                            'content' => '',
                            'tool_calls' => [[
                                'id' => 'call_hist_est',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'historial_estudiante_anios',
                                    'arguments' => json_encode(['token_alumno' => '[ALUMNO_1]']),
                                ],
                            ]],
                        ],
                    ]],
                ], 200)
                ->push([
                    'choices' => [[
                        'finish_reason' => 'stop',
                        'message' => ['content' => '[ALUMNO_1] tuvo promedio 5.8 en 1° Medio B (2025) y bajó a 3.6 en 2026.'],
                    ]],
                ], 200),
        ]);

        $resp = $this->actingAs($this->profesorJefe)->postJson(route('chat.pedagogico'), [
            'mensaje' => '¿Cómo le fue a Valentina Mendoza el año pasado?',
            'curso_id' => $this->curso2026Id,
        ])->assertOk();

        $resp->assertJsonPath('herramientas_usadas', ['Historial anual del estudiante']);
        $this->assertStringContainsString('Valentina Mendoza Silva', (string) $resp->json('respuesta'));

        foreach (Http::recorded() as [$req]) {
            $serializado = json_encode($req->data());
            $this->assertStringNotContainsString('Valentina', $serializado);
            $this->assertStringNotContainsString('21.111.111-1', $serializado);
        }

        $segunda = Http::recorded()[1][0]->data();
        $toolMsg = collect($segunda['messages'])->firstWhere('role', 'tool');
        $payload = json_decode($toolMsg['content'], true);

        $this->assertTrue($payload['existe_en_sistema']);
        $this->assertCount(2, $payload['trayectoria']);
        $this->assertSame(2026, $payload['trayectoria'][0]['anio_escolar']);
        $this->assertSame(2025, $payload['trayectoria'][1]['anio_escolar']);
        $this->assertEquals(5.8, $payload['trayectoria'][1]['promedio_general']);
    }

    public function test_degradacion_sin_tools_verifica_anio_mencionado_en_pregunta(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::sequence()
                ->push(['error' => ['code' => 'tool_use_failed', 'message' => 'Model does not support tools']], 400)
                ->push([
                    'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'En 2025 el promedio fue 5.8.']]],
                ], 200),
        ]);

        $this->actingAs($this->admin)->postJson(route('chat.pedagogico'), [
            'mensaje' => '¿Cómo estuvo el colegio en 2025?',
            'curso_id' => $this->curso2026Id,
        ])->assertOk();

        $segunda = Http::recorded()[1][0]->data();
        $this->assertStringContainsString('Verificación año escolar 2025', $segunda['messages'][0]['content']);
        $this->assertStringContainsString('5.8', $segunda['messages'][0]['content']);
    }
}
