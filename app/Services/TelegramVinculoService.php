<?php

namespace App\Services;

use App\Models\Persona;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TelegramVinculoService
{
    public const MINUTOS_VIGENCIA = 15;

    /**
     * Crea un código de un solo uso para que el cliente lo envíe al bot con /start.
     * No guarda el chat todavía: eso solo ocurre cuando Telegram confirma el chat.
     */
    public function generarCodigo(Persona $persona): string
    {
        DB::table('telegram_vinculos')->where('id_persona', $persona->id_persona)->delete();

        $codigo = strtoupper(Str::random(8));

        DB::table('telegram_vinculos')->insert([
            'id_persona' => $persona->id_persona,
            'codigo' => $codigo,
            'expires_at' => now()->addMinutes(self::MINUTOS_VIGENCIA),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $codigo;
    }

    public function enlaceInicio(string $codigo): ?string
    {
        $usuario = ltrim((string) config('services.telegram.bot_username'), '@');

        if ($usuario === '') {
            return null;
        }

        return 'https://t.me/'.$usuario.'?start='.$codigo;
    }

    public function codigoPendiente(Persona $persona): ?object
    {
        return DB::table('telegram_vinculos')
            ->where('id_persona', $persona->id_persona)
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();
    }

    public function desvincular(Persona $persona): void
    {
        DB::table('telegram_vinculos')->where('id_persona', $persona->id_persona)->delete();

        DB::table('personas')
            ->where('id_persona', $persona->id_persona)
            ->update([
                'telegram_chat_id' => null,
                'telegram_verified_at' => null,
            ]);
    }

    /**
     * Procesa una actualización del bot. Devuelve true si vinculó un chat.
     *
     * @param  array<string, mixed>  $update
     */
    public function procesarActualizacion(array $update): bool
    {
        $mensaje = $update['message'] ?? $update['edited_message'] ?? null;

        if (! is_array($mensaje)) {
            return false;
        }

        $texto = trim((string) ($mensaje['text'] ?? ''));
        $chatId = $mensaje['chat']['id'] ?? null;

        if ($chatId === null || $texto === '') {
            return false;
        }

        if (! preg_match('/^\/start(?:@\w+)?(?:\s+([A-Za-z0-9_-]{4,32}))?$/', $texto, $coincidencias)) {
            return false;
        }

        $codigo = strtoupper((string) ($coincidencias[1] ?? ''));

        if ($codigo === '') {
            $this->responder((string) $chatId, 'Para vincular tu cuenta, abrí el enlace que te muestra el portal de MadBarzz y tocá Iniciar.');

            return false;
        }

        $vinculo = DB::table('telegram_vinculos')
            ->where('codigo', $codigo)
            ->where('expires_at', '>', now())
            ->first();

        if (! $vinculo) {
            $this->responder((string) $chatId, 'Ese código no es válido o ya venció. Generá uno nuevo desde el portal de MadBarzz.');

            return false;
        }

        $chat = (string) $chatId;

        $ocupado = DB::table('personas')
            ->where('telegram_chat_id', $chat)
            ->where('id_persona', '!=', $vinculo->id_persona)
            ->whereNotNull('telegram_verified_at')
            ->exists();

        if ($ocupado) {
            $this->responder((string) $chatId, 'Este Telegram ya está vinculado a otra cuenta de MadBarzz.');

            return false;
        }

        DB::transaction(function () use ($vinculo, $chat) {
            DB::table('personas')
                ->where('telegram_chat_id', $chat)
                ->where('id_persona', '!=', $vinculo->id_persona)
                ->update([
                    'telegram_chat_id' => null,
                    'telegram_verified_at' => null,
                ]);

            DB::table('personas')
                ->where('id_persona', $vinculo->id_persona)
                ->update([
                    'telegram_chat_id' => $chat,
                    'telegram_verified_at' => now(),
                ]);

            DB::table('telegram_vinculos')->where('id', $vinculo->id)->delete();
        });

        $this->responder($chat, 'Listo: tu Telegram quedó vinculado a MadBarzz. Vas a recibir avisos de tu membresía.');

        return true;
    }

    private function responder(string $chatId, string $texto): void
    {
        $token = config('services.telegram.bot_token');

        if (! $token) {
            return;
        }

        try {
            Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $texto,
            ]);
        } catch (\Throwable $e) {
            Log::warning('TelegramVinculoService: no se pudo responder al chat: '.$e->getMessage());
        }
    }
}
