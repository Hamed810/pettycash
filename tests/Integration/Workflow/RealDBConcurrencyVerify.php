<?php

declare(strict_types=1);

/**
 * T014 — Service-Level Concurrency Verify
 *
 * Checks the final database state after concurrent settlement workers complete.
 * Verifies: both decisions persisted, movement count, balance, sheet status.
 *
 * Usage:
 *   scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyVerify.php <sheetPublicId>
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudCurrentUser;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudUserDirectory;

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$session = \OCP\Server::get(IUserSession::class);
$actorUid = 'employee1';
$actingUser = $userManager->get($actorUid);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);
$userDirectory = new NextcloudUserDirectory($userManager);

$sheetPublicId = $argv[1] ?? file_get_contents('/tmp/kilo/conc-sheet-public-id.txt');
$sheetPublicId = trim($sheetPublicId);

if (!$sheetPublicId) {
    echo "Usage: $argv[0] <sheetPublicId>\n";
    exit(1);
}

echo "=== T014 Concurrency Verification ===\n";
echo "Sheet public_id: $sheetPublicId\n\n";

$passes = 0;
$failures = 0;

function check(string $name, bool $condition, string $detail = ''): void {
    global $passes, $failures;
    if ($condition) {
        $passes++;
        echo "  PASS: $name" . ($detail ? " — $detail" : "") . "\n";
    } else {
        $failures++;
        echo "  FAIL: $name" . ($detail ? " — $detail" : "") . "\n";
    }
}

// Get sheet
$qb = $db->getQueryBuilder();
$sheet = $qb->select('*')
    ->from('pettycash_sheets')
    ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($sheetPublicId)))
    ->executeQuery()
    ->fetchAssociative();
if (!$sheet) {
    echo "Sheet not found\n";
    exit(1);
}
echo "Sheet status: {$sheet['status']}\n";
echo "Sheet account_id: {$sheet['account_id']}\n";

// Get account
$qb = $db->getQueryBuilder();
$account = $qb->select('*')
    ->from('pettycash_accounts')
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($sheet['account_id'], IQueryBuilder::PARAM_INT)))
    ->executeQuery()
    ->fetchAssociative();
echo "Account balance: {$account['balance_minor']}\n";

// Get transactions
$qb = $db->getQueryBuilder();
$transactions = $qb->select('*')
    ->from('pettycash_transactions')
    ->where($qb->expr()->eq('sheet_id', $qb->createNamedParameter($sheet['id'], IQueryBuilder::PARAM_INT)))
    ->executeQuery()
    ->fetchAllAssociative();
echo "Transactions: " . count($transactions) . "\n";
foreach ($transactions as $tx) {
    echo "  {$tx['public_id']}: stage={$tx['current_stage']} status={$tx['current_status']} final_outcome={$tx['final_outcome']}\n";
}

// Get decisions
$qb = $db->getQueryBuilder();
$decisionQb = $qb->select('*')
    ->from('pettycash_workflow_decisions')
    ->where($qb->expr()->eq('stage', $qb->createNamedParameter('FINANCE')));
$txIds = array_column($transactions, 'id');
$inConditions = [];
foreach ($txIds as $txId) {
    $inConditions[] = $qb->expr()->eq('transaction_id', $qb->createNamedParameter($txId, IQueryBuilder::PARAM_INT));
}
$decisionQb->andWhere($qb->expr()->orX(...$inConditions));
$decisions = $decisionQb->executeQuery()->fetchAllAssociative();
echo "Finance decisions: " . count($decisions) . "\n";
foreach ($decisions as $d) {
    echo "  {$d['public_id']}: tx={$d['transaction_id']} decision={$d['decision']} cmd={$d['command_id']}\n";
}

// Get movements
$qb = $db->getQueryBuilder();
$movements = $qb->select('*')
    ->from('pettycash_account_movements')
    ->where($qb->expr()->eq('account_id', $qb->createNamedParameter($sheet['account_id'], IQueryBuilder::PARAM_INT)))
    ->executeQuery()
    ->fetchAllAssociative();
echo "Account movements: " . count($movements) . "\n";
foreach ($movements as $m) {
    echo "  {$m['public_id']}: type={$m['type']} amount={$m['amount_minor']} sheet_public_id={$m['sheet_public_id']} cmd={$m['command_id']}\n";
}

// Get command results
$qb = $db->getQueryBuilder();
$cmdResults = $qb->select('*')
    ->from('pettycash_command_results')
    ->where($qb->expr()->like('command_id', $qb->createNamedParameter('conc-%')))
    ->executeQuery()
    ->fetchAllAssociative();
echo "Command results: " . count($cmdResults) . "\n";

// Verification checks
check('Both finance decisions persisted', count($decisions) === 2, "found: " . count($decisions));
check('No duplicate aggregate movements (UNIQUE sheet_public_id)', count(array_filter($movements, fn($m) => $m['sheet_public_id'] !== null)) <= 1, "aggregate movements: " . count(array_filter($movements, fn($m) => $m['sheet_public_id'] !== null)));
check('Total movements ≤ 1 (no double deduction)', count($movements) <= 1, "movements: " . count($movements));

// Note: due to the areAllTransactionsTerminal visibility issue with real DB repos,
// aggregate settlement may not trigger. The sheet may stay at FINANCE.
// This is a known limitation documented in the verification report.
$sheetStatus = $sheet['status'];
if ($sheetStatus === 'COMPLETED') {
    check('Sheet completed', true);
    check('Balance decreased by aggregate', $account['balance_minor'] === 875000, "balance: {$account['balance_minor']} (expected 875000)");
} else {
    check('Sheet completed (visibility limitation)', false, "status=$sheetStatus — aggregate settlement not triggered via real DB (areAllTransactionsTerminal reads stale status from DB)");
    check('Balance unchanged (no aggregate movement)', $account['balance_minor'] === 1000000, "balance: {$account['balance_minor']}");
}

// Check that both transactions have Finance-stage decisions
$financeDecisionsByTx = [];
foreach ($decisions as $d) {
    $financeDecisionsByTx[$d['transaction_id']] = $d;
}
$txIds = array_column($transactions, 'id');
check('Both transactions have Finance decisions', count(array_intersect($txIds, array_keys($financeDecisionsByTx))) === 2, "transactions with decisions: " . count(array_intersect($txIds, array_keys($financeDecisionsByTx))));

echo "\n=== T014 CONCURRENCY RESULTS ===\n";
echo "Passed: $passes\n";
echo "Failed: $failures\n";

exit($failures > 0 ? 1 : 0);
}
