<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Solo lectura: lista cuentas que siguen usando una contraseña de demo. */
class RevisarContrasenasDebilesCommand extends Command
{
    protected $signature = 'seguridad:contrasenas-debiles';

    protected $description = 'Lista usuarios cuya contraseña es una de las conocidas de los datos de demo (no modifica nada).';

    private const CONOCIDAS = ['123456', '12345678', 'pass1234', 'password', 'password123', 'admin123'];

    public function handle(): int
    {
        $filas = [];

        foreach (User::with('rol')->cursor() as $user) {
            foreach (self::CONOCIDAS as $clave) {
                if (Hash::check($clave, $user->password)) {
                    $filas[] = [$user->id, $user->email, $user->rol->nombre ?? '—'];
                    break;
                }
            }
        }

        if ($filas === []) {
            $this->info('Ninguna cuenta usa una contraseña conocida.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Correo', 'Rol'], $filas);
        $this->warn(count($filas).' cuenta(s) con contraseña conocida: cambiala o eliminá la cuenta.');

        return self::FAILURE;
    }
}
