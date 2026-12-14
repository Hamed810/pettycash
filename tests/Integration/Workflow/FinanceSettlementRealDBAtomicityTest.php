<?php

declare(strict_types=1);

/**
 * T013 — Real Database Atomicity Verification
 *
 * Proves that the complete settlement operation is atomic using:
 * - Real MariaDB (nextcloud_iso_test with migration 010600)
 * - Real database repositories (Db*Repository implementations)
 * - The actual NextcloudTransactionManager
 * - The actual FinanceSettlementService
 *
 * Fixture data is inserted directly via SQL to avoid ORM circular-dependency issues
 * (revision needs transaction id, transaction needs revision id).
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceSettlementRealDBAtomicityTest.php
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\UnsettleableAccount;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\Repository\WorkflowDecisionRepository;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Persistence\NextcloudTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\FailingAccountMovementRepository;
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

/**
 * FailingWorkflowDecisionRepository — wraps the real DbWorkflowDecisionRepository and
 * fails on save when failOnSave is true. Used to inject a persistence failure at the
 * first database write in the settlement flow (the decision write).
 */
final class FailingWorkflowDecisionRepository implements WorkflowDecisionRepository
{
    public bool $failOnSave = false;

    public function __construct(private readonly WorkflowDecisionRepository $inner) {}

    public function save(\OCA\PettyCash\Domain\Workflow\WorkflowDecision $decision): void
    {
        if ($this->failOnSave) {
            throw new RuntimeException('Injected decision write failure');
        }
        $this->inner->save($decision);
    }

    public function findByCommandId(string $commandId): ?\OCA\PettyCash\Domain\Workflow\WorkflowDecision
    {
        return $this->inner->findByCommandId($commandId);
    }

    public function findById(int $id): ?\OCA\PettyCash\Domain\Workflow\WorkflowDecision
    {
        return $this->inner->findById($id);
    }

    public function findByTransactionIds(array $transactionDbIds): array
    {
        return $this->inner->findByTransactionIds($transactionDbIds);
    }

    public function findByRevisionAndStage(int $revisionDbId, WorkflowStage $stage): array
    {
        return $this->inner->findByRevisionAndStage($revisionDbId, $stage);
    }

    public function findByPublicId(string $publicId): ?\OCA\PettyCash\Domain\Workflow\WorkflowDecision
    {
        return $this->inner->findByPublicId($publicId);
    }

    public function findByTransactionId(int $transactionDbId): array
    {
        return $this->inner->findByTransactionId($transactionDbId);
    }

    public function findBySheetId(int $sheetDbId): array
    {
        return $this->inner->findBySheetId($sheetDbId);
    }
}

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

// --- Bootstrap Nextcloud against isolated database ---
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

// --- Currency: IRR already exists in isolated DB (id=1639) ---
$irr = $currencyRepo->findByCode('IRR');
check('IRR currency exists in isolated DB', $irr !== null);

// Use the existing account (id=3106, reactivated for this test run)
$account = $acctRepo->findById(3106);
check('Account 3106 exists', $account !== null);
if ($account === null) {
    echo "Cannot proceed without account\n";
    exit(1);
}

// Ensure account is active
if (!$account->active) {
    $account->active = true;
    $acctRepo->save($account);
}
check('Account is active', $account->active === true);

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Finance, null, $now, null));

// --- Audit writer (in-memory — used only to satisfy the service constructor) ---
$writer = new InMemoryAuditWriter();

// --- Superseded decision audit ---
$supersededAudit = new \OCA\PettyCash\Application\Workflow\SupersededDecisionAudit($writer, $txRepo, $txManager, new NullLogger());
$lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
@mkdir($lockDir, 0777, true);
$sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);

// --- Settlement service with REAL movement repository ---
$service = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

// --- Helper: insert fixture data directly via SQL ---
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

// --- Helper: cleanup test data ---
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

$runId = 't013-' . substr((string) Uuid::random(), 0, 8);

