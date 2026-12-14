---
id: F-018
title: Self-hosted edition (open core)
status: parked
priority: P0
roadmap: open-core-prep
mockups: []
decisions: ["0043"]
updated: 2026-12-14
---

# F-018 · Self-hosted edition (open core)

## Problem

Operators who want to run the booking engine on their own server cannot: the app assumes it *is* rakyt.id (open
sign-up for anyone, Rakyt marketing at `/`, `rakyt.id` and "Rakyt" hard-coded). We want a downloadable,
self-hostable edition without forking the SaaS (ADR-0043).

## Scope

**In:**
- **Slice A — seams in core:** install mode (`single` / `multi`); brand name and public host from config; the
  marketing landing moved into the in-repo cloud package `packages/cloud` (`rakyt/cloud`); extension points the
  package uses (controller rebinding, `Cloud/` Inertia pages, translation path, reserved slugs); guard tests; a
  core-only CI job.
- **Slice B — self-host packaging:** `php artisan rakyt:install`; `Dockerfile` + `docker-compose.yml` (app,
  PostgreSQL 17, queue worker, scheduler); `docs/self-hosting.md`.
- **Slice C — public launch** (after Pilot-go and F-009 slice C): private `rakyt-cloud` repository, public repository
  with fresh history, `LICENSE` (AGPL-3.0), CLA, `SECURITY.md`, `TRADEMARK.md`, `CONTRIBUTING.md`, first release.

**Out (explicitly):** checking the PostgreSQL server version in `rakyt:install` (the scope guard forbids raw queries
in `app/`; docs and CI pin 17), billing and plan entitlements (ADR-0019 still defers them; the contract arrives with billing),
a plugin system, white-label theming, a web-based installer, one-click hosting templates, non-PostgreSQL databases.

## User stories

- As a self-hosting operator, I want one command to set up my install so that I can publish my first trip without
  touching the database.
- As a self-hosting operator, I want my install to be mine alone so that strangers cannot sign up on it.
- As the rakyt.id owner, I want the SaaS to keep working unchanged so that the open edition costs no regressions.

## Acceptance criteria

### Slice A — seams

- [x] **A1** `config('rakyt.mode')` reads `RAKYT_MODE` (`single` | `multi`, default `multi`); an unknown value fails
  loudly. `.env.example` (development, rakyt.id) ships `RAKYT_MODE=multi`; `.env.selfhost.example` ships
  `RAKYT_MODE=single`.
- [x] **A2** Single mode: sign-up (`GET`/`POST /daftar`) works only until the first seller account exists, then answers
  404; the platform admin does not count as a seller.
- [x] **A3** Single mode: `/` redirects to the seller's public page once its organization exists, to `/daftar` on a
  fresh install, and to `/masuk` while the only seller has not finished creating their organization.
- [x] **A4** Single mode: every `/admin` route answers 404 (the admin area is the multi-seller operator tool).
- [x] **A5** Multi mode without the cloud package: `/` redirects to `/masuk`; sign-up and `/admin` behave as before.
- [x] **A6** `rakyt.brand.name` (`RAKYT_BRAND_NAME`, default "Rakyt") is the brand in every `lang/id` string; no
  `lang/id` file outside the cloud package contains a literal "Rakyt" or `rakyt.id`.
- [x] **A7** `rakyt.public_host` defaults to the host of `APP_URL` (not `rakyt.id`); the onboarding slug prefix
  follows it.
- [x] **A8** The marketing landing (F-017: controller, `Home` page, marketing components, `lang/id/landing.php`, its
  tests) lives in `packages/cloud`; with the package installed `/` is the landing exactly as before.
- [x] **A9** Nothing in core (`app/`, `bootstrap/`, `config/`, `routes/`, `lang/`, `resources/`, `database/`)
  references `Rakyt\Cloud` or `packages/cloud`, except the Inertia page glob in `resources/js/app.js` and the
  Vitest/ESLint include globs; a guard test enforces it.
- [x] **A10** CI runs the PHP and JS suites twice: with the cloud package and with it removed (core-only).
- [x] **A11** Single mode: the sign-in page shows "Belum punya akun? Daftar" only while sign-up is open (A2); once the
  seller exists it is hidden instead of linking to a 404. Multi mode always shows it.

### Slice B — packaging

- [x] **B1** `php artisan rakyt:install` checks that the database is PostgreSQL and the required PHP extensions are
  loaded, runs migrations, asks for the seller's name, email and password, and creates the seller account (email
  verified, terms accepted). The seller then signs in and finishes the guided onboarding (F-001) in the browser, which
  creates the organization and booking link, so no onboarding rule is forked. Warns when `RAKYT_MODE` is not `single`.
