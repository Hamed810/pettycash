<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;

final class ResetSeedService implements ResetSeedServiceInterface
{
    private const QUARANTINE_KEY = 'pettycash.reset.in_progress';

    public function __construct(
        private EnvironmentGate $environmentGate,
        private SharedAdvisoryLock $sharedAdvisoryLock,
        private OperationalInventory $operationalInventory,
        private FinancialZeroState $financialZeroState,
        private SeedOrchestrator $seedOrchestrator,
        private EvidenceCleanupManager $evidenceCleanupManager,
        private QuarantineManager $quarantineManager,
        private DatabaseConnection $connection,
        private TransactionManager $transactionManager,
    ) {
    }

    public function executeReset(bool $dryRun, bool $confirm): ResetSeedResult
    {
        $this->environmentGate->validateOrThrow();

        if (!$dryRun && !$confirm) {
            throw new PreflightException(
                'Destructive operation requires --confirm flag. Run with --dry-run to preview.',
            );
        }

        $lockAcquired = $this->sharedAdvisoryLock->acquireExclusive();
        if (!$lockAcquired) {
            throw new ConcurrencyException(
                'Another reset/seed operation is in progress. Try again later.',
            );
        }

        try {
            if (!$dryRun) {
                $this->quarantineManager->setQuarantine();
            }

            $this->validateTablesExist();

            if ($dryRun) {
                $countSpecs = $this->buildCountSpecs();

                $deletedRows = [];
                foreach ($countSpecs as $table => $spec) {
                    $qb = $this->connection->getQueryBuilder();
                    $qb->select($qb->func()->count('id', 'pettycash_count'))
                        ->from($table, 't');
                    if ($spec['where'] !== null) {
                        $qb->where($qb->expr()->literal($spec['where']));
                    }
                    $count = (int) $qb->executeQuery()->fetchOne();
                    $deletedRows[$table] = $count;
                }

                return new ResetSeedResult(
                    dryRun: true,
                    success: true,
                    message: 'Dry run completed. Operational data will be deleted.',
                    deletedRows: $deletedRows,
                );
            }

            // Step 1: Evidence cleanup — files deleted BEFORE DB rows (keys still available)
            $evidenceResult = $this->evidenceCleanupManager->cleanup(false);

            // Step 2: Operational cleanup (evidence tables already handled by EvidenceCleanupManager)
            $this->executeOperationalCleanup();

            // Step 3: Financial zero-state
            $financialResult = $this->financialZeroState->establish(false);

            return new ResetSeedResult(
                dryRun: false,
                success: true,
                message: 'Reset completed successfully.',
                deletedRows: $this->buildDeletedRowsSummary(),
                errors: [],
                warnings: $evidenceResult->orphanedKeys > 0
                    ? [sprintf('Evidence cleanup completed: %d file(s) already absent', $evidenceResult->orphanedKeys)]
                    : [],
            );
        } finally {
            if (!$dryRun) {
                $this->quarantineManager->clearQuarantine();
            }
            $this->sharedAdvisoryLock->release();
        }
    }

    public function executeSeed(bool $dryRun): ResetSeedResult
    {
        $this->environmentGate->validateOrThrow();

        $lockAcquired = $this->sharedAdvisoryLock->acquireExclusive();
        if (!$lockAcquired) {
            throw new ConcurrencyException(
                'Another reset/seed operation is in progress. Try again later.',
            );
        }

        try {
            if (!$dryRun) {
                $this->quarantineManager->setQuarantine();
            }

            $this->validateTablesExist();
            if (!$dryRun) {
                $this->validateOperationalEmptiness();
            }
            $seedResult = $this->seedOrchestrator->execute($dryRun);

            return new ResetSeedResult(
                dryRun: $dryRun,
                success: true,
                message: $dryRun ? 'Seed dry run completed.' : 'Seed completed successfully.',
                createdRows: [
                    'pettycash_sheets' => $seedResult->sheetsCreated,
                    'pettycash_transactions' => $seedResult->transactionsCreated,
                ],
                warnings: [],
            );
        } finally {
            if (!$dryRun) {
                $this->quarantineManager->clearQuarantine();
            }
            $this->sharedAdvisoryLock->release();
        }
    }

