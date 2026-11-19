<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Privacy;
use Illuminate\Database\Eloquent\Model;

/** Writes the audit trail. Never throws: a logging problem must not break the action being logged. */
class AuditLogger
{
    /**
     * @param  array<string,mixed>  $meta
     * @param  array{tokens_in?:int,tokens_out?:int,cost?:float}  $usage
     */
    /**
     * What changed between two sets of values: [key => ['old' => ..., 'new' => ...]], only for keys whose value differs.
     *
     * @param  array<string,mixed>  $old
     * @param  array<string,mixed>  $new
     * @return array<string,array{old:mixed,new:mixed}>
     */
    public static function changes(array $old, array $new): array
    {
        $out = [];
        foreach ($new as $key => $value) {
            $before = $old[$key] ?? null;
            if ((string) ($before ?? '') !== (string) ($value ?? '')) {
                $out[$key] = ['old' => $before, 'new' => $value];
            }
        }

        return $out;
    }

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
                // Agent entries never carry phone numbers or e-mail addresses (a proposal's title can name a customer's number).
                'description' => $description !== null ? mb_substr(str_starts_with($action, 'agent.') ? (string) Privacy::mask($description) : $description, 0, 255) : null,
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
