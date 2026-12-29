# Architecture and technical reference

## Stack

One Laravel 12 application with Inertia, React and TypeScript, Bootstrap 5 RTL and Vite. The database is MySQL/MariaDB in production and SQLite in local development and tests. Sessions, cache and queues use the database.

## Code layout

| Path | Contents |
| --- | --- |
| `app/Actions` | Business operations such as creating and correcting transactions |
| `app/Services` | Financial reports, subscriptions, backups |
| `app/Support` | Readiness scoring, referral packages, two-step verification |
| `app/Ai` | AI provider adapters, assistant, OCR, voice drafts, escalations |
| `app/Dashboard` | SME and Beacon dashboard calculations |
| `app/Http` | Controllers, form requests and middleware |
| `app/Policies`, `app/Support/ReadinessAccess.php` | Authorization |
| `app/Notifications`, `app/Reminders` | In-app and email notifications |
| `routes/` | Route files grouped by domain |
| `database/migrations` | Database schema |
| `resources/js/Pages`, `Components`, `Layouts`, `Hooks`, `lib` | React frontend |
| `lang/ar.json`, `lang/en.json` | Interface translations |
| `public/sw.js`, `public/offline-core.js` | Offline support |

## Main data model

| Area | Tables |
| --- | --- |
| Accounts | `users`, `user_invitations`, `registration_applications` |
| Enterprises | `enterprises`, `enterprise_members`, `advisor_assignments`, `enterprise_baseline_profiles` |
| Finance | `financial_transactions`, `transaction_items`, `transaction_settlements`, `transaction_categories`, `currencies`, `financial_periods` |
| Documents | `documents`, `receipt_extractions` |
| Compliance | `compliance_requirements`, `compliance_requirement_versions`, `enterprise_compliance_records`, `compliance_submissions` |
| Readiness | `readiness_rule_sets`, `readiness_pillars`, `readiness_criteria`, `readiness_score_bands`, `readiness_assessments`, `readiness_assessment_results`, `readiness_assessment_snapshots` |
| Referrals | `mfi_institutions`, `mfi_eligibility_criteria`, `referrals`, `referral_consents`, `referral_status_changes` |
| Advisory | `advisory_activities`, `follow_up_actions` |
| AI | `knowledge_articles`, `ai_escalations` |
| Subscriptions | `subscription_plans`, `enterprise_subscriptions`, `subscription_payments`, `subscription_notices` |
| Operations | `audit_logs`, `backup_runs`, `notifications`, `reminder_dispatches`, `offline_operations`, `beacon_settings` |

Public URLs use ULID `public_id` values. Authorization is still checked on every request.

## Access control

| Role | Access |
| --- | --- |
| SME user | Only the enterprise they belong to |
| Beacon advisor | Only assigned enterprises |
| Beacon admin | Programme records and administration |
| MFI user | Only referrals shared with their institution that have valid consent |
| Technical admin | Security checklist, backups and data-control pages only |

- Per-user permissions (`view`, `record`, `export`, `require_approval`) can narrow or extend specific actions.
- Deactivated users lose access on the next request. Changing a password, role or permissions invalidates existing sessions.
- Admin roles must enroll in TOTP two-step verification. Other users may enable it, and a Beacon admin approves it.
- Documents are stored on a private disk and served only through authorized routes.
- Important changes are written to `audit_logs`.

## Financial rules

- Amounts are stored as `DECIMAL`. Calculations run on the server.
- Transaction types: sale, income, purchase, expense. Payment status: paid, partially paid, unpaid.
- Payments are settlements linked to the original transaction, so collecting or paying a credit transaction never records revenue or expense twice.
- A correction marks the original as superseded and creates a new linked transaction with a reason. Only posted transactions are reported.
- Currencies are SYP and USD. Each USD transaction stores its exchange rate.
- The income statement can use accrual basis (transaction date, includes unpaid) or cash basis (actual payments).
- Reports show each currency separately. A separate SYP summary converts USD using the average of recorded rates up to the report end date and shows recorded tax.
- Receivables and payables show outstanding balances as of the end date.
- Closing a financial period blocks new transactions and payments in it. A transaction inside it can still be corrected on the same date. Only a Beacon admin can reopen it.
- Exports: PDF, Excel and CSV, using the same calculation as the screen.

## Compliance and readiness

- Compliance requirements and readiness rule sets are versioned. Published versions are not rewritten, and past assessments keep the version they used.
- Publishing a new readiness rule set opens a draft assessment for each enterprise that already had a finalized assessment.
- Readiness scores and MFI matches support preparation. They are not financing approvals.

## Referrals and consent

Draft → SME consent → shared → under review / information requested → decided → outcome recorded by Beacon. Withdrawing consent removes the MFI's future access.

## AI

- `app/Ai/Contracts/AiProvider.php` is the provider interface. Adapters live in `app/Ai/Drivers`, where the prompts are also defined.
- Outbound calls require an approved processor in `config/operations.php`.
- AI output is always a suggestion. Receipt extraction and voice drafts become transactions only after the user confirms.
- The assistant answers from published knowledge articles and offers escalation to Beacon staff.

## Subscriptions

- Plans: 25 USD up to 100 operations, 50 up to 300, 75 up to 500, 100 unlimited per month. Annual billing costs ten months.
- Enterprises receive a free year. Approving new join requests stops once 200 enterprises are in their free year.
- One SME user per enterprise. Payments are offline or bank transfer and are confirmed by a Beacon admin.
