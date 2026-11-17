<?php

namespace App\Policies;

use App\Models\User;

class SettingPolicy
{
    /** Sellers need the shop details to print receipts. */
    public function view(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }

    public function update(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }
}
