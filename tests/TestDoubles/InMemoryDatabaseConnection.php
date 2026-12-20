<?php
declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCP\DB\QueryBuilder\IQueryBuilder;

final class InMemoryDatabaseConnection implements DatabaseConnection
{
    /**
     * @var callable(InMemoryDatabaseConnection):IQueryBuilder
     */
    private $queryBuilderFactory;

    private int $callCount = 0;

    public function __construct(
        $queryBuilderFactory,
        private string $databaseProvider = 'sqlite',
        private array $queryResults = [],
    ) {
        $this->queryBuilderFactory = $queryBuilderFactory;
    }

    public function getDatabaseProvider(): string
    {
        return $this->databaseProvider;
    }

    public function getQueryBuilder(): object
    {
        return ($this->queryBuilderFactory)($this);
    }

    public function getCallCount(): int
    {
        return $this->callCount;
    }

    public function incrementCallCount(): void
    {
        $this->callCount++;
    }

    public function executeQuery(string $sql, array $params = []): object
    {
        $result = $this->queryResults[$this->callCount] ?? 0;
        $this->callCount++;
        if ($result instanceof \Throwable) {
            throw $result;
        }
        return new class($result) {
            public function __construct(private mixed $result) {}
            public function fetchOne(): int|string|false { return $this->result; }
            public function rowCount(): int { return (int) $this->result; }
        };
    }
}
