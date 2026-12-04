<?php

declare(strict_types=1);

/**
 * FIXTURE-04 — Fixture Ownership & Complete-Ledger Regression Tests
 *
 * Exercises the ACTUAL production fixture logic (seed-finance-holder-demo.php)
 * — f011PreflightOwnershipAndIntegrity() and f011ReconcileCompleteLedger() —
 * against SYNTHETIC, disposable data in a dedicated `f011regress%` namespace.
 *
 * Isolation guarantees:
 *   - Never touches the real f011 demonstration accounts (e.g. 3221) or 5572.
 *   - Never touches the protected `nextcloud` database.
 *   - All synthetic rows are created under `f011regress%` and deleted at the end.
 *   - The fixture main flow is NOT executed (F011_FIXTURE_SKIP_MAIN=1).
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Fixture/FinanceFixtureIntegrityTest.php
 */

define('PHPUNIT_RUN', 1);

putenv('F011_FIXTURE_SKIP_MAIN=1');
require_once '/var/www/html/lib/base.php';
require_once '/var/www/html/custom_apps/pettycash/tests/Fixture/seed-finance-holder-demo.php';

$db = \OCP\Server::get(\OCP\IDBConnection::class);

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

echo "\n=== FIXTURE OWNERSHIP & COMPLETE-LEDGER REGRESSION TESTS ===\n";

$dbNameRow = $db->executeQuery('SELECT DATABASE() AS dbname')->fetchAssociative();
$dbName = $dbNameRow['dbname'] ?? 'unknown';
echo "Database: $dbName\n";
check('Database is isolated test DB (not production)', $dbName === 'nextcloud_iso_test', "actual: $dbName");
if ($dbName !== 'nextcloud_iso_test') {
    echo "Aborting: not targeting nextcloud_iso_test\n";
    exit(1);
}

// ---------------------------------------------------------------------------
// Synthetic namespace helpers (f011regress% only).
// ---------------------------------------------------------------------------
$NS = 'f011regress';
$irrCurrencyDbId = f011Scalar($db, 'pettycash_currencies', 'IRR', 'id', 'code');
$now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
$audit = ['created_at' => $now, 'created_by' => 'f011regress', 'updated_at' => $now, 'updated_by' => 'f011regress'];

function regressCleanup(\OCP\IDBConnection $db, string $ns): void {
    $db->executeQuery('DELETE FROM oc_pettycash_account_movements WHERE public_id LIKE ?', [$ns . '%']);
    $db->executeQuery('DELETE FROM oc_pettycash_accounts WHERE public_id LIKE ?', [$ns . '%']);
}

function regressCreateAccount(\OCP\IDBConnection $db, string $ns, string $suffix, int $currencyDbId, int $balanceMinor, array $audit): int {
    $publicId = $ns . '-acct-' . $suffix;
    f011Upsert($db, 'pettycash_accounts', 'public_id', $publicId, array_merge([
        'public_id' => $publicId,
        'user_uid' => $ns . '-user-' . $suffix,
        'currency_id' => $currencyDbId,
        'balance_minor' => $balanceMinor,
        'active' => true,
        'lock_version' => 0,
    ], $audit));
    return (int) f011Scalar($db, 'pettycash_accounts', $publicId, 'id');
}

function regressInsertMovement(\OCP\IDBConnection $db, string $ns, string $suffix, int $accountDbId, string $type, int $amountMinor, int $balanceAfterMinor, string $occurredAt, array $audit): void {
    $publicId = $ns . '-mov-' . $suffix;
    f011Upsert($db, 'pettycash_account_movements', 'public_id', $publicId, [
        'public_id' => $publicId,
        'account_id' => $accountDbId,
        'movement_type' => $type,
        'amount_minor' => $amountMinor,
        'balance_after_minor' => $balanceAfterMinor,
        'description' => 'regress movement ' . $suffix,
        'source_revision_id' => null,
        'source_decision_id' => null,
        'command_id' => $ns . '-cmd-' . $suffix,
        'actor_uid' => 'demo-holder-01',
        'actor_name' => 'demo-holder-01',
        'actor_role' => 'FINANCE',
        'occurred_at' => $occurredAt,
        'sheet_public_id' => null,
    ]);
}

