# Operations setup checklist

Do this on staging first, then production. Tick each (ops) criterion in the
[F-009 spec](../features/F-009-tenancy-security-operations.md) only after its check below is done, and record the date
and who did it in the log at the bottom.

## 0. Production configuration — F-009 C2

1. If anything sits in front of PHP (load balancer, Cloudflare, a reverse proxy), set `TRUSTED_PROXIES` to its
   addresses (or `*` if PHP can only be reached through it). Leave it empty only if clients connect to PHP directly.
2. `php artisan config:cache && php artisan rakyt:production-check` → no `fail` rows; read every `warn` row.
3. Check the web server redirects plain HTTP: `curl -sI http://<host>/` → `301` to `https://`.
4. Check rate limits see real IPs: as a test seller, hide and re-publish a test trip; in `/admin/audit` the
   `trip.unpublished` event's IP is your own public IP, not the proxy's.

## 1. Error tracking — F-009 B1

1. Create a Sentry project (Laravel). Alerts: new issue → the founder's email and phone push (ADR-0016).
2. Set `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT=production` (or `staging`) and `SENTRY_RELEASE` (the deployed git
   SHA; Forge: `SENTRY_RELEASE=$FORGE_DEPLOY_COMMIT` in the deploy script before `php artisan config:cache`).
3. Leave Sentry's own "Data Scrubber" and "Use Default Scrubbers" on, and add `cari` to *Additional Sensitive Fields*.
4. Check: `php artisan sentry:test` → the event appears within 5 minutes with environment, release and a
   `request_id` tag; open it and confirm there is no request body, cookie or phone number. Confirm the alert arrives.
5. Web server access logs: drop or mask the query string for `cari` (F-013 note), e.g. Nginx `log_format` without
   `$args`, or a `map` that blanks `cari=`.

## 2. Uptime — F-009 B2, B3, B6

1. In an external monitor (e.g. UptimeRobot, Better Stack free tier) add two HTTP checks, every ≤ 5 minutes, alert
   after 2 consecutive failures, to the founder's email and phone:
   - `https://<host>/up` — expect status 200 (a 503 is a failure);
   - one public seller page, e.g. `https://rakyt.id/<pilot-slug>`.
2. Check B2: stop the app on staging (`php artisan down` or stop PHP) → alert within 10 minutes; bring it back.
3. Check B3: stop the scheduler on staging → within 5 minutes `/up` shows `"scheduler":"degraded"` and returns 503,
   the alert fires within 10 minutes. Start it again. Repeat with the queue worker (`"queue":"degraded"`).
4. Check B6: `curl -s https://<host>/up` shows only `ok` / `degraded` values — no versions, hostnames or errors.

## 3. Backups — F-009 B7

1. Create a bucket at a **different provider or account** from the app server and the media bucket (e.g. Cloudflare
   R2 or Backblaze B2 when the app is on a Singapore VPS). Turn on encryption at rest. Create a key that can only
   read/write that bucket.
2. Install `pg_dump` matching the database's major version on the app server (`postgresql-client-17`).
3. Set `BACKUP_ENABLED=true`, `BACKUP_S3_*`, a long random `BACKUP_ARCHIVE_PASSWORD` (store it in the password
   manager — without it a backup cannot be opened) and `BACKUP_NOTIFICATION_EMAIL`. `php artisan config:cache`.
4. Check: `php artisan backup:run --only-db` succeeds, the zip appears in the bucket, `/up` shows `"backup":"ok"`.
   `php artisan backup:list` shows it as healthy.
5. Check the failure alert once: set a wrong `BACKUP_S3_SECRET_ACCESS_KEY`, run `backup:run --only-db`, confirm
   the failure mail arrives, then restore the right key.
6. Then do a restore rehearsal ([restore.md](restore.md), B8).

## 4. Media bucket — F-009 B9

1. Turn on object versioning on the media bucket (trip photos, payment evidence, QRIS images) with a lifecycle rule
   that deletes non-current versions after 30 days (ADR-0016). R2: use a scheduled copy instead if versioning is not
   available on the plan — note which in the log.
2. Check: delete a test object, then restore its previous version following [restore.md § Media](restore.md#media).

## Log

| Date | Environment | Check | By | Notes |
|---|---|---|---|---|
| | | | | |
