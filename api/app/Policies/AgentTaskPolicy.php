<?php

namespace App\Policies;

use App\Models\User;

/** Looking at the Agent Inbox. Deciding is checked per agent (AgentTaskService::canDecide). */
class AgentTaskPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }
}
