---
id: 0043
title: Open-core edition — AGPL core, private cloud package, single/multi install mode
status: accepted
date: 2026-12-13
deciders: [Rengga]
related: [F-018, F-017, ADR-0002, ADR-0004, ADR-0010, ADR-0011, ADR-0019, ADR-0033, ADR-0034]
---

# 0043. Open-core edition — AGPL core, private cloud package, single/multi install mode

## Context

Rakyt Booking is built as a hosted, multi-tenant SaaS (ADR-0004) with a proprietary licence. We want operators to be
able to download and self-host it, while we keep running rakyt.id (freemium SaaS) and selling the Enterprise Booking
Engine (`docs/roadmaps/year-1-commercial.md`).

Facts from the code (2026-12-13):

- A single-organization install already works: the tenant scope fails closed and is harmless with one organization.
  The gaps are product ones — `/daftar` is open to anyone, `/` is Rakyt marketing, the brand and the `rakyt.id` host
  are literals in `lang/id` and config.
- Only a little code exists purely to run rakyt.id as a business: the marketing landing (F-017) and the plan
  placeholder (`organizations.plan`, ADR-0010/0019). Billing does not exist yet.
- The admin area (F-010–F-015) is woven into the core boundaries (`not-platform-admin` on every seller route,
  suspension in `ResolveCurrentOrganization` / `ResolvePublicOrganization`).

## Decision

**One codebase, open core.** We will not maintain a separate SaaS fork.

1. **Core** — the whole booking product, including tenancy and the admin area, is the public, open-source app under
   **AGPL-3.0-only** (licence confirmed by Rengga, 2026-12-13). Contributors sign a **CLA** so we can also offer the core under a commercial licence (part of
   the Enterprise Booking Engine offer).
2. **Cloud package** — `rakyt/cloud` (namespace `Rakyt\Cloud`) holds what only matters to running rakyt.id as a
   business: the marketing landing (F-017), Rakyt's own legal copy, and later subscription billing, plan entitlements,
   branding removal on paid plans and enterprise add-ons. Until the public launch it lives in-repo at
   `packages/cloud` as a Composer path package; at launch it moves to a private repository and the SaaS deploy
   installs it.
3. **Core never references `Rakyt\Cloud`.** The package plugs in through Laravel's container and its own service
   provider: it rebinds core controllers (e.g. `HomeController`), adds Inertia pages under the `Cloud/` prefix
   (`resources/js/app.js` globs `packages/cloud/resources/js/pages`), adds translation paths, and merges its URL
   prefixes into `rakyt.reserved_slugs`. The core suite passes with the package absent; a guard test enforces it.
4. **Install mode** — `config('rakyt.mode')` (`RAKYT_MODE`):
   - `single`: one seller per install (the self-host default in `.env.example`). Sign-up is open only until the first
     seller account exists; `/` redirects to the seller's public page (or to sign-up on a fresh install); the admin
     area answers 404.
   - `multi`: today's platform behaviour (rakyt.id). The config default stays `multi` so existing deployments that do
     not set the variable keep their behaviour.
5. **Brand and host from config** — `rakyt.brand.name` (`RAKYT_BRAND_NAME`, default "Rakyt") is read by the
   `lang/id` files; `rakyt.public_host` falls back to `APP_URL`'s host instead of `rakyt.id`. rakyt.id sets
   `RAKYT_PUBLIC_HOST=rakyt.id` explicitly.
6. **Analytics stays in core**, off unless `GA_MEASUREMENT_ID` is set (ADR-0034); a self-hoster may use it too.
7. **Trademark** — the code is open, the "Rakyt" name and logo are not: a self-hosted install may say "Dibuat dengan
   Rakyt" but may not offer a service under the Rakyt name (`TRADEMARK.md` at launch).
8. **Entitlements** — when billing is built (ADR-0019 still defers limits), core defines an `Entitlements` contract
   whose default allows everything; the cloud package binds the plan-based implementation.
9. **Public launch** — after the Pilot-go gate and F-009 slice C: a new public repository with a fresh history (the
   current history holds commercial docs), `LICENSE`, `CONTRIBUTING.md` + CLA bot, `SECURITY.md`, `TRADEMARK.md`,
   versioned releases. Commercial docs move to the private repository.

## Consequences

- Good: one place for every fix, above all tenant-isolation and overbooking fixes; self-hosters get the SaaS's
  security work; AGPL stops a competitor from hosting a closed fork; the CLA keeps the commercial-licence revenue open.
- Good: the seams are cheap now (little SaaS-only code exists) and keep billing out of core when it arrives.
- Bad / costs: two CI jobs (core-only, with cloud); package code cannot rely on core internals staying put; every
  "Rakyt" string must stay config-driven; AGPL deters some commercial contributors.
- Follow-ups: replace the Rakyt monogram with a neutral mark for the open edition before launch; Docker image and
  `rakyt:install` (F-018 slice B); write `TRADEMARK.md`, CLA text and choose a CLA bot before launch.

## Alternatives considered

- **Two codebases (SaaS fork + open fork)** — every fix made twice; the forks drift within months and the open edition
  falls behind on security.
- **MPL-2.0** (e.g. Penpot) — file-level copyleft only, and hosting a modified copy as a service is not distribution,
  so a competitor could run a closed rakyt.id fork.
- **MIT core + proprietary `ee/` folders** (e.g. Onyx) — protects paid features, not the core; fits products sold
  as self-hosted enterprise seats, while Rakyt earns mostly from its own SaaS.
- **MIT / Apache-2.0** — best adoption, but anyone can host rakyt.id's product closed-source and the commercial licence
  has nothing to sell.
- **Source-available (FSL / BSL)** — stronger protection, but not OSI open source and it costs community trust.
- **One public repo with an `ee/` folder** — simpler, but billing and enterprise code would be public.
- **Moving the admin area to the cloud package** — it is the operator tool for any multi-seller install and is wired
  into many boundary tests; moving it gains nothing.
