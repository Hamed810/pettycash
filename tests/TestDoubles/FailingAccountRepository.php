<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use RuntimeException;

/**
 * An account repository that fails on save when armed.
 *
 * Used for T013 post-financial-write rollback testing: the movement is persisted
 * first, then the account balance save fails, and the outer transaction rolls back
 * both writes.
 */
final class FailingAccountRepository implements AccountRepository
{
    public bool $failOnSave = false;

    /** @var list<string> Commands whose balance save was attempted before failing. */
    public array $attempted = [];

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
        if ($this->failOnSave) {
            throw new RuntimeException('Injected account balance write failure');
        }
        $this->attempted[] = $account->id;
        $this->inner->save($account);
    }
}
