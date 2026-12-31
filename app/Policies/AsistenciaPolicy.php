<?php

namespace App\Policies;

use App\Models\Asistencia;
use App\Models\User;

/**
 * Matriz alineada con routes/web.php:
 * QR (ver/registrar): Administrador, Recepcionista y Entrenador.
 * registro manual: Administrador y Recepcionista.
 * el Cliente solo ve sus propias asistencias.
 */
class AsistenciaPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->esPersonal($user) || $user->hasRole('Cliente');
    }

    public function view(User $user, Asistencia $asistencia): bool
    {
        if ($this->esPersonal($user)) {
            return true;
        }

        return $user->hasRole('Cliente')
            && (int) ($asistencia->cliente?->id_usuario) === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $this->esPersonal($user);
    }

    public function createManual(User $user): bool
    {
        return $user->hasRole('Administrador') || $user->hasRole('Recepcionista');
    }

    public function update(User $user, Asistencia $asistencia): bool
    {
        return $user->hasRole('Administrador') || $user->hasRole('Recepcionista');
    }

    public function delete(User $user, Asistencia $asistencia): bool
    {
        return $user->hasRole('Administrador');
    }

    private function esPersonal(User $user): bool
    {
        return $user->hasRole('Administrador')
            || $user->hasRole('Recepcionista')
            || $user->hasRole('Entrenador');
    }
}
