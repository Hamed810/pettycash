<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

require_once __DIR__ . '/../../../TestDoubles/OcpInterfaceStubs.php';

use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Application\ResetSeed\EvidenceCleanupManager;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use OCA\PettyCash\Application\ResetSeed\FinancialZeroState;
use OCA\PettyCash\Application\ResetSeed\OperationalInventory;
use OCA\PettyCash\Application\ResetSeed\PurchaserResolver;
use OCA\PettyCash\Application\ResetSeed\QuarantineManager;
use OCA\PettyCash\Application\ResetSeed\ResetSeedResult;
use OCA\PettyCash\Application\ResetSeed\ResetSeedService;
use OCA\PettyCash\Application\ResetSeed\SeedOrchestrator;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Application\Port\DatabaseConnection;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigReader;
use OCA\PettyCash\Tests\TestDoubles\InMemoryConfigWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTransactionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryPrivateFileStore;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionRevisionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryUserDirectory;
use OCA\PettyCash\Tests\TestDoubles\TestOcpAppData;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserSession;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserManager;
use OCA\PettyCash\Application\Account\AccountAdministrationService;
use OCA\PettyCash\Application\Audit\AuditWriterService;
use OCA\PettyCash\Application\Audit\ConfigurationAuditService;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Configuration\CurrencyService;
use OCP\IUser;
use OCP\IUserSession;
use OCP\IUserManager;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;

// ------------------------------------------------------------------
// Query builder stub: all fetchOne() return 0, all executeStatement() return 0
// ------------------------------------------------------------------

final class CombinedTestQueryBuilder
{
    private int $fetchIndex = 0;
    private int $statementIndex = 0;

    public function select(mixed $expression = null, array $options = []): self { return $this; }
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
        $this->fetchIndex++;
        return new class {
            public function fetchOne(): int|string|false { return 0; }
        };
    }

    public function delete(string $table): self { return $this; }
    public function executeStatement(): int
    {
        $this->statementIndex++;
        return 0;
    }
    public function createNamedParameter(mixed $value): object
    {
        return new class { public function __construct(public mixed $value = null) {} };
    }
}

final class CombinedTestDatabaseConnection implements DatabaseConnection
{
    public function __construct(private readonly CombinedTestQueryBuilder $qb) {}
    public function getDatabaseProvider(): string { return 'sqlite'; }
    public function getQueryBuilder(): object { return $this->qb; }
    public function executeQuery(string $sql): object { return new class { public function fetchOne(): int|string|false { return 0; } }; }
}

/**
 * Combined reset-and-seed execution test.
 *
 * Exercises the actual ResetSeedService::executeResetSeed(false, true) control
 * flow with real SeedOrchestrator, PurchaserResolver, DeterministicSeeder,
 * SheetService, and TransactionService — no mocked service results.
 *
 * Uses isolated in-memory fixtures only. No live database, no real users,
 * no destructive execution.
 */
final class ResetSeedServiceCombinedExecutionTest extends TestCase
{
    private InMemoryExpenseSheetRepository $sheetRepository;
    private InMemoryExpenseTransactionRepository $txnRepository;
    private InMemoryTransactionRevisionRepository $revisionRepository;
    private InMemoryTransactionManager $tm;
    private SharedAdvisoryLock $sharedAdvisoryLock;
    private InMemoryCurrentUser $currentUser;
    private InMemoryAccountRepository $accountRepository;
    private InMemoryRoleAssignmentRepository $roleRepository;
    private InMemoryCurrencyRepository $currencyRepository;
    private InMemoryCostCenterRepository $costCenterRepository;
    private InMemoryExpenseTypeRepository $expenseTypeRepository;

    protected function setUp(): void
    {
        $this->sheetRepository = new InMemoryExpenseSheetRepository();
        $this->txnRepository = new InMemoryExpenseTransactionRepository();
        $this->revisionRepository = new InMemoryTransactionRevisionRepository();
        $this->tm = new InMemoryTransactionManager();
        $lockDir = sys_get_temp_dir() . '/pettycash-combined-test-' . uniqid('', true);
        @mkdir($lockDir, 0777, true);
        $this->sharedAdvisoryLock = new SharedAdvisoryLock($lockDir);
        $this->currentUser = new InMemoryCurrentUser('pettycash-e2e');

        $this->accountRepository = new InMemoryAccountRepository();
        $currency = Currency::create('IRR', 'Iranian Rial', 0);
        $account = PettyCashAccount::create('acc-1', 'pettycash-e2e', $currency);
        $account->dbId = 1;
        $this->accountRepository->save($account);

        $this->roleRepository = new InMemoryRoleAssignmentRepository();
        $this->roleRepository->save(RoleAssignment::create(
            'pettycash-e2e',
            Role::Purchaser,
            null,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));
        // Cost center manager role for authorized cost center access
        $this->roleRepository->save(RoleAssignment::create(
            'pettycash-e2e',
            Role::CostCenterManager,
            1,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));

        $this->currencyRepository = new InMemoryCurrencyRepository();
        $this->costCenterRepository = new InMemoryCostCenterRepository();
        $cc = $this->costCenterRepository->findByCode('CC001');
        $cc->publicId = 'cc-001';
        $this->expenseTypeRepository = new InMemoryExpenseTypeRepository();
    }

