<?php

namespace App\Http\Controllers\Operations;

use App\Http\Controllers\Controller;
use App\Operations\HealthReport;
use Illuminate\Http\JsonResponse;

/**
 * `GET /up` (F-009 B2, B3, B6): `ok` / `degraded` per check, 503 when any is
 * degraded. Polled by the external uptime monitor; runs without a session.
 */
class HealthController extends Controller
{
    public function __invoke(HealthReport $report): JsonResponse
    {
        $checks = $report->checks();
        $healthy = HealthReport::isHealthy($checks);

        return response()->json(
            ['status' => $healthy ? HealthReport::OK : HealthReport::DEGRADED, 'checks' => $checks],
            $healthy ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }
}
