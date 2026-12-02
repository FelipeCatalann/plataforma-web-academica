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
    config(['services.ia.groq_api_key' => '']);
}
if ($modo === 'whatsapp-on') {
    config(['sape.whatsapp_habilitado' => true]);
}

Http::preventStrayRequests();
Http::fake([
    'https://api.groq.com/openai/v1/*' => static function (Request $request) use ($modo, $directory, $worker) {
        $data = $request->data();
        $mensajes = $data['messages'] ?? [];
        $tool = in_array('tool', array_column($mensajes, 'role'), true);
        $serialized = json_encode($mensajes, JSON_UNESCAPED_UNICODE);
        $privado = preg_match('/Ensayo SAPE|contacto-(lucia|emilia)@|E2E-[0-9]+-(lucia|mateo|sofia|emilia)/iu', $serialized) === 1;
        file_put_contents($directory.'/provider-audit.ndjson', json_encode([
            'mode' => $modo, 'private_identity' => $privado, 'tool_response' => $tool,
            'tool_denied' => $tool && str_contains($serialized, 'no disponible en el cat'),
        ]).PHP_EOL, FILE_APPEND | LOCK_EX);
        if ($modo === 'disconnect') {
            return Http::failedConnection('Conexión simulada de ensayo.');
        }
        if (in_array($modo, ['429', '500'], true)) {
            return Http::response(['error' => ['message' => 'Respuesta simulada de ensayo']], (int) $modo);
        }
        if (str_ends_with($request->url(), '/models')) {
            return Http::response(['data' => [['id' => 'openai/gpt-oss-120b'], ['id' => 'llama-3.3-70b-versatile']]]);
        }
        if ($modo === 'without-tools' && ! empty($data['tools'])) {
            return Http::response(['error' => ['message' => 'tools are not supported']], 400);
        }
        if ($modo === 'slow') {
            usleep(2_000_000);
        }
        $identidad = str_contains($serialized, 'Redacta un informe pedagógico') ? '[ESTUDIANTE]' : '[ALUMNO_1]';
        $content = $identidad.' requiere apoyo focalizado. Revisa Matemática y registra el seguimiento con evidencia de aprendizaje.';
        $finish = $modo === 'truncated' ? 'length' : 'stop';
        $message = ['role' => 'assistant', 'content' => $modo === 'empty' ? '' : $content];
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
