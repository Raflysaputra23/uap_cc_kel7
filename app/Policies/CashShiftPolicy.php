<?php

namespace App\Policies;

use App\Models\CashShift;
use App\Models\User;

class CashShiftPolicy
{
    public function view(User $user, CashShift $shift): bool
    {
        return $user->isAdmin() || $shift->user_id === $user->id;
    }

    public function close(User $user, CashShift $shift): bool
    {
        return $user->isAdmin() || $shift->user_id === $user->id;
    }
}
