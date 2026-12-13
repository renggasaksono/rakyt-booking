<?php

namespace Tests\Feature\Operations;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * F-009 B7 (ADR-0016, ADR-0044): the daily database backup, its retention and
 * where it goes. The off-host run and the restore are (ops) checks recorded in
 * docs/operations/.
 */
class BackupScheduleTest extends TestCase
{
    private function event(string $command): mixed
    {
        return collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, $command));
    }

    public function test_ac_b7_the_backup_runs_daily_at_02_00_wib_on_one_server_without_overlapping(): void
    {
        $run = $this->event('backup:run');

        $this->assertNotNull($run);
        $this->assertStringContainsString('--only-db', $run->command);
        // The scheduler runs in UTC (F-009 Data & rules): 19:00 UTC = 02:00 WIB.
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('0 19 * * *', $run->expression);
        $this->assertTrue($run->onOneServer);
        $this->assertTrue($run->withoutOverlapping);

        $this->assertSame('45 19 * * *', $this->event('backup:clean')->expression);
        $this->assertSame('0 20 * * *', $this->event('backup:monitor')->expression);
    }

    public function test_ac_b7_backup_tasks_only_run_where_backups_are_enabled(): void
    {
        foreach (['backup:run', 'backup:clean', 'backup:monitor'] as $command) {
            config(['rakyt.operations.backups_enabled' => false]);
            $this->assertFalse($this->event($command)->filtersPass($this->app), $command);

            config(['rakyt.operations.backups_enabled' => true]);
            $this->assertTrue($this->event($command)->filtersPass($this->app), $command);
        }
    }

    public function test_ac_b7_only_the_database_goes_to_the_off_host_backups_disk(): void
    {
        $this->assertSame([], config('backup.backup.source.files.include'));
        $this->assertSame(['pgsql'], config('backup.backup.source.databases'));
        $this->assertSame(['backups'], config('backup.backup.destination.disks'));
        $this->assertSame('s3', config('filesystems.disks.backups.driver'));
        // Encrypted archive when BACKUP_ARCHIVE_PASSWORD is set (on top of the bucket's encryption at rest).
        $this->assertSame('default', config('backup.backup.encryption'));
    }

    public function test_ac_b7_retention_is_14_daily_and_8_weekly(): void
    {
        $this->assertSame([
            'keep_all_backups_for_days' => 0,
            'keep_daily_backups_for_days' => 14,
            'keep_weekly_backups_for_weeks' => 8,
            'keep_monthly_backups_for_months' => 0,
            'keep_yearly_backups_for_years' => 0,
        ], array_intersect_key(config('backup.cleanup.default_strategy'), array_flip([
            'keep_all_backups_for_days', 'keep_daily_backups_for_days', 'keep_weekly_backups_for_weeks',
            'keep_monthly_backups_for_months', 'keep_yearly_backups_for_years',
        ])));
    }

    public function test_ac_b7_only_failures_send_mail(): void
    {
        $channels = config('backup.notifications.notifications');

        foreach ($channels as $notification => $via) {
            $failure = str_contains($notification, 'Failed') || str_contains($notification, 'Unhealthy');
            $this->assertSame($failure ? ['mail'] : [], $via, $notification);
        }
    }
}
