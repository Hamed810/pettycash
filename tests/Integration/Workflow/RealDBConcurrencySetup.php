<?php

declare(strict_types=1);

/**
 * T014 — Service-Level Concurrency Setup
 *
 * Creates a sheet with two senior-approved transactions in the isolated DB,
 * ready for concurrent settlement by two worker processes.
 *
 * Run: scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencySetup.php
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
use OCA\PettyCash\Domain\Shared\Uuid;

if (PHP_SAPI === 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    $db = \OCP\Server::get(IDBConnection::class);
$userManager = \OCP\Server::get(IUserManager::class);
$session = \OCP\Server::get(IUserSession::class);
$actorUid = 'employee1';
$actingUser = $userManager->get($actorUid);
$session->setUser($actingUser);
$currentUser = new NextcloudCurrentUser($session);
$userDirectory = new NextcloudUserDirectory($userManager);

$qb = $db->getQueryBuilder();
$account = $qb->select('*')
    ->from('pettycash_accounts')
    ->where($qb->expr()->eq('id', $qb->createNamedParameter(3106, IQueryBuilder::PARAM_INT)))
    ->executeQuery()
    ->fetchAssociative();
if (!$account) {
    echo "Account 3106 not found\n";
    exit(1);
}

function lastInsertId(IDBConnection $db, string $table): int {
    return (int) $db->lastInsertId($table);
}

$sheetPublicId = 'conc-sheet-' . substr((string) Uuid::random(), 0, 8);
$tx1PublicId = 'conc-tx1-' . substr((string) Uuid::random(), 0, 8);
$tx2PublicId = 'conc-tx2-' . substr((string) Uuid::random(), 0, 8);

// Insert sheet
$qb = $db->getQueryBuilder();
$qb->insert('pettycash_sheets')
    ->values([
        'public_id' => $qb->createNamedParameter($sheetPublicId),
        'title' => $qb->createNamedParameter('Concurrency Test Sheet'),
        'owner_uid' => $qb->createNamedParameter($actorUid),
        'account_id' => $qb->createNamedParameter($account['id'], IQueryBuilder::PARAM_INT),
        'currency_id' => $qb->createNamedParameter(1639, IQueryBuilder::PARAM_INT),
        'status' => $qb->createNamedParameter('OPEN'),
        'lock_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
        'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
    ])
    ->executeStatement();
$sheetDbId = lastInsertId($db, 'pettycash_sheets');

// Insert transaction 1
$qb = $db->getQueryBuilder();
$qb->insert('pettycash_transactions')
    ->values([
        'public_id' => $qb->createNamedParameter($tx1PublicId),
        'sheet_id' => $qb->createNamedParameter($sheetDbId, IQueryBuilder::PARAM_INT),
        'owner_uid' => $qb->createNamedParameter($actorUid),
        'active_revision_id' => $qb->createNamedParameter(null),
        'current_stage' => $qb->createNamedParameter('FINANCE'),
        'current_status' => $qb->createNamedParameter('SENIOR_APPROVED'),
        'final_outcome' => $qb->createNamedParameter(null),
        'lock_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
        'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        'updated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
    ])
    ->executeStatement();
$tx1DbId = lastInsertId($db, 'pettycash_transactions');
$qb = $db->getQueryBuilder();
$qb->insert('pettycash_transaction_revisions')
    ->values([
        'public_id' => $qb->createNamedParameter($tx1PublicId . '-rev'),
        'transaction_id' => $qb->createNamedParameter($tx1DbId, IQueryBuilder::PARAM_INT),
        'revision_number' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
        'expense_date' => $qb->createNamedParameter('2026-09-20'),
        'amount_minor' => $qb->createNamedParameter(50000, IQueryBuilder::PARAM_INT),
        'description' => $qb->createNamedParameter('Office supplies'),
        'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        'created_by' => $qb->createNamedParameter($actorUid),
        'activated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
    ])
    ->executeStatement();
$rev1DbId = lastInsertId($db, 'pettycash_transaction_revisions');

$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev1DbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx1DbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

// Insert transaction 2
$qb = $db->getQueryBuilder();
$qb->insert('pettycash_transactions')
    ->values([
        'public_id' => $qb->createNamedParameter($tx2PublicId),
        'sheet_id' => $qb->createNamedParameter($sheetDbId, IQueryBuilder::PARAM_INT),
        'owner_uid' => $qb->createNamedParameter($actorUid),
        'active_revision_id' => $qb->createNamedParameter(null),
        'current_stage' => $qb->createNamedParameter('FINANCE'),
        'current_status' => $qb->createNamedParameter('SENIOR_APPROVED'),
        'final_outcome' => $qb->createNamedParameter(null),
        'lock_version' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
        'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        'updated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
    ])
    ->executeStatement();
$tx2DbId = lastInsertId($db, 'pettycash_transactions');
$qb = $db->getQueryBuilder();
$qb->insert('pettycash_transaction_revisions')
    ->values([
        'public_id' => $qb->createNamedParameter($tx2PublicId . '-rev'),
        'transaction_id' => $qb->createNamedParameter($tx2DbId, IQueryBuilder::PARAM_INT),
        'revision_number' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
        'expense_date' => $qb->createNamedParameter('2026-09-20'),
        'amount_minor' => $qb->createNamedParameter(75000, IQueryBuilder::PARAM_INT),
        'description' => $qb->createNamedParameter('Office supplies'),
        'created_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
        'created_by' => $qb->createNamedParameter($actorUid),
        'activated_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
    ])
    ->executeStatement();
$rev2DbId = lastInsertId($db, 'pettycash_transaction_revisions');

$qb = $db->getQueryBuilder();
$qb->update('pettycash_transactions')
    ->set('active_revision_id', $qb->createNamedParameter($rev2DbId, IQueryBuilder::PARAM_INT))
    ->where($qb->expr()->eq('id', $qb->createNamedParameter($tx2DbId, IQueryBuilder::PARAM_INT)))
    ->executeStatement();

// Insert CostCenter and Senior decisions for both transactions
foreach ([$tx1DbId => $rev1DbId, $tx2DbId => $rev2DbId] as $txDbId => $revDbId) {
    foreach (['COST_CENTER', 'SENIOR'] as $stage) {
        $decisionPublicId = (string) Uuid::random();
        $actorName = $stage === 'COST_CENTER' ? 'Manager One' : 'Senior One';
        $actorRole = $stage === 'COST_CENTER' ? 'COST_CENTER_MANAGER' : 'SENIOR_MANAGER';
        $cmdId = (string) Uuid::random();
        $qb = $db->getQueryBuilder();
        $qb->insert('pettycash_workflow_decisions')
            ->values([
                'public_id' => $qb->createNamedParameter($decisionPublicId),
                'transaction_id' => $qb->createNamedParameter($txDbId, IQueryBuilder::PARAM_INT),
                'revision_id' => $qb->createNamedParameter($revDbId, IQueryBuilder::PARAM_INT),
                'stage' => $qb->createNamedParameter($stage),
                'decision' => $qb->createNamedParameter('APPROVE'),
                'explanation' => $qb->createNamedParameter('Fine'),
                'actor_uid' => $qb->createNamedParameter($actorUid),
                'actor_name' => $qb->createNamedParameter($actorName),
                'actor_role' => $qb->createNamedParameter($actorRole),
                'command_id' => $qb->createNamedParameter($cmdId),
                'decided_at' => $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC')), IQueryBuilder::PARAM_DATETIME_IMMUTABLE),
            ])
            ->executeStatement();
    }
}

echo "=== T014 Concurrency Setup Complete ===\n";
echo "Sheet public_id: $sheetPublicId (dbId: $sheetDbId)\n";
echo "Transaction 1: $tx1PublicId (dbId: $tx1DbId)\n";
echo "Transaction 2: $tx2PublicId (dbId: $tx2DbId)\n";
echo "Account balance: {$account['balance_minor']}\n";
echo "\nRun workers with:\n";
echo "  scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyWorker.php 1 \"$tx1PublicId\" \"conc-cmd-1\"\n";
echo "  scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyWorker.php 2 \"$tx2PublicId\" \"conc-cmd-2\"\n";
echo "\nThen verify with:\n";
echo "  scripts/dev/in-container --user www-data php tests/Integration/Workflow/RealDBConcurrencyVerify.php \"$sheetPublicId\"\n";

// Save sheet public_id for verify script
file_put_contents('/tmp/kilo/conc-sheet-public-id.txt', $sheetPublicId);
}
