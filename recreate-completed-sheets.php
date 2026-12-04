#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Re-create the 7 missing completed Demo sheets after test cleanup.
 * Only creates sheets that are missing from the demonstration dataset.
 */

require '/var/www/html/lib/base.php';

use OCA\PettyCash\Application\Account\AccountService;
use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\ManagementReviewService;
use OCA\PettyCash\Application\Workflow\SubmitSheet;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCP\IUserManager;
use OCP\IUserSession;

$userSession = \OCP\Server::get(IUserSession::class);
$userManager = \OCP\Server::get(IUserManager::class);
$sheetService = \OCP\Server::get(SheetService::class);
$transactionService = \OCP\Server::get(TransactionService::class);
$submitSheet = \OCP\Server::get(SubmitSheet::class);
$managementReviewService = \OCP\Server::get(ManagementReviewService::class);
$financeSettlementService = \OCP\Server::get(FinanceSettlementService::class);
$accountService = \OCP\Server::get(AccountService::class);
$costCenterRepository = \OCP\Server::get(CostCenterRepository::class);
$expenseTypeRepository = \OCP\Server::get(ExpenseTypeRepository::class);
$accountRepository = \OCP\Server::get(AccountRepository::class);
$expenseSheetRepository = \OCP\Server::get(ExpenseSheetRepository::class);
$expenseTransactionRepository = \OCP\Server::get(ExpenseTransactionRepository::class);

$db = \OCP\Server::get(\OCP\IDBConnection::class);

function nextCommandId(): string {
    return (string) Uuid::random();
}

function asUser(string $uid): void {
    global $userSession, $userManager;
    $user = $userManager->get($uid);
    $userSession->setUser($user);
    echo "  acting as $uid\n";
}

function getAccountPublicId(string $userUid, string $currencyCode): ?string {
    global $accountRepository;
    $accounts = $accountRepository->findAllByUserUid($userUid);
    foreach ($accounts as $account) {
        if ((string) $account->currencyCode() === $currencyCode && $account->active) {
            return $account->id;
        }
    }
    return null;
}

function readSheetVersion(string $sheetPublicId): int {
    global $expenseSheetRepository;
    $sheet = $expenseSheetRepository->findByPublicId($sheetPublicId);
    return $sheet ? (int) $sheet->lockVersion : -1;
}

function readTransactionVersion(string $transactionPublicId): int {
    global $expenseTransactionRepository;
    $tx = $expenseTransactionRepository->findByPublicId($transactionPublicId);
    return $tx ? (int) $tx->lockVersion : -1;
}

echo "=== Re-creating missing completed Demo sheets ===\n\n";

// Verify database identity
$dbNameRow = $db->executeQuery('SELECT DATABASE() AS dbname')->fetchAssociative();
echo "Database: " . ($dbNameRow['dbname'] ?? 'unknown') . "\n";

$costCenter = $costCenterRepository->findByCode('E2E-CC-1');
$costCenterPublicId = $costCenter->publicId;

$expenseType = $expenseTypeRepository->findByPublicId('e2e-demo-expense-type-001');
$expenseTypePublicId = $expenseType->publicId;

