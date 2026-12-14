<?php

declare(strict_types=1);

namespace OCP {
    if (!interface_exists('OCP\IUser', false)) {
        interface IUser
        {
            public function getUID(): string;
        }
    }

    if (!interface_exists('OCP\IUserSession', false)) {
        interface IUserSession
        {
            public function getUser(): ?\OCP\IUser;
            public function setUser(?\OCP\IUser $user): void;
        }
    }

    if (!interface_exists('OCP\IUserManager', false)) {
        interface IUserManager
        {
            public function get(string $uid): ?\OCP\IUser;
        }
    }
}

namespace OCP\Files {
    if (!class_exists('OCP\Files\NotFoundException', false)) {
        class NotFoundException extends \Exception
        {
        }
    }

    if (!interface_exists('OCP\Files\IAppData', false)) {
        interface IAppData extends \OCP\Files\SimpleFS\ISimpleRoot
        {
        }
    }
}

namespace OCP\Files\SimpleFS {
    if (!interface_exists('OCP\Files\SimpleFS\ISimpleFile', false)) {
        interface ISimpleFile
        {
            public function getName(): string;
            public function getSize(): int|float;
            public function getETag(): string;
            public function getMTime(): int;
            public function getContent(): string;
            public function putContent($data): void;
            public function delete(): void;
            public function getMimeType(): string;
            public function getExtension(): string;
        }
    }

    if (!interface_exists('OCP\Files\SimpleFS\ISimpleFolder', false)) {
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

    if (!interface_exists('OCP\Files\SimpleFS\ISimpleRoot', false)) {
        interface ISimpleRoot
        {
            public function getFolder(string $name): ISimpleFolder;
            public function getDirectoryListing(): array;
            public function newFolder(string $name): ISimpleFolder;
        }
    }
}

namespace OCA\PettyCash\Tests\TestDoubles {
    if (!class_exists('OCA\PettyCash\Tests\TestDoubles\TestOcpUser', false)) {
        final class TestOcpUser implements \OCP\IUser
        {
            public function __construct(private readonly string $uid) {}
            public function getUID(): string { return $this->uid; }
        }
    }

    if (!class_exists('OCA\PettyCash\Tests\TestDoubles\TestOcpUserSession', false)) {
        final class TestOcpUserSession implements \OCP\IUserSession
        {
            private ?\OCP\IUser $user = null;
            public function getUser(): ?\OCP\IUser { return $this->user; }
            public function setUser(?\OCP\IUser $user): void { $this->user = $user; }
        }
    }

    if (!class_exists('OCA\PettyCash\Tests\TestDoubles\TestOcpUserManager', false)) {
        final class TestOcpUserManager implements \OCP\IUserManager
        {
            public function get(string $uid): ?\OCP\IUser { return new TestOcpUser($uid); }
        }
    }

    if (!class_exists('OCA\PettyCash\Tests\TestDoubles\TestOcpAppData', false)) {
        final class TestOcpAppData implements \OCP\Files\IAppData
        {
            public function getFolder(string $name): \OCP\Files\SimpleFS\ISimpleFolder
            {
                throw new \OCP\Files\NotFoundException("Folder not found: $name");
            }
            public function getDirectoryListing(): array { return []; }
            public function newFolder(string $name): \OCP\Files\SimpleFS\ISimpleFolder
            {
                throw new \OCP\Files\NotFoundException("Folder not found: $name");
            }
        }
    }
}
