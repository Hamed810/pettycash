<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;

final class InMemoryAccountMovementRepository implements AccountMovementRepository
{
    /**
     * Movements keyed by their surrogate id, mirroring the real table.
     *
     * The previous version keyed on `(int) $movement->id`, but `AccountMovement::$id` is a
     * public UUID string — `{accountId}-{commandId}`, built by `PettyCashAccount::consume()`
     * — so that cast collapsed **every** movement onto key `0`. Two movements could not
     * coexist: the second silently replaced the first. FR-040's "exactly one consumption per
     * revision" is therefore not assertable against this double at all, because the double
     * can only ever hold one row no matter what the service does.
     *
     * @var array<int, AccountMovement>
     */
    private array $movements = [];

    private int $nextDbId = 1;

    /**
     * Surrogate account key to the account's public UUID.
     *
     * The aggregate carries `accountPublicId` while the port's `findByAccountId` takes the
     * surrogate key, so the double needs the mapping to answer the same question the real
     * adapter answers with a join. Seeded explicitly by the test rather than inferred,
     * because inferring it would mean guessing which account a movement belongs to.
     *
     * @var array<int, string>
     */
    private array $accountIds = [];

    /**
     * Sheet surrogate key to the public UUIDs of revisions belonging to that sheet.
     *
     * Used by `findLegacyConsumptionMovementsForSheetId()` to resolve the
     * `source_revision_id` → revision → transaction → sheet chain in memory.
     *
     * @var array<int, list<string>>
     */
    private array $sheetRevisionMap = [];

    public function findById(int $id): ?AccountMovement
    {
        return $this->movements[$id] ?? null;
    }

    public function findByCommandId(string $commandId): ?AccountMovement
    {
        foreach ($this->movements as $movement) {
            if ($movement->commandId === $commandId) {
                return $movement;
            }
        }
        return null;
    }

    /**
     * Accepts either reference form, because the port declares a surrogate key while the
     * aggregate and `contracts/ocs-api.yaml` (`sourceRevisionId: format: uuid`) both use the
     * public UUID. The old body compared a `?string` against the `int` parameter with `===`,
     * so it could never match and this lookup always answered "not found" — which is
     * indistinguishable from correct behaviour until a test asserts that the consumption a
     * service claims to have written is actually findable.
     */
    public function findBySourceRevisionId(int|string $sourceRevisionId): ?AccountMovement
    {
        $needle = (string) $sourceRevisionId;
        foreach ($this->movements as $movement) {
            if ($movement->sourceRevisionId !== null && $movement->sourceRevisionId === $needle) {
                return $movement;
            }
        }
        return null;
    }

    /**
     * @return list<AccountMovement>
     */
    public function findByAccountId(int $accountId, ?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        $publicId = $this->accountIds[$accountId] ?? null;
        $rows = array_values(array_filter(
            $this->movements,
            static function (AccountMovement $m) use ($publicId, $from, $to): bool {
                if ($publicId === null || $m->accountPublicId !== $publicId) {
                    return false;
                }
                if ($from !== null && $m->occurredAt !== null && $m->occurredAt < $from) {
                    return false;
                }
                if ($to !== null && $m->occurredAt !== null && $m->occurredAt > $to) {
                    return false;
                }
                return true;
            }
        ));
        return $this->sorted($rows);
    }

    /**
     * @return list<AccountMovement>
     */
    public function findByAccountIdPaged(int $accountId, int $offset, int $limit): array
    {
        $publicId = $this->accountIds[$accountId] ?? null;
        if ($publicId === null) {
            return [];
        }

        // The real adapter orders `occurred_at DESC, id DESC`; the double must answer the same
        // question or a ledger page test would be measuring the double's ascending order. The
        // storage key is the surrogate id: `save()` keeps a movement without a `dbId` under
        // `$nextDbId`, so the aggregate itself cannot supply the tie-break key here.
        $rows = [];
        foreach ($this->movements as $dbId => $movement) {
            if ($movement->accountPublicId === $publicId) {
                $rows[] = ['dbId' => (int) $dbId, 'movement' => $movement];
            }
        }
        usort($rows, static function (array $a, array $b): int {
            $byTime = ($b['movement']->occurredAt?->getTimestamp() ?? 0)
                <=> ($a['movement']->occurredAt?->getTimestamp() ?? 0);

            return $byTime !== 0 ? $byTime : ($b['dbId'] <=> $a['dbId']);
        });

        return array_map(
            static fn (array $row): AccountMovement => $row['movement'],
            array_slice($rows, $offset, $limit)
        );
    }

