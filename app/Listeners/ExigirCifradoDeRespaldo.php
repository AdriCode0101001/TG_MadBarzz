<?php

namespace App\Listeners;

use App\Support\RespaldoCifrado;
use Illuminate\Console\Events\CommandStarting;

class ExigirCifradoDeRespaldo
{
    public function handle(CommandStarting $event): void
    {
        if ($event->command !== 'backup:run') {
            return;
        }

        RespaldoCifrado::exigirPassword();
    }
}
