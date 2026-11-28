<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Account;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository;
use PHPUnit\Framework\TestCase;

/**
 * T026: filter predicates on the `InMemoryAccountMovementRepository` test double.
 *
 * The double mirrors the real adapter's `findByAccountIdPagedFiltered` /
 * `countByAccountIdFiltered` so service-level filter tests can run without a database. Every
 * predicate here is also exercised against the real SQL in `AccountControllerTest`.
 */
final class AccountMovementRepositoryFilterTest extends TestCase
{
    private InMemoryAccountMovementRepository $repo;

    private static function money(int $minorUnits, string $code = 'IRR'): Money
    {
        return Money::of($minorUnits, CurrencyCode::fromString($code));
    }

    private static function movement(
        string $id,
        MovementType $type,
        string $description,
        string $occurredAt,
        string $accountPublicId = 'acc-a'
    ): AccountMovement {
        return new AccountMovement(
            $id,
            $type,
            self::money(10000),
            self::money(10000),
            $description,
            'cmd-' . $id,
            'rev-' . $id,
            new DateTimeImmutable($occurredAt, new DateTimeZone('UTC')),
            null,
            null,
            $accountPublicId,
            'dec-' . $id
        );
    }

    protected function setUp(): void
    {
        $this->repo = new InMemoryAccountMovementRepository();
        $this->repo->mapAccount(1, 'acc-a');
        $this->repo->mapAccount(2, 'acc-b');

        $this->repo->save(self::movement('m-1', MovementType::Charge, 'Office recharge', '2026-01-06 12:00:00'));
        $this->repo->save(self::movement('m-2', MovementType::Charge, 'Groceries', '2026-01-07 12:00:00'));
        $this->repo->save(self::movement('m-3', MovementType::Consumption, 'Coffee', '2026-01-08 12:00:00'));
        $this->repo->save(self::movement('m-4', MovementType::Consumption, 'Lunch', '2026-01-09 12:00:00'));
    }

    /** @return array{from?: DateTimeImmutable, to?: DateTimeImmutable, type?: MovementType, search?: string|null} */
    private function filters(array $overrides = []): array
    {
        return $overrides;
    }

    public function testNoFiltersReturnsWholePopulation(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters());
        $this->assertCount(4, $page);
        $this->assertSame(4, $this->repo->countByAccountIdFiltered(1, $this->filters()));
    }

    public function testFromFilterIncludesFromDay(): void
    {
        $from = new DateTimeImmutable('2026-01-07 00:00:00', new DateTimeZone('UTC'));
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['from' => $from]));
        $ids = array_column($page, 'id');
        $this->assertContains('m-2', $ids);
        $this->assertNotContains('m-1', $ids);
    }

    public function testToFilterIncludesToDay(): void
    {
        $to = new DateTimeImmutable('2026-01-07 23:59:59', new DateTimeZone('UTC'));
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['to' => $to]));
        $ids = array_column($page, 'id');
        $this->assertContains('m-1', $ids);
        $this->assertContains('m-2', $ids);
        $this->assertNotContains('m-3', $ids);
    }

    public function testFromAfterToYieldsEmpty(): void
    {
        $from = new DateTimeImmutable('2026-01-10 00:00:00', new DateTimeZone('UTC'));
        $to = new DateTimeImmutable('2026-01-05 23:59:59', new DateTimeZone('UTC'));
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['from' => $from, 'to' => $to]));
        $this->assertSame([], $page);
        $this->assertSame(0, $this->repo->countByAccountIdFiltered(1, $this->filters(['from' => $from, 'to' => $to])));
    }

    public function testTypeFilterChargeOnly(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['type' => MovementType::Charge]));
        $ids = array_column($page, 'id');
        // Newest first: m-2 (Jan 7) before m-1 (Jan 6).
        $this->assertSame(['m-2', 'm-1'], $ids);
        $this->assertSame(2, $this->repo->countByAccountIdFiltered(1, $this->filters(['type' => MovementType::Charge])));
    }

    public function testTypeFilterConsumptionOnly(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['type' => MovementType::Consumption]));
        $ids = array_column($page, 'id');
        $this->assertSame(['m-4', 'm-3'], $ids);
        $this->assertSame(2, $this->repo->countByAccountIdFiltered(1, $this->filters(['type' => MovementType::Consumption])));
    }

    public function testSearchMatchesDescriptionCaseInsensitive(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['search' => 'lunch']));
        $ids = array_column($page, 'id');
        $this->assertSame(['m-4'], $ids);
        $this->assertSame(1, $this->repo->countByAccountIdFiltered(1, $this->filters(['search' => 'lunch'])));

        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['search' => 'COFFEE']));
        $this->assertSame(['m-3'], array_column($page, 'id'));
    }

    public function testSearchNoMatchesReturnsEmpty(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $this->filters(['search' => 'zzznothing']));
        $this->assertSame([], $page);
        $this->assertSame(0, $this->repo->countByAccountIdFiltered(1, $this->filters(['search' => 'zzznothing'])));
    }

    public function testCombinedFiltersApplyAllPredicates(): void
    {
        $from = new DateTimeImmutable('2026-01-06 00:00:00', new DateTimeZone('UTC'));
        $page = $this->repo->findByAccountIdPagedFiltered(
            1,
            0,
            25,
            $this->filters(['from' => $from, 'type' => MovementType::Consumption])
        );
        $ids = array_column($page, 'id');
        $this->assertSame(['m-4', 'm-3'], $ids);
    }

    public function testFilteredCountEqualsFilteredPageTotalForFixedDataset(): void
    {
        $to = new DateTimeImmutable('2026-01-08 23:59:59', new DateTimeZone('UTC'));
        $filters = $this->filters(['to' => $to]);
        $page = $this->repo->findByAccountIdPagedFiltered(1, 0, 25, $filters);
        $count = $this->repo->countByAccountIdFiltered(1, $filters);
        $this->assertSame($count, count($page), 'count query and result query describe the same population');
    }

    public function testPaginationAppliesAfterFiltering(): void
    {
        $page1 = $this->repo->findByAccountIdPagedFiltered(1, 0, 2, $this->filters());
        $page2 = $this->repo->findByAccountIdPagedFiltered(1, 2, 2, $this->filters());
        $this->assertCount(2, $page1);
        $this->assertCount(2, $page2);
        $this->assertNotSame($page1[0]->id, $page2[0]->id, 'page two must not repeat page one');
    }

    public function testOtherAccountIsIsolated(): void
    {
        $page = $this->repo->findByAccountIdPagedFiltered(2, 0, 25, $this->filters());
        $this->assertSame([], $page, 'account two has no movements seeded');
        $this->assertSame(0, $this->repo->countByAccountIdFiltered(2, $this->filters()));
    }

    public function testAccountMovementRepositoryIsInstance(): void
    {
        $this->assertInstanceOf(AccountMovementRepository::class, $this->repo);
    }
}
