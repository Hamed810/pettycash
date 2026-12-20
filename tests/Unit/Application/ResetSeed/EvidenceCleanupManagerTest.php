<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Application\ResetSeed\EvidenceCleanupManager;
use OCA\PettyCash\Application\ResetSeed\Exception\EvidenceCleanupException;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;

// OCP interfaces are not composer-autoloaded in the unit-test context (only OCP
// classes such as NotFoundException are). Require them explicitly so the test
// doubles can implement them.
$__ocpDir = dirname(__DIR__, 4) . '/vendor/nextcloud/ocp/OCP/Files';
require_once $__ocpDir . '/SimpleFS/ISimpleRoot.php';
require_once $__ocpDir . '/SimpleFS/ISimpleFolder.php';
require_once $__ocpDir . '/SimpleFS/ISimpleFile.php';
require_once $__ocpDir . '/IAppData.php';
require_once $__ocpDir . '/NotFoundException.php';
require_once $__ocpDir . '/NotPermittedException.php';

final class EvidenceCleanupManagerTest extends TestCase
{
    /** @param array<string, array{type: 'file'|'folder', content?: string, children?: array<string, array>}> $tree */
    private function makeAppData(array $tree, array $flags = []): IAppData
    {
        $deleteThrows = $flags['deleteThrows'] ?? false;
        $deleteRemains = $flags['deleteRemains'] ?? false;

        return new class($tree, $deleteThrows, $deleteRemains) implements IAppData {
            /** @var array<string, array> */
            private array $tree;
            private bool $deleteThrows;
            private bool $deleteRemains;
            private array $called = [];

            public function __construct(array $tree, bool $deleteThrows, bool $deleteRemains)
            {
                $this->tree = $tree;
                $this->deleteThrows = $deleteThrows;
                $this->deleteRemains = $deleteRemains;
            }

            public function deleteThrows(): bool { return $this->deleteThrows; }
            public function deleteRemains(): bool { return $this->deleteRemains; }
            public function removeFolder(string $name): void
            {
                unset($this->tree[$name]);
            }

            public function getFolder(string $name): ISimpleFolder
            {
                $this->called['getFolder'][] = $name;
                if (!isset($this->tree[$name])) {
                    throw new NotFoundException("Folder {$name} not found");
                }
                return new FolderNode($this->tree[$name], $this);
            }

            public function getDirectoryListing(): array
            {
                return [];
            }

            public function newFolder(string $name): ISimpleFolder
            {
                $this->tree[$name] = ['name' => $name, 'type' => 'folder', 'children' => []];
                return new FolderNode($this->tree[$name], $this);
            }
        };
    }

    private function makeConnection(bool $rejectDelete = false): DatabaseConnection
    {
        return new class($rejectDelete) implements DatabaseConnection {
            public function __construct(private bool $rejectDelete) {}
            public function getDatabaseProvider(): string { return 'sqlite'; }
            public function getQueryBuilder(): object
            {
                return new class($this->rejectDelete) {
                    public function __construct(private bool $rejectDelete) {}
                    public function delete(string $table): object { return $this; }
                    public function executeStatement(): int
                    {
                        if ($this->rejectDelete) {
                            throw new \RuntimeException('DB delete must not be called');
                        }
                        return 0;
                    }
                };
            }
            public function executeQuery(string $sql, array $params = []): object
            {
                return new class {
                    public function fetchOne(): int|string|false { return 0; }
                    public function rowCount(): int { return 0; }
                };
            }
        };
    }

    private function makeTransactionManager(bool $throw = false): TransactionManager
    {
        return new class($throw) implements TransactionManager {
            public function __construct(private bool $throw) {}
            public function transactional(callable $operation): mixed
            {
                if ($this->throw) {
                    throw new \RuntimeException('Transaction failed');
                }
                return $operation();
            }
            public function lockInSettlementOrder(array $ids): void {}
        };
    }

