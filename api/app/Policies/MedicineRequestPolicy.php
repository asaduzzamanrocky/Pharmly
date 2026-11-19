<?php

namespace App\Policies;

use App\Models\User;

/** Requests carry a customer's name and phone: the pharmacy team handles them. */
class MedicineRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    public function update(User $user): bool
    {
        return $this->viewAny($user);
    }
}
