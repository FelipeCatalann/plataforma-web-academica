<?php

namespace Tests\Unit;

use App\Services\MemoriaChatService;
use PHPUnit\Framework\TestCase;

class MemoriaChatServiceTest extends TestCase
{
    public function test_payload_dentro_del_presupuesto_no_se_compacta(): void
    {
        $service = new MemoriaChatService;
        $payload = [
            ['role' => 'system', 'content' => 'Prompt de sistema breve.'],
            ['role' => 'user', 'content' => 'Pregunta 1'],
            ['role' => 'assistant', 'content' => 'Respuesta 1'],
            ['role' => 'user', 'content' => 'Consulta actual'],
        ];

        $resultado = $service->ajustarAlPresupuesto($payload);

        $this->assertFalse($resultado['compactado']);
        $this->assertSame($payload, $resultado['messages']);
        $this->assertLessThanOrEqual(MemoriaChatService::PRESUPUESTO_CHARS_PAYLOAD, $resultado['total_chars']);
    }

    public function test_payload_extenso_se_compacta_preservando_sistema_resumen_recientes_y_consulta_actual(): void
    {
        $service = new MemoriaChatService;
        $payload = [
            ['role' => 'system', 'content' => str_repeat('S', 8000)],
            ['role' => 'user', 'content' => MemoriaChatService::PREFIJO_MENSAJE_RESUMEN.str_repeat('R', 2200)],
        ];

        // 20 mensajes recientes de 3.000 caracteres cada uno (= 60.000 chars) + sistema + resumen > 64.000 chars.
        foreach (range(1, 20) as $indice) {
            $payload[] = [
                'role' => $indice % 2 === 1 ? 'user' : 'assistant',
                'content' => "Mensaje {$indice}: ".str_repeat('X', 2950),
            ];
        }
        $payload[] = ['role' => 'user', 'content' => 'Consulta final del docente'];

        $resultado = $service->ajustarAlPresupuesto($payload);

        $this->assertTrue($resultado['compactado']);
        $this->assertLessThanOrEqual(MemoriaChatService::PRESUPUESTO_CHARS_PAYLOAD, $resultado['total_chars']);
        $this->assertSame('system', $resultado['messages'][0]['role']);
        $this->assertStringStartsWith(MemoriaChatService::PREFIJO_MENSAJE_RESUMEN, $resultado['messages'][1]['content']);
        $this->assertSame('Consulta final del docente', $resultado['messages'][array_key_last($resultado['messages'])]['content']);
        // Conserva al menos 4 mensajes recientes entre el resumen y la consulta actual.
        $this->assertGreaterThanOrEqual(4, count($resultado['messages']) - 3);
        // El mensaje más reciente (#20) permanece intacto al final de la ventana.
        $this->assertStringStartsWith('Mensaje 20:', $resultado['messages'][count($resultado['messages']) - 2]['content']);
    }
}
