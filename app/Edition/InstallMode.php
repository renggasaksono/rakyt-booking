<?php

namespace App\Edition;

use App\Models\Organization;
use App\Models\User;
use InvalidArgumentException;

/**
 * How this install runs (F-018, ADR-0043). `multi` is the platform (rakyt.id):
 * open sign-up, many sellers, the admin area. `single` is a self-hosted install
 * for one seller: sign-up closes once that seller exists, `/` is their public
 * page and the admin area is not offered.
 *
 * Read per call (not cached) so tests can switch it with config().
 */
final class InstallMode
{
    public const SINGLE = 'single';

    public const MULTI = 'multi';

    public static function current(): string
    {
        $mode = config('rakyt.mode');

        if (! in_array($mode, [self::SINGLE, self::MULTI], true)) {
            throw new InvalidArgumentException("RAKYT_MODE must be 'single' or 'multi', got '{$mode}'.");
        }

        return $mode;
    }

    public static function isSingle(): bool
    {
        return self::current() === self::SINGLE;
    }

    public static function isMulti(): bool
    {
        return self::current() === self::MULTI;
    }

    /**
     * A seller account exists. The platform admin is not a seller (F-010).
     */
    public static function hasSeller(): bool
    {
        return User::query()->where('is_platform_admin', false)->exists();
    }

    /**
     * Sign-up is open on the platform, and on a single install until its seller exists.
     */
    public static function signupOpen(): bool
    {
        return self::isMulti() || ! self::hasSeller();
    }

    /**
     * The one organization of a single install (null before it is created).
     * Organizations are not tenant-scoped; this reads no seller-owned rows.
     */
    public static function soleOrganization(): ?Organization
    {
        return Organization::query()->orderBy('id')->first();
    }
}
