<?php

use Illuminate\Http\Client\Request as ProviderRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\E2E\Guardas;

$publico = realpath(__DIR__.'/../../public');
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$archivo = realpath($publico.$uri);
if ($archivo !== false && str_starts_with($archivo, $publico.DIRECTORY_SEPARATOR) && is_file($archivo)) {
    return false;
}

define('LARAVEL_START', microtime(true));
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->booted(static function (): void {
    $entorno = Guardas::entorno();
    Guardas::verificarConexion($entorno);
    Guardas::verificarMarca($entorno);
    if (env('GROQ_API_KEY') !== 'sape-cypress-synthetic') {
        throw new LogicException('El servidor E2E requiere la clave ficticia de ensayo.');
    }

    Http::preventStrayRequests();
    Http::fake([
        'https://api.groq.com/openai/v1/chat/completions' => static function (ProviderRequest $request) {
            $prompt = implode("\n", array_column($request->data()['messages'] ?? [], 'content'));
            $content = str_contains($prompt, 'Redacta un informe pedagógico')
                ? 'Borrador de ensayo para [ESTUDIANTE].'
                : 'Respuesta pedagógica de ensayo.';

            return Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 10, 'total_tokens' => 30],
            ]);
        },
    ]);
    header('X-SAPE-E2E-Provider: simulated');
});
$app->handleRequest(Request::capture());
