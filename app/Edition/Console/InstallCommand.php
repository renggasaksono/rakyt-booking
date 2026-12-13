<?php

namespace App\Edition\Console;

use App\Edition\InstallMode;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * First run of a self-hosted install (F-018 B1–B3, ADR-0043): checks the
 * environment, migrates, and creates the one seller account. The seller then
 * signs in and finishes the guided onboarding in the browser (F-001), which
 * creates the organization with its booking link — so no onboarding rule is
 * forked here. Refuses once a seller exists, changing nothing.
 */
class InstallCommand extends Command
{
    /** PHP extensions the app needs beyond the framework's own (ADR-0013, ADR-0015). */
    public const EXTENSIONS = ['intl', 'gd', 'exif', 'pdo_pgsql', 'mbstring'];

    protected $signature = 'rakyt:install
        {--name= : The seller\'s name}
        {--email= : The seller\'s sign-in email}';

    protected $description = 'Set up a self-hosted install: check requirements, migrate, create the seller account (F-018).';

    public function handle(): int
    {
        if (! $this->requirementsMet()) {
            return self::FAILURE;
        }

        $this->call('migrate', ['--force' => true]);

        if (InstallMode::hasSeller()) {
            $this->error('This install already has a seller account. Nothing was changed.');

            return self::FAILURE;
        }

        $data = [
            'name' => trim((string) ($this->option('name') ?? text('Nama Anda', required: true))),
            'email' => mb_strtolower(trim((string) ($this->option('email') ?? text('Email untuk masuk', required: true)))),
            // Never an option, so it stays out of shell history; scripted installs
            // pass it in the environment (read directly: config may be cached).
            'password' => $this->password(),
        ];

        $validator = Validator::make($data, [
            'name' => RegisterRequest::nameRules(),
            'email' => ['required', 'string', 'email', 'max:255', RegisterRequest::unusedEmail()],
            'password' => ['required', 'string', 'min:'.RegisterRequest::PASSWORD_MIN, 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::create([
            ...$validator->validated(),
            'terms_accepted_at' => now(),
            'signup_started_at' => now(),
        ]);
        // The operator set up their own server: no verification email to click.
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Seller account created for {$user->email}.");
        $this->line('Sign in at '.route('login').' to set up your business and first trip.');

        if (! InstallMode::isSingle()) {
            $this->warn('RAKYT_MODE is not "single": sign-up stays open to anyone. Set RAKYT_MODE=single for a one-seller install.');
        }

        return self::SUCCESS;
    }

    private function password(): string
    {
        $fromEnvironment = getenv('RAKYT_INSTALL_PASSWORD');

        if (is_string($fromEnvironment) && $fromEnvironment !== '') {
            return $fromEnvironment;
        }

        return $this->input->isInteractive()
            ? (string) password('Password (min. '.RegisterRequest::PASSWORD_MIN.' karakter)', required: true)
            : '';
    }

    private function requirementsMet(): bool
    {
        $ok = true;

        foreach (self::EXTENSIONS as $extension) {
            if (! extension_loaded($extension)) {
                $this->error("PHP extension \"{$extension}\" is missing.");
                $ok = false;
            }
        }

        $driver = config('database.connections.'.config('database.default').'.driver');

        if ($driver !== 'pgsql') {
            $this->error("The database must be PostgreSQL 17 (ADR-0013); DB_CONNECTION uses \"{$driver}\".");
            $ok = false;
        }

        return $ok;
    }
}
