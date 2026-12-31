<?php

namespace App\Http\Controllers;

use App\Services\TelegramVinculoService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramVinculoService $vinculos): Response
    {
        $secreto = (string) config('services.telegram.webhook_secret');

        if ($secreto === '' || ! hash_equals($secreto, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response('No autorizado.', 401);
        }

        $vinculos->procesarActualizacion($request->all());

        return response('ok');
    }
}
