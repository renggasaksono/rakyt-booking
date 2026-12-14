<?php

namespace Tests\Feature\Tenancy;

use App\Models\AuditEvent;
use App\Models\Booking;
use App\Models\Trip;
use App\Models\TripDeparture;
use App\Models\TripPhoto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\BuildsBookings;
use Tests\Support\BuildsTrips;
use Tests\Support\InteractsWithTenants;
use Tests\Support\Tenant;
use Tests\TestCase;

/**
 * F-009 C1 (A2): every seller route that takes an id is swept — another
 * organization's owner gets a 404 for each, with nothing written. A new route
 * with a parameter fails this test until it is swept or classified below.
 */
class SellerRouteCrossTenantSweepTest extends TestCase
{
    use BuildsBookings, BuildsTrips, InteractsWithTenants, RefreshDatabase;

    /**
     * Routes with parameters that are not seller routes, and where their
     * cross-tenant or access coverage lives.
     */
    private const CLASSIFIED = [
        'admin.' => 'platform admin only — AdminAccessTest / F-010–F-015 access tests',
        'public.' => 'public pages by slug and customer token — F-002 / F-005 / F-006 A5 tests',
        'verification.verify' => 'signed email verification link — F-001 tests',
    ];

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Model> */
    private array $records;

    private Trip $intruderTrip;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = $this->createTenants();

        $trip = $this->bookableTrip($this->a);
        $departure = $this->departureFor($this->a, $trip, now()->addMonth()->toDateString());
        $photo = $this->asTenant($this->a, fn () => TripPhoto::create([
            'trip_id' => $trip->id, 'path' => 'org/a/trips/'.Str::random(8).'.jpg', 'position' => 1,
        ]));
        $booking = $this->bookingFor($this->a, $departure);

        $this->records = ['trip' => $trip, 'departure' => $departure, 'photo' => $photo, 'booking' => $booking];
        $this->intruderTrip = $this->tripFor($this->b);
    }

    /**
     * @return list<RoutingRoute>
     */
    private function parameterisedRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (RoutingRoute $route) => $route->parameterNames() !== [] && ! str_starts_with($route->uri(), '_'),
        ));
    }

    private function isSellerRoute(RoutingRoute $route): bool
    {
        return in_array('organization', $route->gatherMiddleware(), true);
    }

    public function test_ac_c1_every_parameterised_route_is_swept_or_classified(): void
    {
        $unclassified = [];

        foreach ($this->parameterisedRoutes() as $route) {
            if ($this->isSellerRoute($route)) {
                continue;
            }

            $name = (string) $route->getName();
            $covered = collect(array_keys(self::CLASSIFIED))
                ->contains(fn (string $key) => str_ends_with($key, '.') ? str_starts_with($name, $key) : $name === $key);

            if (! $covered) {
                $unclassified[] = $route->methods()[0].' '.$route->uri();
            }
        }

        $this->assertSame([], $unclassified, 'Classify these routes in SellerRouteCrossTenantSweepTest::CLASSIFIED, or make them seller routes.');
    }

    public function test_ac_c1_every_seller_route_404s_for_another_organization_and_writes_nothing(): void
    {
        $swept = 0;
        $before = $this->snapshot();

        foreach ($this->parameterisedRoutes() as $route) {
            if (! $this->isSellerRoute($route)) {
                continue;
            }

            foreach ($this->variants($route) as $parameters) {
                $method = $route->methods()[0];
                $uri = route($route->getName(), $parameters, false);

                $this->actingAsTenant($this->b)->json($method, $uri)
                    ->assertNotFound();

                $this->assertEquals($before, $this->snapshot(), "{$method} {$uri} changed organization A's data.");
                $swept++;
            }
        }

        // 20 seller routes on 2026-12-14, plus the "own parent, foreign child" variants.
        $this->assertGreaterThanOrEqual(20, $swept);
    }

    /**
     * A's ids everywhere; for nested routes also B's own trip with A's child
     * (scoped bindings must not resolve a child through a foreign parent).
     *
     * @return list<array<string, mixed>>
     */
    private function variants(RoutingRoute $route): array
    {
        $names = $route->parameterNames();

        $unknown = array_diff($names, array_keys($this->records));
        $this->assertSame([], array_values($unknown), "Seller route {$route->uri()} has a parameter the sweep does not know; add a record for it.");

        $foreign = collect($names)->mapWithKeys(fn (string $name) => [$name => $this->records[$name]->getRouteKey()])->all();
        $variants = [$foreign];

        if (in_array('trip', $names, true) && count($names) > 1) {
            $variants[] = ['trip' => $this->intruderTrip->getRouteKey()] + $foreign;
        }

        return $variants;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'trip' => Trip::acrossOrganizations()->whereKey($this->records['trip']->getKey())->first()?->getAttributes(),
            'departure' => TripDeparture::acrossOrganizations()->whereKey($this->records['departure']->getKey())->first()?->getAttributes(),
            'photo' => TripPhoto::acrossOrganizations()->whereKey($this->records['photo']->getKey())->first()?->getAttributes(),
            'booking' => Booking::acrossOrganizations()->whereKey($this->records['booking']->getKey())->first()?->getAttributes(),
            'audit_events' => AuditEvent::acrossOrganizations()->count(),
        ];
    }
}
