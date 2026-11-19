<?php

namespace App\Policies;

use App\Models\User;

class MedicinePolicy extends BaseCatalogPolicy
{
    /** Switching "sold online" for many medicines at once is an owner decision: Admin only. */
    public function bulkOnline(User $user): bool
    {
        return $user->hasRole('Admin');
    }
}
