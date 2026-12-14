<?php

namespace Tests\Feature\Edition;

use App\Edition\InstallMode;
use App\Http\Controllers\HomeController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use InvalidArgumentException;
use Tests\Support\BuildsAdmins;
use Tests\Support\BuildsOnboarding;
use Tests\Support\InteractsWithTenants;
use Tests\TestCase;

/**
 * F-018 slice A: single-seller vs multi-seller installs (ADR-0043). Core's `/`
 * is tested with core's HomeController even when the cloud package (which
 * rebinds it to the marketing landing) is installed.
 */
class InstallModeTest extends TestCase
{
    use BuildsAdmins, BuildsOnboarding, InteractsWithTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Before the first request: Laravel caches the controller per route.
        $this->app->bind(HomeController::class, fn () => new HomeController);
    }

    private function single(): void
    {
        config(['rakyt.mode' => InstallMode::SINGLE]);
    }

    public function test_ac_a1_the_mode_defaults_to_multi_and_rejects_unknown_values(): void
    {
        $this->assertSame(InstallMode::MULTI, InstallMode::current());

        config(['rakyt.mode' => 'solo']);
        $this->expectException(InvalidArgumentException::class);
        InstallMode::current();
    }

    public function test_ac_a1_the_example_envs_name_the_mode(): void
    {
        $this->assertStringContainsString("\nRAKYT_MODE=multi\n", file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString("\nRAKYT_MODE=single\n", file_get_contents(base_path('.env.selfhost.example')));
    }

    public function test_ac_a2_a_fresh_single_install_lets_the_first_seller_sign_up(): void
    {
        $this->single();

        $this->get(route('register'))->assertOk();
        $this->post(route('register'), ['name' => 'Agus', 'email' => 'agus@example.com', 'password' => 'rahasia123', 'terms' => true])
            ->assertRedirect(route('onboarding.organization'));

        $this->assertDatabaseHas('users', ['email' => 'agus@example.com']);
    }

    public function test_ac_a2_sign_up_closes_once_the_seller_exists(): void
    {
        $this->single();
        $this->createTenant();

        $this->get('/daftar')->assertNotFound();
        $this->post('/daftar', ['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'rahasia123', 'terms' => true])
            ->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_ac_a11_sign_in_links_to_sign_up_only_while_it_is_open(): void
    {
        $this->single();

        $this->get(route('login'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('urls.register', route('register')));

        $this->createTenant();

        $this->get(route('login'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('urls.register', null));
        $this->assertStringContainsString('v-if="urls.register"', file_get_contents(resource_path('js/pages/Auth/Login.vue')));
    }

    public function test_ac_a11_multi_mode_sign_in_keeps_the_sign_up_link(): void
    {
        $this->createTenant();

        $this->get(route('login'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('urls.register', route('register')));
    }

    public function test_ac_a2_the_platform_admin_does_not_count_as_the_seller(): void
    {
        $this->single();
        $this->platformAdmin();

        $this->get(route('register'))->assertOk();
    }

    public function test_ac_a2_multi_mode_keeps_open_sign_up(): void
    {
        $this->createTenant();

        $this->get(route('register'))->assertOk();
    }

    public function test_ac_a3_home_redirects_to_the_sellers_public_page(): void
    {
        $this->single();
        $this->createTenant(['slug' => 'kencana']);

        $this->get('/')->assertRedirect(route('public.seller', ['organization' => 'kencana']));
    }

    public function test_ac_a3_home_on_a_fresh_install_goes_to_sign_up(): void
    {
        $this->single();

        $this->get('/')->assertRedirect(route('register'));
    }

    public function test_ac_a3_home_goes_to_sign_in_while_the_seller_has_no_organization(): void
    {
        $this->single();
        $this->signedUpUser();

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_ac_a4_the_admin_area_is_not_found_on_a_single_install(): void
    {
        $this->single();
        $admin = $this->platformAdmin();

        $this->get('/admin')->assertNotFound();
        $this->actingAsConfirmedAdmin($admin)->get(route('admin.dashboard'))->assertNotFound();
        $this->actingAsConfirmedAdmin($admin)->get(route('admin.sellers.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.two-factor.challenge'))->assertNotFound();
    }

    public function test_ac_a4_every_admin_route_carries_the_install_mode_gate(): void
    {
        $adminRoutes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.'));

        $this->assertNotEmpty($adminRoutes);

        foreach ($adminRoutes as $route) {
            $this->assertContains('install-mode:multi', $route->gatherMiddleware(), $route->getName());
        }
    }

    public function test_ac_a5_multi_mode_home_without_a_landing_goes_to_sign_in(): void
    {
        $this->createTenant();

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_ac_a5_multi_mode_keeps_the_admin_area(): void
    {
        $admin = $this->platformAdmin();

        $this->actingAsConfirmedAdmin($admin)->get(route('admin.dashboard'))->assertOk();
    }
}
