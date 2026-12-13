<?php

namespace Tests\Feature\Edition;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * F-018 A6, A7, A9 (ADR-0043): core must run without the rakyt.id-only cloud
 * package, and the brand and host must come from config so a self-hosted
 * install shows its own.
 */
class OpenCoreBoundaryTest extends TestCase
{
    /**
     * Core paths that may name the cloud package: the Inertia page glob and
     * the tooling include lists. Everything else plugs in from the package side.
     */
    private const CLOUD_REFERENCE_ALLOWLIST = [
        'resources/js/app.js',
        'resources/css/app.css',
    ];

    /**
     * @return list<string>
     */
    private function coreFiles(): array
    {
        $files = [];

        foreach (['app', 'bootstrap', 'config', 'routes', 'lang', 'resources', 'database'] as $dir) {
            foreach (File::allFiles(base_path($dir)) as $file) {
                /** @var SplFileInfo $file */
                $relative = $dir.'/'.$file->getRelativePathname();

                if (str_starts_with($relative, 'bootstrap/cache/')) {
                    continue;
                }

                $files[] = $relative;
            }
        }

        return $files;
    }

    public function test_ac_a9_core_never_references_the_cloud_package(): void
    {
        $offenders = [];

        foreach ($this->coreFiles() as $relative) {
            if (in_array($relative, self::CLOUD_REFERENCE_ALLOWLIST, true)) {
                continue;
            }

            $contents = file_get_contents(base_path($relative));

            if (str_contains($contents, 'Rakyt\\Cloud') || str_contains($contents, 'packages/cloud') || str_contains($contents, 'rakyt/cloud')) {
                $offenders[] = $relative;
            }
        }

        $this->assertSame([], $offenders, 'Core must not reference the cloud package (ADR-0043); plug in from the package side.');
    }

    public function test_ac_a6_no_brand_or_host_literal_in_ui_copy(): void
    {
        $offenders = [];

        foreach (File::allFiles(lang_path()) as $file) {
            foreach (file($file->getPathname()) as $number => $line) {
                $code = trim($line);

                // Comments may explain where a string is shown (e.g. the "Rakyt | Booking" lockup).
                if (str_starts_with($code, '//') || str_starts_with($code, '|') || str_starts_with($code, '*') || str_starts_with($code, '/*')) {
                    continue;
                }

                if (str_contains($line, 'Rakyt') || str_contains($line, 'rakyt.id')) {
                    $offenders[] = 'lang/'.$file->getRelativePathname().':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, "Use config('rakyt.brand.name') / config('rakyt.public_host') instead of literals (F-018 A6).");
    }

    public function test_ac_a6_the_brand_follows_config(): void
    {
        config(['rakyt.brand.name' => 'Kencana Tour']);
        app('translator')->setLoaded([]);

        $this->assertSame('Kencana Tour', __('trips.nav.brand'));
        $this->assertSame('Dibuat dengan Kencana Tour', __('public.footer'));
        $this->assertStringContainsString('Kencana Tour tidak memegang dana', __('payment.note'));
    }

    public function test_ac_a7_the_public_host_follows_config_and_the_onboarding_prefix_follows_it(): void
    {
        config(['rakyt.public_host' => 'booking.kencana.test']);
        app('translator')->setLoaded([]);

        $this->assertSame('booking.kencana.test/', __('onboarding.organization.slug_prefix'));
    }

    public function test_ac_a7_the_public_host_defaults_to_the_app_url_host(): void
    {
        $config = file_get_contents(config_path('rakyt.php'));

        $this->assertStringContainsString("'public_host' => env('RAKYT_PUBLIC_HOST', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost')", $config);
        $this->assertStringNotContainsString("env('RAKYT_PUBLIC_HOST', 'rakyt.id')", $config);
    }
}
