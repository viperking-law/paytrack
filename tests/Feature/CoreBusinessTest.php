<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Logger;
use App\Helpers\Config;
use App\Helpers\RateLimiter;
use App\Helpers\View;
use App\Models\BusinessRepository;
use App\Models\CustomerRepository;
use App\Models\InvoiceRepository;
use App\Models\SubscriptionRepository;
use App\Models\UserRepository;
use App\Models\VatProfileRepository;
use App\Services\AdminService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\EmailService;
use App\Services\EntitlementService;
use App\Services\InvoiceService;
use App\Services\MoneyService;
use App\Services\PaymentService;
use App\Services\PdfService;
use App\Services\TaxService;
use App\Services\VatProfileService;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\TestDatabase;
use Tests\Support\TestRunner;

final class CoreBusinessTest
{
    /**
     * @return array{user_id: int, business_id: int, customer_id: int, admin_id: int}
     */
    private function bootstrapVerifiedTenant(\PDO $pdo, string $planCode = 'starter'): array
    {
        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $audit = new AuditService($pdo);
        $auth = new AuthService(
            $pdo,
            new UserRepository($pdo),
            new BusinessRepository($pdo),
            new EmailService($logger, static function (): void {}),
            new RateLimiter($pdo),
            $audit
        );

        $tenant = $auth->register('Owner', $planCode . '@example.com', 'Str0ng!Passphrase#2026', ucfirst($planCode) . ' BV');
        $pdo->prepare('UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE id = :id')
            ->execute(['id' => $tenant['user_id']]);

        // Create admin & assign requested plan
        $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
             VALUES ('Admin', :email, :hash, 'admin', 1, UTC_TIMESTAMP())"
        )->execute([
            'email' => 'admin-' . $planCode . '@example.com',
            'hash' => password_hash('Adm1n!Passphrase#2026', PASSWORD_DEFAULT),
        ]);
        $adminId = (int) $pdo->lastInsertId();

        $plans = (new SubscriptionRepository($pdo))->listAllPlans();
        $planId = (int) $plans[0]['id'];
        foreach ($plans as $p) {
            if ($p['code'] === $planCode) {
                $planId = (int) $p['id'];
                break;
            }
        }

        (new AdminService($pdo, $audit))->assignPlan($adminId, $tenant['business_id'], $planId, '2026-01-01', '2028-12-31');

        (new BusinessRepository($pdo))->updateBusinessDetails($tenant['business_id'], [
            'name' => ucfirst($planCode) . ' BV',
            'legal_name' => ucfirst($planCode) . ' Legal BV',
            'kvk_number' => '12345678',
            'vat_number' => 'NL123456789B01',
            'address_line1' => 'Keizersgracht 1',
            'postal_code' => '1015AA',
            'city' => 'Amsterdam',
            'timezone' => 'Europe/Amsterdam',
        ]);

        (new VatProfileService($pdo, new VatProfileRepository($pdo), $audit))->createProfile(
            $tenant['business_id'],
            $tenant['user_id'],
            'user',
            [
                'profile_type' => 'standard',
                'vat_number' => 'NL123456789B01',
                'effective_from' => '2026-01-01',
            ]
        );

        $customerId = (new CustomerRepository($pdo))->create($tenant['business_id'], [
            'name' => 'Acme NL BV',
            'email' => 'billing@acme.nl',
            'address_line1' => 'Damrak 10',
            'postal_code' => '1012LG',
            'city' => 'Amsterdam',
            'country_code' => 'NL',
        ]);

