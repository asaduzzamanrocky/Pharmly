<?php

namespace App\Agents;

use App\Jobs\RunAgentJob;
use App\Models\Order;
use App\Models\Prescription;

/**
 * Starts the agents that wait for an event. They run on the queue (a worker must be running; with QUEUE_CONNECTION=sync
 * they run at once). A problem here is reported but never stops the checkout, upload or payment that caused it.
 */
class AgentTriggers
{
    /** A prescription was uploaded: the reader may suggest what it says. */
    public static function prescriptionUploaded(Prescription $p): void
    {
        self::dispatch('prescription_reader', 'read', $p->id);
    }

    /** An order is pending (placed, paid, or its prescription was verified): the assistant may suggest confirming it. */
    public static function orderPending(Order $o): void
    {
        self::dispatch('order_assistant', 'assist', $o->id);
    }

    private static function dispatch(string $agent, string $method, int $id): void
    {
        try {
            RunAgentJob::dispatch($agent, $method, $id)->afterCommit();
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
