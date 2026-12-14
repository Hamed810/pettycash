<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\Account\AccountAdministrationService;
use OCA\PettyCash\Application\Audit\ConfigurationAuditService;
use OCA\PettyCash\Application\Configuration\CurrencyService;
use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use PHPUnit\Framework\TestCase;

/**
 * T061 / T062 — Shared-lock participation of operational mutation paths.
 *
 * Exercises `SheetService::createSheet()` (a normal mutation path) through a real
 * `SharedAdvisoryLock` to prove the reset/seed mutual-exclusion contract holds at the
 * application-service level, not only at the isolated lock-primitive level.
 *
 * An "external" concurrent actor is simulated by a second `SharedAdvisoryLock` instance
 * on the same lock file (a different process would hold its own file descriptor), which is
 * how `flock()` advisory exclusion actually works across processes.
 *
 * Covered:
 *  - concurrent normal writes proceed together (shared locks are compatible);
 *  - an in-flight normal write blocks exclusive reset acquisition until it completes;
 *  - exclusive ownership refuses new external mutations (ConcurrencyException);
 *  - nested operations do not release protection prematurely (nesting);
 *  - exceptions release ownership (try/finally);
 *  - internal seed execution reuses the already-held exclusive ownership (nesting, no
 *    mutable authorization flag);
 *  - unsupported locking environments fail closed.
 */
final class SharedLockMutationParticipationTest extends TestCase
{
    private string $lockDir;
    private SharedAdvisoryLock $lock;
    private InMemoryExpenseSheetRepository $sheets;
    private InMemoryAccountRepository $accounts;
    private InMemoryCurrentUser $currentUser;
    private InMemoryTransactionManager $txManager;

    protected function setUp(): void
    {
        $this->lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
        @mkdir($this->lockDir, 0777, true);
        $this->lock = new SharedAdvisoryLock($this->lockDir);

        $this->sheets = new InMemoryExpenseSheetRepository();
        $this->accounts = new InMemoryAccountRepository();
        $this->currentUser = new InMemoryCurrentUser('owner-1');
        $this->txManager = new InMemoryTransactionManager();

        $currencyRepo = new InMemoryCurrencyRepository();
        $currencyRepo->save(new Currency('IRR', 'Iranian Rial', 2));
        $audit = new InMemoryAuditWriter();
        $configAudit = new ConfigurationAuditService($audit, $this->txManager);
        $currencyService = new CurrencyService(
            $currencyRepo,
            new InMemoryAdministratorCheck(),
            $configAudit,
            $this->accounts
        );
        $accountAdmin = new AccountAdministrationService($this->accounts, $currencyService, $audit);

        $this->accounts->save(new PettyCashAccount(
            'account-1', 'owner-1', CurrencyCode::fromString('IRR'),
            $currencyRepo->findByCode('IRR'), 0, true
        ));

        $this->sheetService = $this->buildSheetService($this->lock);
    }

    protected function tearDown(): void
    {
        $lockFile = $this->lockDir . '/pettycash-reset.lock';
        if (file_exists($lockFile)) {
            @unlink($lockFile);
        }
        @rmdir($this->lockDir);
    }

    private function buildSheetService(SharedAdvisoryLock $lock): SheetService
    {
        $currencyRepo = new InMemoryCurrencyRepository();
        $currencyRepo->save(new Currency('IRR', 'Iranian Rial', 2));
        $audit = new InMemoryAuditWriter();
        $configAudit = new ConfigurationAuditService($audit, $this->txManager);
        $currencyService = new CurrencyService(
            $currencyRepo,
            new InMemoryAdministratorCheck(),
            $configAudit,
            $this->accounts
        );
        $accountAdmin = new AccountAdministrationService($this->accounts, $currencyService, $audit);

        return new SheetService(
            $this->sheets,
            $this->accounts,
            $this->currentUser,
            $this->txManager,
            $accountAdmin,
            $lock
        );
    }

