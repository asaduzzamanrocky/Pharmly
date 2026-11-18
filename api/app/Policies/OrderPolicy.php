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

    /** Paying money back to a customer is a manager's decision. */
    public function refund(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function deliver(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery']);
    }
}
