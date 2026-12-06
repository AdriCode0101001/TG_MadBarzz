<?php

namespace Tests\Support;

use App\Models\AgentToken;
use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Datos mínimos para las pruebas de seguridad del agente biométrico. */
trait EscenarioBiometria
{
    private int $secuencia = 0;

    private function sede(string $nombre = 'Sede A'): Sede
    {
        return Sede::create(['nombre' => $nombre, 'direccion' => 'Calle 1', 'activo' => true]);
    }

    private function token(Sede $sede, string $plano = 'token-prueba'): AgentToken
    {
        return AgentToken::create(['id_sede' => $sede->id_sede, 'nombre' => "Agente {$sede->nombre}", 'token' => hash('sha256', $plano), 'activo' => true]);
    }

    private function bearer(string $plano = 'token-prueba'): array
    {
        return ['Authorization' => "Bearer {$plano}"];
    }

    private function usuario(string $rol, ?Sede $sede = null): User
    {
        return User::factory()->create(['rol_id' => Rol::firstOrCreate(['nombre' => $rol])->id] + ($sede ? ['id_sede' => $sede->id_sede] : []));
    }

    private function comoAdmin(): static
    {
        return $this->actingAs($this->usuario('Administrador')); // el TestCase ya da la contraseña por confirmada
    }

    private function socio(Sede $sede, bool $conConsentimiento = true): Cliente
    {
        $n = ++$this->secuencia;
        $persona = DB::table('personas')->insertGetId([
            'nombre_completo' => "Socio {$n}", 'apellido_paterno' => 'Prueba', 'apellido_materno' => 'Prueba',
            'ci' => "BIO{$n}", 'telefono' => "+5917200000{$n}", 'genero' => 'M', 'fecha_nacimiento' => '1990-01-01',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Cliente::create([
            'id_persona' => $persona, 'id_usuario' => $this->usuario('Cliente', $sede)->id, 'estado' => 'activo',
            'dias_asistidos' => 0, 'id_sede' => $sede->id_sede,
            'consentimiento_huella_en' => $conConsentimiento ? now() : null,
        ]);
    }
}
