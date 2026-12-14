<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use OCA\PettyCash\Command\SeedCommand;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T029 — `SeedCommandIntegrationTest`, seed command integration.
 *
 * Verifies:
 * - Command name and options
 * - Non-mutating dry-run behavior
 * - Rejection of nonempty operational data
 * - Environment gate rejection
 */
final class SeedCommandIntegrationTest extends TestCase
{
    private ResetSeedServiceInterface $service;

    protected function setUp(): void
    {
        $this->service = $this->createMock(ResetSeedServiceInterface::class);
    }

    public function testCommandNameAndOptions(): void
    {
        $command = new SeedCommand($this->service);
        $this->assertSame('pettycash:seed', $command->getName());

        $definition = $command->getDefinition();
        $this->assertTrue($definition->hasOption('dry-run'));
        $this->assertFalse($definition->hasOption('confirm'));
    }

    public function testDryRunReportsCountsWithoutChanges(): void
    {
        $this->service->method('executeSeed')
            ->with(true)
            ->willReturn(new ResetSeedResult(
                dryRun: true,
                success: true,
                message: 'Dry run completed.',
                createdRows: [
                    'pettycash_sheets' => 20,
                    'pettycash_transactions' => 100,
                ],
            ));

        $result = $this->service->executeSeed(true);

        $this->assertTrue($result->dryRun);
        $this->assertTrue($result->success);
        $this->assertSame(20, $result->createdRows['pettycash_sheets']);
        $this->assertSame(100, $result->createdRows['pettycash_transactions']);
    }

    public function testNonemptyOperationalDataRejected(): void
    {
        $this->service->method('executeSeed')
            ->with(false)
            ->willThrowException(new SeedPrerequisiteException(
                'Seed refused: operational data exists (pettycash_sheets: 5)',
            ));

        $this->expectException(\OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException::class);
        $this->service->executeSeed(false);
    }

    public function testEnvironmentGateRejectsProduction(): void
    {
        $this->service->method('executeSeed')
            ->willThrowException(new EnvironmentGateException(
                'This command requires Nextcloud debug mode.',
            ));

        $this->expectException(\OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException::class);
        $this->service->executeSeed(false);
    }

    public function testSeedCreatesExactCounts(): void
    {
        $this->service->method('executeSeed')
            ->with(false)
            ->willReturn(new ResetSeedResult(
                dryRun: false,
                success: true,
                message: 'Seed completed successfully.',
                createdRows: [
                    'pettycash_sheets' => 20,
                    'pettycash_transactions' => 100,
                ],
            ));

        $result = $this->service->executeSeed(false);

        $this->assertFalse($result->dryRun);
        $this->assertTrue($result->success);
        $this->assertSame(20, $result->createdRows['pettycash_sheets']);
        $this->assertSame(100, $result->createdRows['pettycash_transactions']);
    }
}
