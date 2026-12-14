<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Nextcloud;

use OCA\PettyCash\Application\Port\ConfigReader;
use OCP\IConfig;

final readonly class NextcloudConfigReader implements ConfigReader
{
    public function __construct(private IConfig $config) {}

    public function getSystemValue(string $key, $default = null): mixed
    {
        return $this->config->getSystemValue($key, $default);
    }

    public function getSystemValueBool(string $key, bool $default = false): bool
    {
        return $this->config->getSystemValueBool($key, $default);
    }
}
