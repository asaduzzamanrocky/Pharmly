<?php

namespace App\Support;

use App\Models\Branch;
use App\Services\BusinessSettings;

/**
 * Which branch the current request works in. Set by middleware from the signed-in user (staff) or from the
 * "online" branch (store and webhooks). When no branch is set (console, reports, an Admin viewing "all branches")
 * nothing is filtered. A single-shop installation has just the "Main Branch" and never notices any of this.
 */
class BranchContext
{
    private ?int $id = null;

    public function set(?int $id): void
    {
        $this->id = $id;
    }

    /** The branch being worked in, or null for "all branches". */
    public function id(): ?int
    {
        return $this->id;
    }

    /** Run something across all branches (e.g. approving a proposal that concerns another branch). */
    public function withAll(callable $fn): mixed
    {
        $before = $this->id;
        $this->id = null;
        try {
            return $fn();
        } finally {
            $this->id = $before;
        }
    }

    /** Run something in one specific branch (e.g. confirming an order in the branch that holds its stock). */
    public function withBranch(?int $id, callable $fn): mixed
    {
        $before = $this->id;
        $this->id = $id;
        try {
            return $fn();
        } finally {
            $this->id = $before;
        }
    }

    public function mainId(): int
    {
        return (int) Branch::where('is_main', true)->value('id');
    }

    /** The branch new rows are filed under. */
    public function idOrMain(): int
    {
        return $this->id ?? $this->mainId();
    }

    /** The branch that serves the online store (setting `online_branch_id`, default the main branch). */
    public function onlineId(): int
    {
        $id = (int) (app(BusinessSettings::class)->all()['online_branch_id'] ?? 0);

        return $id > 0 && Branch::whereKey($id)->where('is_active', true)->exists() ? $id : $this->mainId();
    }
}
