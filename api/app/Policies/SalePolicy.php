<?php

namespace App\Policies;

use App\Models\User;

class SalePolicy
{
    /** Counter staff look sales up to reprint a receipt. */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Taking stock back and refunding money is a manager's decision. */
    public function return(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }
}
