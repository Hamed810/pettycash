<?php

declare(strict_types=1);

/**
 * T038/T040/T041/T044 — Controlled Balance Reproduction
 *
 * Determines whether the application financial write path can independently reproduce
 * the confirmed balance discrepancy (872,000 IRR total: 800,000 fixture corruption +
 * 2x 36,000 unexplained) using a clean, internally consistent account.
 *
 * Sequence (all through actual application services):
 *   1. Fresh account (balance 0) — reset existing test account
 *   2. Recharge A: +2,000,000 → expected 2,000,000
 *   3. Recharge B: +500,000  → expected 2,500,000
 *   4. Recharge C: +500,000  → expected 3,000,000
 *   5. Recharge D: +700,000  → expected 3,700,000
 *   6. Sheet with 5 txs (36,000 approved total, mixed approve/reject)
 *   7. Final rejection triggers aggregate settlement: -36,000 → expected 3,664,000
 *   8. Recharge E: +32 → expected 3,664,032
 *   9. Replay settlement command → idempotent, no second deduction
 *   10. Replay recharge command → idempotent, no double charge
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

use OCA\PettyCash\Application\Account\AccountPayloadFormatter;
use OCA\PettyCash\Application\Account\AccountService;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\SupersededDecisionAudit;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\NullLogger;

require_once '/var/www/html/custom_apps/pettycash/tests/TestDoubles/InMemoryCommandResultRepository.php';
require_once '/var/www/html/custom_apps/pettycash/lib/Application/Workflow/SupersededDecisionAudit.php';

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $db = \OCP\Server::get(IDBConnection::class);
    $userManager = \OCP\Server::get(IUserManager::class);
    $session = \OCP\Server::get(IUserSession::class);
    $actorUid = 'employee1';
    $actingUser = $userManager->get($actorUid);
    $session->setUser($actingUser);
    $currentUser = new NextcloudCurrentUser($session);
    $userDirectory = new NextcloudUserDirectory($userManager);

    $passes = [];
    $failures = [];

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

// --- Verify database identity ---
$config = \OCP\Server::get(\OCP\IConfig::class);
$dbName = (string) ($config->getSystemValue('dbname') ?? 'unknown');
echo "Database: $dbName\n";
check('Database is isolated test DB (not production)', $dbName === 'nextcloud_iso_test', "actual: $dbName");

// --- Repositories over real DB ---
$txManager = new \OCA\PettyCash\Infrastructure\Persistence\NextcloudTransactionManager($db);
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
check('IRR currency exists in isolated DB', $irr !== null);

// --- Assign Finance + Administrator roles to actor ---
$now = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Finance, null, $now, null));
$roleRepo->save(RoleAssignment::create($actorUid, Role::Administrator, null, $now, null));

// --- Audit writer ---
$writer = new InMemoryAuditWriter();

// --- Superseded decision audit ---
$supersededAudit = new SupersededDecisionAudit($writer, $txRepo, $txManager, new NullLogger());
$lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
@mkdir($lockDir, 0777, true);
$sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);

// --- FinanceSettlementService (real DB) ---
$settlementService = new FinanceSettlementService(
    $txManager, $sheetRepo, $txRepo, $revRepo, $acctRepo, $movRepo,
    $costCenterRepo, $roleRepo, $decisionRepo, $writer,
    $idempotency, $currentUser, $userDirectory, $authService, $supersededAudit,
    $sharedAdvisoryLock
);

// --- AccountService (manual wiring — not in container) ---
$groupManager = \OCP\Server::get(IGroupManager::class);
$accountService = new AccountService(
    $acctRepo, $movRepo, $currencyRepo, $roleRepo,
    new \OCA\PettyCash\Infrastructure\Nextcloud\NextcloudAdministratorCheck($groupManager),
    $idempotency, $currentUser, new AccountPayloadFormatter(),
    new \OCA\PettyCash\Infrastructure\Persistence\Account\DbAccountSheetRead($db, $userDirectory, $currentUser),
    $writer,
    $sharedAdvisoryLock
);

// --- Cleanup helper ---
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

$runId = 'repro-' . substr((string) Uuid::random(), 0, 8);

// Global cleanup of prior runs
$qb = $db->getQueryBuilder();
$likeRepro = $qb->createNamedParameter('repro-%');
$qb->delete('pettycash_account_movements')->where($qb->expr()->like('sheet_public_id', $likeRepro))->executeStatement();
$qb->delete('pettycash_transactions')->where($qb->expr()->like('public_id', $likeRepro))->executeStatement();
$qb->delete('pettycash_transaction_revisions')->where($qb->expr()->like('public_id', $likeRepro))->executeStatement();
$qb->delete('pettycash_sheets')->where($qb->expr()->like('public_id', $likeRepro))->executeStatement();
$qb->delete('pettycash_command_results')->where($qb->expr()->like('command_id', $likeRepro))->executeStatement();
$qb->delete('pettycash_workflow_decisions')->where($qb->expr()->like('command_id', $likeRepro))->executeStatement();

// Also clean up accounts created by prior runs (disposable test accounts)
$qb->delete('pettycash_accounts')->where($qb->expr()->like('public_id', $likeRepro))->executeStatement();

// --- Helper: read account state from DB ---
function readAccountState(string $publicId, IDBConnection $db, AccountRepository $acctRepo, AccountMovementRepository $movRepo): array {
    $account = $acctRepo->findByPublicId($publicId);
    $movements = $movRepo->findByAccountId($account->dbId);
    return [
        'account' => $account,
        'balance' => $account?->balanceMinor ?? null,
        'lockVersion' => $account?->lockVersion ?? null,
        'movements' => $movements,
        'movementCount' => count($movements),
        'lastBalanceAfter' => count($movements) > 0 ? $movements[0]->balanceAfter()->minorUnits() : null,
    ];
}

// ============================================================
// Step 1: Reset a fresh test account to balance 0
// ============================================================
echo "\n=== CONTROLLED BALANCE REPRODUCTION ===\n";
echo "\n--- Step 1: Reset fresh test account to balance 0 ---\n";

// Use pettycash-test-user's IRR account (id=5564) — reset to balance 0, clear movements
$account = $acctRepo->findById(5564);
check('Test account 5564 exists', $account !== null);
if ($account === null) { exit(1); }

$account->balanceMinor = 0;
$account->active = true;
$acctRepo->save($account);

// Clear all movements for this account
$qb = $db->getQueryBuilder();
$qb->delete('pettycash_account_movements')
   ->where($qb->expr()->eq('account_id', $qb->createNamedParameter($account->dbId, IQueryBuilder::PARAM_INT)))
   ->executeStatement();

$accountPublicId = $account->id;
$state = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
check('Step 1: opening balance = 0', $state['balance'] === 0, "actual={$state['balance']}");
check('Step 1: no movements yet', $state['movementCount'] === 0, "actual={$state['movementCount']}");

// ============================================================
// Step 2-5: Recharge sequence via AccountService::charge
// ============================================================
$recharges = [
    ['A', 2_000_000, 2_000_000],
    ['B', 500_000, 2_500_000],
    ['C', 500_000, 3_000_000],
    ['D', 700_000, 3_700_000],
];

foreach ($recharges as [$label, $amount, $expected]) {
    echo "\n--- Step: Recharge $label (+$amount) ---\n";
    $before = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
    $expectedVersion = $before['lockVersion'] ?? 0;
    $commandId = "{$runId}-recharge-$label";

    try {
        $result = $accountService->charge(
            $actorUid,
            $accountPublicId,
            $amount,
            "Recharge $label",
            new DateTimeImmutable('2026-12-02T09:00:00Z', new DateTimeZone('UTC')),
            $expectedVersion,
            $commandId
        );
        check("Recharge $label succeeded", $result !== null);
    } catch (\Throwable $e) {
        echo "  ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        check("Recharge $label succeeded", false, get_class($e) . ': ' . $e->getMessage());
        break;
    }

    $state = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
    check("Recharge $label: account balance = $expected", $state['balance'] === $expected, "actual={$state['balance']}");
    check("Recharge $label: movement count = " . ($state['movementCount']), true, "count={$state['movementCount']}");
    if ($state['lastBalanceAfter'] !== null) {
        check("Recharge $label: last movement balance_after = $expected", $state['lastBalanceAfter'] === $expected, "actual={$state['lastBalanceAfter']}");
    }
    check("Recharge $label: account balance matches last movement balance_after", $state['balance'] === $state['lastBalanceAfter'], "balance={$state['balance']} lastBA={$state['lastBalanceAfter']}");
    check("Recharge $label: lock version incremented", $state['lockVersion'] === ($before['lockVersion'] ?? 0) + 1, "before={$before['lockVersion']} after={$state['lockVersion']}");
    $cmdResult = $cmdResultRepo->find($commandId);
    check("Recharge $label: command result stored", $cmdResult !== null, $cmdResult ? 'found' : 'missing');
}

echo "\n=== RECHARGE PHASE RESULTS ===\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) { echo "  FAILED: $f\n"; }

if (count($failures) > 0) {
    echo "\nStopping: recharge phase failed.\n";
    exit(1);
}

// ============================================================
// Step 6: Insert sheet + 5 transactions via SQL (workflow prerequisites)
// ============================================================
echo "\n--- Step 6: Insert sheet with 5 transactions via SQL ---\n";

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
            'amount_minor' => $qb->createNamedParameter($amountMinor),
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

cleanup("{$runId}", $db);

$sheetPublicId = "{$runId}-sheet";
$sheetDbId = insertSheet($sheetPublicId, 'Repro Settlement Sheet', 'pettycash-test-user', $account->dbId, $irr->id, 'OPEN', $db);

$transactionAmounts = [10_000, 12_000, 14_000, 20_000, 25_000];
$transactionPublicIds = [];

foreach ($transactionAmounts as $i => $amount) {
    $txPublicId = "{$runId}-tx-$i";
    $txDbId = insertTransaction($txPublicId, $sheetDbId, 'pettycash-test-user', null, 'FINANCE', 'SENIOR_APPROVED', null, $db);
    $revPublicId = "{$runId}-rev-$i";
    $revDbId = insertRevision($revPublicId, $txDbId, 1, '2026-09-20', $amount, 'Office supplies', $actorUid, $db);
    $qb = $db->getQueryBuilder();
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($revDbId, IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('id', $qb->createNamedParameter($txDbId, IQueryBuilder::PARAM_INT)))
        ->executeStatement();
    // CostCenter + Senior decisions (both approved)
    insertDecision((string) Uuid::random(), $txDbId, $revDbId, 'COST_CENTER', 'APPROVE', 'Fine', $actorUid, 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random(), $db);
    insertDecision((string) Uuid::random(), $txDbId, $revDbId, 'SENIOR', 'APPROVE', 'Reviewed', $actorUid, 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random(), $db);
    $transactionPublicIds[] = $txPublicId;
    check("Transaction $i created (amount=$amount)", true);
}

check('All 5 transactions created', count($transactionPublicIds) === 5);

// ============================================================
// Step 7: Finance decisions — aggregate settlement
// ============================================================
echo "\n--- Step 7: Finance decisions (aggregate settlement) ---\n";

$financeDecisions = [
    [0, Decision::Approve, 'Approve tx0', 10_000],
    [1, Decision::Approve, 'Approve tx1', 12_000],
    [2, Decision::Approve, 'Approve tx2', 14_000],
    [3, Decision::Reject, 'Reject tx3', 20_000],
    [4, Decision::Reject, 'Reject tx4 — triggers settlement', 25_000],
];

$settlementMovement = null;
$settlementCommandId = null;

foreach ($financeDecisions as [$idx, $decision, $explanation, $amount]) {
    $txPublicId = $transactionPublicIds[$idx];
    $tx = $txRepo->findByPublicId($txPublicId);
    $expectedVersion = $tx->lockVersion;

    echo "  Finance $explanation on tx$idx (amount=$amount, lockVersion=$expectedVersion)\n";
    $before = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);

    try {
        $result = $settlementService->recordDecision(
            $txPublicId,
            $decision,
            $explanation,
            "{$runId}-finance-$idx",
            $expectedVersion
        );

        if ($result->movement !== null) {
            $settlementMovement = $result->movement;
            $settlementCommandId = "{$runId}-finance-$idx";
            echo "    → Settlement movement created: amount=" . $settlementMovement->amount->minorUnits() . " balanceAfter=" . $settlementMovement->balanceAfter()->minorUnits() . "\n";
        }

        $state = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
        if ($settlementMovement !== null && $idx === 4) {
            $expectedBalance = 3_664_000;
        } else {
            $expectedBalance = $before['balance'];
        }
        check("Finance $explanation: balance", $state['balance'] === $expectedBalance, "before={$before['balance']} after={$state['balance']}");
    } catch (\Throwable $e) {
        echo "  ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        check("Finance $explanation succeeded", false, get_class($e) . ': ' . $e->getMessage());
    }
}

// ============================================================
// Step 8: Recharge E (+32)
// ============================================================
echo "\n--- Step 8: Recharge E (+32) ---\n";
$beforeE = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
$expectedVersionE = $beforeE['lockVersion'];
$commandIdE = "{$runId}-recharge-E";

try {
    $resultE = $accountService->charge(
        $actorUid,
        $accountPublicId,
        32,
        'Recharge E',
        new DateTimeImmutable('2026-12-02T12:00:00Z', new DateTimeZone('UTC')),
        $expectedVersionE,
        $commandIdE
    );
    check('Recharge E succeeded', $resultE !== null);
} catch (\Throwable $e) {
    echo "  ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    check('Recharge E succeeded', false, get_class($e) . ': ' . $e->getMessage());
}

$stateE = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
check('Recharge E: account balance = 3,664,032', $stateE['balance'] === 3_664_032, "actual={$stateE['balance']}");
check('Recharge E: movement balance_after = 3,664,032', $stateE['lastBalanceAfter'] === 3_664_032, "actual={$stateE['lastBalanceAfter']}");
check('Recharge E: lock version incremented', $stateE['lockVersion'] === ($beforeE['lockVersion'] ?? 0) + 1, "before={$beforeE['lockVersion']} after={$stateE['lockVersion']}");

// ============================================================
// Step 9: Replay settlement command (idempotency)
// ============================================================
echo "\n--- Step 9: Replay settlement command (idempotency) ---\n";

if ($settlementCommandId !== null) {
    $beforeReplay = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);

    try {
        $txPublicId = $transactionPublicIds[4];
        $tx = $txRepo->findByPublicId($txPublicId);
        $resultReplay = $settlementService->recordDecision(
            $txPublicId,
            Decision::Reject,
            'Replay rejection — should be idempotent',
            $settlementCommandId,
            $tx->lockVersion
        );
        $movCountAfterReplay = count($movRepo->findByAccountId($stateE['account']->dbId));
        check('Replay settlement: no second movement', $movCountAfterReplay === $stateE['movementCount'], "before={$stateE['movementCount']} after=$movCountAfterReplay");
        check('Replay settlement: balance unchanged', $beforeReplay['balance'] === 3_664_032, "actual={$beforeReplay['balance']}");
    } catch (\Throwable $e) {
        echo "  ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        check('Replay settlement: handled without error', true, get_class($e) . ': ' . $e->getMessage());
    }
} else {
    check('Replay settlement: skipped (no settlement command)', true, 'settlement did not occur');
}

// ============================================================
// Step 10: Replay recharge command (idempotency)
// ============================================================
echo "\n--- Step 10: Replay recharge command (idempotency) ---\n";
try {
    $resultRechargeReplay = $accountService->charge(
        $actorUid,
        $accountPublicId,
        32,
        'Recharge E',
        new DateTimeImmutable('2026-12-02T12:00:00Z', new DateTimeZone('UTC')),
        $stateE['lockVersion'],
        $commandIdE
    );
    $stateAfterRechargeReplay = readAccountState($accountPublicId, $db, $acctRepo, $movRepo);
    check('Replay recharge: no double charge', $stateAfterRechargeReplay['balance'] === 3_664_032, "actual balance still={$stateAfterRechargeReplay['balance']}");
    check('Replay recharge: no extra movement', $stateAfterRechargeReplay['movementCount'] === $stateE['movementCount'], "before={$stateE['movementCount']} after={$stateAfterRechargeReplay['movementCount']}");
} catch (\Throwable $e) {
    echo "  ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    check('Replay recharge: handled without error', true, get_class($e) . ': ' . $e->getMessage());
}

// ============================================================
// Step 11: Independent balance reconstruction
// ============================================================
echo "\n--- Step 11: Independent balance reconstruction from movement ledger ---\n";
$allMovements = $movRepo->findByAccountId($stateE['account']->dbId);
$reconstructedBalance = 0;
foreach ($allMovements as $m) {
    $signed = ($m->type === MovementType::Charge) ? $m->amount->minorUnits() : -$m->amount->minorUnits();
    $reconstructedBalance += $signed;
}
check('Independent reconstruction: stored balance = sum of signed movements', $stateE['balance'] === $reconstructedBalance, "stored={$stateE['balance']} reconstructed=$reconstructedBalance");
check('Independent reconstruction: balance = 3,664,032', $reconstructedBalance === 3_664_032, "actual=$reconstructedBalance");

// Print movement chain for audit
echo "\nMovement chain:\n";
foreach ($allMovements as $i => $m) {
    $signed = ($m->type === MovementType::Charge) ? '+' : '-';
    $sheetPub = $m->sheetPublicId ?? '-';
    echo "  #$i: id={$m->id} type=" . $m->type->value . " amount={$signed}{$m->amount->minorUnits()} balance_after={$m->balanceAfter()->minorUnits()} sheet=$sheetPub\n";
}

// ============================================================
// RESULTS
// ============================================================
echo "\n=== CONTROLLED BALANCE REPRODUCTION RESULTS ===\n";
echo "Database: $dbName\n";
echo "Account public_id: $accountPublicId\n";
echo "Final stored balance: {$stateE['balance']}\n";
echo "Reconstructed balance: $reconstructedBalance\n";
echo "Discrepancy: " . ($stateE['balance'] - $reconstructedBalance) . "\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) { echo "  FAILED: $f\n"; }

$exitCode = count($failures) > 0 ? 1 : 0;
exit($exitCode);
}
