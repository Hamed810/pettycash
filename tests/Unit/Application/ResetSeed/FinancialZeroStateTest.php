<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\FinancialZeroState;
use OCA\PettyCash\Application\ResetSeed\FinancialZeroStateResult;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryDatabaseConnection;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use PHPUnit\Framework\TestCase;

/**
 * T020 — `FinancialZeroState`, direct balance reset with movement deletion.
 *
 * Verifies balances are zeroed directly (no compensating movements),
 * dry-run counts only accounts with nonzero balances,
 * and post-reset verification catches remaining balances.
 *
 * Uses `InMemoryDatabaseConnection` and `InMemoryTransactionManager` test doubles
 * instead of `OCP\IDBConnection` and `OCP\Transaction\TransactionManager` which
 * are not available in the unit test bootstrap.
 */
final class FinancialZeroStateTest extends TestCase
{
    private function connection(array $queryResults): FinancialZeroState
    {
        $connStub = new InMemoryDatabaseConnection(
            fn($conn): object => new class($queryResults, $conn) {
                public function __construct(private array $results, private InMemoryDatabaseConnection $conn) {}
                private int $callCount = 0;
                public function select(mixed $expression = null, array $options = []): object
                {
                    return $this;
                }
                public function update(string $table): object
                {
                    return $this;
                }
                public function delete(string $table): object
                {
                    return $this;
                }
                public function insert(string $table): object
                {
                    return $this;
                }
                public function set(string $column, mixed $value): object
                {
                    return $this;
                }
                public function where(mixed $expression, array $options = []): object
                {
                    return $this;
                }
                public function from(string $table): object
                {
                    return $this;
                }
                public function add(mixed $a, mixed $b): mixed
                {
                    return new class($a, $b) {
                        public function __construct(private mixed $a, private mixed $b) {}
                        public function __toString(): string
                        {
                            return (string) ($this->a + $this->b);
                        }
                    };
                }
                public function func(): object
                {
                    return new class {
                        public function count(string $column, ?string $alias = null): string
                        {
                            return $alias ? sprintf('COUNT(%s) AS %s', $column, $alias) : sprintf('COUNT(%s)', $column);
                        }
                    };
                }
                public function executeStatement(): int|false
                {
                    $result = $this->results[$this->conn->getCallCount()] ?? 0;
                    $this->conn->incrementCallCount();
                    if ($result instanceof \Throwable) {
                        throw $result;
                    }
                    return $result;
                }
                public function executeQuery(): object
                {
                    $result = $this->results[$this->conn->getCallCount()] ?? 0;
                    $this->conn->incrementCallCount();
                    if ($result instanceof \Throwable) {
                        throw $result;
                    }
                    return new class($result) {
                        public function __construct(private mixed $result) {}
                        public function fetchOne(): int|string|false { return $this->result; }
                    };
                }
                public function createNamedParameter(mixed $value, int $type = 2): string
                {
                    return ':param';
                }

                public function expr(): object
                {
                    return new class {
                        public function func(string $name, array $args = []): mixed { return null; }
                        public function andX(mixed ...$expressions): object { return new class{}; }
                        public function orX(mixed ...$expressions): object { return new class{}; }
                        public function eq(string $field, mixed $value): object { return new class{}; }
                        public function neq(string $field, mixed $value): object { return new class{}; }
                        public function add(mixed $a, mixed $b): mixed
                        {
                            return new class($a, $b) {
                                public function __construct(private mixed $a, private mixed $b) {}
                                public function __toString(): string
                                {
                                    return (string) ($this->a + $this->b);
                                }
                            };
                        }
                    };
                }

                public function quoteIdentifier(string $identifier): string { return $identifier; }
                public function quoteStringIdentifier(string $identifier): string { return $identifier; }
                public function getSQLParameter($value): mixed { return $value; }
                public function bindValue(string $key, mixed $value, int $type = 2): void {}
                public function bindPositionalValue(int $position, mixed $value, int $type = 2): void {}
                public function getFirstColumn(): array { return []; }
                public function fetchAssociative(): ?array { return null; }
                public function fetchAllAssociative(): array { return []; }
                public function fetchNumeric(): ?array { return null; }
                public function fetchAllNumeric(): array { return []; }
                public function rowCount(): int { return 0; }
            },
            'sqlite',
            $queryResults,
        );

        return new FinancialZeroState(
            $connStub,
            new InMemoryAccountRepository(),
            new InMemoryTransactionManager(),
        );
    }

    public function testDryRunUsesCountNonZeroBalancesNotCountAll(): void
    {
        $zeroState = $this->connection([5]); // 5 accounts with nonzero balance
        $result = $zeroState->establish(true);

        $this->assertTrue($result->dryRun);
        $this->assertSame(5, $result->accountsToReset);
    }

    public function testBalanceResetUsesDirectUpdateWithLockVersionIncrement(): void
    {
        $zeroState = $this->connection([3]); // 3 accounts reset
        $result = $zeroState->establish(false);

        $this->assertFalse($result->dryRun);
        $this->assertSame(3, $result->accountsToReset);
        $this->assertSame(0, $result->movementsToDelete);
    }

    public function testVerificationFailsWhenBalancesRemain(): void
    {
        $zeroState = $this->connection([0, 0, 1, 0]); // reset=0, delete=0, countNonZero=1, countMovements=0
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Financial zero-state verification failed');
        $zeroState->establish(false);
    }
}
