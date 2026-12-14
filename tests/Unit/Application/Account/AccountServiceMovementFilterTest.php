<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\Account;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Application\Account\AccountPayloadFormatter;
use OCA\PettyCash\Application\Account\AccountService;
use OCA\PettyCash\Application\Account\MovementFilters;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Port\AdministratorCheck;
use OCA\PettyCash\Application\Port\AuditWriter;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use PHPUnit\Framework\TestCase;

/**
 * T027/T028: `AccountService::listMovements()` applies server-side movement filters and enforces
 * account ownership, without a database.
 */
final class AccountServiceMovementFilterTest extends TestCase
{
    private AccountRepository $accounts;
    private AccountMovementRepository $movements;
    private CurrencyRepository $currencies;
    private AccountService $service;
    private string $userUid = 'svc-filter-user';
    private string $accountPublicId;
    private string $lockDir;
    private SharedAdvisoryLock $sharedAdvisoryLock;

    protected function setUp(): void
    {
        $this->accounts = new InMemoryAccountRepository();
        $this->movements = new InMemoryAccountMovementRepository();
        $this->currencies = new InMemoryCurrencyRepository();
        $roleAssignments = new InMemoryRoleAssignmentRepository();
        $administrators = new InMemoryAdministratorCheck();
        $currentUser = new InMemoryCurrentUser($this->userUid);
        $auditWriter = new InMemoryAuditWriter();
        $this->lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
        @mkdir($this->lockDir, 0777, true);
        $this->sharedAdvisoryLock = new SharedAdvisoryLock($this->lockDir);
        $idempotency = new IdempotencyService(new InMemoryCommandResultRepository());

        $currency = Currency::create('TST', 'Test Currency', 2);
        $this->currencies->save($currency);

        $account = new PettyCashAccount(
            'acc-public',
            $this->userUid,
            CurrencyCode::fromString('TST'),
            $currency,
            100000,
            true,
            0,
            null,
            null,
            null,
            null,
            1
        );
        $this->accountPublicId = $account->id;
        $this->accounts->save($account);
        $this->movements->mapAccount(1, $account->id);

        $now = new DateTimeImmutable('2026-02-10 12:00:00', new DateTimeZone('UTC'));
        $this->seed($now->modify('-4 days'), MovementType::Charge, 'Office recharge', 'm-1');
        $this->seed($now->modify('-3 days'), MovementType::Charge, 'Groceries', 'm-2');
        $this->seed($now->modify('-2 days'), MovementType::Consumption, 'Coffee', 'm-3');
        $this->seed($now->modify('-1 day'), MovementType::Consumption, 'Lunch', 'm-4');

        $this->service = new AccountService(
            $this->accounts,
            $this->movements,
            $this->currencies,
            $roleAssignments,
            $administrators,
            $idempotency,
            $currentUser,
            new AccountPayloadFormatter(),
            $auditWriter,
            $this->sharedAdvisoryLock
        );
    }

    private function seed(
        DateTimeImmutable $occurredAt,
        MovementType $type,
        string $description,
        string $id
    ): void {
        $account = $this->accounts->findByPublicId($this->accountPublicId);
        $this->assertNotNull($account, 'seeded account must be findable');
        $movement = new AccountMovement(
            $id,
            $type,
            Money::of(10000, CurrencyCode::fromString('TST')),
            Money::of(10000, CurrencyCode::fromString('TST')),
            $description,
            'cmd-' . $id,
            'rev-' . $id,
            $occurredAt,
            null,
            null,
            $this->accountPublicId,
            'dec-' . $id
        );
        $this->movements->save($movement);
    }

    public function testUnfilteredRequestReturnsWholePopulation(): void
    {
        $page = $this->service->listMovements($this->userUid, $this->accountPublicId);
        $this->assertSame(4, $page['total']);
        $this->assertCount(4, $page['items']);
        $this->assertSame(1, $page['page']);
        $this->assertSame(25, $page['pageSize']);
    }

    public function testDateFromFilter(): void
    {
        $from = new DateTimeImmutable('2026-02-07 00:00:00', new DateTimeZone('UTC'));
        $page = $this->service->listMovements(
            $this->userUid,
            $this->accountPublicId,
            1,
            25,
            new MovementFilters($from)
        );
        $ids = array_column($page['items'], 'id');
        $this->assertContains('m-2', $ids);
        $this->assertNotContains('m-1', $ids);
        $this->assertSame(3, $page['total']);
    }

    public function testDateToFilter(): void
    {
        $to = new DateTimeImmutable('2026-02-07 23:59:59', new DateTimeZone('UTC'));
        $page = $this->service->listMovements(
            $this->userUid,
            $this->accountPublicId,
            1,
            25,
            new MovementFilters(null, $to)
        );
        $ids = array_column($page['items'], 'id');
        $this->assertContains('m-1', $ids);
        $this->assertContains('m-2', $ids);
        $this->assertNotContains('m-3', $ids);
        $this->assertSame(2, $page['total']);
    }

    public function testTypeFilterCharge(): void
    {
        $page = $this->service->listMovements(
            $this->userUid,
            $this->accountPublicId,
            1,
            25,
            new MovementFilters(null, null, MovementType::Charge)
        );
        $ids = array_column($page['items'], 'id');
        $this->assertSame(['m-2', 'm-1'], $ids);
        $this->assertSame(2, $page['total']);
    }

    public function testSearchFilter(): void
    {
        $page = $this->service->listMovements(
            $this->userUid,
            $this->accountPublicId,
            1,
            25,
            new MovementFilters(null, null, null, 'coffee')
        );
        $ids = array_column($page['items'], 'id');
        $this->assertSame(['m-3'], $ids);
        $this->assertSame(1, $page['total']);
    }

    public function testCombinedFiltersAndPagination(): void
    {
        $from = new DateTimeImmutable('2026-02-06 00:00:00', new DateTimeZone('UTC'));
        $page = $this->service->listMovements(
            $this->userUid,
            $this->accountPublicId,
            1,
            2,
            new MovementFilters($from, null, MovementType::Consumption)
        );
        $ids = array_column($page['items'], 'id');
        $this->assertSame(['m-4', 'm-3'], $ids);
        $this->assertSame(2, $page['total']);
        $this->assertSame(1, $page['page']);
    }

    public function testOtherUsersAccountIsDenied(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Account not found for the authenticated user');
        $this->service->listMovements('another-user', $this->accountPublicId);
    }

    public function testUnknownAccountIsDenied(): void
    {
        $this->expectException(\LogicException::class);
        $this->service->listMovements($this->userUid, 'does-not-exist');
    }

    public function testPageResetToOneIsExpectedByStore(): void
    {
        $page = $this->service->listMovements($this->userUid, $this->accountPublicId, 3, 25);
        $this->assertSame(3, $page['page']);
    }
}
