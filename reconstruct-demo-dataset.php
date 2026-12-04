#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Reconstruct the e2e-fixture-data-integrity demonstration dataset (20 sheets, 100 transactions)
 * through the actual application workflow in nextcloud_iso_test.
 */

require '/var/www/html/lib/base.php';

use OCA\PettyCash\Application\Account\AccountService;
use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Application\Evidence\EvidenceService;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\ManagementReviewService;
use OCA\PettyCash\Application\Workflow\SubmitSheet;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\TransactionStatus;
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
$evidenceService = \OCP\Server::get(EvidenceService::class);
$accountService = \OCP\Server::get(AccountService::class);
$costCenterRepository = \OCP\Server::get(CostCenterRepository::class);
$expenseTypeRepository = \OCP\Server::get(ExpenseTypeRepository::class);
$currencyRepository = \OCP\Server::get(CurrencyRepository::class);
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
    if ($user === null) {
        fwrite(STDERR, "Unknown user: $uid\n");
        exit(1);
    }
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

function ensureAccountSelfService(string $userUid, string $currencyCode): ?string {
    global $accountService, $accountRepository;
    $existing = getAccountPublicId($userUid, $currencyCode);
    if ($existing !== null) {
        return $existing;
    }
    try {
        $result = $accountService->createFor($userUid, $userUid, $currencyCode);
        return $result['account']['public_id'] ?? null;
    } catch (\Throwable $e) {
        fwrite(STDERR, "  createFor self-service failed for $userUid/$currencyCode: " . $e->getMessage() . "\n");
        return null;
    }
}

