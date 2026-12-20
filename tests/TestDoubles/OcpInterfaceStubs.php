<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists('\OCP\IUser', false)) {
        interface IUser
        {
            public function getUID(): string;
        }
    }

    if (!interface_exists('\OCP\IUserSession', false)) {
        interface IUserSession
        {
            public function getUser(): ?\OCP\IUser;
            public function setUser(?\OCP\IUser $user): void;
        }
    }

    if (!interface_exists('\OCP\IUserManager', false)) {
        interface IUserManager
        {
            public function get(string $uid): ?\OCP\IUser;
        }
    }
}

namespace OCP\Files\SimpleFS {
    if (!interface_exists('\OCP\Files\SimpleFS\ISimpleFile', false)) {
    interface ISimpleFile
    {
        public function getName(): string;
        public function getSize(): int|float;
        public function getETag(): string;
        public function getMTime(): int;
        public function getContent(): string;
        public function read(): string;
        public function write(): void;
        public function putContent($data): void;
        public function delete(): void;
        public function getMimeType(): string;
        public function getExtension(): string;
    }
    }

    if (!interface_exists('\OCP\Files\SimpleFS\ISimpleFolder', false)) {
        interface ISimpleFolder
        {
            public function getDirectoryListing(): array;
            public function fileExists(string $name): bool;
            public function getFile(string $name): ISimpleFile;
            public function newFile(string $name, $content = null): ISimpleFile;
            public function delete(): void;
            public function getName(): string;
            public function getFolder(string $name): ISimpleFolder;
            public function newFolder(string $path): ISimpleFolder;
        }
    }

    if (!interface_exists('\OCP\Files\SimpleFS\ISimpleRoot', false)) {
        interface ISimpleRoot
        {
            public function getFolder(string $name): ISimpleFolder;
            public function getDirectoryListing(): array;
            public function newFolder(string $name): ISimpleFolder;
        }
    }
}

namespace OCP\Files {
    if (!class_exists('\OCP\Files\NotFoundException', false)) {
        class NotFoundException extends \Exception
        {
        }
    }

    if (!interface_exists('\OCP\Files\IAppData', false)) {
        interface IAppData extends \OCP\Files\SimpleFS\ISimpleRoot
        {
        }
    }
}

// ------------------------------------------------------------------
// Stateful OCP IAppData test double for evidence cleanup verification.
// Mirrors Nextcloud ISimpleFolder semantics:
//   - getFolder() throws NotFoundException when folder is absent
//   - newFolder() creates and registers a folder
//   - ISimpleFolder::delete() removes the folder and all files in it
//   - Metadata folder survives evidence folder deletion
// ------------------------------------------------------------------

namespace OCA\PettyCash\Tests\TestDoubles {

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpAppDataFolder', false)) {
    /**
     * Stateful ISimpleFolder double that tracks files and child folders.
     */
    final class TestOcpAppDataFolder implements \OCP\Files\SimpleFS\ISimpleFolder
    {
        /** @var array<string, TestOcpAppDataFile> */
        private array $files = [];
        /** @var array<string, TestOcpAppDataFolder> */
        private array $folders = [];
        private bool $deleted = false;
        private ?TestOcpAppData $parent = null;
        private string $parentFolderName = '';

        public function __construct(private readonly string $name) {}

        public function setParent(TestOcpAppData $parent, string $parentFolderName): void
        {
            $this->parent = $parent;
            $this->parentFolderName = $parentFolderName;
        }

        public function getDirectoryListing(): array
        {
            return array_values($this->files);
        }

        public function fileExists(string $name): bool
        {
            return isset($this->files[$name]);
        }

        public function getFile(string $name): \OCP\Files\SimpleFS\ISimpleFile
        {
            if (!isset($this->files[$name])) {
                throw new \OCP\Files\NotFoundException("File not found: $name");
            }
            return $this->files[$name];
        }

        public function newFile(string $name, $content = null): \OCP\Files\SimpleFS\ISimpleFile
        {
            if ($this->deleted) {
                throw new \OCP\Files\NotFoundException("Folder deleted: {$this->name}");
            }
            $file = new TestOcpAppDataFile($name, $content ?? '');
            $this->files[$name] = $file;
            return $file;
        }

        public function delete(): void
        {
            $this->deleted = true;
            $this->files = [];
            $this->folders = [];
            if ($this->parent !== null) {
                unset($this->parent->folders[$this->parentFolderName]);
            }
        }

