# PayTrack

PayTrack is a multi-tenant SaaS for freelancers, contractors, agencies, tutors, and small businesses. It manages customers, invoices, payments, automated payment reminders, reports, and subscriptions. Initial jurisdiction: Netherlands (`NL`).

## Stack

- **PHP**: 8.2+ (extensions: `pdo`, `pdo_mysql`, `mbstring`, `bcmath`, `dom`, `xml`, `gd`, `fileinfo`, `openssl`, `json`, `session`)
- **Database**: MySQL 8.0+ (InnoDB, `utf8mb4_unicode_ci`, UTC `DATETIME`)
- **Web Server**: Apache 2.4+ (`public/` document root)
- **Packages**: `phpmailer/phpmailer`, `dompdf/dompdf`, `vlucas/phpdotenv`
- **Frontend Assets**: Local vendored Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Chart.js 4.4.4 under `public/assets/vendor/` (no CDN)

## Monetary & Rounding Policy

- All monetary calculations use **BCMath** with decimal strings only (`App\Services\MoneyService`). PHP `float` and `int` inputs are rejected with `InvalidArgumentException`.
- Working scale is `4` decimal places; money scale is `2` decimal places.
- **Rounding**: Round half away from zero to 2 decimal places (`1.005 -> 1.01`, `1.004 -> 1.00`, `-1.005 -> -1.01`), applied at **line level only**:
  1. `line_subtotal = round(quantity × unit_price)`
  2. `line_discount = round(line_subtotal × (percent / 100))` or fixed amount, capped at `line_subtotal`
  3. `taxable_amount = line_subtotal − line_discount`
  4. `line_vat = round(taxable_amount × (rate / 100))`
  5. `line_total = taxable_amount + line_vat`
- Invoice totals are sums of rounded line values. VAT totals are grouped by treatment code and rate. No class other than `MoneyService` may round money.

## Setup

1. Copy `.env.example` to `.env` and configure `DB_*`, `TEST_DB_DATABASE` (must end in `_test`), and `MAIL_*`.
2. Install Composer dependencies: `composer install`
3. Run migrations:
   ```bash
   php scripts/migrate.php
   php scripts/migrate.php --test
   ```
4. Run unit tests:
   ```bash
   php tests/run.php
   ```
5. Seed development data (refuses `APP_ENV=production`):
   ```bash
   php scripts/seed.php
   ```
6. Create the first platform administrator (CLI only):
   ```bash
   php scripts/create_admin.php --name="Admin" --email="admin@example.com" --password="<min-12-chars>"
   ```

## Scheduled Jobs (Cron / Windows Task Scheduler)

- **Linux (`crontab -e`)**:
  ```cron
  */15 * * * * /usr/bin/php /path/to/paytrack/scripts/send_scheduled_reminders.php >> /path/to/paytrack/storage/logs/cron.log 2>&1
  0 1 * * * /usr/bin/php /path/to/paytrack/scripts/expire_subscriptions_sync.php >> /path/to/paytrack/storage/logs/cron.log 2>&1
  ```
- **Windows Task Scheduler (XAMPP)**:
  - Program/script: `C:\xampp\php\php.exe`
  - Arguments: `-f "C:\xampp\htdocs\paytrack\scripts\send_scheduled_reminders.php"` (every 15 minutes) and `expire_subscriptions_sync.php` (daily at 01:00 UTC).

## Production Hardening Checklist

- Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true` (HTTPS).
- Point Apache `DocumentRoot` to `public/` (`AllowOverride All` so `.htaccess` blocks internal directories).
- Ensure `bcmath`, `pdo_mysql`, `gd`, `fileinfo`, `mbstring`, `openssl`, `dom`, `xml` are enabled.
- Verify `storage/` is writable by the web server user and not web-accessible.
- Review [docs/dutch_tax_compliance.md](docs/dutch_tax_compliance.md) with a Dutch tax advisor before live invoicing.
