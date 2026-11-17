<?php

namespace App\Policies;

use App\Models\User;

class BatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier']);
    }

    /** Writing off expired stock removes value from the books: managers only. */
    public function writeOff(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }
}
