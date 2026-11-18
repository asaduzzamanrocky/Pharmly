<?php

namespace App\Policies;

use App\Models\User;

/**
 * Buying stock and paying suppliers: purchase orders, goods received, supplier returns and payments.
 * The pharmacy team can look; money and stock decisions are for Admin and Manager.
 */
class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function manage(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }
}