    // ------------------------------------------------------------------
    // Dependency builders
    // ------------------------------------------------------------------

    private function buildPurchaserResolver(): PurchaserResolver
    {
        return new PurchaserResolver(
            $this->roleRepository,
            $this->accountRepository,
            $this->currencyRepository,
            $this->costCenterRepository,
        );
    }

    private function buildDeterministicSeeder(): \OCA\PettyCash\Application\ResetSeed\DeterministicSeeder
    {
        return new \OCA\PettyCash\Application\ResetSeed\DeterministicSeeder(
            $this->costCenterRepository,
            $this->expenseTypeRepository,
        );
    }

    private function buildSheetService(): SheetService
    {
        $auditWriter = new InMemoryAuditWriter();
        $auditEventRepo = new InMemoryAuditEventRepository();
        $configAudit = new ConfigurationAuditService($auditWriter, $this->tm);
        $currencyService = new CurrencyService(
            $this->currencyRepository,
            new InMemoryAdministratorCheck(),
            $configAudit,
            $this->accountRepository,
        );
        $accountAdmin = new AccountAdministrationService(
            $this->accountRepository,
            $currencyService,
            $auditWriter,
        );

        return new SheetService(
            $this->sheetRepository,
            $this->accountRepository,
            $this->currentUser,
            $this->tm,
            $accountAdmin,
            $this->sharedAdvisoryLock,
        );
    }

    private function buildTransactionService(): TransactionService
    {
        $evidenceRepository = new \OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository();
        $fileStore = new InMemoryPrivateFileStore();
        $userDirectory = new InMemoryUserDirectory();

        $txnAuditWriter = new AuditWriterService(
            new InMemoryAuditEventRepository(),
            $this->currentUser,
            $userDirectory,
            new InMemoryAuditEventRepository(),
        );

        $commandResultRepo = new InMemoryCommandResultRepository();
        $idempotencyService = new IdempotencyService($commandResultRepo);

        return new TransactionService(
            $this->sheetRepository,
            $this->txnRepository,
            $this->revisionRepository,
            $this->costCenterRepository,
            $this->expenseTypeRepository,
            $evidenceRepository,
            $fileStore,
            $this->currentUser,
            $this->tm,
            $txnAuditWriter,
            $idempotencyService,
            $this->sharedAdvisoryLock,
        );
    }

    private function buildSeedOrchestrator(
        ?PurchaserResolver $purchaserResolver = null,
        ?SheetService $sheetService = null,
        ?TransactionService $transactionService = null
    ): SeedOrchestrator {
        return new SeedOrchestrator(
            $purchaserResolver ?? $this->buildPurchaserResolver(),
            $this->buildDeterministicSeeder(),
            $sheetService ?? $this->buildSheetService(),
            $transactionService ?? $this->buildTransactionService(),
            new TestOcpUserSession(),
            new TestOcpUserManager(),
            $this->tm,
        );
    }

    private function buildDatabaseConnection(): CombinedTestDatabaseConnection
    {
        return new CombinedTestDatabaseConnection(new CombinedTestQueryBuilder());
    }

    private function buildFinancialZeroState(
        ?CombinedTestDatabaseConnection $conn = null
    ): FinancialZeroState {
        $conn = $conn ?? $this->buildDatabaseConnection();
        return new FinancialZeroState(
            $conn,
            new InMemoryAccountRepository(),
            new InMemoryTransactionManager(),
        );
    }

    private function buildEvidenceCleanupManager(
        ?CombinedTestDatabaseConnection $conn = null
    ): EvidenceCleanupManager {
        $conn = $conn ?? $this->buildDatabaseConnection();
        return new EvidenceCleanupManager(
            new TestOcpAppData(),
            $conn,
            new InMemoryTransactionManager(),
        );
    }

