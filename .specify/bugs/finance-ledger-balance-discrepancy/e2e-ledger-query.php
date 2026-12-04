<?php

declare(strict_types=1);

/**
 * Read-only reconciliation helper for the financial-ledger browser E2E mission.
 *
 * This script only issues SELECT statements. It never writes to the application
 * database, the filesystem, or the Nextcloud runtime. It is invoked through the
 * repository wrapper `scripts/dev/in-container`, so it reads the effective
 * application database configuration instead of hardcoding credentials.
 *
 * Modes:
 *   safety  --holder=<uid>
 *   account --account=<account-public-id>
 *   lookup  --title=<sheet-title> [--owner=<uid>]
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

/**
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function normaliseRow(array $row): array
{
    foreach ($row as $key => $value) {
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1 && $key !== 'public_id') {
            $row[$key] = (int)$value;
        }
    }
    return $row;
}

/**
 * @param list<mixed> $params
 * @return array<string, mixed>|null
 */
function fetchOne(PDO $pdo, string $sql, array $params = []): ?array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $row = $statement->fetch();
    return $row === false ? null : normaliseRow($row);
}

/**
 * @param list<mixed> $params
 * @return list<array<string, mixed>>
 */
function fetchAll(PDO $pdo, string $sql, array $params = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return array_map('normaliseRow', $statement->fetchAll());
}

/**
 * @param list<mixed> $params
 */
function fetchValue(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}

/**
 * @return array<string, mixed>
 */
function accountSnapshot(PDO $pdo, string $publicId): array
{
    $account = fetchOne($pdo, <<<'SQL'
        SELECT a.id, a.public_id, a.user_uid, a.currency_id, a.balance_minor, a.active,
               a.created_at, a.created_by, a.updated_at, a.updated_by, a.lock_version,
               c.code AS currency_code, c.minor_unit
        FROM oc_pettycash_accounts a
        JOIN oc_pettycash_currencies c ON c.id = a.currency_id
        WHERE a.public_id = ?
        SQL, [$publicId]);

    if ($account === null) {
        throw new RuntimeException('Account not found: ' . $publicId);
    }

    $movements = fetchAll($pdo, <<<'SQL'
        SELECT id, public_id, account_id, movement_type, amount_minor, balance_after_minor,
               description, source_revision_id, source_decision_id, command_id,
               actor_uid, actor_name, actor_role, occurred_at, sheet_public_id
        FROM oc_pettycash_account_movements
        WHERE account_id = ?
        ORDER BY id ASC
        SQL, [$account['id']]);

    $running = 0;
    $chainOk = true;
    $chain = [];
    $signedTotal = 0;
    foreach ($movements as &$movement) {
        $signed = $movement['movement_type'] === 'CONSUMPTION'
            ? -1 * (int)$movement['amount_minor']
            : (int)$movement['amount_minor'];
        $expectedAfter = $running + $signed;
        $delta = (int)$movement['balance_after_minor'] - $expectedAfter;
        if ($delta !== 0) {
            $chainOk = false;
        }
        $movement['signed_amount_minor'] = $signed;
        $movement['chain_expected_after_minor'] = $expectedAfter;
        $movement['chain_delta_minor'] = $delta;
        $chain[] = [
            'id' => $movement['id'],
            'public_id' => $movement['public_id'],
            'movement_type' => $movement['movement_type'],
            'signed_amount_minor' => $signed,
            'stored_balance_after_minor' => (int)$movement['balance_after_minor'],
            'chain_expected_after_minor' => $expectedAfter,
            'chain_delta_minor' => $delta,
            'sheet_public_id' => $movement['sheet_public_id'],
        ];
        $running = $expectedAfter;
        $signedTotal += $signed;
    }
    unset($movement);

    $lastBalanceAfter = $movements === [] ? 0 : (int)$movements[array_key_last($movements)]['balance_after_minor'];
    if ((int)$account['balance_minor'] !== $signedTotal) {
        $chainOk = false;
    }
    if ($movements !== [] && $lastBalanceAfter !== (int)$account['balance_minor']) {
        $chainOk = false;
    }

    $sheets = fetchAll($pdo, <<<'SQL'
        SELECT id, public_id, title, owner_uid, account_id, currency_id, status,
               submitted_total_minor, created_at, first_submitted_at, management_completed_at,
               finance_started_at, completed_at, lock_version
        FROM oc_pettycash_sheets
        WHERE account_id = ?
        ORDER BY id ASC
        SQL, [$account['id']]);

    foreach ($sheets as &$sheet) {
        $transactions = fetchAll($pdo, <<<'SQL'
            SELECT t.id, t.public_id, t.sheet_id, t.owner_uid, t.active_revision_id,
                   t.current_stage, t.current_status, t.final_outcome, t.created_at,
                   t.updated_at, t.lock_version,
                   r.public_id AS revision_public_id, r.revision_number,
                   r.expense_date, r.amount_minor, r.description,
                   r.cost_center_id, r.cost_center_code, r.cost_center_name,
                   r.expense_type_id, r.expense_type_title,
                   r.manager_uid, r.senior_manager_uid, r.created_by AS revision_created_by,
                   r.created_at AS revision_created_at, r.activated_at
            FROM oc_pettycash_transactions t
            LEFT JOIN oc_pettycash_transaction_revisions r ON r.id = t.active_revision_id
            WHERE t.sheet_id = ?
            ORDER BY t.id ASC
            SQL, [$sheet['id']]);

        foreach ($transactions as &$transaction) {
            $transaction['revision_count'] = (int)fetchValue(
                $pdo,
                'SELECT COUNT(*) FROM oc_pettycash_transaction_revisions WHERE transaction_id = ?',
                [$transaction['id']]
            );

            $decisions = fetchAll($pdo, <<<'SQL'
                SELECT id, public_id, transaction_id, revision_id, stage, decision, explanation,
                       actor_uid, actor_name, actor_role, command_id, decided_at
                FROM oc_pettycash_workflow_decisions
                WHERE transaction_id = ?
                ORDER BY id ASC
                SQL, [$transaction['id']]);
            foreach ($decisions as &$decision) {
                $decision['audit'] = fetchOne($pdo, <<<'SQL'
                    SELECT id, public_id, event_type, stage, decision_id, actor_uid, actor_name,
                           actor_role, explanation, command_id, occurred_at, revision_id
                    FROM oc_pettycash_transaction_audit
                    WHERE decision_id = ?
                    ORDER BY id ASC
                    LIMIT 1
                    SQL, [$decision['id']]);
            }
            unset($decision);
            $transaction['decisions'] = $decisions;

            $evidence = fetchAll($pdo, <<<'SQL'
                SELECT id, public_id, transaction_id, origin_revision_id, original_name,
                       media_type, size_bytes, checksum, active, uploaded_by, uploaded_at
                FROM oc_pettycash_evidence
                WHERE transaction_id = ?
                ORDER BY id ASC
                SQL, [$transaction['id']]);
            $transaction['evidence'] = $evidence;
            $transaction['evidence_count'] = count($evidence);
            $transaction['active_evidence_count'] = count(array_filter(
                $evidence,
                static fn (array $item): bool => (int)$item['active'] === 1
            ));

            $transaction['audit'] = fetchAll($pdo, <<<'SQL'
                SELECT id, public_id, event_type, stage, decision_id, actor_uid, actor_name,
                       actor_role, explanation, command_id, occurred_at, revision_id
                FROM oc_pettycash_transaction_audit
                WHERE transaction_id = ?
                ORDER BY id ASC
                SQL, [$transaction['id']]);
            $transaction['audit_count'] = count($transaction['audit']);
        }
        unset($transaction);
        $sheet['transactions'] = $transactions;
        $sheet['transaction_count'] = count($transactions);
        $sheet['movements'] = array_values(array_filter(
            $movements,
            static fn (array $movement): bool => $movement['sheet_public_id'] === $sheet['public_id']
        ));
    }
    unset($sheet);

    return [
        'account' => $account,
        'movements' => $movements,
        'movement_count' => count($movements),
        'movement_ids' => array_map(static fn (array $movement): int => (int)$movement['id'], $movements),
        'movement_public_ids' => array_map(static fn (array $movement): string => (string)$movement['public_id'], $movements),
        'derived_balance_minor' => $signedTotal,
        'last_balance_after_minor' => $lastBalanceAfter,
        'chain_ok' => $chainOk,
        'chain' => $chain,
        'sheets' => $sheets,
    ];
}

