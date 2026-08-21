<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\User;

/**
 * Un usuario puede modificar/cancelar sus propias reservas; un admin puede
 * hacerlo sobre cualquiera. Laravel la descubre solo por convención de
 * nombres (App\Policies\ReservaPolicy <-> App\Models\Reserva), no requiere
 * registro manual en ningún provider.
 */
class ReservaPolicy
{
    public function update(User $user, Reserva $reserva): bool
    {
        return $user->isAdmin() || $user->id === $reserva->user_id;
    }

    public function delete(User $user, Reserva $reserva): bool
    {
        return $user->isAdmin() || $user->id === $reserva->user_id;
    }
}
