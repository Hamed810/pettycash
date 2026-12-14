<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use PHPUnit\Framework\TestCase;

/**
 * T060 — Cross-process reader-writer flock() verification.
 *
 * Verifies the stable lock file `pettycash-reset.lock` across actual
 * child processes (CLI processes sharing the same Nextcloud data
 * directory / locking filesystem):
 *
 * - shared/shared compatibility
 * - shared/exclusive mutual exclusion in both directions
 * - exclusive/exclusive mutual exclusion
 * - safe nested acquisition and release
 * - lock release after unexpected process termination (SIGKILL-like)
 * - fail-closed behaviour when the locking filesystem cannot be established
 *
 * Each process opens its own file descriptor via `fopen(..., 'c+')`, so
 * locks are genuinely independent across processes (inherited descriptors
 * from `pcntl_fork()` are not used for new acquisitions).
 */
final class SharedAdvisoryLockCrossProcessTest extends TestCase
{
    private string $lockDir;
    private string $resultFile;
    private string $signalFile;

    protected function setUp(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl_fork is not available');
        }

        $this->lockDir = sys_get_temp_dir() . '/pettycash-crossproc-test-' . uniqid('', true);
        @mkdir($this->lockDir, 0777, true);
        $this->resultFile = $this->lockDir . '/result.txt';
        $this->signalFile = $this->lockDir . '/signal.txt';
        @unlink($this->resultFile);
        @unlink($this->signalFile);
    }

    protected function tearDown(): void
    {
        foreach ([$this->resultFile, $this->signalFile] as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        $lockFile = $this->lockDir . '/pettycash-reset.lock';
        if (file_exists($lockFile)) {
            @unlink($lockFile);
        }
        @rmdir($this->lockDir);
    }

    private function runChild(callable $childWork): void
    {
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new \RuntimeException('pcntl_fork() failed');
        }

        if ($pid === 0) {
            try {
                $childWork();
            } catch (\Throwable $e) {
                @file_put_contents($this->resultFile, 'child-error:' . $e->getMessage());
            }
            exit(0);
        }

        pcntl_waitpid($pid, $status);
        if (!pcntl_wifexited($status) && !pcntl_wifsignaled($status)) {
            $this->fail('Child process did not terminate cleanly');
        }
    }

    private function runChildKilled(callable $childWork): void
    {
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new \RuntimeException('pcntl_fork() failed');
        }

        if ($pid === 0) {
            try {
                $childWork();
            } catch (\Throwable $e) {
                @file_put_contents($this->resultFile, 'child-error:' . $e->getMessage());
            }
            // SIGKILL simulates unexpected process termination: no shutdown,
            // no destructors, the OS releases the flock via fd close.
            posix_kill(getmypid(), \SIGKILL);
        }

        pcntl_waitpid($pid, $status);
        if (!pcntl_wifsignaled($status)) {
            $this->fail('Child process was not killed by a signal');
        }
    }

    private function readResult(): ?string
    {
        if (!file_exists($this->resultFile)) {
            return null;
        }
        $content = (string) @file_get_contents($this->resultFile);
        @unlink($this->resultFile);

        return $content === '' ? null : $content;
    }

    private function waitForSignal(float $timeoutSeconds = 5.0): bool
    {
        $deadline = microtime(true) + $timeoutSeconds;
        while (microtime(true) < $deadline) {
            if (file_exists($this->signalFile)) {
                @unlink($this->signalFile);

                return true;
            }
            usleep(20000);
        }

        return false;
    }

    public function testSharedAndSharedAreCompatibleAcrossProcesses(): void
    {
        $lockDir = $this->lockDir;
        $resultFile = $this->resultFile;

        $parent = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($parent->acquireShared());

        $this->runChild(function () use ($lockDir, $resultFile): void {
            $child = new SharedAdvisoryLock($lockDir);
            $acquired = $child->acquireShared();
            @file_put_contents($resultFile, $acquired ? 'shared-acquired' : 'shared-blocked');
            $child->release();
            exit(0);
        });

        $this->assertSame('shared-acquired', $this->readResult());
        $parent->release();
    }

    public function testExclusiveBlocksSharedAcrossProcesses(): void
    {
        $lockDir = $this->lockDir;
        $resultFile = $this->resultFile;

        $parent = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($parent->acquireExclusive());

        $this->runChild(function () use ($lockDir, $resultFile): void {
            $child = new SharedAdvisoryLock($lockDir);
            $acquired = $child->acquireShared();
            @file_put_contents($resultFile, $acquired ? 'shared-acquired' : 'shared-blocked');
            exit(0);
        });

        $this->assertSame('shared-blocked', $this->readResult());
        $parent->release();
    }

    public function testSharedBlocksExclusiveAcrossProcesses(): void
    {
        $lockDir = $this->lockDir;
        $resultFile = $this->resultFile;

        $parent = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($parent->acquireShared());

        $this->runChild(function () use ($lockDir, $resultFile): void {
            $child = new SharedAdvisoryLock($lockDir);
            $acquired = $child->acquireExclusive();
            @file_put_contents($resultFile, $acquired ? 'exclusive-acquired' : 'exclusive-blocked');
            exit(0);
        });

        $this->assertSame('exclusive-blocked', $this->readResult());
        $parent->release();
    }

    public function testExclusiveBlocksExclusiveAcrossProcesses(): void
    {
        $lockDir = $this->lockDir;
        $resultFile = $this->resultFile;

        $parent = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($parent->acquireExclusive());

        $this->runChild(function () use ($lockDir, $resultFile): void {
            $child = new SharedAdvisoryLock($lockDir);
            $acquired = $child->acquireExclusive();
            @file_put_contents($resultFile, $acquired ? 'exclusive-acquired' : 'exclusive-blocked');
            exit(0);
        });

        $this->assertSame('exclusive-blocked', $this->readResult());
        $parent->release();

        $again = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($again->acquireExclusive());
        $again->release();
    }

    public function testLockReleasedAfterUnexpectedProcessTermination(): void
    {
        $lockDir = $this->lockDir;
        $signalFile = $this->signalFile;

        $this->runChildKilled(function () use ($lockDir, $signalFile): void {
            $child = new SharedAdvisoryLock($lockDir);
            $this->assertTrue($child->acquireExclusive());
            @file_put_contents($signalFile, 'child-acquired');
            // SIGKILL: no release, no destructor — OS must release the flock.
        });

        $this->assertTrue($this->waitForSignal(), 'Child did not acquire the lock');

        $parent = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($parent->acquireExclusive());
        $parent->release();
    }

    public function testNestedAcquisitionAndRelease(): void
    {
        $lockDir = $this->lockDir;

        $lock = new SharedAdvisoryLock($lockDir);

        $this->assertTrue($lock->acquireExclusive());
        $this->assertTrue($lock->isLocked());

        $this->assertTrue($lock->acquireExclusive());
        $this->assertTrue($lock->isLocked());

        $lock->release();
        $this->assertTrue($lock->isLocked());

        $lock->release();
        $this->assertFalse($lock->isLocked());

        $again = new SharedAdvisoryLock($lockDir);
        $this->assertTrue($again->acquireExclusive());
        $again->release();
    }

    public function testFailClosedWhenLockingFilesystemUnavailable(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('locking filesystem unavailable');

        $lock = new SharedAdvisoryLock('/nonexistent/path/that/does/not/exist');
        $lock->acquireExclusive();
    }
}
