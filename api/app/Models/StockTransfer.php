<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Stock moving from one branch to another. Nothing moves until the source branch's manager (or an Admin) approves. */
class StockTransfer extends Model
{
    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    public const REJECTED = 'rejected';

    protected $guarded = [];

    protected $casts = ['decided_at' => 'datetime'];

    public function from()
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function to()
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function items()
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
