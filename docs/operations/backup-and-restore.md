# Backup and restore runbook (section 56)

## Configuration (.env)
```
BEACON_BACKUP_ENABLED=true        # default when APP_ENV=production
BEACON_BACKUP_TIME=02:00          # application timezone (UTC)
BEACON_BACKUP_DISK=local          # private disk; offsite copy needs an approved processor (cloud_backup)
BEACON_BACKUP_KEY=base64:...      # generate separately, store OUTSIDE the server/backup location
```
Beacon decided that backups are kept without automatic deletion. Monitor free disk space on the backup location.
The scheduler must run every minute: `php artisan schedule:run` (cron / Windows Task Scheduler).

## Commands
- `php artisan beacon:backup [--verify]` - encrypted archive of the database snapshot (SQLite `VACUUM INTO`, MySQL/MariaDB consistent SQL dump, or PostgreSQL custom-format dump), private documents and a manifest (row counts + document checksums).
- `php artisan beacon:backup:restore-test [id]` - decrypts the archive into a temporary folder and verifies every document checksum. SQLite runs `PRAGMA integrity_check` and compares table row counts. Native dumps are checksum-verified and restored into a newly created `beacon_restore_*` database; the table list is compared with the manifest and restored row counts are recorded. The disposable database is dropped in `finally`. The live database is never a restore target, and the default application connection is never replaced.
- `php artisan beacon:backup:extract <file.bak> <empty-directory>` - decrypts an archive, verifies its checksums and writes the database dump, `documents/` and `manifest.json` into a new directory. It never writes to the live database.
- `php artisan beacon:backup:prune` - kept for compatibility and deletes nothing.

All runs are listed at `/operations/backups` (technical admin).

## Formal restoration exercise (required before final acceptance)
The automated restore test is a daily safety check only. Before final acceptance:
1. Provision a separate environment (not production).
2. Copy one backup file and the backup key there.
3. Set the same `BEACON_BACKUP_KEY` and `APP_KEY` there, then run `php artisan beacon:backup:extract <file.bak> /secure/restore`. Restore `database.sqlite`, `database.sql` (MySQL/MariaDB, `mysql <new-db> < database.sql`) or `database.dump` (PostgreSQL, `pg_restore --no-owner -d <new-db> database.dump`), and copy the contents of `documents/` into the new environment's private disk (`storage/app/private`).
4. Log in as each role and verify records, documents and reports.
5. Record date, backup id, operator and result; Beacon signs off.
6. Delete the extracted plaintext files after the exercise.

A rehearsal of this procedure is recorded in [restore-exercise.md](restore-exercise.md).

## Limitations / decisions
- Install the matching native clients on the application server: `mysqldump`/`mysql`, `mariadb-dump`/`mysql`, or `pg_dump`/`pg_restore`. PostgreSQL clients must be compatible with the server version.
- Configure executable paths with `BEACON_MYSQLDUMP_BINARY`, `BEACON_MARIADB_DUMP_BINARY`, `BEACON_MYSQL_BINARY`, `BEACON_PG_DUMP_BINARY` and `BEACON_PG_RESTORE_BINARY` when clients are outside PATH. `BEACON_BACKUP_COMMAND_TIMEOUT` defaults to 300 seconds.
- Native restore tests require CREATE/DROP DATABASE privileges. Set `BEACON_BACKUP_RESTORE_CONNECTION` to a separately configured Laravel connection on an isolated test server with the same database engine, or leave it empty to use the current server. Only generated scratch database names are used. Never configure production as a manual restore target.
- MySQL/MariaDB consistent snapshots require transactional tables (InnoDB). Do not run schema migrations during a backup. Native manifests verify the dump checksum and restored schema; unlike SQLite, they do not compare row counts against a separately queried live database, because that query would represent a different point in time.
- Database credentials are passed via a temporary mode-0600 MySQL client file or PostgreSQL environment variables, never command-line arguments or stored process output. The temporary credential file is deleted after each command.
- Archives are encrypted in memory; fine for pilot size, revisit for large document volumes.
- TODO: BUSINESS DECISION REQUIRED - offsite backup location.
