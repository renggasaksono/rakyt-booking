<?php

namespace Tests\Feature\Operations;

use App\Operations\Heartbeat;
use App\Operations\Jobs\QueueHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Backup\Events\BackupWasSuccessful;
use Tests\TestCase;

/**
 * F-009 B3, B6 (ADR-0016, ADR-0044): the health endpoint the uptime monitor
 * polls, and the scheduler / queue / backup heartbeats behind it.
 */
class HealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    private function allBeating(): void
    {
        Heartbeat::beat(Heartbeat::SCHEDULER);
        Heartbeat::beat(Heartbeat::QUEUE);
        Heartbeat::beat(Heartbeat::BACKUP);
    }

    public function test_ac_b6_healthy_reports_only_ok_per_check(): void
    {
        $this->allBeating();

        $response = $this->get('/up')->assertOk();

        $this->assertSame([
            'status' => 'ok',
            'checks' => ['database' => 'ok', 'cache' => 'ok', 'scheduler' => 'ok', 'queue' => 'ok'],
        ], $response->json());
        $response->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_ac_b6_the_body_carries_no_versions_hosts_or_details(): void
    {
        $body = $this->get('/up')->getContent();

        foreach ([app()->version(), PHP_VERSION, gethostname(), 'pgsql', 'postgres', 'exception'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase((string) $secret, $body);
        }
    }

    public function test_ac_b6_it_runs_without_a_session_or_cookies(): void
    {
        $this->allBeating();

        $this->get('/up')->assertOk()->assertCookieMissing(config('session.cookie'))->assertCookieMissing('XSRF-TOKEN');
    }

    public function test_ac_b3_a_scheduler_heartbeat_older_than_five_minutes_is_a_503(): void
    {
        $this->allBeating();
        Heartbeat::beat(Heartbeat::SCHEDULER, CarbonImmutable::now()->subMinutes(6));

        $this->get('/up')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.scheduler', 'degraded')
            ->assertJsonPath('checks.queue', 'ok');
    }

    public function test_ac_b3_a_heartbeat_within_five_minutes_is_fresh(): void
    {
        $this->allBeating();
        Heartbeat::beat(Heartbeat::SCHEDULER, CarbonImmutable::now()->subMinutes(4));

        $this->get('/up')->assertOk();
    }

    public function test_ac_b3_a_stale_queue_heartbeat_is_a_503(): void
    {
        $this->allBeating();
        Heartbeat::beat(Heartbeat::QUEUE, CarbonImmutable::now()->subMinutes(10));

        $this->get('/up')->assertStatus(503)->assertJsonPath('checks.queue', 'degraded');
    }

    public function test_ac_b3_no_heartbeat_yet_is_degraded(): void
    {
        $this->get('/up')->assertStatus(503)->assertJsonPath('checks.scheduler', 'degraded');
    }

    public function test_ac_b3_the_scheduler_beats_every_minute_and_hands_the_queue_its_heartbeat(): void
    {
        Queue::fake();
        $events = collect(app(Schedule::class)->events());

        $scheduler = $events->first(fn ($event) => $event->description === 'operations:scheduler-heartbeat');
        $queue = $events->first(fn ($event) => $event->description === 'operations:queue-heartbeat');

        $this->assertInstanceOf(CallbackEvent::class, $scheduler);
        $this->assertSame('* * * * *', $scheduler->expression);
        $this->assertSame('* * * * *', $queue->expression);

        $scheduler->run($this->app);
        $this->assertTrue(Heartbeat::isFresh(Heartbeat::SCHEDULER, 1));

        $queue->run($this->app);
        Queue::assertPushed(QueueHeartbeat::class);
    }

    public function test_ac_b3_the_queue_job_beats_when_a_worker_runs_it(): void
    {
        (new QueueHeartbeat)->handle();

        $this->assertTrue(Heartbeat::isFresh(Heartbeat::QUEUE, 1));
    }

    public function test_ac_b7_with_backups_enabled_a_backup_older_than_26_hours_is_a_503(): void
    {
        config(['rakyt.operations.backups_enabled' => true]);
        $this->allBeating();

        $this->get('/up')->assertOk()->assertJsonPath('checks.backup', 'ok');

        Heartbeat::beat(Heartbeat::BACKUP, CarbonImmutable::now()->subHours(27));

        $this->get('/up')->assertStatus(503)->assertJsonPath('checks.backup', 'degraded');
    }

    public function test_ac_b7_a_successful_backup_refreshes_the_backup_heartbeat(): void
    {
        config(['rakyt.operations.backups_enabled' => true]);
        Heartbeat::beat(Heartbeat::BACKUP, CarbonImmutable::now()->subDays(3));

        event(new BackupWasSuccessful('backups', 'Rakyt Booking'));

        $this->assertTrue(Heartbeat::isFresh(Heartbeat::BACKUP, 1));
    }

    public function test_up_is_a_reserved_slug(): void
    {
        $this->assertContains('up', config('rakyt.reserved_slugs'));
    }
}
