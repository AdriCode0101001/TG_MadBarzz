<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Notificacion;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\User;
use App\Services\NotificacionService;
use App\Services\TelegramVinculoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TelegramVinculoTest extends TestCase
{
    use RefreshDatabase;

    private function clienteVerificado(): Cliente
    {
        $persona = Persona::factory()->create();
        $user = User::factory()->create([
            'rol_id' => Rol::firstOrCreate(['nombre' => 'Cliente'])->id,
            'email_verified_at' => now(),
        ]);

        return Cliente::create([
            'id_persona' => $persona->id_persona,
            'id_usuario' => $user->id,
            'estado' => 'activo',
            'dias_asistidos' => 0,
        ]);
    }

    public function test_el_portal_ya_no_acepta_un_chat_id_escrito_a_mano(): void
    {
        config(['services.telegram.bot_token' => 'token-test']);
        $cliente = $this->clienteVerificado();

        $this->actingAs($cliente->user)
            ->post('/portal/telegram/vincular', ['telegram_chat_id' => '123456789'])
            ->assertRedirect();

        $this->assertNull($cliente->persona->fresh()->telegram_chat_id);
        $this->assertDatabaseCount('telegram_vinculos', 1);
    }

    public function test_el_webhook_vincula_el_chat_solo_con_un_codigo_valido(): void
    {
        config([
            'services.telegram.bot_token' => 'token-test',
            'services.telegram.webhook_secret' => 'secreto-test',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $cliente = $this->clienteVerificado();
        $codigo = app(TelegramVinculoService::class)->generarCodigo($cliente->persona);

        $this->postJson('/telegram/webhook', [
            'update_id' => 10,
            'message' => [
                'chat' => ['id' => 555444333],
                'text' => '/start '.$codigo,
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'secreto-test'])->assertOk();

        $persona = $cliente->persona->fresh();
        $this->assertSame('555444333', $persona->telegram_chat_id);
        $this->assertNotNull($persona->telegram_verified_at);
        $this->assertDatabaseCount('telegram_vinculos', 0);
    }

    public function test_el_webhook_rechaza_un_secreto_incorrecto(): void
    {
        config(['services.telegram.webhook_secret' => 'secreto-test']);

        $this->postJson('/telegram/webhook', [
            'message' => ['chat' => ['id' => 1], 'text' => '/start ABCDEFGH'],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'otro'])->assertUnauthorized();
    }

    public function test_no_se_envia_telegram_a_un_chat_sin_verificar(): void
    {
        Mail::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);
        config([
            'notificaciones.canales' => ['telegram'],
            'services.telegram.bot_token' => 'token-test',
        ]);

        $cliente = $this->clienteVerificado();
        $cliente->persona->update([
            'telegram_chat_id' => '999888777',
            'telegram_verified_at' => null,
        ]);

        $notificacion = Notificacion::create([
            'id_cliente' => $cliente->id_cliente,
            'tipo' => 'recordatorio_vencimiento',
            'mensaje' => 'Tu membresía vence pronto.',
            'estado' => 'pendiente',
        ]);

        app(NotificacionService::class)->enviarACliente($notificacion);

        Http::assertNothingSent();
        $this->assertSame('fallido', $notificacion->fresh()->estado);
    }

    public function test_un_codigo_vencido_no_vincula_el_chat(): void
    {
        config(['services.telegram.bot_token' => 'token-test']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $cliente = $this->clienteVerificado();
        $codigo = app(TelegramVinculoService::class)->generarCodigo($cliente->persona);

        DB::table('telegram_vinculos')->where('codigo', $codigo)->update([
            'expires_at' => now()->subMinute(),
        ]);

        $vinculado = app(TelegramVinculoService::class)->procesarActualizacion([
            'message' => [
                'chat' => ['id' => 111],
                'text' => '/start '.$codigo,
            ],
        ]);

        $this->assertFalse($vinculado);
        $this->assertNull($cliente->persona->fresh()->telegram_chat_id);
    }
}
