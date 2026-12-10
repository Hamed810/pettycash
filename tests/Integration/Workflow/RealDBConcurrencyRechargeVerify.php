<?php

declare(strict_types=1);

/**
 * T014 — Concurrent Recharge and Settlement Verify
 *
 * Checks the final database state after concurrent settlement + recharge workers.
 * Verifies: both operations persisted, correct balance, no lost update, no duplicate deduction.
 *
 * Usage:
 *   scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyRechargeVerify.php <accountPublicId> <rechargeAmount>
 */

if (!defined('PHPUNIT_RUN')) {
    define('PHPUNIT_RUN', 1);
}

require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/vendor/autoload.php';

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

$accountPublicId = $argv[1] ?? '';
$rechargeAmount = (int) ($argv[2] ?? 200000);

if (!$accountPublicId) {
    echo "Usage: $argv[0] <accountPublicId> <rechargeAmount>\n";
    exit(1);
}

echo "=== T014 Concurrent Recharge + Settlement Verification ===\n";
echo "Account public_id: $accountPublicId\n";
echo "Recharge amount: $rechargeAmount\n\n";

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

// Get account
$qb = $db->getQueryBuilder();
$account = $qb->select('*')
    ->from('pettycash_accounts')
    ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($accountPublicId)))
    ->executeQuery()
    ->fetchAssociative();
if (!$account) {
    echo "Account not found\n";
    exit(1);
}
echo "Account balance: {$account['balance_minor']}\n";
echo "Account lock_version: {$account['lock_version']}\n";

// Get movements for this account
$qb = $db->getQueryBuilder();
$movements = $qb->select('*')
    ->from('pettycash_account_movements')
    ->where($qb->expr()->eq('account_id', $qb->createNamedParameter($account['id'], IQueryBuilder::PARAM_INT)))
    ->orderBy('occurred_at')
    ->executeQuery()
    ->fetchAllAssociative();
echo "Account movements: " . count($movements) . "\n";
foreach ($movements as $m) {
    echo "  {$m['public_id']}: type={$m['movement_type']} amount={$m['amount_minor']} balance_after={$m['balance_after_minor']} sheet_public_id={$m['sheet_public_id']} cmd={$m['command_id']}\n";
}

// Get command results
$qb = $db->getQueryBuilder();
$cmdResults = $qb->select('*')
    ->from('pettycash_command_results')
    ->where($qb->expr()->in('command_id', ['conc-cmd-1', 'conc-recharge-cmd']))
    ->executeQuery()
    ->fetchAllAssociative();
echo "Command results: " . count($cmdResults) . "\n";
foreach ($cmdResults as $c) {
    echo "  {$c['command_id']}: status={$c['result_status']} response=" . substr($c['response_json'], 0, 200) . "\n";
}

// Verification checks
$initialBalance = 1_000_000;
$settlementAmount = 125_000;
$expectedBalance = $initialBalance + $rechargeAmount - $settlementAmount;

check('Account balance is 1,075,000 (1,000,000 + 200,000 - 125,000)',
    $account['balance_minor'] === $expectedBalance,
    "actual: {$account['balance_minor']}, expected: $expectedBalance");

$settlementMovements = array_values(array_filter($movements, fn($m) => $m['movement_type'] === 'CONSUMPTION'));
check('Exactly one settlement (consumption) movement', count($settlementMovements) === 1, "count: " . count($settlementMovements));

if (count($settlementMovements) === 1) {
    check('Settlement movement amount = 125,000', $settlementMovements[0]['amount_minor'] === 125_000, "amount: " . $settlementMovements[0]['amount_minor']);
    check('Settlement movement balance_after = ' . ($initialBalance - $settlementAmount), $settlementMovements[0]['balance_after_minor'] === ($initialBalance - $settlementAmount), "balance_after: " . $settlementMovements[0]['balance_after_minor']);
}

$rechargeMovements = array_values(array_filter($movements, fn($m) => $m['movement_type'] === 'RECHARGE'));
check('Exactly one recharge movement', count($rechargeMovements) === 1, "count: " . count($rechargeMovements));

if (count($rechargeMovements) === 1) {
    check('Recharge movement amount = ' . $rechargeAmount, $rechargeMovements[0]['amount_minor'] === $rechargeAmount, "amount: " . $rechargeMovements[0]['amount_minor']);
}

// Check command results
$settleCmd = array_values(array_filter($cmdResults, fn($c) => $c['command_id'] === 'conc-cmd-1'));
$rechargeCmd = array_values(array_filter($cmdResults, fn($c) => $c['command_id'] === 'conc-recharge-cmd'));
check('Settlement command result exists', count($settleCmd) === 1, "found: " . count($settleCmd));
check('Recharge command result exists', count($rechargeCmd) === 1, "found: " . count($rechargeCmd));

// Check balance consistency: final balance should match last movement's balance_after
if (count($movements) > 0) {
    $lastMovement = end($movements);
    check('Final balance matches last movement balance_after',
        $account['balance_minor'] === $lastMovement['balance_after_minor'],
        "balance: {$account['balance_minor']}, last movement balance_after: {$lastMovement['balance_after_minor']}");
}

echo "\n=== T014 CONCURRENT RECHARGE RESULTS ===\n";
echo "Passed: $passes\n";
echo "Failed: $failures\n";

exit($failures > 0 ? 1 : 0);
}
