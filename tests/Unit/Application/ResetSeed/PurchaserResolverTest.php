<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use DateTimeImmutable;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use OCA\PettyCash\Application\ResetSeed\PurchaserResolver;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use PHPUnit\Framework\TestCase;

/**
 * T026 — `PurchaserResolver`, eligible purchaser resolution with authorized cost centers.
 *
 * An eligible purchaser must have:
 * 1. Active PETTYCASH_PURCHASER role assignment valid today (costCenterId must be null)
 * 2. Active IRR account
 * 3. At least one authorized cost center (via separate manager role assignment)
 *
 * Purchasers are sorted deterministically by UID ASC.
 */
final class PurchaserResolverTest extends TestCase
{
    private PurchaserResolver $resolver;
    private InMemoryRoleAssignmentRepository $roles;
    private InMemoryAccountRepository $accounts;
    private InMemoryCurrencyRepository $currencies;
    private InMemoryCostCenterRepository $costCenters;

    protected function setUp(): void
    {
        $this->roles = new InMemoryRoleAssignmentRepository();
        $this->accounts = new InMemoryAccountRepository();
        $this->currencies = new InMemoryCurrencyRepository();
        $this->costCenters = new InMemoryCostCenterRepository();
        $this->resolver = new PurchaserResolver(
            $this->roles,
            $this->accounts,
            $this->currencies,
            $this->costCenters,
        );
    }

    private function createIrrAccount(string $userUid): void
    {
        $irrCurrency = $this->currencies->findActiveByCode('IRR');
        $this->accounts->save(new PettyCashAccount(
            id: 'acc-' . $userUid,
            userUid: $userUid,
            currencyCode: CurrencyCode::fromString('IRR'),
            currency: $irrCurrency,
            balanceMinor: 0,
            active: true,
        ));
    }

    public function testEligiblePurchaserIsResolved(): void
    {
        $today = new DateTimeImmutable('today');

        // Purchaser role assignment (costCenterId must be null for non-manager roles)
        $this->roles->save(RoleAssignment::create(
            userUid: 'alice',
            role: Role::Purchaser,
            costCenterId: null,
            validFrom: $today->modify('-1 month'),
            validTo: $today->modify('+1 month'),
        ));
        // Separate manager role assignment for authorized cost center access
        $this->roles->save(RoleAssignment::create(
            userUid: 'alice',
            role: Role::CostCenterManager,
            costCenterId: 1,
            validFrom: $today->modify('-1 month'),
            validTo: $today->modify('+1 month'),
        ));
        $this->createIrrAccount('alice');
        $this->costCenters->save(new \OCA\PettyCash\Domain\Configuration\CostCenter(
            id: 1,
            publicId: 'cc-1',
            code: 'CC-1',
            name: 'Cost Center 1',
            description: null,
            validFrom: $today->modify('-1 month'),
            validTo: null,
            active: true,
        ));

        $purchasers = $this->resolver->resolve();

        $this->assertCount(1, $purchasers);
        $this->assertSame('alice', $purchasers[0]->userUid);
        $this->assertSame([1], $purchasers[0]->authorizedCostCenterIds);
    }

    public function testIneligiblePurchaserWithoutIRRAccountIsExcluded(): void
    {
        $today = new DateTimeImmutable('today');

        $this->roles->save(RoleAssignment::create(
            userUid: 'bob',
            role: Role::Purchaser,
            costCenterId: null,
            validFrom: $today->modify('-1 month'),
            validTo: $today->modify('+1 month'),
        ));
        // Bob has no IRR account

        $this->expectException(SeedPrerequisiteException::class);
        $this->resolver->resolve();
    }

    public function testIneligiblePurchaserWithoutAuthorizedCostCenterIsExcluded(): void
    {
        $today = new DateTimeImmutable('today');

        $this->roles->save(RoleAssignment::create(
            userUid: 'carol',
            role: Role::Purchaser,
            costCenterId: null,
            validFrom: $today->modify('-1 month'),
            validTo: $today->modify('+1 month'),
        ));
        $this->createIrrAccount('carol');
        // Carol has purchaser role but no manager role assignment = no authorized cost center

        $this->expectException(SeedPrerequisiteException::class);
        $this->resolver->resolve();
    }

    public function testDeterministicSortByUid(): void
    {
        $today = new DateTimeImmutable('today');

        foreach (['zara', 'alice', 'bob'] as $uid) {
            $this->roles->save(RoleAssignment::create(
                userUid: $uid,
                role: Role::Purchaser,
                costCenterId: null,
                validFrom: $today->modify('-1 month'),
                validTo: $today->modify('+1 month'),
            ));
            $this->roles->save(RoleAssignment::create(
                userUid: $uid,
                role: Role::CostCenterManager,
                costCenterId: 1,
                validFrom: $today->modify('-1 month'),
                validTo: $today->modify('+1 month'),
            ));
            $this->createIrrAccount($uid);
        }
        $this->costCenters->save(new \OCA\PettyCash\Domain\Configuration\CostCenter(
            id: 1,
            publicId: 'cc-1',
            code: 'CC-1',
            name: 'Cost Center 1',
            description: null,
            validFrom: $today->modify('-1 month'),
            validTo: null,
            active: true,
        ));

        $purchasers = $this->resolver->resolve();

        $this->assertSame(['alice', 'bob', 'zara'], array_map(fn($p) => $p->userUid, $purchasers));
    }

    public function testNoEligiblePurchasersThrowsException(): void
    {
        $this->expectException(SeedPrerequisiteException::class);
        $this->expectExceptionMessage('No eligible purchasers');
        $this->resolver->resolve();
    }
}
