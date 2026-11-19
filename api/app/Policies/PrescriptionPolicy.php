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

    /** The image or PDF itself is a health record: only an Admin or a Pharmacist may open it (every opening is logged). */
    public function viewFile(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Pharmacist']);
    }

    public function verify(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Pharmacist']);
    }
}