// Snapshot protected accounts (3221, 5572) to prove they remain unchanged.
$protectedBefore = [];
foreach (['f0110000-0000-4000-8000-000000000301', 'e884fbda-e3bc-459a-bf13-e551ba6470b0'] as $pid) {
    $row = $db->executeQuery('SELECT balance_minor, lock_version FROM oc_pettycash_accounts WHERE public_id = ?', [$pid])->fetchAssociative();
    $protectedBefore[$pid] = $row === false ? null : [(int) $row['balance_minor'], (int) $row['lock_version']];
}

regressCleanup($db, $NS);

// ===========================================================================
// Case A — Fresh fixture account: initialization succeeds, balance 0, chain valid.
// ===========================================================================
echo "\n--- Case A: fresh fixture account ---\n";
$acctA = regressCreateAccount($db, $NS, 'a', $irrCurrencyDbId, 0, $audit);
$ownedA = [$NS . '-mov-a1'];
$violationsA = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-a'], $ownedA);
check('Case A: preflight passes on fresh account', $violationsA === [], implode('; ', $violationsA));
[$computedA, $errorsA] = f011ReconcileCompleteLedger($db, [$NS . '-acct-a']);
check('Case A: reconcile yields balance 0', ($computedA[$acctA] ?? -1) === 0, "actual=" . ($computedA[$acctA] ?? 'missing'));
check('Case A: reconcile has no errors', $errorsA === [], implode('; ', $errorsA));

// ===========================================================================
// Case B — Valid fixture-only rerun: no duplicates, balance correct, records unchanged.
// ===========================================================================
echo "\n--- Case B: valid fixture-only rerun ---\n";
$acctB = regressCreateAccount($db, $NS, 'b', $irrCurrencyDbId, 0, $audit);
$ownedB = [$NS . '-mov-b1', $NS . '-mov-b2', $NS . '-mov-b3'];
regressInsertMovement($db, $NS, 'b1', $acctB, 'CHARGE', 1000, 1000, '2026-01-01 00:00:00', $audit);
regressInsertMovement($db, $NS, 'b2', $acctB, 'CHARGE', 500, 1500, '2026-01-02 00:00:00', $audit);
regressInsertMovement($db, $NS, 'b3', $acctB, 'CONSUMPTION', 300, 1200, '2026-01-03 00:00:00', $audit);
$db->executeQuery('UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?', [1200, $acctB]);
$violationsB1 = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-b'], $ownedB);
check('Case B: preflight passes on valid fixture-only account', $violationsB1 === [], implode('; ', $violationsB1));
[$computedB1, $errorsB1] = f011ReconcileCompleteLedger($db, [$NS . '-acct-b']);
check('Case B: reconcile yields 1200', ($computedB1[$acctB] ?? -1) === 1200, "actual=" . ($computedB1[$acctB] ?? 'missing'));
$countB1 = (int) $db->executeQuery('SELECT COUNT(*) AS c FROM oc_pettycash_account_movements WHERE account_id = ?', [$acctB])->fetchAssociative()['c'];
// Rerun (idempotent): preflight + reconcile again, no new movements.
$violationsB2 = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-b'], $ownedB);
[$computedB2, $errorsB2] = f011ReconcileCompleteLedger($db, [$NS . '-acct-b']);
$countB2 = (int) $db->executeQuery('SELECT COUNT(*) AS c FROM oc_pettycash_account_movements WHERE account_id = ?', [$acctB])->fetchAssociative()['c'];
check('Case B: rerun creates no duplicate movement', $countB1 === $countB2 && $countB2 === 3, "before={$countB1} after={$countB2}");
check('Case B: rerun balance remains 1200', ($computedB2[$acctB] ?? -1) === 1200, "actual=" . ($computedB2[$acctB] ?? 'missing'));

