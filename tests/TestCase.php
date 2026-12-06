<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Evita que @vite() falle en entornos de test donde no existe public/build/manifest.json
        $this->withoutVite();

        // Los tests nunca consultan HaveIBeenPwned. Se resuelve antes
        // 'validator' para que su provider no pise este reemplazo.
        $this->app->make('validator');
        $this->app->instance(UncompromisedVerifier::class, new class implements UncompromisedVerifier
        {
            public function verify($data): bool
            {
                return true;
            }
        });
    }

    /**
     * actingAs() simula a alguien que ya confirmó su contraseña (si no, las
     * pantallas de cuentas redirigen). Para probar la confirmación en sí:
     * flushSession() o iniciar sesión por POST /login.
     */
    public function be(Authenticatable $user, $guard = null)
    {
        parent::be($user, $guard);

        return $this->withSession(['auth.password_confirmed_at' => now()->unix()]);
    }

    /**
     * El login exige el CAPTCHA de Cloudflare: en los tests se completa el
     * campo y se simula su respuesta (nunca se llama a Cloudflare).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (strtoupper($method) === 'POST' && parse_url($uri, PHP_URL_PATH) === '/login') {
            config(['turnstile.turnstile_secret_key' => 'clave-de-test']);
            Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
            $parameters += ['cf-turnstile-response' => 'token-de-test'];
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
