<?php
declare(strict_types=1);
namespace OCA\PettyCash\Application\Port;

interface ConfigReader
{
    public function getSystemValue(string $key, $default = null): mixed;
    public function getSystemValueBool(string $key, bool $default = false): bool;
}