    /**
     * The account's complete movement population, never the loaded page.
     */
    public function countByAccountId(int $accountId): int
    {
        $publicId = $this->accountIds[$accountId] ?? null;
        if ($publicId === null) {
            return 0;
        }

        return count(array_filter(
            $this->movements,
            static fn (AccountMovement $m): bool => $m->accountPublicId === $publicId
        ));
    }

    /** @param array{from?: \DateTimeImmutable, to?: \DateTimeImmutable, type?: MovementType, search?: string|null} $filters */
    public function findByAccountIdPagedFiltered(
        int $accountId,
        int $offset,
        int $limit,
        array $filters
    ): array {
        $publicId = $this->accountIds[$accountId] ?? null;
        $rows = array_values(array_filter(
            $this->movements,
            static function (AccountMovement $m) use ($publicId, $filters): bool {
                if ($publicId === null || $m->accountPublicId !== $publicId) {
                    return false;
                }
                if (isset($filters['from']) && $filters['from'] instanceof \DateTimeImmutable && $m->occurredAt !== null && $m->occurredAt < $filters['from']) {
                    return false;
                }
                if (isset($filters['to']) && $filters['to'] instanceof \DateTimeImmutable && $m->occurredAt !== null && $m->occurredAt > $filters['to']) {
                    return false;
                }
                if (isset($filters['type']) && $filters['type'] instanceof MovementType && $m->type !== $filters['type']) {
                    return false;
                }
                if (isset($filters['search']) && $filters['search'] !== null && trim((string) $filters['search']) !== '') {
                    $needle = strtolower((string) $filters['search']);
                    if (strpos(strtolower((string) ($m->description ?? '')), $needle) === false) {
                        return false;
                    }
                }
                return true;
            }
        ));
        usort($rows, static function (AccountMovement $a, AccountMovement $b): int {
            $byTime = ($b->occurredAt?->getTimestamp() ?? 0) <=> ($a->occurredAt?->getTimestamp() ?? 0);
            return $byTime !== 0 ? $byTime : (strcmp($b->id ?? '', $a->id ?? ''));
        });

        return array_slice($rows, $offset, $limit);
    }

    /** @param array{from?: \DateTimeImmutable, to?: \DateTimeImmutable, type?: MovementType, search?: string|null} $filters */
    public function countByAccountIdFiltered(int $accountId, array $filters): int
    {
        $publicId = $this->accountIds[$accountId] ?? null;
        if ($publicId === null) {
            return 0;
        }

        return count(array_filter(
            $this->movements,
            static function (AccountMovement $m) use ($publicId, $filters): bool {
                if ($m->accountPublicId !== $publicId) {
                    return false;
                }
                if (isset($filters['from']) && $filters['from'] instanceof \DateTimeImmutable && $m->occurredAt !== null && $m->occurredAt < $filters['from']) {
                    return false;
                }
                if (isset($filters['to']) && $filters['to'] instanceof \DateTimeImmutable && $m->occurredAt !== null && $m->occurredAt > $filters['to']) {
                    return false;
                }
                if (isset($filters['type']) && $filters['type'] instanceof MovementType && $m->type !== $filters['type']) {
                    return false;
                }
                if (isset($filters['search']) && $filters['search'] !== null && trim((string) $filters['search']) !== '') {
                    $needle = strtolower((string) $filters['search']);
                    if (strpos(strtolower((string) ($m->description ?? '')), $needle) === false) {
                        return false;
                    }
                }
                return true;
            }
        ));
    }

