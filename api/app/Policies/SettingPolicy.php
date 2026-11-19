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

    /** Defaults for stock work (the reorder level) may also be set by a Manager. */
    public function updateStockDefaults(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    /** Only an Admin changes shop settings (every change is written to the audit log). */
    public function update(User $user): bool
    {
        return $user->hasRole('Admin');
    }
}
