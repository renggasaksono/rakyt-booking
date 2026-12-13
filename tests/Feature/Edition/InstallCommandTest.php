<?php

namespace Tests\Feature\Edition;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithTenants;
use Tests\TestCase;

/**
 * F-018 B1–B3: `php artisan rakyt:install` on a self-hosted install.
 */
class InstallCommandTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->password = Str::random(16);
        putenv('RAKYT_INSTALL_PASSWORD='.$this->password);
    }

    protected function tearDown(): void
    {
        putenv('RAKYT_INSTALL_PASSWORD');
        parent::tearDown();
    }

    public function test_ac_b1_b3_creates_the_verified_seller_account_from_options(): void
    {
        config(['rakyt.mode' => 'single']);

        $this->artisan('rakyt:install', ['--name' => 'Agus Santoso', '--email' => 'Agus@Example.com', '--no-interaction' => true])
            ->expectsOutputToContain('Seller account created for agus@example.com.')
            ->assertSuccessful();

        $user = User::query()->where('email', 'agus@example.com')->sole();
        $this->assertSame('Agus Santoso', $user->name);
        $this->assertTrue(Hash::check($this->password, $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse($user->is_platform_admin);
        // The organization is created by the guided onboarding in the browser (F-001).
        $this->assertDatabaseCount('organizations', 0);
    }

    public function test_ac_b1_warns_when_the_install_is_not_in_single_mode(): void
    {
        $this->artisan('rakyt:install', ['--name' => 'Agus Santoso', '--email' => 'agus@example.com', '--no-interaction' => true])
            ->expectsOutputToContain('RAKYT_MODE is not "single"')
            ->assertSuccessful();
    }

    public function test_ac_b2_refuses_once_a_seller_exists_and_changes_nothing(): void
    {
        $this->createTenant();
        $users = User::query()->count();

        $this->artisan('rakyt:install', ['--name' => 'Budi', '--email' => 'budi@example.com', '--no-interaction' => true])
            ->expectsOutputToContain('already has a seller account')
            ->assertFailed();

        $this->assertSame($users, User::query()->count());
    }

    public function test_ac_b3_rejects_invalid_input_without_creating_anyone(): void
    {
        putenv('RAKYT_INSTALL_PASSWORD=short');

        $this->artisan('rakyt:install', ['--name' => 'Agus', '--email' => 'not-an-email', '--no-interaction' => true])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_ac_b1_fails_on_a_database_other_than_postgresql(): void
    {
        config(['database.connections.pgsql.driver' => 'mysql']);

        $this->artisan('rakyt:install', ['--no-interaction' => true])
            ->expectsOutputToContain('must be PostgreSQL')
            ->assertFailed();
    }
}
