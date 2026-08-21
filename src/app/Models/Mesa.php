<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Mesa extends Model
{
    use HasFactory;

    protected $fillable = [
        'ubicacion',
        'numero',
        'capacidad',
    ];

    protected $casts = [
        'numero' => 'integer',
        'capacidad' => 'integer',
    ];

    public function reservas(): BelongsToMany
    {
        return $this->belongsToMany(Reserva::class, 'reserva_mesa');
    }
}
