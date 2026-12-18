# PayTrack Engineering & Decision Log

This document records architectural decisions, environment findings, and phase progress for future reference.

## Decisions Made

1. **Test Runner (Phase 1a)**: Since `PAYTRACK_CONSOLIDATED_PROMPT.md` restricts Composer packages to `phpmailer/phpmailer`, `dompdf/dompdf`, and `vlucas/phpdotenv` without additional approvals, we implemented a lightweight, zero-dependency PSR-4 unit test runner in `tests/Support/TestRunner.php` and `tests/run.php` that enforces the `_test` database name and non-production guards.
2. **PHPMailer Version Constraint**: `composer.json` uses `"phpmailer/phpmailer": "^6.9 || ^7.0"` because Composer 2.11 security advisory checks block unpatched 6.x versions and resolve cleanly to `phpmailer/phpmailer` `v7.4.1`.
3. **Frontend Vendor Pinning**: Bootstrap `5.3.3`, Bootstrap Icons `1.11.3`, and Chart.js `4.4.4` are vendored locally under `public/assets/vendor/` with zero CDN dependencies.
4. **Stripe-Ready Subscriptions**: `subscriptions` includes nullable `external_provider` and `external_subscription_id` columns so Stripe can be integrated post-MVP without schema redesign.
5. **Migration Tracking**: `scripts/migrate.php` creates and checks `schema_migrations` so ordered SQL migrations (`001_identity.sql`, `002_businesses_and_subscriptions.sql`, `003_vat_and_audit.sql`) apply idempotently from an empty MySQL 8 database.
6. **Strict Runtime Float Rejection (`MoneyService`)**: Monetary method parameters in `App\Services\MoneyService` are typed `mixed` and validated via `assertDecimalString()`, ensuring `float` and `int` inputs throw `InvalidArgumentException` even when called from files without `declare(strict_types=1)` (preventing silent PHP string coercion).

7. **EmailService Test Transport**: `App\Services\EmailService` accepts an optional callable `$testTransport` so feature tests can verify verification/reset token issuance without external SMTP or logging plaintext tokens.
8. **VAT Profile Placeholder Wording**: `App\Services\VatProfileService` marks KOR confirmation and exempt wording as `PENDING VERIFICATION` until `docs/dutch_tax_compliance.md` is completed at the Legal Gate.

## Phase Status

- **Phase 1a (Foundation) — Gate A PASSED**:
  - PHP 8.3.6 with `bcmath`, `pdo_mysql`, `gd` verified.
  - Migrations `001_identity.sql`, `002_businesses_and_subscriptions.sql`, `003_vat_and_audit.sql` applied cleanly to both `paytrack_test` and `paytrack`.
  - Unit tests (`php tests/run.php`): 11 passed, 0 failed.
- **Phase 1b (Authentication & Business Setup) — Gate B PASSED**:
  - Auth, email verification, rate limiting, password reset session invalidation, business/VAT settings, subscription banner, and `scripts/create_admin.php` implemented.
  - Full test suite (`php tests/run.php`): 16 passed, 0 failed (11 unit + 5 auth/verification/tenant-isolation feature tests).
- **Phase 1c (Admin) — Gate C PASSED**:
  - `AdminRepository` (explicitly excluding invoice content, customer lists, and payment details), `AdminService`, `AdminController`, admin views, and `/admin/*` routes behind `AdminMiddleware`.
  - Full test suite (`php tests/run.php`): 19 passed, 0 failed (including `AdminAuthorizationTest`: normal user denied & audited, plan assignment/suspension/reactivation, last-admin demotion guard).
- **Legal Gate — `docs/dutch_tax_compliance.md` READY FOR REVIEW**:
  - Researched all 7 required Dutch VAT & invoicing topics from Belastingdienst (`belastingdienst.nl`, accessed 2026-12-09) and documented implications and open questions.
- **Phase 2 (Core Business) — Gate D PASSED**:
  - Migration `004_core_business.sql`, `CustomerRepository`, `InvoiceRepository`, `PaymentRepository`, `InvoiceService`, `PaymentService`, `PdfService`, controllers, views, and routes implemented.
  - Full test suite (`php tests/run.php`): 22 passed, 0 failed (tax, snapshots, immutability, Starter 10-active-invoice limit + release on pay/cancel, partial payments, overpayment rejection, voiding, PDF-equals-DB & cross-tenant denial).
- **Phases 3–6 (Automation, Reporting, Uploads, Seeder, Hardening) — Gates E & F PASSED**:
  - Migration `005_automation_and_uploads.sql`, `ReminderService`, `ReportService`, `UploadService`, `DevelopmentSeeder`, cron scripts (`send_scheduled_reminders.php`, `expire_subscriptions_sync.php`), and `scripts/seed.php` implemented.
  - Full test suite (`php tests/run.php`): **25 passed, 0 failed** (including Gate E duplicate/Starter-cron-block tests, Gate F report reconciliation to seeded data, upload MIME/signature/tenant-isolation tests, and idempotent `DevelopmentSeeder`).
  - **Admin 2FA Design**: `AuthService` and `AdminMiddleware` isolate admin authentication (`3` failures / `30`-minute lock, `15`-minute idle timeout) so TOTP 2FA (`users.totp_secret_encrypted` + `$_SESSION['admin_2fa_verified_at']`) can be inserted between password verification and `AdminMiddleware` without altering tenant flows.
