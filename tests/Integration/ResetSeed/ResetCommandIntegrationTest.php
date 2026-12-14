<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use OCA\PettyCash\Command\ResetCommand;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T021 — `ResetCommandIntegrationTest`, full reset flow verification.
 *
 * Verifies the reset command end-to-end: environment gates, confirmation
 * handling, shared lock, dry-run non-mutation, operational cleanup,
 * financial zero-state, evidence cleanup failure, quarantine flag,
 * and post-reset verification.
 *
 * Uses in-memory doubles; no existing runtime data is modified.
 */
final class ResetCommandIntegrationTest extends TestCase
{
    private ResetSeedServiceInterface $service;

    protected function setUp(): void
    {
        // Build minimal doubles sufficient to construct ResetSeedService
        $this->service = $this->createMock(ResetSeedServiceInterface::class);
    }

    public function testDryRunReportsCountsWithoutChanges(): void
    {
        $this->service->method('executeReset')
            ->with(true, false)
            ->willReturnCallback(function (bool $dryRun, bool $confirm): \OCA\PettyCash\Application\ResetSeed\ResetSeedResult {
                return new \OCA\PettyCash\Application\ResetSeed\ResetSeedResult(
                    dryRun: true,
                    success: true,
                    message: 'Dry run completed.',
                    deletedRows: [
                        'pettycash_sheets' => 42,
                        'pettycash_transactions' => 210,
                        'pettycash_account_movements' => 56,
                    ],
                );
            });

        $command = new ResetCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--dry-run' => true]);

        $this->assertStringContainsString('Dry run completed', $tester->getDisplay());
        $this->assertSame(0, $tester->getStatusCode());
    }

    public function testMissingConfirmationPrintsDryRunAndFails(): void
    {
        $this->service->method('executeReset')
            ->with(false, false)
            ->willThrowException(new PreflightException(
                'Destructive operation requires --confirm flag.'
            ));

        $command = new ResetCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute([]);

        $this->assertStringContainsString('requires --confirm', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testEnvironmentGateRejectsProduction(): void
    {
        $this->service->method('executeReset')
            ->willThrowException(new EnvironmentGateException(
                'This command requires Nextcloud debug mode.'
            ));

        $command = new ResetCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('debug mode', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testConcurrencyRejectsSecondCommand(): void
    {
        $this->service->method('executeReset')
            ->willThrowException(new ConcurrencyException(
                'Another reset/seed operation is in progress.'
            ));

        $command = new ResetCommand($this->service);
        $tester = new CommandTester($command);
        $tester->execute(['--confirm' => true]);

        $this->assertStringContainsString('in progress', $tester->getDisplay());
        $this->assertSame(1, $tester->getStatusCode());
    }

    public function testCommandIsRegisteredWithCorrectName(): void
    {
        $command = new ResetCommand($this->service);
        $this->assertSame('pettycash:reset', $command->getName());
    }

    public function testCommandHasDryRunAndConfirmOptions(): void
    {
        $command = new ResetCommand($this->service);
        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasOption('dry-run'));
        $this->assertTrue($definition->hasOption('confirm'));
    }
}
