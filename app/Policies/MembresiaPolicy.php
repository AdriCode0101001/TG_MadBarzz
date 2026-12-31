<?php

namespace App\Policies;

use App\Models\Membresia;
use App\Models\User;

/**
 * Matriz alineada con routes/web.php:
 * listado de solo lectura: Administrador, Recepcionista y Entrenador.
 * crear/editar/borrar el catálogo: solo Administrador.
 */
class MembresiaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Administrador')
            || $user->hasRole('Recepcionista')
            || $user->hasRole('Entrenador');
    }

    public function view(User $user, Membresia $membresia): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('Administrador');
    }

    public function update(User $user, Membresia $membresia): bool
    {
        return $user->hasRole('Administrador');
    }

    public function delete(User $user, Membresia $membresia): bool
    {
        return $user->hasRole('Administrador');
    }
}
