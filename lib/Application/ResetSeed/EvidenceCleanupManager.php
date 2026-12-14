<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Application\ResetSeed\Exception\EvidenceCleanupException;
use DateTimeImmutable;
use DateTimeInterface;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

final class EvidenceCleanupManager
{
    private const EVIDENCE_FOLDER = 'evidence';
    private const METADATA_FOLDER = '.pettycash-metadata';
    private const MANIFEST_KEY = 'pettycash-evidence-cleanup-manifest.json';

    public function __construct(
        private IAppData $appData,
        private DatabaseConnection $connection,
        private TransactionManager $transactionManager,
    ) {
    }

    public function cleanup(bool $dryRun): EvidenceCleanupResult
    {
        $folder = $this->getEvidenceFolderIfExists();
        $folderExists = $folder !== null;
        // ISimpleFolder::getDirectoryListing() returns files only; nested content is
        // removed by the recursive folder delete regardless of direct visibility.
        $visibleFileCount = $folderExists ? \count($folder->getDirectoryListing()) : 0;

        if ($dryRun) {
            // Read-only: folder existence + visible file count only. Never create
            // folders, files, or manifests, and never report unknown orphan counts
            // as exact totals.
            return new EvidenceCleanupResult(
                totalKeys: $visibleFileCount,
                dryRun: true,
                folderExists: $folderExists,
            );
        }

        if ($folderExists) {
            // Persist retry intent outside the subtree before destructive deletion
            // so an interrupted cleanup can be retried.
            $this->writeManifest([
                'retry_required' => true,
                'failed_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            ]);
            try {
                $folder->delete(); // ISimpleFolder::delete(): "Remove the folder and all the files in it"
            } catch (\Throwable $e) {
                throw new EvidenceCleanupException(
                    sprintf('Evidence folder deletion failed: %s', $e->getMessage()),
                    previous: $e,
                );
            }
        }

        // Verify folder absence before database cleanup — complete cleanup cannot
        // be proven otherwise.
        if ($this->getEvidenceFolderIfExists() !== null) {
            throw new EvidenceCleanupException(
                'Evidence folder still present after deletion; complete cleanup cannot be proven.',
            );
        }

        // Delete DB rows in dependency order (PC-02: links before evidence) only
        // after the folder is confirmed gone. Atomic via the transaction manager.
        $this->transactionManager->transactional(function () {
            $this->deleteEvidenceLinks();
            $this->deleteEvidenceRows();
        });

        $this->clearManifest();

        return new EvidenceCleanupResult(
            totalKeys: $visibleFileCount,
            deletedKeys: $visibleFileCount,
            dryRun: false,
            folderExists: false,
        );
    }

    /**
     * Retry cleanup after an interrupted deletion. The manifest lives outside the
     * deleted subtree (`.pettycash-metadata/`), so it survives `evidence/` folder
     * deletion. Works even when the manifest was never persisted (interruption
     * before manifest persistence): a folder that still present is re-deleted.
     */
    public function retryFailed(bool $dryRun): EvidenceCleanupResult
    {
        $manifest = $this->readManifest();
        $retryRequired = $manifest !== null && ($manifest['retry_required'] ?? false);
        $folderExists = $this->getEvidenceFolderIfExists() !== null;

        if (!$retryRequired && !$folderExists) {
            return new EvidenceCleanupResult(totalKeys: 0, dryRun: $dryRun);
        }

        if ($dryRun) {
            return new EvidenceCleanupResult(
                totalKeys: $folderExists ? 1 : 0,
                dryRun: true,
                folderExists: $folderExists,
            );
        }

        if ($folderExists) {
            $this->writeManifest([
                'retry_required' => true,
                'failed_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            ]);
            $folder = $this->appData->getFolder(self::EVIDENCE_FOLDER);
            try {
                $folder->delete();
            } catch (\Throwable $e) {
                throw new EvidenceCleanupException(
                    sprintf('Retry deletion failed: %s', $e->getMessage()),
                    previous: $e,
                );
            }
        }

        if ($this->getEvidenceFolderIfExists() !== null) {
            $this->writeManifest([
                'retry_required' => true,
                'failed_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
            ]);
            throw new EvidenceCleanupException('Retry deletion incomplete; evidence folder still present.');
        }

        $this->transactionManager->transactional(function () {
            $this->deleteEvidenceLinks();
            $this->deleteEvidenceRows();
        });

        $this->clearManifest();

        return new EvidenceCleanupResult(totalKeys: 0, dryRun: false, folderExists: false);
    }

    private function getEvidenceFolderIfExists(): ?ISimpleFolder
    {
        try {
            return $this->appData->getFolder(self::EVIDENCE_FOLDER);
        } catch (NotFoundException) {
            return null;
        }
    }

    private function getMetadataFolder(): ISimpleFolder
    {
        try {
            return $this->appData->getFolder(self::METADATA_FOLDER);
        } catch (NotFoundException) {
            return $this->appData->newFolder(self::METADATA_FOLDER);
        }
    }

    private function writeManifest(array $payload): void
    {
        $content = json_encode($payload);
        $manifestFile = $this->getMetadataFolder()->newFile(self::MANIFEST_KEY);
        $manifestFile->putContent($content);
    }

    private function readManifest(): ?array
    {
        try {
            $metadataFolder = $this->appData->getFolder(self::METADATA_FOLDER);
        } catch (NotFoundException) {
            return null;
        }
        try {
            $content = $metadataFolder->getFile(self::MANIFEST_KEY)->getContent();
        } catch (NotFoundException) {
            return null;
        }

        return json_decode($content, true);
    }

    private function clearManifest(): void
    {
        try {
            $metadataFolder = $this->appData->getFolder(self::METADATA_FOLDER);
        } catch (NotFoundException) {
            return;
        }
        try {
            $metadataFolder->getFile(self::MANIFEST_KEY)->delete();
        } catch (NotFoundException) {
            // Already absent
        }
    }

    private function deleteEvidenceLinks(): void
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete('pettycash_evidence_links');
        $qb->executeStatement();
    }

    private function deleteEvidenceRows(): void
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete('pettycash_evidence');
        $qb->executeStatement();
    }
}

final class EvidenceCleanupResult
{
    public function __construct(
        public readonly int $totalKeys = 0,
        public readonly int $deletedKeys = 0,
        public readonly int $orphanedKeys = 0,
        /** @param list<array{key: string, error: string}> $failedKeys */
        public readonly array $failedKeys = [],
        public readonly bool $dryRun = false,
        public readonly bool $folderExists = false,
    ) {
    }
}
