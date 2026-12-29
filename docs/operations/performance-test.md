# Performance test: 200 enterprises

Date: 29 December 2026

## Setup

- Machine: Intel Core i7-14650HX, 32 GB RAM, Windows, PHP 8.5, MariaDB 11.4.5.
- Dataset: 200 enterprises, 199 users, 23,300 transactions and 22,135 settlements covering about 12 months, plus documents, compliance records, advisory activity, readiness assessments and referrals.
- Measurement: server-side handling time of each page request inside the application. Network and browser rendering time are not included.
- Script: `scripts/performance-benchmark.php`.

## Sequential results

Median of 5 runs per page. Every page returned HTTP 200.

| Role | Page | Time (ms) | Queries |
| --- | --- | ---: | ---: |
| SME | Dashboard | 23 | 54 |
| SME | Enterprise profile | 13 | 25 |
| SME | Transactions | 18 | 36 |
| SME | Income statement, 12 months | 28 | 34 |
| SME | Monthly performance, 12 months | 33 | 36 |
| SME | Cash flow, 12 months | 28 | 34 |
| SME | Report export (Excel) | 26 | 20 |
| SME | Documents | 15 | 30 |
| SME | Compliance | 16 | 34 |
| SME | Readiness | 13 | 27 |
| SME | Referrals | 13 | 25 |
| SME | Subscription | 14 | 29 |
| Advisor | Programme dashboard | 36 | 26 |
| Advisor | Enterprise list | 7 | 7 |
| Advisor | Advisory | 9 | 17 |
| Advisor | MFI matching | 8 | 11 |
| Admin | Programme dashboard | 34 | 25 |
| Admin | Dashboard export (CSV) | 34 | 22 |
| Admin | Enterprise list | 6 | 6 |
| Admin | Users | 7 | 6 |
| Admin | Subscriptions | 19 | 13 |
| Admin | Audit log | 8 | 9 |
| MFI | Incoming referrals (195) | 53 | 9 |
| Technical admin | Security checklist | 8 | 9 |

## Concurrent results

Ten benchmark processes ran at the same time, each using a different SME. All 240 measured pages returned HTTP 200.

| Median | 95th percentile | Maximum |
| ---: | ---: | ---: |
| 26 ms | 53 ms | 62 ms |

## Findings

- The MFI inbox issued one consent query per referral (203 queries). Consents are now loaded in one query, reducing the page to 9 queries.
- The hourly compliance reminder job created 388 reminders in about 5 seconds.
- The admin subscription list and the MFI inbox load all records at once. This is acceptable at 200 enterprises; add pagination if the programme grows well beyond that.

## Repeating the test

Use a disposable database only.

```bash
php artisan migrate --force
php artisan db:seed --class=DemoSeeder --force
php -d memory_limit=1G scripts/performance-benchmark.php 200 12 5
```

`APP_ENV` must be `local` or `staging`, and `DEMO_PASSWORD` must be set for the seeder.

## Acceptance

TODO: BUSINESS DECISION REQUIRED - Beacon has not set the concurrent-user and response-time targets. Repeat the test on the production hosting before final acceptance, because shared hosting will be slower than this machine.
