<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\TestDoubles;

use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\SheetListFilter;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use RuntimeException;

/**
 * An expense sheet repository that delegates to the real repository and then throws on save.
 *
 * Used for T013 post-sheet-completion rollback testing: the failure occurs AFTER
 * `recalculateSheet()` changes the sheet status in memory and calls `sheetRepository->save()`,
 * proving that even sheet completion is rolled back by the outer transaction manager.
 */
final class FailingExpenseSheetRepository implements ExpenseSheetRepository
{
    public bool $failOnSave = false;

    /** @var list<int> Sheet IDs whose save was attempted before failing. */
    public array $attempted = [];

    public function __construct(private readonly ExpenseSheetRepository $inner) {}

    public function findById(int $id): ?ExpenseSheet
    {
        return $this->inner->findById($id);
    }

    public function findByPublicId(string $publicId): ?ExpenseSheet
    {
        return $this->inner->findByPublicId($publicId);
    }

    /** @return array<string, ExpenseSheet> keyed by sheet public UUID */
    public function findByPublicIds(array $publicIds): array
    {
        return $this->inner->findByPublicIds($publicIds);
    }

    /** @return list<ExpenseSheet> */
    public function findByOwnerUid(string $ownerUid, ?SheetListFilter $filter = null, int $offset = 0, int $limit = 100): array
    {
        return $this->inner->findByOwnerUid($ownerUid, $filter, $offset, $limit);
    }

    public function countByOwnerUid(string $ownerUid, ?SheetListFilter $filter = null): int
    {
        return $this->inner->countByOwnerUid($ownerUid, $filter);
    }

    public function findByStatus(SheetStatus $status, int $offset = 0, int $limit = 100): array
    {
        return $this->inner->findByStatus($status, $offset, $limit);
    }

    public function countByStatus(SheetStatus $status): int
    {
        return $this->inner->countByStatus($status);
    }

    public function findByPublicIdCompleted(string $publicId): ?ExpenseSheet
    {
        return $this->inner->findByPublicIdCompleted($publicId);
    }

    public function countAll(): int
    {
        return $this->inner->countAll();
    }

    public function save(ExpenseSheet $sheet): void
    {
        // Persist to the real repository FIRST, so the sheet completion reaches MariaDB.
        $this->inner->save($sheet);
        $this->attempted[] = $sheet->id;

        // Then throw, forcing the outer transaction manager to roll back.
        if ($this->failOnSave) {
            throw new RuntimeException('Injected sheet completion write failure after persistence');
        }
    }

    public function delete(ExpenseSheet $sheet): void
    {
        $this->inner->delete($sheet);
    }
}
