<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSede;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    use BelongsToSede, HasFactory;

    protected $table = 'asistencias';

    protected $primaryKey = 'id_asistencia';

    protected $fillable = [
        'id_cliente',
        'fecha_hora_entrada',
        'id_sede',
        'origen',
        'registrada_por',
        'motivo',
    ];

    public const ORIGEN_AUTOMATICA = 'automatica';

    public const ORIGEN_MANUAL = 'manual';

    public function esManual(): bool
    {
        return $this->origen === self::ORIGEN_MANUAL;
    }

    /** Miembro del personal que la registró a mano (null en las automáticas). */
    public function registrador()
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }
}
