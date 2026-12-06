<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VentanaEnrolamiento extends Model
{
    protected $table = 'ventanas_enrolamiento';

    protected $fillable = ['id_cliente', 'abierta_por', 'expira_en', 'cerrada_en'];

    protected $casts = [
        'expira_en' => 'datetime',
        'cerrada_en' => 'datetime',
    ];

    /** Abiertas y todavía dentro de plazo. */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNull('cerrada_en')->where('expira_en', '>', now());
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'abierta_por')->withTrashed();
    }
}
