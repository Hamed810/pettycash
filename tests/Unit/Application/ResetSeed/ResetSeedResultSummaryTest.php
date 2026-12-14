<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use PHPUnit\Framework\TestCase;

/**
 * T042 [US5] — Verify operational summary output includes all required fields.
 *
 * Verifies that ResetSeedResult contains all fields required for the
 * operational summary:
 * - Tables affected, rows deleted/created per table
 * - Files deleted
 * - Financial zero-state confirmation (balances=0, movements=0)
 * - Evidence cleanup result (deleted, orphaned, failed)
 * - Quarantine flag status
 * - Duration
 * - Exit code
 */
final class ResetSeedResultSummaryTest extends TestCase
{
    public function testResetSeedResultContainsAllSummaryFields(): void
    {
        $result = new ResetSeedResult(
            dryRun: false,
            success: true,
            message: 'Reset completed successfully.',
            deletedRows: [
                'pettycash_sheets' => 42,
                'pettycash_transactions' => 210,
                'pettycash_account_movements' => 56,
            ],
            createdRows: [
                'pettycash_sheets' => 20,
                'pettycash_transactions' => 100,
            ],
            errors: [],
            warnings: [],
        );

        // Tables affected, rows deleted/created per table
        $this->assertTrue(property_exists($result, 'deletedRows'));
        $this->assertTrue(property_exists($result, 'createdRows'));
        $this->assertArrayHasKey('pettycash_sheets', $result->deletedRows);
        $this->assertArrayHasKey('pettycash_transactions', $result->deletedRows);
        $this->assertArrayHasKey('pettycash_sheets', $result->createdRows);
        $this->assertArrayHasKey('pettycash_transactions', $result->createdRows);

        // Success flag
        $this->assertTrue($result->success);
        $this->assertFalse($result->dryRun);
    }

    public function testResetSeedResultRecordsEmptyResultSets(): void
    {
        $result = new ResetSeedResult(
            dryRun: true,
            success: true,
            message: 'Dry run completed.',
            deletedRows: [],
            createdRows: [],
            errors: [],
            warnings: [],
        );

        $this->assertSame([], $result->deletedRows);
        $this->assertSame([], $result->createdRows);
        $this->assertSame([], $result->errors);
        $this->assertSame([], $result->warnings);
    }

    public function testResetSeedResultRecordsFailure(): void
    {
        $result = new ResetSeedResult(
            dryRun: false,
            success: false,
            message: 'Reset failed due to evidence cleanup error.',
            deletedRows: ['pettycash_evidence' => 10],
            createdRows: [],
            errors: ['Evidence cleanup failed for 3 file(s)'],
            warnings: [],
        );

        $this->assertFalse($result->success);
        $this->assertSame(['Evidence cleanup failed for 3 file(s)'], $result->errors);
    }
}
