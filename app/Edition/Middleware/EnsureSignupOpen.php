<?php

namespace App\Edition\Middleware;

use App\Edition\InstallMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `signup-open` — "Daftar" on a single install closes once its seller exists
 * (F-018 A2); the platform keeps open self-serve sign-up (ADR-0033).
 */
class EnsureSignupOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(InstallMode::signupOpen(), 404);

        return $next($request);
    }
}
