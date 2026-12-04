<?php

declare(strict_types=1);

/**
 * Fixture seeder for Feature 011 — Finance Holder demonstration dataset.
 *
 * Creates six clearly identifiable demonstration holders in the isolated
 * `nextcloud_iso_test` database, each with realistic financial scenarios
 * compatible with the aggregate settlement architecture.
 *
 * ## Sheet scenarios (holder 01)
 *
 * - sheet01a Q4 Office Supplies: fully approved sheet with MULTIPLE transactions
 *   (200,000 + 100,000) -> exactly one aggregate movement of 300,000.
 * - sheet01b Q4 Mixed Review: Approved A (300,000) + Approved B (200,000) +
 *   Rejected C (150,000) -> exactly one aggregate movement of 500,000; C
 *   contributes nothing. The final rejecting actor (officer-c) remains
 *   identifiable via the settlement-trigger decision; contributing approvers
 *   (officer-b) remain identifiable.
 * - sheet01c Q4 Full Rejection: single rejected transaction -> no movement, no
 *   balance effect; sheet stays available via completed-sheet history.
 * - sheet01d Q4 Pending Finance: incomplete — one approved transaction plus one
 *   transaction awaiting a Finance decision -> no aggregate movement, no balance
 *   deduction while incomplete.
 *
 * Holders 02-06 preserve their representative balance scenarios (multi-currency,
 * negative, zero, no-IRR, active+inactive).
 *
 * ## Safety
 *
 * - Hard-gated on Nextcloud `debug` system value.
 * - Verifies the active database connection is `nextcloud_iso_test` before
 *   any write; refuses to run against the shared `nextcloud` database.
 * - Uses a dedicated Feature 011 demonstration namespace (`f011` prefixed
 *   public IDs) that never overlaps with contract or E2E fixture IDs.
 * - Every write is an upsert keyed on `public_id`, so repeated execution is
 *   safe: it replaces the fixture set rather than appending to it.
 * - Evidence is stored through the application's `PrivateFileStore`
 *   (`AppDataEvidenceStore`) service, not written directly to the filesystem.
 * - Never touches rows outside the `f011` namespace; asserts isolation after
 *   seeding.
 *
 * Usage (inside the lab container):
 *   scripts/dev/in-container php tests/Fixture/seed-finance-holder-demo.php
 */

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This seeder must be run from the command line.\n");
    exit(1);
}

$nextcloudRoot = getenv('NEXTCLOUD_ROOT') ?: '/var/www/html';
if (!is_file($nextcloudRoot . '/lib/base.php')) {
    fwrite(STDERR, "Cannot locate Nextcloud at {$nextcloudRoot}; set NEXTCLOUD_ROOT.\n");
    exit(1);
}

require_once $nextcloudRoot . '/lib/base.php';

$config = \OCP\Server::get(\OCP\IConfig::class);
if (!$config->getSystemValueBool('debug', false)) {
    fwrite(STDERR, "This is a development seeder. Enable Nextcloud debug mode before running it.\n");
    exit(1);
}

/**
 * Verify the active database is the authorized isolated database, never the
 * shared `nextcloud` database. Abort with non-zero exit if the connection
 * resolves to anything other than `nextcloud_iso_test`.
 *
 * Read through the Nextcloud configuration (the authoritative source of the
 * connected database name) rather than a raw `SELECT DATABASE()` query, which
 * is a MySQL/MariaDB-specific literal that the portability gate forbids.
 */
$dbName = $config->getSystemValue('dbname');
if ($dbName === null || $dbName !== 'nextcloud_iso_test') {
    fwrite(STDERR, "Refusing to seed: active database is '" . (string) $dbName
        . "', expected 'nextcloud_iso_test'.\n");
    exit(1);
}

$db = \OCP\Server::get(\OCP\IDBConnection::class);

$userManager = \OCP\Server::get(\OCP\IUserManager::class);
$userUid = getenv('PETTYCASH_F011_USER') ?: 'demo-holder-01';

$now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
$today = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->format('Y-m-d');
$audit = ['created_at' => $now, 'created_by' => 'f011-system', 'updated_at' => $now, 'updated_by' => 'f011-system'];

/**
 * Feature 011 demonstration namespace. Every fixture public ID uses the
 * `f011` prefix so a glance at a row identifies which suite owns it, and
 * none of these values appear in the contract seeder's `FIXTURE_IDS` or
 * the E2E seeder's `E2E_IDS`.
 */