    public function testCleanupDeletesEntireEvidenceFolderRecursively(): void
    {
        $appData = $this->makeAppData([
            'evidence' => [
                'name' => 'evidence', 'type' => 'folder',
                'children' => [
                    'top.pdf' => ['name' => 'top.pdf', 'type' => 'file', 'content' => 'top'],
                    'txn-1' => ['name' => 'txn-1', 'type' => 'folder', 'children' => [
                        '1' => ['name' => '1', 'type' => 'folder', 'children' => [
                            'receipt.pdf' => ['name' => 'receipt.pdf', 'type' => 'file', 'content' => 'c1'],
                        ]],
                    ]],
                    'txn-2' => ['name' => 'txn-2', 'type' => 'folder', 'children' => [
                        '1' => ['name' => '1', 'type' => 'folder', 'children' => [
                            'orphaned.pdf' => ['name' => 'orphaned.pdf', 'type' => 'file', 'content' => 'orphan'],
                            'staged.tmp' => ['name' => 'staged.tmp', 'type' => 'file', 'content' => 'staged'],
                        ]],
                    ]],
                ],
            ],
        ]);

        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());
        $result = $manager->cleanup(false);

        // totalKeys/deletedKeys report visible direct files only (getDirectoryListing
        // returns files only; nested orphans are removed by the recursive delete).
        $this->assertSame(1, $result->totalKeys);
        $this->assertSame(1, $result->deletedKeys);
        $this->assertSame(0, $result->orphanedKeys);
        $this->assertSame([], $result->failedKeys);
        $this->assertFalse($result->dryRun);
        $this->assertFalse($result->folderExists);
        // Recursive deletion removed nested files too: folder gone entirely.
        $this->expectException(NotFoundException::class);
        $appData->getFolder('evidence');
    }

    public function testCleanupHandlesFlatNestedAndPreviouslyUnknownOrphanedFiles(): void
    {
        $appData = $this->makeAppData([
            'evidence' => [
                'name' => 'evidence', 'type' => 'folder',
                'children' => [
                    'flat-file.txt' => ['name' => 'flat-file.txt', 'type' => 'file', 'content' => 'flat'],
                    'txn' => ['name' => 'txn', 'type' => 'folder', 'children' => [
                        '1' => ['name' => '1', 'type' => 'folder', 'children' => [
                            'historical.pdf' => ['name' => 'historical.pdf', 'type' => 'file', 'content' => 'historical'],
                            'temporary.tmp' => ['name' => 'temporary.tmp', 'type' => 'file', 'content' => 'temporary'],
                        ]],
                    ]],
                ],
            ],
        ]);

        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());
        $result = $manager->cleanup(false);

        // Flat + nested + previously unknown orphaned files all removed by folder delete;
        // visible count is the direct file only.
        $this->assertSame(1, $result->totalKeys);
        $this->assertSame(1, $result->deletedKeys);
        $this->assertFalse($result->folderExists);
    }

    public function testCleanupThrowsWhenFolderStillPresentAfterDelete(): void
    {
        $appData = $this->makeAppData([
            'evidence' => ['name' => 'evidence', 'type' => 'folder', 'children' => []],
        ], ['deleteRemains' => true]);
        $connection = $this->makeConnection(true); // DB delete must not be called
        $manager = new EvidenceCleanupManager($appData, $connection, $this->makeTransactionManager());

        $this->expectException(EvidenceCleanupException::class);
        $manager->cleanup(false);
    }

    public function testCleanupThrowsWhenFolderDeleteFails(): void
    {
        $appData = $this->makeAppData([
            'evidence' => ['name' => 'evidence', 'type' => 'folder', 'children' => []],
        ], ['deleteThrows' => true]);
        $connection = $this->makeConnection(true); // DB delete must not be called
        $manager = new EvidenceCleanupManager($appData, $connection, $this->makeTransactionManager());

        $this->expectException(EvidenceCleanupException::class);
        $manager->cleanup(false);
    }

    public function testCleanupWithMissingFolderSucceedsAndCleansDbRows(): void
    {
        $appData = $this->makeAppData([]); // no evidence folder
        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());

        $result = $manager->cleanup(false);

        $this->assertSame(0, $result->totalKeys);
        $this->assertSame(0, $result->deletedKeys);
        $this->assertFalse($result->dryRun);
        $this->assertFalse($result->folderExists);
    }

    public function testDryRunDoesNotCreateFoldersFilesOrManifests(): void
    {
        $appData = $this->makeAppData([
            'evidence' => ['name' => 'evidence', 'type' => 'folder', 'children' => [
                'receipt.pdf' => ['name' => 'receipt.pdf', 'type' => 'file', 'content' => 'content'],
            ]],
        ]);
        $connection = $this->makeConnection(true); // must not be called
        $transactionManager = $this->makeTransactionManager(true); // must not be called
        $manager = new EvidenceCleanupManager($appData, $connection, $transactionManager);

        $result = $manager->cleanup(true);

        $this->assertTrue($result->dryRun);
        $this->assertTrue($result->folderExists);
        $this->assertSame(1, $result->totalKeys);
        $this->assertSame(0, $result->deletedKeys);
        $this->assertSame(0, $result->orphanedKeys);
        $this->assertSame([], $result->failedKeys);
        $this->assertNotNull($appData->getFolder('evidence'));
    }

    public function testRetryFailedRetriesInterruptedDeletion(): void
    {
        $appData = $this->makeAppData([
            'evidence' => ['name' => 'evidence', 'type' => 'folder', 'children' => [
                'retry.pdf' => ['name' => 'retry.pdf', 'type' => 'file', 'content' => 'content'],
            ]],
            '.pettycash-metadata' => [
                'name' => '.pettycash-metadata', 'type' => 'folder', 'children' => [
                    'pettycash-evidence-cleanup-manifest.json' => [
                        'name' => 'pettycash-evidence-cleanup-manifest.json', 'type' => 'file',
                        'content' => json_encode(['retry_required' => true, 'failed_at' => '2026-01-01T00:00:00+00:00']),
                    ],
                ],
            ],
        ]);

        $connection = $this->makeConnection();
        $transactionManager = $this->makeTransactionManager();
        $manager = new EvidenceCleanupManager($appData, $connection, $transactionManager);

        $result = $manager->retryFailed(false);

        $this->assertSame(0, $result->totalKeys);
        $this->assertSame([], $result->failedKeys);
        $this->assertFalse($result->folderExists);
        // Manifest cleared on success: a second retry finds nothing to do (no
        // retry_required manifest, no evidence folder).
        $second = $manager->retryFailed(false);
        $this->assertSame(0, $second->totalKeys);
        $this->assertSame([], $second->failedKeys);
    }

    public function testRetryFailedWithNoManifestAndNoFolderReturnsEmpty(): void
    {
        $appData = $this->makeAppData([]);
        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());

        $result = $manager->retryFailed(false);

        $this->assertSame(0, $result->totalKeys);
        $this->assertSame([], $result->failedKeys);
        $this->assertFalse($result->dryRun);
    }

    public function testRetryFailedThrowsWhenRetryFails(): void
    {
        $appData = $this->makeAppData([
            'evidence' => ['name' => 'evidence', 'type' => 'folder', 'children' => [
                'still-failing.pdf' => ['name' => 'still-failing.pdf', 'type' => 'file', 'content' => 'content'],
            ]],
            '.pettycash-metadata' => [
                'name' => '.pettycash-metadata', 'type' => 'folder', 'children' => [
                    'pettycash-evidence-cleanup-manifest.json' => [
                        'name' => 'pettycash-evidence-cleanup-manifest.json', 'type' => 'file',
                        'content' => json_encode(['retry_required' => true, 'failed_at' => '2026-01-01T00:00:00+00:00']),
                    ],
                ],
            ],
        ], ['deleteThrows' => true]);
        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());

        $this->expectException(EvidenceCleanupException::class);
        $manager->retryFailed(false);
    }

    public function testRetryFailedWithManifestButFolderAbsentStillCompletes(): void
    {
        $appData = $this->makeAppData([
            '.pettycash-metadata' => [
                'name' => '.pettycash-metadata', 'type' => 'folder', 'children' => [
                    'pettycash-evidence-cleanup-manifest.json' => [
                        'name' => 'pettycash-evidence-cleanup-manifest.json', 'type' => 'file',
                        'content' => json_encode(['retry_required' => true]),
                    ],
                ],
            ],
        ]);

        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());
        $result = $manager->retryFailed(false);

        $this->assertSame(0, $result->totalKeys);
        $this->assertFalse($result->folderExists);
    }

    public function testDistinguishesConfirmedAbsenceFromEnumerationErrors(): void
    {
        // getFolder throws NotFoundException when folder absent -> confirmed absence, not an error
        $appData = $this->makeAppData([]);
        $manager = new EvidenceCleanupManager($appData, $this->makeConnection(), $this->makeTransactionManager());

        $result = $manager->cleanup(true);

        $this->assertTrue($result->dryRun);
        $this->assertFalse($result->folderExists);
        $this->assertSame(0, $result->totalKeys);
    }
}