    public function executeResetSeed(bool $dryRun, bool $confirm): ResetSeedResult
    {
        $this->environmentGate->validateOrThrow();

        if (!$dryRun && !$confirm) {
            throw new PreflightException(
                'Destructive operation requires --confirm flag. Run with --dry-run to preview.',
            );
        }

        $lockAcquired = $this->sharedAdvisoryLock->acquireExclusive();
        if (!$lockAcquired) {
            throw new ConcurrencyException(
                'Another reset/seed operation is in progress. Try again later.',
            );
        }

        try {
            if (!$dryRun) {
                $this->quarantineManager->setQuarantine();
            }

            $this->validateTablesExist();
            if (!$dryRun) {
                // Validate seed prerequisites BEFORE destructive cleanup.
                $this->seedOrchestrator->validatePrerequisites();
            }

            if ($dryRun) {
                $countSpecs = $this->buildCountSpecs();

                $deletedRows = [];
                foreach ($countSpecs as $table => $spec) {
                    $qb = $this->connection->getQueryBuilder();
                    $qb->select($qb->func()->count('id', 'pettycash_count'))
                        ->from($table, 't');
                    if ($spec['where'] !== null) {
                        $qb->where($qb->expr()->literal($spec['where']));
                    }
                    $count = (int) $qb->executeQuery()->fetchOne();
                    $deletedRows[$table] = $count;
                }

                $seedResult = $this->seedOrchestrator->execute(true);

                return new ResetSeedResult(
                    dryRun: true,
                    success: true,
                    message: 'Combined reset-and-seed dry run completed.',
                    deletedRows: $deletedRows,
                    createdRows: [
                        'pettycash_sheets' => $seedResult->sheetsCreated,
                        'pettycash_transactions' => $seedResult->transactionsCreated,
                    ],
                    warnings: [],
                );
            }

            // Reset phase
            // Step 1: Evidence cleanup — files deleted BEFORE DB rows
            $evidenceResult = $this->evidenceCleanupManager->cleanup(false);
            // Step 2: Operational cleanup (evidence tables already handled)
            $this->executeOperationalCleanup();
            // Step 3: Financial zero-state
            $this->financialZeroState->establish(false);

            // Verify reset completeness before seed — no partial seed after failed/incomplete reset
            $this->verifyResetComplete();

            // Seed phase — exclusive lock already held across both phases;
            // the internal seed call reuses the already-held ownership,
            // no re-acquisition, no deadlock.
            $seedResult = $this->seedOrchestrator->execute(false);

            return new ResetSeedResult(
                dryRun: false,
                success: true,
                message: 'Reset-and-seed completed successfully.',
                deletedRows: $this->buildDeletedRowsSummary(),
                createdRows: [
                    'pettycash_sheets' => $seedResult->sheetsCreated,
                    'pettycash_transactions' => $seedResult->transactionsCreated,
                ],
                warnings: $evidenceResult->orphanedKeys > 0
                    ? [sprintf('Evidence cleanup completed: %d file(s) already absent', $evidenceResult->orphanedKeys)]
                    : [],
            );
        } finally {
            if (!$dryRun) {
                $this->quarantineManager->clearQuarantine();
            }
            $this->sharedAdvisoryLock->release();
        }
    }

    private function validateTablesExist(): void
    {
        $requiredTables = [
            'pettycash_sheets',
            'pettycash_transactions',
            'pettycash_transaction_revisions',
            'pettycash_workflow_decisions',
            'pettycash_evidence',
            'pettycash_evidence_links',
            'pettycash_account_movements',
            'pettycash_transaction_audit',
            'pettycash_command_results',
            'pettycash_configuration_audit',
            'pettycash_accounts',
            'pettycash_currencies',
            'pettycash_cost_centers',
            'pettycash_expense_types',
            'pettycash_role_assignments',
        ];

        $qb = $this->connection->getQueryBuilder();
        foreach ($requiredTables as $table) {
            try {
                $qb->select($qb->func()->count('id', 'pettycash_count'))
                    ->from($table, 't')
                    ->executeQuery()->fetchOne();
            } catch (\Throwable $e) {
                throw new PreflightException(sprintf('Required table %s does not exist (%s)', $table, $e->getMessage()));
            }
        }
    }

