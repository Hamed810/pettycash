<?php

declare(strict_types=1);

/**
 * T013 — Real Database Rollback After Financial Persistence
 *
 * Injects a failure AFTER aggregate movement persistence and account balance
 * update, then verifies complete rollback through fresh database reads.
 *
 * Uses real MariaDB (nextcloud_iso_test with migration 010600), real database
 * repositories, the actual NextcloudTransactionManager, and the actual
 * FinanceSettlementService.
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceSettlementRealDBPostWriteRollbackTest.php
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
use OCA\PettyCash\Application\Workflow\UnsettleableAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Expense\Repository\TransactionRevisionRepository;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Persistence\NextcloudTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\FailingAccountMovementRepository;
use OCA\PettyCash\Tests\TestDoubles\FailingAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\FailingExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\PersistingThenFailingAccountRepository;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;
use Psr\Log\NullLogger;

require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryCommandResultRepository.php';
require_once '/var/www/html/custom_apps/pettycash/lib/Application/Workflow/SupersededDecisionAudit.php';

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $failures = [];
    $passes = [];

function check(string $name, bool $condition, string $detail = ''): void {
    global $passes, $failures;
    if ($condition) {
        $passes[] = $name;
        echo "  PASS: $name" . ($detail ? " — $detail" : "") . "\n";
    } else {
        $failures[] = $name;
        echo "  FAIL: $name" . ($detail ? " — $detail" : "") . "\n";
    }
}

$db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$session = \OCP\Server::get(IUserSession::class);
$actorUid = 'employee1';
$actingUser = $userManager->get($actorUid);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);
$userDirectory = new NextcloudUserDirectory($userManager);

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

$cmdResultRepo = new \OCA\PettyCash\Infrastructure\Persistence\Command\DbCommandResultRepository($db, $userDirectory, $currentUser);
$idempotency = new IdempotencyService($cmdResultRepo);
$authService = new AuthorizationService();

$irr = $currencyRepo->findByCode('IRR');
check('IRR currency exists', $irr !== null);

$account = $acctRepo->findById(3106);
check('Account 3106 exists', $account !== null);
if ($account === null) { exit(1); }

if (!$account->active) {
    $account->active = true;
    $acctRepo->save($account);
}
check('Account is active', $account->active === true);

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Finance, null, $now, null));

$writer = new InMemoryAuditWriter();
$supersededAudit = new SupersededDecisionAudit($writer, $txRepo, $txManager, new NullLogger());
$lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
@mkdir($lockDir, 0777, true);
$sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);

$service = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

function insertSheet(string $publicId, string $title, string $ownerUid, int $accountDbId, int $currencyDbId, string $status, IDBConnection $db): int {
    $qb = $db->getQueryBuilder();
    $qb->insert('pettycash_sheets')
        ->values([
            'public_id' => $qb->createNamedParameter($publicId),
            'title' => $qb->createNamedParameter($title),
            'owner_uid' => $qb->createNamedParameter($ownerUid),
            'account_id' => $qb->createNamedParameter($accountDbId, IQueryBuilder::PARAM_INT),
            'currency_id' => $qb->createNamedParameter($currencyDbId, IQueryBuilder::PARAM_INT),
            'status' => $qb->createNamedParameter($status),
            'lock_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        ])
        ->executeStatement();
    return (int) $db->lastInsertId('pettycash_sheets');
}

function insertTransaction(string $publicId, int $sheetDbId, string $ownerUid, ?int $activeRevisionDbId, string $stage, string $status, ?string $finalOutcome, IDBConnection $db): int {
    $qb = $db->getQueryBuilder();
    $qb->insert('pettycash_transactions')
        ->values([
            'public_id' => $qb->createNamedParameter($publicId),
            'sheet_id' => $qb->createNamedParameter($sheetDbId, IQueryBuilder::PARAM_INT),
            'owner_uid' => $qb->createNamedParameter($ownerUid),
            'active_revision_id' => $qb->createNamedParameter($activeRevisionDbId, IQueryBuilder::PARAM_INT),
            'current_stage' => $qb->createNamedParameter($stage),
            'current_status' => $qb->createNamedParameter($status),
            'final_outcome' => $qb->createNamedParameter($finalOutcome),
            'lock_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
            'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
            'updated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        ])
        ->executeStatement();
    return (int) $db->lastInsertId('pettycash_transactions');
}

function insertRevision(string $publicId, int $transactionDbId, int $revisionNumber, string $expenseDate, int $amountMinor, string $description, string $createdBy, IDBConnection $db): int {
    $qb = $db->getQueryBuilder();
    $qb->insert('pettycash_transaction_revisions')
        ->values([
            'public_id' => $qb->createNamedParameter($publicId),
            'transaction_id' => $qb->createNamedParameter($transactionDbId, IQueryBuilder::PARAM_INT),
            'revision_number' => $qb->createNamedParameter($revisionNumber, IQueryBuilder::PARAM_INT),
            'expense_date' => $qb->createNamedParameter($expenseDate),
            'amount_minor' => $qb->createNamedParameter($amountMinor, IQueryBuilder::PARAM_INT),
            'description' => $qb->createNamedParameter($description),
            'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
            'created_by' => $qb->createNamedParameter($createdBy),
            'activated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        ])
        ->executeStatement();
    return (int) $db->lastInsertId('pettycash_transaction_revisions');
}

function insertDecision(string $publicId, int $transactionDbId, int $revisionDbId, string $stage, string $decision, string $explanation, string $actorUid, string $actorName, string $actorRole, string $commandId, IDBConnection $db): void {
    $qb = $db->getQueryBuilder();
    $qb->insert('pettycash_workflow_decisions')
        ->values([
            'public_id' => $qb->createNamedParameter($publicId),
            'transaction_id' => $qb->createNamedParameter($transactionDbId, IQueryBuilder::PARAM_INT),
            'revision_id' => $qb->createNamedParameter($revisionDbId, IQueryBuilder::PARAM_INT),
            'stage' => $qb->createNamedParameter($stage),
            'decision' => $qb->createNamedParameter($decision),
            'explanation' => $qb->createNamedParameter($explanation),
            'actor_uid' => $qb->createNamedParameter($actorUid),
            'actor_name' => $qb->createNamedParameter($actorName),
            'actor_role' => $qb->createNamedParameter($actorRole),
            'command_id' => $qb->createNamedParameter($commandId),
            'decided_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        ])
        ->executeStatement();
}

function cleanup(string $prefix, IDBConnection $db): void {
    $qb = $db->getQueryBuilder();
    $like = $qb->createNamedParameter($prefix . '-%');
    $qb->delete('pettycash_account_movements')->where($qb->expr()->like('sheet_public_id', $like))->executeStatement();
    $qb->delete('pettycash_transactions')->where($qb->expr()->like('public_id', $like))->executeStatement();
    $qb->delete('pettycash_transaction_revisions')->where($qb->expr()->like('public_id', $like))->executeStatement();
    $qb->delete('pettycash_sheets')->where($qb->expr()->like('public_id', $like))->executeStatement();
    $qb->delete('pettycash_command_results')->where($qb->expr()->like('command_id', $like))->executeStatement();
    $qb->delete('pettycash_workflow_decisions')->where($qb->expr()->like('command_id', $like))->executeStatement();
}

$runId = 'rollback-' . substr((string) Uuid::random(), 0, 8);

// Global cleanup
$qb = $db->getQueryBuilder();
$like = $qb->createNamedParameter($runId . '-%');
$qb->delete('pettycash_account_movements')->where($qb->expr()->like('sheet_public_id', $like))->executeStatement();
$qb->delete('pettycash_transactions')->where($qb->expr()->like('public_id', $like))->executeStatement();
$qb->delete('pettycash_transaction_revisions')->where($qb->expr()->like('public_id', $like))->executeStatement();
$qb->delete('pettycash_sheets')->where($qb->expr()->like('public_id', $like))->executeStatement();
$qb->delete('pettycash_command_results')->where($qb->expr()->like('command_id', $like))->executeStatement();
$qb->delete('pettycash_workflow_decisions')->where($qb->expr()->like('command_id', $like))->executeStatement();

echo "\n=== T013 Post-Financial-Write Rollback ===\n";

// Deactivate account for refusal test
$account->deactivateForDeletedOwner();
$acctRepo->save($account);

// Insert sheet and transaction
$sheetPublicId = "{$runId}-sheet";
$sheetDbId = insertSheet($sheetPublicId, 'Rollback Sheet', $actorUid, $account->dbId, 1639, 'OPEN', $db);

$txPublicId = "{$runId}-tx";
$txDbId = insertTransaction($txPublicId, $sheetDbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revPublicId = "{$runId}-rev";
$revDbId = insertRevision($revPublicId, $txDbId, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revDbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txDbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

insertDecision((string) Uuid::random(), $txDbId, $revDbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txDbId, $revDbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

$balanceBefore = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusBefore = $sheetRepo->findByPublicId($sheetPublicId)?->status;

try {
    $service->recordDecision($txPublicId, Decision::Approve, '', "{$runId}-cmd1", 0);
    check('Refusal threw UnsettleableAccount', false, 'no exception thrown');
} catch (UnsettleableAccount $e) {
    check('Refusal threw UnsettleableAccount', true, $e->getCode() . ': ' . $e->getMessage());
}

check('No decision after refusal', $decisionRepo->findByCommandId("{$runId}-cmd1") === null, 'decision found');
check('No movement after refusal', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements');
check('Balance unchanged after refusal', $acctRepo->findById($account->dbId)?->balanceMinor === $balanceBefore, "balance: " . $acctRepo->findById($account->dbId)?->balanceMinor);
check('Sheet not completed after refusal', $sheetRepo->findByPublicId($sheetPublicId)?->status !== SheetStatus::Completed, 'status: ' . $sheetRepo->findByPublicId($sheetPublicId)?->status?->value);
check('No command result after refusal', $cmdResultRepo->find("{$runId}-cmd1") === null, 'command result found');

// Reactivate account for the post-write failure test
$account->active = true;
$acctRepo->save($account);

// ============================================================
// Scenario 2: Failure AFTER movement + balance persistence
// ============================================================
echo "\n--- Failure after movement + balance persistence ---\n";

cleanup("{$runId}-s2", $db);

$sheet2PublicId = "{$runId}-s2-sheet";
$sheet2DbId = insertSheet($sheet2PublicId, 'Rollback Sheet 2', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert both transactions before deciding either
$tx1PublicId = "{$runId}-s2-tx1";
$tx1DbId = insertTransaction($tx1PublicId, $sheet2DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev1PublicId = "{$runId}-s2-rev1";
$rev1DbId = insertRevision($rev1PublicId, $tx1DbId, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev1DbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx1DbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

$tx2PublicId = "{$runId}-s2-tx2";
$tx2DbId = insertTransaction($tx2PublicId, $sheet2DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev2PublicId = "{$runId}-s2-rev2";
$rev2DbId = insertRevision($rev2PublicId, $tx2DbId, 1, '2026-09-20', 75000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev2DbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx2DbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

insertDecision((string) Uuid::random(), $tx1DbId, $rev1DbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx1DbId, $rev1DbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx2DbId, $rev2DbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx2DbId, $rev2DbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: partial sheet, no movement
$result1 = $service->recordDecision($tx1PublicId, Decision::Approve, '', "{$runId}-s2-cmd2", 0);
check('First decision: no movement (partial)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));

// Second decision with injected failure AFTER movement + balance persistence
$failingAcctRepo = new FailingAccountRepository($acctRepo);
$failingAcctRepo->failOnSave = true;

$service2 = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);
// Replace account repo with failing one
$service2 = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $failingAcctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

try {
    $service2->recordDecision($tx2PublicId, Decision::Approve, '', "{$runId}-s2-cmd3", 0);
    check('Injected failure threw exception', false, 'no exception thrown');
} catch (\Throwable $e) {
    check('Injected failure threw exception', true, get_class($e) . ': ' . $e->getMessage());
}

// Verify complete rollback
$movementsAfter = count($movRepo->findByAccountId($account->dbId));
$balanceAfter = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusAfter = $sheetRepo->findByPublicId($sheet2PublicId)?->status;
$decisionAfter = $decisionRepo->findByCommandId("{$runId}-s2-cmd3");
$cmdResultAfter = $cmdResultRepo->find("{$runId}-s2-cmd3");

check('No movement after failure + rollback', $movementsAfter === 0, 'movements: ' . $movementsAfter);
check('Balance restored after failure + rollback', $balanceAfter === 1_000_000, "balance: $balanceAfter");
check('Sheet not completed after failure + rollback', $sheetStatusAfter !== SheetStatus::Completed, "status: " . $sheetStatusAfter?->value);
check('No decision after failure + rollback', $decisionAfter === null, 'decision found');
check('No command result after failure + rollback', $cmdResultAfter === null, 'command result found');

// ============================================================
// Scenario 3: Failure AFTER account balance has been persisted to DB
// ============================================================
echo "\n--- Failure after account balance persistence (delegating-then-throwing) ---\n";

cleanup("{$runId}-s3", $db);

$sheet3PublicId = "{$runId}-s3-sheet";
$sheet3DbId = insertSheet($sheet3PublicId, 'Rollback Sheet 3', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert both transactions before deciding either
$tx3PublicId1 = "{$runId}-s3-tx1";
$tx3DbId1 = insertTransaction($tx3PublicId1, $sheet3DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev3PublicId1 = "{$runId}-s3-rev1";
$rev3DbId1 = insertRevision($rev3PublicId1, $tx3DbId1, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev3DbId1, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx3DbId1, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

$tx3PublicId2 = "{$runId}-s3-tx2";
$tx3DbId2 = insertTransaction($tx3PublicId2, $sheet3DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev3PublicId2 = "{$runId}-s3-rev2";
$rev3DbId2 = insertRevision($rev3PublicId2, $tx3DbId2, 1, '2026-09-20', 75000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev3DbId2, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx3DbId2, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

insertDecision((string) Uuid::random(), $tx3DbId1, $rev3DbId1, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx3DbId1, $rev3DbId1, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx3DbId2, $rev3DbId2, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx3DbId2, $rev3DbId2, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: partial sheet, no movement
$result3a = $service->recordDecision($tx3PublicId1, Decision::Approve, '', "{$runId}-s3-cmd4", 0);
check('Scenario 3 first decision: no movement (partial)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));

// Second decision with delegating-then-throwing failure: balance IS persisted before throw
$persistingFailingAcctRepo = new PersistingThenFailingAccountRepository($acctRepo);
$persistingFailingAcctRepo->failOnSave = true;

$service3 = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $persistingFailingAcctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

try {
    $service3->recordDecision($tx3PublicId2, Decision::Approve, '', "{$runId}-s3-cmd5", 0);
    check('Delegating-then-throwing failure threw exception', false, 'no exception thrown');
} catch (\Throwable $e) {
    check('Delegating-then-throwing failure threw exception', true, get_class($e) . ': ' . $e->getMessage());
}

// Verify balance was persisted before the throw (adapter delegates first)
check('Account balance was persisted before failure', count($persistingFailingAcctRepo->persisted) === 1, 'persisted count: ' . count($persistingFailingAcctRepo->persisted));

// Verify complete rollback after delegating-then-throwing failure
$movementsAfter3 = count($movRepo->findByAccountId($account->dbId));
$balanceAfter3 = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusAfter3 = $sheetRepo->findByPublicId($sheet3PublicId)?->status;
$decisionAfter3 = $decisionRepo->findByCommandId("{$runId}-s3-cmd5");
$cmdResultAfter3 = $cmdResultRepo->find("{$runId}-s3-cmd5");

check('No movement after delegating-then-throwing failure + rollback', $movementsAfter3 === 0, 'movements: ' . $movementsAfter3);
check('Balance restored after delegating-then-throwing failure + rollback', $balanceAfter3 === 1_000_000, "balance: $balanceAfter3");
check('Sheet not completed after delegating-then-throwing failure + rollback', $sheetStatusAfter3 !== SheetStatus::Completed, "status: " . $sheetStatusAfter3?->value);
check('No decision after delegating-then-throwing failure + rollback', $decisionAfter3 === null, 'decision found');
check('No command result after delegating-then-throwing failure + rollback', $cmdResultAfter3 === null, 'command result found');

// ============================================================
// Scenario 4: Failure AFTER sheet completion (sheetRepository->save throws)
// ============================================================
echo "\n--- Failure after sheet completion (sheet save throws) ---\n";

cleanup("{$runId}-s4", $db);

$sheet4PublicId = "{$runId}-s4-sheet";
$sheet4DbId = insertSheet($sheet4PublicId, 'Rollback Sheet 4', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert both transactions before deciding either
$tx4PublicId1 = "{$runId}-s4-tx1";
$tx4DbId1 = insertTransaction($tx4PublicId1, $sheet4DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev4PublicId1 = "{$runId}-s4-rev1";
$rev4DbId1 = insertRevision($rev4PublicId1, $tx4DbId1, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev4DbId1, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx4DbId1, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

$tx4PublicId2 = "{$runId}-s4-tx2";
$tx4DbId2 = insertTransaction($tx4PublicId2, $sheet4DbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$rev4PublicId2 = "{$runId}-s4-rev2";
$rev4DbId2 = insertRevision($rev4PublicId2, $tx4DbId2, 1, '2026-09-20', 75000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev4DbId2, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx4DbId2, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

insertDecision((string) Uuid::random(), $tx4DbId1, $rev4DbId1, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx4DbId1, $rev4DbId1, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx4DbId2, $rev4DbId2, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx4DbId2, $rev4DbId2, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: partial sheet, no movement
$result4a = $service->recordDecision($tx4PublicId1, Decision::Approve, '', "{$runId}-s4-cmd4", 0);
check('Scenario 4 first decision: no movement (partial)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));

// Second decision with sheet save failure: everything is written including sheet completion,
// then the sheet save throws, rolling back everything including the sheet status change
$failingSheetRepo = new FailingExpenseSheetRepository($sheetRepo);
$failingSheetRepo->failOnSave = true;

$service4 = new FinanceSettlementService(
    $txManager, $failingSheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

try {
    $service4->recordDecision($tx4PublicId2, Decision::Approve, '', "{$runId}-s4-cmd5", 0);
    check('Sheet save failure threw exception', false, 'no exception thrown');
} catch (\Throwable $e) {
    check('Sheet save failure threw exception', true, get_class($e) . ': ' . $e->getMessage());
}

// Verify sheet save was attempted (sheet completion was reached)
check('Sheet save was attempted before failure', count($failingSheetRepo->attempted) === 1, 'attempted: ' . count($failingSheetRepo->attempted));

// Verify complete rollback: no decision, no movement, balance unchanged, sheet NOT completed
$movementsAfter4 = count($movRepo->findByAccountId($account->dbId));
$balanceAfter4 = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusAfter4 = $sheetRepo->findByPublicId($sheet4PublicId)?->status;
$decisionAfter4 = $decisionRepo->findByCommandId("{$runId}-s4-cmd5");
$cmdResultAfter4 = $cmdResultRepo->find("{$runId}-s4-cmd5");

check('No movement after sheet save failure + rollback', $movementsAfter4 === 0, 'movements: ' . $movementsAfter4);
check('Balance restored after sheet save failure + rollback', $balanceAfter4 === 1_000_000, "balance: $balanceAfter4");
check('Sheet NOT completed after sheet save failure + rollback', $sheetStatusAfter4 !== SheetStatus::Completed, "status: " . $sheetStatusAfter4?->value);
check('No decision after sheet save failure + rollback', $decisionAfter4 === null, 'decision found');
check('No command result after sheet save failure + rollback', $cmdResultAfter4 === null, 'command result found');

// ============================================================
// RESULTS
// ============================================================
echo "\n=== T013 POST-WRITE ROLLBACK RESULTS ===\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) { echo "  FAILED: $f\n"; }

exit(count($failures) > 0 ? 1 : 0);
}
