<?php
declare(strict_types=1);
namespace OCA\PettyCash\Application\Port;

interface DatabaseConnection
{
    public function getDatabaseProvider(): string;
    public function getQueryBuilder(): object;
    public function executeQuery(string $sql, array $params = []): object;
}
