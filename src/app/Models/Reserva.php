<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Reserva extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'fecha',
        'inicio',
        'fin',
        'cantidad_personas',
        'ubicacion',
        'estado',
    ];

    protected $casts = [
        'fecha' => 'date',
        'inicio' => 'datetime',
        'fin' => 'datetime',
        'cantidad_personas' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mesas(): BelongsToMany
    {
        return $this->belongsToMany(Mesa::class, 'reserva_mesa');
    }
}
