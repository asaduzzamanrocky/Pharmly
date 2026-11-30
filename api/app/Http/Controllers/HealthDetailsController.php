<?php

namespace App\Http\Controllers;

use App\Services\Ops\OpsStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /health/details - the figures behind /health for the person who runs the server. Does not exist (404) unless HEALTH_TOKEN (32+ characters)
 * is set, and then only answers the request that carries it (header X-Health-Token). Counts and ages only: no names, phones, paths or amounts.
 */
class HealthDetailsController extends Controller
{
    public function __invoke(Request $request, OpsStatus $ops): JsonResponse
    {
        $token = (string) config('monitoring.health_token');
        abort_unless(strlen($token) >= 32, 404);
        abort_unless(hash_equals($token, (string) $request->header('X-Health-Token', '')), 403);
        $backup = $ops->lastBackupAt();
        $age = $backup ? round((time() - $backup) / 3600, 1) : null;

        return response()->json([
            'database' => $ops->database(),
            'storage_writable' => $ops->storageWritable(),
            'disk' => $ops->disk(),
            'queue' => $ops->queueState(),
            'worker_fresh' => $ops->workerFresh(),
            'scheduler_fresh' => $ops->schedulerFresh(),
            'backup_age_hours' => $age,
            'backup_ok' => $age !== null && $age <= (int) config('monitoring.backup_max_age_hours'),
            'version' => $ops->version(),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