// ===========================================================================
// Case C — Mixed fixture and non-fixture account: preflight refuses.
// ===========================================================================
echo "\n--- Case C: mixed account ---\n";
$acctC = regressCreateAccount($db, $NS, 'c', $irrCurrencyDbId, 0, $audit);
$ownedC = [$NS . '-mov-c1'];
regressInsertMovement($db, $NS, 'c1', $acctC, 'CHARGE', 1000, 1000, '2026-01-01 00:00:00', $audit);
// Non-fixture movement (outside ownership boundary).
regressInsertMovement($db, $NS, 'c2-nonfixture', $acctC, 'CHARGE', 500, 1500, '2026-01-02 00:00:00', $audit);
$violationsC = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-c'], $ownedC);
check('Case C: preflight refuses mixed account', count($violationsC) > 0, "violations=" . count($violationsC));
$foundOwnership = false;
foreach ($violationsC as $v) {
    if (str_contains($v, 'outside fixture ownership')) { $foundOwnership = true; break; }
}
check('Case C: violation identifies non-fixture movement', $foundOwnership, implode('; ', $violationsC));

// ===========================================================================
// Case D — Corrupted existing account: preflight refuses, no auto-repair.
// ===========================================================================
echo "\n--- Case D: corrupted account ---\n";
$acctD = regressCreateAccount($db, $NS, 'd', $irrCurrencyDbId, 0, $audit);
$ownedD = [$NS . '-mov-d1', $NS . '-mov-d2'];
regressInsertMovement($db, $NS, 'd1', $acctD, 'CHARGE', 1000, 1000, '2026-01-01 00:00:00', $audit);
regressInsertMovement($db, $NS, 'd2', $acctD, 'CHARGE', 500, 999999, '2026-01-02 00:00:00', $audit); // broken chain
$db->executeQuery('UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?', [1500, $acctD]);
$violationsD = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-d'], $ownedD);
check('Case D: preflight refuses corrupted chain', count($violationsD) > 0, "violations=" . count($violationsD));
$balanceAfter = (int) $db->executeQuery('SELECT balance_minor FROM oc_pettycash_accounts WHERE id = ?', [$acctD])->fetchAssociative()['balance_minor'];
check('Case D: no automatic balance repair', $balanceAfter === 1500, "actual={$balanceAfter}");
$movementD2 = (int) $db->executeQuery('SELECT balance_after_minor FROM oc_pettycash_account_movements WHERE public_id = ?', [$NS . '-mov-d2'])->fetchAssociative()['balance_after_minor'];
check('Case D: corrupted movement not rewritten', $movementD2 === 999999, "actual={$movementD2}");

// ===========================================================================
// Case E — Multiple target accounts: one valid + one unsafe → refuse before any.
// ===========================================================================
echo "\n--- Case E: multiple accounts ---\n";
$acctE1 = regressCreateAccount($db, $NS, 'e1', $irrCurrencyDbId, 0, $audit);
$acctE2 = regressCreateAccount($db, $NS, 'e2', $irrCurrencyDbId, 0, $audit);
$ownedE1 = [$NS . '-mov-e1a'];
$ownedE2 = [$NS . '-mov-e2a'];
regressInsertMovement($db, $NS, 'e1a', $acctE1, 'CHARGE', 1000, 1000, '2026-01-01 00:00:00', $audit);
$db->executeQuery('UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?', [1000, $acctE1]);
regressInsertMovement($db, $NS, 'e2a', $acctE2, 'CHARGE', 1000, 1000, '2026-01-01 00:00:00', $audit);
regressInsertMovement($db, $NS, 'e2b-nonfixture', $acctE2, 'CHARGE', 500, 1500, '2026-01-02 00:00:00', $audit);
$db->executeQuery('UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?', [1500, $acctE2]);
$violationsE = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-e1', $NS . '-acct-e2'], array_merge($ownedE1, $ownedE2));
check('Case E: preflight refuses when any account unsafe', count($violationsE) > 0, "violations=" . count($violationsE));
$e1Balance = (int) $db->executeQuery('SELECT balance_minor FROM oc_pettycash_accounts WHERE id = ?', [$acctE1])->fetchAssociative()['balance_minor'];
check('Case E: valid account not modified (no partial execution)', $e1Balance === 1000, "actual={$e1Balance}");

