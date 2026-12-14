<?php

namespace Tests\Feature\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * F-009 C2: the production configuration check, and trusted proxies (R8) so
 * rate limits see real client IPs.
 */
class ProductionCheckTest extends TestCase
{
    private function productionConfig(array $overrides = []): void
    {
        config(array_merge([
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => 'https://booking.example.com',
            'session.secure' => true,
            'rakyt.public_host' => 'booking.example.com',
            'queue.default' => 'database',
            'cache.default' => 'database',
            'session.driver' => 'database',
            'mail.default' => 'smtp',
            'trustedproxy.proxies' => '10.0.0.0/8',
            'logging.default' => 'stack',
            'logging.channels.stack.channels' => ['json'],
            'logging.channels.json.level' => 'info',
            'sentry.dsn' => 'https://public@sentry.example.com/1',
            'rakyt.operations.backups_enabled' => true,
        ], $overrides));
    }

    public function test_ac_c2_a_production_config_passes(): void
    {
        $this->productionConfig();

        $this->artisan('rakyt:production-check')
            ->expectsOutputToContain('No failing checks')
            ->assertSuccessful();
    }

    public static function unsafeSettings(): array
    {
        return [
            'not production' => [['app.env' => 'local'], 'APP_ENV is production'],
            'debug on' => [['app.debug' => true], 'APP_DEBUG is off'],
            'plain http' => [['app.url' => 'http://booking.example.com'], 'APP_URL uses HTTPS'],
            'insecure cookie' => [['session.secure' => false], 'Session cookie is HTTPS-only'],
            'local host' => [['rakyt.public_host' => 'rakyt-booking.test'], 'Booking links use a public host'],
            'sync queue' => [['queue.default' => 'sync'], 'Queue is not synchronous'],
            'array cache' => [['cache.default' => 'array'], 'Cache persists'],
            'array session' => [['session.driver' => 'array'], 'Sessions persist'],
            'log mailer' => [['mail.default' => 'log'], 'Mail is really sent'],
        ];
    }

    #[DataProvider('unsafeSettings')]
    public function test_ac_c2_an_unsafe_setting_fails_the_check(array $override, string $check): void
    {
        $this->productionConfig($override);

        $this->artisan('rakyt:production-check')
            ->expectsOutputToContain($check)
            ->expectsOutputToContain('1 check(s) failed')
            ->assertFailed();
    }

    public function test_ac_c2_server_dependent_settings_only_warn(): void
    {
        $this->productionConfig([
            'trustedproxy.proxies' => null,
            'logging.channels.json.level' => 'debug',
            'sentry.dsn' => null,
            'rakyt.operations.backups_enabled' => false,
        ]);

        $this->artisan('rakyt:production-check')
            ->expectsOutputToContain('TRUSTED_PROXIES')
            ->expectsOutputToContain('LOG_LEVEL=info')
            ->expectsOutputToContain('No failing checks')
            ->assertSuccessful();
    }

    public function test_r8_behind_a_trusted_proxy_the_client_ip_is_the_forwarded_one(): void
    {
        Route::get('/_test/ip', fn (Request $request) => $request->ip());

        $proxied = fn () => $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
            ->get('/_test/ip')->getContent();

        config(['trustedproxy.proxies' => null]);
        $this->assertSame('10.1.2.3', $proxied(), 'Untrusted: the proxy address, never a spoofable header.');

        config(['trustedproxy.proxies' => '10.0.0.0/8']);
        $this->assertSame('203.0.113.9', $proxied());

        // A forwarded header from an address that is not a trusted proxy is ignored.
        $direct = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9'])
            ->get('/_test/ip')->getContent();
        $this->assertSame('198.51.100.7', $direct);
    }
}
