# PayTrack: Consolidated Development Prompt (Approved)

## 0. Working location (read first)

- Project folder: `/home/lorenzo/MyWorkspace/Pay Track`
- Write all project files directly into this folder. Do not write to a scratch or outputs copy.
- If the folder is read-only, stop and report it. Do not create a parallel copy.
- Before writing any code, list the folder. If it already contains files, read them first and build on them. Do not overwrite existing files without reporting what changed.
- Files already drafted in a previous session (to be verified, not trusted, and not yet run): `composer.json`, `.env.example`, `.gitignore`, `app/Services/MoneyService.php`, `database/migrations/001_identity.sql`. Re-check each against this prompt before relying on it.

## 1. Product

PayTrack is a multi-tenant SaaS for freelancers, contractors, agencies, tutors and small businesses. It manages customers, invoices, payments, automated payment reminders, reports and subscriptions. Build a real, working application, not a static prototype. Initial jurisdiction is the Netherlands.

## 2. Non-negotiable rules

1. Do not generate the whole application in one response. Build module by module, in the roadmap order.
2. Give complete, working code for every file, with its exact path and a short note on where it goes.
3. Never use PHP floats for money. Use BCMath and decimal strings only. The `bcmath` extension is mandatory and the app must refuse financial operations without it.
4. Every tenant-owned query is scoped by `business_id`. Never rely on frontend checks for access, ownership, roles, VAT values, plan limits or payment status.
5. Issued invoices are immutable. Corrections use void/credit workflows, never silent edits or deletes.
6. Never delete invoices, customers, payments, documents, PDFs, reminder history, reports or subscription history automatically.
7. No fake statistics. Sample data exists only in development seeders.
8. Do not claim legal compliance. Mark anything unverified as unverified.
9. Do not leave buttons or links non-functional. If a feature is not built, don't show it.
10. Never log passwords, tokens, SMTP credentials or payment credentials.
11. Stripe is excluded from the MVP. Subscriptions are assigned manually by administrators, but the design must allow Stripe to be added later without redesign.
12. Wait for my approval at each gate listed in section 9.

## 3. Stack

- PHP 8.2+ (targets 8.2 or newer), MySQL 8.0+, Apache 2.4+, Composer 2.x.
- PHP extensions: pdo, pdo_mysql, mbstring, bcmath, dom, xml, gd, fileinfo, openssl, json, session.
- Composer packages: `phpmailer/phpmailer`, `dompdf/dompdf`, `vlucas/phpdotenv`. No other packages without approval.
- Frontend: Bootstrap 5, Bootstrap Icons, Chart.js. Serve all from local files under `public/assets/vendor/` with pinned, documented versions. No CDN.
- Plain PDO with prepared statements. No full framework.
- Targets native Linux LAMP and XAMPP where practical. No hardcoded paths.

## 4. Project structure

```
paytrack/
├── app/
│   ├── Controllers/   Auth/, Dashboard/, Settings/, Subscription/, Admin/
│   ├── Models/        Repositories (always business_id-scoped)
│   ├── Services/      MoneyService, TaxService, VatProfileService, EntitlementService,
│   │                  SubscriptionService, SubscriptionLimitService, InvoiceService,
│   │                  PaymentService, ReminderService, EmailService, AuthService,
│   │                  AuditService, PdfService (Phase 2)
│   ├── Middleware/    SessionMiddleware, CsrfMiddleware, AuthMiddleware, GuestMiddleware,
│   │                  EmailVerifiedMiddleware, TenantMiddleware, SubscriptionMiddleware,
│   │                  AdminMiddleware
│   ├── Helpers/       RateLimiter, Redactor, Token, Csrf, View, Validator, Config, Env
│   └── Core/          Application, Router, Database, Logger, BootstrapChecks
├── config/            app.php, database.php, mail.php, session.php, plans.php (no secrets)
├── database/
│   ├── migrations/    ordered .sql files (001_identity.sql, ...)
│   └── seeders/       DevelopmentSeeder.php (refuses production)
├── docs/              dutch_tax_compliance.md (required before Phase 2)
├── public/            index.php, .htaccess, assets/{css,js,vendor}
├── resources/views/   layouts, partials, auth, dashboard, invoices, customers, payments,
│                      reminders, reports, settings, subscription, admin
├── routes/            web.php, admin.php
├── scripts/           send_scheduled_reminders.php, expire_subscriptions_sync.php,
│                      create_admin.php, seed.php
├── storage/           logs/, invoices/, uploads/ (not web-accessible)
├── tests/             Unit/, Feature/, Support/
├── vendor/            Composer (generated)
├── .env               never committed
├── .env.example
├── .gitignore
├── composer.json      PSR-4 "App\\" => "app/"
├── composer.lock
└── README.md
```

