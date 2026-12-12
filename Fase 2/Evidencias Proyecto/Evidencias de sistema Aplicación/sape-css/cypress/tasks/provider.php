<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\E2E\Guardas;

$scope = config('database.connections.'.config('database.default'), []);
$worker = getenv('E2E_WORKER');
$run = getenv('E2E_CYPRESS_RUN');
$directory = realpath((string) getenv('E2E_CYPRESS_STATE'));
if (
    ! is_string($worker)
    || preg_match('/\A[1-9][0-9]*\z/', $worker) !== 1
    || ! $run
    || $directory === false
    || ! Guardas::verificar(app()->environment(), config('e2e.enabled') === true, $scope)
    || $scope['database'] !== 'sape_e2e_worker_'.$worker
    || DB::table('cypress_fixture_scope')->value('run_id') !== $run
) {
    throw new LogicException('El simulador solo se ejecuta en la base desechable del ensayo actual.');
}

$stateFile = $directory.'/provider-mode.txt';
$modo = is_file($stateFile) ? trim((string) file_get_contents($stateFile)) : 'ok';
if ($modo === 'no-key') {
    config(['services.ia.openrouter_api_key' => '']);
}
if ($modo === 'whatsapp-on') {
    config(['sape.whatsapp_habilitado' => true]);
}