- [x] **B2** `rakyt:install` refuses once a seller account exists and changes nothing.
- [x] **B3** Scripted installs: `--name`, `--email`, and the password from `RAKYT_INSTALL_PASSWORD` (never an option,
  so it stays out of shell history); invalid input creates nobody.
- [x] **B4** `docker compose up` starts app, PostgreSQL 17, queue worker and scheduler; a fresh install reaches a
  published trip and a booking whose hold the scheduler releases (manual smoke, recorded here).
- [x] **B5** `docs/self-hosting.md` covers requirements, Docker quick start, VPS install, mail, storage, backups,
  upgrades and why the scheduler is mandatory.

### Slice C — launch

- [x] **C1** ADR-0043 accepted; licence and CLA choices confirmed. *(2026-12-14, Rengga: AGPL-3.0-only + CLA; the CLA text and bot are still open below.)*
- [ ] **C2** `packages/cloud` moved to a private repository; the SaaS deploy installs it; commercial docs moved with it.
- [ ] **C3** Public repository with fresh history, gitleaks-clean, `LICENSE`, `CONTRIBUTING.md`, CLA bot,
  `SECURITY.md`, `TRADEMARK.md`, `CODE_OF_CONDUCT.md`; the Rakyt monogram replaced by a neutral mark in core.
- [ ] **C4** `v0.1.0` tagged with `CHANGELOG.md`.

## Data & rules

- No schema change. Single mode counts sellers as `users` with `is_platform_admin = false`.
- Mode is read per request (`App\Edition\InstallMode`), so tests switch it with `config()`; routes are always
  registered and the `install-mode:multi` middleware answers 404 in single mode.
- rakyt.id must set `RAKYT_MODE=multi` (or leave it unset) and `RAKYT_PUBLIC_HOST=rakyt.id` before deploying this.
- The cloud package may rebind core controllers and add routes, pages, translations and reserved slugs; it must not
  touch tenancy, policies or seat logic.

Tests: `tests/Feature/Edition/InstallModeTest.php` (A1–A5, A11), `OpenCoreBoundaryTest.php` (A6, A7, A9),
`InstallCommandTest.php` (B1–B3), `tests/Feature/Analytics/FunnelAnalyticsTest.php` (core funnel analytics),
`packages/cloud/tests/Feature/Landing/LandingPageTest.php` (A8); CI matrix `cloud` / `core` (A10).

## Open questions

- [x] Licence: **AGPL-3.0-only** — decided 2026-12-13 (Rengga), over MIT, MPL-2.0, FSL and an MIT core + `ee/` split
- [ ] CLA text and bot (needed to keep the commercial-licence option) — Rengga, before slice C
- [ ] Neutral logo for the open edition — Rengga, before slice C

## Changelog

- 2026-12-13 — created; slice A built (install mode, brand/host config, landing moved to `packages/cloud`, guard
  tests, core-only CI job); slice B `rakyt:install`, Docker files and `docs/self-hosting.md` built, B4 manual smoke
  pending. ADR-0043 proposed.
- 2026-12-13 — Licence decided: AGPL-3.0-only for core (Rengga). CLA still to confirm before slice C.
- 2026-12-13 — B4 smoke-tested on Docker Desktop 29 (arm64) following `docs/self-hosting.md` with
  `SESSION_SECURE_COOKIE=false` and `MAIL_MAILER=log`: image builds, app migrates on start, `rakyt:install` (scripted)
  creates the seller, `/` → `/masuk`, sign-in → onboarding → published trip with photo, `/` → the seller's page,
  `/daftar` and `/admin` 404, a customer booking holds 2 seats, the queue container writes the `w400`/`w800`
  variants, and the scheduler cancels the booking (`hold_expired`) and returns the seats once its hold is past.
  Fixed on the way: Composer stage skips the extension check (the runtime has them), one-off `docker compose run app`
  no longer migrates, queue/scheduler drop the image's web healthcheck, and the image leaves out `packages/cloud`
  (it served the rakyt.id landing at `/`). Not covered: real SMTP, HTTPS behind a proxy, `arm64`-only (no amd64 run).
- 2026-12-13 — A11 added and built: the sign-in page hides the "Daftar" link once a single install's sign-up is closed
  (found in the B4 Docker smoke test).
- 2026-12-14 — **Parked** (development hold until the Pilot-go gate, Rengga). Slices A and B are merged and stay in core; slice C (C1–C4: private cloud repository, public repository, licence, `v0.1.0`), the CLA and the neutral logo wait. Core-only CI (`core` job) keeps running so the split does not rot.
- 2026-12-14 — ADR-0043 accepted (Rengga): C1 ticked. Slice C stays parked by the development hold.
