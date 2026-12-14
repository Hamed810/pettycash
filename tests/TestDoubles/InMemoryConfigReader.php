<?php
declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Application\Port\ConfigReader;

class InMemoryConfigReader implements ConfigReader
{
    /**
     * @var array<string, mixed>
     */
    protected array $values = [];

    public function __construct(array $values = [])
    {
        $this->values = $values;
    }

    public function getSystemValue(string $key, $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function getSystemValueBool(string $key, bool $default = false): bool
    {
        $value = $this->values[$key] ?? $default;
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        return (bool) $value;
    }

    public function setValue(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return $this->values;
    }
}
