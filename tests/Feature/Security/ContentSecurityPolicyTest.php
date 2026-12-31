<?php

namespace Tests\Feature\Security;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_pantallas_publicas_y_privadas_envian_csp(): void
    {
        $admin = User::factory()->create([
            'rol_id' => Rol::firstOrCreate(['nombre' => 'Administrador'])->id,
        ]);

        foreach (['/', '/login'] as $ruta) {
            $csp = $this->get($ruta)->assertOk()->headers->get('Content-Security-Policy');
            $this->assertNotEmpty($csp);
            $this->assertStringContainsString("script-src 'self' 'unsafe-inline' 'unsafe-eval'", $csp);
            $this->assertStringContainsString('https://challenges.cloudflare.com', $csp);
            $this->assertStringContainsString('https://fonts.googleapis.com', $csp);
            $this->assertStringContainsString('https://fonts.bunny.net', $csp);
        }

        $csp = $this->actingAs($admin)->get('/dashboard/index')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString('https://cdn.datatables.net', $csp);
    }
}
