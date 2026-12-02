<?php

use Illuminate\Http\Request;

$publico = realpath(__DIR__.'/../../public');
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$archivo = realpath($publico.$uri);
if ($archivo !== false && str_starts_with($archivo, $publico.DIRECTORY_SEPARATOR) && is_file($archivo)) {
    return false;
}

define('LARAVEL_START', microtime(true));
$root = dirname($publico);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->booted(static function (): void {
    if (getenv('E2E_PROVIDER_MODE') !== 'live') {
        require __DIR__.'/provider.php';
    }
});
$app->handleRequest(Request::capture());
