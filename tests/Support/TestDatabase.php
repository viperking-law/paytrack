<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Database;
use App\Helpers\Config;
use PDO;
use RuntimeException;

final class TestDatabase
{
    public static function connection(): PDO
    {
        if (Config::get('app.env') === 'production') {
            throw new RuntimeException('Refusing to access test database in production.');
        }

        $testDb = (string) Config::get('database.test_database', 'paytrack_test');
        if (!str_ends_with($testDb, '_test')) {
            throw new RuntimeException("Test database name must end in '_test'.");
        }

        return Database::connection($testDb);
    }

    public static function clean(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ([
            'uploaded_documents',
            'reminders',
            'reminder_templates',
            'reminder_schedules',
            'payments',
            'invoice_tax_summaries',
            'invoice_items',
            'invoices',
            'invoice_sequences',
            'customers',
            'audit_logs',
            'business_vat_profiles',
            'renewal_requests',
            'subscription_history',
            'subscriptions',
            'business_settings',
            'business_members',
            'businesses',
            'rate_limits',
            'password_reset_tokens',
            'email_verification_tokens',
            'users',
        ] as $table) {
            $pdo->exec("TRUNCATE TABLE {$table}");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
