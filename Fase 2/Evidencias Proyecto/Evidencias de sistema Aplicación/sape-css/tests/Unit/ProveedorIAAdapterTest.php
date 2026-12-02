<?php

namespace Tests\Unit;

use App\Services\ProveedorIAAdapter;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\TestCase;

class ProveedorIAAdapterTest extends TestCase
{
    public function test_openrouter_exige_retencion_cero_y_bloquea_recoleccion_en_generacion(): void
    {
        $payload = ProveedorIAAdapter::prepararPeticion('openrouter', [
            'model' => 'deepseek/modelo-prueba',
            'provider' => ['data_collection' => 'allow', 'zdr' => false, 'sort' => 'price'],
        ]);

        $this->assertSame('deny', $payload['provider']['data_collection']);
        $this->assertTrue($payload['provider']['zdr']);
        $this->assertSame('price', $payload['provider']['sort']);
    }

    public function test_preparar_peticion_groq_razonamiento_y_estandar(): void
    {
        $razonamiento = ProveedorIAAdapter::prepararPeticion('groq', [
            'model' => 'openai/gpt-oss-120b',
            'messages' => [['role' => 'user', 'content' => 'Hola']],
            'max_tokens' => 900,
        ]);

        $this->assertSame(900, $razonamiento['max_completion_tokens']);
        $this->assertArrayNotHasKey('max_tokens', $razonamiento);
        $this->assertSame('low', $razonamiento['reasoning_effort']);
        $this->assertTrue(ProveedorIAAdapter::esModeloRazonamientoGroq('openai/gpt-oss-120b'));
        $this->assertFalse(ProveedorIAAdapter::esModeloRazonamientoGroq('llama-3.3-70b-versatile'));

        $estandar = ProveedorIAAdapter::prepararPeticion('groq', [
            'model' => 'llama-3.3-70b-versatile',
            'messages' => [['role' => 'user', 'content' => 'Hola']],
            'max_tokens' => 700,
        ]);
        $this->assertArrayNotHasKey('reasoning_effort', $estandar);
        $this->assertSame(700, $estandar['max_completion_tokens']);
    }

    public function test_preparar_peticion_openai_razonamiento_y_anthropic(): void
    {
        $this->assertTrue(ProveedorIAAdapter::esModeloRazonamientoOpenAI('openai', 'o3-mini'));
        $this->assertTrue(ProveedorIAAdapter::esModeloRazonamientoOpenAI('openai', 'gpt-5-mini'));
        $this->assertFalse(ProveedorIAAdapter::esModeloRazonamientoOpenAI('openai', 'gpt-4.1-mini'));

        $openaiO3 = ProveedorIAAdapter::prepararPeticion('openai', [
            'model' => 'o3-mini',
            'messages' => [['role' => 'user', 'content' => 'Analiza']],
            'temperature' => 0.4,
            'max_tokens' => 500,
        ]);
        $this->assertArrayNotHasKey('temperature', $openaiO3);
        $this->assertSame(500, $openaiO3['max_completion_tokens']);

        $anthropic = ProveedorIAAdapter::prepararPeticion('anthropic', [
            'model' => 'claude-haiku-4-5',
            'messages' => [
                ['role' => 'system', 'content' => 'Regla 1'],
                ['role' => 'system', 'content' => 'Regla 2'],
                ['role' => 'user', 'content' => 'Pregunta'],
            ],
            'max_tokens' => 600,
        ]);
        $this->assertSame("Regla 1\n\nRegla 2", $anthropic['system']);
        $this->assertCount(1, $anthropic['messages']);
        $this->assertSame('messages', ProveedorIAAdapter::endpointGeneracion('anthropic'));
    }

