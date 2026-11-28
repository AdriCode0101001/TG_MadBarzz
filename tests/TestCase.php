<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Evita que @vite() falle en entornos de test donde no existe public/build/manifest.json
        $this->withoutVite();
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
