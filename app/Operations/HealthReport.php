<?php

namespace App\Operations;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * The health endpoint's checks (F-009 B3, B6, B7; ADR-0016, ADR-0044). Each is
 * only `ok` or `degraded` — never a version, hostname or error detail. Any
 * degraded check makes the endpoint answer 503, which the external uptime
 * monitor turns into an alert (B2).
 */
final class HealthReport
{
    public const OK = 'ok';

    public const DEGRADED = 'degraded';

    /**
     * @return array<string, string>
     */
    public function checks(): array
    {
        $checks = [
            'database' => $this->database(),
            'cache' => $this->cache(),
            'scheduler' => $this->fresh(Heartbeat::SCHEDULER, (int) config('rakyt.operations.heartbeat_stale_minutes')),
            'queue' => $this->fresh(Heartbeat::QUEUE, (int) config('rakyt.operations.heartbeat_stale_minutes')),
        ];

        // Only where backups are set up (rakyt.id, or a self-hoster who configured the disk).
        if (self::backupsEnabled()) {
            $checks['backup'] = $this->fresh(Heartbeat::BACKUP, 60 * (int) config('rakyt.operations.backup_stale_hours'));
        }

        return $checks;
    }

    public static function isHealthy(array $checks): bool
    {
        return ! in_array(self::DEGRADED, $checks, true);
    }

    public static function backupsEnabled(): bool
    {
        return (bool) config('rakyt.operations.backups_enabled');
    }

    private function database(): string
    {
        try {
            // Users are not tenant-scoped: a plain Eloquent read, no raw query (F-009 A8).
            User::query()->limit(1)->exists();

            return self::OK;
        } catch (Throwable) {
            return self::DEGRADED;
        }
    }

    private function cache(): string
    {
        try {
            $value = Str::random(16);
            Cache::put('rakyt:health:probe', $value, 60);

            return Cache::get('rakyt:health:probe') === $value ? self::OK : self::DEGRADED;
        } catch (Throwable) {
            return self::DEGRADED;
        }
    }

    private function fresh(string $heartbeat, int $minutes): string
    {
        try {
            return Heartbeat::isFresh($heartbeat, $minutes) ? self::OK : self::DEGRADED;
        } catch (Throwable) {
            return self::DEGRADED;
        }
    }
}
