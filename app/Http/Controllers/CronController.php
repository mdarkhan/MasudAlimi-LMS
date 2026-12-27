<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;

/**
 * Runs the Laravel scheduler from an external pinger (cron-job.org etc.) on hosts that give no
 * real cron (FlyNode). Disabled unless CRON_TOKEN is set; the token is compared in constant time
 * and a wrong/missing token is a plain 404 so the endpoint is not discoverable.
 *
 * The pinger gets its "ok" first and the scheduler runs after the response is sent (2026-12-27).
 * Before, every scheduled task ran inside the request, so a run took 8–17 s and slow minutes ran close
 * to the pinger's timeout; cron-job.org switches the job off after too many failed runs. A task that
 * fails is still reported by ErrorAlertService, not by the pinger's history.
 */
class CronController extends Controller
{
    public function __invoke(string $token): Response
    {
        $expected = (string) config('app.cron_token');

        abort_if($expected === '' || ! hash_equals($expected, $token), 404);

        defer(function (): void {
            ignore_user_abort(true);   // the pinger has its answer and may hang up; finish the run anyway
            set_time_limit(300);       // a slow minute must not be cut off halfway (withoutOverlapping guards the next one)
            Artisan::call('schedule:run');
        });

        return response('ok', 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }
}
