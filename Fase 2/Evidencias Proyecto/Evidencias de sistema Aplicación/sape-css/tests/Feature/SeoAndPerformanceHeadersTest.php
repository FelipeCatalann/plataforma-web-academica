<?php

namespace Tests\Feature;

use Tests\TestCase;

class SeoAndPerformanceHeadersTest extends TestCase
{
    public function test_welcome_includes_seo_metadata_webp_preload_and_security_headers(): void
    {
        $this->withoutVite();

        $response = $this->get('/')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $html = $response->getContent();
        $this->assertStringContainsString('<meta name="description" inertia="description"', $html);
        $this->assertStringContainsString('<meta name="robots" inertia="robots" content="index, follow">', $html);
        $this->assertStringContainsString('<link rel="canonical"', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('rel="preload" as="image" href="', $html);
        $this->assertStringContainsString('insigniaCSS.webp', $html);
        $this->assertFileExists(public_path('images/insigniaCSS.webp'));
    }

    public function test_login_is_marked_noindex_and_robots_txt_blocks_private_routes(): void
    {
        $this->withoutVite();

        $response = $this->get('/login')->assertOk();
        $this->assertStringContainsString('<meta name="robots" inertia="robots" content="noindex, nofollow">', $response->getContent());

        $robots = (string) file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Allow: /', $robots);
        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /dashboard', $robots);
        $this->assertStringContainsString('Disallow: /panel-jefe', $robots);
    }
}
