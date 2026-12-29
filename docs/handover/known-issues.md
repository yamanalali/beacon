# Known issues and remaining work

Updated 29 December 2026.

## Decisions and content needed from Beacon

- Approved consent wording and version.
- Readiness criteria, weights and band thresholds.
- Compliance requirements and approved knowledge content.
- Definition of an active customer for the dashboard.
- Bank account details for subscription payments.
- Approved AI provider and data-processing agreements.
- Offsite backup location.
- Concurrent-user and response-time acceptance targets.
- Opening-balance handling in financial reports.

## Acceptance work remaining

- Production hosting setup with queue worker and scheduler.
- Restore exercise on the production hosting, signed off by Beacon.
- Performance test on the production hosting.
- Pilot with 10 to 15 enterprises and a UAT report.

## Technical notes

- Database `created_at` values are stored in UTC. Dashboards and default financial report months use `BEACON_TIMEZONE` (default `Asia/Damascus`).
- Backups are encrypted in memory and are never deleted automatically, so storage use grows over time.
- Some newer screens show Arabic text in the English interface.