// Missing sheets: [holder, targetState, description]
$missingSheets = [
    ['demo-holder-03', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 1'],
    ['demo-holder-04', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 2'],
    ['demo-holder-05', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 3'],
    ['demo-holder-06', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 1'],
    ['demo-holder-01', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 2'],
    ['demo-holder-02', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 3'],
    ['demo-holder-03', 'COMPLETED_REJECTED', 'Demo Completed Rejected Sheet 1'],
];

$holders = [
    'demo-holder-01' => ['IRR'],
    'demo-holder-02' => ['IRR', 'USD', 'EUR'],
    'demo-holder-03' => ['IRR'],
    'demo-holder-04' => ['IRR'],
    'demo-holder-05' => ['USD'],
    'demo-holder-06' => ['IRR', 'USD'],
];

$created = 0;
$totalTx = 0;

foreach ($missingSheets as [$holderUid, $targetState, $title]) {
    echo "\n--- $title (holder=$holderUid, target=$targetState) ---\n";

    $holderCurrencies = $holders[$holderUid];
    $accountCurrency = $holderCurrencies[0];
    $accountPublicId = getAccountPublicId($holderUid, $accountCurrency);
    if ($accountPublicId === null) {
        fwrite(STDERR, "  ERROR: No account for $holderUid/$accountCurrency\n");
        continue;
    }

    asUser($holderUid);
    try {
        $sheet = $sheetService->createSheet($title, $accountPublicId);
        $sheetPublicId = $sheet->id;
        echo "  Sheet created: $sheetPublicId\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "  createSheet failed: " . $e->getMessage() . "\n");
        continue;
    }

    asUser($holderUid);
    $transactionIds = [];
    for ($txIndex = 1; $txIndex <= 5; $txIndex++) {
        $amountMinor = 10000 + ($txIndex * 1000);
        try {
            $tx = $transactionService->createTransaction(
                $sheetPublicId,
                '2026-12-01',
                $amountMinor,
                nextCommandId(),
                "Demo transaction $txIndex on $title",
                $costCenterPublicId,
                $expenseTypePublicId
            );
            $transactionIds[] = $tx->id;
        } catch (\Throwable $e) {
            fwrite(STDERR, "  createTransaction $txIndex failed: " . $e->getMessage() . "\n");
        }
    }

    if (count($transactionIds) !== 5) {
        fwrite(STDERR, "  ERROR: Expected 5 transactions, got " . count($transactionIds) . "\n");
        continue;
    }

    // Submit
    asUser($holderUid);
    $sheetVersion = readSheetVersion($sheetPublicId);
    try {
        $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
    } catch (\Throwable $e) {
        fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
    }

    // CC approve all
    asUser('officer-a');
    foreach ($transactionIds as $txIndex => $txPublicId) {
        $txVersion = readTransactionVersion($txPublicId);
        try {
            $managementReviewService->recordDecision(
                $txPublicId, WorkflowStage::CostCenter,
                Decision::from('APPROVE'), 'Demo cost center approval',
                nextCommandId(), $txVersion
            );
        } catch (\Throwable $e) {
            fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
        }
    }

    // Senior approve all
    asUser('officer-a');
    foreach ($transactionIds as $txIndex => $txPublicId) {
        $txVersion = readTransactionVersion($txPublicId);
        try {
            $managementReviewService->recordDecision(
                $txPublicId, WorkflowStage::Senior,
                Decision::from('APPROVE'), 'Demo senior approval',
                nextCommandId(), $txVersion
            );
        } catch (\Throwable $e) {
            fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
        }
    }

    // Finance decisions
    asUser('officer-a');
    if ($targetState === 'COMPLETED_APPROVED') {
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId, Decision::from('APPROVE'),
                    'Demo finance approval', nextCommandId(), $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (all approved)\n";
    } elseif ($targetState === 'COMPLETED_MIXED') {
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            $decision = ($txIndex < 3) ? 'APPROVE' : 'REJECT';
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId, Decision::from($decision),
                    'Demo finance ' . strtolower($decision), nextCommandId(), $txVersion
                );
                echo "  Finance $decision tx$txIndex\n";
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance $decision tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (mixed)\n";
    } elseif ($targetState === 'COMPLETED_REJECTED') {
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId, Decision::from('REJECT'),
                    'Demo finance rejection', nextCommandId(), $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance reject tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (all rejected)\n";
    }

    $created++;
    $totalTx += count($transactionIds);
}

echo "\n=== Re-creation Complete ===\n";
echo "Sheets created: $created\n";
echo "Transactions created: $totalTx\n";

// Verify
$sheetCount = $db->executeQuery('SELECT COUNT(*) FROM oc_pettycash_sheets WHERE title LIKE "Demo %"')->fetchOne();
$txCount = $db->executeQuery('SELECT COUNT(*) FROM oc_pettycash_transactions t JOIN oc_pettycash_sheets s ON t.sheet_id = s.id WHERE s.title LIKE "Demo %"')->fetchOne();
echo "Total Demo sheets in DB: $sheetCount\n";
echo "Total Demo transactions in DB: $txCount\n";
