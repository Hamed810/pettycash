<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use RuntimeException;

final class SharedAdvisoryLock
{
    private const LOCK_FILE = 'pettycash-reset.lock';

    private string $lockFile;
    /** @var resource|null */
    private $filePointer = null;
    private bool $locked = false;
    private int $lockMode = 0;
    private int $nesting = 0;

    public function __construct(private string $lockDirectory)
    {
        $this->lockFile = rtrim($lockDirectory, '/') . '/' . self::LOCK_FILE;
    }

    public function acquireShared(): bool
    {
        return $this->acquire(LOCK_SH);
    }

    public function acquireExclusive(): bool
    {
        return $this->acquire(LOCK_EX);
    }

    public function release(): void
    {
        if (!$this->locked || $this->filePointer === null) {
            return;
        }

        if ($this->nesting > 1) {
            $this->nesting--;

            return;
        }

        flock($this->filePointer, LOCK_UN);
        $this->locked = false;
        $this->lockMode = 0;
        $this->nesting = 0;
    }

    public function isLocked(): bool
    {
        return $this->locked;
    }

    private function acquire(int $mode): bool
    {
        $this->ensureFilePointer();

        if ($this->locked) {
            // Same mode: nested re-entrant acquisition, safe.
            if ($this->lockMode === $mode) {
                $this->nesting++;

                return true;
            }

            // Already holding EXCLUSIVE satisfies a SHARED request: internal seed
            // operations reuse the already-held exclusive ownership (no re-acquisition,
            // no deadlock, no mutable authorization flag). Never downgrade: holding
            // SHARED cannot satisfy an EXCLUSIVE request.
            if ($this->lockMode === LOCK_EX && $mode === LOCK_SH) {
                $this->nesting++;

                return true;
            }

            return false;
        }

        $result = flock($this->filePointer, $mode | LOCK_NB);
        if ($result === true) {
            $this->locked = true;
            $this->lockMode = $mode;
            $this->nesting = 1;

            return true;
        }

        return false;
    }

    private function ensureFilePointer(): void
    {
        if ($this->filePointer === null) {
            $this->filePointer = @fopen($this->lockFile, 'c+');
            if ($this->filePointer === false) {
                throw new RuntimeException(
                    sprintf('Cannot open lock file %s: locking filesystem unavailable', $this->lockFile)
                );
            }
        }
    }

    public function __destruct()
    {
        if ($this->locked && $this->filePointer !== null) {
            @flock($this->filePointer, LOCK_UN);
        }
        if ($this->filePointer !== null && is_resource($this->filePointer)) {
            @fclose($this->filePointer);
        }
    }
}
