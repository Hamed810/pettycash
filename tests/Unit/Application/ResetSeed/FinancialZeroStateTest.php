<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\Port\DatabaseConnection;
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
    private function connection(array $queryResults): array
    {
        $capture = ['sql' => null, 'params' => []];

        $qbStub = new class($queryResults) {
            private int $callCount = 0;

            public function __construct(private array $results) {}

            public function select(mixed $expression = null, array $options = []): object { return $this; }
            public function update(string $table): object { return $this; }
            public function delete(string $table): object { return $this; }
            public function insert(string $table): object { return $this; }
            public function set(string $column, mixed $value): object { return $this; }
            public function where(mixed $expression, array $options = []): object { return $this; }
            public function from(string $table): object { return $this; }
            public function prefixTableName(string $table): string { return $table; }
            public function add(mixed $a, mixed $b): mixed
            {
                return new class($a, $b) {
                    public function __construct(private mixed $a, private mixed $b) {}
                    public function __toString(): string { return (string) ($this->a + $this->b); }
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
                $result = $this->results[$this->callCount] ?? 0;
                $this->callCount++;
                if ($result instanceof \Throwable) { throw $result; }
                return $result;
            }
            public function executeQuery(string $sql = '', array $params = []): object
            {
                $result = $this->results[$this->callCount] ?? 0;
                $this->callCount++;
                if ($result instanceof \Throwable) { throw $result; }
                return new class($result) {
                    public function __construct(private mixed $result) {}
                    public function fetchOne(): int|string|false { return $this->result; }
                    public function rowCount(): int { return (int) $this->result; }
                };
            }
            public function createNamedParameter(mixed $value, int $type = 2): string { return ':param'; }
            public function expr(): object
            {
                return new class {
                    public function func(string $name, array $args = []): mixed { return null; }
                    public function andX(mixed ...$expressions): object { return new class{}; }
                    public function orX(mixed ...$expressions): object { return new class{}; }
                    public function eq(string $field, mixed $value): object { return new class{}; }
                    public function neq(string $field, mixed $value): object { return new class{}; }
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
        };

        // Cache the stub so getQueryBuilder() returns the same instance each time
        $qbFactory = fn($conn) => $qbStub;

        $innerConn = new InMemoryDatabaseConnection($qbFactory, 'sqlite', $queryResults);

        $connStub = new class($innerConn) implements DatabaseConnection {
            public array $capture = ['sql' => null, 'params' => []];

            public function __construct(private InMemoryDatabaseConnection $inner) {}

            public function getDatabaseProvider(): string { return $this->inner->getDatabaseProvider(); }
            public function getQueryBuilder(): object { return $this->inner->getQueryBuilder(); }
            public function executeQuery(string $sql, array $params = []): object
            {
                $this->capture['sql'] = $sql;
                $this->capture['params'] = $params;
                return $this->inner->executeQuery($sql, $params);
            }
        };

        $connStub->capture = &$capture;

        return [
            'zeroState' => new FinancialZeroState($connStub, new InMemoryAccountRepository(), new InMemoryTransactionManager()),
            'capture' => &$connStub->capture,
        ];
    }

    public function testDryRunUsesCountNonZeroBalancesNotCountAll(): void
    {
        $fixture = $this->connection([5]); // 5 accounts with nonzero balance
        $result = $fixture['zeroState']->establish(true);

        $this->assertTrue($result->dryRun);
        $this->assertSame(5, $result->accountsToReset);
    }

    public function testBalanceResetUsesPrefixedTableName(): void
    {
        $fixture = $this->connection([3]); // 3 accounts reset
        $result = $fixture['zeroState']->establish(false);

        $this->assertFalse($result->dryRun);
        $this->assertSame(3, $result->accountsToReset);
        $this->assertSame(3, $result->movementsToDelete);

        $sql = $fixture['capture']['sql'];
        $this->assertStringContainsString('pettycash_accounts', $sql, 'SQL must reference pettycash_accounts table');
    }

    public function testBalanceResetPassesCorrectParameters(): void
    {
        $fixture = $this->connection([3]); // 3 accounts reset
        $result = $fixture['zeroState']->establish(false);

        $this->assertFalse($result->dryRun);

        $params = $fixture['capture']['params'];
        $this->assertSame(4, count($params));
        $this->assertSame(0, $params[0], 'balance_minor should be set to 0');
        $this->assertIsString($params[1], 'updated_at must be a string timestamp');
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $params[1],
            'updated_at must be a UTC timestamp string in Y-m-d H:i:s format'
        );
        $this->assertSame('system:reset', $params[2], 'updated_by should be system:reset');
        $this->assertSame(0, $params[3], 'WHERE balance_minor should compare against 0');
    }

    public function testBalanceResetLockVersionIncrements(): void
    {
        $fixture = $this->connection([3]); // 3 accounts reset
        $result = $fixture['zeroState']->establish(false);

        $this->assertFalse($result->dryRun);
        $this->assertSame(3, $result->accountsToReset);

        $sql = $fixture['capture']['sql'];
        $this->assertStringContainsString('lock_version = lock_version + 1', $sql, 'lock_version must increment exactly once');
    }

    public function testBalanceResetTargetsOnlyNonzeroBalances(): void
    {
        $fixture = $this->connection([3]); // 3 accounts reset
        $result = $fixture['zeroState']->establish(false);

        $this->assertFalse($result->dryRun);

        $sql = $fixture['capture']['sql'];
        $this->assertStringContainsString('WHERE balance_minor != ?', $sql, 'WHERE clause must filter nonzero balances');
    }

    public function testVerificationFailsWhenBalancesRemain(): void
    {
        $fixture = $this->connection([0, 0, 1, 0]); // reset=0, delete=0, countNonZero=1, countMovements=0
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Financial zero-state verification failed');
        $fixture['zeroState']->establish(false);
    }
}
