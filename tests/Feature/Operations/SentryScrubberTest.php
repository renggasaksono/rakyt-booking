<?php

namespace Tests\Feature\Operations;

use App\Operations\SentryScrubber;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;
use Tests\TestCase;

/**
 * F-009 B1 (ADR-0044): what reaches the error tracker. The (ops) half —
 * an exception in production showing up and alerting — is checked on the
 * server and recorded in docs/operations/.
 */
class SentryScrubberTest extends TestCase
{
    public function test_ac_b1_the_privacy_settings_are_fixed(): void
    {
        $this->assertFalse(config('sentry.send_default_pii'));
        $this->assertFalse(config('sentry.breadcrumbs.logs'));
        $this->assertFalse(config('sentry.breadcrumbs.sql_bindings'));
        $this->assertSame([SentryScrubber::class, 'beforeSend'], config('sentry.before_send'));
        // Off unless a DSN is configured: tests, local dev and self-hosted installs send nothing.
        $this->assertNull(config('sentry.dsn'));
    }

    public function test_ac_b1_bodies_cookies_and_unsafe_headers_are_dropped(): void
    {
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://rakyt.id/kencana/pesanan/'.Str::random(32),
            'method' => 'POST',
            'query_string' => 'cari=081234567890&status=paid',
            'data' => ['name' => 'Budi Santoso', 'phone' => '081234567890'],
            'cookies' => ['rakyt_session' => Str::random(40)],
            'headers' => ['Cookie' => 'rakyt_session=abc', 'Authorization' => 'Bearer x', 'User-Agent' => 'Mozilla', 'X-Request-Id' => 'req-12345678'],
        ]);

        $request = SentryScrubber::beforeSend($event)->getRequest();

        $this->assertArrayNotHasKey('data', $request);
        $this->assertArrayNotHasKey('cookies', $request);
        $this->assertSame(['user-agent' => 'Mozilla', 'x-request-id' => 'req-12345678'], $request['headers']);
        $this->assertSame('https://rakyt.id/kencana/pesanan/[redacted]', $request['url']);
        // The search box carries customer names and phones (F-013 note).
        $this->assertSame('cari=[redacted]&status=paid', $request['query_string']);
    }

    public function test_ac_b1_messages_exceptions_and_breadcrumbs_lose_phone_numbers_and_tokens(): void
    {
        $token = Str::random(32);
        $event = Event::createEvent();
        $event->setMessage('Booking failed for 081234567890');
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException("No booking at /kencana/pesanan/{$token} for +6281234567890"))]);
        $event->setBreadcrumb([new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'http', 'GET /x?token=abc123', ['phone' => '081234567890', 'password' => 'rahasia'])]);
        $event->setExtra(['email' => 'budi@example.com']);

        $scrubbed = SentryScrubber::beforeSend($event);
        $all = json_encode([
            $scrubbed->getMessage(),
            $scrubbed->getExceptions()[0]->getValue(),
            $scrubbed->getBreadcrumbs()[0]->getMessage(),
            $scrubbed->getBreadcrumbs()[0]->getMetadata(),
            $scrubbed->getExtra(),
        ]);

        foreach (['081234567890', '6281234567890', $token, 'abc123', 'rahasia', 'budi@example.com'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_ac_b1_the_user_is_only_an_id_and_the_request_id_is_a_tag(): void
    {
        Context::add('request_id', 'req-abcdef12');
        $event = Event::createEvent();
        $user = UserDataBag::createFromUserIdentifier(42);
        $user->setEmail('budi@example.com');
        $user->setIpAddress('10.0.0.1');
        $event->setUser($user);

        $scrubbed = SentryScrubber::beforeSend($event);

        $this->assertSame(42, $scrubbed->getUser()->getId());
        $this->assertNull($scrubbed->getUser()->getEmail());
        $this->assertNull($scrubbed->getUser()->getIpAddress());
        $this->assertSame('req-abcdef12', $scrubbed->getTags()['request_id']);
    }
}
