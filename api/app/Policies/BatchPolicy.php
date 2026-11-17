<?php

namespace App\Policies;

use App\Models\User;

class BatchPolicy
{
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }
}
