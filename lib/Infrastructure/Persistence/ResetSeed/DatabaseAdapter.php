<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class DatabaseAdapter
{
    private const CHUNK_SIZE = 500;

    public function __construct(private IDBConnection $connection)
    {
    }

    public function deleteAll(string $table): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete($table);

        return $qb->executeStatement();
    }

    public function deleteByIds(string $table, string $idColumn, array $ids, int $parameterType): int
    {
        if ($ids === []) {
            return 0;
        }

        $deleted = 0;
        $chunks = array_chunk($ids, self::CHUNK_SIZE);

        foreach ($chunks as $chunk) {
            $qb = $this->connection->getQueryBuilder();
            $qb->delete($table)
                ->where($qb->expr()->in($idColumn, $qb->createNamedParameter($chunk, $parameterType)));
            $deleted += $qb->executeStatement();
        }

        return $deleted;
    }

    public function updateAll(string $table, array $setValues, ?callable $whereBuilder = null): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->update($table);

        foreach ($setValues as $column => $value) {
            $qb->set($column, $qb->createNamedParameter($value));
        }

        if ($whereBuilder !== null) {
            $whereBuilder($qb, $qb->expr());
        }

        return $qb->executeStatement();
    }
}