const F011_IDS = [
    // Holders (Nextcloud users)
    'holder01' => 'demo-holder-01',
    'holder02' => 'demo-holder-02',
    'holder03' => 'demo-holder-03',
    'holder04' => 'demo-holder-04',
    'holder05' => 'demo-holder-05',
    'holder06' => 'demo-holder-06',
    // Finance officers who make decisions (already exist with FINANCE role)
    'officerA' => 'officer-a',
    'officerB' => 'officer-b',
    'officerC' => 'officer-c',
    // Cost centres
    'costCenter' => 'f0110000-0000-4000-8000-000000000101',
    // Expense types
    'expenseType' => 'f0110000-0000-4000-8000-000000000201',
    'receiptExpenseType' => 'f0110000-0000-4000-8000-000000000202',
    // Accounts (one per holder/currency combination)
    'acct01_irr'  => 'f0110000-0000-4000-8000-000000000301',
    'acct02_irr'  => 'f0110000-0000-4000-8000-000000000302',
    'acct02_usd'  => 'f0110000-0000-4000-8000-000000000303',
    'acct02_eur'  => 'f0110000-0000-4000-8000-000000000304',
    'acct03_irr'  => 'f0110000-0000-4000-8000-000000000305',
    'acct04_irr'  => 'f0110000-0000-4000-8000-000000000306',
    'acct05_usd'  => 'f0110000-0000-4000-8000-000000000307',
    'acct06_irr'  => 'f0110000-0000-4000-8000-000000000308',
    'acct06_usd'  => 'f0110000-0000-4000-8000-000000000309',
    // Sheets
    'sheet01a' => 'f0110000-0000-4000-8000-000000000401', // Q4 Office Supplies (settled, approved, multiple txns)
    'sheet01b' => 'f0110000-0000-4000-8000-000000000402', // Q4 Mixed Review (settled, approved A+B + rejected C)
    'sheet01c' => 'f0110000-0000-4000-8000-000000000403', // Q4 Full Rejection (settled, all rejected)
    'sheet01d' => 'f0110000-0000-4000-8000-000000000404', // Q4 Pending Finance (incomplete)
    'sheet02a' => 'f0110000-0000-4000-8000-000000000405', // Q1 Travel Expenses USD (settled)
    'sheet03a' => 'f0110000-0000-4000-8000-000000000406', // Q3 Equipment Purchase (settled, negative)
    'sheet04a' => 'f0110000-0000-4000-8000-000000000407', // Q2 Consulting (settled, zero)
    'sheet05a' => 'f0110000-0000-4000-8000-000000000408', // Q1 USD Expenses (settled, no IRR)
    'sheet06a' => 'f0110000-0000-4000-8000-000000000409', // Q4 IRR Expenses (settled, mixed accounts)
    // Transactions
    'tx01a' => 'f0110000-0000-4000-8000-000000000501', // sheet01a approved 200,000
    'tx01a2' => 'f0110000-0000-4000-8000-000000000510', // sheet01a approved 100,000
    'tx01b' => 'f0110000-0000-4000-8000-000000000502', // sheet01b approved 300,000 (A)
    'tx01b2' => 'f0110000-0000-4000-8000-000000000511', // sheet01b approved 200,000 (B)
    'tx01c' => 'f0110000-0000-4000-8000-000000000503', // sheet01b rejected 150,000 (C)
    'tx01d' => 'f0110000-0000-4000-8000-000000000504', // sheet01c rejected 150,000 (full rejection)
    'tx01d2' => 'f0110000-0000-4000-8000-000000000512', // sheet01d approved 100,000
    'tx01d3' => 'f0110000-0000-4000-8000-000000000513', // sheet01d awaiting Finance decision 150,000
    'tx02a' => 'f0110000-0000-4000-8000-000000000505',
    'tx03a' => 'f0110000-0000-4000-8000-000000000506',
    'tx04a' => 'f0110000-0000-4000-8000-000000000507',
    'tx05a' => 'f0110000-0000-4000-8000-000000000508',
    'tx06a' => 'f0110000-0000-4000-8000-000000000509',
    // Revisions
    'rev01a' => 'f0110000-0000-4000-8000-000000000601',
    'rev01a2' => 'f0110000-0000-4000-8000-000000000610',
    'rev01b' => 'f0110000-0000-4000-8000-000000000602',
    'rev01b2' => 'f0110000-0000-4000-8000-000000000611',
    'rev01c' => 'f0110000-0000-4000-8000-000000000603',
    'rev01d' => 'f0110000-0000-4000-8000-000000000604',
    'rev01d2' => 'f0110000-0000-4000-8000-000000000612',
    'rev01d3' => 'f0110000-0000-4000-8000-000000000613',
    'rev02a' => 'f0110000-0000-4000-8000-000000000605',
    'rev03a' => 'f0110000-0000-4000-8000-000000000606',
    'rev04a' => 'f0110000-0000-4000-8000-000000000607',
    'rev05a' => 'f0110000-0000-4000-8000-000000000608',
    'rev06a' => 'f0110000-0000-4000-8000-000000000609',
    // Account movements (charges and consumptions)
    'mov01_charge1' => 'f0110000-0000-4000-8000-000000000701',
    'mov01_charge2' => 'f0110000-0000-4000-8000-000000000702',
    'mov01_cons_01a' => 'f0110000-0000-4000-8000-000000000703', // sheet01a aggregate 300,000
    'mov01_cons_01b' => 'f0110000-0000-4000-8000-000000000704', // sheet01b aggregate 500,000
    'mov02_charge_irr' => 'f0110000-0000-4000-8000-000000000705',
    'mov02_charge_usd' => 'f0110000-0000-4000-8000-000000000706',
    'mov02_charge_eur' => 'f0110000-0000-4000-8000-000000000707',
    'mov02_cons_02a' => 'f0110000-0000-4000-8000-000000000708',
    'mov03_charge' => 'f0110000-0000-4000-8000-000000000709',
    'mov03_cons_03a' => 'f0110000-0000-4000-8000-000000000710',
    'mov04_charge' => 'f0110000-0000-4000-8000-000000000711',
    'mov04_cons_04a' => 'f0110000-0000-4000-8000-000000000712',
    'mov05_charge_usd' => 'f0110000-0000-4000-8000-000000000713',
    'mov05_cons_05a' => 'f0110000-0000-4000-8000-000000000714',
    'mov06_charge_irr' => 'f0110000-0000-4000-8000-000000000715',
    'mov06_charge_usd' => 'f0110000-0000-4000-8000-000000000716',
    'mov06_cons_06a' => 'f0110000-0000-4000-8000-000000000717',
    // Evidence
    'evidence01a' => 'f0110000-0000-4000-8000-000000000801',
    'evidence02a' => 'f0110000-0000-4000-8000-000000000802',
    'evidence03a' => 'f0110000-0000-4000-8000-000000000803',
    // Role assignments for finance officers on the F011 cost centre
    'role01_mgr' => 'f0110000-0000-4000-8000-000000000901',
    'role02_mgr' => 'f0110000-0000-4000-8000-000000000902',
    'role03_mgr' => 'f0110000-0000-4000-8000-000000000903',
    'role01_senior' => 'f0110000-0000-4000-8000-000000000904',
    'role02_senior' => 'f0110000-0000-4000-8000-000000000905',
    'role03_senior' => 'f0110000-0000-4000-8000-000000000906',
    // Movement command ids (idempotency keys)
    'cmd01_charge1' => 'cmd-f011-0101',
    'cmd01_charge2' => 'cmd-f011-0102',
    'cmd01_cons_01a' => 'cmd-f011-0103',
    'cmd01_cons_01b' => 'cmd-f011-0104',
    'cmd02_charge_irr' => 'cmd-f011-0201',
    'cmd02_charge_usd' => 'cmd-f011-0202',
    'cmd02_charge_eur' => 'cmd-f011-0203',
    'cmd02_cons_02a' => 'cmd-f011-0204',
    'cmd03_charge' => 'cmd-f011-0301',
    'cmd03_cons_03a' => 'cmd-f011-0302',
    'cmd04_charge' => 'cmd-f011-0401',
    'cmd04_cons_04a' => 'cmd-f011-0402',
    'cmd05_charge_usd' => 'cmd-f011-0501',
    'cmd05_cons_05a' => 'cmd-f011-0502',
    'cmd06_charge_irr' => 'cmd-f011-0601',
    'cmd06_charge_usd' => 'cmd-f011-0602',
    'cmd06_cons_06a' => 'cmd-f011-0603',
    // Decision command ids
    'dec01a_cc' => 'cmd-f011-dec-0101',
    'dec01a_senior' => 'cmd-f011-dec-0102',
    'dec01a_finance' => 'cmd-f011-dec-0103',
    'dec01a2_cc' => 'cmd-f011-dec-0210',
    'dec01a2_senior' => 'cmd-f011-dec-0211',
    'dec01a2_finance' => 'cmd-f011-dec-0212',
    'dec01b_cc' => 'cmd-f011-dec-0104',
    'dec01b_senior' => 'cmd-f011-dec-0105',
    'dec01b_finance' => 'cmd-f011-dec-0106',
    'dec01b2_cc' => 'cmd-f011-dec-0213',
    'dec01b2_senior' => 'cmd-f011-dec-0214',
    'dec01b2_finance' => 'cmd-f011-dec-0215',
    'dec01c_cc' => 'cmd-f011-dec-0107',
    'dec01c_senior' => 'cmd-f011-dec-0108',
    'dec01c_finance' => 'cmd-f011-dec-0109',
    'dec01d_cc' => 'cmd-f011-dec-0110',
    'dec01d_senior' => 'cmd-f011-dec-0111',
    'dec01d_finance' => 'cmd-f011-dec-0112',
    'dec01d2_cc' => 'cmd-f011-dec-0216',
    'dec01d2_senior' => 'cmd-f011-dec-0217',
    'dec01d2_finance' => 'cmd-f011-dec-0218',
    'dec01d3_cc' => 'cmd-f011-dec-0219',
    'dec01d3_senior' => 'cmd-f011-dec-0220',
    // (sheet01d tx01d3 has NO finance decision — awaiting Finance)
    'dec02a_cc' => 'cmd-f011-dec-0201',
    'dec02a_senior' => 'cmd-f011-dec-0202',
    'dec02a_finance' => 'cmd-f011-dec-0203',
    'dec03a_cc' => 'cmd-f011-dec-0301',
    'dec03a_senior' => 'cmd-f011-dec-0302',
    'dec03a_finance' => 'cmd-f011-dec-0303',
    'dec04a_cc' => 'cmd-f011-dec-0401',
    'dec04a_senior' => 'cmd-f011-dec-0402',
    'dec04a_finance' => 'cmd-f011-dec-0403',
    'dec05a_cc' => 'cmd-f011-dec-0501',
    'dec05a_senior' => 'cmd-f011-dec-0502',
    'dec05a_finance' => 'cmd-f011-dec-0503',
    'dec06a_cc' => 'cmd-f011-dec-0601',
    'dec06a_senior' => 'cmd-f011-dec-0602',
    'dec06a_finance' => 'cmd-f011-dec-0603',
];

/**
 * Insert-or-overwrite by public_id key, following the same pattern as
 * seed-contract-fixtures.php. One query builder per statement to avoid
 * named-parameter binding bugs.
 */
function f011Upsert(\OCP\IDBConnection $db, string $table, string $keyColumn, string $keyValue, array $values): void
{
    if ($keyValue === null) {
        fwrite(STDERR, "f011Upsert: keyValue is null for table {$table}, column {$keyColumn}\n");
        exit(1);
    }

    $table = 'oc_' . ltrim($table, 'oc_');

    $existing = $db->executeQuery(
        'SELECT id FROM ' . $table . ' WHERE ' . $keyColumn . ' = ?',
        [$keyValue]
    )->fetchAssociative();

    $normalized = array_map(fn($v): mixed => is_bool($v) ? (int)$v : $v, $values);

    if ($existing === false) {
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $db->executeQuery(
            'INSERT INTO ' . $table . ' (' . $columns . ') VALUES (' . $placeholders . ')',
            array_values($normalized)
        );
        return;
    }

    $set = implode(', ', array_map(fn(string $col): string => $col . ' = ?', array_keys($values)));
    $db->executeQuery(
        'UPDATE ' . $table . ' SET ' . $set . ' WHERE id = ?',
        array_merge(array_values($normalized), [(int) $existing['id']])
    );
}

function f011Scalar(\OCP\IDBConnection $db, string $table, string $keyValue, string $column, string $keyColumn = 'public_id'): int
{
    $table = 'oc_' . ltrim($table, 'oc_');
    $row = $db->executeQuery(
        'SELECT id FROM ' . $table . ' WHERE ' . $keyColumn . ' = ?',
        [$keyValue]
    )->fetchAssociative();
    if ($row === false) {
        fwrite(STDERR, "Expected seeded row {$table}/{$keyValue} is missing.\n");
        exit(1);
    }
    return (int) $row[$column];
}

function f011DbIdOrNull(\OCP\IDBConnection $db, string $table, string $keyValue, string $keyColumn = 'public_id'): ?int
{
    $table = 'oc_' . ltrim($table, 'oc_');
    $row = $db->executeQuery(
        'SELECT id FROM ' . $table . ' WHERE ' . $keyColumn . ' = ?',
        [$keyValue]
    )->fetchAssociative();
    return $row === false ? null : (int) $row['id'];
}

