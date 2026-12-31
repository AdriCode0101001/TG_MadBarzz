<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerarClavesVapidCommand extends Command
{
    protected $signature = 'vapid:generar';

    protected $description = 'Genera un par de claves VAPID para Web Push (no las guarda: hay que copiarlas al .env).';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->info('Copiá estas claves al .env (nunca las subas a git):');
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->comment('VAPID_SUBJECT puede ser un mailto: del administrador.');

        return Command::SUCCESS;
    }
}