        public function getName(): string
        {
            return $this->name;
        }

        public function getFolder(string $name): \OCP\Files\SimpleFS\ISimpleFolder
        {
            if ($this->deleted) {
                throw new \OCP\Files\NotFoundException("Folder deleted: {$this->name}");
            }
            if (!isset($this->folders[$name])) {
                throw new \OCP\Files\NotFoundException("Folder not found: $name");
            }
            return $this->folders[$name];
        }

        public function newFolder(string $path): \OCP\Files\SimpleFS\ISimpleFolder
        {
            if ($this->deleted) {
                throw new \OCP\Files\NotFoundException("Folder deleted: {$this->name}");
            }
            if (!isset($this->folders[$path])) {
                $this->folders[$path] = new TestOcpAppDataFolder($path);
            }
            return $this->folders[$path];
        }

        public function fileCount(): int
        {
            return count($this->files);
        }

        public function folderCount(): int
        {
            return count($this->folders);
        }

        public function isDeleted(): bool
        {
            return $this->deleted;
        }
    }
}

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpAppDataFile', false)) {
    /**
     * Stateful ISimpleFile double.
     */
    final class TestOcpAppDataFile implements \OCP\Files\SimpleFS\ISimpleFile
    {
        public function __construct(
            private readonly string $name,
            private string $content = ''
        ) {}

        public function getName(): string
        {
            return $this->name;
        }

        public function getSize(): int|float
        {
            return strlen($this->content);
        }

        public function getETag(): string
        {
            return md5($this->content);
        }

        public function getMTime(): int
        {
            return time();
        }

        public function getContent(): string
        {
            return $this->content;
        }

        public function read(): string
        {
            return $this->content;
        }

        public function write(): void
        {
            // No-op for test double; content is managed via putContent().
        }

        public function putContent($data): void
        {
            $this->content = (string) $data;
        }

        public function delete(): void
        {
            $this->content = '';
        }

        public function getMimeType(): string
        {
            return 'application/octet-stream';
        }

        public function getExtension(): string
        {
            $ext = pathinfo($this->name, PATHINFO_EXTENSION);
            return $ext ?: '';
        }
    }
}

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpAppData', false)) {
    /**
     * Stateful IAppData double: tracks folders and files, mirrors Nextcloud AppData semantics.
     */
    final class TestOcpAppData implements \OCP\Files\IAppData
    {
        /** @var array<string, TestOcpAppDataFolder> */
        public array $folders = [];

        public function getFolder(string $name): \OCP\Files\SimpleFS\ISimpleFolder
        {
            if (!isset($this->folders[$name])) {
                throw new \OCP\Files\NotFoundException("Folder not found: $name");
            }
            return $this->folders[$name];
        }

        public function getDirectoryListing(): array
        {
            return array_values($this->folders);
        }

        public function newFolder(string $name): \OCP\Files\SimpleFS\ISimpleFolder
        {
            if (!isset($this->folders[$name])) {
                $folder = new TestOcpAppDataFolder($name);
                $folder->setParent($this, $name);
                $this->folders[$name] = $folder;
            }
            return $this->folders[$name];
        }

        public function folderExists(string $name): bool
        {
            return isset($this->folders[$name]);
        }

        public function folderCount(): int
        {
            return count($this->folders);
        }

        public function fileCountInFolder(string $name): int
        {
            if (!isset($this->folders[$name])) {
                return 0;
            }
            return $this->folders[$name]->fileCount();
        }
    }
}

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpUser', false)) {
    final class TestOcpUser implements \OCP\IUser
    {
        public function __construct(private readonly string $uid) {}
        public function getUID(): string { return $this->uid; }
    }
}

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpUserSession', false)) {
    final class TestOcpUserSession implements \OCP\IUserSession
    {
        private ?\OCP\IUser $user = null;
        public function getUser(): ?\OCP\IUser { return $this->user; }
        public function setUser(?\OCP\IUser $user): void { $this->user = $user; }
    }
}

if (!class_exists('\OCA\PettyCash\Tests\TestDoubles\TestOcpUserManager', false)) {
    final class TestOcpUserManager implements \OCP\IUserManager
    {
        public function get(string $uid): ?\OCP\IUser { return new TestOcpUser($uid); }
    }
}

} // namespace OCA\PettyCash\Tests\TestDoubles