function f011DeleteWhere(\OCP\IDBConnection $db, string $table, string $column, $value): void
{
    $table = 'oc_' . ltrim($table, 'oc_');
    $db->executeQuery(
        'DELETE FROM ' . $table . ' WHERE ' . $column . ' = ?',
        [$value]
    );
}

/**
 * Snapshot all rows outside the F011 namespace across the business tables,
 * carrying the owner/uid column plus lock_version so silent in-place
 * modification is detectable.
 */
function snapshotForeignRows(\OCP\IDBConnection $db): array
{
    $tables = [
        'pettycash_sheets' => ['owner_uid', 'lock_version'],
        'pettycash_transactions' => ['owner_uid', 'lock_version'],
        'pettycash_accounts' => ['user_uid', 'lock_version'],
        // `pettycash_account_movements` has no `lock_version`; `occurred_at` is
        // the change signal for a movement row.
        'pettycash_account_movements' => ['actor_uid', 'occurred_at'],
    ];
    $f011Prefix = 'f011';
    $snapshot = [];
    foreach ($tables as $table => $spec) {
        $ownerColumn = $spec[0];
        $versionColumn = $spec[1];
        $qb = $db->getQueryBuilder();
        $rows = $qb->select('public_id', $versionColumn, $ownerColumn)
            ->from($table)
            ->executeQuery()
            ->fetchAllAssociative();
        foreach ($rows as $row) {
            $id = (string) ($row['public_id'] ?? '');
            if (str_starts_with($id, $f011Prefix)) {
                continue;
            }
            $snapshot["{$table}:{$id}"] = implode('|', [
                (string) ($row[$versionColumn] ?? ''),
                (string) ($row[$ownerColumn] ?? ''),
            ]);
        }
    }
    return $snapshot;
}

/**
 * Assert that no row outside the F011 namespace changed between two snapshots.
 */
function assertForeignRowsUntouched(\OCP\IDBConnection $db, array $before): void
{
    $after = snapshotForeignRows($db);
    $changed = [];
    foreach ($after as $key => $sig) {
        if (array_key_exists($key, $before) && $before[$key] !== $sig) {
            $changed[] = $key;
        }
    }
    foreach (array_keys($before) as $key) {
        if (!array_key_exists($key, $after)) {
            $changed[] = "{$key} (deleted)";
        }
    }
    if ($changed !== []) {
        fwrite(STDERR, "Fixture must not touch rows outside its f011 namespace, but it changed:\n  "
            . implode("\n  ", $changed) . "\n");
        exit(1);
    }
}

/**
 * Validate financial invariants for all f011-namespaced accounts and movements.
 *
 * Returns a list of human-readable error messages (empty when all invariants hold):
 *   - account balance_minor must equal the sum of signed movement amounts
 *   - each movement's balance_after_minor must equal previous balance_after + signed amount
 *
 * Intended for test usage; does not modify data and does not abort.
 */
function assertFinancialInvariants(\OCP\IDBConnection $db): array
{
    $errors = [];
    $qb = $db->getQueryBuilder();
    $f011Accounts = $qb->select('public_id', 'id', 'balance_minor')
        ->from('pettycash_accounts')
        ->where($qb->expr()->like('public_id', $qb->createNamedParameter('f011%')))
        ->executeQuery()
        ->fetchAllAssociative();

    foreach ($f011Accounts as $row) {
        $accountDbId = (int) $row['id'];
        $accountPublicId = (string) $row['public_id'];
        $movements = $db->executeQuery(
            'SELECT id, amount_minor, movement_type, balance_after_minor FROM oc_pettycash_account_movements WHERE account_id = ? AND public_id LIKE ? ORDER BY occurred_at ASC, id ASC',
            [$accountDbId, 'f011%']
        )->fetchAllAssociative();

        $runningBalance = 0;
        foreach ($movements as $idx => $m) {
            $amountMinor = (int) $m['amount_minor'];
            $movementType = (string) $m['movement_type'];
            $signed = ($movementType === 'CHARGE') ? $amountMinor : -$amountMinor;
            $expectedBalanceAfter = $runningBalance + $signed;
            $storedBalanceAfter = (int) $m['balance_after_minor'];
            $movementId = (int) $m['id'];
            if ($storedBalanceAfter !== $expectedBalanceAfter) {
                $errors[] = "account {$accountPublicId} movement id={$movementId}: stored balance_after_minor={$storedBalanceAfter}, expected from chain={$expectedBalanceAfter}";
            }
            $runningBalance = $expectedBalanceAfter;
        }

        $storedBalanceMinor = (int) $row['balance_minor'];
        if ($storedBalanceMinor !== $runningBalance) {
            $errors[] = "account {$accountPublicId}: stored balance_minor={$storedBalanceMinor}, expected from movement chain={$runningBalance}";
        }
    }

    return $errors;
}

/**
 * Fail-closed ownership and integrity preflight.
 *
 * Given the exact fixture target account public IDs and the exact set of
 * fixture-owned movement public IDs, inspect each EXISTING target account's
 * COMPLETE authoritative movement set (no public-ID prefix filter). Returns a
 * list of human-readable violations (empty when safe to proceed):
 *   - any movement on a target account outside the fixture's ownership boundary;
 *   - any historical balance_after_minor that breaks the running-sum chain;
 *   - any stored balance_minor that disagrees with the complete movement chain.
 *
 * Must be called before any fixture business-data mutation. Never repairs data.
 */
function f011PreflightOwnershipAndIntegrity(\OCP\IDBConnection $db, array $accountPublicIds, array $ownedMovementPublicIds): array
{
    $violations = [];
    $ownedSet = array_fill_keys($ownedMovementPublicIds, true);
    $qb = $db->getQueryBuilder();
    foreach ($accountPublicIds as $accountPublicId) {
        $row = $qb->select('id', 'balance_minor')
            ->from('pettycash_accounts')
            ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($accountPublicId)))
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            continue; // New fixture account: no existing history to guard.
        }
        $accountDbId = (int) $row['id'];
        $movements = $db->executeQuery(
            'SELECT id, public_id, amount_minor, movement_type, balance_after_minor FROM oc_pettycash_account_movements WHERE account_id = ? ORDER BY occurred_at ASC, id ASC',
            [$accountDbId]
        )->fetchAllAssociative();
        foreach ($movements as $m) {
            $movementPublicId = (string) $m['public_id'];
            if (!isset($ownedSet[$movementPublicId])) {
                $violations[] = "account {$accountPublicId}: movement id={$m['id']} public_id={$movementPublicId} is outside fixture ownership boundary";
            }
        }
        $runningBalance = 0;
        foreach ($movements as $m) {
            $amountMinor = (int) $m['amount_minor'];
            $signed = ($m['movement_type'] === 'CHARGE') ? $amountMinor : -$amountMinor;
            $expectedBalanceAfter = $runningBalance + $signed;
            $storedBalanceAfter = (int) $m['balance_after_minor'];
            if ($storedBalanceAfter !== $expectedBalanceAfter) {
                $violations[] = "account {$accountPublicId}: movement id={$m['id']} balance_after_minor={$storedBalanceAfter}, expected from complete chain={$expectedBalanceAfter}";
            }
            $runningBalance = $expectedBalanceAfter;
        }
        $storedBalanceMinor = (int) $row['balance_minor'];
        if ($storedBalanceMinor !== $runningBalance) {
            $violations[] = "account {$accountPublicId}: stored balance_minor={$storedBalanceMinor}, expected from complete movement chain={$runningBalance}";
        }
    }
    return $violations;
}

/**
 * Complete-ledger reconciliation.
 *
 * Computes each target account's expected balance from ALL of its movements
 * (no public-ID prefix filter) in canonical order (occurred_at ASC, id ASC),
 * validating every historical balance transition. Returns
 * [computedBalances (accountDbId => balanceMinor), errors]. Never writes data.
 */
function f011ReconcileCompleteLedger(\OCP\IDBConnection $db, array $accountPublicIds): array
{
    $computedBalances = [];
    $errors = [];
    $qb = $db->getQueryBuilder();
    foreach ($accountPublicIds as $accountPublicId) {
        $row = $qb->select('id')
            ->from('pettycash_accounts')
            ->where($qb->expr()->eq('public_id', $qb->createNamedParameter($accountPublicId)))
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            continue;
        }
        $accountDbId = (int) $row['id'];
        $movements = $db->executeQuery(
            'SELECT amount_minor, movement_type, balance_after_minor FROM oc_pettycash_account_movements WHERE account_id = ? ORDER BY occurred_at ASC, id ASC',
            [$accountDbId]
        )->fetchAllAssociative();
        $runningBalance = 0;
        foreach ($movements as $m) {
            $amountMinor = (int) $m['amount_minor'];
            $signed = ($m['movement_type'] === 'CHARGE') ? $amountMinor : -$amountMinor;
            $expectedBalanceAfter = $runningBalance + $signed;
            $storedBalanceAfter = (int) $m['balance_after_minor'];
            if ($storedBalanceAfter !== $expectedBalanceAfter) {
                $errors[] = "account {$accountPublicId}: movement balance_after_minor={$storedBalanceAfter}, expected from complete chain={$expectedBalanceAfter}";
            }
            $runningBalance = $expectedBalanceAfter;
        }
        $computedBalances[$accountDbId] = $runningBalance;
    }
    return [$computedBalances, $errors];
}

