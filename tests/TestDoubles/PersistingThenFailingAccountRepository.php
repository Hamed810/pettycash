<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use RuntimeException;

/**
 * An account repository that delegates to the real repository and then throws.
 *
 * Used for T013 post-financial-write rollback testing where the failure must occur
 * AFTER the account balance write has reached the database, proving that the outer
 * transaction manager rolls back even a committed balance change.
 *
 * Unlike FailingAccountRepository (which throws before delegating), this adapter
 * proves that rollback restores balance even after DbAccountRepository::save() has
 * executed against MariaDB.
 */
final class PersistingThenFailingAccountRepository implements AccountRepository
{
    public bool $failOnSave = false;

    /** @var list<string> Commands whose balance save was persisted before failing. */
    public array $persisted = [];

    public function __construct(private readonly AccountRepository $inner) {}

    public function findById(int $id): ?PettyCashAccount
    {
        return $this->inner->findById($id);
    }

    public function findByPublicId(string $publicId): ?PettyCashAccount
    {
        return $this->inner->findByPublicId($publicId);
    }

    /** @return list<PettyCashAccount> */
    public function findActiveByUserUid(string $userUid): array
    {
        return $this->inner->findActiveByUserUid($userUid);
    }

    /** @return list<PettyCashAccount> */
    public function findActiveByUserAndCurrency(string $userUid, CurrencyCode $currency): array
    {
        return $this->inner->findActiveByUserAndCurrency($userUid, $currency);
    }

    /** @return list<PettyCashAccount> */
    public function findAllByUserUid(string $userUid): array
    {
        return $this->inner->findAllByUserUid($userUid);
    }

    public function countAll(): int
    {
        return $this->inner->countAll();
    }

    public function countByCurrencyId(int $currencyId): int
    {
        return $this->inner->countByCurrencyId($currencyId);
    }

    /** @return list<string> */
    public function findBalanceMismatches(): array
    {
        return $this->inner->findBalanceMismatches();
    }

    public function save(PettyCashAccount $account): void
    {
        // Persist to the real repository FIRST, so the balance write reaches MariaDB.
        $this->inner->save($account);
        $this->persisted[] = $account->id;

        // Then throw, forcing the outer transaction manager to roll back.
        if ($this->failOnSave) {
            throw new RuntimeException('Injected account balance write failure after persistence');
        }
    }
}
