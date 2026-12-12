<?php

namespace Tests\Unit;

use App\Models\ComunicacionCorreo;
use PHPUnit\Framework\TestCase;

class ComunicacionCorreoTest extends TestCase
{
    public function test_construir_url_gmail_sin_remitente_mantiene_selector_libre(): void
    {
        $resultado = ComunicacionCorreo::construirUrlGmail(
            'apoderado@gmail.com',
            'Citación de seguimiento',
            'Estimado apoderado, coordinemos una reunión.'
        );

        $this->assertFalse($resultado['excede_limite']);
        parse_str((string) parse_url($resultado['url'], PHP_URL_QUERY), $gmailParams);
        parse_str((string) parse_url($resultado['selector_url'], PHP_URL_QUERY), $selectorParams);

        $this->assertArrayNotHasKey('authuser', $gmailParams);
        $this->assertArrayNotHasKey('Email', $selectorParams);
        $this->assertSame('mail', $selectorParams['service'] ?? null);
        $this->assertSame($resultado['url'], $selectorParams['continue'] ?? null);
    }

    public function test_construir_url_gmail_con_remitente_incluye_email_y_authuser(): void
    {
        $resultado = ComunicacionCorreo::construirUrlGmail(
            'apoderado@gmail.com',
            'Citación de seguimiento',
            'Estimado apoderado, coordinemos una reunión.',
            null,
            '  Docente.CSS@Gmail.com '
        );

        $this->assertFalse($resultado['excede_limite']);
        parse_str((string) parse_url($resultado['url'], PHP_URL_QUERY), $gmailParams);
        parse_str((string) parse_url($resultado['selector_url'], PHP_URL_QUERY), $selectorParams);

        $this->assertSame('docente.css@gmail.com', $gmailParams['authuser'] ?? null);
        $this->assertSame('docente.css@gmail.com', $selectorParams['Email'] ?? null);
        $this->assertSame('mail', $selectorParams['service'] ?? null);
        $this->assertSame($resultado['url'], $selectorParams['continue'] ?? null);
    }
}
