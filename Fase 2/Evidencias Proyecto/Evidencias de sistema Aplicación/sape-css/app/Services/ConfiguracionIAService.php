<?php

namespace App\Services;

use App\Models\ConfiguracionIAInstitucional;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ConfiguracionIAService
{
    public const MODELO_CHAT_DEFAULT = 'openai/gpt-oss-120b';

    private const MODELO_INFORMES_DEFAULT = 'qwen/qwen3.8-27b';

    private const MODELO_LLAMA_RETIRADO = 'llama-3.3-70b-versatile';

    public const MODELO_INSTITUCIONAL_ID = 'institucional';

    private const MODELOS_CATALOGO_INSTITUCIONAL = [
        self::MODELO_CHAT_DEFAULT => [
            'nombre' => 'Uso diario', 'descripcion' => 'Consultas y mensajes',
            'nombre_tecnico' => 'GPT-OSS 120B', 'autor' => 'OpenAI',
        ],
        'z-ai/glm-5.3-flash' => [
            'nombre' => 'Equilibrado', 'descripcion' => 'Chat e informes',
            'nombre_tecnico' => 'GLM 5.3 Flash', 'autor' => 'Z.ai',
        ],
        'deepseek/deepseek-v4.1-flash-1017' => [
            'nombre' => 'Análisis detallado', 'descripcion' => 'Informes complejos',
            'nombre_tecnico' => 'DeepSeek V4.1 Flash 1017', 'autor' => 'DeepSeek',
        ],
    ];

    private const CONSULTAS_REFERENCIA = 100;

    private const TOKENS_ENTRADA_REFERENCIA = 8000;

    private const TOKENS_SALIDA_REFERENCIA = 2000;

    private const TOPE_CATALOGO_USD = 0.30;

    public const PROVEEDORES = [
        'groq' => [
            'id' => 'groq',
            'nombre' => 'Groq Cloud',
            'subtitulo' => 'Free Key y Developer',
            'base_url' => 'https://api.groq.com/openai/v1',
            'placeholder_key' => 'gsk_...',
            'console_url' => 'https://console.groq.com/keys',
        ],
        'openai' => [
            'id' => 'openai',
            'nombre' => 'OpenAI',
            'subtitulo' => 'ChatGPT API · Modelos GPT',
            'base_url' => 'https://api.openai.com/v1',
            'placeholder_key' => 'sk-...',
            'console_url' => 'https://platform.openai.com/api-keys',
        ],
        'gemini' => [
            'id' => 'gemini',
            'nombre' => 'Google Gemini',
            'subtitulo' => 'Modelos Gemini rápidos',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'placeholder_key' => 'AIza...',
            'console_url' => 'https://aistudio.google.com/apikey',
        ],
        'openrouter' => [
            'id' => 'openrouter',
            'nombre' => 'OpenRouter',
            'subtitulo' => 'Multi-modelo prepago',
            'base_url' => 'https://openrouter.ai/api/v1',
            'placeholder_key' => 'sk-or-...',
            'console_url' => 'https://openrouter.ai/keys',
        ],
        'anthropic' => [
            'id' => 'anthropic',
            'nombre' => 'Anthropic Claude',
            'subtitulo' => 'Redacción avanzada',
            'base_url' => 'https://api.anthropic.com/v1',
            'placeholder_key' => 'sk-ant-...',
            'console_url' => 'https://console.anthropic.com/settings/keys',
        ],
        'custom' => [
            'id' => 'custom',
            'nombre' => 'Compatible OpenAI',
            'subtitulo' => 'Endpoint o proxy propio',
            'base_url' => 'https://api.openai.com/v1',
            'placeholder_key' => 'sk-...',
            'console_url' => '',
        ],
    ];

    public const MODELOS_SISTEMA = [
        [
            'id' => self::MODELO_CHAT_DEFAULT,
            'model_id' => self::MODELO_CHAT_DEFAULT,
            'nombre' => 'Análisis - Bajo gasto',
            'nombre_tecnico' => 'GPT-OSS 120B',
            'subtitulo' => 'Uso diario recomendado',
            'proveedor' => 'groq',
            'proveedor_nombre' => 'Groq Cloud',
            'origen' => 'sistema',
            'recomendado_para' => 'Copiloto Pedagógico',
        ],
        [
            'id' => self::MODELO_INFORMES_DEFAULT,
            'model_id' => self::MODELO_INFORMES_DEFAULT,
            'nombre' => 'Informes - Gasto medio',
            'nombre_tecnico' => 'Qwen 3.8 27B',
            'subtitulo' => 'Redacción formal',
            'proveedor' => 'groq',
            'proveedor_nombre' => 'Groq Cloud',
            'origen' => 'sistema',
            'recomendado_para' => 'Informes',
        ],
        [
            'id' => 'openai/gpt-oss-20b',
            'model_id' => 'openai/gpt-oss-20b',
            'nombre' => 'Rápido - Mínimo gasto',
            'nombre_tecnico' => 'GPT-OSS 20B',
            'subtitulo' => 'Consultas simples al instante',
            'proveedor' => 'groq',
            'proveedor_nombre' => 'Groq Cloud',
            'origen' => 'sistema',
            'recomendado_para' => 'Consultas rápidas',
        ],
    ];

    /**
     * Planes institucionales enfocados en Groq Free Key, Groq Developer y OpenAI (ChatGPT API),
     * más alternativas secundarias compatibles.
     */
    public const PLANES_COLEGIO = [
        'gratuito_groq' => [
            'id' => 'gratuito_groq',
            'nombre' => 'Groq Cloud · Free Key',
            'subtitulo' => 'Gratuito · Piloto escolar',
            'categoria' => 'gratuito',
            'principal' => true,
            'destacado' => false,
            'etiqueta' => 'Gratis · $0',
            'proveedor' => 'groq',
            'proveedor_nombre' => 'Groq Cloud',
            'console_url' => 'https://console.groq.com/keys',
            'modelo_chat_sugerido' => 'openai/gpt-oss-120b',
            'modelo_informes_sugerido' => 'openai/gpt-oss-120b',
            'entrada_por_millon' => 0.0,
            'salida_por_millon' => 0.0,
            'presupuesto_sugerido_usd' => 0.0,
            'solicitudes_diarias_sugeridas' => 900,
            'limites_resumen' => '~30 req/min · 1.000 req/día · 200K tokens/día',
            'privacidad' => 'Sin entrenamiento · Anonimizado por SAPE',
            'ideal_para' => 'Piloto inicial, pruebas y demostraciones',
        ],
        'pago_groq_developer' => [
            'id' => 'pago_groq_developer',
            'nombre' => 'Groq Cloud · Developer',
            'subtitulo' => 'Pago por uso · Ultrarrápido',
            'categoria' => 'pago',
            'principal' => true,
            'destacado' => true,
            'etiqueta' => 'Menor costo',
            'proveedor' => 'groq',
            'proveedor_nombre' => 'Groq Cloud',
            'console_url' => 'https://console.groq.com/keys',
            'modelo_chat_sugerido' => 'openai/gpt-oss-120b',
            'modelo_informes_sugerido' => 'openai/gpt-oss-120b',
            'entrada_por_millon' => 0.15,
            'salida_por_millon' => 0.60,
            'presupuesto_sugerido_usd' => 10.0,
            'solicitudes_diarias_sugeridas' => 5000,
            'limites_resumen' => '1.000+ req/min · 250K+ tokens/min · Spend Limits',
            'privacidad' => 'Pago por uso con tope · Anonimizado',
            'ideal_para' => 'Operación escolar completa al menor costo',
        ],
        'pago_openai' => [
            'id' => 'pago_openai',
            'nombre' => 'OpenAI · ChatGPT API',
            'subtitulo' => 'Pago por uso · GPT-4.1 / 4o Mini',
            'categoria' => 'pago',
            'principal' => true,
            'destacado' => true,
            'etiqueta' => 'Más estable',
            'proveedor' => 'openai',
            'proveedor_nombre' => 'OpenAI',
            'console_url' => 'https://platform.openai.com/api-keys',
            'modelo_chat_sugerido' => 'gpt-4.1-mini',
            'modelo_informes_sugerido' => 'gpt-4.1-mini',
            'entrada_por_millon' => 0.40,
            'salida_por_millon' => 1.60,
            'presupuesto_sugerido_usd' => 20.0,
            'solicitudes_diarias_sugeridas' => 5000,
            'limites_resumen' => 'Alta disponibilidad · Excelente español formal',
            'privacidad' => 'API comercial sin entrenamiento · Anonimizado',
            'ideal_para' => 'Consejos de evaluación e informes Decreto 67',
        ],
        'pago_gemini' => [
            'id' => 'pago_gemini',
            'nombre' => 'Google Gemini · Pago',
            'subtitulo' => 'Google Cloud · 1M contexto',
            'categoria' => 'pago',
            'principal' => false,
            'destacado' => false,
            'etiqueta' => 'Alternativa Google',
            'proveedor' => 'gemini',
            'proveedor_nombre' => 'Google Gemini',
            'console_url' => 'https://aistudio.google.com/apikey',
            'modelo_chat_sugerido' => 'gemini-2.5-flash',
            'modelo_informes_sugerido' => 'gemini-2.5-flash',
            'entrada_por_millon' => 0.30,
            'salida_por_millon' => 2.50,
            'presupuesto_sugerido_usd' => 20.0,
            'solicitudes_diarias_sugeridas' => 5000,
            'limites_resumen' => 'Ventana 1M tokens · Facturación Google Cloud',
            'privacidad' => 'Sin entrenamiento al activar pago',
            'ideal_para' => 'Colegios con ecosistema Google Workspace',
        ],
        'pago_openrouter' => [
            'id' => 'pago_openrouter',
            'nombre' => 'OpenRouter · Prepago',
            'subtitulo' => 'Créditos prepago · Multi-modelo',
            'categoria' => 'pago',
            'principal' => false,
            'destacado' => false,
            'etiqueta' => 'Sin sobregiro',
            'proveedor' => 'openrouter',
            'proveedor_nombre' => 'OpenRouter',
            'console_url' => 'https://openrouter.ai/keys',
            'modelo_chat_sugerido' => 'openai/gpt-4.1-mini',
            'modelo_informes_sugerido' => 'openai/gpt-4.1-mini',
            'entrada_por_millon' => 0.42,
            'salida_por_millon' => 1.69,
            'presupuesto_sugerido_usd' => 15.0,
            'solicitudes_diarias_sugeridas' => 5000,
            'limites_resumen' => 'Saldo prepago estricto · 1 clave, varios modelos',
            'privacidad' => 'Zero Data Retention (ZDR) configurable',
            'ideal_para' => 'Presupuesto cerrado sin tarjeta recurrente',
        ],
        'pago_anthropic' => [
            'id' => 'pago_anthropic',
            'nombre' => 'Anthropic · Claude',
            'subtitulo' => 'Redacción pedagógica avanzada',
            'categoria' => 'pago',
            'principal' => false,
            'destacado' => false,
            'etiqueta' => 'Premium',
            'proveedor' => 'anthropic',
            'proveedor_nombre' => 'Anthropic Claude',
            'console_url' => 'https://console.anthropic.com/settings/keys',
            'modelo_chat_sugerido' => 'claude-haiku-4-5',
            'modelo_informes_sugerido' => 'claude-sonnet-4-6',
            'entrada_por_millon' => 1.00,
            'salida_por_millon' => 5.00,
            'presupuesto_sugerido_usd' => 30.0,
            'solicitudes_diarias_sugeridas' => 4000,
            'limites_resumen' => 'Alta calidad en redacción formal',
            'privacidad' => 'API comercial sin entrenamiento',
            'ideal_para' => 'Informes extensos con mayor presupuesto',
        ],
    ];

    public const TARIFAS_MODELOS = [
        'openai/gpt-oss-120b' => [0.15, 0.60],
        'openai/gpt-oss-20b' => [0.075, 0.30],
        'qwen/qwen3.8-27b' => [0.80, 4.00],
        'gpt-4o-mini' => [0.15, 0.60],
        'gpt-4.1-mini' => [0.40, 1.60],
        'gpt-4.1-nano' => [0.10, 0.40],
        'gpt-5-mini' => [0.25, 2.00],
        'gpt-4o' => [2.50, 10.00],
        'gemini-2.5-flash-lite' => [0.10, 0.40],
        'gemini-2.5-flash' => [0.30, 2.50],
        'gemini-2.5-pro' => [1.25, 10.00],
        'claude-haiku-4-5' => [1.00, 5.00],
        'claude-3-5-haiku-latest' => [0.80, 4.00],
        'claude-sonnet-4-6' => [3.00, 15.00],
        'claude-sonnet-4-5' => [3.00, 15.00],
        'openai/gpt-4.1-mini' => [0.42, 1.69],
        'openai/gpt-4o-mini' => [0.16, 0.63],
        'google/gemini-2.5-flash' => [0.32, 2.64],
    ];

    public function configuracionPorDefecto(): array
    {
        return [
            'modelo_activo_id' => self::MODELO_CHAT_DEFAULT,
            'usar_mismo_modelo_agentes' => true,
            'modelo_chat_id' => self::MODELO_CHAT_DEFAULT,
            'modelo_informes_id' => self::MODELO_INFORMES_DEFAULT,
            'tono_ia' => 'formal_decreto67',
            'extension_ia' => 'equilibrada',
            'precision_ia' => 'balanceado',
            'instrucciones_ia' => '',
            'formato_visual_ia' => 'markdown',
            'efecto_escritura_ia' => true,
            'tamano_texto_chat' => 'normal',
            'mostrar_sugerencias_chat' => true,
            'modelos_personalizados' => [],
            'metricas_consumo' => [
                'total_tokens' => 0,
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_consultas' => 0,
                'ultima_consulta' => null,
                'por_modelo' => [],
            ],
        ];
    }

    public function obtenerConfiguracionCruda(?User $user): array
    {
        $defecto = $this->configuracionPorDefecto();
        if (! $user) {
            return $defecto;
        }

        try {
            $guardada = $user->configuracion_ia;
            if (! is_array($guardada)) {
                return $defecto;
            }

            $configuracion = array_merge($defecto, $guardada);
            foreach (['modelo_activo_id', 'modelo_chat_id', 'modelo_informes_id'] as $campo) {
                if ($configuracion[$campo] === self::MODELO_LLAMA_RETIRADO) {
                    $configuracion[$campo] = $defecto[$campo];
                }
            }

            return $configuracion;
        } catch (\Throwable) {
            return $defecto;
        }
    }

    public function enmascararApiKey(string $apiKey): string
    {
        $limpia = trim($apiKey);
        $len = strlen($limpia);
        if ($len === 0) {
            return '';
        }
        if ($len <= 8) {
            return substr($limpia, 0, 2).'••••'.substr($limpia, -2);
        }

        return substr($limpia, 0, 4).'••••••'.substr($limpia, -4);
    }

    public function estimarCostoUsd(string $modelId, int $promptTokens, int $completionTokens, string $planActivo = ''): float
    {
        if ($planActivo === 'gratuito_groq') {
            return 0.0;
        }

        $tarifa = self::TARIFAS_MODELOS[$modelId] ?? null;
        if ($tarifa === null) {
            $lower = strtolower($modelId);
            foreach (self::TARIFAS_MODELOS as $clave => $valores) {
                if (str_contains($lower, strtolower($clave))) {
                    $tarifa = $valores;
                    break;
                }
            }
        }

        if ($tarifa === null) {
            $plan = self::PLANES_COLEGIO[$planActivo] ?? null;
            $tarifa = $plan
                ? [(float) $plan['entrada_por_millon'], (float) $plan['salida_por_millon']]
                : [0.25, 1.00];
        }

        $costo = (($promptTokens / 1_000_000) * $tarifa[0]) + (($completionTokens / 1_000_000) * $tarifa[1]);

        return round($costo, 6);
    }

    public function obtenerConfiguracionInstitucionalPublica(bool $incluirDetallesAdmin = false): array
    {
        $inst = ConfiguracionIAInstitucional::vigente();
        $openRouter = $this->conexionInstitucionalOpenRouter($inst);
        $tieneClaveEnv = $openRouter['clave_env'] !== '';
        $tieneClaveBd = $openRouter['clave_bd'] !== '';
        $planId = 'pago_openrouter';
        $planInfo = self::PLANES_COLEGIO[$planId];
        $proveedorInfo = self::PROVEEDORES['openrouter'];
        $modelo = $openRouter['modelo'];
        $origen = $tieneClaveBd ? 'institucional_bd' : ($tieneClaveEnv ? 'servidor_env' : 'pendiente');

        $datos = [
            'configurada' => $tieneClaveBd || $tieneClaveEnv,
            'tiene_clave_bd' => $tieneClaveBd,
            'tiene_clave_env' => $tieneClaveEnv,
            'origen' => $origen,
            'plan_activo' => $planId,
            'plan_nombre' => 'IA del colegio',
            'plan_categoria' => $planInfo['categoria'],
            'proveedor' => 'openrouter',
            'proveedor_nombre' => $proveedorInfo['nombre'],
            'base_url' => $proveedorInfo['base_url'],
            'modelo_chat' => $modelo,
            'modelo_informes' => $modelo,
            'modelo_nombre' => self::MODELOS_CATALOGO_INSTITUCIONAL[$modelo]['nombre'] ?? 'Modelo institucional',
            'modelo_nombre_tecnico' => self::MODELOS_CATALOGO_INSTITUCIONAL[$modelo]['nombre_tecnico'] ?? $this->nombreTecnicoModelo($modelo),
            'modelo_autor' => self::MODELOS_CATALOGO_INSTITUCIONAL[$modelo]['autor'] ?? null,
            'permitir_clave_personal_docentes' => false,
            'solicitudes_diarias_limite' => $inst?->solicitudes_diarias_limite ?: (int) config('services.ia.solicitudes_diarias', 2000),
            'verificada_en' => $tieneClaveBd ? $inst?->verificada_en?->toIso8601String() : null,
        ];

        if ($incluirDetallesAdmin) {
            $mesActual = now()->format('Y-m');
            $metricas = is_array($inst?->metricas_mensuales) ? $inst->metricas_mensuales : [];
            if (($metricas['mes'] ?? '') !== $mesActual) {
                $metricas = [
                    'mes' => $mesActual,
                    'total_consultas' => 0,
                    'prompt_tokens' => 0,
                    'completion_tokens' => 0,
                    'total_tokens' => 0,
                    'costo_estimado_usd' => 0.0,
                    'por_modelo' => [],
                ];
            }

            $presupuesto = $inst ? (float) $inst->presupuesto_mensual_usd : (float) $planInfo['presupuesto_sugerido_usd'];
            $alertaPct = $inst ? (int) $inst->alerta_porcentaje : 80;
            $costoMes = (float) ($metricas['costo_estimado_usd'] ?? 0.0);

            $datos['api_key_masked'] = $this->enmascararApiKey($openRouter['clave_bd']);
            $datos['presupuesto_mensual_usd'] = $presupuesto;
            $datos['alerta_porcentaje'] = $alertaPct;
            $datos['metricas_mensuales'] = $metricas;
            $datos['estado_presupuesto'] = $this->evaluarEstadoPresupuesto($planInfo['categoria'], $costoMes, $presupuesto, $alertaPct);
        }

        return $datos;
    }

    public function evaluarEstadoPresupuesto(string $categoriaPlan, float $costoMesUsd, float $presupuestoUsd, int $alertaPct = 80): array
    {
        if ($categoriaPlan === 'gratuito' || $presupuestoUsd <= 0) {
            return [
                'porcentaje' => 0,
                'nivel' => 'gratuito',
                'mensaje' => 'Plan gratuito sin cobro por tokens.',
            ];
        }

        $porcentaje = round(($costoMesUsd / $presupuestoUsd) * 100, 1);

        if ($porcentaje >= 100) {
            return [
                'porcentaje' => $porcentaje,
                'nivel' => 'excedido',
                'mensaje' => 'El consumo estimado alcanzó el 100% del presupuesto mensual configurado.',
            ];
        }

        if ($porcentaje >= 90) {
            return [
                'porcentaje' => $porcentaje,
                'nivel' => 'critico',
                'mensaje' => 'Consumo cercano al tope mensual (90% o más). Revisa la consola del proveedor.',
            ];
        }

        if ($porcentaje >= max(10, min(100, $alertaPct))) {
            return [
                'porcentaje' => $porcentaje,
                'nivel' => 'aviso',
                'mensaje' => "Se superó el umbral de alerta ({$alertaPct}%) del presupuesto mensual.",
            ];
        }

        return [
            'porcentaje' => $porcentaje,
            'nivel' => 'normal',
            'mensaje' => 'Consumo dentro del presupuesto mensual del colegio.',
        ];
    }

    public function guardarClaveOpenRouter(User $admin, string $clave): array
    {
        $baseUrl = self::PROVEEDORES['openrouter']['base_url'];
        $clave = trim($clave);
        $headers = ProveedorIAAdapter::headersModelos('openrouter', $clave);

        try {
            $respuesta = ConexionIA::cliente($baseUrl, $headers, 10)->get('key');
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['api_key' => 'No pudimos verificar la clave. Intenta nuevamente.']);
        }

        $datosClave = $respuesta->json('data');
        $esClaveDeGestion = ($datosClave['is_management_key'] ?? null) === true;
        if (! $respuesta->successful() || ! is_array($datosClave) || $esClaveDeGestion) {
            $mensaje = in_array($respuesta->status(), [401, 403], true) || $esClaveDeGestion
                ? 'Ingresa una clave API de OpenRouter que pueda generar respuestas.'
                : 'No pudimos verificar la clave. Intenta nuevamente.';
            throw ValidationException::withMessages(['api_key' => $mensaje]);
        }

        return $this->guardarConfiguracionOpenRouter($admin, clave: $clave);
    }

    public function obtenerCatalogoInstitucional(): ?array
    {
        $conexion = $this->conexionInstitucionalOpenRouter(ConfiguracionIAInstitucional::vigente());
        $clave = $conexion['clave_bd'] ?: $conexion['clave_env'];

        if ($clave === '') {
            throw ValidationException::withMessages(['api_key' => 'Configura la clave de IA del colegio para consultar los modelos.']);
        }

        $baseUrl = self::PROVEEDORES['openrouter']['base_url'];
        $headers = ProveedorIAAdapter::headersModelos('openrouter', $clave);
        try {
            $respuesta = ConexionIA::cliente($baseUrl, $headers, 10)->get('models', [
                'input_modalities' => 'text',
                'output_modalities' => 'text',
                'zdr' => 'true',
            ]);
        } catch (ConnectionException) {
            return null;
        }

        $datos = $respuesta->json('data');
        if (! $respuesta->successful() || ! is_array($datos) || ! array_is_list($datos)) {
            return null;
        }

        $opciones = self::MODELOS_CATALOGO_INSTITUCIONAL;
        $disponibles = array_fill_keys(array_keys($opciones), null);
        foreach ($datos as $modelo) {
            $id = $modelo['id'] ?? null;
            if (! is_string($id) || ! isset($opciones[$id]) || isset($disponibles[$id])) {
                continue;
            }

            if (ProveedorIAAdapter::filtrarModelosChat([$modelo], 'openrouter') === []
                || ! in_array('tools', (array) ($modelo['supported_parameters'] ?? []), true)) {
                continue;
            }

            $costo = $this->costoReferenciaCatalogo((array) ($modelo['pricing'] ?? []));
            if ($costo === null || $costo > self::TOPE_CATALOGO_USD) {
                continue;
            }

            $disponibles[$id] = $opciones[$id] + [
                'id' => $id,
                'costo_estimado_usd_100' => $costo,
                'nivel_gasto' => match (true) {
                    $costo <= 0.10 => 'bajo',
                    $costo <= 0.20 => 'medio',
                    default => 'alto',
                },
            ];
        }

        return array_values(array_filter($disponibles));
    }

    public function guardarModeloInstitucionalOpenRouter(User $admin, string $modelo): ?array
    {
        $catalogo = $this->obtenerCatalogoInstitucional();
        if ($catalogo === null) {
            return null;
        }

        if (! in_array($modelo, array_column($catalogo, 'id'), true)) {
            throw ValidationException::withMessages(['modelo_id' => 'Este modelo ya no está disponible. Elige otra opción del catálogo.']);
        }

        return $this->guardarConfiguracionOpenRouter($admin, modelo: $modelo);
    }

    private function guardarConfiguracionOpenRouter(User $admin, ?string $clave = null, ?string $modelo = null): array
    {
        DB::transaction(function () use ($admin, $clave, $modelo): void {
            $inst = ConfiguracionIAInstitucional::query()->lockForUpdate()->firstOrCreate([
                'clave' => ConfiguracionIAInstitucional::CLAVE_PRINCIPAL,
            ]);

            if ($inst->proveedor !== 'openrouter') {
                $inst->api_key_cifrada = null;
                $inst->verificada_en = null;
            }
            if ($clave !== null) {
                $inst->api_key_cifrada = $clave;
                $inst->verificada_en = now();
            }

            $modelo ??= $this->modeloInstitucionalOpenRouter($inst);
            $inst->fill([
                'plan_activo' => 'pago_openrouter',
                'proveedor' => 'openrouter',
                'base_url' => self::PROVEEDORES['openrouter']['base_url'],
                'modelo_chat' => $modelo,
                'modelo_informes' => $modelo,
                'permitir_clave_personal_docentes' => false,
                'actualizado_por' => $admin->id,
            ])->save();
        });

        return $this->obtenerConfiguracionInstitucionalPublica(true);
    }

    private function costoReferenciaCatalogo(array $precios): ?float
    {
        $entrada = $precios['prompt'] ?? null;
        $salida = $precios['completion'] ?? null;
        $cargoSolicitud = $precios['request'] ?? 0;

        foreach ([$entrada, $salida, $cargoSolicitud] as $precio) {
            if (! is_numeric($precio) || ! is_finite((float) $precio) || (float) $precio < 0) {
                return null;
            }
        }

        return round((self::TOKENS_ENTRADA_REFERENCIA * (float) $entrada
            + self::TOKENS_SALIDA_REFERENCIA * (float) $salida
            + (float) $cargoSolicitud) * self::CONSULTAS_REFERENCIA, 9);
    }

    /** @return array{clave_env: string, clave_bd: string, modelo: string} */
    private function conexionInstitucionalOpenRouter(?ConfiguracionIAInstitucional $inst): array
    {
        $esOpenRouter = $inst?->proveedor === 'openrouter';

        return [
            'clave_env' => trim((string) config('services.ia.openrouter_api_key')),
            'clave_bd' => $esOpenRouter ? trim((string) $inst->api_key_cifrada) : '',
            'modelo' => $this->modeloInstitucionalOpenRouter($inst),
        ];
    }

    private function modeloInstitucionalOpenRouter(?ConfiguracionIAInstitucional $inst): string
    {
        return ($inst?->proveedor === 'openrouter' ? trim((string) $inst->modelo_chat) : '')
            ?: self::MODELO_CHAT_DEFAULT;
    }

    public function obtenerConfiguracionPublica(?User $user): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);
        $credencialActiva = $this->resolverCredencialesAgente($user, 'chat');
        $modelo = [
            'id' => self::MODELO_INSTITUCIONAL_ID,
            'model_id' => $credencialActiva['model'],
            'nombre' => $credencialActiva['modelo_nombre'],
            'proveedor' => $credencialActiva['proveedor'],
            'proveedor_nombre' => 'Modelo del colegio',
            'origen' => 'institucional',
        ];

        $metricasCrudas = is_array($cruda['metricas_consumo'] ?? null)
            ? $cruda['metricas_consumo']
            : [];

        $metricasPublicas = [
            'total_tokens' => (int) ($metricasCrudas['total_tokens'] ?? 0),
            'prompt_tokens' => (int) ($metricasCrudas['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($metricasCrudas['completion_tokens'] ?? 0),
            'total_consultas' => (int) ($metricasCrudas['total_consultas'] ?? 0),
            'ultima_consulta' => $metricasCrudas['ultima_consulta'] ?? null,
            'por_modelo' => is_array($metricasCrudas['por_modelo'] ?? null) ? $metricasCrudas['por_modelo'] : [],
        ];

        return [
            'modelo_activo_id' => self::MODELO_INSTITUCIONAL_ID,
            'modelo_activo_nombre' => $modelo['nombre'],
            'modelo_activo_proveedor' => $modelo['proveedor_nombre'],
            'usar_mismo_modelo_agentes' => true,
            'modelo_chat_id' => self::MODELO_INSTITUCIONAL_ID,
            'modelo_informes_id' => self::MODELO_INSTITUCIONAL_ID,
            'tono_ia' => (string) ($cruda['tono_ia'] ?? 'formal_decreto67'),
            'extension_ia' => (string) ($cruda['extension_ia'] ?? 'equilibrada'),
            'precision_ia' => (string) ($cruda['precision_ia'] ?? 'balanceado'),
            'instrucciones_ia' => (string) ($cruda['instrucciones_ia'] ?? ''),
            'formato_visual_ia' => (string) ($cruda['formato_visual_ia'] ?? 'markdown'),
            'efecto_escritura_ia' => (bool) ($cruda['efecto_escritura_ia'] ?? true),
            'tamano_texto_chat' => (string) ($cruda['tamano_texto_chat'] ?? 'normal'),
            'mostrar_sugerencias_chat' => (bool) ($cruda['mostrar_sugerencias_chat'] ?? true),
            'modelos_sistema' => [$modelo],
            'modelos_personalizados' => [],
            'proveedores' => [self::PROVEEDORES['openrouter']],
            'metricas_consumo' => $metricasPublicas,
            'conexion_activa' => [
                'configurada' => $credencialActiva['api_key'] !== '',
                'modelo' => $credencialActiva['model'],
                'modelo_id' => $credencialActiva['modelo_id'],
                'modelo_nombre' => $credencialActiva['modelo_nombre'],
                'modelo_tecnico' => $credencialActiva['modelo_tecnico'] ?? null,
                'modelo_etiqueta' => $credencialActiva['modelo_etiqueta'] ?? $credencialActiva['modelo_nombre'],
                'proveedor' => $credencialActiva['proveedor'],
                'proveedor_nombre' => $credencialActiva['proveedor_nombre'],
                'origen' => $credencialActiva['origen_credencial'],
                'plan_activo' => $credencialActiva['plan_activo'],
                'plan_nombre' => 'IA del colegio',
            ],
        ];
    }

    public function agregarModeloPersonalizado(User $user, array $datos): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);
        $proveedorId = array_key_exists($datos['proveedor'] ?? '', self::PROVEEDORES)
            ? $datos['proveedor']
            : 'groq';
        $proveedorInfo = self::PROVEEDORES[$proveedorId];

        $modelId = trim((string) $datos['model_id']);
        $nombre = trim((string) ($datos['nombre'] ?? '')) ?: $this->nombreLegibleModelo($modelId);
        $subtitulo = trim((string) ($datos['subtitulo'] ?? '')) ?: ($proveedorInfo['nombre'].' · Clave propia');
        $baseUrl = ConexionIA::validarBaseUrl(($datos['base_url'] ?? '') ?: $proveedorInfo['base_url']);
        $apiKey = trim((string) $datos['api_key']);

        $personalizados = is_array($cruda['modelos_personalizados'] ?? null)
            ? $cruda['modelos_personalizados']
            : [];

        $existenteIdx = null;
        foreach ($personalizados as $idx => $item) {
            if (($item['model_id'] ?? '') === $modelId && ($item['proveedor'] ?? '') === $proveedorId) {
                $existenteIdx = $idx;
                break;
            }
        }

        $idUnico = $existenteIdx !== null
            ? $personalizados[$existenteIdx]['id']
            : 'custom_'.Str::lower(Str::random(8));

        $nuevoModelo = [
            'id' => $idUnico,
            'model_id' => $modelId,
            'nombre' => Str::limit($nombre, 48, ''),
            'subtitulo' => Str::limit($subtitulo, 48, ''),
            'proveedor' => $proveedorId,
            'base_url' => $baseUrl,
            'api_key' => $apiKey,
        ];

        if ($existenteIdx !== null) {
            $personalizados[$existenteIdx] = $nuevoModelo;
        } else {
            $personalizados[] = $nuevoModelo;
        }

        $cruda['modelos_personalizados'] = array_values($personalizados);

        if (! empty($datos['activar_inmediatamente'])) {
            $cruda['modelo_activo_id'] = $idUnico;
            $cruda['modelo_chat_id'] = $idUnico;
            $cruda['modelo_informes_id'] = $idUnico;
        }

        $user->configuracion_ia = $cruda;
        $user->save();

        return $this->obtenerConfiguracionPublica($user);
    }

    public function eliminarModeloPersonalizado(User $user, string $modeloId): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);
        $personalizados = array_filter(
            $cruda['modelos_personalizados'] ?? [],
            fn ($m) => ($m['id'] ?? '') !== $modeloId
        );
        $cruda['modelos_personalizados'] = array_values($personalizados);

        $tieneInstitucional = trim((string) (ConfiguracionIAInstitucional::vigente()?->api_key_cifrada ?? '')) !== '';
        $fallbackChat = $tieneInstitucional ? self::MODELO_INSTITUCIONAL_ID : self::MODELO_CHAT_DEFAULT;
        $fallbackInformes = $tieneInstitucional ? self::MODELO_INSTITUCIONAL_ID : self::MODELO_INFORMES_DEFAULT;

        if (($cruda['modelo_activo_id'] ?? '') === $modeloId) {
            $cruda['modelo_activo_id'] = $fallbackChat;
        }
        if (($cruda['modelo_chat_id'] ?? '') === $modeloId) {
            $cruda['modelo_chat_id'] = $fallbackChat;
        }
        if (($cruda['modelo_informes_id'] ?? '') === $modeloId) {
            $cruda['modelo_informes_id'] = $fallbackInformes;
        }

        $user->configuracion_ia = $cruda;
        $user->save();

        return $this->obtenerConfiguracionPublica($user);
    }

    public function actualizarPreferenciasIA(User $user, array $ajustes): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);

        $camposPermitidos = [
            'modelo_activo_id',
            'usar_mismo_modelo_agentes',
            'modelo_chat_id',
            'modelo_informes_id',
            'tono_ia',
            'extension_ia',
            'precision_ia',
            'instrucciones_ia',
            'formato_visual_ia',
            'efecto_escritura_ia',
            'tamano_texto_chat',
            'mostrar_sugerencias_chat',
        ];

        foreach ($camposPermitidos as $campo) {
            if (array_key_exists($campo, $ajustes)) {
                $cruda[$campo] = $ajustes[$campo];
            }
        }

        $user->configuracion_ia = $cruda;
        $user->save();

        return $this->obtenerConfiguracionPublica($user);
    }

    /** Resuelve la conexión del colegio y las preferencias de respuesta del agente. */
    public function resolverCredencialesAgente(?User $user, string $agente = 'chat', array $overrides = []): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);
        $openRouter = $this->conexionInstitucionalOpenRouter(ConfiguracionIAInstitucional::vigente());
        $proveedor = self::PROVEEDORES['openrouter'];
        $apiKey = $openRouter['clave_bd'] ?: $openRouter['clave_env'];
        $modelId = $openRouter['modelo'];
        $modeloNombre = self::MODELOS_CATALOGO_INSTITUCIONAL[$modelId]['nombre'] ?? 'Modelo institucional';

        $tono = $overrides['tono_ia'] ?? ($cruda['tono_ia'] ?? 'formal_decreto67');
        $extension = $overrides['extension_ia'] ?? ($cruda['extension_ia'] ?? 'equilibrada');
        $precision = $overrides['precision_ia'] ?? ($cruda['precision_ia'] ?? 'balanceado');
        $formatoVisual = $overrides['formato_visual_ia'] ?? ($cruda['formato_visual_ia'] ?? 'markdown');
        $instrucciones = trim((string) ($overrides['instrucciones_ia'] ?? ($cruda['instrucciones_ia'] ?? '')));

        $temperature = match ($precision) {
            'estricto' => 0.2,
            'dinamico' => 0.8,
            default => ($agente === 'informes' ? 0.4 : 0.5),
        };

        $maxTokens = match ($extension) {
            'breve' => 450,
            'detallada' => 1400,
            default => 850,
        };

        $instruccionTono = match ($tono) {
            'cercano_familia' => 'Utiliza un tono cálido, empático, constructivo y fácil de comprender para las familias y apoderados.',
            'ejecutivo_breve' => 'Utiliza un tono ejecutivo, sintético y enfocado en puntos accionables concretos.',
            default => 'Utiliza un tono institucional, riguroso y alineado al Decreto 67 de evaluación y acompañamiento pedagógico.',
        };

        $instruccionExtension = match ($extension) {
            'breve' => 'Sé conciso y directo (máximo 2 párrafos cortos o 4 puntos clave).',
            'detallada' => 'Desarrolla un análisis detallado y estructurado con pasos prácticos.',
            default => 'Mantén una extensión equilibrada y clara.',
        };

        $modeloTecnico = $this->nombreTecnicoModelo($modelId);
        $modeloEtiqueta = $this->etiquetaCompletaModelo($modelId, $modeloNombre);

        return [
            'model' => $modelId,
            'modelo_id' => self::MODELO_INSTITUCIONAL_ID,
            'modelo_nombre' => $modeloNombre,
            'modelo_tecnico' => $modeloTecnico,
            'modelo_etiqueta' => $modeloEtiqueta,
            'proveedor' => 'openrouter',
            'base_url' => $proveedor['base_url'],
            'api_key' => $apiKey,
            'headers' => ProveedorIAAdapter::headers('openrouter', $apiKey),
            'proveedor_nombre' => $proveedor['nombre'],
            'origen_credencial' => $openRouter['clave_bd'] !== '' ? 'institucional_bd' : ($apiKey !== '' ? 'servidor_env' : 'ninguna'),
            'plan_activo' => 'pago_openrouter',
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'tono' => $tono,
            'extension' => $extension,
            'precision' => $precision,
            'formato_visual' => $formatoVisual,
            'instrucciones_personalizadas' => $instrucciones,
            'instruccion_tono' => $instruccionTono,
            'instruccion_extension' => $instruccionExtension,
        ];
    }

    public function nombreLegibleModelo(string $modelId): string
    {
        $catalogoNombres = [
            'openai/gpt-oss-120b' => 'Análisis - Bajo gasto',
            'openai/gpt-oss-20b' => 'Rápido - Mínimo gasto',
            'qwen/qwen3.8-27b' => 'Informes - Gasto medio',
            'llama-3.3-70b-versatile' => 'Respaldo General - Bajo gasto',
            'gpt-4.1-mini' => 'Equilibrado - Gasto medio',
            'gpt-4o-mini' => 'Rápido - Bajo gasto',
            'gpt-5-mini' => 'Análisis - Gasto medio',
            'gpt-4o' => 'Avanzado - Alto gasto',
            'gemini-2.5-flash' => 'Equilibrado - Gasto medio',
            'gemini-2.5-flash-lite' => 'Rápido - Mínimo gasto',
            'gemini-2.5-pro' => 'Análisis Profundo - Alto gasto',
            'openai/gpt-4.1-mini' => 'Equilibrado - Gasto medio',
            'google/gemini-2.5-flash' => 'Rápido - Gasto medio',
            'anthropic/claude-haiku-4-5' => 'Redacción - Gasto medio',
            'claude-haiku-4-5' => 'Redacción Ágil - Gasto medio',
            'claude-sonnet-4-6' => 'Redacción Premium - Alto gasto',
        ];

        return $catalogoNombres[$modelId] ?? $modelId;
    }

    public function nombreTecnicoModelo(string $modelId): ?string
    {
        $catalogoTecnico = [
            'openai/gpt-oss-120b' => 'GPT-OSS 120B',
            'openai/gpt-oss-20b' => 'GPT-OSS 20B',
            'qwen/qwen3.8-27b' => 'Qwen 3.8 27B',
            'llama-3.3-70b-versatile' => 'Llama 3.3 70B',
            'gpt-4.1-mini' => 'GPT-4.1 Mini',
            'gpt-4o-mini' => 'GPT-4o Mini',
            'gpt-5-mini' => 'GPT-5 Mini',
            'gpt-4o' => 'GPT-4o',
            'gemini-2.5-flash' => 'Gemini 2.5 Flash',
            'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash-Lite',
            'gemini-2.5-pro' => 'Gemini 2.5 Pro',
            'openai/gpt-4.1-mini' => 'GPT-4.1 Mini',
            'google/gemini-2.5-flash' => 'Gemini 2.5 Flash',
            'anthropic/claude-haiku-4-5' => 'Claude Haiku 4.5',
            'claude-haiku-4-5' => 'Claude Haiku 4.5',
            'claude-sonnet-4-6' => 'Claude Sonnet 4.6',
        ];

        return $catalogoTecnico[$modelId] ?? ($modelId !== '' ? $modelId : null);
    }

    public function etiquetaCompletaModelo(string $modelId, ?string $nombreBase = null): string
    {
        $nombre = trim((string) ($nombreBase ?: $this->nombreLegibleModelo($modelId)));
        $tecnico = $this->nombreTecnicoModelo($modelId);

        if ($nombre === '') {
            return $tecnico ?? $modelId;
        }

        if (
            $tecnico === null
            || $tecnico === ''
            || strcasecmp($nombre, $tecnico) === 0
            || str_contains($nombre, "({$tecnico})")
        ) {
            return $nombre;
        }

        return "{$nombre} ({$tecnico})";
    }

    public function registrarConsumoYCuota(?User $user, array $credenciales, $response): array
    {
        $uso = ProveedorIAAdapter::extraerUso($response);
        $promptTokens = $uso['prompt_tokens'];
        $completionTokens = $uso['completion_tokens'];
        $totalTokens = $uso['total_tokens'];

        $encabezado = static function (string $nombre, string $alternativo) use ($response) {
            $valor = $response->header($nombre);

            return $valor === '' || $valor === null ? $response->header($alternativo) : $valor;
        };
        $remRequests = $encabezado('x-ratelimit-remaining-requests', 'anthropic-ratelimit-requests-remaining');
        $limRequests = $encabezado('x-ratelimit-limit-requests', 'anthropic-ratelimit-requests-limit');
        $remTokens = $encabezado('x-ratelimit-remaining-tokens', 'anthropic-ratelimit-tokens-remaining');
        $limTokens = $encabezado('x-ratelimit-limit-tokens', 'anthropic-ratelimit-tokens-limit');
        $resetRequests = $encabezado('x-ratelimit-reset-requests', 'anthropic-ratelimit-requests-reset');
        $resetTokens = $encabezado('x-ratelimit-reset-tokens', 'anthropic-ratelimit-tokens-reset');

        $cuotaActual = [
            'remaining_requests' => is_numeric($remRequests) ? (int) $remRequests : null,
            'limit_requests' => is_numeric($limRequests) ? (int) $limRequests : null,
            'remaining_tokens' => is_numeric($remTokens) ? (int) $remTokens : null,
            'limit_tokens' => is_numeric($limTokens) ? (int) $limTokens : null,
            'reset_requests' => $resetRequests ?: null,
            'reset_tokens' => $resetTokens ?: null,
            'actualizado_en' => now()->toIso8601String(),
        ];

        if (($credenciales['origen_credencial'] ?? '') === 'institucional_bd') {
            $this->registrarConsumoInstitucional($credenciales, $promptTokens, $completionTokens, $totalTokens);
        }

        if (! $user) {
            return [
                'tokens_consulta' => $totalTokens,
                'cuota' => $cuotaActual,
            ];
        }

        try {
            DB::transaction(function () use ($user, $cuotaActual, $totalTokens, $promptTokens, $completionTokens, $credenciales) {
                $user = User::query()->lockForUpdate()->findOrFail($user->id);
                $cruda = $this->obtenerConfiguracionCruda($user);
                $metricas = is_array($cruda['metricas_consumo'] ?? null)
                    ? $cruda['metricas_consumo']
                    : [
                        'total_tokens' => 0,
                        'prompt_tokens' => 0,
                        'completion_tokens' => 0,
                        'total_consultas' => 0,
                        'ultima_consulta' => null,
                        'por_modelo' => [],
                    ];

                $metricas['total_tokens'] = (int) ($metricas['total_tokens'] ?? 0) + $totalTokens;
                $metricas['prompt_tokens'] = (int) ($metricas['prompt_tokens'] ?? 0) + $promptTokens;
                $metricas['completion_tokens'] = (int) ($metricas['completion_tokens'] ?? 0) + $completionTokens;
                $metricas['total_consultas'] = (int) ($metricas['total_consultas'] ?? 0) + 1;

                $modeloId = (string) ($credenciales['modelo_id'] ?? $credenciales['model'] ?? 'desconocido');
                $modeloNombre = (string) ($credenciales['modelo_nombre'] ?? $modeloId);
                $proveedorNombre = (string) ($credenciales['proveedor_nombre'] ?? 'Groq Cloud');

                $metricas['ultima_consulta'] = [
                    'tokens' => $totalTokens,
                    'prompt_tokens' => $promptTokens,
                    'completion_tokens' => $completionTokens,
                    'modelo_id' => $modeloId,
                    'modelo_nombre' => $modeloNombre,
                    'proveedor' => $proveedorNombre,
                    'fecha' => now()->toIso8601String(),
                ];

                $porModelo = is_array($metricas['por_modelo'] ?? null) ? $metricas['por_modelo'] : [];
                $actualModelo = $porModelo[$modeloId] ?? [
                    'modelo_id' => $modeloId,
                    'nombre' => $modeloNombre,
                    'proveedor' => $proveedorNombre,
                    'total_tokens' => 0,
                    'prompt_tokens' => 0,
                    'completion_tokens' => 0,
                    'consultas' => 0,
                    'cuota' => null,
                ];

                $actualModelo['nombre'] = $modeloNombre;
                $actualModelo['proveedor'] = $proveedorNombre;
                $actualModelo['total_tokens'] = (int) ($actualModelo['total_tokens'] ?? 0) + $totalTokens;
                $actualModelo['prompt_tokens'] = (int) ($actualModelo['prompt_tokens'] ?? 0) + $promptTokens;
                $actualModelo['completion_tokens'] = (int) ($actualModelo['completion_tokens'] ?? 0) + $completionTokens;
                $actualModelo['consultas'] = (int) ($actualModelo['consultas'] ?? 0) + 1;

                if (
                    $cuotaActual['remaining_requests'] !== null
                    || $cuotaActual['remaining_tokens'] !== null
                    || ($actualModelo['cuota'] ?? null) === null
                ) {
                    $actualModelo['cuota'] = $cuotaActual;
                }

                $porModelo[$modeloId] = $actualModelo;
                $metricas['por_modelo'] = $porModelo;

                $cruda['metricas_consumo'] = $metricas;
                $user->configuracion_ia = $cruda;
                $user->save();
            });
        } catch (\Throwable) {
            // No bloquear la respuesta si falla el guardado de métricas
        }

        return [
            'tokens_consulta' => $totalTokens,
            'cuota' => $cuotaActual,
        ];
    }

    private function registrarConsumoInstitucional(array $credenciales, int $promptTokens, int $completionTokens, int $totalTokens): void
    {
        try {
            DB::transaction(function () use ($credenciales, $promptTokens, $completionTokens, $totalTokens) {
                $inst = ConfiguracionIAInstitucional::query()
                    ->where('clave', ConfiguracionIAInstitucional::CLAVE_PRINCIPAL)
                    ->lockForUpdate()
                    ->first();

                if (! $inst) {
                    return;
                }

                $mesActual = now()->format('Y-m');
                $metricas = is_array($inst->metricas_mensuales) ? $inst->metricas_mensuales : [];
                if (($metricas['mes'] ?? '') !== $mesActual) {
                    $metricas = [
                        'mes' => $mesActual,
                        'total_consultas' => 0,
                        'prompt_tokens' => 0,
                        'completion_tokens' => 0,
                        'total_tokens' => 0,
                        'costo_estimado_usd' => 0.0,
                        'por_modelo' => [],
                    ];
                }

                $modelId = (string) ($credenciales['model'] ?? 'desconocido');
                $costoConsulta = $this->estimarCostoUsd($modelId, $promptTokens, $completionTokens, (string) $inst->plan_activo);

                $metricas['total_consultas'] = (int) ($metricas['total_consultas'] ?? 0) + 1;
                $metricas['prompt_tokens'] = (int) ($metricas['prompt_tokens'] ?? 0) + $promptTokens;
                $metricas['completion_tokens'] = (int) ($metricas['completion_tokens'] ?? 0) + $completionTokens;
                $metricas['total_tokens'] = (int) ($metricas['total_tokens'] ?? 0) + $totalTokens;
                $metricas['costo_estimado_usd'] = round((float) ($metricas['costo_estimado_usd'] ?? 0.0) + $costoConsulta, 6);

                $porModelo = is_array($metricas['por_modelo'] ?? null) ? $metricas['por_modelo'] : [];
                $actual = $porModelo[$modelId] ?? [
                    'modelo' => $modelId,
                    'consultas' => 0,
                    'total_tokens' => 0,
                    'costo_estimado_usd' => 0.0,
                ];
                $actual['consultas'] = (int) ($actual['consultas'] ?? 0) + 1;
                $actual['total_tokens'] = (int) ($actual['total_tokens'] ?? 0) + $totalTokens;
                $actual['costo_estimado_usd'] = round((float) ($actual['costo_estimado_usd'] ?? 0.0) + $costoConsulta, 6);
                $porModelo[$modelId] = $actual;
                $metricas['por_modelo'] = $porModelo;

                $inst->metricas_mensuales = $metricas;
                $inst->save();
            });
        } catch (\Throwable) {
            // No bloquear la respuesta si falla el registro institucional
        }
    }

    public function reiniciarMetricasConsumo(User $user): array
    {
        $cruda = $this->obtenerConfiguracionCruda($user);
        $cruda['metricas_consumo'] = [
            'total_tokens' => 0,
            'prompt_tokens' => 0,
            'completion_tokens' => 0,
            'total_consultas' => 0,
            'ultima_consulta' => null,
            'por_modelo' => [],
        ];
        $user->configuracion_ia = $cruda;
        $user->save();

        return $this->obtenerConfiguracionPublica($user);
    }
}
