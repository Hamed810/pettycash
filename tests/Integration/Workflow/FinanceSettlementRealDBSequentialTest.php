<?php

declare(strict_types=1);

/**
 * T013/T014 — Sequential Real Database Settlement
 *
 * Verifies sequential final approval and final rejection using real MariaDB
 * repositories and the actual FinanceSettlementService.
 *
 * Scenario A: Sequential final approval → exactly one aggregate movement, balance decreased
 * Scenario B: Sequential final rejection (with prior approvals) → one aggregate movement with approved amounts only
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceSettlementRealDBSequentialTest.php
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
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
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

$runId = 'seq-' . substr((string) Uuid::random(), 0, 8);

// Global cleanup: remove ALL leftover data from previous test runs
$qb = $db->getQueryBuilder();
$expr = $qb->expr();
$patterns = ['seq-%', 'conc-%', 't013-%', 'rollback-%'];
$likeParams = array_map(fn($p) => $qb->createNamedParameter($p), $patterns);
$orLike = function (string $column) use ($expr, $likeParams) {
    $conditions = [];
    foreach ($likeParams as $like) {
        $conditions[] = $expr->like($column, $like);
    }
    return $expr->orX(...$conditions);
};

$qb->delete('pettycash_account_movements')->where($orLike('sheet_public_id'))->executeStatement();
$qb->delete('pettycash_transactions')->where($orLike('public_id'))->executeStatement();
$qb->delete('pettycash_transaction_revisions')->where($orLike('public_id'))->executeStatement();
$qb->delete('pettycash_sheets')->where($orLike('public_id'))->executeStatement();
$qb->delete('pettycash_command_results')->where($orLike('command_id'))->executeStatement();
$qb->delete('pettycash_workflow_decisions')->where($orLike('command_id'))->executeStatement();

// Reset account balance to known starting value
$acctForReset = $acctRepo->findById($account->dbId);
$acctForReset->balanceMinor = 1_000_000;
$acctRepo->save($acctForReset);

echo "\n=== Sequential Real DB Settlement — Scenario A: Sequential Final Approval ===\n";
cleanup("{$runId}-a", $db);

$balanceABefore = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;

// Insert sheet
$sheetAPublicId = "{$runId}-a-sheet";
$sheetADbId = insertSheet($sheetAPublicId, 'Sequential Approval Sheet', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert two transactions
$txAPublicId1 = "{$runId}-a-tx1";
$txADbId1 = insertTransaction($txAPublicId1, $sheetADbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revAPublicId1 = "{$runId}-a-rev1";
$revADbId1 = insertRevision($revAPublicId1, $txADbId1, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revADbId1, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txADbId1, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

$txAPublicId2 = "{$runId}-a-tx2";
$txADbId2 = insertTransaction($txAPublicId2, $sheetADbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revAPublicId2 = "{$runId}-a-rev2";
$revADbId2 = insertRevision($revAPublicId2, $txADbId2, 1, '2026-09-20', 75000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revADbId2, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txADbId2, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

// Insert CostCenter and Senior decisions for both
insertDecision((string) Uuid::random(), $txADbId1, $revADbId1, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txADbId1, $revADbId1, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txADbId2, $revADbId2, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txADbId2, $revADbId2, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: partial sheet, no movement
$resultA1 = $service->recordDecision($txAPublicId1, Decision::Approve, '', "{$runId}-a-cmd1", 0);
check('Scenario A first decision: no movement (partial)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));
check('Scenario A first decision: sheet at Finance', $sheetRepo->findByPublicId($sheetAPublicId)?->status === SheetStatus::Finance, 'status: ' . $sheetRepo->findByPublicId($sheetAPublicId)?->status?->value);

// Second decision: sheet terminal, should create aggregate movement
$resultA2 = $service->recordDecision($txAPublicId2, Decision::Approve, '', "{$runId}-a-cmd2", 0);
check('Scenario A second decision succeeded', $resultA2->movement !== null, 'movement returned');
$movementsA = count($movRepo->findByAccountId($account->dbId));
check('Scenario A: exactly one aggregate movement', $movementsA === 1, 'movements: ' . $movementsA);
if ($movementsA === 1) {
    $movementA = $movRepo->findByAccountId($account->dbId)[0];
    check('Scenario A: movement amount = 125,000', $movementA->amount->minorUnits() === 125_000, 'amount: ' . $movementA->amount->minorUnits());
    check('Scenario A: movement carries sheet public id', $movementA->sheetPublicId === $sheetAPublicId, 'sheet: ' . $movementA->sheetPublicId);
}
$balanceAAfter = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
check('Scenario A: balance decreased by 125,000', $balanceAAfter === $balanceABefore - 125_000, "before=$balanceABefore after=$balanceAAfter");
check('Scenario A: sheet completed', $sheetRepo->findByPublicId($sheetAPublicId)?->status === SheetStatus::Completed, 'status: ' . $sheetRepo->findByPublicId($sheetAPublicId)?->status?->value);

// Reset balance for Scenario B
$acctForResetB = $acctRepo->findById($account->dbId);
$acctForResetB->balanceMinor = 1_000_000;
$acctRepo->save($acctForResetB);

// Clean up Scenario A's sheet data before Scenario B
$qb = $db->getQueryBuilder();
$likeA = $qb->createNamedParameter($runId . '-a-%');
$qb->delete('pettycash_account_movements')->where($qb->expr()->like('sheet_public_id', $likeA))->executeStatement();
$qb->delete('pettycash_transactions')->where($qb->expr()->like('public_id', $likeA))->executeStatement();
$qb->delete('pettycash_transaction_revisions')->where($qb->expr()->like('public_id', $likeA))->executeStatement();
$qb->delete('pettycash_sheets')->where($qb->expr()->like('public_id', $likeA))->executeStatement();
$qb->delete('pettycash_command_results')->where($qb->expr()->like('command_id', $likeA))->executeStatement();
$qb->delete('pettycash_workflow_decisions')->where($qb->expr()->like('command_id', $likeA))->executeStatement();

// ============================================================
echo "\n=== Sequential Real DB Settlement — Scenario B: Sequential Final Rejection After Earlier Approvals ===\n";
cleanup("{$runId}-b", $db);

$balanceBBefore = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;

// Insert sheet
$sheetBPublicId = "{$runId}-b-sheet";
$sheetBDbId = insertSheet($sheetBPublicId, 'Sequential Rejection Sheet', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert two transactions: one approved, one will be rejected
$txBPublicId1 = "{$runId}-b-tx1";
$txBDbId1 = insertTransaction($txBPublicId1, $sheetBDbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revBPublicId1 = "{$runId}-b-rev1";
$revBDbId1 = insertRevision($revBPublicId1, $txBDbId1, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revBDbId1, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txBDbId1, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

$txBPublicId2 = "{$runId}-b-tx2";
$txBDbId2 = insertTransaction($txBPublicId2, $sheetBDbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revBPublicId2 = "{$runId}-b-rev2";
$revBDbId2 = insertRevision($revBPublicId2, $txBDbId2, 1, '2026-09-20', 75000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revBDbId2, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txBDbId2, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

// Insert CostCenter and Senior decisions for both (both approved at CostCenter+Senior stages)
insertDecision((string) Uuid::random(), $txBDbId1, $revBDbId1, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txBDbId1, $revBDbId1, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txBDbId2, $revBDbId2, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $txBDbId2, $revBDbId2, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: approve tx1 (partial sheet)
$resultB1 = $service->recordDecision($txBPublicId1, Decision::Approve, '', "{$runId}-b-cmd1", 0);
check('Scenario B first decision: no movement (partial)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));

// Second decision: reject tx2 (sheet becomes terminal with one approval, one rejection)
$resultB2 = $service->recordDecision($txBPublicId2, Decision::Reject, 'Not eligible', "{$runId}-b-cmd2", 0);
check('Scenario B second decision succeeded', $resultB2->movement !== null, 'movement returned');
$movementsB = count($movRepo->findByAccountId($account->dbId));
check('Scenario B: exactly one aggregate movement', $movementsB === 1, 'movements: ' . $movementsB);
if ($movementsB === 1) {
    $movementB = $movRepo->findByAccountId($account->dbId)[0];
    // Only tx1's approved amount (50,000) should be in the movement, not tx2's rejected amount
    check('Scenario B: movement amount = 50,000 (approved only)', $movementB->amount->minorUnits() === 50_000, 'amount: ' . $movementB->amount->minorUnits());
    check('Scenario B: movement carries sheet public id', $movementB->sheetPublicId === $sheetBPublicId, 'sheet: ' . $movementB->sheetPublicId);
}
$balanceBAfter = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
check('Scenario B: balance decreased by 50,000 (approved only)', $balanceBAfter === $balanceBBefore - 50_000, "before=$balanceBBefore after=$balanceBAfter");
check('Scenario B: sheet completed with rejections', $sheetRepo->findByPublicId($sheetBPublicId)?->status === SheetStatus::CompletedWithRejections, 'status: ' . $sheetRepo->findByPublicId($sheetBPublicId)?->status?->value);

// ============================================================
echo "\n=== SEQUENTIAL REAL DB SETTLEMENT RESULTS ===\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) { echo "  FAILED: $f\n"; }

exit(count($failures) > 0 ? 1 : 0);
}