// Global cleanup: remove ALL leftover data from previous runs
$qb = $db->getQueryBuilder();
$likeT013 = $qb->createNamedParameter('t013-%');
$likeConc = $qb->createNamedParameter('conc-%');
$qb->delete('pettycash_account_movements')->where($qb->expr()->orX(
    $qb->expr()->like('sheet_public_id', $likeT013),
    $qb->expr()->like('sheet_public_id', $likeConc),
))->executeStatement();
$qb->delete('pettycash_transactions')->where($qb->expr()->orX(
    $qb->expr()->like('public_id', $likeT013),
    $qb->expr()->like('public_id', $likeConc),
))->executeStatement();
$qb->delete('pettycash_transaction_revisions')->where($qb->expr()->orX(
    $qb->expr()->like('public_id', $likeT013),
    $qb->expr()->like('public_id', $likeConc),
))->executeStatement();
$qb->delete('pettycash_sheets')->where($qb->expr()->orX(
    $qb->expr()->like('public_id', $likeT013),
    $qb->expr()->like('public_id', $likeConc),
))->executeStatement();
$qb->delete('pettycash_command_results')->where($qb->expr()->orX(
    $qb->expr()->like('command_id', $likeT013),
    $qb->expr()->like('command_id', $likeConc),
))->executeStatement();
$qb->delete('pettycash_workflow_decisions')->where($qb->expr()->orX(
    $qb->expr()->like('command_id', $likeT013),
    $qb->expr()->like('command_id', $likeConc),
))->executeStatement();

// ============================================================
// T013 Scenario 1: Inactive account refusal — rollback evidence
// ============================================================

echo "\n=== T013 Scenario 1: Inactive account refusal — rollback evidence ===\n";
cleanup("{$runId}-s1", $db);

// Deactivate the account
$account->deactivateForDeletedOwner();
$acctRepo->save($account);
$stillActive = $acctRepo->findActiveByUserAndCurrency($actorUid, CurrencyCode::fromString('IRR'));
check('Account is now inactive', $stillActive === [], 'still ' . count($stillActive) . ' active');

