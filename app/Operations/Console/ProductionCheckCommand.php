<?php

namespace App\Operations\Console;

use App\Operations\HealthReport;
use Illuminate\Console\Command;

/**
 * F-009 C2: checks the configuration of a production install before it takes
 * real bookings. Fails (exit 1) on settings that are unsafe or break customers;
 * warns on settings that depend on how the server is set up.
 */
class ProductionCheckCommand extends Command
{
    protected $signature = 'rakyt:production-check';

    protected $description = 'Check that the configuration is safe for production (F-009 C2).';

    private const FAIL = 'fail';

    private const WARN = 'warn';

    private const OK = 'ok';

    public function handle(): int
    {
        $rows = array_map(fn (array $check) => [
            $check[0],
            match ($check[1]) {
                self::OK => '<fg=green>ok</>',
                self::WARN => '<fg=yellow>warn</>',
                default => '<fg=red>fail</>',
            },
            $check[1] === self::OK ? '' : $check[2],
        ], $checks = $this->checks());

        $this->table(['Check', 'Result', 'What to do'], $rows);

        $failed = count(array_filter($checks, fn (array $check) => $check[1] === self::FAIL));

        if ($failed > 0) {
            $this->error("{$failed} check(s) failed. Fix them before taking real bookings.");

            return self::FAILURE;
        }

        $this->info('No failing checks. Review the warnings against how this server is set up.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function checks(): array
    {
        $url = (string) config('app.url');
        $host = (string) config('rakyt.public_host');

        return [
            $this->check('APP_ENV is production', config('app.env') === 'production', self::FAIL, 'Set APP_ENV=production.'),
            $this->check('APP_DEBUG is off', config('app.debug') === false, self::FAIL, 'Set APP_DEBUG=false — debug pages show secrets and customer data.'),
            $this->check('APP_KEY is set', filled(config('app.key')), self::FAIL, 'Run php artisan key:generate once and keep the key.'),
            $this->check('APP_URL uses HTTPS', str_starts_with($url, 'https://'), self::FAIL, 'Serve the app over HTTPS and set APP_URL=https://…'),
            $this->check('Session cookie is HTTPS-only', config('session.secure') === true, self::FAIL, 'Set SESSION_SECURE_COOKIE=true (or remove it).'),
            $this->check('Booking links use a public host', $host !== '' && $host !== 'localhost' && ! preg_match('/\.(test|localhost|local)$/', $host), self::FAIL, 'Set APP_URL (or RAKYT_PUBLIC_HOST) to the public domain.'),
            $this->check('Queue is not synchronous', config('queue.default') !== 'sync', self::FAIL, 'Set QUEUE_CONNECTION=database and run a queue worker.'),
            $this->check('Cache persists', ! in_array(config('cache.default'), ['array', 'null'], true), self::FAIL, 'Set CACHE_STORE=database (heartbeats and rate limits live there).'),
            $this->check('Sessions persist', config('session.driver') !== 'array', self::FAIL, 'Set SESSION_DRIVER=database.'),
            $this->check('Mail is really sent', ! in_array(config('mail.default'), ['log', 'array'], true), self::FAIL, 'Configure SMTP (MAIL_MAILER=smtp) — reset and verification links must arrive.'),
            $this->check('Trusted proxies are set', filled(config('trustedproxy.proxies')), self::WARN, 'Behind a proxy, load balancer or CDN, set TRUSTED_PROXIES so rate limits see real client IPs. Leave empty only if PHP gets client connections directly.'),
            $this->check('Log level is not debug', ! $this->logsAtDebug(), self::WARN, 'Set LOG_LEVEL=info.'),
            $this->check('Error tracking is on', filled(config('sentry.dsn')), self::WARN, 'Optional: set SENTRY_LARAVEL_DSN to be told about errors.'),
            $this->check('Daily backups are on', HealthReport::backupsEnabled(), self::WARN, 'Set BACKUP_ENABLED=true and the BACKUP_S3_* variables, or back up the database another way.'),
        ];
    }

    private function logsAtDebug(): bool
    {
        $default = (string) config('logging.default');
        $channels = config("logging.channels.{$default}.driver") === 'stack'
            ? (array) config("logging.channels.{$default}.channels")
            : [$default];

        return collect($channels)->contains(fn (string $channel) => config("logging.channels.{$channel}.level", 'debug') === 'debug');
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function check(string $label, bool $passes, string $level, string $fix): array
    {
        return [$label, $passes ? self::OK : $level, $fix];
    }
}
