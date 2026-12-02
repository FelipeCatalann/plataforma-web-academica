<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tighten\Ziggy\BladeRouteGenerator;

class ContentSecurityPolicyTest extends TestCase
{
    public function test_login_sends_an_enforced_content_security_policy(): void
    {
        $this->withoutVite();

        $response = $this->get('/login')->assertOk();
        $policy = $response->headers->get('Content-Security-Policy');

        $this->assertNotNull($policy, 'La respuesta de inicio de sesión debe incluir una CSP activa.');
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertMatchesRegularExpression("/(?:^|;\s*)script-src [^;]*'nonce-[^']+'/i", $policy);
        $this->assertDoesNotMatchRegularExpression("/(?:^|;\s*)script-src [^;]*'unsafe-(?:inline|eval)'/i", $policy);
    }

    public function test_each_login_document_authorizes_its_own_ziggy_script(): void
    {
        $this->withoutVite();

        // Las dos solicitudes de PHPUnit comparten un proceso, a diferencia de los documentos servidos por PHP.
        BladeRouteGenerator::$generated = false;
        $first = $this->get('/login')->assertOk();
        BladeRouteGenerator::$generated = false;
        $second = $this->get('/login')->assertOk();
        $firstPolicy = $first->headers->get('Content-Security-Policy', '');
        $secondPolicy = $second->headers->get('Content-Security-Policy', '');

        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", $firstPolicy, $firstNonce));
        $this->assertSame(1, preg_match("/'nonce-([^']+)'/", $secondPolicy, $secondNonce));
        $this->assertNotSame($firstNonce[1], $secondNonce[1]);

        $nonce = preg_quote($secondNonce[1], '/');
        $this->assertMatchesRegularExpression('/<script\b[^>]*\bnonce="'.$nonce.'"[^>]*>\s*const Ziggy=/', $second->getContent());

        $nonce = preg_quote($firstNonce[1], '/');
        $this->assertMatchesRegularExpression('/<script\b[^>]*\bnonce="'.$nonce.'"[^>]*>\s*const Ziggy=/', $first->getContent());
    }
}