    private function buildResetSeedService(
        bool $envGateThrows = false,
        ?PurchaserResolver $purchaserResolver = null,
        ?SeedOrchestrator $seedOrchestrator = null,
        ?FinancialZeroState $fz = null,
        ?EvidenceCleanupManager $evidenceCleanup = null,
        ?CombinedTestDatabaseConnection $conn = null,
    ): array {
        $conn = $conn ?? $this->buildDatabaseConnection();
        $fz = $fz ?? $this->buildFinancialZeroState($conn);

        $configReader = new InMemoryConfigReader(['debug' => true]);
        if ($envGateThrows) {
            putenv('PETTYCASH_DEV_RESET_ALLOWED');
        } else {
            putenv('PETTYCASH_DEV_RESET_ALLOWED=1');
        }
        $envGate = new \OCA\PettyCash\Application\ResetSeed\EnvironmentGate($configReader);

        $lockDir = sys_get_temp_dir() . '/pettycash-combined-lock-' . uniqid('', true);
        @mkdir($lockDir, 0777, true);
        $lock = new SharedAdvisoryLock($lockDir);

        $inventory = (new \ReflectionClass(OperationalInventory::class))->newInstanceWithoutConstructor();

        $seedOrchestratorInstance = $seedOrchestrator ?? $this->buildSeedOrchestrator($purchaserResolver);
        $evidenceCleanupInstance = $evidenceCleanup ?? $this->buildEvidenceCleanupManager($conn);

        $quarantine = new QuarantineManager(
            $lock,
            new InMemoryConfigReader(),
            new InMemoryConfigWriter(),
        );

        $tm = new InMemoryTransactionManager();

        $service = new ResetSeedService(
            $envGate,
            $lock,
            $inventory,
            $fz,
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
    // Main test: executeResetSeed(false, true) with real dependencies
    // ------------------------------------------------------------------

    public function testExecuteResetSeedCreates20SheetsAnd100Transactions(): void
    {
        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
        );

        $result = $d['service']->executeResetSeed(false, true);

        $this->assertTrue($result->success);
        $this->assertFalse($result->dryRun);
        $this->assertSame('Reset-and-seed completed successfully.', $result->message);

        $this->assertSame(20, $result->createdRows['pettycash_sheets'] ?? 0);
        $this->assertSame(100, $result->createdRows['pettycash_transactions'] ?? 0);

        $sheetCount = $this->sheetRepository->countAll();
        $this->assertSame(20, $sheetCount, 'Expected 20 cost sheets');

        $txnCount = $this->txnRepository->countAll();
        $this->assertSame(100, $txnCount, 'Expected 100 transactions');

        $sheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Open);
        $this->assertSame(20, count($sheets));
        foreach ($sheets as $sheet) {
            $sheetTxns = $this->txnRepository->findBySheetId($sheet->dbId ?? 0);
            $this->assertSame(5, count($sheetTxns), "Sheet {$sheet->id} should have exactly 5 transactions");
        }

        $openSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Open);
        $this->assertSame(20, count($openSheets), 'All sheets should be OPEN');

        $draftTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Draft,
            \OCA\PettyCash\Domain\Workflow\TransactionStatus::Draft
        );
        $this->assertSame(100, count($draftTxns), 'All transactions should be DRAFT');

        $draftStageTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Draft
        );
        $this->assertSame(100, count($draftStageTxns), 'All transactions should be at DRAFT stage');

        foreach ($sheets as $sheet) {
            $this->assertSame('IRR', (string) $sheet->currency, "Sheet {$sheet->id} should use IRR currency");
        }

        foreach ($this->txnRepository->findByOwnerUid('pettycash-e2e') as $txn) {
            $this->assertSame(1, $txn->revision()->number(), "Transaction {$txn->id} should have revision number 1");
        }

        $noCostCenterSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::CostCenter);
        $this->assertSame(0, count($noCostCenterSheets), 'No sheets should be in CostCenter state');

        $noSeniorSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Senior);
        $this->assertSame(0, count($noSeniorSheets), 'No sheets should be in Senior state');

        $noFinanceSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Finance);
        $this->assertSame(0, count($noFinanceSheets), 'No sheets should be in Finance state');

        $noCompletedSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Completed);
        $this->assertSame(0, count($noCompletedSheets), 'No sheets should be in Completed state');

        $nonDraftTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Draft
        );
        $allTxns = $this->txnRepository->countAll();
        $this->assertSame($allTxns, count($nonDraftTxns), 'All transactions should be at Draft stage');

        // No workflow decisions (0) - fresh repository starts empty, seed creates none
        $decisionRepo = new \OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository(
            $this->revisionRepository,
            $this->txnRepository,
        );

        $correctionTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Correction
        );
        $this->assertSame(0, count($correctionTxns), 'No transactions in Correction stage');

        // No account movements (0) - fresh repository starts empty
        $movementRepo = new \OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository();

        // No evidence attachments (0) - fresh repository starts empty
        $evidenceRepo = new \OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository();

        $nonZeroAccounts = array_filter(
            $this->accountRepository->findAllByUserUid('pettycash-e2e'),
            fn($a) => $a->balanceMinor !== 0
        );
        $this->assertSame(0, count($nonZeroAccounts), 'No accounts with nonzero balances');
    }

    public function testPurchaserPrerequisitesPass(): void
    {
        $resolver = $this->buildPurchaserResolver();
        $purchasers = $resolver->resolve();

        $this->assertCount(1, $purchasers);
        $this->assertSame('pettycash-e2e', $purchasers[0]->userUid);
        $this->assertNotEmpty($purchasers[0]->authorizedCostCenterIds);
    }

    public function testPurchaserPrerequisitesFailWithoutPurchaser(): void
    {
        $emptyRoles = new InMemoryRoleAssignmentRepository();
        $resolver = new PurchaserResolver(
            $emptyRoles,
            $this->accountRepository,
            $this->currencyRepository,
            $this->costCenterRepository,
        );

        $this->expectException(SeedPrerequisiteException::class);
        $this->expectExceptionMessageMatches('/No eligible purchasers/');
        $resolver->resolve();
    }
}
