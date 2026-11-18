<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Writes the audit trail. Never throws: a logging problem must not break the action being logged. */
class AuditLogger
{
    /**
     * @param  array<string,mixed>  $meta
     * @param  array{tokens_in?:int,tokens_out?:int,cost?:float}  $usage
     */
    public function record(string $action, ?User $user = null, ?Model $subject = null, ?string $description = null, array $meta = [], string $actor = 'user', ?string $actorName = null, array $usage = []): ?AuditLog
    {
        try {
            return AuditLog::create([
                'user_id' => $user?->id,
                'actor' => $actor,
                'actor_name' => $actorName,
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'description' => $description !== null ? mb_substr($description, 0, 255) : null,
                'meta' => $meta ?: null,
                'tokens_in' => $usage['tokens_in'] ?? null,
                'tokens_out' => $usage['tokens_out'] ?? null,
                'cost' => $usage['cost'] ?? null,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
