<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ConexionIA
{
    public static function validarBaseUrl(string $baseUrl): string
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $oficiales = array_column(ConfiguracionIAService::PROVEEDORES, 'base_url');
        $aprobadas = array_merge($oficiales, config('services.ia.bases_aprobadas', []));

        if (preg_match('~\Ahttps://[a-zA-Z0-9-]+(?:\.[a-zA-Z0-9-]+)+(?:/[a-zA-Z0-9_-]+)*\z~', $baseUrl)
            && filter_var(parse_url($baseUrl, PHP_URL_HOST), FILTER_VALIDATE_IP) === false
            && in_array($baseUrl, $aprobadas, true)) {
            return $baseUrl;
        }

        throw ValidationException::withMessages([
            'base_url' => 'Elige un proveedor oficial o solicita al administrador un destino HTTPS aprobado.',
        ]);
    }

    public static function cliente(string $baseUrl, array $headers, int $timeout): PendingRequest
    {
        $cliente = Http::baseUrl(self::validarBaseUrl($baseUrl))
            ->withHeaders($headers)
            ->withoutRedirecting()
            ->timeout($timeout);

        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && ! ini_get('curl.cainfo')) {
            $cliente->withOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        return $cliente;
    }

    /**
     * Envía una petición a chat/completions con fallback automático ante HTTP 429 o 503
     * recorriendo los modelos disponibles en Groq y terminando en llama-3.1-8b-instant.
     *
     * @return array{response: Response, credenciales: array, hubo_fallback: bool}
     */
    public static function enviarChatCompletions(array $credenciales, array $messages, int $timeout = 30): array
    {
        $intentos = self::construirCadenaFallback($credenciales);
        $ultimoResponse = null;
        $ultimasCredenciales = $credenciales;

        foreach ($intentos as $indice => $intento) {
            $response = self::cliente($intento['base_url'], $intento['headers'], $timeout)
                ->post('chat/completions', [
                    'model' => $intento['model'],
                    'messages' => $messages,
                    'temperature' => $intento['temperature'],
                    'max_tokens' => $intento['max_tokens'],
                ]);

            $ultimoResponse = $response;
            $ultimasCredenciales = $intento;

            if ($response->successful()) {
                if ($indice > 0) {
                    Log::info('Fallback automático de modelo IA completado.', [
                        'modelo_original' => $credenciales['model'] ?? null,
                        'modelo_respaldo' => $intento['model'],
                        'intento' => $indice + 1,
                    ]);
                }

                return [
                    'response' => $response,
                    'credenciales' => $intento,
                    'hubo_fallback' => $indice > 0,
                ];
            }

            $estado = $response->status();
            $puedeReintentar = $indice === 0
                ? in_array($estado, [429, 503], true)
                : ! in_array($estado, [401, 403], true);

            if (! $puedeReintentar) {
                break;
            }

            Log::warning('Modelo IA saturado o no disponible; intentando respaldo.', [
                'modelo' => $intento['model'],
                'estado_http' => $estado,
                'intento' => $indice + 1,
            ]);
        }

        return [
            'response' => $ultimoResponse,
            'credenciales' => $ultimasCredenciales,
            'hubo_fallback' => false,
        ];
    }

    /**
     * @return list<array>
     */
    private static function construirCadenaFallback(array $credenciales): array
    {
        $intentos = [$credenciales];
        $groqBaseUrl = ConfiguracionIAService::PROVEEDORES['groq']['base_url'];
        $esGroq = rtrim((string) ($credenciales['base_url'] ?? ''), '/') === $groqBaseUrl;

        if ($esGroq) {
            $headersGroq = $credenciales['headers'];
            $apiKeyGroq = (string) ($credenciales['api_key'] ?? '');
        } else {
            $apiKeyGroq = trim((string) env('GROQ_API_KEY', ''));
            if ($apiKeyGroq === '') {
                return $intentos;
            }
            $headersGroq = [
                'Authorization' => 'Bearer '.$apiKeyGroq,
                'Content-Type' => 'application/json',
            ];
        }

        $modeloOriginal = (string) ($credenciales['model'] ?? '');

        foreach (ConfiguracionIAService::MODELOS_RESPALDO_GROQ as $respaldo) {
            if ($esGroq && $respaldo['model_id'] === $modeloOriginal) {
                continue;
            }

            $intentos[] = array_merge($credenciales, [
                'proveedor' => 'groq',
                'proveedor_nombre' => ConfiguracionIAService::PROVEEDORES['groq']['nombre'],
                'base_url' => $groqBaseUrl,
                'api_key' => $apiKeyGroq,
                'headers' => $headersGroq,
                'model' => $respaldo['model_id'],
                'modelo_id' => $respaldo['id'],
                'modelo_nombre' => $respaldo['nombre'],
            ]);
        }

        return $intentos;
    }
}