    /** @return array{sheet: ExpenseSheet} */
    private function createSheet(SheetService $service, string $title = 'Sheet'): array
    {
        $sheet = $service->createSheet($title, 'account-1');
        return ['sheet' => $sheet];
    }

    public function testConcurrentSharedWritesProceedTogether(): void
    {
        // Two normal writes each take a shared lock; shared locks are compatible.
        self::assertTrue($this->lock->acquireShared());
        self::assertTrue($this->lock->acquireShared());
        self::assertTrue($this->lock->isLocked());

        $sheetA = $this->createSheet($this->sheetService, 'sheet-a')['sheet'];
        $sheetB = $this->createSheet($this->sheetService, 'sheet-b')['sheet'];

        $this->lock->release();
        $this->lock->release();
        self::assertFalse($this->lock->isLocked());
        self::assertNotNull($sheetA->id);
        self::assertNotNull($sheetB->id);
        self::assertNotSame($sheetA->id, $sheetB->id);
    }

    public function testInFlightNormalWriteBlocksExclusiveReset(): void
    {
        self::assertTrue($this->lock->acquireShared());
        $this->createSheet($this->sheetService, 'sheet-a');

        // An external actor (second lock instance / file descriptor) cannot take exclusive
        // while this process holds shared.
        $external = new SharedAdvisoryLock($this->lockDir);
        self::assertFalse($external->acquireExclusive());

        $this->lock->release();
        self::assertFalse($this->lock->isLocked());

        // Once the normal write released, the reset acquires exclusive.
        self::assertTrue($this->lock->acquireExclusive());
        $this->lock->release();
    }

    public function testExclusiveOwnershipRefusesNewExternalMutations(): void
    {
        self::assertTrue($this->lock->acquireExclusive());

        // An external mutation (second lock instance) attempting a shared lock is refused.
        $externalService = $this->buildSheetService(new SharedAdvisoryLock($this->lockDir));
        $this->expectException(ConcurrencyException::class);
        $this->createSheet($externalService, 'sheet-a');

        $this->lock->release();
    }

    public function testNestedOperationsDoNotReleaseProtectionPrematurely(): void
    {
        // Reset holds exclusive.
        self::assertTrue($this->lock->acquireExclusive());
        self::assertTrue($this->lock->isLocked());

        // Internal seed calls SheetService::createSheet(), reusing the held exclusive
        // ownership (nesting). The nested write releases internally but must NOT unlock
        // the reset's exclusive.
        $this->createSheet($this->sheetService, 'sheet-seed');
        self::assertTrue($this->lock->isLocked(), 'exclusive must still be held after nested write');

        $this->lock->release();
        self::assertFalse($this->lock->isLocked(), 'only the reset release unlocks');
    }

    public function testExceptionsReleaseOwnership(): void
    {
        // No pre-acquired lock: createSheet acquires and releases internally.
        try {
            $this->sheetService->createSheet('sheet-bad', 'account-missing');
            self::fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException) {
            // expected
        }
        self::assertFalse($this->lock->isLocked(), 'exception must release the shared lock');
    }

    public function testInternalSeedReusesExclusiveOwnership(): void
    {
        // Simulate ResetSeedService holding exclusive across reset + seed phases.
        self::assertTrue($this->lock->acquireExclusive());

        // The internal seed calls the same mutation services; they reuse exclusive
        // ownership (nesting) rather than a mutable authorization flag.
        $this->createSheet($this->sheetService, 'sheet-seed-1');
        $this->createSheet($this->sheetService, 'sheet-seed-2');

        self::assertTrue($this->lock->isLocked(), 'exclusive still held across seed calls');
        $this->lock->release();
        $this->lock->release();
        self::assertFalse($this->lock->isLocked());
    }

    public function testUnsupportedLockingEnvironmentFailsClosed(): void
    {
        // A lock directory that cannot be opened makes acquisition fail closed: no
        // mutation may proceed.
        $badDir = '/proc/no-such-pettycash-lock-' . uniqid('', true);
        $badLock = new SharedAdvisoryLock($badDir);

        $this->expectException(\RuntimeException::class);
        $badLock->acquireShared();
    }
}
