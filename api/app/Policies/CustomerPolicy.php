<?php

namespace App\Policies;

use App\Models\User;

class CustomerPolicy extends BaseCatalogPolicy
{
    /** The cashier adds walk-in customers at the POS. */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }

    public function update(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }
}
