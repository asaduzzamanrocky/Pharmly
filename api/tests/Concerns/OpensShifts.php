<?php

namespace Tests\Concerns;

use App\Models\CashShift;
use App\Models\User;

/** Every sale needs the seller's open cash register shift; tests that sell use this. */
trait OpensShifts
{
    protected function openShiftFor(User $user, string $openingCash = '0.00'): CashShift
    {
        return CashShift::create([
            'user_id' => $user->id,
            'open_user_id' => $user->id,
            'status' => 'open',
            'opened_at' => now(),
            'opening_cash' => $openingCash,
        ]);
    }
}
