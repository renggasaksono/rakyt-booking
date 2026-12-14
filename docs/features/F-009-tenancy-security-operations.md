---
id: F-009
title: Tenancy, security & operations baseline
status: in-progress
priority: P0
roadmap: mvp-weeks-2-6
mockups: []
decisions: ["0002", "0003", "0004", "0006", "0007", "0012", "0013", "0014", "0015", "0016", "0017", "0018", "0020", "0021", "0044", "0045"]
updated: 2026-12-14
---

# F-009 · Tenancy, security & operations baseline

## Problem

Cross-seller data exposure or overbooking would end trust in the product; blueprint §4 and §9 treat both as
launch-blocking. A small team with a low ops budget also needs to know, without watching dashboards, when the app,
the scheduler or the backups stop working, and must be able to restore data after a mistake or outage.
The Pilot-go gate (end of week 4) requires "no known overbooking or cross-tenant leaks; backup restore tested".

## Scope

F-009 is cross-cutting. It ships the **primitives and guardrails** that every other feature uses, then the
**operations** needed before real customers arrive. It is delivered in three slices:

| Slice | When | Delivers |
|---|---|---|
| **A — Tenancy & app security primitives** | Week 2, before any other seller-owned model | Org scoping, policies pattern, cross-tenant test harness, schema guard, audit events, rate limiting, private media, security headers, error pages, secrets hygiene, structured logs |
| **B — Operations before pilot** | By end of week 4 (Pilot-go gate) | Error tracking, uptime checks, scheduler/queue heartbeat, daily backups + rehearsed restore, account-recovery runbook |
| **C — Hardening** | Week 6 | Cross-tenant coverage audit across all P0 resources, second restore rehearsal, security checklist pass |

**In:**
- Organization scoping for every seller-owned record (ADR-0004): `organization_id` column, global scope, auto-fill, immutable after create.
- Server-side authorization via Laravel policies; current organization resolved from the authenticated membership, never from request input.
- Reusable cross-tenant test harness + a schema/model guard test that fails when a new table or model is not tenant-scoped.
- `audit_events` table, writer service and the P0 list of audited actions (see Data & rules).
- Rate limiting for public and auth endpoints (defaults below).
- Media storage: organization-prefixed paths; public disk for published trip photos; private disk for payment evidence served only after an authorization check.
- Security baseline: HTTPS only, secure cookies, CSRF (framework default), security headers, dependency audit in CI, secret scanning in CI.
- Structured logs with request ID and tenant context, with PII redaction.
- Error tracking, uptime checks, scheduler and queue heartbeats with alerting.
- Daily automated DB backups to off-host storage, a written restore runbook, and a rehearsed restore.
- Account recovery (ADR-0018): session revocation, the 24-hour block on changing payment instructions, audit, and a staff-assisted recovery runbook for sellers who lost access to their email. The self-serve password-reset screens are part of F-001 (ADR-0012); F-009 sets the security rules they must meet.
- Bahasa Indonesia error pages (404, 419, 429, 500, 503), phone-width first.
- `.env.example` complete; no secrets in git.

**Out (explicitly):**
- The platform admin panel itself — specced in F-010–F-015 ([ADR-0011](../decisions/0011-platform-admin-access.md), proposed). F-009 only provides the hooks it needs (A8, A8a, `platform_admin` audit actor). An in-app system-health view is P1; until then the admin uses the hosting, log and error-tracking tools chosen here (ADR-0016).
- Seller-visible audit log / activity history UI (data is captured now; UI later if pilots ask).
- Staff accounts and roles beyond `owner` (P1). The policy layer must not assume roles exist beyond owner.
- Organization switching for users with several organizations (P1+; see Data & rules).
- Self-serve account or organization deletion, data export, formal PDP-law compliance programme (see Q9).
- SSO, 2FA, WhatsApp sign-in codes (ADR-0009 rejected), WAF, DDoS protection beyond the host/CDN defaults.
- Microservices, Kubernetes, log aggregation stacks, APM/tracing (ADR-0002 "not now").

## User stories

- As a seller, I want certainty that no other operator can see or change my trips, bookings, customers or payment proofs, so that I can trust Rakyt with my business.
- As a customer, I want my name, phone number and transfer proof to be visible only to the operator I booked with, so that my data is not exposed.
- As a seller who lost access to my sign-in, I want a clear way to get my account back without a stranger being able to take it over, so that I don't lose my bookings or have my bank details changed.
- As the Rakyt operator (founder), I want to be alerted when the app, the scheduler or the backups fail, and to be able to restore yesterday's data, so that a fault doesn't silently become overbooking or data loss.
- As a builder, I want tenancy and audit primitives that make the safe path the default, so that a forgotten scope is caught by tests, not by a seller.

## Acceptance criteria

Tags: **(auto)** = automated test in CI · **(ops)** = verified by a rehearsal or check, with evidence (date, who, result) recorded in `docs/operations/`.

### Slice A — Tenancy primitives

- [x] **A1 (auto)** Given a model uses the organization-scoping trait, when Org A's owner queries it (index, show, count, search), then only rows with Org A's `organization_id` are returned; a seller with zero records sees an empty result, never another org's rows.
- [x] **A2 (auto)** Given Org A's owner is signed in, when they request show/update/delete/custom actions for a record belonging to Org B by ID in the URL, then the response is **404** and the record is unchanged in the database.
- [x] **A3 (auto)** Given Org A's owner submits a form whose payload references an Org B record (e.g. `departure_id`, `trip_id`, `booking_id`), when the request is processed, then it fails validation (422) and nothing is written.
- [x] **A4 (auto)** Given a seller-owned record is created through the app, when `organization_id` is omitted, then it is filled from the current organization; when a request tries to set or change `organization_id` (mass assignment or update), then the value is ignored or rejected and the stored value is unchanged.
- [x] **A5 (auto)** Given a public (unauthenticated) request for `rakyt.id/<slug-of-A>/…` that names a trip, departure or booking ID belonging to Org B, or an unpublished/draft trip of Org A, then the response is 404.
  *Covered by F-002* (`PublicTenancyTest`): B's trip by slug, public id or id, B's departure id, and A's draft under A's
  slug are 404; the organization comes from the slug (ADR-0021, ADR-0025). Booking URLs come with F-005, which adds its
  own A5 case.