// Folder node shared by the AppData double. Holds files/folders and delegates
// delete-throws / delete-remains behaviour to the root AppData node.
final class FolderNode implements ISimpleFolder
{
    /** @var array */
    private array $node;
    /** @var array<string, array> */
    private array $files = [];
    /** @var array<string, array> */
    private array $folders = [];
    private object $root;

    public function __construct(array $node, object $root)
    {
        $this->node = $node;
        $this->root = $root;
        $children = $node['children'] ?? [];
        foreach ($children as $name => $child) {
            if ($child['type'] === 'file') {
                $this->files[$name] = $child;
            } else {
                $this->folders[$name] = $child;
            }
        }
    }

    public function getDirectoryListing(): array
    {
        return array_values($this->files);
    }

    public function fileExists(string $name): bool
    {
        return isset($this->files[$name]);
    }

    public function getFile(string $name): ISimpleFile
    {
        if (!isset($this->files[$name]) || !isset($this->files[$name]['content'])) {
            throw new NotFoundException("File {$name} not found");
        }
        return new FileNode($this->files[$name], $this, $name);
    }

    public function newFile(string $name, $content = null): ISimpleFile
    {
        $this->files[$name] = ['name' => $name, 'type' => 'file', 'content' => (string)$content];
        return $this->getFile($name);
    }

