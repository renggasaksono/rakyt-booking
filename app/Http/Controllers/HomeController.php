<?php

namespace App\Http\Controllers;

use App\Edition\InstallMode;
use Illuminate\Http\RedirectResponse;

/**
 * `/` in core (F-018 A3, A5). A single install sends visitors to its seller's
 * public page — or to sign-up on a fresh install, or to sign-in while the
 * seller has not created their organization yet. A multi-seller install
 * without a landing goes to sign-in. rakyt.id rebinds this controller to the
 * marketing landing (cloud package, ADR-0043), so it resolves no tenant data.
 */
class HomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        if (InstallMode::isMulti()) {
            return redirect()->route('login');
        }

        $organization = InstallMode::soleOrganization();

        if ($organization !== null) {
            return redirect()->route('public.seller', ['organization' => $organization->slug]);
        }

        return redirect()->route(InstallMode::hasSeller() ? 'login' : 'register');
    }
}
