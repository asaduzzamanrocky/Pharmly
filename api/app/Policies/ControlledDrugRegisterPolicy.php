<?php

namespace App\Policies;

use App\Models\User;

/** The register can be read by pharmacy staff; nobody can edit it (see the model). */
class ControlledDrugRegisterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }
}