        return [
            'user_id' => $tenant['user_id'],
            'business_id' => $tenant['business_id'],
            'customer_id' => $customerId,
            'admin_id' => $adminId,
        ];
    }

    private function makeInvoiceService(\PDO $pdo): InvoiceService
    {
        $money = new MoneyService();
        return new InvoiceService(
            $pdo,
            $money,
            new TaxService($money),
            new EntitlementService($pdo),
            new InvoiceRepository($pdo),
            new CustomerRepository($pdo),
            new BusinessRepository($pdo),
            new VatProfileRepository($pdo),
            new AuditService($pdo)
        );
    }

    public function testIssuanceImmutabilitySnapshotsAndPdfMatchesDb(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $ctx = $this->bootstrapVerifiedTenant($pdo, 'starter');

        $invService = $this->makeInvoiceService($pdo);
        $invRepo = new InvoiceRepository($pdo);

        $draftId = $invService->createDraft($ctx['business_id'], $ctx['user_id'], [
            'customer_id' => $ctx['customer_id'],
            'supply_date' => '2026-06-15',
        ], [
            [
                'description' => 'Consulting',
                'quantity' => '2.000',
                'unit_price' => '100.0000',
                'vat_code' => 'NL_STANDARD_21',
            ],
            [
                'description' => 'Books',
                'quantity' => '1.000',
                'unit_price' => '50.0000',
                'vat_code' => 'NL_REDUCED_9',
            ],
        ]);

        $issued = $invService->issue($ctx['business_id'], $draftId, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29');
        TestRunner::assertSame('INV-2026-0001', $issued['invoice_number']);

        // Issued invoice is immutable
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $invService->updateDraft($ctx['business_id'], $draftId, $ctx['user_id'], [
                'customer_id' => $ctx['customer_id'],
                'supply_date' => '2026-06-15',
            ], [['description' => 'Hack', 'quantity' => '1', 'unit_price' => '1', 'vat_code' => 'NL_STANDARD_21']])
        );

        // Mutating customer and business after issuance must not alter snapshot or PDF
        (new CustomerRepository($pdo))->update($ctx['business_id'], $ctx['customer_id'], ['name' => 'Changed Customer Name']);
        (new BusinessRepository($pdo))->updateBusinessDetails($ctx['business_id'], ['name' => 'Changed Business Name']);

        $inv = $invRepo->findForBusiness($ctx['business_id'], $draftId);
        TestRunner::assertSame('250.00', $inv['subtotal']);
        TestRunner::assertSame('46.50', $inv['vat_total']);
        TestRunner::assertSame('296.50', $inv['total']);

        $pdfService = new PdfService($pdo, $invRepo, new EntitlementService($pdo), dirname(__DIR__, 2) . '/storage/invoices');
        $html = $pdfService->renderInvoiceHtml($ctx['business_id'], $inv);
        TestRunner::assertTrue(str_contains($html, 'Acme NL BV'), 'Snapshot customer name preserved in PDF.');
        TestRunner::assertFalse(str_contains($html, 'Changed Customer Name'), 'Mutated customer name must not leak into issued PDF.');
        TestRunner::assertTrue(str_contains($html, '296.50'), 'PDF total matches DB total.');

        $pdfBytes = $pdfService->getInvoicePdfBytes($ctx['business_id'], $draftId);
        TestRunner::assertTrue(str_starts_with($pdfBytes, '%PDF-'), 'Valid PDF generated on Starter plan.');

        // Cross-tenant PDF download denied
        $otherBizId = $ctx['business_id'] + 999;
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $pdfService->getInvoicePdfBytes($otherBizId, $draftId)
        );
    }

    public function testStarterActiveInvoiceLimitAndReleaseOnPayOrCancel(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $ctx = $this->bootstrapVerifiedTenant($pdo, 'starter');

        $invService = $this->makeInvoiceService($pdo);
        $payService = new PaymentService($pdo, new MoneyService(), new EntitlementService($pdo), new AuditService($pdo));

        $issuedIds = [];
        for ($i = 1; $i <= 10; $i++) {
            $id = $invService->createDraft($ctx['business_id'], $ctx['user_id'], [
                'customer_id' => $ctx['customer_id'],
                'supply_date' => '2026-06-15',
            ], [[
                'description' => "Item {$i}",
                'quantity' => '1',
                'unit_price' => '100.00',
                'vat_code' => 'NL_STANDARD_21',
            ]]);
            $invService->issue($ctx['business_id'], $id, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29');
            $issuedIds[] = $id;
        }

        // 11th draft is allowed (drafts uncounted), but issuing 11th is rejected
        $eleventh = $invService->createDraft($ctx['business_id'], $ctx['user_id'], [
            'customer_id' => $ctx['customer_id'],
            'supply_date' => '2026-06-15',
        ], [[
            'description' => 'Item 11',
            'quantity' => '1',
            'unit_price' => '100.00',
            'vat_code' => 'NL_STANDARD_21',
        ]]);

        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $invService->issue($ctx['business_id'], $eleventh, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29')
        );

        // Paying invoice #1 releases a slot -> 11th can now be issued
        $payService->recordPayment($ctx['business_id'], $issuedIds[0], $ctx['user_id'], 'user', '121.00', '2026-06-16');
        $res11 = $invService->issue($ctx['business_id'], $eleventh, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29');
        TestRunner::assertSame('INV-2026-0011', $res11['invoice_number']);

        // Cancelling invoice #2 also releases a slot
        $invService->cancel($ctx['business_id'], $issuedIds[1], $ctx['user_id'], 'user', 'Duplicate order');
        $twelfth = $invService->duplicate($ctx['business_id'], $eleventh, $ctx['user_id']);
        $res12 = $invService->issue($ctx['business_id'], $twelfth, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29');
        TestRunner::assertSame('INV-2026-0012', $res12['invoice_number']);
    }

    public function testPartialPaymentsOverpaymentRejectionAndVoiding(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        $ctx = $this->bootstrapVerifiedTenant($pdo, 'professional');

        $invService = $this->makeInvoiceService($pdo);
        $invRepo = new InvoiceRepository($pdo);
        $payService = new PaymentService($pdo, new MoneyService(), new EntitlementService($pdo), new AuditService($pdo));

        $invId = $invService->createDraft($ctx['business_id'], $ctx['user_id'], [
            'customer_id' => $ctx['customer_id'],
            'supply_date' => '2026-06-15',
        ], [[
            'description' => 'Service',
            'quantity' => '1',
            'unit_price' => '100.00',
            'vat_code' => 'NL_STANDARD_21',
        ]]);
        $invService->issue($ctx['business_id'], $invId, $ctx['user_id'], 'user', '2026-06-15', '2026-06-29');

        // Partial payment 50.00 -> balance 71.00
        $p1 = $payService->recordPayment($ctx['business_id'], $invId, $ctx['user_id'], 'user', '50.00', '2026-06-16');
        $inv = $invRepo->findForBusiness($ctx['business_id'], $invId);
        TestRunner::assertSame('partially_paid', $inv['status']);
        TestRunner::assertSame('71.00', $inv['balance_due']);

        // Overpayment rejected
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $payService->recordPayment($ctx['business_id'], $invId, $ctx['user_id'], 'user', '71.01', '2026-06-17')
        );

        // Final payment 71.00 -> paid
        $p2 = $payService->recordPayment($ctx['business_id'], $invId, $ctx['user_id'], 'user', '71.00', '2026-06-17');
        $inv = $invRepo->findForBusiness($ctx['business_id'], $invId);
        TestRunner::assertSame('paid', $inv['status']);
        TestRunner::assertSame('0.00', $inv['balance_due']);

        // Voiding p2 restores partially_paid and balance 71.00
        $payService->voidPayment($ctx['business_id'], $p2, $ctx['user_id'], 'user', 'Bounced transfer');
        $inv = $invRepo->findForBusiness($ctx['business_id'], $invId);
        TestRunner::assertSame('partially_paid', $inv['status']);
        TestRunner::assertSame('71.00', $inv['balance_due']);
    }
}
