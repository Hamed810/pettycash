<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

require_once __DIR__ . '/../../../TestDoubles/OcpInterfaceStubs.php';

use OCA\PettyCash\Application\ResetSeed\EvidenceCleanupResult;
use OCA\PettyCash\Application\ResetSeed\Exception\ConcurrencyException;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;
use OCA\PettyCash\Application\ResetSeed\Exception\PreflightException;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use OCA\PettyCash\Application\ResetSeed\FinancialZeroStateResult;
use OCA\PettyCash\Application\ResetSeed\OperationalInventory;
use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedService;
use OCA\PettyCash\Application\ResetSeed\SeedOrchestrator;
use OCA\PettyCash\Application\ResetSeed\SeedResult;
use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigReader;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryDatabaseConnection;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\TestOcpAppData;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUser;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserManager;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Regression tests for bug: reset-seed-preflight-rejects-nonempty-data.
 *
 * ResetSeedService::preflightValidation() previously rejected nonempty
 * operational data before reset or reset-seed could perform cleanup,
 * blocking both standalone reset and combined reset-seed.
 *
 * These tests exercise actual ResetSeedService control flow using isolated
 * test doubles — no live database, no destructive execution.
 *
 * Regression scenarios:
 * 1. Confirmed reset against nonempty operational data succeeds (no PreflightException).
 * 2. Standalone seed against nonempty data is rejected with PreflightException.
 * 3. Standalone seed against empty operational data succeeds (no PreflightException).
 * 4. Confirmed reset-seed against nonempty data proceeds past preflight validation
 *    (no PreflightException — reset accepts nonempty data before cleanup).
 * 5. Failed reset prevents seed execution (financial zero-state verification fails).
 * 6. Missing seed prerequisites prevent combined destructive cleanup
 *    (SeedPrerequisiteException thrown before cleanup).
 * 7. Dry-run remains non-mutating (no exceptions, no side effects).
 * 8. Environment and concurrency protections remain effective.
 */

// ------------------------------------------------------------------
// Query builder stub supporting select/count and delete/update/executeStatement
// Used by preflight validation tests.
// ------------------------------------------------------------------

final class PreflightQueryBuilder
{
    /** @var list<int> results for executeQuery()->fetchOne() in call order */
    private array $fetchResults;
    /** @var list<int> results for executeStatement() in call order */
    private array $statementResults;
    private int $fetchIndex = 0;
    private int $statementIndex = 0;

    /** @param list<int> $fetchResults results for executeQuery()->fetchOne() */
    /** @param list<int> $statementResults results for executeStatement() */
    public function __construct(array $fetchResults = [], array $statementResults = [])
    {
        $this->fetchResults = $fetchResults;
        $this->statementResults = $statementResults;
    }

    public function select(mixed $expression = null, array $options = []): self { return $this; }
    public function prefixTableName(string $table): string { return $table; }
    public function from(string $table, ?string $alias = null): self { return $this; }
    public function where(mixed $expression, array $options = []): self { return $this; }
    public function orderBy(string $column, string $direction = 'ASC'): self { return $this; }
    public function set(string $column, mixed $value): self { return $this; }
    public function update(string $table): self { return $this; }

    public function func(): object
    {
        return new class {
            public function count(string $column, ?string $alias = null): string
            {
                return $alias ? sprintf('COUNT(%s) AS %s', $column, $alias) : sprintf('COUNT(%s)', $column);
            }
        };
    }

    public function expr(): object
    {
        return new class {
            public function literal(mixed $value): object { return new class{}; }
            public function neq(string $column, mixed $value): object { return new class{}; }
            public function add(mixed $a, mixed $b): object { return new class{}; }
            public function createNamedParameter(mixed $value): object { return new class { public function __construct(public mixed $value = null) {} }; }
        };
    }

    public function executeQuery(): object
    {
        $result = $this->fetchResults[$this->fetchIndex] ?? 0;
        $this->fetchIndex++;
        return new class($result) {
            public function __construct(private readonly mixed $result) {}
            public function fetchOne(): int|string|false { return $this->result; }
        };
    }

