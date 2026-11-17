<?php

namespace App\Models\Builders;

use App\Models\ControlledDrugRegister;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query builder for append-only tables: closes the mass update / delete routes that
 * skip model events (Model::query()->update(...), ->delete(), ->increment(...)).
 */
class AppendOnlyBuilder extends Builder
{
    public function update(array $values)
    {
        throw ControlledDrugRegister::appendOnly();
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw ControlledDrugRegister::appendOnly();
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw ControlledDrugRegister::appendOnly();
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw ControlledDrugRegister::appendOnly();
    }

    public function delete()
    {
        throw ControlledDrugRegister::appendOnly();
    }

    public function forceDelete()
    {
        throw ControlledDrugRegister::appendOnly();
    }
}
