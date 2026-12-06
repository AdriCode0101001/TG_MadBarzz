<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AgentToken extends Model
{
    protected $table = 'agent_tokens';

    protected $fillable = [
        'id_sede',
        'nombre',
        'token',
        'ultimo_uso',
        'expira_en',
        'sync_desde_minimo',
        'descargas_completas_fecha',
        'descargas_completas_hoy',
        'activo',
    ];

    /** El hash del token no sale en serializaciones. */
    protected $hidden = ['token'];

    protected $casts = [
        'activo' => 'boolean',
        'ultimo_uso' => 'datetime',
        'expira_en' => 'datetime',
        'sync_desde_minimo' => 'datetime',
        'descargas_completas_fecha' => 'date',
        'descargas_completas_hoy' => 'integer',
    ];

    protected static function booted(): void
    {
        // Todo token nuevo nace con fecha de caducidad.
        static::creating(function (AgentToken $token) {
            $token->expira_en ??= self::nuevaCaducidad();
        });
    }

    public static function nuevaCaducidad(): Carbon
    {
        return now()->addDays((int) config('biometria.token_vigencia_dias', 90));
    }

    /** Sin fecha de caducidad cuenta como vencido: nunca más tokens eternos. */
    public function estaVencido(): bool
    {
        return $this->expira_en === null || $this->expira_en->isPast();
    }

    /** Extiende la vigencia sin cambiar el secreto: el agente no se toca. */
    public function renovar(): void
    {
        $this->update(['expira_en' => self::nuevaCaducidad()]);
    }

    /**
     * Cambia el secreto (el anterior deja de servir al instante) y reinicia la
     * vigencia. Devuelve el texto plano, que no se guarda en ninguna parte.
     */
    public function regenerar(): string
    {
        $plano = Str::random(60);

        $this->update([
            'token' => hash('sha256', $plano),
            'expira_en' => self::nuevaCaducidad(),
            'ultimo_uso' => null,
            // Secreto nuevo (o computadora nueva): empieza con una descarga completa.
            'sync_desde_minimo' => null,
            'descargas_completas_fecha' => null,
            'descargas_completas_hoy' => 0,
        ]);

        return $plano;
    }

    public function descargasCompletasDeHoy(): int
    {
        return $this->descargas_completas_fecha?->isToday() ? $this->descargas_completas_hoy : 0;
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'id_sede', 'id_sede');
    }
}
