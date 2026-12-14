<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use DateTimeImmutable;
use OCA\PettyCash\Application\ResetSeed\DeterministicSeeder;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\CostCenter;
use OCA\PettyCash\Domain\Configuration\ExpenseType;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use PHPUnit\Framework\TestCase;

/**
 * T027 — `DeterministicSeeder`, deterministic seed input generation.
 *
 * Verifies:
 * - Sheet titles follow "Dev Reset Seed · Sheet N" pattern
 * - Descriptions cycle through 5 fixed values
 * - Amounts increment deterministically (100000 + index * 1000)
 * - Jalali dates are generated via morilog/jalali
 * - Cost center is selected from purchaser's authorized cost centers
 * - Expense types are the first 2 active types
 */
final class DeterministicSeederTest extends TestCase
{
    private DeterministicSeeder $seeder;
    private InMemoryCostCenterRepository $costCenters;
    private InMemoryExpenseTypeRepository $expenseTypes;

    protected function setUp(): void
    {
        $this->costCenters = new InMemoryCostCenterRepository();
        $this->expenseTypes = new InMemoryExpenseTypeRepository();
        $this->seeder = new DeterministicSeeder($this->costCenters, $this->expenseTypes);

        $today = new DateTimeImmutable('today');

        $this->costCenters->save(new CostCenter(
            id: 1,
            publicId: 'cc-1',
            code: 'CC-1',
            name: 'Cost Center 1',
            description: null,
            validFrom: $today->modify('-1 month'),
            validTo: null,
            active: true,
        ));
        $this->costCenters->save(new CostCenter(
            id: 2,
            publicId: 'cc-2',
            code: 'CC-2',
            name: 'Cost Center 2',
            description: null,
            validFrom: $today->modify('-1 month'),
            validTo: null,
            active: true,
        ));

        $this->expenseTypes->save(new ExpenseType(
            id: 1,
            publicId: 'et-1',
            title: 'Office supplies',
            description: null,
            evidenceRequired: true,
            active: true,
        ));
        $this->expenseTypes->save(new ExpenseType(
            id: 2,
            publicId: 'et-2',
            title: 'Travel expense',
            description: null,
            evidenceRequired: false,
            active: true,
        ));
        $this->expenseTypes->save(new ExpenseType(
            id: 3,
            publicId: 'et-3',
            title: 'Meal allowance',
            description: null,
            evidenceRequired: true,
            active: true,
        ));
    }

    public function testSheetTitles(): void
    {
        $this->assertSame('Dev Reset Seed · Sheet 1', $this->seeder->getSheetTitle(0));
        $this->assertSame('Dev Reset Seed · Sheet 10', $this->seeder->getSheetTitle(9));
        $this->assertSame('Dev Reset Seed · Sheet 20', $this->seeder->getSheetTitle(19));
    }

    public function testDescriptionsCycle(): void
    {
        $descriptions = [
            'Office supplies', 'Travel expense', 'Meal allowance',
            'Equipment purchase', 'Service fee',
        ];
        for ($i = 0; $i < 15; $i++) {
            $this->assertSame($descriptions[$i % 5], $this->seeder->getTransactionDescription($i));
        }
    }

    public function testAmountsIncrementDeterministically(): void
    {
        $this->assertSame(100000, $this->seeder->getTransactionAmount(0));
        $this->assertSame(101000, $this->seeder->getTransactionAmount(1));
        $this->assertSame(102000, $this->seeder->getTransactionAmount(2));
        $this->assertSame(104000, $this->seeder->getTransactionAmount(4));
    }

    public function testJalaliDates(): void
    {
        // Base date: 2024-03-01, offset by globalIndex % 30 days
        $date0 = $this->seeder->getTransactionDate(0);
        $this->assertSame('2024-03-01', $date0);

        $date29 = $this->seeder->getTransactionDate(29);
        $this->assertSame('2024-03-30', $date29);
    }

    public function testCostCenterFromAuthorizedCenters(): void
    {
        $this->costCenters->save(new CostCenter(
            id: 3,
            publicId: 'cc-3',
            code: 'CC-3',
            name: 'Cost Center 3',
            description: null,
            validFrom: new DateTimeImmutable('today')->modify('-1 month'),
            validTo: null,
            active: true,
        ));

        $ccId = $this->seeder->getCostCenterId([3, 1, 2]);
        // Should pick the lowest ID first (sorted)
        $this->assertSame('cc-1', $ccId);
    }

    public function testExpenseTypesFirstTwoActive(): void
    {
        $typeIds = $this->seeder->getExpenseTypeIds();
        $this->assertSame(['et-1', 'et-2'], $typeIds);
    }

    public function testNoAuthorizedCostCenterThrows(): void
    {
        $this->expectException(\OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException::class);
        $this->seeder->getCostCenterId([]);
    }
}
