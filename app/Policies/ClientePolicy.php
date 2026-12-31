<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

/**
 * Matriz alineada con routes/web.php (fuente de verdad del negocio):
 * ver/crear/editar: Administrador, Recepcionista y Entrenador.
 * borrar: Administrador y Recepcionista.
 */
class ClientePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function view(User $user, Cliente $cliente): bool
    {
        if ($this->esPersonal($user)) {
            return true;
        }

        return $user->hasRole('Cliente') && (int) $cliente->id_usuario === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function update(User $user, Cliente $cliente): bool
    {
        return $this->esPersonal($user);
    }

    public function delete(User $user, Cliente $cliente): bool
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