/**
 * @return array<string, mixed>
 */
function safetySnapshot(PDO $pdo, string $holderUid, string $account3221PublicId): array
{
    $users = [];
    foreach ([
        $holderUid,
        'e2efin-1796282559915-cost-center-manager',
        'e2efin-1796282559915-senior-manager',
        'e2efin-1796282559915-finance-manager',
        'pettycash-e2e-admin',
    ] as $uid) {
        $users[$uid] = fetchOne($pdo, 'SELECT uid, displayname FROM oc_users WHERE uid = ?', [$uid]);
    }

    $costCenter = fetchOne($pdo, <<<'SQL'
        SELECT id, public_id, code, name, active, valid_from, valid_to
        FROM oc_pettycash_cost_centers
        WHERE id = 408
        SQL);

    $roleAssignments = fetchAll($pdo, <<<'SQL'
        SELECT user_uid, role, cost_center_id, active
        FROM oc_pettycash_role_assignments
        WHERE user_uid LIKE 'e2efin-1796282559915-%'
        ORDER BY user_uid ASC, role ASC
        SQL);

    $protectedUsers = fetchAll($pdo, <<<'SQL'
        SELECT uid, displayname
        FROM oc_users
        WHERE uid LIKE 'e2efin-1796282491441-%'
        ORDER BY uid ASC
        SQL);

    $counts = [
        'users' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_users'),
        'cost_centers' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_pettycash_cost_centers'),
        'role_assignments' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_pettycash_role_assignments'),
    ];

    $holderCounts = [
        'accounts' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_pettycash_accounts WHERE user_uid = ?', [$holderUid]),
        'sheets' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_pettycash_sheets WHERE owner_uid = ?', [$holderUid]),
        'transactions' => (int)fetchValue($pdo, 'SELECT COUNT(*) FROM oc_pettycash_transactions WHERE owner_uid = ?', [$holderUid]),
        'movements' => (int)fetchValue($pdo, <<<'SQL'
            SELECT COUNT(*)
            FROM oc_pettycash_account_movements m
            JOIN oc_pettycash_accounts a ON a.id = m.account_id
            WHERE a.user_uid = ?
            SQL, [$holderUid]),
    ];

    return [
        'database' => fetchValue($pdo, 'SELECT DATABASE()'),
        'users' => $users,
        'cost_center' => $costCenter,
        'role_assignments' => $roleAssignments,
        'protected_users' => $protectedUsers,
        'counts' => $counts,
        'holder_counts' => $holderCounts,
        'account_3221' => accountSnapshot($pdo, $account3221PublicId),
    ];
}

