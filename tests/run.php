<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\BootstrapChecks;
use App\Helpers\Config;
use App\Helpers\Env;
use App\Helpers\View;
use Tests\Feature\AdminAuthorizationTest;
use Tests\Feature\AuthAndVerificationTest;
use Tests\Feature\AutomationAndReportingTest;
use Tests\Feature\CoreBusinessTest;
use Tests\Feature\TenantIsolationTest;
use Tests\Support\TestRunner;
use Tests\Unit\EntitlementServiceTest;
use Tests\Unit\MoneyServiceTest;
use Tests\Unit\TaxServiceTest;

$basePath = dirname(__DIR__);
Env::load($basePath);
Config::init($basePath . '/config');
View::init($basePath . '/resources/views');

if (Config::get('app.env') === 'production') {
    fwrite(STDERR, "Refusing to run tests in production environment.\n");
    exit(1);
}

$testDb = (string) Config::get('database.test_database', 'paytrack_test');
if (!str_ends_with($testDb, '_test')) {
    fwrite(STDERR, "Refusing to run tests: TEST_DB_DATABASE must end in '_test'.\n");
    exit(1);
}

try {
    BootstrapChecks::requireBcMath();
} catch (\Throwable $e) {
    fwrite(STDERR, 'Environment check failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$runner = new TestRunner();
$exitCode = $runner->run([
    new MoneyServiceTest(),
    new TaxServiceTest(),
    new EntitlementServiceTest(),
    new AuthAndVerificationTest(),
    new TenantIsolationTest(),
    new AdminAuthorizationTest(),
    new CoreBusinessTest(),
    new AutomationAndReportingTest(),
]);

exit($exitCode);
