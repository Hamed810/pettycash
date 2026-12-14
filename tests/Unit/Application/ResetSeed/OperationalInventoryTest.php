<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\OperationalInventory;
use OCA\PettyCash\Application\ResetSeed\OperationalTable;
use PHPUnit\Framework\TestCase;

/**
 * T010 — `OperationalInventory`, corrected dependency-aware deletion order.
 *
 * Verifies the deletion sequence respects foreign-key dependencies
 * (workflow_decisions before transaction_revisions), the obsolete
 * `__reset_seed_lock__` exclusion predicate is removed (flock design,
 * T009), and protected tables are excluded.
 */
final class OperationalInventoryTest extends TestCase
{
    private OperationalInventory $inventory;

    protected function setUp(): void
    {
        $this->inventory = new OperationalInventory();
    }

    public function testDeletionOrderHasWorkflowDecisionsBeforeTransactionRevisions(): void
    {
        $order = $this->inventory->getDeletionOrder();

        $names = array_map(fn(OperationalTable $t): string => $t->name, $order);

        $this->assertSame([
            'pettycash_evidence_links',
            'pettycash_evidence',
            'pettycash_workflow_decisions',
            'pettycash_transaction_revisions',
            'pettycash_transactions',
            'pettycash_sheets',
            'pettycash_account_movements',
            'pettycash_transaction_audit',
            'pettycash_command_results',
            'pettycash_configuration_audit',
        ], $names);
    }

    public function testDeletionOrderHasTenTables(): void
    {
        $order = $this->inventory->getDeletionOrder();

        $this->assertCount(10, $order);
    }

    public function testConfigurationAuditIncludesFinancialEvents(): void
    {
        $order = $this->inventory->getDeletionOrder();

        $configAuditTable = null;
        foreach ($order as $table) {
            if ($table->name === 'pettycash_configuration_audit') {
                $configAuditTable = $table;
                break;
            }
        }

        $this->assertNotNull($configAuditTable);
        $this->assertStringContainsString('ACCOUNT_FUNDED', $configAuditTable->whereClause ?? '');
        $this->assertStringContainsString('ACCOUNT_CHARGED', $configAuditTable->whereClause ?? '');
    }

    public function testProtectedTablesAreNotInDeletionOrder(): void
    {
        $order = $this->inventory->getDeletionOrder();

        $names = array_map(fn(OperationalTable $t): string => $t->name, $order);

        $this->assertNotContains('pettycash_currencies', $names);
        $this->assertNotContains('pettycash_cost_centers', $names);
        $this->assertNotContains('pettycash_expense_types', $names);
        $this->assertNotContains('pettycash_role_assignments', $names);
        $this->assertNotContains('pettycash_accounts', $names);
    }

    public function testCountQueriesReturnValidSql(): void
    {
        $tableNames = $this->inventory->getCountTableNames();
        $conditionalSpecs = $this->inventory->getConditionalCountSpecs();

        $this->assertArrayHasKey('pettycash_sheets', $tableNames);
        $this->assertArrayNotHasKey('pettycash_accounts', $tableNames);

        $this->assertArrayHasKey('pettycash_command_results', $conditionalSpecs);
        $this->assertStringContainsString('operation IN', $conditionalSpecs['pettycash_command_results']['where']);
        $this->assertStringNotContainsString('__reset_seed_lock__', $conditionalSpecs['pettycash_command_results']['where']);
        $this->assertArrayHasKey('pettycash_configuration_audit', $conditionalSpecs);
        $this->assertStringContainsString('ACCOUNT_FUNDED', $conditionalSpecs['pettycash_configuration_audit']['where']);
    }
}
