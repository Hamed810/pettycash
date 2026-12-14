<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCP\DB\QueryBuilder\IQueryBuilder;

final class FinancialZeroState
{
    public function __construct(
        private DatabaseConnection $connection,
        private AccountRepository $accountRepository,
        private TransactionManager $transactionManager,
    ) {
    }

    public function establish(bool $dryRun): FinancialZeroStateResult
    {
        if ($dryRun) {
            $nonZeroCount = $this->countNonZeroBalances();
            $movementCount = $this->countMovements();

            return new FinancialZeroStateResult(
                accountsToReset: $nonZeroCount,
                movementsToDelete: $movementCount,
                dryRun: true,
            );
        }

        return $this->transactionManager->transactional(function (): FinancialZeroStateResult {
            $resetCount = $this->resetAllBalances();
            $deletedMovements = $this->deleteAllMovements();

            $remainingNonZero = $this->countNonZeroBalances();
            $remainingMovements = $this->countMovements();

            if ($remainingNonZero > 0 || $remainingMovements > 0) {
                throw new \RuntimeException(
                    sprintf(
                        'Financial zero-state verification failed: %d accounts with nonzero balance, %d movements remain',
                        $remainingNonZero,
                        $remainingMovements,
                    ),
                );
            }

            return new FinancialZeroStateResult(
                accountsToReset: $resetCount,
                movementsToDelete: $deletedMovements,
                dryRun: false,
            );
        });
    }

    private function resetAllBalances(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->update('pettycash_accounts')
            ->set('balance_minor', $qb->createNamedParameter(0))
            ->set('lock_version', $qb->expr()->add('lock_version', $qb->createNamedParameter(1)))
            ->set('updated_at', $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))))
            ->set('updated_by', $qb->createNamedParameter('system:reset'))
            ->where($qb->expr()->neq('balance_minor', $qb->createNamedParameter(0)));

        return $qb->executeStatement();
    }

    private function deleteAllMovements(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete('pettycash_account_movements');

        return $qb->executeStatement();
    }

    private function countNonZeroBalances(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->select($qb->func()->count('id', 'pettycash_count'))
            ->from('pettycash_accounts', 'a')
            ->where($qb->expr()->neq('a.balance_minor', $qb->createNamedParameter(0)));

        return (int) $qb->executeQuery()->fetchOne();
    }

    private function countMovements(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->select($qb->func()->count('id', 'pettycash_count'))
            ->from('pettycash_account_movements', 'm');

        return (int) $qb->executeQuery()->fetchOne();
    }
}

final class FinancialZeroStateResult
{
    public function __construct(
        public readonly int $accountsToReset,
        public readonly int $movementsToDelete,
        public readonly bool $dryRun,
    ) {
    }
}
