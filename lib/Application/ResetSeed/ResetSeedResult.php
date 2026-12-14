<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

final class ResetSeedResult
{
    public function __construct(
        public readonly bool $dryRun,
        public readonly bool $success,
        public readonly string $message,
        public readonly array $deletedRows = [],
        public readonly array $createdRows = [],
        public readonly int $durationSeconds = 0,
        public readonly array $errors = [],
        public readonly array $warnings = [],
    ) {
    }
}
