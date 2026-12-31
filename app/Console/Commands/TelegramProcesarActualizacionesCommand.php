<?php

namespace App\Console\Commands;

use App\Services\TelegramVinculoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TelegramProcesarActualizacionesCommand extends Command
{
    protected $signature = 'telegram:procesar';

    protected $description = 'Lee las actualizaciones pendientes del bot de Telegram (getUpdates) y vincula los chats que enviaron /start con un código válido.';

    public function handle(TelegramVinculoService $vinculos): int
    {
        $token = config('services.telegram.bot_token');

        if (! $token) {
            $this->error('Falta TELEGRAM_BOT_TOKEN.');

            return self::FAILURE;
        }

        $offset = (int) Cache::get('telegram_updates_offset', 0);

        $respuesta = Http::timeout(20)->get("https://api.telegram.org/bot{$token}/getUpdates", [
            'offset' => $offset,
            'timeout' => 0,
        ]);

        if (! $respuesta->successful() || ! $respuesta->json('ok')) {
            $this->error('Telegram no devolvió las actualizaciones. Si el webhook está activo, getUpdates no se puede usar al mismo tiempo.');

            return self::FAILURE;
        }

        $procesadas = 0;

        foreach ($respuesta->json('result', []) as $update) {
            if (! is_array($update)) {
                continue;
            }

            $vinculos->procesarActualizacion($update);
            $procesadas++;

            $updateId = (int) ($update['update_id'] ?? 0);
            if ($updateId >= $offset) {
                $offset = $updateId + 1;
            }
        }

        Cache::forever('telegram_updates_offset', $offset);

        $this->info("Actualizaciones procesadas: {$procesadas}.");

        return self::SUCCESS;
    }
}
