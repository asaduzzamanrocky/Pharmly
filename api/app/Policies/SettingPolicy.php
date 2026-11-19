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

    /** Only an Admin changes shop settings (every change is written to the audit log). */
    public function update(User $user): bool
    {
        return $user->hasRole('Admin');
    }
}
