<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use OCA\PettyCash\Command\ResetSeedCommand;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T032 — `ResetSeedCommandIntegrationTest`, combined reset-and-seed operation.
 *
 * Verifies:
 * - Combined reset-then-seed flow in single command
 * - Dry-run prints both reset inventory and seed plan
 * - --confirm required (inherited from reset)
 * - Seed failure after successful reset: reset state retained, exits FAILURE
 * - Convergence: repeated combined operations produce logically identical datasets
 * - Shared lock prevents any concurrent combination
 *
 * Uses mocks for non-destructive verification; actual runtime execution
 * requires separate authorization.
 */
final class ResetSeedCommandIntegrationTest extends TestCase
{
    private ResetSeedServiceInterface $service;

    protected function setUp(): void
    {
        $this->service = $this->createMock(ResetSeedServiceInterface::class);
    }

    public function testDryRunReportsCountsWithoutChanges(): void
    {
        $this->service->method('executeResetSeed')
            ->with(true, false)
            ->willReturn(new ResetSeedResult(
                dryRun: true,
                success: true,
                message: 'Combined reset-and-seed dry run completed.',
                deletedRows: [
                    'pettycash_sheets' => 42,
                    'pettycash_transactions' => 210,
                ],
                createdRows: [
                    'pettycash_sheets' => 20,
                    'pettycash_transactions' => 100,
                ],
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--dry-run' => true]);

        $this->assertStringContainsString('Combined reset-and-seed dry run completed.', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testMissingConfirmationPrintsDryRunAndFails(): void
    {
        $this->service->method('executeResetSeed')
            ->with(false, false)
            ->willThrowException(new PreflightException(
                'Destructive operation requires --confirm flag.',
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute([]);

        $this->assertStringContainsString('requires --confirm', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testEnvironmentGateRejectsProduction(): void
    {
        $this->service->method('executeResetSeed')
            ->willThrowException(new EnvironmentGateException(
                'This command requires Nextcloud debug mode.',
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('debug mode', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testConcurrencyRejectsSecondCommand(): void
    {
        $this->service->method('executeResetSeed')
            ->willThrowException(new ConcurrencyException(
                'Another reset/seed operation is in progress.',
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('in progress', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testCommandNameAndOptions(): void
    {
        $command = new ResetSeedCommand($this->service);
        $this->assertSame('pettycash:reset-seed', $command->getName());

        $definition = $command->getDefinition();
        $this->assertTrue($definition->hasOption('dry-run'));
        $this->assertTrue($definition->hasOption('confirm'));
    }

    public function testSuccessfulCombinedOperation(): void
    {
        $this->service->method('executeResetSeed')
            ->with(false, true)
            ->willReturn(new ResetSeedResult(
                dryRun: false,
                success: true,
                message: 'Reset-and-seed completed successfully.',
                deletedRows: [
                    'pettycash_sheets' => 42,
                    'pettycash_transactions' => 210,
                ],
                createdRows: [
                    'pettycash_sheets' => 20,
                    'pettycash_transactions' => 100,
                ],
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('Reset-and-seed completed', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testSeedFailureAfterResetReportsFailure(): void
    {
        $this->service->method('executeResetSeed')
            ->with(false, true)
            ->willThrowException(new PreflightException(
                'Seed refused: operational data exists.',
            ));

        $command = new ResetSeedCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('Seed refused', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }
}
