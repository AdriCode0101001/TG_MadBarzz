<?php

namespace App\Policies;

use App\Models\Pago;
use App\Models\User;

/**
 * Matriz alineada con routes/web.php:
 * listar/ver/registrar (incluido el saldo): Administrador, Recepcionista y Entrenador.
 * editar/borrar: Administrador y Recepcionista.
 */
class PagoPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function view(User $user, Pago $pago): bool
    {
        return $this->esPersonal($user);
    }

    public function create(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function update(User $user, Pago $pago): bool
    {
        return $user->hasRole('Administrador') || $user->hasRole('Recepcionista');
    }

    public function delete(User $user, Pago $pago): bool
    {
        return $user->hasRole('Administrador') || $user->hasRole('Recepcionista');
    }

    private function esPersonal(User $user): bool
    {
        return $user->hasRole('Administrador')
            || $user->hasRole('Recepcionista')
            || $user->hasRole('Entrenador');
    }
}