- [x] **A6 (auto) Schema guard:** Given the full migration set, when the guard test runs, then every table has a non-null, indexed, foreign-keyed `organization_id`, except tables on an explicit allowlist in the test (e.g. `users`, `organizations`, `sessions`, `jobs`, `failed_jobs`, `cache`, `migrations`, `password_reset_tokens`, framework tables). Adding a table without either is a failing test.
- [x] **A7 (auto) Model guard:** every Eloquent model whose table has `organization_id` uses the scoping trait and has a registered policy; otherwise the test fails.
- [x] **A8 (auto)** Given a queued job or scheduled command acts on seller data, when it runs without a signed-in user, then it either (a) receives an explicit `organization_id` and scopes to it, or (b) is on a reviewed allowlist of system jobs that deliberately query across organizations (hold expiry, deadline closing) and only touches the columns it needs. A test asserts the allowlist is exactly what is expected.
- [x] **A8a (auto)** Given the admin panel (F-010–F-015, ADR-0011), then cross-organization reads happen only in admin-module query classes behind the `platform-admin` gate; seller-facing scopes and policies are unchanged, and every seller cross-tenant test stays green with the admin module installed.
  *Done (re-checked in C1, 2026-12-14):* cross-organization reads live only in `app/Admin/Queries` behind the `platform-admin` gate (F-010–F-015); the bypass guard enforces it.
- [x] **A9 (auto) Harness:** a reusable cross-tenant test helper exists (two orgs, two owners, factories) that a feature test can call with a resource name and its routes to assert A2/A3. F-001, F-003, F-004, F-005, F-006, F-007 each use it for their resources.
  *Done (C1):* `InteractsWithTenants` is used by F-001, F-003–F-007 and the admin features (78 test files), plus the route sweep.

### Slice A — Audit events

- [x] **A10 (auto)** Given any action in the "Audited actions" table below, when it succeeds, then exactly one `audit_events` row is written **in the same DB transaction** as the change, with `organization_id`, actor (type + id), action, subject (type + id), `before` and `after` values of the changed fields, and `created_at` (UTC). If the change rolls back, no audit row exists. *Writer built and tested (`AuditLog`); ticks when each action's owning feature has its audit test — re-checked in C1.*
  *Done (C1, 2026-12-14):* every P0 action in the table below is recorded in its change's transaction and asserted by a test; three listed actions have no P0 trigger (marked there).
- [x] **A11 (auto)** Given a system process changes data (hold expiry, deadline auto-close), then the audit row has actor type `system` and names the job. *`Actor::system()` built and tested; ticks with the hold-expiry (F-005) and auto-close (F-003) jobs.* Done 2026-10-18 with the F-003 auto-close command (`departures:close-past-deadline`, allowlisted); F-005's hold expiry does the same (`bookings:release-expired-holds`, allowlisted, 2026-10-19).
- [x] **A12 (auto)** Given an existing audit event, when application code attempts to update or delete it, then the attempt throws; deleting the audited subject does not delete its audit events.
- [x] **A13 (auto)** Audit events are tenant-scoped like any other seller-owned record: Org A cannot read Org B's events (covered by A6/A7/A9).

### Slice A — Abuse protection & app security

