<?php

declare(strict_types=1);

/**
 * T014 — Concurrent Recharge Worker
 *
 * Runs AccountService::charge() to recharge the account concurrently with a
 * settlement worker. Uses a file-based barrier for synchronization.
 *
 * Usage:
 *   scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyRechargeWorker.php <workerId> <accountPublicId> <amountMinor> <commandId>
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

use OCA\PettyCash\Application\Account\AccountPayloadFormatter;
use OCA\PettyCash\Application\Account\AccountService;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
use Psr\Log\NullLogger;

require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryCommandResultRepository.php';
require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryAdministratorCheck.php';
require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryAuditWriter.php';

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $workerId = (int) ($argv[1] ?? 1);
$accountPublicId = $argv[2] ?? '';
$amountMinor = (int) ($argv[3] ?? 200000);
$commandId = $argv[4] ?? 'conc-recharge-cmd';

if ($accountPublicId === '') {
    echo "Usage: $argv[0] <workerId> <accountPublicId> <amountMinor> <commandId>\n";
    exit(1);
}

$barrierDir = '/tmp/kilo/conc-barrier';
@mkdir($barrierDir, 0777, true);
$readyFile = "$barrierDir/ready-$workerId";

echo "Recharge worker $workerId: starting, account=$accountPublicId, amount=$amountMinor, cmd=$commandId\n";

// Bootstrap Nextcloud
$db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$session = \OCP\Server::get(IUserSession::class);
$actorUid = 'employee1';
$actingUser = $userManager->get($actorUid);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);
$userDirectory = new NextcloudUserDirectory($userManager);

// --- Repositories ---
$acctRepo = new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountRepository($db, $userDirectory, $currentUser);
$movRepo = new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountMovementRepository($db, $userDirectory, $currentUser);
$currencyRepo = new \OCA\PettyCash\Infrastructure\Persistence\Configuration\DbCurrencyRepository($db, $userDirectory, $currentUser);
$roleRepo = new \OCA\PettyCash\Infrastructure\Persistence\Configuration\DbRoleAssignmentRepository($db, $userDirectory, $currentUser);
$cmdResultRepo = new \OCA\PettyCash\Infrastructure\Persistence\Command\DbCommandResultRepository($db, $userDirectory, $currentUser);

// Save Finance role assignment for the actor
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Finance, null, $now, null));

// --- Idempotency service ---
$idempotency = new IdempotencyService($cmdResultRepo);

// --- Dependencies ---
$administrators = new \OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck();
$auditWriter = new InMemoryAuditWriter();
$payload = new AccountPayloadFormatter();
$sheetRead = new class implements \OCA\PettyCash\Application\Account\AccountSheetRead {
    public function contextsFor(string $viewerUid, array $sourceRevisionPublicIds): array { return []; }
};
$lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
@mkdir($lockDir, 0777, true);
$sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);

// --- AccountService ---
$service = new AccountService(
    $acctRepo, $movRepo, $currencyRepo, $roleRepo,
    $administrators, $idempotency, $currentUser, $payload, $sheetRead, $auditWriter,
    $sharedAdvisoryLock
);

// --- Barrier: wait for both workers to be ready ---
file_put_contents($readyFile, microtime(true) . "\n");
echo "Recharge worker $workerId: ready, waiting for barrier...\n";
$start = microtime(true);
while (!file_exists("$barrierDir/ready-1") || !file_exists("$barrierDir/ready-2")) {
    if (microtime(true) - $start > 30) {
        echo "Recharge worker $workerId: barrier timeout\n";
        exit(1);
    }
    usleep(50000);
}
echo "Recharge worker $workerId: barrier passed, starting charge\n";

// Read current lock version for expectedVersion
$account = $acctRepo->findByPublicId($accountPublicId);
$expectedVersion = $account->lockVersion;

try {
    $result = $service->charge(
        $actorUid,
        $accountPublicId,
        $amountMinor,
        'Concurrent recharge test',
        new DateTimeImmutable('now', new DateTimeZone('UTC')),
        $expectedVersion,
        $commandId
    );
    echo "Recharge worker $workerId: SUCCESS\n";
    file_put_contents("$barrierDir/recharge-result-$workerId", "SUCCESS\n");
} catch (\Throwable $e) {
    echo "Recharge worker $workerId: ERROR — " . get_class($e) . ": " . $e->getMessage() . "\n";
    file_put_contents("$barrierDir/recharge-result-$workerId", "ERROR: " . get_class($e) . ": " . $e->getMessage() . "\n");
}

echo "Recharge worker $workerId: done\n";
}