    public function findAggregateMovementBySheetPublicId(string $sheetPublicId): ?AccountMovement
    {
        foreach ($this->movements as $movement) {
            if ($movement->type === MovementType::Consumption
                && $movement->sheetPublicId !== null
                && $movement->sheetPublicId === $sheetPublicId) {
                return $movement;
            }
        }
        return null;
    }

    /** @return list<AccountMovement> */
    public function findAggregateMovements(): array
    {
        return array_values(array_filter(
            $this->movements,
            static function (AccountMovement $m): bool {
                return $m->type === MovementType::Consumption && $m->sheetPublicId !== null;
            }
        ));
    }

    /** @return list<string> */
    public function findAggregateMovementIds(): array
    {
        $ids = [];
        foreach ($this->movements as $movement) {
            if ($movement->type === MovementType::Consumption
                && $movement->sheetPublicId !== null
                && $movement->id !== null) {
                $ids[$movement->id] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);
        return $ids;
    }

    /**
     * Legacy per-transaction consumption movements belonging to this sheet's transactions.
     *
     * Resolves through the revision map seeded by `mapSheetRevisions()`.
     *
     * @param int $sheetDbId surrogate `pettycash_sheets.id`
     * @return list<AccountMovement>
     */
    public function findLegacyConsumptionMovementsForSheetId(int $sheetDbId): array
    {
        $revisionIds = $this->sheetRevisionMap[$sheetDbId] ?? [];
        if ($revisionIds === []) {
            return [];
        }
        return array_values(array_filter(
            $this->movements,
            static function (AccountMovement $m) use ($revisionIds): bool {
                if ($m->type !== MovementType::Consumption) {
                    return false;
                }
                if ($m->sheetPublicId !== null) {
                    return false;
                }
                if ($m->sourceRevisionId === null) {
                    return false;
                }
                return in_array($m->sourceRevisionId, $revisionIds, true);
            }
        ));
    }

    /**
     * Seed revision public IDs for a sheet so legacy-movement lookups can resolve the
     * revision → transaction → sheet chain in memory.
     */
    public function mapSheetRevisions(int $sheetDbId, array $revisionPublicIds): void
    {
        $this->sheetRevisionMap[$sheetDbId] = array_values(array_unique($revisionPublicIds));
    }

    public function save(AccountMovement $movement): void
    {
        // The real adapter is idempotent per command id, because replaying a command must
        // not append a second row to the ledger. A double that appended unconditionally
        // would make a replay test measure the double instead of the service.
        if ($this->findByCommandId($movement->commandId) !== null) {
            return;
        }

        if ($movement->dbId !== null) {
            $this->movements[$movement->dbId] = $movement;
            return;
        }

        $this->movements[$this->nextDbId] = $movement;
        $this->nextDbId++;
    }

    /** Bind a surrogate account key to the public UUID movements will carry. */
    public function mapAccount(int $accountDbId, string $accountPublicId): void
    {
        $this->accountIds[$accountDbId] = $accountPublicId;
    }

    /** @return list<AccountMovement> */
    public function all(): array
    {
        return $this->sorted(array_values($this->movements));
    }

    /** @return list<AccountMovement> */
    public function allOfType(MovementType $type): array
    {
        return array_values(array_filter($this->all(), static fn (AccountMovement $m): bool => $m->type === $type));
    }

    public function count(): int
    {
        return count($this->movements);
    }

    /** Test isolation: the double is a container singleton shared across a test process. */
    public function clear(): void
    {
        $this->movements = [];
        $this->accountIds = [];
        $this->sheetRevisionMap = [];
        $this->nextDbId = 1;
    }

    /**
     * @param list<AccountMovement> $rows
     * @return list<AccountMovement>
     */
    private function sorted(array $rows): array
    {
        usort($rows, static fn (AccountMovement $a, AccountMovement $b): int
            => ($a->occurredAt?->getTimestamp() ?? 0) <=> ($b->occurredAt?->getTimestamp() ?? 0));

        return $rows;
    }
}
