<?php

namespace App\Policies;

use App\Models\MembresiaCliente;
use App\Models\User;

/**
 * Matriz alineada con routes/web.php:
 * listar: Administrador, Recepcionista y Entrenador.
 * editar/borrar: Administrador y Recepcionista.
 * El alta de una membresía ocurre solo vía "Registrar Pago".
 */
class MembresiaClientePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function view(User $user, MembresiaCliente $membresiaCliente): bool
    {
        return $this->esPersonal($user);
    }

    public function create(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function update(User $user, MembresiaCliente $membresiaCliente): bool
    {
        return $user->hasRole('Administrador') || $user->hasRole('Recepcionista');
    }

    public function delete(User $user, MembresiaCliente $membresiaCliente): bool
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
