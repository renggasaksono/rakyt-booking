<?php

namespace Tests\Feature\Analytics;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsOnboarding;
use Tests\Support\InteractsWithTenants;
use Tests\TestCase;

/**
 * The sign-up funnel analytics (F-017 AC-19, AC-21; ADR-0034) is core: it runs
 * through sign-up and onboarding, off unless a GA4 measurement id is set, so a
 * self-hosted install may use it too (ADR-0043). The landing's own checks live
 * in the cloud package.
 */
class FunnelAnalyticsTest extends TestCase
{
    use BuildsOnboarding, InteractsWithTenants, RefreshDatabase;

    public function test_ac_19_the_funnel_pages_share_no_measurement_id_by_default(): void
    {
        config(['services.google_analytics.measurement_id' => null]);

        $this->get(route('register'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('analytics.measurementId', null))
            ->assertDontSee('googletagmanager');
    }

    public function test_ac_19_the_funnel_pages_share_a_configured_measurement_id(): void
    {
        config(['services.google_analytics.measurement_id' => 'G-TEST123']);

        $this->get(route('login'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('analytics.measurementId', 'G-TEST123'));
    }

    public function test_analytics_stays_off_across_the_signed_in_seller_app(): void
    {
        config(['services.google_analytics.measurement_id' => 'G-TEST123']);
        $seller = $this->createTenant();

        // The funnel ends at onboarding; the dashboard is outside it, so the
        // analytics prop is not even shared there.
        $this->actingAsTenant($seller)->get(route('dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('analytics'));
    }

    public function test_ac_21_registration_flashes_the_sign_up_event(): void
    {
        $this->post(route('register'), ['name' => 'Agus', 'email' => 'agus@example.com', 'password' => 'rahasia123', 'terms' => true])
            ->assertRedirect(route('onboarding.organization'))
            ->assertSessionHas('analytics_event', 'sign_up');
    }

    public function test_ac_21_finishing_the_organization_step_flashes_onboarding_start(): void
    {
        $user = $this->signedUpUser();

        $this->actingAs($user)
            ->post(route('onboarding.organization'), $this->organizationInput())
            ->assertRedirect(route('onboarding.trip'))
            ->assertSessionHas('analytics_event', 'onboarding_start');
    }
}