// Insert sheet
$sheetPublicId = "{$runId}-s1-sheet";
$sheetDbId = insertSheet($sheetPublicId, 'Atomicity Sheet 1', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert transaction (senior-approved, at finance stage)
$txPublicId = "{$runId}-s1-tx";
$txDbId = insertTransaction($txPublicId, $sheetDbId, $actorUid, null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
$revPublicId = "{$runId}-s1-rev";
$revDbId = insertRevision($revPublicId, $txDbId, 1, '2026-09-20', 50000, 'Office supplies', $actorUid, $db);
$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($revDbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($txDbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

// Insert CostCenter and Senior decisions (already made, so transaction is at Finance stage)
$ccDecisionPublicId = (string) Uuid::random();
$seniorDecisionPublicId = (string) Uuid::random();
insertDecision($ccDecisionPublicId, $txDbId, $revDbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision($seniorDecisionPublicId, $txDbId, $revDbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

$balanceBefore = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusBefore = $sheetRepo->findByPublicId($sheetPublicId)?->status;

try {
    $service->recordDecision($txPublicId, Decision::Approve, '', "{$runId}-s1-cmd1", 0);
    check('Inactive account refusal threw UnsettleableAccount', false, 'no exception thrown');
} catch (UnsettleableAccount $e) {
    check('Inactive account refusal threw UnsettleableAccount', true, $e->getCode() . ': ' . $e->getMessage());
}

// Verify rollback: no decision, no movement, balance unchanged, sheet not completed
$decisionAfter = $decisionRepo->findByCommandId("{$runId}-s1-cmd1");
$movementsAfter = count($movRepo->findByAccountId($account->dbId));
$balanceAfter = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusAfter = $sheetRepo->findByPublicId($sheetPublicId)?->status;
$cmdResultAfter = $cmdResultRepo->find("{$runId}-s1-cmd1");

check('No decision persisted after refusal', $decisionAfter === null, 'decision found: ' . var_export($decisionAfter !== null, true));
check('No movement persisted after refusal', $movementsAfter === 0, 'movements: ' . $movementsAfter);
check('Balance unchanged after refusal', $balanceAfter === $balanceBefore, "before=$balanceBefore after=$balanceAfter");
check('Sheet not completed after refusal', $sheetStatusAfter !== SheetStatus::Completed, "status=" . $sheetStatusAfter?->value);
check('No command result after refusal', $cmdResultAfter === null, 'command result found: ' . var_export($cmdResultAfter !== null, true));

// Reactivate account for scenario 2
$account->active = true;
$acctRepo->save($account);

// ============================================================
// T013 Scenario 2: Injected persistence failure — rollback evidence
// ============================================================

echo "\n=== T013 Scenario 2: Injected persistence failure — rollback evidence ===\n";
cleanup("{$runId}-s2", $db);

$balance2Before = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;

// Insert sheet for scenario 2
$sheet2PublicId = "{$runId}-s2-sheet";
$sheet2DbId = insertSheet($sheet2PublicId, 'Atomicity Sheet 2', $actorUid, $account->dbId, 1639, 'OPEN', $db);

// Insert BOTH transactions before deciding either (so first decision is partial)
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

// Insert CostCenter and Senior decisions for both transactions
insertDecision((string) Uuid::random(), $tx1DbId, $rev1DbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx1DbId, $rev1DbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx2DbId, $rev2DbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
insertDecision((string) Uuid::random(), $tx2DbId, $rev2DbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);

// First decision: partial sheet (tx2 not decided yet), no movement yet
$result1 = $service->recordDecision($tx1PublicId, Decision::Approve, '', "{$runId}-s2-cmd2", 0);
check('First decision: no movement (partial sheet)', count($movRepo->findByAccountId($account->dbId)) === 0, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));
check('First decision: sheet still at Finance', $sheetRepo->findByPublicId($sheet2PublicId)?->status === SheetStatus::Finance, 'status: ' . ($sheetRepo->findByPublicId($sheet2PublicId)?->status?->value ?? 'null'));

// Second decision with injected failure at the decision repository save
$failingDecisionRepo = new FailingWorkflowDecisionRepository($decisionRepo);
$failingDecisionRepo->failOnSave = true;

$service2 = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $failingDecisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

try {
    $service2->recordDecision($tx2PublicId, Decision::Approve, '', "{$runId}-s2-cmd3", 0);
    check('Injected failure threw exception', false, 'no exception thrown');
} catch (\Throwable $e) {
    check('Injected failure threw exception', true, get_class($e) . ': ' . $e->getMessage());
}

// Verify rollback: no decision from second command, no movement, balance unchanged, sheet not completed
$movementsAfter2 = count($movRepo->findByAccountId($account->dbId));
$balanceAfter2 = $acctRepo->findById($account->dbId)?->balanceMinor ?? -1;
$sheetStatusAfter2 = $sheetRepo->findByPublicId($sheet2PublicId)?->status;
$decisionAfter2 = $decisionRepo->findByCommandId("{$runId}-s2-cmd3");
$cmdResultAfter2 = $cmdResultRepo->find("{$runId}-s2-cmd3");

check('No movement after injected failure', $movementsAfter2 === 0, 'movements: ' . $movementsAfter2);
check('Balance unchanged after injected failure', $balanceAfter2 === $balance2Before, "before=$balance2Before after=$balanceAfter2");
check('Sheet not completed after injected failure', $sheetStatusAfter2 !== SheetStatus::Completed, "status=" . $sheetStatusAfter2?->value);
check('No decision after injected failure', $decisionAfter2 === null, 'decision found: ' . var_export($decisionAfter2 !== null, true));
check('No command result after injected failure', $cmdResultAfter2 === null, 'command result found: ' . var_export($cmdResultAfter2 !== null, true));

// Successful completion: retry tx2 without failure injection (verify service works after rollback)
$resultFinal = $service->recordDecision($tx2PublicId, Decision::Approve, '', "{$runId}-s2-cmd4", 0);
check('Final decision succeeded after rollback', $resultFinal->movement !== null, 'movement returned: ' . var_export($resultFinal->movement !== null, true));
check('Exactly one aggregate movement after retry', count($movRepo->findByAccountId($account->dbId)) === 1, 'movements: ' . count($movRepo->findByAccountId($account->dbId)));
check('Sheet completed after successful settlement', $sheetRepo->findByPublicId($sheet2PublicId)?->status === SheetStatus::Completed, 'status: ' . ($sheetRepo->findByPublicId($sheet2PublicId)?->status?->value ?? 'null'));

// ============================================================
// RESULTS
// ============================================================

echo "\n=== T013 ATOMICITY RESULTS ===\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) { echo "  FAILED: $f\n"; }

exit(count($failures) > 0 ? 1 : 0);
}
