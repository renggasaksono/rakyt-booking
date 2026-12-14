<?php

namespace Tests\Feature\Operations;

use Dotenv\Dotenv;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A fresh install copies an example env file as is, empty values included
 * (CI does the same). The app must boot with it — package configs validate on
 * boot (spatie/laravel-backup rejected an empty notification email, F-009 B7).
 */
class EnvExampleBootTest extends TestCase
{
    public static function exampleFiles(): array
    {
        return [['.env.example'], ['.env.selfhost.example']];
    }

    #[DataProvider('exampleFiles')]
    public function test_the_app_boots_with_an_example_env_file(string $file): void
    {
        $values = Dotenv::parse((string) file_get_contents(base_path($file)));
        // Real environment variables win over .env (immutable dotenv), so the example's values apply.
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));

        $result = Process::path(base_path())->env($values)
            ->run([PHP_BINARY, 'artisan', 'config:show', 'backup.notifications.mail']);

        $this->assertTrue($result->successful(), $file.': '.$result->errorOutput().$result->output());
        $this->assertStringContainsString('@', $result->output());
    }
}
