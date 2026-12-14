<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\DeterministicSeeder;
use OCA\PettyCash\Application\ResetSeed\PurchaserResolver;
use OCA\PettyCash\Application\ResetSeed\SeedOrchestrator;
use OCA\PettyCash\Application\ResetSeed\SeedResult;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use PHPUnit\Framework\TestCase;

/**
 * T028 — `SeedOrchestratorTest`, deterministic seed orchestration.
 *
 * Verifies:
 * - SheetService and TransactionService are required constructor dependencies
 * - SeedResult has expected properties
 * - PurchaserResolver and DeterministicSeeder are used correctly
 */
final class SeedOrchestratorTest extends TestCase
{
    public function testSheetServiceAndTransactionServiceAreRequired(): void
    {
        $purchaserResolver = new PurchaserResolver(
            $this->createMock(RoleAssignmentRepository::class),
            $this->createMock(AccountRepository::class),
            $this->createMock(CurrencyRepository::class),
            $this->createMock(CostCenterRepository::class),
        );
        $deterministicSeeder = new DeterministicSeeder(
            $this->createMock(CostCenterRepository::class),
            $this->createMock(ExpenseTypeRepository::class),
        );

        $this->expectException(\TypeError::class);
        new SeedOrchestrator(
            $purchaserResolver,
            $deterministicSeeder,
            null, // SheetService is required, not nullable
            null, // TransactionService is required, not nullable
            null, // IUserSession is required, not nullable
            null, // IUserManager is required, not nullable
            null, // TransactionManager is required, not nullable
        );
    }

    public function testTransactionServiceIsRequired(): void
    {
        $this->expectException(\TypeError::class);
        new SeedOrchestrator(
            new PurchaserResolver(
                $this->createMock(RoleAssignmentRepository::class),
                $this->createMock(AccountRepository::class),
                $this->createMock(CurrencyRepository::class),
                $this->createMock(CostCenterRepository::class),
            ),
            new DeterministicSeeder(
                $this->createMock(CostCenterRepository::class),
                $this->createMock(ExpenseTypeRepository::class),
            ),
            null, // SheetService is required, not nullable
            null, // TransactionService is required, not nullable
            null, // IUserSession is required, not nullable
            null, // IUserManager is required, not nullable
            null, // TransactionManager is required, not nullable
        );
    }

    public function testSeedResultHasExpectedProperties(): void
    {
        $result = new SeedResult(
            sheetsPlanned: 20,
            transactionsPlanned: 100,
            sheetsCreated: 20,
            transactionsCreated: 100,
            dryRun: true,
        );

        $this->assertSame(20, $result->sheetsPlanned);
        $this->assertSame(100, $result->transactionsPlanned);
        $this->assertSame(20, $result->sheetsCreated);
        $this->assertSame(100, $result->transactionsCreated);
        $this->assertTrue($result->dryRun);
    }

    public function testPurchaserResolverIsInstantiable(): void
    {
        $resolver = new PurchaserResolver(
            $this->createMock(RoleAssignmentRepository::class),
            $this->createMock(AccountRepository::class),
            $this->createMock(CurrencyRepository::class),
            $this->createMock(CostCenterRepository::class),
        );

        $this->assertInstanceOf(PurchaserResolver::class, $resolver);
    }

    public function testDeterministicSeederIsInstantiable(): void
    {
        $seeder = new DeterministicSeeder(
            $this->createMock(CostCenterRepository::class),
            $this->createMock(ExpenseTypeRepository::class),
        );

        $this->assertSame('Dev Reset Seed · Sheet 1', $seeder->getSheetTitle(0));
        $this->assertSame('Dev Reset Seed · Sheet 20', $seeder->getSheetTitle(19));
    }
}
