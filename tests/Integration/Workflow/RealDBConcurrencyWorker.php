<?php

declare(strict_types=1);

/**
 * T014 — Service-Level Concurrency Worker
 *
 * Each worker process records a finance decision for its assigned transaction
 * using the actual FinanceSettlementService with real DB repositories and
 * independent database connections.
 *
 * Barrier synchronization ensures both workers start their settlement
 * decision at approximately the same time.
 *
 * Usage:
 *   scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyWorker.php <workerId> <txPublicId> <commandId>
 *
 * Example:
 *   scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyWorker.php 1 "conc-tx1-..." "conc-cmd-1"
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\SupersededDecisionAudit;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Persistence\NextcloudTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;
use Psr\Log\NullLogger;

require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryCommandResultRepository.php';
require_once '/var/www/html/custom_apps/pettycash/lib/Application/Workflow/SupersededDecisionAudit.php';

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $workerId = (int) ($argv[1] ?? 1);
$txPublicId = $argv[2] ?? '';
$commandId = $argv[3] ?? 'conc-cmd-' . $workerId;

if ($txPublicId === '') {
    echo "Usage: $argv[0] <workerId> <txPublicId> <commandId>\n";
    exit(1);
}

$barrierDir = '/tmp/kilo/conc-barrier';
@mkdir($barrierDir, 0777, true);
$readyFile = "$barrierDir/ready-$workerId";

echo "Worker $workerId: starting, tx=$txPublicId, cmd=$commandId\n";

// Bootstrap Nextcloud
$db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$session = \OCP\Server::get(IUserSession::class);
$actorUid = 'employee1';
$actingUser = $userManager->get($actorUid);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);
$userDirectory = new NextcloudUserDirectory($userManager);

// --- Repositories over real DB ---
$txManager = new NextcloudTransactionManager($db);
$revRepo = new \OCA\PettyCash\Infrastructure\Persistence\Expense\DbTransactionRevisionRepository($db, $userDirectory, $currentUser);
$txRepo = new \OCA\PettyCash\Infrastructure\Persistence\Expense\DbExpenseTransactionRepository($db, $userDirectory, $currentUser, $revRepo);
$sheetRepo = new \OCA\PettyCash\Infrastructure\Persistence\Expense\DbExpenseSheetRepository($db, $userDirectory, $currentUser);
$acctRepo = new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountRepository($db, $userDirectory, $currentUser);
$movRepo = new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountMovementRepository($db, $userDirectory, $currentUser);
$costCenterRepo = new \OCA\PettyCash\Infrastructure\Persistence\Configuration\DbCostCenterRepository($db, $userDirectory, $currentUser);
$roleRepo = new \OCA\PettyCash\Infrastructure\Persistence\Configuration\DbRoleAssignmentRepository($db, $userDirectory, $currentUser);
$decisionRepo = new \OCA\PettyCash\Infrastructure\Persistence\Workflow\DbWorkflowDecisionRepository($db, $userDirectory, $currentUser);
$currencyRepo = new \OCA\PettyCash\Infrastructure\Persistence\Configuration\DbCurrencyRepository($db, $userDirectory, $currentUser);

// --- Command result repository ---
$cmdResultRepo = new \OCA\PettyCash\Infrastructure\Persistence\Command\DbCommandResultRepository($db, $userDirectory, $currentUser);

// --- Idempotency service ---
$idempotency = new IdempotencyService($cmdResultRepo);

// --- Authorization service ---
$authService = new AuthorizationService();

// --- Currency ---
$irr = $currencyRepo->findByCode('IRR');

// --- Role assignment ---
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Finance, null, $now, null));

// --- Audit writer ---
$writer = new InMemoryAuditWriter();

// --- Superseded decision audit ---
$supersededAudit = new \OCA\PettyCash\Application\Workflow\SupersededDecisionAudit($writer, $txRepo, $txManager, new NullLogger());
$lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
@mkdir($lockDir, 0777, true);
$sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);

// --- Settlement service ---
$service = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

// --- Barrier: wait for both workers to be ready ---
file_put_contents($readyFile, microtime(true) . "\n");
echo "Worker $workerId: ready, waiting for barrier...\n";
$start = microtime(true);
while (!file_exists("$barrierDir/ready-1") || !file_exists("$barrierDir/ready-2")) {
    if (microtime(true) - $start > 30) {
        echo "Worker $workerId: barrier timeout\n";
        exit(1);
    }
    usleep(50000);
}
echo "Worker $workerId: barrier passed, starting settlement\n";

// Record the finance decision
try {
    $result = $service->recordDecision($txPublicId, Decision::Approve, '', $commandId, 0);
    echo "Worker $workerId: SUCCESS — movement=" . ($result->movement ? $result->movement->id : 'null') . "\n";
    file_put_contents("$barrierDir/result-$workerId", "SUCCESS: movement=" . ($result->movement ? $result->movement->id : 'null') . "\n");
} catch (\Throwable $e) {
    echo "Worker $workerId: ERROR — " . get_class($e) . ": " . $e->getMessage() . "\n";
    file_put_contents("$barrierDir/result-$workerId", "ERROR: " . get_class($e) . ": " . $e->getMessage() . "\n");
}

echo "Worker $workerId: done\n";
}
