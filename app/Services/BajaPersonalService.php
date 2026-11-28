<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Baja de personal: la ficha Y su cuenta de acceso. */
class BajaPersonalService
{
    public function darDeBaja(Model $ficha): void
    {
        DB::transaction(function () use ($ficha) {
            $usuario = $ficha->user;
            $ficha->delete();

            if ($usuario && ! $usuario->trashed()) {
                $usuario->tokens()->delete();
                $usuario->delete();
            }
        });
    }
}
