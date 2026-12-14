<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use DateTimeImmutable;
use Morilog\Jalali\JalaliCalendar;
use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Transaction\TransactionManager;

/**
 * Resolves eligible purchasers and their authorized reference data.
 *
 * An eligible purchaser must have:
 * 1. Active PETTYCASH_PURCHASER role assignment valid today
 * 2. Active IRR account
 * 3. At least one authorized cost center (via role assignment with cost_center_id valid today)
 */
final class PurchaserResolver
{
    public function __construct(
        private RoleAssignmentRepository $roles,
        private AccountRepository $accounts,
        private CurrencyRepository $currencies,
        private CostCenterRepository $costCenters,
    ) {
    }

    /**
     * @return list<EligiblePurchaser>
     */
    public function resolve(): array
    {
        $irrCurrency = $this->currencies->findActiveByCode('IRR');
        if ($irrCurrency === null) {
            throw new SeedPrerequisiteException('IRR currency not found or inactive');
        }

        $today = new DateTimeImmutable('today');
        $purchasers = [];

        foreach ($this->roles->findAllByRole(Role::Purchaser) as $assignment) {
            if (!$assignment->active || !$assignment->isValidOn($today)) {
                continue;
            }

            $accounts = $this->accounts->findActiveByUserAndCurrency(
                $assignment->userUid,
                CurrencyCode::fromString($irrCurrency->code())
            );
            if (empty($accounts)) {
                continue;
            }
            $account = $accounts[0];

            $authorizedCostCenterIds = $this->getAuthorizedCostCenterIds($assignment->userUid, $today);
            if ($authorizedCostCenterIds === []) {
                continue;
            }

            $purchasers[] = new EligiblePurchaser(
                userUid: $assignment->userUid,
                accountPublicId: $account->id,
                authorizedCostCenterIds: $authorizedCostCenterIds,
            );
        }

        usort($purchasers, fn($a, $b) => strcmp($a->userUid, $b->userUid));

        if ($purchasers === []) {
            throw new SeedPrerequisiteException(
                'No eligible purchasers found (need PETTYCASH_PURCHASER role + active IRR account + authorized cost center)',
            );
        }

        return $purchasers;
    }

    /**
     * @return list<int> Surrogate IDs of cost centers this purchaser is authorized for
     */
    private function getAuthorizedCostCenterIds(string $userUid, DateTimeImmutable $date): array
    {
        $costCenterIds = [];
        foreach ($this->roles->findActiveByUserUid($userUid, $date) as $assignment) {
            if ($assignment->costCenterId !== null) {
                $costCenterIds[] = $assignment->costCenterId;
            }
        }

        return array_unique($costCenterIds);
    }
}

final class EligiblePurchaser
{
    public function __construct(
        public readonly string $userUid,
        public readonly string $accountPublicId,
        /** @param list<int> $authorizedCostCenterIds */
        public readonly array $authorizedCostCenterIds,
    ) {
    }
}
