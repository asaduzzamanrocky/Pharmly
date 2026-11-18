<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A proposal from an agent. Agents propose; a person approves or rejects. */
class AgentTask extends Model
{
    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $casts = ['input' => 'array', 'proposal' => 'array', 'result' => 'array', 'decided_at' => 'datetime', 'executed_at' => 'datetime'];

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function subject()
    {
        return $this->morphTo();
    }
}
