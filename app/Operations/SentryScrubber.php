<?php

namespace App\Operations;

use App\Logging\RedactSensitiveData;
use Illuminate\Support\Facades\Context;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

/**
 * Keeps personal data out of the error tracker (F-009 B1, Data & rules
 * "Logging & PII"): no request bodies, cookies or headers beyond a safe few;
 * URLs, messages, exception values and breadcrumbs pass the log redaction
 * (A24: tokens, signatures, `cari`, booking-token paths, private media paths,
 * phone numbers); the user is reduced to their id; the request id is a tag so
 * an event can be matched to its log lines.
 */
final class SentryScrubber
{
    /** Request headers that carry no personal data. */
    private const SAFE_HEADERS = ['accept', 'content-type', 'user-agent', 'x-inertia', 'x-request-id', 'referer'];

    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        $redact = new RedactSensitiveData;

        $event->setRequest(self::request($event->getRequest(), $redact));

        if ($event->getMessage() !== null) {
            $event->setMessage($redact->text($event->getMessage()), array_map(
                fn ($param) => is_string($param) ? $redact->text($param) : $param,
                $event->getMessageParams(),
            ));
        }

        $event->setExceptions(array_map(function (ExceptionDataBag $exception) use ($redact) {
            $exception->setValue($redact->text($exception->getValue()));

            return $exception;
        }, $event->getExceptions()));

        $event->setBreadcrumb(array_map(fn (Breadcrumb $crumb) => new Breadcrumb(
            $crumb->getLevel(),
            $crumb->getType(),
            $crumb->getCategory(),
            $crumb->getMessage() === null ? null : $redact->text($crumb->getMessage()),
            $redact->data($crumb->getMetadata()),
            $crumb->getTimestamp(),
        ), $event->getBreadcrumbs()));

        $event->setExtra($redact->data($event->getExtra()));

        $user = $event->getUser();
        $event->setUser($user?->getId() === null ? null : UserDataBag::createFromUserIdentifier($user->getId()));

        $requestId = Context::get('request_id');
        if (is_string($requestId) && $requestId !== '') {
            $event->setTag('request_id', $requestId);
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private static function request(array $request, RedactSensitiveData $redact): array
    {
        unset($request['data'], $request['cookies'], $request['env']);

        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = $redact->text($request['url']);
        }

        if (isset($request['query_string']) && is_string($request['query_string'])) {
            // The log rules match `?key=value` pairs, so scrub it as a query.
            $request['query_string'] = ltrim($redact->text('?'.$request['query_string']), '?');
        }

        if (isset($request['headers']) && is_array($request['headers'])) {
            $headers = [];
            foreach ($request['headers'] as $name => $value) {
                $key = strtolower((string) $name);
                if (in_array($key, self::SAFE_HEADERS, true)) {
                    $headers[$key] = is_string($value) ? $redact->text($value) : $value;
                }
            }
            $request['headers'] = $headers;
        }

        return $request;
    }
}
