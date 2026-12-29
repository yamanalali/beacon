# Backup restoration exercise

| Item | Value |
| --- | --- |
| Date | 29 December 2026 |
| Environment | Local rehearsal on Windows, PHP 8.5, MariaDB 11.4.5 |
| Data | Synthetic demo data for 200 enterprises. No real customer data. |
| Backup | `beacon-20261229-145108-vetruo.bak` (1.6 MB, encrypted) |
| Result | Passed |

## Steps performed

1. Migrated an empty MariaDB database and loaded the 200-enterprise benchmark dataset.
2. Ran `php artisan beacon:backup --verify`. The backup and the automated restore test succeeded.
3. Ran `php artisan beacon:backup:extract` from a second application configuration with its own storage directory. It extracted 54 tables and the stored document.
4. Imported `database.sql` into a separate, empty database and copied `documents/` into the second private storage directory.
5. Started the application against the restored database and storage.
6. Signed in over HTTP as each role and opened the main pages.

## Verification

| Check | Source | Restored |
| --- | --- | --- |
| Enterprises | 200 | 200 |
| Users | 199 | 199 |
| Transactions | 23,300 | 23,300 |
| Sum of transaction amounts | 2,933,615,625.00 | 2,933,615,625.00 |
| Settlements | 22,135 | 22,135 |
| Referrals | 195 | 195 |
| Readiness assessments | 195 | 195 |
| Document records | 195 | 195 |

| Role | Pages opened successfully |
| --- | --- |
| SME user | Dashboard, transactions, financial report, document download |
| Beacon advisor | Programme dashboard, enterprise list |
| Beacon admin | Programme dashboard, users, subscriptions |
| MFI user | Incoming referrals |
| Technical admin | Backups |

## Remaining acceptance step

Repeat this exercise on the hosting environment chosen for production, using a separate restore environment, and have Beacon sign off.

| Sign-off | Name | Date |
| --- | --- | --- |
| Operator | | |
| Beacon | | |
