<?php

namespace App\Policies;

use App\Models\User;

class SalePolicy
{
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }
}
