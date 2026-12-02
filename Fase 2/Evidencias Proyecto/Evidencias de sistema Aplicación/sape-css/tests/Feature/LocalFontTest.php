<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocalFontTest extends TestCase
{
    public function test_login_does_not_reference_bunny_fonts(): void
    {
        $this->withoutVite();

        $response = $this->get('/login')->assertOk();

        $this->assertFalse(
            str_contains($response->getContent(), 'fonts.bunny.net'),
            'La página de inicio de sesión todavía incluye una referencia a Bunny Fonts.',
        );
    }
}
