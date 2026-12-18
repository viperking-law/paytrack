<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Logger;
use App\Models\InvoiceRepository;
use App\Models\ReminderRepository;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\EntitlementService;
use App\Services\MoneyService;
use App\Services\ReminderService;
use App\Services\ReportService;
use App\Services\UploadService;
use Database\Seeders\DevelopmentSeeder;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\TestDatabase;
use Tests\Support\TestRunner;

final class AutomationAndReportingTest
{
    public function testSeederIdempotencyAndReportReconciliation(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);

        $seeder = new DevelopmentSeeder($pdo);
        $seeder->run();
        // Idempotent second run
        $seeder->run();

        $bizCount = (int) $pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
        $custCount = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
        TestRunner::assertSame(3, $bizCount);
        TestRunner::assertTrue($custCount >= 10, 'Expected at least 10 seeded customers.');

        // Reconcile PixelCraft Digital report to seeded invoices/payments:
        // Paid invoice: 1000 + 21% = 1210.00 (paid 1210.00)
        // Partial invoice: 500 + 21% = 605.00 (paid 300.00, balance 305.00)
        $pcId = (int) $pdo->query("SELECT id FROM businesses WHERE name = 'PixelCraft Digital' LIMIT 1")->fetchColumn();
        $reportService = new ReportService($pdo, new MoneyService(), new EntitlementService($pdo));
        $summary = $reportService->generateSummary($pcId, 'this_year', 'Europe/Amsterdam');

        TestRunner::assertSame('1815.00', $summary['invoiced_total']);
        TestRunner::assertSame('1510.00', $summary['received_total']);
        TestRunner::assertSame('305.00', $summary['outstanding_total']);
    }

    public function testRemindersStarterBlockedAndDuplicatesPrevented(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        (new DevelopmentSeeder($pdo))->run();

        $sentLog = [];
        $logger = new Logger(dirname(__DIR__, 2) . '/storage/logs');
        $emailService = new EmailService($logger, static function (string $to, string $name, string $subject, string $body, array $meta) use (&$sentLog): void {
            $sentLog[] = ['to' => $to, 'subject' => $subject, 'meta' => $meta];
        });

        $reminderService = new ReminderService(
            $pdo,
            new EntitlementService($pdo),
            new InvoiceRepository($pdo),
            new ReminderRepository($pdo),
            $emailService,
            new AuditService($pdo)
        );

        // Starter business: manual reminder allowed, scheduled schedule blocked
        $bc = $pdo->query("SELECT b.id AS biz_id, bm.user_id FROM businesses b INNER JOIN business_members bm ON bm.business_id = b.id WHERE b.name = 'BrightClean Services' LIMIT 1")->fetch();
        $bcSentInvId = (int) $pdo->query("SELECT id FROM invoices WHERE business_id = {$bc['biz_id']} AND status = 'sent' LIMIT 1")->fetchColumn();

        $reminderService->sendManualReminder((int) $bc['biz_id'], $bcSentInvId, (int) $bc['user_id'], 'user', 'manual_1');
        TestRunner::assertSame(1, count($sentLog));

        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $reminderService->configureSchedule((int) $bc['biz_id'], (int) $bc['user_id'], 'overdue_7d', 7, true)
        );

        // Force-insert a schedule row for Starter to prove cron layer ALSO blocks Starter!
        $pdo->prepare("INSERT INTO reminder_schedules (business_id, stage_key, days_after_due, is_active) VALUES (:biz, 'overdue_1d', 1, 1)")
            ->execute(['biz' => $bc['biz_id']]);

        // Business plan (BuildRight) has an overdue invoice (due -14 days) and a cancelled invoice
        $br = $pdo->query("SELECT b.id AS biz_id, bm.user_id FROM businesses b INNER JOIN business_members bm ON bm.business_id = b.id WHERE b.name = 'BuildRight Contractors' LIMIT 1")->fetch();
        $reminderService->configureSchedule((int) $br['biz_id'], (int) $br['user_id'], 'overdue_7d', 7, true);

        $sentLog = [];
        $run1 = $reminderService->processScheduledReminders(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        TestRunner::assertSame(1, $run1['sent'], 'Only BuildRight overdue invoice should be reminded; Starter skipped and cancelled excluded.');
        TestRunner::assertSame(1, $run1['skipped_entitlement']);

        // Second run must send 0 (duplicate prevented by unique (invoice_id, stage_key))
        $run2 = $reminderService->processScheduledReminders(new DateTimeImmutable('now', new DateTimeZone('UTC')));
        TestRunner::assertSame(0, $run2['sent']);
        TestRunner::assertSame(1, $run2['skipped_duplicate']);
    }

    public function testUploadValidationAndTenantIsolation(): void
    {
        $pdo = TestDatabase::connection();
        TestDatabase::clean($pdo);
        (new DevelopmentSeeder($pdo))->run();

        $pc = $pdo->query("SELECT b.id AS biz_id, bm.user_id FROM businesses b INNER JOIN business_members bm ON bm.business_id = b.id WHERE b.name = 'PixelCraft Digital' LIMIT 1")->fetch();
        $brId = (int) $pdo->query("SELECT id FROM businesses WHERE name = 'BuildRight Contractors' LIMIT 1")->fetchColumn();

        $uploadService = new UploadService(
            $pdo,
            new EntitlementService($pdo),
            new AuditService($pdo),
            dirname(__DIR__, 2) . '/storage/uploads'
        );

        // Non-PDF rejected
        $txtFile = tempnam(sys_get_temp_dir(), 'pt_txt_');
        file_put_contents($txtFile, 'not a pdf');
        TestRunner::assertThrows(
            InvalidArgumentException::class,
            static fn () => $uploadService->storePdf((int) $pc['biz_id'], (int) $pc['user_id'], 'user', [
                'name' => 'fake.pdf',
                'tmp_name' => $txtFile,
                'size' => filesize($txtFile),
                'error' => UPLOAD_ERR_OK,
            ])
        );
        @unlink($txtFile);

        // Valid PDF accepted
        $pdfFile = tempnam(sys_get_temp_dir(), 'pt_pdf_');
        file_put_contents($pdfFile, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
        $docId = $uploadService->storePdf((int) $pc['biz_id'], (int) $pc['user_id'], 'user', [
            'name' => 'receipt.pdf',
            'tmp_name' => $pdfFile,
            'size' => filesize($pdfFile),
            'error' => UPLOAD_ERR_OK,
        ]);
        @unlink($pdfFile);

        $downloaded = $uploadService->getDocumentForDownload((int) $pc['biz_id'], $docId);
        TestRunner::assertTrue(str_starts_with($downloaded['bytes'], '%PDF-'));

        // Cross-tenant download denied
        TestRunner::assertThrows(
            RuntimeException::class,
            static fn () => $uploadService->getDocumentForDownload($brId, $docId)
        );
    }
}
