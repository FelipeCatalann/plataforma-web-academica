<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FrameProtectionTest extends TestCase
{
    public function test_login_cannot_be_embedded_in_a_frame(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    #[DataProvider('protectedPanels')]
    public function test_guest_panel_redirect_has_frame_protection(string $path): void
    {
        $this->get($path)
            ->assertRedirect('/login')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public static function protectedPanels(): array
    {
        return [
            'Dirección' => ['/panel-director'],
            'Profesor Jefe' => ['/panel-jefe'],
            'Profesor de Asignatura' => ['/panel-asignatura'],
        ];
    }
}