- [x] **A14 (auto)** Given the rate-limit defaults in Data & rules, when a client exceeds a limit, then: an Inertia form submit is sent back to the form with "Terlalu banyak percobaan. Coba lagi dalam {n} menit." as a `rate_limit` validation error and the typed input kept (passwords never flashed); a JSON request gets **429** with that message; any other request gets the Bahasa 429 page. *(Reworded 2026-10-17, approved by Rengga: a bare 429 would make Inertia replace the form with an error modal and lose the input.)*
- [x] **A14b (auto)** Given a seller form hits a limit, then the form shows the `rate_limit` message and keeps what was typed. Owned by the first form that uses a limiter (F-001 sign-in). *Done with F-001 (2026-10-18): `LoginTest`, `RegistrationTest`, `PasswordResetTest`.*
- [x] **A15 (auto)** Customer limits keyed on phone number use the normalised E.164 number, so `0812…`, `+62812…` and `62812…` share one bucket. Seller sign-in and password-reset limits are keyed on the email (lower-cased, trimmed) and on IP, so `Budi@Mail.com` and ` budi@mail.com` share one bucket.
- [x] **A15a (auto)** Given a password-reset request for an email that has no account, then the response and its timing match a request for a real account ("Jika email terdaftar, link reset sudah dikirim."), so sign-up emails cannot be enumerated. *Done with F-001 (2026-10-18): every request goes through the broker's timebox; `PasswordResetTest`.*
- [x] **A16 (auto)** Responses carry: `Strict-Transport-Security` (every HTTPS response, so staging too), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` (customer booking/payment pages: `no-referrer`), and `frame-ancestors 'none'` (CSP) or `X-Frame-Options: DENY`. Session cookies are `Secure`, `HttpOnly`, `SameSite=Lax`.
- [x] **A17 (auto)** Given an expired CSRF token / session (419), a missing page (404), a rate limit (429), a server error (500) or maintenance (503), then the user sees a Bahasa Indonesia page that fits a 360 px wide screen without horizontal scroll, uses ink-outline buttons only (no gold CTA — nothing moves a booking forward), and never shows a stack trace.
- [x] **A18a (auto)** CI runs the full test suite against **PostgreSQL** (ADR-0013), the same major version as production — never SQLite — so row locks, `CHECK` constraints and concurrency tests behave as they do in production.
- [x] **A18b (auto)** Database `CHECK` constraints back up the application rules F-009 owns: `audit_events.actor_type IN ('user','customer','system','rakyt_staff','platform_admin')`, and `organization_members.role IN ('owner')` (widened when roles arrive in P1). A test inserts a bad value directly and expects the database to reject it. The capacity constraints owned by F-003/F-005 are listed under Data & rules.
- [x] **A18 (auto)** CI runs `composer audit` and `npm audit --audit-level=high` and a secret scanner (e.g. gitleaks) on every PR; a high-severity finding or a detected secret fails the build.

### Slice A — Media

Media rules follow ADR-0015 (accepted); if it changes limits or formats, ADR-0015 wins over the numbers below.

- [x] **A19 (auto)** Uploaded files are stored under `org/{organization public_id}/…` (ADR-0015) with random (UUID) file names; the original file name is never used as the path.
- [x] **A20 (auto)** Payment evidence is stored on a private disk. Given Org A's owner, when they open evidence for their own booking, then it is served (stream or temporary signed URL, TTL ≤ 5 min) after a policy check; given Org B's owner or an anonymous user with the storage path or an expired URL, then they get 403/404.
  *Done in F-006 (AC-27…AC-31).*
- [x] **A21 (auto)** Given a customer, when they open their own evidence via their booking access token (ADR-0017), then it is served; with another booking's token, it is not.
  *Done in F-006 (AC-27…AC-31).*
- [x] **A22 (auto)** Uploads are validated server-side by detected MIME type (not extension) and size (evidence: JPEG/PNG/WebP/HEIC ≤ 5 MB per F-006); public trip photos are re-encoded so EXIF metadata (incl. GPS) is stripped.

### Slice A — Secrets & logs

- [x] **A23 (auto)** `.env.example` lists every env variable the app reads (test compares `env()` keys used in `config/` against `.env.example`), with placeholder values only. `.env` is git-ignored.
- [x] **A24 (auto)** Logs are structured (JSON) and every entry from a web request carries `request_id`, `user_id` and `organization_id` when known. A test asserts that passwords, password-reset tokens, session and booking access tokens and signed URLs are never logged, and phone numbers are masked (e.g. `+62812****789`).

### Slice B — Operations before pilot (end of week 4)

Operations follow ADR-0016.

- [ ] **B1 (ops)** An unhandled exception in production appears in the error tracker within 5 minutes with environment, release and request ID, with PII scrubbing on (no request bodies, cookies or phone numbers), and triggers an alert to the configured channel (Q4).
  *Code built 2026-12-13 (ADR-0044):* Sentry SDK, off without `SENTRY_LARAVEL_DSN`; fixed privacy settings and `App\Operations\SentryScrubber` (bodies, cookies, unsafe headers dropped; URLs, `cari`, messages, exceptions, breadcrumbs redacted; `request_id` tag) — `SentryScrubberTest`. Ticks after the production check in [setup-checklist.md §1](../operations/setup-checklist.md).
- [ ] **B2 (ops)** An external uptime monitor checks the health endpoint and one public seller page every ≤ 5 minutes; two consecutive failures trigger an alert. Verified by taking the app down on staging.
  *Ops:* [setup-checklist.md §2](../operations/setup-checklist.md).
- [ ] **B3 (auto + ops) Scheduler heartbeat:** the scheduler writes a heartbeat every minute; the health endpoint returns 503 when the heartbeat is older than 5 minutes. Given the scheduler is stopped, then an alert fires within 10 minutes (verified once on staging). Same for the queue worker if any P0 feature uses queued jobs.
  *Auto half built 2026-12-13:* scheduler heartbeat every minute, queue heartbeat via `QueueHeartbeat`, `/up` → 503 after 5 minutes — `HealthEndpointTest`. Ticks after the staging check in [setup-checklist.md §2](../operations/setup-checklist.md).
- [x] **B4 (auto)** Scheduled tasks that release holds or close departures run with "one server" and "without overlapping" protection and are idempotent: running the same task twice, or two instances at once, produces the same end state and one audit event per change.
  *Covered 2026-12-13:* both jobs are scheduled `onOneServer()` + `withoutOverlapping()` and idempotent with one audit event per change — `ReleaseExpiredHoldsTest::test_ac_24_*`, `DeadlineAndBookabilityTest::test_ac_37_*` (F-005, F-003).
- [x] **B5 (auto)** Booking correctness does not depend on the scheduler: with the scheduler stopped, a booking on a departure past its booking deadline is still rejected server-side (F-005 rule), and capacity is still enforced inside the booking transaction (ADR-0006).
  *Covered 2026-12-13:* `CreateBookingTest::test_ac_15_the_deadline_is_exact_to_the_second_without_the_scheduler` (rejected while the departure is still `open`), `test_ac_14_*` (capacity in the booking transaction), `test_ac_26_*` (expired holds released inline before counting seats).
- [ ] **B6 (ops)** The health endpoint reports only `ok` / `degraded` per check (DB, cache, scheduler, queue) — no versions, hostnames or error details.
  *Built 2026-12-13:* `/up` (`HealthController`, `HealthReport`); `HealthEndpointTest` asserts the exact body and that no version, host or detail leaks. Ticks after the production `curl` check.
- [ ] **B7 (ops) Backups:** a full, consistent DB backup runs daily (target 02:00 WIB) to S3-compatible storage at a **different provider or account** from the app server, encrypted at rest, with the retention set in Q3. A failed backup, or no successful backup for 26 hours, raises an alert.
  *Code built 2026-12-13 (ADR-0044):* `spatie/laravel-backup`, DB only, `backups` S3 disk, archive encryption, 14 daily + 8 weekly, 02:00 WIB, failure mail, `backup` health check after 26 h — `BackupScheduleTest`, `HealthEndpointTest`. A local backup → restore round trip was checked by hand 2026-12-13. Ticks after [setup-checklist.md §3](../operations/setup-checklist.md).
- [ ] **B8 (ops) Restore rehearsal:** following only the written runbook in `docs/operations/restore.md`, someone restores the latest backup into a fresh database, points a staging app at it, signs in as a test seller and opens a known booking and its payment evidence. Time taken and backup age are recorded. Done once before the Pilot-go gate and again in week 6.
  *Runbook written 2026-12-13:* [restore.md](../operations/restore.md); rehearsal log there.
- [ ] **B9 (ops)** Media bucket protection is in place per Q3 (versioning or a scheduled copy) and covered by the runbook.
  *Ops:* [setup-checklist.md §4](../operations/setup-checklist.md), restore steps in [restore.md § Media](../operations/restore.md#media).
- [ ] **B10 (ops) Staff-assisted recovery runbook** `docs/operations/account-recovery.md` exists for sellers who lost access to their email. It states the accepted proof of identity (Q5), who may perform recovery, and that recovery runs only through the artisan command in B11c.
  *Runbook written 2026-12-13:* [account-recovery.md](../operations/account-recovery.md) (Q5's three checks, founder only, command only). Ticks when Rengga confirms it.
- [x] **B11 (auto) Self-serve password reset (ADR-0012, ADR-0018):** Given a seller requests a reset, then a single-use reset link is emailed that expires within 60 minutes. Requesting a new link invalidates the old one, and a used or expired link shows "Link sudah tidak berlaku. Minta link baru." After a successful reset:
  *Covered:* `PasswordResetTest` (`test_ac_a8_*`, `test_ac_a9_*`, F-001) and `PaymentInstructionBlockTest::test_ac_25_*`/`test_ac_26_*` (F-006).
  - (a) every other session of that user is revoked; the session that completed the reset stays signed in;
  - (b) changes to payment instructions are blocked for 24 hours. The server rejects them and the UI shows "Demi keamanan, rekening baru bisa diubah {tanggal, jam}.";
  - (c) an `auth.password_reset` audit event is written.
- [x] **B11b (auto)** Given a signed-in seller changes their password, then other sessions are revoked and `auth.password_changed` is audited. The 24-hour payment-instruction block applies only to resets and email changes, not to a normal password change by a signed-in seller who knows the current password.
  *Covered:* `AccountSettingsTest` (`test_ac_a12_*`, F-001) and `PaymentInstructionBlockTest::test_ac_26_an_ordinary_password_change_does_not_lock`.
- [x] **B11c (auto) Staff-assisted recovery:** Given Rakyt staff run the recovery artisan command (never ad-hoc SQL) to set a new verified email for the account, then all sessions are revoked, a reset link goes to the new email, payment-instruction changes are blocked for 24 hours, and `auth.account_recovered` is audited with actor `rakyt_staff:<name>`.
  *Built 2026-12-13:* `php artisan account:recover <email> <new-email> --staff=<name>` (`App\Security\Console\RecoverAccountCommand`), covered by `StaffAccountRecoveryTest`.
- [x] **B12 (auto) Email change:** Given a signed-in seller changes their sign-in email (current password required), then the change takes effect at once and the new address must be verified again; the old address is told about the change, other sessions are revoked, `auth.email_changed` is audited with the old and new email, and payment-instruction changes are blocked for 24 hours. *(Reworded 2026-10-19 per F-001 Q15, decided by Rengga: at once instead of after verifying the new address. Built in F-001 A11 except the 24-hour block — F-001 Q16, a pre-pilot gate.)*
  *Covered:* `AccountSettingsTest` (`test_ac_a11_*`, F-001) and `PaymentInstructionBlockTest::test_ac_25_an_email_change_also_locks` (F-006, closes F-001 Q16).

*Note (2026-10-27, from F-013):* when setting up the web server (access logs) and the error tracker (B1), scrub the `cari` query parameter as well — seller and admin search terms carry customer names and phone numbers, and the app's own log redaction (A24) does not reach those logs.

### Slice C — Hardening (week 6)

- [x] **C1** A review lists every seller-owned resource and route shipped in P0 (at least: organizations profile, organization members, trips, trip media, departures, bookings, date requests, payment instructions, payment records, payment evidence, audit events) and confirms each has a policy and a passing cross-tenant test (A2/A3, plus A5 for public routes). Gaps are launch-blocking.
  *Done 2026-12-14.* `ModelGuardTest` (A7) proves every tenant model has a 404 policy; `SellerRouteCrossTenantSweepTest` requests **every** seller route that takes an id as another organization's owner (A's ids, and B's own trip with A's child for nested routes) and asserts 404 with nothing written — a new route with a parameter fails until it is swept or classified. Review:

  | Resource | Model · policy | Cross-tenant coverage |
  |---|---|---|
  | Organization profile | `Organization` · `OrganizationPolicy` | No id in any URL: always the session's organization (`CurrentOrganizationResolutionTest`, `ProfileTest`); public pages by slug (A5, F-002) |
  | Organization members | `OrganizationMember` · `OrganizationMemberPolicy` | No member routes in P0 (one owner); membership resolution `CurrentOrganizationResolutionTest`, scoping `OrganizationScopingTest` |
  | Trips | `Trip` · `TripPolicy` | Sweep (10 routes), `TripTenantIsolationTest`, A3 `UniqueInCurrentOrganizationTest` |
  | Trip media | `TripPhoto` · `TripPhotoPolicy` | Sweep (incl. a foreign photo under the intruder's own trip), `TripTenantIsolationTest`, `TripPhotoTest` |
  | Departures | `TripDeparture` · `TripDeparturePolicy` | Sweep (incl. a foreign departure under the intruder's own trip), `TripTenantIsolationTest`, `DepartureTest` |
  | Bookings | `Booking` · `BookingPolicy` | Sweep (6 routes), `DashboardTenancyTest`, `SellerPagesTest`; customer token pages `PaymentTenancyTest` (A5/A21) |
  | Date requests | — | Not a record in P0: F-004 is a WhatsApp handoff (no table) |
  | Payment instructions | `PaymentMethod` · `PaymentMethodPolicy` | No id in URLs (session organization); `PaymentMethodsTest`, `PaymentTenancyTest` |
  | Payment records & evidence | `PaymentRecord` · `PaymentRecordPolicy` | Sweep (evidence, confirm, reject), `PaymentTenancyTest` (every payment route, A20/A21) |
  | Audit events | `AuditEvent` · `AuditEventPolicy` (deny) | Sellers never read them (Q7); admin-only reads in `AuditEventQueries` (guard test) |

  No gaps found.
- [ ] **C2** Production config check passes: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS enforced, trusted proxies configured so rate limits see real client IPs.
  *Code built 2026-12-14:* `php artisan rakyt:production-check` fails on unsafe settings (env, debug, HTTPS URL and cookie, public host, sync queue, array cache/session, log mailer) and warns on server-dependent ones (trusted proxies, log level, Sentry, backups) — `ProductionCheckTest`. `TRUSTED_PROXIES` (`config/trustedproxy.php`) lets rate limits see real client IPs behind a proxy (R8). Ticks when the command passes on production ([setup-checklist.md §0](../operations/setup-checklist.md)).
- [ ] **C3** Second restore rehearsal (B8) done and recorded.
  *Ops:* rehearsal log in [restore.md](../operations/restore.md).

## Data & rules

### Tenancy model (ADR-0004)

- One database. Every seller-owned table has `organization_id` (FK, not null, indexed). Composite indexes start with `organization_id` where lists are filtered by org.
- **Current organization** is resolved server-side from the signed-in user's `organization_members` row. It is never taken from a route parameter, query string, body or header.
- P0 assumes **one membership per user** (F-001 creates owner + organization atomically). The schema allows many; if a user somehow has more than one, the app refuses to guess and shows an error rather than picking one. Organization switching is out of scope.
- Cross-tenant access returns **404, not 403**, so IDs of other sellers' records are not confirmed to exist.
- Route model binding for nested routes is scoped (child must belong to parent, parent must belong to current org).
- Validation `exists` rules on IDs are org-scoped.
- Cache keys and queued-job payloads that touch seller data include `organization_id`.
- System jobs that intentionally cross organizations (hold expiry, deadline auto-close) and the admin-module query classes (ADR-0011) are the **only** code allowed to remove the global scope; system jobs are listed in one allowlist (A8), admin queries are covered by A8a.
- No super-admin bypass through seller routes, scopes or memberships; the platform admin is not an organization member (ADR-0011). Production data fixes by Rakyt staff go through artisan commands that write audit events (actor `rakyt_staff:<name>`).
- **Customer access** (no account, ADR-0017): a customer reaches their booking/payment page through an **unguessable access token** (at least 128 random bits) in the URL, never through the human-readable booking reference alone. `RKB-CODE-MMDD-NNNN` can be guessed and would expose other customers' names and phone numbers. (Built in F-005/F-006.)

### Owner organization tables (built in slice A)

Slice A creates the minimal `organizations` (id, timestamps, plus whatever F-001 adds) and `organization_members` (`organization_id`, `user_id`, `role` = `owner`) tables, the scoping trait, the current-organization resolver and the test harness. F-001 adds profile fields and the sign-up flow on top. Agree this split with F-001 before building.

### `audit_events`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint / ulid | |
| `organization_id` | FK, not null | Tenant scope |
| `actor_type` | string + `CHECK` | `user`, `customer`, `system`, `rakyt_staff`, `platform_admin` (admin actions, F-015) |
| `actor_id` | nullable | User ID, booking ID for customer, job name for system, staff name |
| `action` | string | Dot-namespaced, e.g. `departure.capacity_changed` |
| `subject_type`, `subject_id` | string, id | No FK cascade — events outlive their subject |
| `before`, `after` | `jsonb` | Only the changed fields. Money as integer rupiah. Never store password hashes or tokens |
| `ip` | nullable string | For user/customer actions |
| `created_at` | timestamp (UTC) | No `updated_at`; append-only |

**Audited actions (P0):**

| Area | Actions |
|---|---|
| Bookings | `booking.created`, `booking.hold_expired` (system), `booking.cancelled` (seller, F-007). `booking.status_changed`: no P0 trigger — every status change has its own event (`payment.evidence_uploaded`, `payment.confirmed`, `payment.rejected`, `booking.cancelled`, `booking.hold_expired`) |
| Payments | `payment.evidence_uploaded`, `payment.confirmed` (was `payment.verified`, ADR-0031), `payment.rejected`. `payment_record.amount_changed`: no P0 trigger — the amount due is always the booking total (deposits P1, F-006 Q3) |
| Departures | `departure.created`, `departure.price_changed`, `departure.capacity_changed`, `departure.status_changed` (incl. auto-close by deadline, system), `departure.deleted` |
| Trips | `trip.base_price_changed`, `trip.published`, `trip.unpublished` |
| Payment instructions | `payment_instructions.changed` (bank / e-wallet / QRIS details, before/after) — high risk: a hijacked account could redirect customer payments |
| Organization | `organization.slug_changed`. `organization.member_added` / `member_removed`: no P0 trigger — one owner per organization, no member management yet |
| Auth | `auth.password_reset`, `auth.password_changed`, `auth.email_changed`, `auth.account_recovered` |

Retention: kept indefinitely in P0. Not shown in seller UI in P0 (Q7).

### Rate-limit defaults (config, tunable without deploy changes to code)

| Endpoint | Key | Default |
|---|---|---|
| Seller sign-in attempts (ADR-0012) | email + IP | 5 per minute, then lockout per Laravel default |
| Seller sign-in attempts | IP | 30 per 10 min |
| Password-reset link request | email | 3 per 15 min |
| Password-reset link request | IP | 20 per hour |
| Sign-up | IP | 10 per hour |
| Create booking / date request (public) | normalised phone | 5 per hour |
| Create booking / date request (public) | IP | 30 per 10 min |
| Upload payment evidence | booking token | 10 per hour |
| Slug availability check | IP | 60 per min |

Indonesian mobile carriers use carrier-grade NAT, so many customers share one IP. Per-IP limits are deliberately loose. The main key is the phone number or token for customers, and the email for sellers. All limits live in config.

### Time

- All timestamps are stored and compared in **UTC**; the scheduler runs in UTC.
- Display and deadline calculations (e.g. "H-3, 23.59") use the organization's time zone (ADR-0014, accepted). Field and default are owned by F-001/F-003.

### Logging & PII

- Customer and seller phone numbers, names and bank details are personal data. Never in logs, error-tracker payloads or URLs other than the token-bearing customer link.
- Log retention: 14 days on the host.

### Backups & restore

- DB: a consistent `pg_dump` daily; encrypted; stored off-host; retention per ADR-0016 / Q3.
- Media: per Q3. Payment evidence is the only media that cannot be re-uploaded by the seller easily.
- Runbook location: `docs/operations/restore.md` (created by the builder in slice B).

### Concurrency / overbooking (what F-009 provides)

- CI runs the test suite against **PostgreSQL** (ADR-0013), not SQLite, so row-lock and concurrency tests (ADR-0006, F-005 "two bookings for the last seat") mean something (A18a).
- **`CHECK` constraints as the last line of defence** (the app still validates first). F-009 owns the audit and membership constraints (A18b). The capacity constraints are owned by F-003/F-005 and are listed here so reviewers check them: `trip_departures.capacity >= 0`; if a seat counter column exists, `seats_taken BETWEEN 0 AND capacity`; `bookings.participants >= 1`; money columns (`base_price`, `price_override`, amounts due/paid) `>= 0`. If seats are counted from bookings instead of a counter, the row lock in ADR-0006 is the guard and no counter constraint applies.
- A test helper that runs two booking attempts on separate DB connections, used by F-005.
- Scheduler failure never causes overbooking: capacity is enforced in the booking transaction and deadlines are checked at booking time (B5). A stalled scheduler can only cause *under*-booking (holds not released), which the heartbeat alert (B3) catches.

### Edge cases

- Seller with no trips/bookings yet: every list is empty; no "fallback" query ever drops the scope.
- Seller tries another seller's ID in the URL, the payload, or a nested route (A2, A3, A5).
- Customer guesses another booking reference (token required — Data & rules).
- Two scheduler instances on two servers, or a slow run overlapping the next minute (B4).
- Backup taken during writes (consistent snapshot); restore of a DB with holds already past expiry — the next scheduler run releases them and audits as `system`.
- Session expires mid-form on a phone (419 page, A17); rate limit hit mid-form (A14 keeps input).
- Signed evidence URL forwarded in WhatsApp: expires within 5 minutes (A20).
- Referrer leakage of the customer token to `wa.me` or images: `no-referrer` on customer pages (A16).
- Account takeover through a password reset, an email change or staff recovery: other sessions are revoked, payment-instruction changes are blocked for 24 hours, and the event is audited (B11–B12, ADR-0018).
- Password reset requested for an email that isn't registered: same response as for a real account (A15a).
- Reset link opened twice, or after a newer link was sent: rejected (B11).

## Implementation status (slice A)

Built on `feat/F-009-tenancy-baseline` (mechanics in [ADR-0021](../decisions/0021-tenancy-enforcement-mechanics.md), layout in [ADR-0020](../decisions/0020-app-scaffold-and-tooling.md)).
Primitives are exercised by a test-only resource (`tests/Fixtures/Tenancy/ProbeNote`) until real seller resources exist.

| Piece | Where |
|---|---|
| Scope, trait, current organization, resolver middleware, job middleware, 404 base policy, org-scoped `exists` rule | `app/Tenancy/` |
| Cross-tenant harness (A9) | `tests/Support/InteractsWithTenants.php` — `createTenants()`, `asTenant()`, `assertCrossTenantNotFound()`, `assertCrossTenantPayloadRejected()` |
| Schema / model / bypass guards (A6–A8) | `tests/Feature/Tenancy/` |
| Audit writer and actions (A10–A13) | `app/Audit/`, `audit_events` migration (append-only trigger) |
| Rate limiters (`throttle:seller-login`, `password-reset`, `signup`, `public-booking`, `evidence-upload`, `slug-check`) | `app/Security/RateLimits.php`, values in `config/rakyt.php` |
| Headers, `no-referrer` route middleware, request id | `app/Security/Middleware/` |
| Error pages | `resources/views/errors/` |
| Media paths, upload rules, EXIF stripping, signed private URLs | `app/Media/` |
| JSON logs + redaction | `app/Logging/`, `json` channel in `config/logging.php` |
| CI (PostgreSQL 17, Pint, ESLint, build, audits, gitleaks) | `.github/workflows/ci.yml` |

**Still open in slice A:** none — A8a, A9, A10, A15a, A20, A21 closed with their features and re-checked in C1 (2026-12-14).

**Decisions taken while building:**

- **A19 path prefix** follows ADR-0015 (`org/{organization public_id}/…`); `organizations.public_id` (UUID) was added for it. Criterion reworded.
- **A14** reworded to redirect-with-error for Inertia forms, 429 for JSON and plain requests (approved 2026-10-17).
- **Two-connection concurrency helper** (Data & rules) moves to F-005, which owns the last-seat test and the tables it locks (noted in F-005).
- **Scope-bypass guard** covers Eloquent bypasses (`newModelQuery`, `newQueryWithoutScope(s)`, `toBase`, `getQuery`, `getConnection`, `resolveConnection`) and any database access outside Eloquent (`DB::` except transaction control, an aliased `DB` import, the container's `db` binding, `DatabaseManager`, injected connections) in `app/` and `routes/`; only the four tenancy mechanism files are exempt. It is a safety net, not a proof: review and C1 still check scoping.
- **Every log channel** redacts (`RedactLogs` tap). Eloquent models are logged as class + key only; collections item by item; name, email, bank and ID-number fields are withheld by key (`[pii]`); other objects are flattened and scrubbed; traces carry no argument values.
- **`audit_events`** also rejects `TRUNCATE` (statement-level trigger).
- **PDO errors** are logged as their first line only: PostgreSQL's `DETAIL` line echoes row values (password hashes, tokens, emails).
- **Key queries** (save, delete, refresh) on tenant models also match `organization_id`; `forceDelete()` and "remove all scopes" keep the organization scope.
- **Fields never flashed** to the session live in one list (`App\Security\SensitiveInput`), used by both the exception handler and the rate-limit redirect.
- **Non-numeric or out-of-range ids** (beyond bigint) are a 404 in URLs (trait route binding) and a 422 in payloads, never a PostgreSQL 500 (`App\Tenancy\IntegerKey`). Scoped child bindings on a non-tenant parent still need checking when the first one is added.

**Review follow-ups** (from the 2026-10-17 and 2026-10-18 reviews, the last an exhaustive pass over every builder and model write path; each is also noted in its owning spec):

- [x] **R1** Empty phone/email collapses everyone into one rate-limit bucket (`booking-phone:`); return `Limit::none()` for an empty key (the IP limit still applies) and fail loudly if `evidence-upload` has no `token` route parameter. — before F-005. *Done 2026-10-19 (F-005): an empty or unparseable phone adds no phone limit (only the IP limit); `evidence-upload` throws without a `{token}` parameter (`RateLimitTest`).*
- [x] **R2** The local `private` disk's `serve => true` also registers a signed `PUT /storage/{path}` upload route; before A20, stream evidence from an authorised controller (`serve => false`) or ban `temporaryUploadUrl()` with a guard test. — F-006. *Done in F-006 (AC-31).*
- [x] **R3** Cap pixel dimensions for public photos (`dimensions:max_width,max_height` or a `getimagesize` check) before GD decodes them. — F-001/F-003 photo upload. Done 2026-10-18, corrected after review B1: `UploadRules::tripPhoto()` reads the header and refuses > 8 000 px per side or more pixels than the memory budget allows (`App\Media\PhotoBudget`: 320 MB, 8 B/px, 96 MB headroom → 29 MP). Uploads and the variants job raise `memory_limit` to the budget. `PhotoMemoryBudgetTest` processes a cap-sized image under that limit (ADR-0022 §5).
- [x] **R4** `AuditLog` should throw when the subject's organization differs from the current one (the trait silently overrides it), and resolve a `User` subject through its membership so `auth.password_reset` works for a guest. — F-001 (reset flow). Done 2026-10-18 (`AuditSubjectOrganizationTest`); a user with no organization yet is not audited (F-001 Q17).
- [x] **R5** Query-builder writes: done 2026-10-18 via `TenantBuilder` — bulk inserts get the organization rule; upserts must include `organization_id` in the conflict target and never update it; `insertUsing`, `updateOrInsert`, `updateFrom` and `truncate` are refused; updates/increments cannot touch `organization_id`; `forceDelete()` and "remove all scopes" keep the organization scope. Covered by conflict-based cross-tenant tests.
- [x] **R6** `DatabaseSeeder` uses `WithoutModelEvents`, which disables the tenancy and audit hooks; drop it when seeders are written. *Done: `DatabaseSeeder` does not use `WithoutModelEvents` (its docblock says why).*
- [x] **R7** Inertia visits that hit 409/419/429 HTML pages show them in Inertia's error modal; add an Inertia-aware renderer with F-001. Done 2026-10-18: `App\Security\InertiaErrorResponse` renders an Inertia `Error` page with the status; an expired form (419) goes back with a notice (`InertiaErrorResponseTest`).
- [x] **R8** Rate limits use `$request->ip()`; configure trusted proxies with hosting (C2). *Done 2026-12-14 (C2):* `TRUSTED_PROXIES`; `ProductionCheckTest::test_r8_*`.
- [x] **R9** Laravel's `emergency` logger (used only when a configured log channel cannot be built) takes no taps, so it is not redacted. Accept, or wrap it, at slice C. *Done 2026-12-14:* `App\Logging\RedactingLogManager` (bound in `bootstrap/app.php`) redacts the emergency logger; `StructuredLoggingTest::test_r9_*`.
- [ ] **R10** `ExistsInCurrentOrganization` ignores soft deletes; add a `whereNull('deleted_at')` option when the first soft-deleting model arrives. *Guarded 2026-12-14: no model soft-deletes in P0; `ModelGuardTest::test_r10_*` fails when the first one does.*
- [x] **R11** Models built by hand or hydrated from unscoped queries saved, deleted and reloaded by bare id. Done 2026-10-18: key queries (`setKeysForSaveQuery` / `setKeysForSelectQuery`) also match `organization_id` (current organization, else the row's own).
- [x] **R12** `Relation::rawUpdate()` / `touch()` removed every scope. Done 2026-10-18: `withoutGlobalScopes()` without arguments keeps `OrganizationScope`.
- [x] **R13** Bypass guard patterns still missing: `withoutGlobalScopesExcept(`, `newQueryForRestoration(`, `fromQuery(`, `->getBaseQuery(`, `->rawUpdate(`, `getConnectionResolver(`, `app()->get('db')` / `$this->app->get('db')`, `Schema::getConnection(` / `Schema::connection(`, `->getReadPdo(`, `new PDO(`, `Capsule\Manager`, `DB ::`; flag `forceDelete(` and `hydrate(` for review. — F-009, slice C at the latest. *Done 2026-12-14:* every pattern added with a self-test; `forceDelete()` is not flagged because R11 scopes it and `TenantBuilder` is a mechanism file.
- [x] **R14** Bare `exists:`, `Rule::exists` and `Rule::unique` are not org-scoped (A3 risk, existence oracle). Add `UniqueInCurrentOrganization` (first use: trip slug) and flag the bare rules in the guard. — F-003. Done 2026-10-18: the rule queries through the model (scoped, fails closed); the guard test fails on bare `exists:`/`unique:`/`Rule::exists`/`Rule::unique`.
- [x] **R15** A `withTrashed()` route with a non-numeric id is a 500; override `resolveSoftDeletableRouteBinding` with the `IntegerKey` check. — first soft-deleting model (F-003/F-005). Done 2026-10-18 in `BelongsToOrganization` (`App\Tenancy\RouteKey`), tested on the probe model.
- [x] **R16** A `scopeBindings()` child route with a non-numeric id is a 500; override `resolveChildRouteBinding` with the `IntegerKey` check. — F-003 nested routes. Done 2026-10-18 (also the soft-deletable child variant); non-integer keys must be short, valid UTF-8 without NUL bytes.
- [x] **R17** `SerializesModels` restores relations without an organization context, so they come back empty (silent data loss, not a leak). Pass ids, or `#[WithoutRelations]` and load inside `handle()` under `ScopedToOrganization`. — first queued job (F-005/F-008). *(F-005 queues nothing: the expiry command runs synchronously, 2026-10-19.)* *Done 2026-12-14:* `QueuedJobGuardTest` — queued classes hold typed ids, never models or collections (the photo job already passed ids).
- [x] **R18** A24 polish: PII keys the pattern misses (camelCase `customerName`/`firstName`, `full-name`, `fullname`, `nama`, `bank_account`, `account_no`, `nomor_rekening`, `ktp_number`, `nik_number`); emails in values and under neutral keys (`to`, `recipient`); paginators and `JsonResource` bypass class + key (unwrap `items()` / `resource`); over-redaction of `queue_name`, `job_name`, `connection_name`, `table_name`; backed enums should log `->value`. — F-009. *Done 2026-12-14:* keys match in any case style; `fullname`, `nama`, `bank_account`, `account_no`, `nomor_rekening`, `ktp_number`, `nik_number`, `to`, `recipient` withheld; emails in any string become `[pii]@domain`; paginators and `JsonResource` log items as class + key; technical `…_name` keys kept; enums log their value.
- [x] **R19** S3 presigned URL parameters (`X-Amz-Signature`, `X-Amz-Security-Token`, `X-Amz-Credential`) are not redacted. — F-006, before the private disk moves to S3. *Done in F-006 (AC-30).*
- [x] **R20** The booking access token in the `/b/{token}` path is not redacted in logs. — F-005. *(F-005 planning, 2026-10-19: the path is `/{slug}/pesanan/{token}` per ADR-0027, accepted; F-005 AC-40.)* *Done 2026-10-19: `RedactSensitiveData` redacts the segment after `/pesanan/` (JSON-escaped too); session payloads are encrypted by default, so the booking-page URL stored in `sessions` does not expose the token (ADR-0028 §1).*
- [x] **R21** Secret keys the pattern misses: `pwd`, `pass`, `pin`, `otp`, `credentials`, `private_key`, and `Bearer …` values under neutral keys. — F-009. *Done 2026-12-14:* `pwd`, `pass`, `pin`, `otp` (whole key segments), `credential(s)`, `private_key` redacted; `Bearer …` redacted in any string.
- [x] **R22** `insertGetId([])` and `insertOrIgnoreReturning([])` build an organization-only row while `insert([])` is a no-op; make them consistent. — F-009 (nit). *Done 2026-12-14:* `insertOrIgnoreReturning([])` returns an empty collection; `insertGetId([])` throws.

## Readiness

Nothing blocks building. The database engine is decided (PostgreSQL, ADR-0013) and seller sign-in is email + password (ADR-0012), so all of slice A can start.
Q2–Q5 have recommended defaults (most are captured in ADR-0016 and ADR-0018). They must be confirmed before slice B is closed at the Pilot-go gate (end of week 4), but they do not block building it. Q6–Q9 do not block anything.

## Open questions

- [x] **Q1 Database engine.** Resolved 2026-10-17: **PostgreSQL** (ADR-0013, accepted). CI runs on PostgreSQL (A18a) and `CHECK` constraints back up key rules (A18b, Data & rules).
- [x] **Q2 Hosting target and backup storage** — decided 2026-10-17 (ADR-0016 accepted): one VPS managed with Laravel Forge (or an equivalent managed Laravel host) in Singapore or Jakarta, with backups written to S3-compatible object storage at a different provider. The code stays host-agnostic, so this blocks only the closing of slice B.
- [x] **Q3 Backup policy (RPO / retention / media)** — decided 2026-10-17 (ADR-0016 accepted): daily DB backup, keep 14 daily and 8 weekly; accept up to 24 hours of data loss during the pilot (bookings also exist in WhatsApp chats); use point-in-time recovery if the database is managed; turn on 30-day versioning for the media bucket. Revisit before public launch.
- [x] **Q4 Error tracker and alert channel** — decided 2026-10-17 (ADR-0016 accepted): Sentry (free tier, official Laravel SDK, built-in PII scrubbing); alerts to the founder's email and phone push. Low-stakes and reversible, so the builder may go ahead with this if there is no answer.
- [x] **Q5 Staff-assisted recovery when the seller has lost their email: what proof is enough?** — decided 2026-10-17 (ADR-0018 accepted). Self-serve reset, session revocation and the 24-hour block are settled in ADR-0018. Only the identity check for staff-assisted recovery is still open. *Recommended:* the founder verifies that (a) the requester writes from the WhatsApp number stored on the organization profile, (b) their KTP name matches the account-holder name in the payment instructions, and (c) they can name two recent booking references with amounts. Then the B11c command sets the new email. Why: a takeover lets an attacker swap the bank account and collect customers' transfers. This is needed for the runbook (B10), not for the code.
- [x] **Q6 Rakyt staff access to seller data in P0** — superseded 2026-10-17: the sole platform admin gets read-only cross-seller access through the admin panel (F-010–F-015, [ADR-0011](../decisions/0011-platform-admin-access.md), proposed). Production DB access stays limited to named people; data fixes still go through audited artisan commands.
- [ ] **Q7 Should sellers see an audit/history trail in P0?** — Rengga. *Recommended:* no. Capture now, show later (e.g. booking history in F-007) if pilots ask.
- [x] **Q8 Time zones (WIB / WITA / WIT)**: decided 2026-10-17, ADR-0014 accepted; F-001/F-003 own it. *Recommended:* an organization time-zone field, default `Asia/Jakarta`, with `Asia/Makassar` and `Asia/Jayapura` selectable; deadlines like "H-3 23.59" use it. Does not block F-009, which only requires "store in UTC".
- [ ] **Q9 Privacy notice and Indonesia's PDP law (UU 27/2022)** — Rengga. *Recommended:* before pilot, publish a short privacy notice and terms (Bahasa), linked from sign-up and the booking form; handle deletion/access requests manually; get a formal review before public launch. Kept outside F-009 scope unless you want it here.

## Changelog

- 2026-10-17 — created
- 2026-10-17 — audit/tenancy hooks for admin panel (F-010–F-015)
- 2026-10-17 — planner pass: split into slices A/B/C; testable Given/When/Then criteria for tenancy, audit, rate limits, media, logs, ops, backups and recovery; data rules (current-org resolution, 404 on cross-tenant, customer access token, audit schema and action list, rate-limit defaults, UTC); edge cases; resolved "error tracking service" as a non-blocking default (Q4); status stays `draft`, blocked only by Q1 (DB engine)
- 2026-10-17 — after decisions: Q1 closed with PostgreSQL (ADR-0013); CI on PostgreSQL and `CHECK` constraints added (A18a, A18b). Recovery rewritten for email + password (ADR-0012, ADR-0018): self-serve reset link, revoke other sessions, 24-hour payment-instruction block on reset, email change or staff recovery (B11–B12). Sign-in and reset rate limits keyed by email + IP; customer limits stay phone-keyed. Added links to ADR-0014/0015/0016/0017; dropped ADR-0009. Status → `ready`
- 2026-10-17 — ADR-0014 to ADR-0018 accepted; Q2, Q3, Q4, Q5 and Q8 closed
- 2026-10-17 — merged with admin panel (F-010–F-015, ADR-0011): admin panel out of F-009 scope, A8a added, `platform_admin` audit actor, Q6 superseded; branch ADRs renumbered 0012–0019
- 2026-10-17 — slice A built (builder): tenancy primitives, guards and harness, audit events, rate limiters, security headers, Bahasa error pages, media primitives, `.env.example` guard, JSON logs, CI. A1–A4, A6–A8, A10–A17, A18b, A19, A22–A24 ticked; A5, A8a, A9, A15a, A18, A18a, A20, A21 wait on the features named above. ADR-0020, ADR-0021 added. Status → `in-progress`
- 2026-10-17 — review fixes: exception and SQL-binding redaction in logs (A24), raw-query coverage in the bypass guard (A8), non-numeric ids → 404/422, `OrganizationPolicy`, Bahasa copy moved to `lang/id` with Indonesian validation/auth/password messages and `id` locale defaults. A14 reworded and split (A14b → F-001); A10/A11 unticked until their owning features audit; A19 reworded to ADR-0015. Review follow-ups R1–R8 recorded
- 2026-10-18 — second review fixes: log redaction covers objects/models, argument-free traces and every channel (A24); bulk inserts/upserts and query-builder updates enforce the organization rule (`TenantBuilder`, R5 closed); wider scope-bypass guard; ids beyond bigint → 404/422; `audit_events` rejects TRUNCATE; reset tokens never flashed; unscoped `Organization::users()` removed; HSTS on any HTTPS response; same-site back links; `0062…` phone numbers; ADR-0020/0021 accepted by Rengga; hand-offs noted in F-001, F-003, F-006; CI lock file fixed. R9, R10 added
- 2026-10-18 — third review fixes: upserts must target `organization_id` and never update it; `updateOrInsert`, `updateFrom`, `truncate` refused; empty bulk writes are no-ops; models logged as class + key and personal fields withheld by key; bypass guard covers aliases, container lookups and injected connections; A16 wording (HSTS on any HTTPS). CI: pages folder lower-cased for Linux, gitleaks given `pull-requests: read`
- 2026-10-18 — final review fixes: `forceDelete()` scoped (B1); PDO `DETAIL` lines no longer logged, tested against real PostgreSQL constraint failures (B2); key queries match the organization (R11); "remove all scopes" keeps the organization's (R12). A18 and A18a ticked after the first green CI run. Follow-ups R13–R22 recorded with owners
- 2026-10-18 — F-003 build: A11 (auto-close audited as the system), R3 (photo pixel cap), R14 (`UniqueInCurrentOrganization` + bare-rule guard), R15/R16 (malformed ids in soft-delete and child bindings → 404) done. PostgreSQL sessions now run in UTC (ADR-0022)
- 2026-10-18 — R3 corrected (review B1): the 40 MP cap did not fit GD's real memory use (8.3 B/px). The cap is now derived from an explicit 320 MB budget (29 MP), proven by `PhotoMemoryBudgetTest`; re-ticked
- 2026-10-18 — F-001 build: A14b, A15a, R4, R7 done. New limiters `verification-resend` and `account-change`; a `mail` log channel (redacted, HTML part dropped) for the local mailer. B12 conflicts with F-001 A11 (email change takes effect at once) — see F-001 Q15
- 2026-10-19 — B12 reworded after F-001 Q15 (Rengga): the email change takes effect at once; the 24-hour payment-instruction block stays required (F-001 Q16)
- 2026-10-19 — F-002 build: A5 done (public 404s from the slug context). Non-UTF-8 paths are now a 404 app-wide (ADR-0025 §2); the 429 page links home too
- 2026-10-19 — F-005 built: R1 and R20 done; A5 booking case, A10 for `booking.created` / `booking.hold_expired` and A11 for the hold-expiry job covered by F-005 tests; R17 not triggered (no queued job)
- 2026-12-13 — slice B code built (`feat/F-009-ops-baseline`, ADR-0044 proposed): `/up` health endpoint with scheduler/queue/backup heartbeats, Sentry with scrubbing, in-app daily backups (`spatie/laravel-backup`), `account:recover`; runbooks in `docs/operations/`. B4, B5, B11, B11b, B11c, B12 ticked; B1–B3, B6–B10 wait on the server checks in `docs/operations/setup-checklist.md` and the restore rehearsal
- 2026-12-14 — slice C code built (`feat/F-009-hardening`, ADR-0045 proposed): C1 coverage review with the seller-route sweep (no gaps), `rakyt:production-check` and `TRUSTED_PROXIES` (C2), R8, R9, R13, R17, R18, R21, R22, R10 guarded; stale ticks fixed (A8a, A9, A10, A20, A21, R2, R6, R19); audited-actions table matches the P0 triggers. C2 and C3 wait on production
- 2026-12-14 — ADR-0044 and ADR-0045 accepted (Rengga). B10 (runbook confirmation) and the backup bucket provider are still open.
