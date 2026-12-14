<?php
declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Application\Port\ConfigWriter;

final class InMemoryConfigWriter extends InMemoryConfigReader implements ConfigWriter
{
    public function __construct(?InMemoryConfigReader $shared = null)
    {
        if ($shared !== null) {
            $this->values = &$shared->values;
        }
    }

    public function setSystemValue(string $key, $value): void
    {
        $this->values[$key] = $value;
    }

    public function deleteSystemValue(string $key): void
    {
        unset($this->values[$key]);
    }
}
