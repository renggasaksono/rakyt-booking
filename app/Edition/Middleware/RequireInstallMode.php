<?php

namespace App\Edition\Middleware;

use App\Edition\InstallMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `install-mode:multi` — the route exists only on a multi-seller install
 * (F-018 A4). Elsewhere it answers the same 404 as an unknown URL, so a
 * single install does not reveal the admin area.
 */
class RequireInstallMode
{
    public function handle(Request $request, Closure $next, string $mode): Response
    {
        abort_unless(InstallMode::current() === $mode, 404);

        return $next($request);
    }
}
