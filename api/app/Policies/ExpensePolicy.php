<?php

namespace App\Policies;

use App\Models\User;

/** Running costs are the owner's and managers' business. */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager']);
    }

    public function manage(User $user): bool
    {
        return $this->viewAny($user);
    }
}