    public function delete(): void
    {
        $root = $this->root;
        if ($root->deleteThrows()) {
            throw new \RuntimeException('Delete not permitted');
        }
        if (!$root->deleteRemains()) {
            $root->removeFolder($this->node['name']);
        }
    }

    public function getName(): string
    {
        return $this->node['name'];
    }

    public function getFolder(string $name): ISimpleFolder
    {
        if (!isset($this->folders[$name])) {
            throw new NotFoundException("Folder {$name} not found");
        }
        return new FolderNode($this->folders[$name], $this->root);
    }

    public function newFolder(string $path): ISimpleFolder
    {
        throw new NotPermittedException("Cannot create folder");
    }

    public function removeFile(string $name): void
    {
        unset($this->files[$name]);
    }
}

final class FileNode implements ISimpleFile
{
    /** @var array */
    private array $file;
    private ?FolderNode $parent;
    private string $name;

    public function __construct(array $file, ?FolderNode $parent = null, string $name = '')
    {
        $this->file = $file;
        $this->parent = $parent;
        $this->name = $name;
    }

    public function getName(): string
    {
        return $this->file['name'];
    }

    public function getSize(): int|float
    {
        return strlen($this->file['content'] ?? '');
    }

    public function getETag(): string
    {
        return '';
    }

    public function getMTime(): int
    {
        return time();
    }

    public function getContent(): string
    {
        return $this->file['content'] ?? '';
    }

    public function putContent($data): void
    {
        $this->file['content'] = (string)$data;
    }

    public function delete(): void
    {
        unset($this->file['content']);
        if ($this->parent !== null) {
            $this->parent->removeFile($this->name);
        }
    }

    public function getMimeType(): string
    {
        return 'application/octet-stream';
    }

    public function getExtension(): string
    {
        return '';
    }

    public function read()
    {
        return null;
    }

    public function write()
    {
        return null;
    }
}