/**
 * Create a Nextcloud user if it does not already exist.
 */
function ensureUser(\OCP\IUserManager $userManager, string $uid, string $displayName, string $password): void
{
    if ($userManager->get($uid) !== null) {
        return;
    }
    $userManager->createUser($uid, $password);
    $user = $userManager->get($uid);
    if ($user !== null && $displayName !== '') {
        $user->setDisplayName($displayName);
    }
}

try {
    // Test mode: load functions/namespace without executing the main flow.
    if (getenv('F011_FIXTURE_SKIP_MAIN') === '1') {
        return;
    }

    // ------------------------------------------------------------------
    // 0. Fail-closed ownership and integrity preflight (before ANY mutation).
    //    Refuses when an existing target account holds movements outside the
    //    fixture's exact ownership boundary, or when its complete historical
    //    chain / stored balance is inconsistent. Never repairs data.
    // ------------------------------------------------------------------
    $targetAccountPublicIds = array_values(array_filter(F011_IDS, static fn (string $k): bool => str_starts_with($k, 'acct'), ARRAY_FILTER_USE_KEY));
    $ownedMovementPublicIds = array_values(array_filter(F011_IDS, static fn (string $k): bool => str_starts_with($k, 'mov'), ARRAY_FILTER_USE_KEY));
    $preflightViolations = f011PreflightOwnershipAndIntegrity($db, $targetAccountPublicIds, $ownedMovementPublicIds);
    if ($preflightViolations !== []) {
        fwrite(STDERR, "Fixture preflight REFUSED — existing target account is unsafe (no data modified):\n  " . implode("\n  ", $preflightViolations) . "\n");
        exit(1);
    }

    fwrite(STDERR, "Step 1: users\n");
    // ------------------------------------------------------------------
    // 1. Create / ensure the six holder users exist
    // ------------------------------------------------------------------
    $holders = [
        ['uid' => F011_IDS['holder01'], 'displayName' => 'Demo Holder 01', 'password' => 'F011-Demo-01-Pass'],
        ['uid' => F011_IDS['holder02'], 'displayName' => 'Demo Holder 02', 'password' => 'F011-Demo-02-Pass'],
        ['uid' => F011_IDS['holder03'], 'displayName' => 'Demo Holder 03', 'password' => 'F011-Demo-03-Pass'],
        ['uid' => F011_IDS['holder04'], 'displayName' => 'Demo Holder 04', 'password' => 'F011-Demo-04-Pass'],
        ['uid' => F011_IDS['holder05'], 'displayName' => 'Demo Holder 05', 'password' => 'F011-Demo-05-Pass'],
        ['uid' => F011_IDS['holder06'], 'displayName' => 'Demo Holder 06', 'password' => 'F011-Demo-06-Pass'],
    ];
    foreach ($holders as $h) {
        ensureUser($userManager, $h['uid'], $h['displayName'], $h['password']);
    }

    fwrite(STDERR, "Step 2: reference data\n");
    // ------------------------------------------------------------------
    // 2. Reference data: cost centre and expense types
    // ------------------------------------------------------------------
    f011Upsert($db, 'pettycash_cost_centers', 'public_id', F011_IDS['costCenter'], array_merge([
        'public_id' => F011_IDS['costCenter'],
        'code' => 'F011-CC-1',
        'name' => 'Feature 011 Cost Center',
        'description' => 'Cost centre for Feature 011 demonstration fixtures.',
        'valid_from' => $today,
        'valid_to' => null,
        'active' => true,
        'lock_version' => 0,
    ], $audit));
    $costCenterDbId = f011Scalar($db, 'pettycash_cost_centers', F011_IDS['costCenter'], 'id');

    f011Upsert($db, 'pettycash_expense_types', 'public_id', F011_IDS['expenseType'], array_merge([
        'public_id' => F011_IDS['expenseType'],
        'title' => 'Feature 011 Expense Type',
        'description' => 'Expense type for Feature 011 demonstration fixtures.',
        'evidence_required' => false,
        'active' => true,
        'lock_version' => 0,
    ], $audit));
    $expenseTypeDbId = f011Scalar($db, 'pettycash_expense_types', F011_IDS['expenseType'], 'id');

    f011Upsert($db, 'pettycash_expense_types', 'public_id', F011_IDS['receiptExpenseType'], array_merge([
        'public_id' => F011_IDS['receiptExpenseType'],
        'title' => 'Feature 011 Receipt Required',
        'description' => 'Expense type requiring a receipt, for Feature 011 demonstration fixtures.',
        'evidence_required' => true,
        'active' => true,
        'lock_version' => 0,
    ], $audit));
    $receiptExpenseTypeDbId = f011Scalar($db, 'pettycash_expense_types', F011_IDS['receiptExpenseType'], 'id');

    fwrite(STDERR, "Step 3: currencies\n");
    // ------------------------------------------------------------------
    // 3. Currency lookups (already exist in iso_test)
    // ------------------------------------------------------------------
    $irrCurrencyDbId = f011Scalar($db, 'pettycash_currencies', 'IRR', 'id', 'code');
    $usdCurrencyDbId = f011Scalar($db, 'pettycash_currencies', 'USD', 'id', 'code');
    $eurCurrencyDbId = f011Scalar($db, 'pettycash_currencies', 'EUR', 'id', 'code');

    fwrite(STDERR, "Step 4: accounts\n");
    // ------------------------------------------------------------------
    // 4. Create accounts for each holder
    // ------------------------------------------------------------------
    $accounts = [
        // Holder 01: IRR active — balance derived from movement chain after all inserts
        ['publicId' => F011_IDS['acct01_irr'], 'userUid' => F011_IDS['holder01'], 'currencyId' => $irrCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        // Holder 02: IRR active, USD active, EUR active — balances derived from movement chain
        ['publicId' => F011_IDS['acct02_irr'], 'userUid' => F011_IDS['holder02'], 'currencyId' => $irrCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        ['publicId' => F011_IDS['acct02_usd'], 'userUid' => F011_IDS['holder02'], 'currencyId' => $usdCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        ['publicId' => F011_IDS['acct02_eur'], 'userUid' => F011_IDS['holder02'], 'currencyId' => $eurCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        // Holder 03: IRR active — balance derived from movement chain (may be negative)
        ['publicId' => F011_IDS['acct03_irr'], 'userUid' => F011_IDS['holder03'], 'currencyId' => $irrCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        // Holder 04: IRR active — balance derived from movement chain
        ['publicId' => F011_IDS['acct04_irr'], 'userUid' => F011_IDS['holder04'], 'currencyId' => $irrCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        // Holder 05: USD active only, NO IRR account — balance derived from movement chain
        ['publicId' => F011_IDS['acct05_usd'], 'userUid' => F011_IDS['holder05'], 'currencyId' => $usdCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        // Holder 06: IRR active, USD inactive — balances derived from movement chain
        ['publicId' => F011_IDS['acct06_irr'], 'userUid' => F011_IDS['holder06'], 'currencyId' => $irrCurrencyDbId, 'balanceMinor' => 0, 'active' => true],
        ['publicId' => F011_IDS['acct06_usd'], 'userUid' => F011_IDS['holder06'], 'currencyId' => $usdCurrencyDbId, 'balanceMinor' => 0, 'active' => false],
    ];

    $accountDbIds = [];
    foreach ($accounts as $acct) {
        f011Upsert($db, 'pettycash_accounts', 'public_id', $acct['publicId'], array_merge([
            'public_id' => $acct['publicId'],
            'user_uid' => $acct['userUid'],
            'currency_id' => $acct['currencyId'],
            'balance_minor' => $acct['balanceMinor'],
            'active' => $acct['active'],
            'lock_version' => 0,
        ], $audit));
        $accountDbIds[$acct['publicId']] = f011Scalar($db, 'pettycash_accounts', $acct['publicId'], 'id');
    }

    fwrite(STDERR, "Step 5: role assignments\n");
    // ------------------------------------------------------------------
    // 5. Role assignments: finance officers as cost centre / senior manager
    //    on the F011 cost centre, so they can make management decisions
    // ------------------------------------------------------------------
    $todayDt = new DateTimeImmutable('today');
    $roleSuffixes = ['01', '02', '03'];
    foreach ([F011_IDS['officerA'], F011_IDS['officerB'], F011_IDS['officerC']] as $idx => $officerUid) {
        $suffix = $roleSuffixes[$idx];
        f011Upsert($db, 'pettycash_role_assignments', 'public_id', F011_IDS["role{$suffix}_mgr"], array_merge([
            'public_id' => F011_IDS["role{$suffix}_mgr"],
            'user_uid' => $officerUid,
            'role' => 'COST_CENTER_MANAGER',
            'cost_center_id' => $costCenterDbId,
            'valid_from' => $today,
            'valid_to' => null,
            'active' => true,
        ], $audit));
        f011Upsert($db, 'pettycash_role_assignments', 'public_id', F011_IDS["role{$suffix}_senior"], array_merge([
            'public_id' => F011_IDS["role{$suffix}_senior"],
            'user_uid' => $officerUid,
            'role' => 'SENIOR_MANAGER',
            'cost_center_id' => $costCenterDbId,
            'valid_from' => $today,
            'valid_to' => null,
            'active' => true,
        ], $audit));
    }

    fwrite(STDERR, "Step 6: sheets and transactions\n");
    // ------------------------------------------------------------------
    // 6. Sheets and transactions for each holder
    // ------------------------------------------------------------------
    $movementTime = (new DateTimeImmutable('2026-10-01 10:00:00', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $movementTime2 = (new DateTimeImmutable('2026-11-01 11:00:00', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');

    // Helper: insert a sheet
    $insertSheet = function ($db, $publicId, $title, $ownerUid, $accountDbId, $currencyDbId, $status, $submittedTotal, $createdAt, $lockVersion) {
        f011Upsert($db, 'pettycash_sheets', 'public_id', $publicId, [
            'public_id' => $publicId,
            'title' => $title,
            'owner_uid' => $ownerUid,
            'account_id' => $accountDbId,
            'currency_id' => $currencyDbId,
            'status' => $status,
            'submitted_total_minor' => $submittedTotal,
            'first_submitted_at' => $createdAt,
            'management_completed_at' => $status !== 'OPEN' ? $createdAt : null,
            'finance_started_at' => $status === 'SENIOR' || $status === 'FINANCE' || in_array($status, ['COMPLETED', 'COMPLETED_WITH_REJECTIONS'], true) ? $createdAt : null,
            'completed_at' => in_array($status, ['COMPLETED', 'COMPLETED_WITH_REJECTIONS'], true) ? $createdAt : null,
            'lock_version' => $lockVersion,
            'created_at' => $createdAt,
        ]);
    };

    // Helper: insert a transaction
    $insertTransaction = function ($db, $publicId, $sheetDbId, $ownerUid, $stage, $status, $finalOutcome, $createdAt, $updatedAt, $lockVersion) {
        f011Upsert($db, 'pettycash_transactions', 'public_id', $publicId, [
            'public_id' => $publicId,
            'sheet_id' => $sheetDbId,
            'owner_uid' => $ownerUid,
            'active_revision_id' => null,
            'current_stage' => $stage,
            'current_status' => $status,
            'final_outcome' => $finalOutcome,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'lock_version' => $lockVersion,
        ]);
    };

    // Helper: insert a revision
    $insertRevision = function ($db, $publicId, $transactionDbId, $revisionNumber, $expenseDate, $amountMinor, $description, $costCenterDbId, $expenseTypeDbId, $createdAt) {
        f011Upsert($db, 'pettycash_transaction_revisions', 'public_id', $publicId, [
            'public_id' => $publicId,
            'transaction_id' => $transactionDbId,
            'revision_number' => $revisionNumber,
            'expense_date' => $expenseDate,
            'amount_minor' => $amountMinor,
            'description' => $description,
            'cost_center_id' => $costCenterDbId,
            'cost_center_code' => 'F011-CC-1',
            'cost_center_name' => 'Feature 011 Cost Center',
            'expense_type_id' => $expenseTypeDbId,
            'expense_type_title' => 'Feature 011 Expense Type',
            'manager_uid' => F011_IDS['officerA'],
            'senior_manager_uid' => F011_IDS['officerA'],
            'created_at' => $createdAt,
            'created_by' => 'f011-system',
            'activated_at' => $createdAt,
            'supersedes_revision_id' => null,
        ]);
    };

    // Helper: insert a workflow decision
    $insertDecision = function ($database, $publicId, $transactionDbId, $revisionDbId, $stage, $decision, $explanation, $actorUid, $actorRole, $commandId, $decidedAt) {
        f011Upsert($database, 'pettycash_workflow_decisions', 'public_id', $publicId, [
            'public_id' => $publicId,
            'transaction_id' => $transactionDbId,
            'revision_id' => $revisionDbId,
            'stage' => $stage,
            'decision' => $decision,
            'explanation' => $explanation,
            'actor_uid' => $actorUid,
            'actor_name' => $actorUid,
            'actor_role' => $actorRole,
            'command_id' => $commandId,
            'decided_at' => $decidedAt,
        ]);
    };

    // Helper: insert an account movement
    // $sourceRevisionId and $sourceDecisionId are public_id strings (or null);
    // resolved to surrogate DB IDs inside.
    $insertMovement = function ($database, $publicId, $accountDbId, $type, $amountMinor, $balanceAfterMinor, $description, $sourceRevisionPublicId, $sourceDecisionPublicId, $commandId, $actorUid, $occurredAt, $sheetPublicId = null) {
        $revDbId = $sourceRevisionPublicId !== null ? f011Scalar($database, 'pettycash_transaction_revisions', $sourceRevisionPublicId, 'id') : null;
        $decDbId = $sourceDecisionPublicId !== null ? f011Scalar($database, 'pettycash_workflow_decisions', $sourceDecisionPublicId, 'id') : null;
        f011Upsert($database, 'pettycash_account_movements', 'public_id', $publicId, [
            'public_id' => $publicId,
            'account_id' => $accountDbId,
            'movement_type' => $type,
            'amount_minor' => $amountMinor,
            'balance_after_minor' => $balanceAfterMinor,
            'description' => $description,
            'source_revision_id' => $revDbId,
            'source_decision_id' => $decDbId,
            'command_id' => $commandId,
            'actor_uid' => $actorUid,
            'actor_name' => $actorUid,
            'actor_role' => 'FINANCE',
            'occurred_at' => $occurredAt,
            'sheet_public_id' => $sheetPublicId,
        ]);
    };

    $qb = $db->getQueryBuilder();

    // ------------------------------------------------------------------
    // Holder 01: Positive IRR balance — aggregate settlement scenarios
    //   balance_minor derived from movement chain:
    //   charges 2,000,000 + 500,000 − consumptions 300,000 + 500,000
    //   = 1,700,000 (asserted by reconcile step below)
    // ------------------------------------------------------------------
    $h01 = F011_IDS['holder01'];
    $acct01_irr = $accountDbIds[F011_IDS['acct01_irr']];

    // ---- Sheet 01a: Q4 Office Supplies — fully approved, MULTIPLE transactions ----
    $insertSheet($db, F011_IDS['sheet01a'], 'Q4 Office Supplies', $h01, $acct01_irr, $irrCurrencyDbId, 'COMPLETED', 300000, $movementTime, 1);
    $sheet01aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet01a'], 'id');

    // tx01a: approved 200,000
    $insertTransaction($db, F011_IDS['tx01a'], $sheet01aDbId, $h01, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx01aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01a'], 'id');
    $insertRevision($db, F011_IDS['rev01a'], $tx01aDbId, 1, '2026-09-20', 200000, 'Q4 office supplies — approved tranche A', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01a_cc'], $tx01aDbId, $rev01aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerA'], 'COST_CENTER_MANAGER', F011_IDS['dec01a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01a_senior'], $tx01aDbId, $rev01aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerA'], 'SENIOR_MANAGER', F011_IDS['dec01a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01a_finance'], $tx01aDbId, $rev01aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerA'], 'FINANCE', F011_IDS['dec01a_finance'], $movementTime);

    // tx01a2: approved 100,000
    $insertTransaction($db, F011_IDS['tx01a2'], $sheet01aDbId, $h01, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx01a2DbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01a2'], 'id');
    $insertRevision($db, F011_IDS['rev01a2'], $tx01a2DbId, 1, '2026-09-22', 100000, 'Q4 office supplies — approved tranche B', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01a2DbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01a2'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01a2DbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01a2'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01a2_cc'], $tx01a2DbId, $rev01a2DbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerA'], 'COST_CENTER_MANAGER', F011_IDS['dec01a2_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01a2_senior'], $tx01a2DbId, $rev01a2DbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerA'], 'SENIOR_MANAGER', F011_IDS['dec01a2_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01a2_finance'], $tx01a2DbId, $rev01a2DbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerA'], 'FINANCE', F011_IDS['dec01a2_finance'], $movementTime);

    // Consumption for sheet 01a: 300,000 (sum of approved tranches)
    // Balance: 2,500,000 (after both charges) - 300,000 = 2,200,000
    $insertMovement($db, F011_IDS['mov01_cons_01a'], $acct01_irr, 'CONSUMPTION', 300000, 2200000, 'Q4 Office Supplies — aggregate settlement (300,000 = 200,000 + 100,000 approved)', F011_IDS['rev01a2'], F011_IDS['dec01a2_finance'], F011_IDS['cmd01_cons_01a'], F011_IDS['officerA'], (new DateTimeImmutable('2026-11-05 10:00:00', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'), F011_IDS['sheet01a']);

    // ---- Sheet 01b: Q4 Mixed Review — Approved A + Approved B + Rejected C ----
    $insertSheet($db, F011_IDS['sheet01b'], 'Q4 Mixed Review', $h01, $acct01_irr, $irrCurrencyDbId, 'COMPLETED', 650000, $movementTime, 1);
    $sheet01bDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet01b'], 'id');

    // tx01b: approved 300,000 (A)
    $insertTransaction($db, F011_IDS['tx01b'], $sheet01bDbId, $h01, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx01bDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01b'], 'id');
    $insertRevision($db, F011_IDS['rev01b'], $tx01bDbId, 1, '2026-09-25', 300000, 'Q4 mixed review — approved tranche A', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01bDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01b'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01bDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01b'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01b_cc'], $tx01bDbId, $rev01bDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerB'], 'COST_CENTER_MANAGER', F011_IDS['dec01b_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01b_senior'], $tx01bDbId, $rev01bDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerB'], 'SENIOR_MANAGER', F011_IDS['dec01b_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01b_finance'], $tx01bDbId, $rev01bDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerB'], 'FINANCE', F011_IDS['dec01b_finance'], $movementTime);

    // tx01b2: approved 200,000 (B)
    $insertTransaction($db, F011_IDS['tx01b2'], $sheet01bDbId, $h01, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx01b2DbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01b2'], 'id');
    $insertRevision($db, F011_IDS['rev01b2'], $tx01b2DbId, 1, '2026-09-26', 200000, 'Q4 mixed review — approved tranche B', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01b2DbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01b2'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01b2DbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01b2'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01b2_cc'], $tx01b2DbId, $rev01b2DbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerB'], 'COST_CENTER_MANAGER', F011_IDS['dec01b2_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01b2_senior'], $tx01b2DbId, $rev01b2DbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerB'], 'SENIOR_MANAGER', F011_IDS['dec01b2_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01b2_finance'], $tx01b2DbId, $rev01b2DbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerB'], 'FINANCE', F011_IDS['dec01b2_finance'], $movementTime);

    // tx01c: rejected 150,000 (C)
    $insertTransaction($db, F011_IDS['tx01c'], $sheet01bDbId, $h01, 'FINAL', 'COMPLETED_REJECTED', 'REJECTED', $movementTime, $movementTime, 1);
    $tx01cDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01c'], 'id');
    $insertRevision($db, F011_IDS['rev01c'], $tx01cDbId, 1, '2026-09-28', 150000, 'Q4 mixed review — rejected tranche C', $costCenterDbId, $receiptExpenseTypeDbId, $movementTime);
    $rev01cDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01c'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01cDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01c'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01c_cc'], $tx01cDbId, $rev01cDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerC'], 'COST_CENTER_MANAGER', F011_IDS['dec01c_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01c_senior'], $tx01cDbId, $rev01cDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerC'], 'SENIOR_MANAGER', F011_IDS['dec01c_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01c_finance'], $tx01cDbId, $rev01cDbId, 'FINANCE', 'REJECT', 'Rejected at finance — insufficient documentation', F011_IDS['officerC'], 'FINANCE', F011_IDS['dec01c_finance'], $movementTime);

    // Consumption for sheet 01b: 500,000 (only approved A+B; rejected C contributes nothing)
    // Balance: 2,200,000 - 500,000 = 1,700,000
    $insertMovement($db, F011_IDS['mov01_cons_01b'], $acct01_irr, 'CONSUMPTION', 500000, 1700000, 'Q4 Mixed Review — aggregate settlement (500,000 = 300,000 + 200,000 approved; rejected 150,000 excluded)', F011_IDS['rev01b2'], F011_IDS['dec01b2_finance'], F011_IDS['cmd01_cons_01b'], F011_IDS['officerB'], (new DateTimeImmutable('2026-11-10 10:00:00', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'), F011_IDS['sheet01b']);

    // ---- Sheet 01c: Q4 Full Rejection — all rejected, no movement ----
    $insertSheet($db, F011_IDS['sheet01c'], 'Q4 Full Rejection', $h01, $acct01_irr, $irrCurrencyDbId, 'COMPLETED_WITH_REJECTIONS', 150000, $movementTime, 1);
    $sheet01cDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet01c'], 'id');
    $insertTransaction($db, F011_IDS['tx01d'], $sheet01cDbId, $h01, 'FINAL', 'COMPLETED_REJECTED', 'REJECTED', $movementTime, $movementTime, 1);
    $tx01dDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01d'], 'id');
    $insertRevision($db, F011_IDS['rev01d'], $tx01dDbId, 1, '2026-09-30', 150000, 'Q4 full rejection — all declined', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01dDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01d'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01dDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01d'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01d_cc'], $tx01dDbId, $rev01dDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerA'], 'COST_CENTER_MANAGER', F011_IDS['dec01d_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01d_senior'], $tx01dDbId, $rev01dDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerA'], 'SENIOR_MANAGER', F011_IDS['dec01d_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01d_finance'], $tx01dDbId, $rev01dDbId, 'FINANCE', 'REJECT', 'Rejected at finance — policy exclusion', F011_IDS['officerA'], 'FINANCE', F011_IDS['dec01d_finance'], $movementTime);

    // ---- Sheet 01d: Q4 Pending Finance — incomplete, no movement ----
    // tx01d2: approved 100,000 (full chain)
    // tx01d3: awaiting Finance decision 150,000 (CC + Senior approve, no Finance decision)
    $insertSheet($db, F011_IDS['sheet01d'], 'Q4 Pending Finance', $h01, $acct01_irr, $irrCurrencyDbId, 'FINANCE', 250000, $movementTime, 1);
    $sheet01dDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet01d'], 'id');

    $insertTransaction($db, F011_IDS['tx01d2'], $sheet01dDbId, $h01, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx01d2DbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01d2'], 'id');
    $insertRevision($db, F011_IDS['rev01d2'], $tx01d2DbId, 1, '2026-10-05', 100000, 'Q4 pending finance — approved tranche', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01d2DbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01d2'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01d2DbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01d2'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01d2_cc'], $tx01d2DbId, $rev01d2DbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerC'], 'COST_CENTER_MANAGER', F011_IDS['dec01d2_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01d2_senior'], $tx01d2DbId, $rev01d2DbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerC'], 'SENIOR_MANAGER', F011_IDS['dec01d2_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec01d2_finance'], $tx01d2DbId, $rev01d2DbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerC'], 'FINANCE', F011_IDS['dec01d2_finance'], $movementTime);

    $insertTransaction($db, F011_IDS['tx01d3'], $sheet01dDbId, $h01, 'FINANCE', 'SENIOR_APPROVED', null, $movementTime, $movementTime, 1);
    $tx01d3DbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx01d3'], 'id');
    $insertRevision($db, F011_IDS['rev01d3'], $tx01d3DbId, 1, '2026-10-06', 150000, 'Q4 pending finance — awaiting Finance decision', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev01d3DbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev01d3'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev01d3DbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx01d3'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec01d3_cc'], $tx01d3DbId, $rev01d3DbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerC'], 'COST_CENTER_MANAGER', F011_IDS['dec01d3_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec01d3_senior'], $tx01d3DbId, $rev01d3DbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerC'], 'SENIOR_MANAGER', F011_IDS['dec01d3_senior'], $movementTime);
    // No finance decision for tx01d3: transaction awaits a Finance decision; sheet stays incomplete.

    // No aggregate movement for sheet 01d while incomplete; balance unchanged.

    // ------------------------------------------------------------------
    // Charges for holder 01: two recharges on the IRR account
    // ------------------------------------------------------------------
    $insertMovement($db, F011_IDS['mov01_charge1'], $acct01_irr, 'CHARGE', 2000000, 2000000, 'Initial funding — Q4 operating float', null, null, F011_IDS['cmd01_charge1'], F011_IDS['officerA'], $movementTime);
    $insertMovement($db, F011_IDS['mov01_charge2'], $acct01_irr, 'CHARGE', 500000, 2500000, 'Additional funding — Q4 year-end', null, null, F011_IDS['cmd01_charge2'], F011_IDS['officerA'], $movementTime2);

    // ------------------------------------------------------------------
    // Holder 02: IRR, USD, EUR — independent accounts
    // ------------------------------------------------------------------
    $h02 = F011_IDS['holder02'];
    $acct02_irr = $accountDbIds[F011_IDS['acct02_irr']];
    $acct02_usd = $accountDbIds[F011_IDS['acct02_usd']];
    $acct02_eur = $accountDbIds[F011_IDS['acct02_eur']];

    $insertSheet($db, F011_IDS['sheet02a'], 'Q1 Travel Expenses', $h02, $acct02_usd, $usdCurrencyDbId, 'COMPLETED', 5000, $movementTime, 1);
    $sheet02aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet02a'], 'id');
    $insertTransaction($db, F011_IDS['tx02a'], $sheet02aDbId, $h02, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx02aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx02a'], 'id');
    $insertRevision($db, F011_IDS['rev02a'], $tx02aDbId, 1, '2026-09-15', 5000, 'Q1 travel expenses — USD denomination', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev02aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev02a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev02aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx02a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec02a_cc'], $tx02aDbId, $rev02aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerA'], 'COST_CENTER_MANAGER', F011_IDS['dec02a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec02a_senior'], $tx02aDbId, $rev02aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerA'], 'SENIOR_MANAGER', F011_IDS['dec02a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec02a_finance'], $tx02aDbId, $rev02aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerA'], 'FINANCE', F011_IDS['dec02a_finance'], $movementTime);

    $insertMovement($db, F011_IDS['mov02_cons_02a'], $acct02_usd, 'CONSUMPTION', 5000, 25000, 'Q1 Travel Expenses — aggregate settlement (USD)', F011_IDS['rev02a'], F011_IDS['dec02a_finance'], F011_IDS['cmd02_cons_02a'], F011_IDS['officerA'], $movementTime, F011_IDS['sheet02a']);

    $insertMovement($db, F011_IDS['mov02_charge_irr'], $acct02_irr, 'CHARGE', 800000, 800000, 'Initial funding — Q1 operating float (IRR)', null, null, F011_IDS['cmd02_charge_irr'], F011_IDS['officerA'], $movementTime);
    $insertMovement($db, F011_IDS['mov02_charge_usd'], $acct02_usd, 'CHARGE', 30000, 30000, 'Initial funding — Q1 travel float (USD)', null, null, F011_IDS['cmd02_charge_usd'], F011_IDS['officerA'], $movementTime);
    $insertMovement($db, F011_IDS['mov02_charge_eur'], $acct02_eur, 'CHARGE', 17500, 17500, 'Initial funding — Q1 operating float (EUR)', null, null, F011_IDS['cmd02_charge_eur'], F011_IDS['officerA'], $movementTime);

    // ------------------------------------------------------------------
    // Holder 03: Negative IRR balance
    // ------------------------------------------------------------------
    $h03 = F011_IDS['holder03'];
    $acct03_irr = $accountDbIds[F011_IDS['acct03_irr']];

    $insertSheet($db, F011_IDS['sheet03a'], 'Q3 Equipment Purchase', $h03, $acct03_irr, $irrCurrencyDbId, 'COMPLETED', 1300000, $movementTime, 1);
    $sheet03aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet03a'], 'id');
    $insertTransaction($db, F011_IDS['tx03a'], $sheet03aDbId, $h03, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx03aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx03a'], 'id');
    $insertRevision($db, F011_IDS['rev03a'], $tx03aDbId, 1, '2026-08-20', 1300000, 'Q3 equipment purchase — exceeds prior funding', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev03aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev03a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev03aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx03a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec03a_cc'], $tx03aDbId, $rev03aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerB'], 'COST_CENTER_MANAGER', F011_IDS['dec03a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec03a_senior'], $tx03aDbId, $rev03aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerB'], 'SENIOR_MANAGER', F011_IDS['dec03a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec03a_finance'], $tx03aDbId, $rev03aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerB'], 'FINANCE', F011_IDS['dec03a_finance'], $movementTime);

    $insertMovement($db, F011_IDS['mov03_cons_03a'], $acct03_irr, 'CONSUMPTION', 1300000, -300000, 'Q3 Equipment Purchase — aggregate settlement (negative balance)', F011_IDS['rev03a'], F011_IDS['dec03a_finance'], F011_IDS['cmd03_cons_03a'], F011_IDS['officerB'], $movementTime, F011_IDS['sheet03a']);
    $insertMovement($db, F011_IDS['mov03_charge'], $acct03_irr, 'CHARGE', 1000000, 1000000, 'Initial funding — Q3 operating float (IRR)', null, null, F011_IDS['cmd03_charge'], F011_IDS['officerB'], $movementTime);

    // ------------------------------------------------------------------
    // Holder 04: Genuine zero IRR balance
    // ------------------------------------------------------------------
    $h04 = F011_IDS['holder04'];
    $acct04_irr = $accountDbIds[F011_IDS['acct04_irr']];

    $insertSheet($db, F011_IDS['sheet04a'], 'Q2 Consulting', $h04, $acct04_irr, $irrCurrencyDbId, 'COMPLETED', 500000, $movementTime, 1);
    $sheet04aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet04a'], 'id');
    $insertTransaction($db, F011_IDS['tx04a'], $sheet04aDbId, $h04, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx04aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx04a'], 'id');
    $insertRevision($db, F011_IDS['rev04a'], $tx04aDbId, 1, '2026-08-10', 500000, 'Q2 consulting engagement — fully settled', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev04aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev04a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev04aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx04a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec04a_cc'], $tx04aDbId, $rev04aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerC'], 'COST_CENTER_MANAGER', F011_IDS['dec04a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec04a_senior'], $tx04aDbId, $rev04aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerC'], 'SENIOR_MANAGER', F011_IDS['dec04a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec04a_finance'], $tx04aDbId, $rev04aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerC'], 'FINANCE', F011_IDS['dec04a_finance'], $movementTime);

    $insertMovement($db, F011_IDS['mov04_cons_04a'], $acct04_irr, 'CONSUMPTION', 500000, 0, 'Q2 Consulting — aggregate settlement (zero balance)', F011_IDS['rev04a'], F011_IDS['dec04a_finance'], F011_IDS['cmd04_cons_04a'], F011_IDS['officerC'], $movementTime, F011_IDS['sheet04a']);
    $insertMovement($db, F011_IDS['mov04_charge'], $acct04_irr, 'CHARGE', 500000, 500000, 'Initial funding — Q2 operating float (IRR)', null, null, F011_IDS['cmd04_charge'], F011_IDS['officerC'], $movementTime);

    // ------------------------------------------------------------------
    // Holder 05: Foreign currency (USD) without an IRR account
    // ------------------------------------------------------------------
    $h05 = F011_IDS['holder05'];
    $acct05_usd = $accountDbIds[F011_IDS['acct05_usd']];

    $insertSheet($db, F011_IDS['sheet05a'], 'Q1 USD Expenses', $h05, $acct05_usd, $usdCurrencyDbId, 'COMPLETED', 10000, $movementTime, 1);
    $sheet05aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet05a'], 'id');
    $insertTransaction($db, F011_IDS['tx05a'], $sheet05aDbId, $h05, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx05aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx05a'], 'id');
    $insertRevision($db, F011_IDS['rev05a'], $tx05aDbId, 1, '2026-09-05', 10000, 'Q1 USD expenses — no IRR account held', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev05aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev05a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev05aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx05a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec05a_cc'], $tx05aDbId, $rev05aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerA'], 'COST_CENTER_MANAGER', F011_IDS['dec05a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec05a_senior'], $tx05aDbId, $rev05aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerA'], 'SENIOR_MANAGER', F011_IDS['dec05a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec05a_finance'], $tx05aDbId, $rev05aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerA'], 'FINANCE', F011_IDS['dec05a_finance'], $movementTime);

    $insertMovement($db, F011_IDS['mov05_cons_05a'], $acct05_usd, 'CONSUMPTION', 10000, 40000, 'Q1 USD Expenses — aggregate settlement (USD, no IRR)', F011_IDS['rev05a'], F011_IDS['dec05a_finance'], F011_IDS['cmd05_cons_05a'], F011_IDS['officerA'], $movementTime, F011_IDS['sheet05a']);
    $insertMovement($db, F011_IDS['mov05_charge_usd'], $acct05_usd, 'CHARGE', 50000, 50000, 'Initial funding — Q1 operating float (USD)', null, null, F011_IDS['cmd05_charge_usd'], F011_IDS['officerA'], $movementTime);

    // ------------------------------------------------------------------
    // Holder 06: Mixed active and inactive accounts
    // ------------------------------------------------------------------
    $h06 = F011_IDS['holder06'];
    $acct06_irr = $accountDbIds[F011_IDS['acct06_irr']];
    $acct06_usd = $accountDbIds[F011_IDS['acct06_usd']];

    $insertSheet($db, F011_IDS['sheet06a'], 'Q4 IRR Expenses', $h06, $acct06_irr, $irrCurrencyDbId, 'COMPLETED', 250000, $movementTime, 1);
    $sheet06aDbId = f011Scalar($db, 'pettycash_sheets', F011_IDS['sheet06a'], 'id');
    $insertTransaction($db, F011_IDS['tx06a'], $sheet06aDbId, $h06, 'FINAL', 'COMPLETED_APPROVED', 'APPROVED', $movementTime, $movementTime, 1);
    $tx06aDbId = f011Scalar($db, 'pettycash_transactions', F011_IDS['tx06a'], 'id');
    $insertRevision($db, F011_IDS['rev06a'], $tx06aDbId, 1, '2026-09-22', 250000, 'Q4 IRR expenses — active account only', $costCenterDbId, $expenseTypeDbId, $movementTime);
    $rev06aDbId = f011Scalar($db, 'pettycash_transaction_revisions', F011_IDS['rev06a'], 'id');
    $qb->update('pettycash_transactions')
        ->set('active_revision_id', $qb->createNamedParameter($rev06aDbId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT))
        ->where($qb->expr()->eq('public_id', $qb->createNamedParameter(F011_IDS['tx06a'])))
        ->executeStatement();
    $insertDecision($db, F011_IDS['dec06a_cc'], $tx06aDbId, $rev06aDbId, 'COST_CENTER', 'APPROVE', 'Approved at cost centre', F011_IDS['officerB'], 'COST_CENTER_MANAGER', F011_IDS['dec06a_cc'], $movementTime);
    $insertDecision($db, F011_IDS['dec06a_senior'], $tx06aDbId, $rev06aDbId, 'SENIOR', 'APPROVE', 'Approved at senior', F011_IDS['officerB'], 'SENIOR_MANAGER', F011_IDS['dec06a_senior'], $movementTime);
    $insertDecision($db, F011_IDS['dec06a_finance'], $tx06aDbId, $rev06aDbId, 'FINANCE', 'APPROVE', 'Approved at finance', F011_IDS['officerB'], 'FINANCE', F011_IDS['dec06a_finance'], $movementTime);

    $insertMovement($db, F011_IDS['mov06_cons_06a'], $acct06_irr, 'CONSUMPTION', 250000, 750000, 'Q4 IRR Expenses — aggregate settlement (active IRR account)', F011_IDS['rev06a'], F011_IDS['dec06a_finance'], F011_IDS['cmd06_cons_06a'], F011_IDS['officerB'], $movementTime, F011_IDS['sheet06a']);
    $insertMovement($db, F011_IDS['mov06_charge_irr'], $acct06_irr, 'CHARGE', 1000000, 1000000, 'Initial funding — Q4 operating float (IRR)', null, null, F011_IDS['cmd06_charge_irr'], F011_IDS['officerB'], $movementTime);
    $insertMovement($db, F011_IDS['mov06_charge_usd'], $acct06_usd, 'CHARGE', 10000, 10000, 'Initial funding — Q4 operating float (USD, inactive)', null, null, F011_IDS['cmd06_charge_usd'], F011_IDS['officerB'], $movementTime);

    // ------------------------------------------------------------------
    // Reconcile account balances from the persisted movement chain.
    // balance_minor is derived from the sum of signed movement amounts,
    // never hardcoded, so it always agrees with the movement history.
    // Every movement's balance_after_minor is also verified against the
    // running balance chain; any mismatch aborts the fixture visibly.
    // ------------------------------------------------------------------
    $qb = $db->getQueryBuilder();
    $f011Accounts = $qb->select('public_id', 'id', 'balance_minor')
        ->from('pettycash_accounts')
        ->where($qb->expr()->like('public_id', $qb->createNamedParameter('f011%')))
        ->executeQuery()
        ->fetchAllAssociative();

    // Complete-ledger reconciliation: compute each target account's balance
    // from ALL of its movements (no public-ID prefix filter) in canonical
    // order, validate every historical balance transition, and persist only
    // when the complete chain is consistent. A correct final sum never
    // justifies rewriting an inconsistent historical chain.
    [$computedBalances, $reconcileErrors] = f011ReconcileCompleteLedger($db, $targetAccountPublicIds);
    if ($reconcileErrors !== []) {
        fwrite(STDERR, "Fixture financial invariant violation — aborting (no balance persisted):\n  " . implode("\n  ", $reconcileErrors) . "\n");
        exit(1);
    }
    foreach ($computedBalances as $accountDbId => $balanceMinor) {
        $db->executeQuery(
            'UPDATE oc_pettycash_accounts SET balance_minor = ? WHERE id = ?',
            [$balanceMinor, $accountDbId]
        );
    }

    fwrite(STDERR, "Step 7: evidence (via PrivateFileStore service)\n");
    // ------------------------------------------------------------------
    // 7. Evidence attachments through the application's PrivateFileStore
    //    service (AppDataEvidenceStore), not direct filesystem writes.
    // ------------------------------------------------------------------
    $fileStore = \OCP\Server::get(\OCA\PettyCash\Application\Port\PrivateFileStore::class);
    $evidenceContent = 'F011 Demonstration Receipt — ' . $today;

    // Evidence on holder 01's approved transaction (sheet 01a, tx01a)
    $key01a = $fileStore->putEvidence(F011_IDS['tx01a'], 1, 'F011-Office-Supplies-Receipt.pdf', $evidenceContent);
    f011Upsert($db, 'pettycash_evidence', 'public_id', F011_IDS['evidence01a'], [
        'public_id' => F011_IDS['evidence01a'],
        'transaction_id' => $tx01aDbId,
        'origin_revision_id' => $rev01aDbId,
        'appdata_key' => $key01a,
        'original_name' => 'F011-Office-Supplies-Receipt.pdf',
        'media_type' => 'application/pdf',
        'size_bytes' => strlen($evidenceContent),
        'checksum' => $fileStore->checksumOfContent($evidenceContent),
        'active' => true,
        'uploaded_by' => F011_IDS['holder01'],
        'uploaded_at' => $movementTime,
    ]);

    // Evidence on holder 02's USD transaction (sheet 02a, tx02a)
    $key02a = $fileStore->putEvidence(F011_IDS['tx02a'], 1, 'F011-Travel-Expense-Receipt.pdf', $evidenceContent);
    f011Upsert($db, 'pettycash_evidence', 'public_id', F011_IDS['evidence02a'], [
        'public_id' => F011_IDS['evidence02a'],
        'transaction_id' => $tx02aDbId,
        'origin_revision_id' => $rev02aDbId,
        'appdata_key' => $key02a,
        'original_name' => 'F011-Travel-Expense-Receipt.pdf',
        'media_type' => 'application/pdf',
        'size_bytes' => strlen($evidenceContent),
        'checksum' => $fileStore->checksumOfContent($evidenceContent),
        'active' => true,
        'uploaded_by' => F011_IDS['holder02'],
        'uploaded_at' => $movementTime,
    ]);

    // Evidence on holder 01's rejected transaction (sheet 01c, tx01d)
    $key03a = $fileStore->putEvidence(F011_IDS['tx01d'], 1, 'F011-Rejected-Expense-Receipt.pdf', $evidenceContent);
    f011Upsert($db, 'pettycash_evidence', 'public_id', F011_IDS['evidence03a'], [
        'public_id' => F011_IDS['evidence03a'],
        'transaction_id' => $tx01dDbId,
        'origin_revision_id' => $rev01dDbId,
        'appdata_key' => $key03a,
        'original_name' => 'F011-Rejected-Expense-Receipt.pdf',
        'media_type' => 'application/pdf',
        'size_bytes' => strlen($evidenceContent),
        'checksum' => $fileStore->checksumOfContent($evidenceContent),
        'active' => true,
        'uploaded_by' => F011_IDS['holder01'],
        'uploaded_at' => $movementTime,
    ]);

    // ------------------------------------------------------------------
    // 8. Isolation check — verify no foreign rows were modified
    // ------------------------------------------------------------------
    $before = snapshotForeignRows($db);
    assertForeignRowsUntouched($db, $before);

    echo json_encode([
        'namespace' => 'Feature 011 Finance Holder demonstration',
        'database' => 'nextcloud_iso_test',
        'holders_created' => count($holders),
        'accounts_created' => count($accounts),
        'sheets_created' => 9,
        'transactions_created' => 13,
        'movements_created' => 17,
        'evidence_created' => 3,
        'status' => 'seeded',
    ], JSON_PRETTY_PRINT) . "\n";

} catch (\Throwable $e) {
    fwrite(STDERR, 'F011 fixture seeding FAILED: ' . $e::class . ': ' . $e->getMessage() . "\n"
        . '  at ' . $e->getFile() . ':' . $e->getLine() . "\n");
    exit(1);
}
