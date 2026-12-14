<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\EnvironmentGate;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigReader;
use PHPUnit\Framework\TestCase;

/**
 * T017 — `EnvironmentGate`, fail-closed environment authorization.
 *
 * The gate must refuse when Nextcloud `debug` is false, when the
 * `PETTYCASH_DEV_RESET_ALLOWED` environment marker is missing, and must
 * pass when both are present. `--confirm` alone must never bypass it.
 *
 * Uses `InMemoryConfigReader` test double instead of `OCP\IConfig` which
 * is not available in the unit test bootstrap.
 */
final class EnvironmentGateTest extends TestCase
{
    private function gate(bool $debug, ?string $envMarker): EnvironmentGate
    {
        $configStub = new InMemoryConfigReader(['debug' => $debug]);

        if ($envMarker !== null) {
            putenv('PETTYCASH_DEV_RESET_ALLOWED=' . $envMarker);
        } else {
            putenv('PETTYCASH_DEV_RESET_ALLOWED');
        }

        return new EnvironmentGate($configStub);
    }

    public function testPassesWhenDebugAndEnvMarkerAreSet(): void
    {
        $gate = $this->gate(true, '1');

        $gate->validateOrThrow();
        $this->addToAssertionCount(1);
    }

    public function testRejectsWhenDebugIsFalse(): void
    {
        $gate = $this->gate(false, '1');

        $this->expectException(EnvironmentGateException::class);
        $this->expectExceptionMessageMatches('/debug/');
        $gate->validateOrThrow();
    }

    public function testRejectsWhenEnvMarkerIsMissing(): void
    {
        $gate = $this->gate(true, null);

        $this->expectException(EnvironmentGateException::class);
        $this->expectExceptionMessageMatches('/PETTYCASH_DEV_RESET_ALLOWED/');
        $gate->validateOrThrow();
    }

    public function testErrorMessagesAreActionable(): void
    {
        $gate = $this->gate(false, null);

        try {
            $gate->validateOrThrow();
            $this->fail('Expected EnvironmentGateException');
        } catch (EnvironmentGateException $e) {
            $this->assertStringContainsString('config.php', $e->getMessage());
            $this->assertStringContainsString('PETTYCASH_DEV_RESET_ALLOWED', $e->getMessage());
        }
    }
}
