<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Nextcloud;

use OCA\PettyCash\Application\Port\ConfigWriter;
use OCP\IConfig;

final readonly class NextcloudConfigWriter implements ConfigWriter
{
    public function __construct(private IConfig $config) {}

    public function setSystemValue(string $key, $value): void
    {
        $this->config->setSystemValue($key, $value);
    }

    public function deleteSystemValue(string $key): void
    {
        $this->config->deleteSystemValue($key);
    }
}