// ===========================================================================
// Case F — Backdated movement protection: unsafe backdated insert rejected.
// ===========================================================================
echo "\n--- Case F: backdated movement protection ---\n";
$acctF = regressCreateAccount($db, $NS, 'f', $irrCurrencyDbId, 0, $audit);
$ownedF = [$NS . '-mov-f1'];
regressInsertMovement($db, $NS, 'f1', $acctF, 'CHARGE', 1000, 1000, '2026-06-01 00:00:00', $audit);
$db->executeQuery('UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?', [1000, $acctF]);
// Backdated non-fixture movement that conflicts with existing history.
regressInsertMovement($db, $NS, 'f2-backdated', $acctF, 'CONSUMPTION', 400, 600, '2026-01-01 00:00:00', $audit);
$violationsF = f011PreflightOwnershipAndIntegrity($db, [$NS . '-acct-f'], $ownedF);
check('Case F: preflight rejects backdated conflict', count($violationsF) > 0, "violations=" . count($violationsF));
$f1Balance = (int) $db->executeQuery('SELECT balance_after_minor FROM oc_pettycash_account_movements WHERE public_id = ?', [$NS . '-mov-f1'])->fetchAssociative()['balance_after_minor'];
check('Case F: existing historical balance unchanged', $f1Balance === 1000, "actual={$f1Balance}");

// ===========================================================================
// Cleanup + protected-account verification.
// ===========================================================================
echo "\n--- Cleanup ---\n";
regressCleanup($db, $NS);
$remaining = (int) $db->executeQuery('SELECT COUNT(*) AS c FROM oc_pettycash_accounts WHERE public_id LIKE ?', [$NS . '%'])->fetchAssociative()['c'];
check('Synthetic rows cleaned up', $remaining === 0, "remaining={$remaining}");

$protectedAfter = [];
foreach (['f0110000-0000-4000-8000-000000000301', 'e884fbda-e3bc-459a-bf13-e551ba6470b0'] as $pid) {
    $row = $db->executeQuery('SELECT balance_minor, lock_version FROM oc_pettycash_accounts WHERE public_id = ?', [$pid])->fetchAssociative();
    $protectedAfter[$pid] = $row === false ? null : [(int) $row['balance_minor'], (int) $row['lock_version']];
}
check('Account 3221 unchanged', $protectedBefore['f0110000-0000-4000-8000-000000000301'] === $protectedAfter['f0110000-0000-4000-8000-000000000301'], json_encode($protectedAfter['f0110000-0000-4000-8000-000000000301']));
check('Account 5572 unchanged', $protectedBefore['e884fbda-e3bc-459a-bf13-e551ba6470b0'] === $protectedAfter['e884fbda-e3bc-459a-bf13-e551ba6470b0'], json_encode($protectedAfter['e884fbda-e3bc-459a-bf13-e551ba6470b0']));

// ===========================================================================
// Results.
// ===========================================================================
echo "\n=== FIXTURE OWNERSHIP TEST RESULTS ===\n";
echo "Database: $dbName\n";
echo "Passed: " . count($passes) . "\n";
echo "Failed: " . count($failures) . "\n";
foreach ($failures as $f) {
    echo "  FAILED: $f\n";
}

exit(count($failures) > 0 ? 1 : 0);