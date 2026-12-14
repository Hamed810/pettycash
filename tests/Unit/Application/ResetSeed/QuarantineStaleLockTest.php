<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\QuarantineManager;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigReader;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigWriter;
use PHPUnit\Framework\TestCase;

/**
 * T054 — Stale quarantine flag detection.
 *
 * Stale flag detection: a flag older than threshold with no active lock
 * holder may be cleared for observability hygiene. Elapsed time alone does
 * NOT permit removal while an operation is active (lock held).
 */
final class QuarantineStaleLockTest extends TestCase
{
    private string $lockDir;

    protected function setUp(): void
    {
        $this->lockDir = sys_get_temp_dir() . '/pettycash-stale-test-' . uniqid('', true);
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

    private function createQuarantineManager(): QuarantineManager
    {
        $lock = new SharedAdvisoryLock($this->lockDir);
        $configReader = new InMemoryConfigReader([
            'debug' => true,
            'pettycash.reset.in_progress' => '2026-01-01T00:00:00+00:00',
        ]);
        $configWriter = new InMemoryConfigWriter($configReader);

        return new QuarantineManager($lock, $configReader, $configWriter);
    }

    public function testStaleQuarantineIsClearedWhenNoActiveLock(): void
    {
        $quarantineManager = $this->createQuarantineManager();
        $quarantineManager->clearStaleQuarantineIfNoActiveLock();

        $this->assertFalse($quarantineManager->isQuarantined());
    }

    public function testActiveLockPreventsStaleQuarantineClearance(): void
    {
        $holder = new SharedAdvisoryLock($this->lockDir);
        $this->assertTrue($holder->acquireExclusive());

        $quarantineManager = $this->createQuarantineManager();
        $quarantineManager->clearStaleQuarantineIfNoActiveLock();

        $this->assertTrue($quarantineManager->isQuarantined());
        $holder->release();
    }

    public function testSetAndClearQuarantine(): void
    {
        $quarantineManager = $this->createQuarantineManager();
        $quarantineManager->setQuarantine();
        $this->assertTrue($quarantineManager->isQuarantined());
        $quarantineManager->clearQuarantine();
        $this->assertFalse($quarantineManager->isQuarantined());
    }
}
