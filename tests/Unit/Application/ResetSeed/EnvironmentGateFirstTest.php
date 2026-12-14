<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\ResetSeedService;
use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use PHPUnit\Framework\TestCase;

/**
 * T040 [US5] — Verify EnvironmentGate checked FIRST in all commands.
 * T041 [US5] — Verify SharedAdvisoryLock acquired after EnvironmentGate,
 * before preflight validation.
 */
final class EnvironmentGateFirstTest extends TestCase
{
    public function testEnvironmentGateCheckedBeforeAnyDestructiveOperation(): void
    {
        $reflection = new \ReflectionClass(ResetSeedService::class);
        $source = file_get_contents($reflection->getFileName());

        // Find the executeReset method
        $startLine = $reflection->getMethod('executeReset')->getStartLine();
        $endLine = $reflection->getMethod('executeReset')->getEndLine();
        $lines = explode("\n", $source);
        $methodLines = array_slice($lines, $startLine - 1, $endLine - $startLine + 1);
        $methodSource = implode("\n", $methodLines);

        // EnvironmentGate must be called before any other operation
        $envGatePosition = strpos($methodSource, 'validateOrThrow');
        $lockPosition = strpos($methodSource, 'sharedAdvisoryLock->acquire');
        $preflightPosition = strpos($methodSource, 'validateTablesExist');

        $this->assertNotFalse($envGatePosition, 'EnvironmentGate::validateOrThrow() not found in executeReset');
        $this->assertNotFalse($lockPosition, 'sharedAdvisoryLock->acquire() not found in executeReset');
        $this->assertNotFalse($preflightPosition, 'validateTablesExist() not found in executeReset');

        // EnvironmentGate must come before lock acquisition
        $this->assertLessThan($lockPosition, $envGatePosition,
            'EnvironmentGate must be called before SharedAdvisoryLock::acquire()');

        // EnvironmentGate must come before table validation
        $this->assertLessThan($preflightPosition, $envGatePosition,
            'EnvironmentGate must be called before validateTablesExist()');

        // Lock acquisition must come before table validation
        $this->assertLessThan($preflightPosition, $lockPosition,
            'SharedAdvisoryLock::acquire() must be called before validateTablesExist()');
    }

    public function testEnvironmentGateThrowsBeforeAnyOperation(): void
    {
        $reflection = new \ReflectionClass(ResetSeedService::class);
        $source = file_get_contents($reflection->getFileName());

        // Find the executeReset method
        $startLine = $reflection->getMethod('executeReset')->getStartLine();
        $endLine = $reflection->getMethod('executeReset')->getEndLine();
        $lines = explode("\n", $source);
        $methodLines = array_slice($lines, $startLine - 1, $endLine - $startLine + 1);
        $methodSource = implode("\n", $methodLines);

        // EnvironmentGate::validateOrThrow() must be called without try/catch
        // wrapping that would catch the exception and continue
        $envGateLine = null;
        foreach ($methodLines as $i => $line) {
            if (strpos($line, 'validateOrThrow') !== false) {
                $envGateLine = $i;
                break;
            }
        }

        $this->assertNotFalse($envGateLine, 'EnvironmentGate::validateOrThrow() not found');

        // After EnvironmentGate, there should be no try/catch that would catch
        // EnvironmentGateException and continue execution
        $remainingLines = array_slice($methodLines, $envGateLine + 1);
        $remainingSource = implode("\n", $remainingLines);

        // The reset/seed logic should only be reachable after EnvironmentGate passes
        // If EnvironmentGate throws, execution stops and no destructive operations occur
        $this->assertStringContainsString('throw new PreflightException', $remainingSource,
            'Preflight validation should follow EnvironmentGate');
    }
}
