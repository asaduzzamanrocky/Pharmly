<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One entry of the audit trail. Append-only: it can never be edited or deleted through the application. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['meta' => 'array', 'cost' => 'decimal:6'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