    private function validateOperationalEmptiness(): void
    {
        $countSpecs = $this->buildCountSpecs();
        $nonEmpty = [];
        foreach ($countSpecs as $table => $spec) {
            $qb = $this->connection->getQueryBuilder();
            $qb->select($qb->func()->count('id', 'pettycash_count'))
                ->from($table, 't');
            if ($spec['where'] !== null) {
                $qb->where($qb->expr()->literal($spec['where']));
            }
            $count = (int) $qb->executeQuery()->fetchOne();
            if ($count > 0) {
                $nonEmpty[$table] = $count;
            }
        }

        if ($nonEmpty !== []) {
            throw new PreflightException(
                sprintf(
                    'Seed refused: operational data exists (%s). Run reset first or use reset-seed.',
                    implode(', ', array_map(fn($table, $count) => "$table: $count", array_keys($nonEmpty), $nonEmpty)),
                ),
            );
        }
    }

    private function verifyResetComplete(): void
    {
        $countSpecs = $this->buildCountSpecs();
        $remaining = [];
        foreach ($countSpecs as $table => $spec) {
            $qb = $this->connection->getQueryBuilder();
            $qb->select($qb->func()->count('id', 'pettycash_count'))
                ->from($table, 't');
            if ($spec['where'] !== null) {
                $qb->where($qb->expr()->literal($spec['where']));
            }
            $count = (int) $qb->executeQuery()->fetchOne();
            if ($count > 0) {
                $remaining[$table] = $count;
            }
        }

        if ($remaining !== []) {
            throw new \RuntimeException(
                'Reset incomplete: operational data remains after cleanup (' .
                implode(', ', array_map(fn($table, $count) => "$table: $count", array_keys($remaining), $remaining)) .
                '). Seed cannot proceed.'
            );
        }

        $financialCheck = $this->financialZeroState->establish(true);
        if ($financialCheck->accountsToReset > 0 || $financialCheck->movementsToDelete > 0) {
            throw new \RuntimeException(
                'Financial zero-state verification failed: nonzero balances or movements remain after reset.'
            );
        }
    }

    private function executeOperationalCleanup(): void
    {
        $deletionOrder = $this->operationalInventory->getDeletionOrder();

        foreach ($deletionOrder as $table) {
            if ($table->name === 'pettycash_evidence_links' || $table->name === 'pettycash_evidence') {
                continue;
            }
            $this->deleteTableRows($table);
        }
    }

    private function deleteTableRows(OperationalTable $table): void
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete($table->name);

        if ($table->whereClause !== null) {
            $qb->where($qb->expr()->literal($table->whereClause));
        }

        $qb->executeStatement();
    }

    /** @return array<string, int> */
    private function buildDeletedRowsSummary(): array
    {
        $summary = [];
        $countSpecs = $this->buildCountSpecs();
        foreach ($countSpecs as $table => $spec) {
            $qb = $this->connection->getQueryBuilder();
            $qb->select($qb->func()->count('id', 'pettycash_count'))
                ->from($table);
            if ($spec['where'] !== null) {
                $qb->where($qb->expr()->literal($spec['where']));
            }
            $summary[$table] = (int) $qb->executeQuery()->fetchOne();
        }

        return $summary;
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    private function buildCountSpecs(): array
    {
        $specs = [];
        foreach ($this->operationalInventory->getCountTableNames() as $tableName) {
            $specs[$tableName] = ['table' => $tableName, 'where' => null];
        }
        foreach ($this->operationalInventory->getConditionalCountSpecs() as $tableName => $spec) {
            $specs[$tableName] = ['table' => $spec['table'], 'where' => $spec['where']];
        }

        return $specs;
    }
}
