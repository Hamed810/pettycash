<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Persistence;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCP\IDBConnection;

final readonly class NextcloudDatabaseConnection implements DatabaseConnection
{
    public function __construct(private IDBConnection $connection) {}

    public function getDatabaseProvider(): string
    {
        return $this->connection->getDatabaseProvider();
    }

    public function getQueryBuilder(): object
    {
        return $this->connection->getQueryBuilder();
    }

    public function executeQuery(string $sql, array $params = []): object
    {
        return $this->connection->executeQuery($sql, $params);
    }
}
