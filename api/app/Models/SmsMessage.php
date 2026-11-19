<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    public const UNDELIVERED = 'undelivered';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $casts = ['sent_at' => 'datetime', 'delivered_at' => 'datetime'];
}
