<?php
declare(strict_types=1);
namespace OCA\PettyCash\Application\Port;
interface PrivateFileStore
{
    public function put(string $key, string $content): void;
    public function read(string $key): string;
    public function deleteDraft(string $key): void;
    public function exists(string $key): bool;

    // Evidence-specific methods
    public function putEvidence(string $transactionUuid, int $revisionNumber, string $originalFilename, string $content): string;
    public function readEvidence(string $key): string;
    public function deleteDraftEvidence(string $key): void;
    public function getFileSize(string $key): int;
    public function checksumOfContent(string $content): string;
}