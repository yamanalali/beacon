# Deployment and operations

## Requirements

- PHP 8.4 or newer with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml` and `zip`.
- MySQL 8 or MariaDB 10.6+ with `utf8mb4`, and the matching `mysqldump`/`mysql` clients for backups.
- Composer 2 and Node.js 22.12+ (Node 24 recommended) to build assets.
- A web server whose document root is the `public/` directory, served over HTTPS.
- One cron entry and one queue worker.

## First installation

```bash
git clone <repository> beacon && cd beacon
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
# Edit .env using the table below.
php artisan migrate --force
php artisan db:seed --class=TransactionCategorySeeder --force
php artisan db:seed --class=BaselineFieldCatalogSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Do not run the default `php artisan db:seed` or `DemoSeeder` in production. Run `BaselineFieldCatalogSeeder` only on first installation, because it overwrites later edits to those fields.

Make `storage/` and `bootstrap/cache/` writable by the web server user.

### First administrator

```bash
php artisan tinker
```

```php
$u = new App\Models\User;
$u->forceFill([
    'name' => 'Beacon Admin',
    'email' => 'admin@example.org',
    'password' => Illuminate\Support\Facades\Hash::make('<strong temporary password>'),
    'role' => App\Enums\UserRole::BeaconAdmin,
    'is_active' => true,
    'email_verified_at' => now(),
])->save();
```

Create a technical administrator the same way with `UserRole::TechnicalAdmin`. Further accounts are created from the Users page.

## Environment

| Variable | Production value |
| --- | --- |
| `APP_NAME` | `Beacon` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | The HTTPS Beacon domain |
| `APP_KEY` | Generated once and kept safe. Losing it makes encrypted data unreadable. |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | `ar` / `en` |
| `BEACON_TIMEZONE` | `Asia/Damascus` (dashboards and default report periods) |
| `LOG_LEVEL` | `warning` |
| `DB_CONNECTION` | `mysql` or `mariadb` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database credentials |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `BEACON_FORCE_HTTPS` | `true` |
| `BEACON_ADMIN_MFA` | `true` |
| `BEACON_ADMIN_MFA_ENFORCE_AFTER_DAYS` | Grace period for admin enrollment (default 7) |
| `MAIL_*` | SMTP provider and sender address |
| `BEACON_BACKUP_ENABLED` | `true` |
| `BEACON_BACKUP_KEY` | Separate key from `php artisan key:generate --show` |
| `BEACON_CONSENT_VERSION`, `BEACON_CONSENT_TEXT_AR` | Consent wording approved by Beacon |
| `AI_DRIVER` | `null` until a provider is approved, then `openai` or `openrouter` |
| `BEACON_DPA_*_APPROVED`, `BEACON_DPA_*_ALLOWED_DATA` | Enable only after Beacon approves each data processor |
| `DEMO_PASSWORD` | Leave empty |

`.env.example` sets `BEACON_ADMIN_MFA`, `BEACON_FORCE_HTTPS` and `SESSION_SECURE_COOKIE` to `false` for local work, so change them explicitly.

## Background processing

Cron, every minute:

```cron
* * * * * cd /path/to/beacon && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker under Supervisor or systemd:

```bash
php artisan queue:work --tries=3 --max-time=3600
```

Scheduled jobs (UTC):

| Job | Frequency |
| --- | --- |
| Compliance deadline reminders | Hourly |
| Daily backup | 02:00 |
| Subscription usage notices | Daily |
| Pending subscription plan changes | Daily |

## Updates

```bash
php artisan beacon:backup --verify
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

## Routine checks

- `/up` returns 200.
- Technical admin reviews `/operations/security` and `/operations/backups`.
- `php artisan queue:failed` is empty; retry with `php artisan queue:retry all`.
- Free disk space for documents and backups.
- `storage/logs/laravel.log` for errors.

## Credential transfer

Hand over hosting, database, mail, AI provider, `APP_KEY` and `BEACON_BACKUP_KEY` through a password manager or another encrypted channel. Never send them in the repository or plain email. Rotate passwords after handover and record who received access.

## Development checks

```bash
npx tsc --noEmit
npm test
npm run build
php artisan test
```
