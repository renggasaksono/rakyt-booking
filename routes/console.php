<?php

use App\Bookings\Jobs\ReleaseExpiredHolds;
use App\Operations\HealthReport;
use App\Operations\Heartbeat;
use App\Operations\Jobs\QueueHeartbeat;
use App\Trips\Jobs\CloseDeparturesPastDeadline;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command(CloseDeparturesPastDeadline::NAME, function (CloseDeparturesPastDeadline $close) {
    $this->info('Closed '.$close().' departure(s).');
})->purpose('Close open departures whose booking deadline has passed (F-003 AC-37)');

// F-003 AC-37: every minute; never two runs at once (F-009 B4).
Schedule::command(CloseDeparturesPastDeadline::NAME)->everyMinute()->withoutOverlapping()->onOneServer();

Artisan::command(ReleaseExpiredHolds::NAME, function (ReleaseExpiredHolds $release) {
    $this->info('Released '.$release().' expired seat hold(s).');
})->purpose('Release unpaid seat holds past their 2 hours (F-005 AC-24)');

// F-005 AC-24: every minute; never two runs at once (F-009 B4).
Schedule::command(ReleaseExpiredHolds::NAME)->everyMinute()->withoutOverlapping()->onOneServer();

/*
| Operations (F-009 B3, B7, ADR-0044). The scheduler beats every minute and
| hands the queue a job that beats when a worker runs it; `/up` reports either
| one stale after 5 minutes. Times are UTC: 19:00 UTC = 02:00 WIB.
*/
Schedule::call(fn () => Heartbeat::beat(Heartbeat::SCHEDULER))->name('operations:scheduler-heartbeat')->everyMinute();

Schedule::job(new QueueHeartbeat)->name('operations:queue-heartbeat')->everyMinute();

Schedule::command('backup:run', ['--only-db'])->dailyAt('19:00')->onOneServer()->withoutOverlapping()
    ->when(fn () => HealthReport::backupsEnabled());
Schedule::command('backup:clean')->dailyAt('19:45')->onOneServer()->withoutOverlapping()
    ->when(fn () => HealthReport::backupsEnabled());
Schedule::command('backup:monitor')->dailyAt('20:00')->onOneServer()
    ->when(fn () => HealthReport::backupsEnabled());