Http::preventStrayRequests();
Http::fake([
    'https://openrouter.ai/api/v1/key' => Http::response(['data' => ['limit_remaining' => 5]]),
    'https://openrouter.ai/api/v1/models?*' => static function () use ($modo) {
        if ($modo === '500') {
            return Http::response(['error' => ['message' => 'Respuesta simulada de ensayo']], 500);
        }

        return Http::response(['data' => array_map(static fn (array $modelo): array => [
            'id' => $modelo[0],
            'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']],
            'supported_parameters' => ['tools', 'tool_choice'],
            'pricing' => ['prompt' => $modelo[1], 'completion' => $modelo[2]],
        ], [
            ['openai/gpt-oss-120b', '0.00000003', '0.00000015'],
            ['z-ai/glm-5.3-flash', '0.0000000356', '0.0000000815'],
            ['deepseek/deepseek-v4.1-flash-1017', '0.00000002', '0.00000020'],
        ])]);
    },
    'https://openrouter.ai/api/v1/chat/completions' => static function (Request $request) use ($modo, $directory, $worker) {
        $data = $request->data();
        $mensajes = $data['messages'] ?? [];
        $tool = in_array('tool', array_column($mensajes, 'role'), true);
        $serialized = json_encode($mensajes, JSON_UNESCAPED_UNICODE);
        $privado = preg_match('/Ensayo SAPE|contacto-(lucia|emilia)@|E2E-[0-9]+-(lucia|mateo|sofia|emilia)/iu', $serialized) === 1;
        $auditFile = $directory.'/provider-audit.ndjson';
        $recuperacion = in_array($modo, ['recover-empty', 'recover-truncated'], true);
        $esReintento = $recuperacion && is_file($auditFile) && filesize($auditFile) > 0;
        $modoRespuesta = $recuperacion ? ($esReintento ? 'ok' : substr($modo, strlen('recover-'))) : $modo;
        $esResumenMemoria = str_contains((string) ($mensajes[0]['content'] ?? ''), 'módulo interno de memoria conversacional');
        $consultaMemoria = $modo === 'chat-memory'
            && ! $esResumenMemoria
            && in_array($mensajes[array_key_last($mensajes)]['content'] ?? null, ['Recupera el primer acuerdo.', 'Confirma la continuidad sin re-resumir.'], true);
        $auditoria = [
            'mode' => $modo, 'private_identity' => $privado, 'tool_response' => $tool,
            'tool_denied' => $tool && str_contains($serialized, 'no disponible en el cat'),
            'summary_call' => $esResumenMemoria,
        ];
        if ($recuperacion) {
            $auditoria['finish'] = match ($modoRespuesta) {
                'truncated' => 'length',
                'empty' => 'empty',
                default => 'stop',
            };
            $auditoria['output_cap'] = array_key_exists('max_tokens', $data) || array_key_exists('max_completion_tokens', $data);
        }
        if ($consultaMemoria) {
            $recientes = array_slice($mensajes, 2, -1);
            $marcadores = [];
            foreach ($recientes as $mensaje) {
                if ($mensaje['role'] === 'user' && preg_match('/^Acuerdo de memoria (\d+)$/', $mensaje['content'], $coincidencias)) {
                    $marcadores[] = (int) $coincidencias[1];
                }
            }
            $auditoria['memory'] = [
                'recent_count' => count($recientes),
                'recent_markers' => $marcadores,
                'first_in_summary' => str_contains($mensajes[1]['content'] ?? '', 'Acuerdo de memoria 1'),
            ];
        }
        file_put_contents($auditFile, json_encode($auditoria).PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($modo === 'disconnect') {
            return Http::failedConnection('Conexión simulada de ensayo.');
        }
        if (in_array($modo, ['429', '500'], true)) {
            return Http::response(['error' => ['message' => 'Respuesta simulada de ensayo']], (int) $modo);
        }
        if ($modo === 'without-tools' && ! empty($data['tools'])) {
            return Http::response(['error' => ['message' => 'tools are not supported']], 400);
        }
        if ($modo === 'slow') {
            usleep(2_000_000);
        }
        $identidad = str_contains($serialized, 'Redacta un informe pedagógico') ? '[ESTUDIANTE]' : '[ALUMNO_1]';
        $content = $identidad.' requiere apoyo focalizado. Revisa Matemática y registra el seguimiento con evidencia de aprendizaje.';
        if ($esResumenMemoria) {
            preg_match_all('/Acuerdo de memoria \d+/', (string) ($mensajes[1]['content'] ?? ''), $acuerdos);
            $lista = $acuerdos[0] !== [] ? implode(', ', array_unique($acuerdos[0])) : 'historial inicial';
            $content = "- Resumen progresivo persistido: {$lista} registrado para seguimiento de [ALUMNO_1].";
        } elseif ($consultaMemoria) {
            $content = $auditoria['memory']['first_in_summary'] ? 'El primer acuerdo sigue disponible en el resumen.' : 'No encontré el primer acuerdo.';
        } elseif ($esReintento) {
            $content = 'Respuesta recuperada tras el reintento.';
        }
        $finish = $modoRespuesta === 'truncated' ? 'length' : 'stop';
        $message = ['role' => 'assistant', 'content' => $modoRespuesta === 'empty' ? '' : $content];
        if ($modo === 'assignment') {
            $profesor = DB::table('users')->where('email', "sin-carga.$worker@sape-e2e.test")->value('id');
            $message['content'] = json_encode([
                'resumen_ia' => 'Propuesta sintética de asignación.',
                'docentes_nuevos' => [],
                'asignaciones' => [[
                    'profesor_ref' => (string) $profesor, 'curso' => '1°B', 'tipo_rol' => 'asignatura',
                    'asignatura' => 'Lenguaje', 'confianza' => 'alta',
                ]],
                'no_reconocidos' => [],
            ]);
        }
        if (in_array($modo, ['tools', 'foreign-tool'], true) && ! $tool && ! empty($data['tools'])) {
            $finish = 'tool_calls';
            $message['content'] = null;
            $message['tool_calls'] = [[
                'id' => 'call_e2e_1', 'type' => 'function', 'function' => [
                    'name' => $modo === 'tools' ? 'listar_estudiantes_riesgo' : 'leer_curso_no_autorizado',
                    'arguments' => '{}',
                ],
            ]];
        }

        return Http::response([
            'choices' => [['index' => 0, 'finish_reason' => $finish, 'message' => $message]],
            'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 30, 'total_tokens' => 110],
        ]);
    },
]);
