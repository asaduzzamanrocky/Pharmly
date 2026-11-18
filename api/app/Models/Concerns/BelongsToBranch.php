<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Support\BranchContext;

/** New rows are filed under the branch being worked in (or the main branch when there is none). */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::creating(function ($model) {
            $model->branch_id ??= app(BranchContext::class)->idOrMain();
        });
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
