<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Rol extends Model
{
    use HasFactory, SoftDeletes, LogsActivity; // Activamos SoftDeletes

    // Renombrar un rol cambia los permisos de todos sus usuarios: se audita.
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => "Rol {$event}");
    }

    protected $table = 'roles';

    protected $fillable = [
        'nombre',
    ];

    protected $dates = ['deleted_at']; // Campo de eliminación lógica
}
