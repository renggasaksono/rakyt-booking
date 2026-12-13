<?php

namespace App\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * "I ran at …" markers for the background work the app depends on (F-009 B3,
 * B7, ADR-0016): the scheduler beats every minute, the queue worker beats when
 * it processes the job the scheduler dispatches, and a successful database
 * backup beats once a day. The health endpoint reads them.
 *
 * Stored in the default cache store (database in production) with no expiry,
 * so a restart does not reset them.
 */
final class Heartbeat
{
    public const SCHEDULER = 'scheduler';

    public const QUEUE = 'queue';

    public const BACKUP = 'backup';

    public static function beat(string $name, ?CarbonImmutable $at = null): void
    {
        Cache::forever(self::key($name), ($at ?? CarbonImmutable::now())->utc()->getTimestamp());
    }

    public static function last(string $name): ?CarbonImmutable
    {
        $timestamp = Cache::get(self::key($name));

        return is_int($timestamp) ? CarbonImmutable::createFromTimestampUTC($timestamp) : null;
    }

    /**
     * Fresh when it beat within the last $minutes minutes.
     */
    public static function isFresh(string $name, int $minutes, ?CarbonImmutable $now = null): bool
    {
        $last = self::last($name);

        return $last !== null && $last->greaterThanOrEqualTo(($now ?? CarbonImmutable::now())->subMinutes($minutes));
    }

    private static function key(string $name): string
    {
        return "rakyt:heartbeat:{$name}";
    }
}
