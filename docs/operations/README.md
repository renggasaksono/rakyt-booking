# Operations

How Rakyt is watched, backed up and recovered (F-009 slice B, [ADR-0016](../decisions/0016-operations-baseline.md),
[ADR-0044](../decisions/0044-operations-implementation.md)).

| Document | Use it when |
|---|---|
| [setup-checklist.md](setup-checklist.md) | Setting up production or staging monitoring, alerts and backups — and recording the (ops) checks |
| [restore.md](restore.md) | Restoring a database backup, and the restore rehearsals (F-009 B8, C3) |
| [account-recovery.md](account-recovery.md) | A seller lost access to their sign-in email (F-009 B10, B11c) |

## What the app does by itself

- `GET /up` returns `{"status":"ok|degraded","checks":{…}}` — 200 when every check is ok, 503 otherwise. Checks:
  `database`, `cache`, `scheduler`, `queue`, and `backup` when `BACKUP_ENABLED=true`. Values are only `ok` / `degraded`.
- The scheduler (`php artisan schedule:work`, or cron `* * * * * php artisan schedule:run`) beats every minute and
  queues a job that beats when a worker (`php artisan queue:work`) runs it. Either older than 5 minutes → 503.
- With `BACKUP_ENABLED=true`: daily database backup at 02:00 WIB to the `backups` disk, cleanup to 14 daily + 8
  weekly, failure mail to `BACKUP_NOTIFICATION_EMAIL`, and `backup` degraded after 26 hours without a success.
- With `SENTRY_LARAVEL_DSN` set: unhandled exceptions go to Sentry, scrubbed (no bodies, cookies, phone numbers,
  tokens or `cari` search terms).
