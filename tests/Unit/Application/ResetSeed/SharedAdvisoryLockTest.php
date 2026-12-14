<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use PHPUnit\Framework\TestCase;

/**
 * T009 — `SharedAdvisoryLock`, reader-writer flock() mechanism.
 *
 * Verifies the stable lock file `pettycash-reset.lock`, shared/exclusive
 * lock modes, mutual exclusion in both directions, safe nested ownership,
 * non-blocking contention, and fail-closed behaviour when the locking
 * filesystem cannot be established.
 *
 * Uses a real temporary directory so `flock()` operates on actual files,
 * mirroring the cross-process locking semantics used by CLI, HTTP and
 * background processes sharing the Nextcloud data directory.
 */
final class SharedAdvisoryLockTest extends TestCase
{
    private string $lockDir;

    protected function setUp(): void
    {
        $this->lockDir = sys_get_temp_dir() . '/pettycash-lock-test-' . uniqid('', true);
        @mkdir($this->lockDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $lockFile = $this->lockDir . '/pettycash-reset.lock';
        if (file_exists($lockFile)) {
            @unlink($lockFile);
        }
        @rmdir($this->lockDir);
    }

    public function testAcquireSharedReturnsTrueWhenFree(): void
    {
        $lock = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock->acquireShared());
        $lock->release();
    }

    public function testAcquireExclusiveReturnsTrueWhenFree(): void
    {
        $lock = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock->acquireExclusive());
        $lock->release();
    }

    public function testSharedAndSharedAreCompatible(): void
    {
        $lock1 = new SharedAdvisoryLock($this->lockDir);
        $lock2 = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock1->acquireShared());
        $this->assertTrue($lock2->acquireShared());
        $lock1->release();
        $lock2->release();
    }

    public function testExclusiveBlocksShared(): void
    {
        $lock1 = new SharedAdvisoryLock($this->lockDir);
        $lock2 = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock1->acquireExclusive());
        $this->assertFalse($lock2->acquireShared());
        $lock1->release();
    }

    public function testSharedBlocksExclusive(): void
    {
        $lock1 = new SharedAdvisoryLock($this->lockDir);
        $lock2 = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock1->acquireShared());
        $this->assertFalse($lock2->acquireExclusive());
        $lock1->release();
    }

    public function testExclusiveBlocksExclusive(): void
    {
        $lock1 = new SharedAdvisoryLock($this->lockDir);
        $lock2 = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock1->acquireExclusive());
        $this->assertFalse($lock2->acquireExclusive());
        $lock1->release();
    }

    public function testReleaseUnlocksForNextAcquirer(): void
    {
        $lock1 = new SharedAdvisoryLock($this->lockDir);
        $lock2 = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock1->acquireExclusive());
        $this->assertFalse($lock2->acquireExclusive());
        $lock1->release();
        $this->assertTrue($lock2->acquireExclusive());
        $lock2->release();
    }

    public function testNestedSameModeAcquisitionIsSafe(): void
    {
        $lock = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock->acquireExclusive());
        $this->assertTrue($lock->isLocked());
        $this->assertTrue($lock->acquireExclusive());
        $this->assertTrue($lock->isLocked());
        $lock->release();
        $this->assertTrue($lock->isLocked());
        $lock->release();
        $this->assertFalse($lock->isLocked());
    }

    public function testLockFileIsNeverUnlinked(): void
    {
        $lock = new SharedAdvisoryLock($this->lockDir);

        $this->assertTrue($lock->acquireExclusive());
        $lock->release();
        $this->assertFileExists($this->lockDir . '/pettycash-reset.lock');
    }

    public function testFailClosedWhenLockDirectoryUnavailable(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('locking filesystem unavailable');

        $lock = new SharedAdvisoryLock('/nonexistent/path/that/does/not/exist');
        $lock->acquireExclusive();
    }
}
