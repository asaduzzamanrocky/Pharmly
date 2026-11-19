<?php

namespace App\Http\Controllers;

use App\Services\Ops\OpsStatus;
use Illuminate\Http\JsonResponse;

/**
 * GET /health - for an uptime monitor. Public, so it says only ok / fail per part: no version, no counts, no names, no paths.
 * 200 when everything works, 503 otherwise. In production a stopped queue worker or scheduler also counts as a failure.
 */
class HealthController extends Controller
{
    public function __invoke(OpsStatus $ops): JsonResponse
    {
        $checks = [
            'database' => $ops->database() ? 'ok' : 'fail',
            'queue' => $ops->queueReachable() ? 'ok' : 'fail',
            'storage' => $ops->storageWritable() ? 'ok' : 'fail',
        ];
        if (app()->environment('production') && config('queue.default') !== 'sync') {
            $checks['worker'] = $ops->workerFresh() ? 'ok' : 'fail';
            $checks['scheduler'] = $ops->schedulerFresh() ? 'ok' : 'fail';
        }
        $ok = ! in_array('fail', $checks, true);

        return response()->json(['status' => $ok ? 'ok' : 'fail', 'checks' => $checks], $ok ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