function chargeAccount(string $actorUid, string $accountPublicId, int $amountMinor, string $description): void {
    global $accountService, $accountRepository;
    $account = $accountRepository->findByPublicId($accountPublicId);
    if ($account === null) {
        fwrite(STDERR, "  charge: account not found $accountPublicId\n");
        return;
    }
    try {
        $accountService->charge(
            $actorUid,
            $accountPublicId,
            $amountMinor,
            $description,
            new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC')),
            (int) $account->lockVersion,
            nextCommandId()
        );
        echo "    charged $accountPublicId $amountMinor\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "  charge failed: " . $e->getMessage() . "\n");
    }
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

echo "=== Demo Dataset Reconstruction ===\n\n";

// Verify database identity
$dbNameRow = $db->executeQuery('SELECT DATABASE() AS dbname')->fetchAssociative();
echo "Database: " . ($dbNameRow['dbname'] ?? 'unknown') . "\n";
if (($dbNameRow['dbname'] ?? '') !== 'nextcloud_iso_test') {
    fwrite(STDERR, "ERROR: Not targeting nextcloud_iso_test!\n");
    exit(1);
}

// Resolve cost center and expense type
$costCenter = $costCenterRepository->findByCode('E2E-CC-1');
if ($costCenter === null) {
    $costCenter = $costCenterRepository->findByCode('CC-100');
}
if ($costCenter === null) {
    fwrite(STDERR, "ERROR: No cost center found\n");
    exit(1);
}
$costCenterPublicId = $costCenter->publicId;
echo "Cost center: $costCenterPublicId\n";

$expenseType = $expenseTypeRepository->findByPublicId('e2e-demo-expense-type-001');
if ($expenseType === null) {
    fwrite(STDERR, "ERROR: Demo expense type not found\n");
    exit(1);
}
$expenseTypePublicId = $expenseType->publicId;
echo "Expense type: $expenseTypePublicId\n";

// Define holders and their accounts
$holders = [
    'demo-holder-01' => ['IRR'],
    'demo-holder-02' => ['IRR', 'USD', 'EUR'],
    'demo-holder-03' => ['IRR'],
    'demo-holder-04' => ['IRR'],
    'demo-holder-05' => ['USD'],
    'demo-holder-06' => ['IRR', 'USD'],
];

// Ensure accounts exist for all holders (self-service: each user creates their own)
echo "\n=== Ensuring accounts ===\n";
foreach ($holders as $uid => $currencies) {
    asUser($uid);
    foreach ($currencies as $ccy) {
        $pid = ensureAccountSelfService($uid, $ccy);
        if ($pid === null) {
            $existing = getAccountPublicId($uid, $ccy);
            if ($existing !== null) {
                echo "  $uid/$ccy: existing $existing\n";
            } else {
                echo "  $uid/$ccy: COULD NOT ENSURE\n";
            }
        } else {
            echo "  $uid/$ccy: created $pid\n";
        }
    }
}

// Charge accounts (officer-a has Finance role)
echo "\n=== Charging accounts ===\n";
asUser('officer-a');
$charges = [
    'demo-holder-01' => [['IRR', 500000, 'Demo recharge']],
    'demo-holder-02' => [['IRR', 300000, 'Demo recharge'], ['USD', 10000, 'Demo recharge USD'], ['EUR', 5000, 'Demo recharge EUR']],
    'demo-holder-03' => [['IRR', 100000, 'Demo recharge']],
    'demo-holder-04' => [['IRR', 50000, 'Demo recharge']],
    'demo-holder-05' => [['USD', 20000, 'Demo recharge USD']],
    'demo-holder-06' => [['IRR', 200000, 'Demo recharge'], ['USD', 5000, 'Demo recharge USD']],
];
foreach ($charges as $uid => $currencyCharges) {
    foreach ($currencyCharges as [$ccy, $amount, $desc]) {
        $pid = getAccountPublicId($uid, $ccy);
        if ($pid === null) {
            echo "  $uid/$ccy: no account to charge\n";
            continue;
        }
        chargeAccount('officer-a', $pid, $amount, $desc);
    }
}

echo "\n=== Creating 20 sheets with 100 transactions ===\n";

// Sheet plan: [holder, targetState, description]
$sheetPlan = [
    // Draft (2 sheets, 10 transactions) - not submitted
    ['demo-holder-01', 'DRAFT', 'Demo Draft Sheet 1'],
    ['demo-holder-02', 'DRAFT', 'Demo Draft Sheet 2'],
    // Awaiting Cost Center review (3 sheets, 15 transactions)
    ['demo-holder-03', 'COST_CENTER', 'Demo CC Queue Sheet 1'],
    ['demo-holder-04', 'COST_CENTER', 'Demo CC Queue Sheet 2'],
    ['demo-holder-05', 'COST_CENTER', 'Demo CC Queue Sheet 3'],
    // Awaiting Senior review (3 sheets, 15 transactions)
    ['demo-holder-01', 'SENIOR', 'Demo Senior Queue Sheet 1'],
    ['demo-holder-02', 'SENIOR', 'Demo Senior Queue Sheet 2'],
    ['demo-holder-03', 'SENIOR', 'Demo Senior Queue Sheet 3'],
    // Awaiting Finance review (3 sheets, 15 transactions)
    ['demo-holder-04', 'FINANCE', 'Demo Finance Queue Sheet 1'],
    ['demo-holder-05', 'FINANCE', 'Demo Finance Queue Sheet 2'],
    ['demo-holder-06', 'FINANCE', 'Demo Finance Queue Sheet 3'],
    // Returned for correction (2 sheets, 10 transactions)
    ['demo-holder-01', 'CORRECTION', 'Demo Returned Sheet 1'],
    ['demo-holder-02', 'CORRECTION', 'Demo Returned Sheet 2'],
    // Completed all approved (3 sheets, 15 transactions)
    ['demo-holder-03', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 1'],
    ['demo-holder-04', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 2'],
    ['demo-holder-05', 'COMPLETED_APPROVED', 'Demo Completed Approved Sheet 3'],
    // Completed mixed decisions (3 sheets, 15 transactions)
    ['demo-holder-06', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 1'],
    ['demo-holder-01', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 2'],
    ['demo-holder-02', 'COMPLETED_MIXED', 'Demo Completed Mixed Sheet 3'],
    // Completed all rejected (1 sheet, 5 transactions)
    ['demo-holder-03', 'COMPLETED_REJECTED', 'Demo Completed Rejected Sheet 1'],
];

$sheetResults = [];
$sheetCounter = 0;

foreach ($sheetPlan as $index => [$holderUid, $targetState, $title]) {
    $sheetCounter++;
    echo "\n--- Sheet $sheetCounter/20: $title (holder=$holderUid, target=$targetState) ---\n";

    // Select account for this holder
    $holderCurrencies = $holders[$holderUid];
    $accountCurrency = $holderCurrencies[0];
    $accountPublicId = getAccountPublicId($holderUid, $accountCurrency);
    if ($accountPublicId === null) {
        fwrite(STDERR, "  ERROR: No account for $holderUid/$accountCurrency\n");
        continue;
    }

    // Step 1: Create sheet as holder
    asUser($holderUid);
    try {
        $sheet = $sheetService->createSheet($title, $accountPublicId);
        $sheetPublicId = $sheet->id;
        echo "  Sheet created: $sheetPublicId\n";
    } catch (\Throwable $e) {
        fwrite(STDERR, "  createSheet failed: " . $e->getMessage() . "\n");
        continue;
    }

    // Step 2: Create 5 transactions
    asUser($holderUid);
    $transactionIds = [];
    for ($txIndex = 1; $txIndex <= 5; $txIndex++) {
        $amountMinor = 10000 + ($txIndex * 1000);
        $expenseDate = '2026-12-01';
        $description = "Demo transaction $txIndex on $title";
        try {
            $tx = $transactionService->createTransaction(
                $sheetPublicId,
                $expenseDate,
                $amountMinor,
                nextCommandId(),
                $description,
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
    echo "  5 transactions created\n";

    $sheetResult = [
        'sheetPublicId' => $sheetPublicId,
        'holderUid' => $holderUid,
        'targetState' => $targetState,
        'transactionIds' => $transactionIds,
        'accountCurrency' => $accountCurrency,
        'accountPublicId' => $accountPublicId,
    ];

    // Step 3: Apply workflow based on target state
    if ($targetState === 'DRAFT') {
        echo "  State: DRAFT (not submitted)\n";
    } elseif ($targetState === 'COST_CENTER') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
            echo "  Sheet submitted → COST_CENTER queue\n";
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }
    } elseif ($targetState === 'SENIOR') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
            echo "  Sheet submitted\n";
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
                echo "  CC approve tx$txIndex\n";
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
                echo "  Senior approve tx$txIndex\n";
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: SENIOR queue\n";
    } elseif ($targetState === 'FINANCE') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: FINANCE queue\n";
    } elseif ($targetState === 'CORRECTION') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        $returnTx = $transactionIds[0];
        $txVersion = readTransactionVersion($returnTx);
        try {
            $financeSettlementService->recordDecision(
                $returnTx,
                Decision::from('RETURN'),
                'Demo finance return for correction',
                nextCommandId(),
                $txVersion
            );
            echo "  Finance returned tx0 → correction\n";
        } catch (\Throwable $e) {
            fwrite(STDERR, "  Finance return failed: " . $e->getMessage() . "\n");
        }
        echo "  State: CORRECTION\n";
    } elseif ($targetState === 'COMPLETED_APPROVED') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId,
                    Decision::from('APPROVE'),
                    'Demo finance approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (all approved)\n";
    } elseif ($targetState === 'COMPLETED_MIXED') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            $decision = ($txIndex < 3) ? 'APPROVE' : 'REJECT';
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId,
                    Decision::from($decision),
                    'Demo finance ' . strtolower($decision),
                    nextCommandId(),
                    $txVersion
                );
                echo "  Finance $decision tx$txIndex\n";
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance $decision tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (mixed)\n";
    } elseif ($targetState === 'COMPLETED_REJECTED') {
        asUser($holderUid);
        $sheetVersion = readSheetVersion($sheetPublicId);
        try {
            $submitSheet->execute($sheetPublicId, nextCommandId(), $sheetVersion);
        } catch (\Throwable $e) {
            fwrite(STDERR, "  submit failed: " . $e->getMessage() . "\n");
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::CostCenter,
                    Decision::from('APPROVE'),
                    'Demo cost center approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  CC approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $managementReviewService->recordDecision(
                    $txPublicId,
                    WorkflowStage::Senior,
                    Decision::from('APPROVE'),
                    'Demo senior approval',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Senior approve tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }

        asUser('officer-a');
        foreach ($transactionIds as $txIndex => $txPublicId) {
            $txVersion = readTransactionVersion($txPublicId);
            try {
                $financeSettlementService->recordDecision(
                    $txPublicId,
                    Decision::from('REJECT'),
                    'Demo finance rejection',
                    nextCommandId(),
                    $txVersion
                );
            } catch (\Throwable $e) {
                fwrite(STDERR, "  Finance reject tx$txIndex failed: " . $e->getMessage() . "\n");
            }
        }
        echo "  State: COMPLETED (all rejected)\n";
    }

    $sheetResults[] = $sheetResult;
}

echo "\n=== Reconstruction Complete ===\n";
echo "Sheets created: " . count($sheetResults) . "\n";
$totalTx = 0;
foreach ($sheetResults as $r) {
    $totalTx += count($r['transactionIds']);
}
echo "Transactions created: $totalTx\n";

// Verify counts in database
$sheetCount = $db->executeQuery('SELECT COUNT(*) FROM oc_pettycash_sheets WHERE title LIKE "Demo %"')->fetchOne();
$txCount = $db->executeQuery('SELECT COUNT(*) FROM oc_pettycash_transactions t JOIN oc_pettycash_sheets s ON t.sheet_id = s.id WHERE s.title LIKE "Demo %"')->fetchOne();
echo "Demo sheets in DB: $sheetCount\n";
echo "Demo transactions in DB: $txCount\n";

// Show sheet statuses
echo "\n=== Sheet Statuses ===\n";
$rows = $db->executeQuery('SELECT public_id, title, status, owner_uid FROM oc_pettycash_sheets WHERE title LIKE "Demo %" ORDER BY id')->fetchAllAssociative();
foreach ($rows as $row) {
    echo "  {$row['status']} | {$row['owner_uid']} | {$row['title']} | {$row['public_id']}\n";
}
