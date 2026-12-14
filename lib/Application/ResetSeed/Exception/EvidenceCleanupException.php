<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed\Exception;

final class EvidenceCleanupException extends \RuntimeException
{
    /**
     * @param list<array{key: string, error: string}> $failedKeys
     */
    public function __construct(
        string $message,
        public readonly array $failedKeys = [],
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
