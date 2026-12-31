<?php

namespace App\Support;

use RuntimeException;

/**
 * Los respaldos incluyen datos personales y plantillas de huella.
 * Sin contraseña de archivo, el ZIP queda en claro (local y, si B2 está
 * activo, también en la nube). El comando backup:run se niega a correr.
 */
class RespaldoCifrado
{
    public static function passwordConfigurada(): bool
    {
        $password = config('backup.backup.password');

        return is_string($password) && trim($password) !== '';
    }

    public static function exigirPassword(): void
    {
        if (self::passwordConfigurada()) {
            return;
        }

        throw new RuntimeException(
            'BACKUP_ARCHIVE_PASSWORD no está definida. El respaldo no se ejecuta sin cifrar el ZIP '
            .'(incluye datos personales y huellas dactilares). Definila en el .env con una contraseña '
            .'fuerte y guardá una copia fuera del servidor: si se pierde, el backup no se puede restaurar.'
        );
    }
}
