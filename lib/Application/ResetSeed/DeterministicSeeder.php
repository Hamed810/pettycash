<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;

final class DeterministicSeeder
{
    private const DESCRIPTIONS = [
        'Office supplies',
        'Travel expense',
        'Meal allowance',
        'Equipment purchase',
        'Service fee',
    ];

    private const BASE_AMOUNT_MINOR = 100000;
    private const AMOUNT_STEP_MINOR = 1000;

    private const BASE_YEAR = 2024;
    private const BASE_MONTH = 3;
    private const BASE_DAY = 1;

    public function __construct(
        private CostCenterRepository $costCenters,
        private ExpenseTypeRepository $expenseTypes,
    ) {
    }

    public function getSheetTitle(int $index): string
    {
        return sprintf('Dev Reset Seed · Sheet %d', $index + 1);
    }

    public function getTransactionDescription(int $globalIndex): string
    {
        return self::DESCRIPTIONS[$globalIndex % count(self::DESCRIPTIONS)];
    }

    public function getTransactionAmount(int $globalIndex): int
    {
        return self::BASE_AMOUNT_MINOR + ($globalIndex * self::AMOUNT_STEP_MINOR);
    }

    public function getTransactionDate(int $globalIndex): string
    {
        $dayOffset = $globalIndex % 30;
        $date = new \DateTimeImmutable(
            sprintf('%04d-%02d-%02d', self::BASE_YEAR, self::BASE_MONTH, self::BASE_DAY)
        );
        $date = $date->modify("+$dayOffset days");

        return $date->format('Y-m-d');
    }

    public function getCostCenterId(array $authorizedCostCenterIds): string
    {
        if ($authorizedCostCenterIds === []) {
            throw new SeedPrerequisiteException('No authorized cost centers for purchaser');
        }

        sort($authorizedCostCenterIds);
        $costCenter = $this->costCenters->findById($authorizedCostCenterIds[0]);
        if ($costCenter === null || !$costCenter->active) {
            throw new SeedPrerequisiteException('Authorized cost center not found or inactive');
        }

        return $costCenter->publicId;
    }

    public function getExpenseTypeIds(): array
    {
        $types = $this->expenseTypes->findAllActive();
        if (count($types) < 1) {
            throw new SeedPrerequisiteException('No active expense types found');
        }

        return array_slice(array_map(fn($t) => $t->publicId, $types), 0, 2);
    }
}
