<?php

namespace App\Policies;

use App\Models\CashShift;
use App\Models\User;

class CashShiftPolicy
{
    private const SELLERS = ['Admin', 'Manager', 'Pharmacist', 'Cashier'];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(self::SELLERS);
    }

    public function open(User $user): bool
    {
        return $user->hasAnyRole(self::SELLERS);
    }

    /** Your own shift, or any shift if you are a Manager or Admin. */
    public function view(User $user, CashShift $shift): bool
    {
        return $shift->user_id === $user->id ? $this->viewAny($user) : $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function close(User $user, CashShift $shift): bool
    {
        return $this->view($user, $shift);
    }
}
