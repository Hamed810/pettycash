<?php
declare(strict_types=1);
namespace OCA\PettyCash\Application\Port;

interface ConfigWriter
{
    public function setSystemValue(string $key, $value): void;
    public function deleteSystemValue(string $key): void;
}