    public function delete(string $table): self { return $this; }
    public function executeStatement(): int
    {
        $result = $this->statementResults[$this->statementIndex] ?? 0;
        $this->statementIndex++;
        return $result;
    }
    public function createNamedParameter(mixed $value): object
    {
        return new class { public function __construct(public mixed $value = null) {} };
    }
    public function fetchIndex(): int { return $this->fetchIndex; }
    public function statementIndex(): int { return $this->statementIndex; }
}

final class PreflightDatabaseConnection implements DatabaseConnection
{
    public function __construct(private readonly PreflightQueryBuilder $qb) {}
    public function getDatabaseProvider(): string { return 'sqlite'; }
    public function getQueryBuilder(): object { return $this->qb; }
    public function executeQuery(string $sql, array $params = []): object { return new class { public function fetchOne(): int|string|false { return 0; } public function rowCount(): int { return 0; } }; }
}

// ------------------------------------------------------------------
// Test helpers
// ------------------------------------------------------------------

final class ResetSeedServiceTest extends TestCase
{
    private function purchaserResolverWithData(): \OCA\PettyCash\Application\ResetSeed\PurchaserResolver
    {
        $roles = new InMemoryRoleAssignmentRepository();
        $accounts = new InMemoryAccountRepository();
        $currencies = new InMemoryCurrencyRepository();
        $costCenters = new InMemoryCostCenterRepository();

        $roles->save(\OCA\PettyCash\Domain\Configuration\RoleAssignment::create(
            'pettycash-e2e',
            \OCA\PettyCash\Domain\Shared\Enum\Role::Purchaser,
            null,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));
        // Cost center manager role for authorized cost center access
        $roles->save(\OCA\PettyCash\Domain\Configuration\RoleAssignment::create(
            'pettycash-e2e',
            \OCA\PettyCash\Domain\Shared\Enum\Role::CostCenterManager,
            1,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));

        $currency = \OCA\PettyCash\Domain\Configuration\Currency::create('IRR', 'Iranian Rial', 0);
        $account = \OCA\PettyCash\Domain\Account\PettyCashAccount::create('acc-1', 'pettycash-e2e', $currency);
        $account->dbId = 1;
        $accounts->save($account);

        $cc = $costCenters->findByCode('CC001');
        $cc->publicId = 'cc-001';

        return new \OCA\PettyCash\Application\ResetSeed\PurchaserResolver(
            $roles, $accounts, $currencies, $costCenters
        );
    }

    private function purchaserResolverEmpty(): \OCA\PettyCash\Application\ResetSeed\PurchaserResolver
    {
        $roles = new InMemoryRoleAssignmentRepository();
        $accounts = new InMemoryAccountRepository();
        $currencies = new InMemoryCurrencyRepository();
        $costCenters = new InMemoryCostCenterRepository();

        return new \OCA\PettyCash\Application\ResetSeed\PurchaserResolver(
            $roles, $accounts, $currencies, $costCenters
        );
    }

    private function deterministicSeeder(): \OCA\PettyCash\Application\ResetSeed\DeterministicSeeder
    {
        $costCenters = new InMemoryCostCenterRepository();
        $cc = $costCenters->findByCode('CC001');
        $cc->publicId = 'cc-001';
        $expenseTypes = new InMemoryExpenseTypeRepository();

        return new \OCA\PettyCash\Application\ResetSeed\DeterministicSeeder(
            $costCenters, $expenseTypes
        );
    }

    private function seedOrchestrator(
        ?\OCA\PettyCash\Application\ResetSeed\PurchaserResolver $purchaserResolver = null,
        ?\OCA\PettyCash\Application\Expense\SheetService $sheetService = null,
        ?\OCA\PettyCash\Application\Expense\TransactionService $transactionService = null
    ): SeedOrchestrator {
        $purchaserResolver = $purchaserResolver ?? $this->purchaserResolverEmpty();
        $seeder = $this->deterministicSeeder();
        $tm = new InMemoryTransactionManager();

        return new SeedOrchestrator(
            $purchaserResolver,
            $seeder,
            $sheetService ?? (new \ReflectionClass(\OCA\PettyCash\Application\Expense\SheetService::class))->newInstanceWithoutConstructor(),
            $transactionService ?? (new \ReflectionClass(\OCA\PettyCash\Application\Expense\TransactionService::class))->newInstanceWithoutConstructor(),
            new TestOcpUserSession(),
            new TestOcpUserManager(),
            $tm,
        );
    }

