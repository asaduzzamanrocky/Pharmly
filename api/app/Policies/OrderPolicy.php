<?php

namespace App\Policies;

use App\Models\User;

/** Online orders: the counter team runs them, the delivery person sees them and marks delivery. */
class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Confirm, pack, ship, cancel. */
    public function manage(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    public function deliver(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery']);
    }
}