/**
 * @return array<string, mixed>
 */
function lookupSheet(PDO $pdo, string $title, ?string $ownerUid): array
{
    $sql = <<<'SQL'
        SELECT id, public_id, title, owner_uid, account_id, currency_id, status,
               submitted_total_minor, created_at, first_submitted_at, management_completed_at,
               finance_started_at, completed_at, lock_version
        FROM oc_pettycash_sheets
        WHERE title = ?
        SQL;
    $params = [$title];
    if ($ownerUid !== null && $ownerUid !== '') {
        $sql .= ' AND owner_uid = ?';
        $params[] = $ownerUid;
    }
    $sql .= ' ORDER BY id DESC LIMIT 1';

    $sheet = fetchOne($pdo, $sql, $params);
    if ($sheet === null) {
        throw new RuntimeException('Sheet not found: ' . $title);
    }

    $account = fetchOne($pdo, <<<'SQL'
        SELECT a.id, a.public_id, a.user_uid, a.balance_minor, a.lock_version,
               c.code AS currency_code, c.minor_unit
        FROM oc_pettycash_accounts a
        JOIN oc_pettycash_currencies c ON c.id = a.currency_id
        WHERE a.id = ?
        SQL, [$sheet['account_id']]);

    $transactions = fetchAll($pdo, <<<'SQL'
        SELECT t.id, t.public_id, t.sheet_id, t.owner_uid, t.active_revision_id,
               t.current_stage, t.current_status, t.final_outcome, t.lock_version,
               r.public_id AS revision_public_id, r.revision_number, r.expense_date,
               r.amount_minor, r.description, r.cost_center_code, r.cost_center_name,
               r.expense_type_title
        FROM oc_pettycash_transactions t
        LEFT JOIN oc_pettycash_transaction_revisions r ON r.id = t.active_revision_id
        WHERE t.sheet_id = ?
        ORDER BY t.id ASC
        SQL, [$sheet['id']]);

    foreach ($transactions as &$transaction) {
        $transaction['revision_count'] = (int)fetchValue(
            $pdo,
            'SELECT COUNT(*) FROM oc_pettycash_transaction_revisions WHERE transaction_id = ?',
            [$transaction['id']]
        );
        $transaction['evidence_count'] = (int)fetchValue(
            $pdo,
            'SELECT COUNT(*) FROM oc_pettycash_evidence WHERE transaction_id = ?',
            [$transaction['id']]
        );
        $transaction['decision_count'] = (int)fetchValue(
            $pdo,
            'SELECT COUNT(*) FROM oc_pettycash_workflow_decisions WHERE transaction_id = ?',
            [$transaction['id']]
        );
        $transaction['audit_count'] = (int)fetchValue(
            $pdo,
            'SELECT COUNT(*) FROM oc_pettycash_transaction_audit WHERE transaction_id = ?',
            [$transaction['id']]
        );
    }
    unset($transaction);

    return [
        'sheet' => $sheet,
        'account' => $account,
        'transactions' => $transactions,
        'transaction_count' => count($transactions),
    ];
}

try {
    include '/var/www/html/config/config.php';

    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $CONFIG['dbhost'], $CONFIG['dbname']),
        $CONFIG['dbuser'],
        $CONFIG['dbpassword'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $mode = $argv[1] ?? '';
    $options = [];
    foreach (array_slice($argv, 2) as $argument) {
        if (preg_match('/^--([^=]+)=(.*)$/', $argument, $matches) === 1) {
            $options[$matches[1]] = $matches[2];
        }
    }

    $result = match ($mode) {
        'safety' => safetySnapshot(
            $pdo,
            (string)($options['holder'] ?? ''),
            (string)($options['account3221'] ?? 'f0110000-0000-4000-8000-000000000301')
        ),
        'account' => accountSnapshot($pdo, (string)($options['account'] ?? '')),
        'lookup' => lookupSheet(
            $pdo,
            (string)($options['title'] ?? ''),
            isset($options['owner']) ? (string)$options['owner'] : null
        ),
        default => throw new RuntimeException('Unknown mode: ' . $mode),
    };

    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'e2e-ledger-query: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
