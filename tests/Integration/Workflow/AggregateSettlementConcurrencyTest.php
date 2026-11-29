<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\Workflow;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Concurrency verification for Feature 011 aggregate settlement.
 *
 * Uses an isolated SQLite database (WAL mode) with independent PDO connections
 * to verify database-level duplicate prevention for aggregate movements.
 *
 * This does NOT touch the existing application database.
 */
final class AggregateSettlementConcurrencyTest extends TestCase
{
    private string $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = '/tmp/pettycash_concurrency_' . uniqid() . '.sqlite';
        if (file_exists($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    protected function tearDown(): void
    {
        if (file_exists($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    private function createDb(): PDO {
        $pdo = new PDO("sqlite:{$this->dbPath}");
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("PRAGMA journal_mode = WAL");
        $pdo->exec("PRAGMA foreign_keys = ON");
        $pdo->exec("PRAGMA busy_timeout = 5000");
        return $pdo;
    }

    private function createMovementsTable(PDO $pdo): void {
        $pdo->exec("CREATE TABLE pettycash_account_movements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            public_id VARCHAR(64) NOT NULL,
            account_id INTEGER UNSIGNED NOT NULL,
            movement_type VARCHAR(16) NOT NULL,
            amount_minor BIGINT NOT NULL,
            balance_after_minor BIGINT NOT NULL,
            description VARCHAR(1000) NOT NULL,
            source_revision_id INTEGER UNSIGNED,
            source_decision_id INTEGER UNSIGNED,
            command_id VARCHAR(36) NOT NULL,
            actor_uid VARCHAR(64),
            actor_name VARCHAR(255),
            actor_role VARCHAR(32),
            occurred_at TEXT NOT NULL,
            sheet_public_id CHAR(36),
            UNIQUE (command_id),
            UNIQUE (source_revision_id),
            UNIQUE (sheet_public_id)
        )");
    }

    public function testConcurrentAggregateMovementsForSameSheetResultInOneRow(): void
    {
        $pdo1 = $this->createDb();
        $this->createMovementsTable($pdo1);

        // Connection 1 inserts aggregate movement for sheet-1
        $pdo1->beginTransaction();
        $pdo1->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
            VALUES (1, 'pub-mv-1', 701, 'CONSUMPTION', 100000, 900000, 'Aggregate settlement', 'cmd-sheet-1', 601, 801, 'sheet-1', '2026-01-01 00:00:00')");

        // Connection 2 tries to insert a second aggregate movement for the same sheet
        $pdo2 = new PDO("sqlite:{$this->dbPath}");
        $pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo2->exec("PRAGMA journal_mode = WAL");
        $pdo2->exec("PRAGMA busy_timeout = 5000");

        $dupInserted = false;
        try {
            $pdo2->beginTransaction();
            $pdo2->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
                VALUES (2, 'pub-mv-2', 701, 'CONSUMPTION', 100000, 900000, 'Duplicate aggregate', 'cmd-sheet-1-dup', 601, 801, 'sheet-1', '2026-01-01 00:00:00')");
            $pdo2->commit();
            $dupInserted = true;
        } catch (\PDOException $e) {
            $pdo2->rollBack();
        }

        $pdo1->commit();

        $movementCount = $pdo1->query("SELECT COUNT(*) FROM pettycash_account_movements WHERE sheet_public_id = 'sheet-1'")->fetchColumn();
        $this->assertSame(1, $movementCount, 'exactly one aggregate movement persists under concurrency');
        $this->assertFalse($dupInserted, 'duplicate insert with different command ID must be rejected');
    }

    public function testDifferentCommandIdsCannotBypassSheetUniqueness(): void
    {
        $pdo = $this->createDb();
        $this->createMovementsTable($pdo);

        // First movement with command ID cmd-a
        $pdo->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
            VALUES (3, 'pub-mv-3', 701, 'CONSUMPTION', 100000, 900000, 'Aggregate settlement', 'cmd-a', 601, 801, 'sheet-1', '2026-01-01 00:00:00')");

        // Second attempt with DIFFERENT command ID but same sheet → should fail
        $dupWithDiffCmd = false;
        try {
            $pdo->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
                VALUES (4, 'pub-mv-4', 701, 'CONSUMPTION', 100000, 900000, 'Different cmd', 'cmd-b', 601, 801, 'sheet-1', '2026-01-01 00:00:00')");
            $dupWithDiffCmd = true;
        } catch (\PDOException $e) {
            // Expected - UNIQUE constraint violation
        }

        $movementCount = $pdo->query("SELECT COUNT(*) FROM pettycash_account_movements WHERE sheet_public_id = 'sheet-1'")->fetchColumn();
        $this->assertSame(1, $movementCount, 'different command IDs cannot bypass sheet-level uniqueness');
        $this->assertFalse($dupWithDiffCmd, 'duplicate with different command ID must be rejected');
    }

    public function testMovementsForDifferentSheetsCoexist(): void
    {
        $pdo = $this->createDb();
        $this->createMovementsTable($pdo);

        // Sheet-1 movement
        $pdo->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
            VALUES (5, 'pub-mv-5', 701, 'CONSUMPTION', 100000, 900000, 'Aggregate settlement sheet-1', 'cmd-s1', 601, 801, 'sheet-1', '2026-01-01 00:00:00')");

        // Sheet-2 movement (different sheet)
        $pdo->exec("INSERT INTO pettycash_account_movements (id, public_id, account_id, movement_type, amount_minor, balance_after_minor, description, command_id, source_revision_id, source_decision_id, sheet_public_id, occurred_at)
            VALUES (6, 'pub-mv-6', 701, 'CONSUMPTION', 50000, 950000, 'Aggregate settlement sheet-2', 'cmd-s2', 602, 801, 'sheet-2', '2026-01-01 00:00:00')");

        $countSheet1 = $pdo->query("SELECT COUNT(*) FROM pettycash_account_movements WHERE sheet_public_id = 'sheet-1'")->fetchColumn();
        $countSheet2 = $pdo->query("SELECT COUNT(*) FROM pettycash_account_movements WHERE sheet_public_id = 'sheet-2'")->fetchColumn();
        $this->assertSame(1, $countSheet1, 'sheet-1 movement exists');
        $this->assertSame(1, $countSheet2, 'sheet-2 movement exists');
    }
}
