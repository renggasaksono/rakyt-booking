# Self-hosting Rakyt Booking

Run your own copy of Rakyt Booking for **one business** (F-018, [ADR-0043](decisions/0043-open-core-edition.md)).
Customers book on your own address (`https://booking.usahaanda.id/<link>`), pay you directly, and you confirm the
payments in the dashboard. Rakyt never holds money (ADR-0003). This is just as true when you host it yourself.

> Status: preparation. The open-source release follows the pilot. Until then this guide is for internal testing.

## What you need

| | |
|---|---|
| Server | 1 vCPU / 1 GB RAM is enough for a small operator; a domain pointing at it |
| Docker route | Docker Engine 24+ with the Compose plugin |
| Manual route | PHP 8.4 with `intl`, `gd`, `exif`, `pdo_pgsql`, `mbstring`; Composer 2; Node 24; **PostgreSQL 17** (ADR-0013 — other databases are not supported) |
| Email | An SMTP account (password reset and email verification) |
| Background work | A **scheduler that runs every minute** and a **queue worker** (both are in the Docker setup) |

The scheduler is mandatory. Without it, unpaid seat holds are never released after their 2 hours (ADR-0006). Departures
also stay open past their booking deadline, so a trip can look full when it is not.

## Quick start with Docker

```bash
git clone <repository-url> rakyt-booking && cd rakyt-booking
cp .env.selfhost.example .env
```

Fill in the values marked `set me` in `.env`: `APP_URL`, `DB_PASSWORD` and the `MAIL_*` lines. Then generate the
app key:

```bash
docker compose run --rm --no-deps app php artisan key:generate --show
```

Copy the printed `base64:…` value into `APP_KEY` in `.env`, then start everything and create your account:

```bash
docker compose up -d --build
docker compose exec app php artisan rakyt:install
```

`rakyt:install` checks the requirements, runs the migrations and asks for your name, email and password. Open
`APP_URL`, sign in, and the guided setup walks you through your business details, booking link, first trip and
payment instructions.

The stack has four containers:

- `app`: the web app on `APP_PORT`, which runs migrations when it starts.
- `queue`: photo resizing and emails.
- `scheduler`: holds and deadlines.
- `db`: PostgreSQL 17, with its data in the `pgdata` volume.

The image is the open core edition: it leaves out the rakyt.id-only package (`packages/cloud`), so `/` opens your
own booking page rather than the rakyt.id landing.

Uploaded photos and payment evidence live in the `storage` volume.

### HTTPS

Put the app behind your usual reverse proxy (Caddy, Nginx, Traefik or a Cloudflare tunnel), point it at
`APP_PORT` and keep `SESSION_SECURE_COOKIE=true`. Only for a quick plain-HTTP test on `localhost`, set
`SESSION_SECURE_COOKIE=false`. Booking links show `APP_URL`'s host without its port, so on a test port such as
`localhost:8080` they read `localhost/<link>`; behind the proxy on 443 they are exact.

## Manual install (VPS)

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.selfhost.example .env    # fill it in; DB_HOST is your PostgreSQL host
php artisan key:generate
php artisan rakyt:install
php artisan storage:link
php artisan optimize
```

Serve `public/` with PHP-FPM behind Nginx or Caddy. Then add the two background processes, for example with
Supervisor or systemd:

```bash
php artisan queue:work --tries=3 --max-time=3600
```

```bash
php artisan schedule:work
```

Instead of `schedule:work` you may use a cron entry: `* * * * * cd /path/to/app && php artisan schedule:run`.

## Settings you may change

| Variable | Meaning |
|---|---|
| `RAKYT_MODE` | `single` (default for self-hosting): one business, sign-up closes once your account exists, `/` opens your public page. `multi` turns the install into a platform with open sign-up and the admin area. |
| `RAKYT_BRAND_NAME` | Name shown in the app, emails and page titles. |
| `RAKYT_PUBLIC_HOST` / `RAKYT_PUBLIC_SCHEME` | Host and scheme in booking links; the host defaults to `APP_URL`'s. |
| `MEDIA_PUBLIC_DISK` / `MEDIA_PRIVATE_DISK` | Use an S3-compatible bucket instead of local storage (set the `AWS_*` variables). Payment evidence must stay on a private disk. |
| `TRUSTED_PROXIES` | Addresses of a proxy, load balancer or CDN in front of the app (comma-separated, or `*`), so rate limits see real visitors. Leave empty if visitors connect to the app directly. |
| `GA_MEASUREMENT_ID` | Optional Google Analytics 4 on the sign-up pages; off when empty. |

## Before going live

Run `php artisan rakyt:production-check` (in Docker: `docker compose exec app php artisan rakyt:production-check`).
It fails on unsafe settings (debug on, plain HTTP, mail not configured, …) and warns on ones that depend on your
server.

## Health check

`GET /up` returns `{"status":"ok","checks":{"database":"ok","cache":"ok","scheduler":"ok","queue":"ok"}}` and status
200, or status 503 with `degraded` for a failing check. Point an uptime monitor at it: `scheduler` or `queue` turns
`degraded` when the scheduler or worker has not run for 5 minutes — seat holds then stop being released.

## Backups

Back up both of these every day and test a restore:

- **The database.** Either set up the built-in daily backup (02:00 WIB, kept 14 daily + 8 weekly, encrypted, to any
  S3-compatible bucket): set `BACKUP_ENABLED=true`, the `BACKUP_S3_*` variables, `BACKUP_ARCHIVE_PASSWORD` (keep it
  safe — a backup cannot be opened without it) and `BACKUP_NOTIFICATION_EMAIL` for failure mails. It needs `pg_dump`
  of your PostgreSQL version on the machine that runs the scheduler (the Docker image does not include it yet); `/up`
  then also reports `backup`, degraded after 26 hours without a successful backup. Or dump it yourself:

  ```bash
  docker compose exec db pg_dump -U rakyt rakyt_booking > backup.sql
  ```

  Restoring the built-in backup: [operations/restore.md](operations/restore.md).

- **Uploaded files**: the `storage` volume, or your bucket (turn on versioning).

- **Error tracking (optional):** set `SENTRY_LARAVEL_DSN` to send unhandled errors to Sentry, with personal data
  scrubbed.

## Upgrading

```bash
git pull
docker compose up -d --build     # the app container migrates on start
```

On a manual install, upgrade with these commands:

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
```

Then restart the queue worker. Read `CHANGELOG.md` before upgrading across several versions.

## Getting help and reporting security issues

Open an issue for bugs. Report security problems privately, as described in `SECURITY.md` (added at the public
release). Do not open a public issue for them.
