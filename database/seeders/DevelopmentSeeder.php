<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Logger;
use App\Helpers\Config;
use App\Helpers\RateLimiter;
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
use App\Services\TaxService;
use App\Services\VatProfileService;
use PDO;
use RuntimeException;

final class DevelopmentSeeder
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function run(): void
    {
        if (Config::get('app.env') === 'production') {
            throw new RuntimeException('DevelopmentSeeder refuses to run in production environment.');
        }

        // Idempotency check
        $existing = $this->pdo->prepare("SELECT id FROM businesses WHERE name = 'BrightClean Services' LIMIT 1");
        $existing->execute();
        if ($existing->fetch()) {
            return;
        }

        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $audit = new AuditService($this->pdo);
        $userRepo = new UserRepository($this->pdo);
        $bizRepo = new BusinessRepository($this->pdo);
        $custRepo = new CustomerRepository($this->pdo);
        $invRepo = new InvoiceRepository($this->pdo);
        $subRepo = new SubscriptionRepository($this->pdo);
        $vatRepo = new VatProfileRepository($this->pdo);
        $money = new MoneyService();
        $entitlement = new EntitlementService($this->pdo);

        $auth = new AuthService($this->pdo, $userRepo, $bizRepo, new EmailService($logger, static function (): void {}), new RateLimiter($this->pdo), $audit);
        $adminService = new AdminService($this->pdo, $audit);
        $vatService = new VatProfileService($this->pdo, $vatRepo, $audit);
        $invService = new InvoiceService($this->pdo, $money, new TaxService($money), $entitlement, $invRepo, $custRepo, $bizRepo, $vatRepo, $audit);
        $payService = new PaymentService($this->pdo, $money, $entitlement, $audit);

        // Ensure a seed admin exists
        $adminRow = $userRepo->findByEmail('seed-admin@paytrack.local');
        if ($adminRow === null) {
            $this->pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role, is_active, email_verified_at)
                 VALUES ('Seed Admin', 'seed-admin@paytrack.local', :hash, 'admin', 1, UTC_TIMESTAMP())"
            )->execute(['hash' => password_hash('SeedAdm1n!Pass#2026', PASSWORD_DEFAULT)]);
            $adminId = (int) $this->pdo->lastInsertId();
        } else {
            $adminId = (int) $adminRow['id'];
        }

        $plansByCode = [];
        foreach ($subRepo->listAllPlans() as $p) {
            $plansByCode[(string) $p['code']] = (int) $p['id'];
        }

        $tenants = [
            ['owner' => 'Emma de Vries', 'email' => 'emma@brightclean.nl', 'biz' => 'BrightClean Services', 'plan' => 'starter', 'customers' => 3],
            ['owner' => 'Lucas Bakker', 'email' => 'lucas@pixelcraft.nl', 'biz' => 'PixelCraft Digital', 'plan' => 'professional', 'customers' => 4],
            ['owner' => 'Sander Visser', 'email' => 'sander@buildright.nl', 'biz' => 'BuildRight Contractors', 'plan' => 'business', 'customers' => 4],
        ];

        $bizData = [];
        foreach ($tenants as $t) {
            $reg = $auth->register($t['owner'], $t['email'], 'SeedUser!Pass#2026', $t['biz']);
            $this->pdo->prepare('UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $reg['user_id']]);

            $adminService->assignPlan($adminId, $reg['business_id'], $plansByCode[$t['plan']], '2026-01-01', '2028-12-31', 'Seeded plan');
            $bizRepo->updateBusinessDetails($reg['business_id'], [
                'name' => $t['biz'],
                'legal_name' => $t['biz'] . ' B.V.',
                'kvk_number' => '87654321',
                'vat_number' => 'NL001234567B01',
                'address_line1' => 'Herengracht 100',
                'postal_code' => '1015BS',
                'city' => 'Amsterdam',
                'timezone' => 'Europe/Amsterdam',
            ]);
            $vatService->createProfile($reg['business_id'], $reg['user_id'], 'user', [
                'profile_type' => 'standard',
                'vat_number' => 'NL001234567B01',
                'effective_from' => '2026-01-01',
            ]);

            $customerIds = [];
            for ($c = 1; $c <= $t['customers']; $c++) {
                $customerIds[] = $custRepo->create($reg['business_id'], [
                    'name' => "{$t['biz']} Client {$c}",
                    'email' => "client{$c}@" . str_replace(' ', '', strtolower($t['biz'])) . '.nl',
                    'address_line1' => "Straat {$c}",
                    'postal_code' => '1011AB',
                    'city' => 'Amsterdam',
                ]);
            }
            $bizData[$t['plan']] = ['reg' => $reg, 'customers' => $customerIds];
        }

        $today = gmdate('Y-m-d');
        $pastDue = gmdate('Y-m-d', strtotime('-14 days'));
        $pastIssue = gmdate('Y-m-d', strtotime('-28 days'));

        // Seed all required invoice states across the businesses:
        // 1. Draft (BrightClean - Starter)
        $bc = $bizData['starter'];
        $invService->createDraft($bc['reg']['business_id'], $bc['reg']['user_id'], [
            'customer_id' => $bc['customers'][0],
            'supply_date' => $today,
        ], [['description' => 'Office deep clean (Draft)', 'quantity' => '1', 'unit_price' => '200.00', 'vat_code' => 'NL_STANDARD_21']]);

        // 2. Sent (BrightClean - Starter)
        $bcSent = $invService->createDraft($bc['reg']['business_id'], $bc['reg']['user_id'], [
            'customer_id' => $bc['customers'][1],
            'supply_date' => $today,
        ], [['description' => 'Monthly cleaning', 'quantity' => '1', 'unit_price' => '300.00', 'vat_code' => 'NL_STANDARD_21']]);
        $invService->issue($bc['reg']['business_id'], $bcSent, $bc['reg']['user_id'], 'user', $today, gmdate('Y-m-d', strtotime('+14 days')));

        // 3. Paid & 4. Partially Paid (PixelCraft - Professional)
        $pc = $bizData['professional'];
        $pcPaid = $invService->createDraft($pc['reg']['business_id'], $pc['reg']['user_id'], [
            'customer_id' => $pc['customers'][0],
            'supply_date' => $today,
        ], [['description' => 'Website redesign', 'quantity' => '1', 'unit_price' => '1000.00', 'vat_code' => 'NL_STANDARD_21']]);
        $invService->issue($pc['reg']['business_id'], $pcPaid, $pc['reg']['user_id'], 'user', $today, gmdate('Y-m-d', strtotime('+14 days')));
        $payService->recordPayment($pc['reg']['business_id'], $pcPaid, $pc['reg']['user_id'], 'user', '1210.00', $today);

        $pcPartial = $invService->createDraft($pc['reg']['business_id'], $pc['reg']['user_id'], [
            'customer_id' => $pc['customers'][1],
            'supply_date' => $today,
        ], [['description' => 'SEO retainer', 'quantity' => '1', 'unit_price' => '500.00', 'vat_code' => 'NL_STANDARD_21']]);
        $invService->issue($pc['reg']['business_id'], $pcPartial, $pc['reg']['user_id'], 'user', $today, gmdate('Y-m-d', strtotime('+14 days')));
        $payService->recordPayment($pc['reg']['business_id'], $pcPartial, $pc['reg']['user_id'], 'user', '300.00', $today);

        // 5. Overdue & 6. Cancelled (BuildRight - Business)
        $br = $bizData['business'];
        $brOverdue = $invService->createDraft($br['reg']['business_id'], $br['reg']['user_id'], [
            'customer_id' => $br['customers'][0],
            'supply_date' => $pastIssue,
        ], [['description' => 'Foundation repair', 'quantity' => '1', 'unit_price' => '2000.00', 'vat_code' => 'NL_STANDARD_21']]);
        $invService->issue($br['reg']['business_id'], $brOverdue, $br['reg']['user_id'], 'user', $pastIssue, $pastDue);

        $brCancelled = $invService->createDraft($br['reg']['business_id'], $br['reg']['user_id'], [
            'customer_id' => $br['customers'][1],
            'supply_date' => $today,
        ], [['description' => 'Cancelled quote', 'quantity' => '1', 'unit_price' => '400.00', 'vat_code' => 'NL_STANDARD_21']]);
        $invService->issue($br['reg']['business_id'], $brCancelled, $br['reg']['user_id'], 'user', $today, gmdate('Y-m-d', strtotime('+14 days')));
        $invService->cancel($br['reg']['business_id'], $brCancelled, $br['reg']['user_id'], 'user', 'Cancelled by mutual agreement');
    }
}