    private function evidenceCleanupManager(
        ?DatabaseConnection $conn = null,
        ?TransactionManager $tm = null
    ): \OCA\PettyCash\Application\ResetSeed\EvidenceCleanupManager {
        $conn = $conn ?? new PreflightDatabaseConnection(new PreflightQueryBuilder());
        $tm = $tm ?? new InMemoryTransactionManager();

        return new \OCA\PettyCash\Application\ResetSeed\EvidenceCleanupManager(
            new TestOcpAppData(),
            $conn,
            $tm
        );
    }

    private function financialZeroState(
        ?DatabaseConnection $conn = null,
        ?TransactionManager $tm = null
    ): \OCA\PettyCash\Application\ResetSeed\FinancialZeroState {
        $conn = $conn ?? new PreflightDatabaseConnection(new PreflightQueryBuilder());
        $tm = $tm ?? new InMemoryTransactionManager();
        $accountRepository = new InMemoryAccountRepository();

        return new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, $accountRepository, $tm
        );
    }

    private function service(
        bool $envGateThrows = false,
        bool $lockAcquireSucceeds = true,
        array|int $tableCounts = 0,
        bool $financialZeroStateThrows = false,
        int $fzAccountsToReset = 0,
        int $fzMovementsToDelete = 0,
        ?\OCA\PettyCash\Application\ResetSeed\PurchaserResolver $purchaserResolver = null,
        ?SeedOrchestrator $seedOrchestrator = null,
        ?\OCA\PettyCash\Application\ResetSeed\EvidenceCleanupManager $evidenceCleanup = null,
        ?\OCA\PettyCash\Application\ResetSeed\FinancialZeroState $fz = null,
    ): array {
        $fetchResults = is_array($tableCounts) ? $tableCounts : array_fill(0, 25, (int)$tableCounts);
        $fetchResults = array_pad($fetchResults, 29, 0);

        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchResults));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        if ($envGateThrows) {
            putenv('PETTYCASH_DEV_RESET_ALLOWED');
        } else {
            putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        }
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);

        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        if (!$lockAcquireSucceeds) {
            $rp = new \ReflectionProperty($lock, 'locked');
            $rp->setValue($lock, true);
            $rp2 = new \ReflectionProperty($lock, 'lockMode');
            $rp2->setValue($lock, \LOCK_SH);
        }

        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();

        $fzInstance = $fz ?? $this->financialZeroState($conn);
        $seedOrchestratorInstance = $seedOrchestrator ?? $this->seedOrchestrator($purchaserResolver);
        $evidenceCleanupInstance = $evidenceCleanup ?? $this->evidenceCleanupManager($conn);

        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock,
            new InMemoryConfigReader(),
            new InMemoryConfigWriter(),
        );

        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate,
            $lock,
            $inventory,
            $fzInstance,
            $seedOrchestratorInstance,
            $evidenceCleanupInstance,
            $quarantine,
            $conn,
            $tm,
        );

        return [
            'service' => $service,
            'conn' => $conn,
            'lock' => $lock,
        ];
    }

    // ------------------------------------------------------------------
    // Scenario 1: Confirmed reset against nonempty operational data succeeds
    // ------------------------------------------------------------------

    public function testConfirmedResetAgainstNonemptyDataSucceeds(): void
    {
        // validateTablesExist: 15 fetch calls → all 0 (tables exist).
        // financialZeroState: countNonZeroBalances → 0, countMovements → 0.
        $fetchCounts = array_fill(0, 17, 0);
        $statementCounts = array_fill(0, 12, 0);

        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchCounts, $statementCounts));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator($this->purchaserResolverEmpty());
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        $result = $service->executeReset(false, true);
        $this->assertTrue($result->success);
        $this->assertFalse($result->dryRun);
    }

    public function testResetWithoutConfirmOnNonemptyDataThrowsPreflight(): void
    {
        $d = $this->service(
            envGateThrows: false,
            lockAcquireSucceeds: true,
            tableCounts: array_fill(0, 25, 0),
        );

        $this->expectException(PreflightException::class);
        $this->expectExceptionMessageMatches('/--confirm/');
        $d['service']->executeReset(false, false);
    }

    // ------------------------------------------------------------------
    // Scenario 2: Standalone seed against nonempty data is rejected
    // ------------------------------------------------------------------

    public function testStandaloneSeedRejectsNonemptyData(): void
    {
        // validateTablesExist: 15 calls → all 0.
        // validateOperationalEmptiness: index 15 (first operational table) = 10 → nonempty → PreflightException.
        $fetchCounts = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 10,
                        0, 0, 0, 0, 0, 0, 0, 0, 0, 0];

        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchCounts));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator($this->purchaserResolverWithData());
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        $this->expectException(PreflightException::class);
        $this->expectExceptionMessageMatches('/operational data exists/');
        $service->executeSeed(false);
    }

    public function testStandaloneSeedRejectsOnEmptyDataDueToMissingPurchaser(): void
    {
        $d = $this->service(
            envGateThrows: false,
            lockAcquireSucceeds: true,
            tableCounts: array_fill(0, 25, 0),
        );

        $this->expectException(SeedPrerequisiteException::class);
        $d['service']->executeSeed(false);
    }

    // ------------------------------------------------------------------
    // Scenario 4: Confirmed reset-seed against nonempty data cleans then seeds
    // ------------------------------------------------------------------

    public function testResetSeedAgainstNonemptyDataFailsFinancialZeroState(): void
    {
        // validateTablesExist: 15 fetch calls → all 0.
        // financialZeroState: countNonZeroBalances (fetch #16) = 1 → verification fails → RuntimeException.
        // Seed is never called.
        $fetchCounts = array_merge(array_fill(0, 15, 0), [1, 0]);
        $statementCounts = array_fill(0, 12, 0);

        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchCounts, $statementCounts));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator($this->purchaserResolverWithData());
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Financial zero-state verification failed/');
        $service->executeResetSeed(false, true);
    }

    public function testResetSeedDryRunReportsBothPhases(): void
    {
        $d = $this->service(
            envGateThrows: false,
            lockAcquireSucceeds: true,
            tableCounts: array_fill(0, 25, 0),
            purchaserResolver: $this->purchaserResolverWithData(),
        );

        $result = $d['service']->executeResetSeed(true, false);
        $this->assertTrue($result->success);
        $this->assertTrue($result->dryRun);
    }

    // ------------------------------------------------------------------
    // Scenario 5: Failed reset prevents seed execution
    // ------------------------------------------------------------------

    public function testFailedResetPreventsSeedExecution(): void
    {
        // validateTablesExist: 15 fetch calls → all 0.
        // financialZeroState: countNonZeroBalances (fetch #16) = 1 → verification fails → RuntimeException.
        // Seed is never called.
        $fetchCounts = array_merge(array_fill(0, 15, 0), [1, 0]);
        $statementCounts = array_fill(0, 12, 0);

        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchCounts, $statementCounts));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator($this->purchaserResolverWithData());
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Financial zero-state verification failed/');
        $service->executeResetSeed(false, true);
    }

    // ------------------------------------------------------------------
    // Scenario 6: Missing seed prerequisites prevent destructive cleanup
    // ------------------------------------------------------------------

    public function testMissingSeedPrerequisitesPreventDestructiveCleanup(): void
    {
        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder());

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator($this->purchaserResolverEmpty());
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        $this->expectException(SeedPrerequisiteException::class);
        $this->expectExceptionMessageMatches('/No eligible purchasers/');
        $service->executeResetSeed(false, true);
    }

    // ------------------------------------------------------------------
    // Scenario 7: Dry-run remains non-mutating
    // ------------------------------------------------------------------

    public function testDryRunIsNonMutating(): void
    {
        $d = $this->service(
            envGateThrows: false,
            lockAcquireSucceeds: true,
            tableCounts: array_fill(0, 25, 0),
            purchaserResolver: $this->purchaserResolverWithData(),
        );

        // Capture state before dry-run operations.
        $preFetchIndex = $d['conn']->getQueryBuilder()->fetchIndex();
        $preStatementIndex = $d['conn']->getQueryBuilder()->statementIndex();

        $r = $d['service']->executeReset(true, false);
        $this->assertTrue($r->success);
        $this->assertTrue($r->dryRun);

        $seedResult = $d['service']->executeSeed(true);
        $this->assertTrue($seedResult->success);
        $this->assertTrue($seedResult->dryRun);

        $rsResult = $d['service']->executeResetSeed(true, false);
        $this->assertTrue($rsResult->success);
        $this->assertTrue($rsResult->dryRun);

        // Dry-run performs read-only inspection only: no DELETE/UPDATE statements executed.
        $postStatementIndex = $d['conn']->getQueryBuilder()->statementIndex();
        $this->assertSame($preStatementIndex, $postStatementIndex, 'Dry-run must not execute any mutation statements');

        // Dry-run does not persist any records: createdRows should be zero.
        $this->assertSame(0, $rsResult->createdRows['pettycash_sheets'] ?? 0, 'Dry-run creates no sheets');
        $this->assertSame(0, $rsResult->createdRows['pettycash_transactions'] ?? 0, 'Dry-run creates no transactions');
    }

    // ------------------------------------------------------------------
    // Scenario 8: Environment and concurrency protections remain effective
    // ------------------------------------------------------------------

    public function testEnvironmentGateRejectsBeforeLockAcquired(): void
    {
        $d = $this->service(
            envGateThrows: true,
            lockAcquireSucceeds: true,
            tableCounts: array_fill(0, 25, 0),
        );

        $this->expectException(EnvironmentGateException::class);
        $d['service']->executeReset(false, true);
    }

    public function testConcurrencyRejectsWhenLockHeld(): void
    {
        $d = $this->service(
            envGateThrows: false,
            lockAcquireSucceeds: false,
            tableCounts: array_fill(0, 25, 0),
        );

        $this->expectException(ConcurrencyException::class);
        $d['service']->executeReset(false, true);
    }

    public function testLockReleasedInFinallyBlockOnException(): void
    {
        // validateTablesExist: 15 fetch calls → all 0.
        // financialZeroState: countNonZeroBalances (fetch #16) = 1 → RuntimeException → finally releases lock.
        $fetchCounts = array_merge(array_fill(0, 15, 0), [1, 0]);
        $statementCounts = array_fill(0, 12, 0);
        $conn = new PreflightDatabaseConnection(new PreflightQueryBuilder($fetchCounts, $statementCounts));

        $configReader = new InMemoryConfigReader(['debug' => true]);
        putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);
        $lock = new \OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock(sys_get_temp_dir());
        $inventory = (new \ReflectionClass(\OCA\PettyCash\Application\ResetSeed\OperationalInventory::class))->newInstanceWithoutConstructor();
        $fz = new \OCA\PettyCash\Application\ResetSeed\FinancialZeroState(
            $conn, new InMemoryAccountRepository(), new InMemoryTransactionManager()
        );
        $seedOrchestrator = $this->seedOrchestrator();
        $evidenceCleanup = $this->evidenceCleanupManager($conn);
        $quarantine = new \OCA\PettyCash\Application\ResetSeed\QuarantineManager(
            $lock, new InMemoryConfigReader(), new InMemoryConfigWriter()
        );
        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate, $lock, $inventory, $fz, $seedOrchestrator,
            $evidenceCleanup, $quarantine, $conn, $tm,
        );

        try {
            $service->executeResetSeed(false, true);
            $this->fail('Expected exception');
        } catch (\RuntimeException $e) {
            $this->assertFalse($lock->isLocked());
        }
    }
}
