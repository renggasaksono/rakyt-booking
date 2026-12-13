---
id: 0044
title: Operations implementation — health endpoint, heartbeats, Sentry scrubbing, in-app backups
status: proposed
date: 2026-12-13
deciders: [Rengga]
related: [F-009, F-018, ADR-0016, ADR-0018, ADR-0043]
---

# 0044. Operations implementation — health endpoint, heartbeats, Sentry scrubbing, in-app backups

## Context

ADR-0016 (accepted) sets the operations baseline: Sentry with PII scrubbing, an external uptime monitor, scheduler and
queue heartbeats behind a health endpoint that answers 503 when stale, and a daily off-host encrypted PostgreSQL backup
(14 daily + 8 weekly) that alerts on failure or after 26 hours without success. It leaves *how* open. The code must stay
host-agnostic (ADR-0016) and work for self-hosted installs (F-018, ADR-0043), where none of these services may exist.
The scope-bypass guard (F-009 A8) bans raw `DB::` access in `app/` and `routes/`.

## Decision

1. **Health endpoint at `/up`** (replaces Laravel's default): `App\Http\Controllers\Operations\HealthController` with
   checks in `App\Operations\HealthReport`: `database` (an Eloquent read, not a raw query), `cache` (write and read
   back), `scheduler`, `queue`, and `backup` only where `BACKUP_ENABLED=true`. Each check is only `ok` / `degraded`;
   any degraded check → 503. JSON, `Cache-Control: no-store`, no session, CSRF or Inertia middleware. `up` was
   already a reserved slug.
2. **Heartbeats** are timestamps in the default cache store (`App\Operations\Heartbeat`, `Cache::forever`), so they
   survive restarts with the database cache store. The scheduler beats every minute (`Schedule::call`) and dispatches
   `QueueHeartbeat`, which beats when a worker runs it, so one scheduler entry proves both. Stale after 5 minutes
   (`rakyt.operations.heartbeat_stale_minutes`).
3. **Sentry** through `sentry/sentry-laravel`, off while `SENTRY_LARAVEL_DSN` is empty (tests, local, self-hosted by
   default). `config/sentry.php` exposes only DSN, release, environment and trace sample rate; the privacy settings are
   fixed: `send_default_pii=false`, log breadcrumbs off (they are captured before log redaction), SQL bindings off, and
   `before_send` → `App\Operations\SentryScrubber`. The scrubber drops request bodies, cookies and all but a few safe
   headers, reduces the user to an id, adds `request_id` as a tag, and passes URLs, query strings, messages, exception
   values, breadcrumbs and extras through the log redaction (`RedactSensitiveData::text()` / `data()`): tokens,
   signatures, `cari`, booking-token paths, private media paths, phone numbers.
4. **Backups in the app** with `spatie/laravel-backup`: database only (media is protected by bucket versioning, B9),
   to a dedicated `backups` S3 disk with its own credentials, so it can sit at another provider than the media disk.
   Archive password encryption when `BACKUP_ARCHIVE_PASSWORD` is set, on top of the bucket's encryption at rest.
   Retention via the default cleanup strategy with 0 "keep all" days, 14 daily, 8 weekly, no monthly or yearly.
   Scheduled `backup:run --only-db` at 19:00 UTC (02:00 WIB), `backup:clean` 19:45, `backup:monitor` 20:00, each on
   one server and only when `BACKUP_ENABLED=true`. Failures mail `BACKUP_NOTIFICATION_EMAIL`; a successful backup
   writes the `backup` heartbeat, which the health endpoint reports degraded after 26 hours, so the uptime monitor
   also alerts when backups silently stop.
5. **Staff recovery** is the artisan command `account:recover` (F-009 B11c, ADR-0018): sets the new verified email,
   replaces the password with a random one (every session and remember-me cookie ends), audits
   `auth.account_recovered` with actor `rakyt_staff:<name>` in the same transaction — which also starts the 24-hour
   payment-instruction block — then mails a reset link to the new email and tells the old address.

## Consequences

- Good: everything is code-reviewed and tested; self-hosters get the same health endpoint and can turn backups on with
  env vars; one alert path (uptime monitor on `/up`) covers app down, scheduler stall, queue stall and stale backups.
- Good: Sentry can never receive request bodies or cookies even if someone enables PII in the dashboard.
- Bad / costs: backups need `pg_dump` matching the server's PostgreSQL major version on the app host; a dump of a large
  database runs on the app server (fine at pilot size). The backup heartbeat lives in the cache, so clearing the cache
  makes `/up` degraded until the next backup (run `php artisan backup:run --only-db` by hand).
- Follow-ups: point-in-time recovery before public launch (ADR-0016); restore rehearsals B8/C3.

## Alternatives considered

- Host-level backups (Forge database backups, a cron'd `pg_dump` script) — not tested in CI, not available to
  self-hosters, and the health endpoint could not see them.
- `spatie/laravel-health` — more checks than we need, and its result store and dashboard add surface; four checks fit
  in one class.
- Heartbeats in a table — needs a migration and a non-tenant model for one row per check; the cache store is already
  the database in production.
