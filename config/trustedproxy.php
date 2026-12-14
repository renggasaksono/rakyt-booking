<?php

/*
| Trusted proxies (F-009 C2, R8). When a load balancer, CDN or reverse proxy
| sits in front of PHP, list its addresses (comma-separated, CIDR allowed) or
| `*` to trust the immediate caller, so `$request->ip()` — and with it every
| rate limit — sees the real client instead of the proxy. Leave it empty only
| when PHP receives client connections directly. `php artisan
| rakyt:production-check` reports it.
*/

return [
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
