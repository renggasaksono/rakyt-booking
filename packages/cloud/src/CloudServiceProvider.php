<?php

namespace Rakyt\Cloud;

use App\Http\Controllers\HomeController;
use Illuminate\Support\ServiceProvider;
use Rakyt\Cloud\Http\LandingController;

/**
 * Plugs the rakyt.id-only parts into the core app (ADR-0043). Core never
 * references this package; everything here goes through core's extension
 * points: controller rebinding, translation paths, Inertia page paths and the
 * reserved-slug list. It must never touch tenancy, policies or seat logic.
 */
class CloudServiceProvider extends ServiceProvider
{
    public const PAGES = __DIR__.'/../resources/js/pages';

    public function register(): void
    {
        // `/` is the marketing landing (F-017) instead of core's install-mode redirect.
        $this->app->bind(HomeController::class, LandingController::class);

        // Inertia pages named `Cloud/…` live in this package (resources/js/app.js globs them).
        $this->app['config']->push('inertia.pages.paths', self::PAGES);
    }

    public function boot(): void
    {
        // Non-namespaced keys (`landing.*`), so the landing copy reads like core copy.
        $this->app['translation.loader']->addPath(__DIR__.'/../lang');
    }
}
