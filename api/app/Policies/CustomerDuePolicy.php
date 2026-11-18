<?php

namespace App\Policies;

use App\Models\User;

/** Customer credit: everyone who serves customers can look and take a payment; the ledger itself is append-only. */
class CustomerDuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }

    public function collect(User $user): bool
    {
        return $this->viewAny($user);
    }
}