Naming: lowercase project directories. PascalCase class names matching filenames exactly. Namespace `App\`. Tables and columns in snake_case. Constants UPPER_SNAKE_CASE. Linux is case-sensitive, so every reference must match the file name exactly.

## 5. Authentication and access

**Registration:** validate input, password minimum 12 characters, not equal to the email, not on a common-password list. Hash with `password_hash()`, verify with `password_verify()`. Create the user with `role = 'user'` and `email_verified_at = NULL`. Create the business and owner membership in one transaction. Issue a verification token and send the email.

**Tokens:** `random_bytes(32)`. Store only the SHA-256 hash. Verification tokens expire after 24 hours. Password reset tokens expire after 60 minutes. Tokens are single use.

**Resend:** a new token invalidates all earlier unused tokens for that user. Limit to one resend per 60 seconds and five per hour. Forgot-password and resend responses are identical whether or not the email exists.

**Login:** rate-limit by IP and by email. After 5 failures for users, lock for 15 minutes. After a successful login, call `session_regenerate_id(true)`. Cookies are `HttpOnly`, `Secure` on HTTPS, and `SameSite=Lax`. Session idle timeout 30 minutes, absolute timeout 12 hours.

**Password reset:** a successful reset invalidates open reset tokens and all sessions for that user through `users.sessions_valid_after`.

**Verification gate:** unverified users may register, log in and out, use the verification page, resend, reset password, and view or edit basic profile details. They cannot create, issue or send invoices, send reminders, upload business documents, or use core financial operations. Enforce this in the middleware and in the services.

**Roles:** `users.role` is `user` or `admin`. No HTTP endpoint or form may set `role`. The first admin is created with `scripts/create_admin.php` (CLI only). Other admins are promoted by an existing admin. Users cannot promote themselves. The last admin cannot be demoted. `AdminMiddleware` reads role, `is_active` and `sessions_valid_after` from the database on every request.

**Admin login:** 3 failures, then a 30-minute lock. Idle timeout 15 minutes. Design the flow so 2FA can be added later.

## 6. Subscriptions and entitlements

**Plans:** Starter €5/month (10 active invoices, manual reminders only); Professional €12/month (unlimited invoices, scheduled reminders, PDF branding, uploads, reports); Business €25/month (everything in Professional, plus team members, advanced reports, advanced reminder configuration and templates). PDFs are available on all plans.

**States, computed from dates in UTC and the business timezone:**
- `pending`: before `starts_at`. Issues nothing.
- `active`: within the term.
- `active_cancelling`: user cancelled, still within the term. Features stay on until `ends_at`.
- `expired`: `ends_at` has passed. The plan stays as assigned. Never falls back to Starter.
- `suspended`: administrator action, immediate.

The stored `status` is for display and reporting. Entitlement checks use dates and the stored status together. A daily sync script may write `expired`, but the entitlement check does not depend on it.

**Expired and suspended business rules:**
- Still allowed for expired: dashboard, viewing invoices, customers, payments and reminder history, downloading existing PDFs, viewing and exporting reports, recording and voiding payments on existing invoices, editing customer details and permitted payment references and notes.
- Blocked for expired: creating or issuing invoices, sending invoices or reminders, scheduled reminders, premium features, any new document that depends on an active subscription.
- Suspended (subscription): read-only on records. No payments. No sending. No issuing.
- Account suspended (administrative, `businesses.account_status`): blocks all business access, but records are preserved.
- Cancellation (user, at period end) and suspension (admin, immediate) are different actions with different audit entries.

**Renewal request:** a `renewal_requests` row, visible to admins. It is not a payment. Expired banners show: the spec's example text; "Contact administrator" (uses `SUPPORT_EMAIL`); "View subscription details"; "Request renewal".

**Enforcement:** routes declare a feature through `SubscriptionMiddleware`. Services call `EntitlementService::require()` as the authoritative check. Cron calls the same service per business and per invoice. Lock the subscription row during issuance and reminder claims.

**Downgrade:** data is never deleted. Existing invoices, payments, PDFs, reminder history and settings stay. New issuance is blocked while the active count is above the Starter limit. Reminder schedules are kept but not executed.

**Active invoice limit (Starter, 10):** active = `sent`, `partially_paid`, or overdue (derived). Draft, paid and cancelled do not count. Count and issue inside one transaction with a lock on the subscription row. Concurrent requests must not exceed the limit. The rejection message is: "You have reached the 10 active invoice limit on your Starter plan. Complete or cancel an outstanding invoice, or upgrade your subscription to continue."

**Admin subscription powers:** view businesses, search, view profiles and subscription history; assign and change plans; set start and expiry dates; suspend and reactivate subscriptions and accounts; view relevant audit records. Admins cannot see invoice line items, customer lists or payment details by default. Support access, if ever added, must be explicit, time-limited and logged. It is not part of Phase 1.

## 7. Money, tax and invoices

**MoneyService:** decimal strings only. Floats are rejected with an exception. Working scale 4, money scale 2. Operations: add, sub, mul, div, compare, isZero, isNegative, min, max, round, roundMoney, format (display only). Startup check fails if BCMath is missing.

**Rounding (single policy, documented in the README):** round half away from zero to 2 decimal places, applied at line level only. Line subtotal = round(quantity × unit price). Line discount = round(subtotal × percent) or a fixed amount, capped at subtotal. Taxable = subtotal − discount. Line VAT = round(taxable × rate). Line total = taxable + VAT. Invoice totals are sums of rounded line values. VAT totals are grouped by treatment and rate. No other class may round money.

**Precision:** amounts `DECIMAL(15,2)`, unit prices `DECIMAL(15,4)`, quantities `DECIMAL(12,3)`, rates `DECIMAL(7,4)`.

**VAT treatments:** `NL_STANDARD_21` (21%), `NL_REDUCED_9` (9%), `NL_ZERO_0` (0%, zero-rated), `NL_EXEMPT` (general exemption), `NL_KOR_EXEMPT` (KOR), `NL_REVERSE_CHARGE`. These live in the `vat_rates` table, not in code. Each is a distinct treatment. Zero-rated, exempt, KOR and reverse charge must not be conflated.

**Business VAT profiles** (periodic, non-overlapping, in `business_vat_profiles`):
- `standard`: may use standard, reduced and zero codes. Requires a VAT number.
- `kor`: qualifying lines must use `NL_KOR_EXEMPT` at rate 0. Ordinary VAT codes are rejected. Requires explicit confirmation that the business participates, that the effective date is known, and that it understands it must not charge VAT under the scheme. Confirmation text version is recorded. KOR is never inferred from turnover. Reverse charge is rejected under KOR for the MVP.
- `exempt`: uses `NL_EXEMPT` with an explanatory statement. Ordinary VAT codes rejected.
- An invoice has one profile. Profile is resolved by supply date (pending verification; see section 10).

**Backend validation:** reject treatments not permitted under the profile. Take rates from the catalogue, never from the form. Reject mixed profiles on one invoice. Frontend VAT values are discarded.

**Snapshots at issuance (same transaction as the number):** profile and KOR details, each line's treatment and rate, `invoice_tax_summaries`, the printed tax statement, and seller and customer data. After issuance these never change. Changing profile or customer data later must not alter stored or PDF values.

**Invoice numbering:** gapless per business per fiscal year, using `invoice_sequences` locked with `FOR UPDATE`. Numbers are assigned only at issuance. Draft invoices have no number.

**Invoice statuses:** draft, sent, partially_paid, paid, cancelled. Overdue is derived: balance > 0 and due date before today in the business timezone.

**Payments:** record inside a transaction with the invoice row locked. Reject amounts above the remaining balance (no overpayment in MVP). Balance = total − sum of recorded payments, in BCMath. Status is `paid` only when the balance is exactly zero. Void instead of editing. Only `transaction_ref` and `notes` may be edited in place, and each edit is audited. `balance_due` must match a recomputation from payments in tests.

**Statements:** Dutch tax and legal wording (KOR exemption text, exempt text, reverse charge text, mandatory invoice fields) is unverified until `docs/dutch_tax_compliance.md` is complete. Use placeholder wording marked as "PENDING VERIFICATION" in the code, and do not ship it as final.

## 8. Audit, security and data

- `audit_logs` is append-only. Record: invoice issuance and cancellation, payment creation and voiding, subscription assignment and changes, suspension and reactivation, account suspension and reactivation, business settings changes by admins, admin access denials, and role changes. Store actor, role, action, entity, before and after values (redacted), IP and user agent.
- `subscription_history` is append-only.
- Passwords, tokens, SMTP credentials and secrets are never logged or audited. A `Redactor` helper strips them.
- CSRF token on every state-changing request. Sessions use secure cookie flags and regeneration.
- Uploads (later phase): check MIME with `finfo`, verify the PDF signature, cap size at 10 MB, random stored names, served only through an authenticated controller. Store under `storage/uploads/`.
- `.htaccess` blocks direct access to `app/`, `config/`, `storage/`, `scripts/`, `tests/`, `vendor/`, `database/`, `.env`.
- Dompdf: remote resource loading disabled. Render only local assets.
- Secure error handling: no stack traces when `APP_DEBUG=false`.

## 9. Database

Conventions: `BIGINT UNSIGNED` primary keys. InnoDB. `utf8mb4`. Timestamps `DATETIME` UTC. Business dates `DATE`. Foreign keys with `RESTRICT` for financial records. Every tenant table carries `business_id`.

Core tables: `users`, `email_verification_tokens`, `password_reset_tokens`, `rate_limits`, `businesses` (with `account_status`), `business_members`, `plans`, `subscriptions`, `subscription_history`, `renewal_requests`, `vat_rates`, `business_vat_profiles`, `customers`, `invoice_sequences`, `invoices`, `invoice_items`, `invoice_tax_summaries`, `payments`, `reminder_schedules`, `reminder_templates`, `reminders` (unique on `invoice_id` plus `stage_key`), `uploaded_documents`, `business_settings`, `audit_logs`.

Migration 001 (`identity`) exists. Create the rest as ordered migrations, each one reviewed before the next.

## 10. Open items and defaults (adopted unless changed)

1. VAT regime determined by supply date. Verification pending.
2. Pending subscriptions issue nothing until `starts_at`.
3. Suspended businesses cannot record payments. Records stay viewable.
4. Two status fields: `businesses.account_status` and `subscriptions.status`.
5. `renewal_requests` table added.
6. Admins cannot see invoice or payment contents by default.
7. Admin login: 3 failures, 30-minute lock, 15-minute idle timeout.
8. Reverse charge rejected under KOR for the MVP.
9. Test database `paytrack_test`. Tests refuse to run unless `APP_ENV` is not `production` and the database name ends in `_test`.
10. Uploads in `storage/uploads/`, served through controllers.

**Unverified legal points (must be verified before Phase 2):** supply date vs. invoice date for the VAT regime; KOR entry and exit thresholds and timing; exact KOR, exempt and reverse-charge wording; mandatory invoice fields; numbering and credit note rules; retention period (commonly cited as 7 years, to be verified); electronic invoicing requirements. Sources: Belastingdienst and official Dutch government publications. Record each in `docs/dutch_tax_compliance.md` with URL, organisation, access date, implications and open questions.

## 11. Roadmap and gates

**1a. Foundation:** Composer install; `.env` loader; BCMath startup check; PDO factory; migrations (identity done; plans, subscriptions, history, VAT catalogue, VAT profiles, businesses, members, audit, renewal requests, rate limits); router; middleware pipeline; CSRF; session hardening; local Bootstrap, Icons and Chart.js; `MoneyService`; `TaxService`; `EntitlementService`. Unit tests for money, tax and entitlements.
*Gate A: unit tests pass; migrations apply cleanly to MySQL 8 from empty.*

**1b. Authentication and business setup:** register, verify, resend, login, logout, forgot and reset password, rate limiting, profile, business settings, VAT profile setup with KOR confirmation (placeholder wording until verified), `AdminMiddleware`, `scripts/create_admin.php`, dashboard shell with subscription banner.
*Gate B: auth and verification tests pass; two-tenant isolation tests pass.*

**1c. Admin:** dashboard, business search and profile, plan assignment, expiry dates, suspension and reactivation, audit views.
*Gate C: admin authorisation tests pass; admins cannot view invoice content by default.*

**Legal gate:** `docs/dutch_tax_compliance.md` complete and reviewed by me. Required before Phase 2.

**2. Core business:** customers; invoice drafts with line-level VAT; issuance with sequence, snapshots and limits; immutability; duplication; cancellation; payments with partial balances and voiding; PDF preview and download for all plans.
*Gate D: tax, payment, limit and PDF-equals-database tests pass.*

**3. Automation:** PHPMailer; invoice email with PDF; reminder schedules and templates; Starter manual reminders; cron script with claim-before-send; history.
*Gate E: duplicate test passes; Starter scheduled reminders blocked at both web and cron layers.*

**4. Reporting and uploads:** dashboard charts; five date ranges (this week, this month, last month, this year, custom); invoiced vs. received shown separately; CSV and PDF export; document uploads.
*Gate F: reports reconcile to seed data.*

**5. Subscription administration completion:** downgrade flow and notices; Business team invitations; admin 2FA design.

**6. Hardening:** security review, responsive and functional testing, index review with `EXPLAIN`, production checklist, Windows Task Scheduler notes.

## 12. Required tests

- Subscription: expiry boundary, timezone midnight, cancelled vs. expired, suspended overriding dates, renewal restores features, no fallback to Starter.
- Data preservation: expiry, downgrade and suspension leave all rows intact.
- Decimal arithmetic: half-up edge cases (1.005 → 1.01, 1.004 → 1.00, −1.005 → −1.01), repeated operations, float inputs rejected.
- VAT: 21%, 9% and 0% lines; exempt distinct from zero-rated; KOR zero VAT and statement; ordinary codes rejected under KOR; grouping by rate; historical snapshot unchanged after profile or customer changes.
- Payments: partial payments sum exactly; overpayment rejected; status transitions; balance reconciliation.
- Email verification: single use; expiry; resend invalidates old tokens; unverified users cannot issue.
- Admin: normal users denied; crafted `role` ignored; removing admin takes effect on next request; actions audited.
- Limits: at 10, 11th rejected; paid and cancelled release slots; drafts uncounted; concurrent requests cannot exceed limit.
- PDF: Starter, Professional and Business can generate and download; cross-tenant download denied; PDF totals equal database totals.
- Reminders: Starter manual allowed; Starter scheduled blocked; duplicates prevented; paid and cancelled excluded; history retained.
- Seeder: three fictional businesses (BrightClean Services – Starter, PixelCraft Digital – Professional, BuildRight Contractors – Business); at least 10 customers; invoice states covering draft, sent, paid, partial, overdue, cancelled; consistent balances; idempotent; refuses production.

Tests use an isolated database and never touch production data.

## 13. Deliverables per step

For each file: full path under the project folder, complete contents, placement note, and what to verify. At each gate, stop and report results. Do not proceed past a gate without approval.

## 14. First action

1. List `/home/lorenzo/MyWorkspace/Pay Track`. Report what exists.
2. If writable, create or update the Phase 1a files in that location.
3. If not writable, stop and report. Do not write elsewhere.