    public function test_extraer_respuesta_soporta_array_openai_y_bloques_anthropic(): void
    {
        $respOpenAI = $this->httpResponse(200, [
            'choices' => [[
                'finish_reason' => 'stop',
                'message' => [
                    'content' => [
                        ['type' => 'text', 'text' => 'Línea 1'],
                        ['type' => 'text', 'text' => 'Línea 2'],
                    ],
                ],
            ]],
            'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20, 'total_tokens' => 70],
        ]);

        $extraidaOpenAI = ProveedorIAAdapter::extraerRespuesta($respOpenAI, 'openai');
        $this->assertSame("Línea 1\nLínea 2", $extraidaOpenAI['content']);
        $this->assertSame(70, $extraidaOpenAI['usage']['total_tokens']);

        $respAnthropic = $this->httpResponse(200, [
            'stop_reason' => 'tool_use',
            'content' => [
                ['type' => 'text', 'text' => 'Consultando...'],
                ['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'resumen_curso', 'input' => ['anio' => 2026]],
            ],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 35],
        ]);

        $extraidaAnthropic = ProveedorIAAdapter::extraerRespuesta($respAnthropic, 'anthropic');
        $this->assertSame('tool_calls', $extraidaAnthropic['finish_reason']);
        $this->assertSame('Consultando...', $extraidaAnthropic['content']);
        $this->assertCount(1, $extraidaAnthropic['tool_calls']);
        $this->assertSame('resumen_curso', $extraidaAnthropic['tool_calls'][0]['name']);
        $this->assertSame(135, $extraidaAnthropic['usage']['total_tokens']);
    }

    public function test_segundos_espera_rate_limit_interpreta_retry_after_y_minutos_segundos(): void
    {
        $r1 = $this->httpResponse(429, [], ['Retry-After' => '14.2']);
        $this->assertSame(15, ProveedorIAAdapter::segundosEsperaRateLimit($r1));

        $r2 = $this->httpResponse(429, [], ['x-ratelimit-reset-tokens' => '1m12.5s']);
        $this->assertSame(73, ProveedorIAAdapter::segundosEsperaRateLimit($r2));

        $r3 = $this->httpResponse(429, [], ['x-ratelimit-reset-tokens' => '4m30s']);
        $this->assertSame(120, ProveedorIAAdapter::segundosEsperaRateLimit($r3));
    }

    public function test_mensaje_error_seguro_cubre_codigos_http_sin_filtrar_detalles_internos(): void
    {
        $secreto = 'INTERNAL_SECRET_TRACE_999';

        $casos = [
            [401, ['error' => ['code' => 'invalid_api_key', 'message' => $secreto]], 'API Key fue rechazada'],
            [402, ['error' => ['code' => 'insufficient_quota', 'message' => $secreto]], 'no tiene saldo'],
            [403, ['error' => ['message' => $secreto]], 'no tiene permisos'],
            [404, ['error' => ['code' => 'model_not_found', 'message' => $secreto]], 'no está disponible'],
            [413, ['error' => ['message' => $secreto]], 'límite de tamaño'],
            [429, ['error' => ['message' => "tokens per day TPD {$secreto}"]], 'cuota diaria'],
            [400, ['error' => ['message' => $secreto]], 'rechazó la solicitud'],
            [500, ['error' => ['message' => $secreto]], 'código HTTP 500'],
        ];

        foreach ($casos as [$status, $body, $esperado]) {
            $mensaje = ProveedorIAAdapter::mensajeErrorSeguro(
                $this->httpResponse($status, $body),
                'Groq Cloud',
                'openai/gpt-oss-120b'
            );
            $this->assertStringContainsString($esperado, $mensaje);
            $this->assertStringNotContainsString($secreto, $mensaje);
        }
    }

    public function test_filtrar_modelos_chat_excluye_audio_embeddings_y_normaliza_gemini(): void
    {
        $modelos = ProveedorIAAdapter::filtrarModelosChat([
            ['id' => 'models/gemini-2.5-flash'],
            ['id' => 'models/text-embedding-004'],
            ['id' => 'whisper-large-v3'],
            ['id' => 'dall-e-3'],
        ], 'gemini');

        $this->assertSame(['gemini-2.5-flash'], $modelos);
    }

    private function httpResponse(int $status, array $json, array $headers = []): Response
    {
        return new Response(new Psr7Response(
            $status,
            array_merge(['Content-Type' => 'application/json'], $headers),
            json_encode($json, JSON_UNESCAPED_UNICODE) ?: '{}'
        ));
    }
}
