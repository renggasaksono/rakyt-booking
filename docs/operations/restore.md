# Restore runbook

Restores a daily database backup (F-009 B7/B8, [ADR-0016](../decisions/0016-operations-baseline.md),
[ADR-0044](../decisions/0044-operations-implementation.md)). Follow it word for word in a rehearsal: if a step is
wrong or missing, fix this file in the same week.

**RPO:** up to 24 hours (the last nightly backup). Bookings made since then exist only in the sellers' WhatsApp chats.

## What a backup is

- One zip per night in the `backups` bucket, under `<APP_NAME>/YYYY-MM-DD-HH-mm-ss.zip` (UTC time of the run).
- Inside: `db-dumps/postgresql-<database>.sql` — a plain `pg_dump` (no owners or grants, so it restores into any role).
- The zip is AES-encrypted with `BACKUP_ARCHIVE_PASSWORD` (in the password manager). Without it the backup is useless.
- Media (trip photos, payment evidence, QRIS) is **not** in the zip — see [Media](#media).

## You need

- Read access to the backups bucket (provider console, or `aws s3` / `rclone` with the backup key).
- `BACKUP_ARCHIVE_PASSWORD`.
- A PostgreSQL 17 server and `psql` 17; `bsdtar` (macOS, most Linux) or `7z` to open AES zips — macOS `unzip` cannot.

## 1. Pick and download the backup

1. In the bucket, open the `<APP_NAME>/` folder and take the newest zip (or the last one before the incident).
   Note its name: the **backup age** is the time since it was made.
2. Download it to a private working folder, e.g. `~/restore/backup.zip`.

## 2. Open it

```bash
cd ~/restore && bsdtar --passphrase "<BACKUP_ARCHIVE_PASSWORD>" -xf backup.zip && ls db-dumps
```

(`7z x backup.zip` also works and asks for the password.)

## 3. Restore into a fresh database

Never restore over the live database. Create a new one; switch the app to it only once it checks out.

```bash
createdb -h <host> -U <user> rakyt_restore
```

```bash
psql -h <host> -U <user> -d rakyt_restore --set ON_ERROR_STOP=1 -f db-dumps/postgresql-<database>.sql
```

Quick check — counts should look like production's last known numbers:

```bash
psql -h <host> -U <user> -d rakyt_restore -c "select (select count(*) from organizations) orgs, (select count(*) from bookings) bookings, (select max(created_at) from bookings) newest_booking"
```

## 4. Point an app at it

- **Rehearsal:** set the staging app's `DB_DATABASE=rakyt_restore` (same host), `php artisan config:cache`, then run
  `php artisan migrate --force` (should say "Nothing to migrate" unless staging runs newer code).
- **Real incident:** put the app in maintenance (`php artisan down`), stop the queue worker and the scheduler, set
  `DB_DATABASE` to the restored database, `php artisan config:cache`, `php artisan migrate --force`, start worker and
  scheduler, `php artisan up`. Keep the broken database until the incident is closed.

## 5. Check (B8)

1. Sign in as a test seller (rehearsal) or the founder's own seller account.
2. Open a known booking and its payment evidence image.
3. `curl -s https://<host>/up` → all checks `ok` (the `backup` check stays degraded until the next nightly run, or
   run `php artisan backup:run --only-db` now).
4. Real incident: tell affected sellers which bookings after the backup time they must re-check against WhatsApp.

## Media

The media bucket keeps old versions for 30 days (B9). To bring back a deleted or overwritten object (e.g. a payment
evidence image): in the provider console, enable "show versions", find the object's key (`org/<organization
public_id>/…`), and restore the previous version (or copy it over the current key). Do not restore whole buckets;
restore the keys you need.

## Rehearsal log

Record every rehearsal (B8 before Pilot-go, C3 in week 6).

| Date | By | Backup used | Backup age | Time taken | Result / fixes to this runbook |
|---|---|---|---|---|---|
| | | | | | |
