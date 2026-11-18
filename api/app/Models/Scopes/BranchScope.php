<?php

namespace App\Models\Scopes;

use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Stock belongs to a branch: while a branch is set, only its batches are visible. */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $branch = app(BranchContext::class)->id();

        if ($branch !== null) {
            $builder->where($model->getTable().'.branch_id', $branch);
        }
    }
}
