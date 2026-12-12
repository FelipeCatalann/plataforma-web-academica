<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComunicacionCorreo extends Model
{
    public const LIMITE_URL_GMAIL = 4500;

    protected $table = 'comunicaciones_correo';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'user_id',
        'matricula_id',
        'tipo_destinatario',
        'nombre_destino',
        'correo_remitente',
        'correo_destino',
        'asunto',
        'cuerpo_preview',
        'origen',
        'criterio',
        'generado_en',
    ];

    protected $casts = [
        'generado_en' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function matricula()
    {
        return $this->belongsTo(Matricula::class, 'matricula_id');
    }

    /**
     * Construye el enlace oficial del redactor web de Gmail (mail.google.com)
     * junto al selector oficial de cuentas de Google (accounts.google.com/AccountChooser).
     * Si el cuerpo codificado excede el largo seguro de URL, prepara ambos enlaces
     * con destinatario y asunto listos para que el frontend copie el texto completo.
     *
     * @return array{url: string, selector_url: string, excede_limite: bool}
     */
    public static function construirUrlGmail(
        string $correoDestino,
        string $asunto,
        string $cuerpo,
        ?string $cc = null,
        ?string $correoRemitente = null
    ): array {
        $remitenteLimpio = strtolower(trim((string) $correoRemitente));
        $paramsBase = [
            'view' => 'cm',
            'fs' => '1',
            'to' => trim($correoDestino),
            'su' => trim($asunto),
        ];

        if ($remitenteLimpio !== '') {
            $paramsBase = ['authuser' => $remitenteLimpio] + $paramsBase;
        }

        $ccLimpio = trim((string) $cc);
        if ($ccLimpio !== '') {
            $paramsBase['cc'] = $ccLimpio;
        }

        $queryCompleta = http_build_query($paramsBase + ['body' => trim($cuerpo)], '', '&', PHP_QUERY_RFC3986);
        $urlCompleta = 'https://mail.google.com/mail/?'.$queryCompleta;
        $selectorCompleta = self::construirUrlSelectorCuentaGoogle($urlCompleta, $remitenteLimpio ?: null);

        if (strlen($urlCompleta) <= self::LIMITE_URL_GMAIL && strlen($selectorCompleta) <= self::LIMITE_URL_GMAIL) {
            return [
                'url' => $urlCompleta,
                'selector_url' => $selectorCompleta,
                'excede_limite' => false,
            ];
        }

        $querySinCuerpo = http_build_query($paramsBase, '', '&', PHP_QUERY_RFC3986);
        $urlSinCuerpo = 'https://mail.google.com/mail/?'.$querySinCuerpo;

        return [
            'url' => $urlSinCuerpo,
            'selector_url' => self::construirUrlSelectorCuentaGoogle($urlSinCuerpo, $remitenteLimpio ?: null),
            'excede_limite' => true,
        ];
    }

    /**
     * Envuelve el enlace de Gmail en la ventana oficial AccountChooser de Google
     * para elegir cuenta activa o dirigir directamente a la cuenta guardada.
     */
    public static function construirUrlSelectorCuentaGoogle(string $urlGmail, ?string $correoRemitente = null): string
    {
        $params = [];
        $remitenteLimpio = strtolower(trim((string) $correoRemitente));
        if ($remitenteLimpio !== '') {
            $params['Email'] = $remitenteLimpio;
        }

        $params['service'] = 'mail';
        $params['continue'] = $urlGmail;

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        return 'https://accounts.google.com/AccountChooser?'.$query;
    }
}
