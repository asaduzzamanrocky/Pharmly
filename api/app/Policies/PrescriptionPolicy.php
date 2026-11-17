<?php

namespace App\Policies;

use App\Models\User;

/** Prescriptions are private health records: only the pharmacy team sees them, a pharmacist verifies. */
class PrescriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function verify(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Pharmacist']);
    }
}
