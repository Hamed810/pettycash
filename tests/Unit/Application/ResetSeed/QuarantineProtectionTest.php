<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\QuarantineManager;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigReader;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigWriter;
use PHPUnit\Framework\TestCase;

/**
 * T054 — Quarantine state is observability-only.
 *
 * `pettycash.reset.in_progress` is set before destructive operations and
 * cleared in the `finally` block for visibility. It does NOT block or
 * permit mutations; atomic isolation is enforced solely by the shared
 * advisory lock. `assertNotQuarantined()` is therefore a no-op.
 */
final class QuarantineProtectionTest extends TestCase
{
    private string $lockDir;

    protected function setUp(): void
    {
        $this->lockDir = sys_get_temp_dir() . '/pettycash-quarantine-test-' . uniqid('', true);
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

    private function quarantineManager(): QuarantineManager
    {
        $lock = new SharedAdvisoryLock($this->lockDir);
        $configReader = new InMemoryConfigReader(['debug' => true]);
        $configWriter = new InMemoryConfigWriter($configReader);

        return new QuarantineManager($lock, $configReader, $configWriter);
    }

    public function testQuarantineFlagIsSetAndCleared(): void
    {
        $qm = $this->quarantineManager();

        $this->assertFalse($qm->isQuarantined());
        $qm->setQuarantine();
        $this->assertTrue($qm->isQuarantined());
        $qm->clearQuarantine();
        $this->assertFalse($qm->isQuarantined());
    }

    public function testAssertNotQuarantinedDoesNotThrowWhenQuarantined(): void
    {
        $qm = $this->quarantineManager();
        $qm->setQuarantine();

        $this->assertTrue($qm->isQuarantined());
        $qm->assertNotQuarantined(); // observability-only: no exception
        $this->addToAssertionCount(1);
    }

    public function testAssertNotQuarantinedDoesNotThrowWhenInactive(): void
    {
        $qm = $this->quarantineManager();

        $qm->assertNotQuarantined(); // no exception
        $this->addToAssertionCount(1);
    }

    public function testAuthorizeInternalDoesNotClearQuarantineFlag(): void
    {
        $qm = $this->quarantineManager();
        $qm->setQuarantine();

        $qm->authorizeInternal(true);
        $qm->assertNotQuarantined(); // no exception (observability-only)
        $qm->authorizeInternal(false);

        $this->assertTrue($qm->isQuarantined()); // flag remains for visibility
    }
}
