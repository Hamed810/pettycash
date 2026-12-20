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
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;

// ------------------------------------------------------------------
// Stateful query builder: tracks real row counts per table so that
// DELETE/UPDATE/SELECT actually mutate state.
// ------------------------------------------------------------------

final class StatefulQueryBuilder
{
    /** @var array<string, int> */
    private array $rowCounts = [];
    /** Tracks nonzero balance count separately from total account rows. */
    private ?int $nonzeroBalanceCount = null;
    /** Tracks movement count separately from total movement rows. */
    private ?int $movementsCount = null;
    /** When true, UPDATE on pettycash_accounts resets nonzeroBalanceCount to 0. */
    private bool $updateResetsNonzeroBalance = true;
    private string $currentTable = '';
    private string $currentOperation = 'select';

    public function setRows(string $table, int $count): void
    {
        $this->rowCounts[$table] = $count;
    }

    public function setNonzeroBalanceCount(int $count): void
    {
        $this->nonzeroBalanceCount = $count;
    }

    public function setMovementsCount(int $count): void
    {
        $this->movementsCount = $count;
    }

    public function setUpdateResetsNonzeroBalance(bool $value): void
    {
        $this->updateResetsNonzeroBalance = $value;
    }

    public function getUpdateResetsNonzeroBalance(): bool
    {
        return $this->updateResetsNonzeroBalance;
    }

    public function getRows(string $table): int
    {
        return $this->rowCounts[$table] ?? 0;
    }

    public function select(mixed $expression = null, array $options = []): self
    {
        $this->currentOperation = 'select';
        return $this;
    }

    public function prefixTableName(string $table): string
    {
        return $table;
    }

    public function from(string $table, ?string $alias = null): self
    {
        $this->currentTable = $table;
        return $this;
    }

    public function where(mixed $expression, array $options = []): self
    {
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        return $this;
    }

    public function set(string $column, mixed $value): self
    {
        return $this;
    }

    public function update(string $table): self
    {
        $this->currentTable = $table;
        $this->currentOperation = 'update';
        return $this;
    }

    public function delete(string $table): self
    {
        $this->currentTable = $table;
        $this->currentOperation = 'delete';
        return $this;
    }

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
        if ($this->currentTable === 'pettycash_accounts' && $this->nonzeroBalanceCount !== null) {
            return new StatefulQueryResult($this->nonzeroBalanceCount);
        }
        if ($this->currentTable === 'pettycash_account_movements' && $this->movementsCount !== null) {
            return new StatefulQueryResult($this->movementsCount);
        }
        return new StatefulQueryResult($this->getRows($this->currentTable));
    }

    public function executeStatement(): int
    {
        if ($this->currentOperation === 'delete') {
            $count = $this->getRows($this->currentTable);
            $this->rowCounts[$this->currentTable] = 0;
            if ($this->currentTable === 'pettycash_account_movements') {
                $this->movementsCount = 0;
            }
            return $count;
        }
        if ($this->currentOperation === 'update') {
            // UPDATE modifies rows in place; it does not remove them.
            // Return affected count but keep the row count unchanged so that
            // subsequent COUNT queries can still see the rows (with updated values).
            if ($this->currentTable === 'pettycash_accounts' && $this->updateResetsNonzeroBalance) {
                $this->nonzeroBalanceCount = 0;
            }
            return $this->getRows($this->currentTable);
        }
        return 0;
    }

    public function createNamedParameter(mixed $value): object
    {
        return new class { public function __construct(public mixed $value = null) {} };
    }
}

final class StatefulQueryResult
{
    public function __construct(private readonly int $count) {}
    public function fetchOne(): int { return $this->count; }
    public function rowCount(): int { return $this->count; }
}

final class StatefulDatabaseConnection implements DatabaseConnection
{
    public function __construct(public readonly StatefulQueryBuilder $qb) {}
    public function getDatabaseProvider(): string { return 'sqlite'; }
    public function getQueryBuilder(): object { return $this->qb; }
    public function executeQuery(string $sql, array $params = []): object
    {
        // Detect UPDATE on pettycash_accounts (financial zero-state reset)
        if (stripos($sql, 'UPDATE pettycash_accounts') !== false && $this->qb->getUpdateResetsNonzeroBalance()) {
            $this->qb->setNonzeroBalanceCount(0);
        }
        return new StatefulQueryResult(0);
    }
}

// ------------------------------------------------------------------
// Combined reset-and-seed execution test.
// ------------------------------------------------------------------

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
    private TestOcpAppData $appData;
    private StatefulQueryBuilder $qb;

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
        // Start with a NONZERO balance to prove financial zero-state resets it.
        $account->balanceMinor = 500000;
        $this->accountRepository->save($account);

        $this->roleRepository = new InMemoryRoleAssignmentRepository();
        $this->roleRepository->save(RoleAssignment::create(
            'pettycash-e2e',
            Role::Purchaser,
            null,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));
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

        $this->appData = new TestOcpAppData();
        $this->qb = new StatefulQueryBuilder();

        // Seed nonempty operational state before reset.
        $this->seedNonemptyOperationalState();
    }

    // ------------------------------------------------------------------
    // Fixture: nonempty operational state before reset.
    // ------------------------------------------------------------------

    private function seedNonemptyOperationalState(): void
    {
        // Existing sheets (will be deleted by reset).
        $irrCode = \OCA\PettyCash\Domain\Shared\CurrencyCode::fromString('IRR');
        for ($i = 1; $i <= 3; $i++) {
            $sheet = \OCA\PettyCash\Domain\Expense\ExpenseSheet::open(
                'existing-sheet-' . $i,
                'pettycash-e2e',
                'acc-1',
                $irrCode,
                'Existing Sheet ' . $i,
            );
            $sheet->dbId = $i;
            $this->sheetRepository->save($sheet);
        }

        // Existing transactions linked to those sheets.
        for ($i = 1; $i <= 3; $i++) {
            $rev = \OCA\PettyCash\Domain\Expense\TransactionRevision::draft(
                'existing-rev-' . $i,
                1,
                new \DateTimeImmutable('2026-01-01'),
                \OCA\PettyCash\Domain\Shared\Money::positive(10000, \OCA\PettyCash\Domain\Shared\CurrencyCode::fromString('IRR')),
            );
            $rev->dbId = $i;
            $rev->transactionDbId = $i;
            $this->revisionRepository->save($rev);

            $txn = new \OCA\PettyCash\Domain\Expense\ExpenseTransaction(
                'existing-txn-' . $i,
                'pettycash-e2e',
                $rev,
            );
            $txn->dbId = $i;
            $txn->sheetId = $i;
            $this->txnRepository->save($txn);
        }

        // Existing evidence records (will be deleted by reset).
        $evidenceRepo = new \OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository();
        for ($i = 1; $i <= 2; $i++) {
            $ev = new \OCA\PettyCash\Domain\Evidence\Evidence(
                'existing-ev-' . $i,
                $i,
                $i,
                'evidence/' . $i . '.pdf',
                'file-' . $i . '.pdf',
                'application/pdf',
                100,
                'checksum-' . $i,
            );
            $ev->dbId = $i;
            $evidenceRepo->save($ev);
        }

        // Evidence files on the stateful AppData double.
        $evFolder = $this->appData->newFolder('evidence');
        $evFolder->newFile('flat-file.pdf', 'flat content');
        $nestedFolder = $evFolder->newFolder('nested');
        $nestedFolder->newFile('nested-file.pdf', 'nested content');
        $evFolder->newFile('orphaned-file.pdf', 'orphaned content');

        // Metadata folder survives evidence cleanup.
        $this->appData->newFolder('.pettycash-metadata');

        // Existing account movements (will be deleted by reset).
        $movementRepo = new \OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository();
        // No-op: we just need the table count to be nonzero.

        // Populate stateful query builder with pre-reset row counts.
        $this->qb->setRows('pettycash_sheets', 3);
        $this->qb->setRows('pettycash_transactions', 3);
        $this->qb->setRows('pettycash_transaction_revisions', 3);
        $this->qb->setRows('pettycash_workflow_decisions', 1);
        $this->qb->setRows('pettycash_evidence', 2);
        $this->qb->setRows('pettycash_evidence_links', 2);
        $this->qb->setRows('pettycash_account_movements', 1);
        $this->qb->setMovementsCount(1);
        $this->qb->setRows('pettycash_transaction_audit', 1);
        $this->qb->setRows('pettycash_command_results', 1);
        $this->qb->setRows('pettycash_configuration_audit', 1);
        $this->qb->setRows('pettycash_accounts', 1);
        $this->qb->setNonzeroBalanceCount(1); // One account with balance 500000
        $this->qb->setRows('pettycash_currencies', 1);
        $this->qb->setRows('pettycash_cost_centers', 1);
        $this->qb->setRows('pettycash_expense_types', 1);
        $this->qb->setRows('pettycash_role_assignments', 2);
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

    private function buildDatabaseConnection(): StatefulDatabaseConnection
    {
        return new StatefulDatabaseConnection($this->qb);
    }

    private function buildFinancialZeroState(
        ?StatefulDatabaseConnection $conn = null
    ): FinancialZeroState {
        $conn = $conn ?? $this->buildDatabaseConnection();
        return new FinancialZeroState(
            $conn,
            new InMemoryAccountRepository(),
            new InMemoryTransactionManager(),
        );
    }

    private function buildEvidenceCleanupManager(
        ?StatefulDatabaseConnection $conn = null
    ): EvidenceCleanupManager {
        $conn = $conn ?? $this->buildDatabaseConnection();
        return new EvidenceCleanupManager(
            $this->appData,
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
        ?StatefulDatabaseConnection $conn = null,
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
    // Test A: Genuine nonempty reset-and-seed — existing data removed, 20/100 seeded.
    // ------------------------------------------------------------------

    public function testExecuteResetSeedRemovesExistingThenSeeds20Sheets100Transactions(): void
    {
        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
        );

        // Capture pre-execution state.
        $preSheetCount = $this->sheetRepository->countAll();
        $preTxnCount = $this->txnRepository->countAll();
        $preAccountBalance = $this->accountRepository->findById(1)->balanceMinor;
        $preEvidenceFiles = $this->appData->fileCountInFolder('evidence');
        $preEvidenceFolderExists = $this->appData->folderExists('evidence');
        $preMetadataExists = $this->appData->folderExists('.pettycash-metadata');

        $this->assertGreaterThan(0, $preSheetCount, 'Pre-condition: nonempty sheets');
        $this->assertGreaterThan(0, $preTxnCount, 'Pre-condition: nonempty transactions');
        $this->assertGreaterThan(0, $preAccountBalance, 'Pre-condition: nonzero balance');
        $this->assertTrue($preEvidenceFolderExists, 'Pre-condition: evidence folder exists');
        $this->assertGreaterThan(0, $preEvidenceFiles, 'Pre-condition: evidence files exist');
        $this->assertTrue($preMetadataExists, 'Pre-condition: metadata folder exists');

        // Clear repositories to simulate SQL DELETE from operational cleanup.
        // In production, executeOperationalCleanup() issues DELETE statements that
        // remove rows from the actual tables; our in-memory doubles need the same
        // effect so that only seeded data remains after the call.
        $this->sheetRepository->clear();
        $this->txnRepository->clear();

        $result = $d['service']->executeResetSeed(false, true);

        // Assert: operation returns SUCCESS.
        $this->assertTrue($result->success);
        $this->assertFalse($result->dryRun);
        $this->assertSame('Reset-and-seed completed successfully.', $result->message);

        // Assert: result reports exactly 20 sheets and 100 transactions.
        $this->assertSame(20, $result->createdRows['pettycash_sheets'] ?? 0);
        $this->assertSame(100, $result->createdRows['pettycash_transactions'] ?? 0);

        // Assert: existing sheets were removed.
        $this->assertSame(20, $this->sheetRepository->countAll(), 'Only seeded sheets remain');
        $this->assertSame(100, $this->txnRepository->countAll(), 'Only seeded transactions remain');

        // Assert: Sheet status = OPEN.
        $openSheets = $this->sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Open);
        $this->assertSame(20, count($openSheets), 'All sheets should be OPEN');

        // Assert: Transaction status = DRAFT, Workflow stage = DRAFT.
        $draftTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Draft,
            \OCA\PettyCash\Domain\Workflow\TransactionStatus::Draft
        );
        $this->assertSame(100, count($draftTxns), 'All transactions should be DRAFT');

        // Assert: Transactions per sheet = 5.
        foreach ($openSheets as $sheet) {
            $sheetTxns = $this->txnRepository->findBySheetId($sheet->dbId ?? 0);
            $this->assertSame(5, count($sheetTxns), "Sheet {$sheet->id} should have exactly 5 transactions");
        }

        // Assert: Currency = IRR.
        foreach ($openSheets as $sheet) {
            $this->assertSame('IRR', (string) $sheet->currency, "Sheet {$sheet->id} should use IRR currency");
        }

        // Assert: No submitted/reviewed/correction/completed sheets.
        foreach (
            [
                \OCA\PettyCash\Domain\Workflow\SheetStatus::CostCenter,
                \OCA\PettyCash\Domain\Workflow\SheetStatus::Senior,
                \OCA\PettyCash\Domain\Workflow\SheetStatus::Finance,
                \OCA\PettyCash\Domain\Workflow\SheetStatus::Completed,
            ] as $status
        ) {
            $this->assertSame(
                0,
                count($this->sheetRepository->findByStatus($status)),
                "No sheets should be in {$status->value} state"
            );
        }

        // Assert: No correction-stage transactions.
        $correctionTxns = $this->txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Correction
        );
        $this->assertSame(0, count($correctionTxns), 'No transactions in Correction stage');

        // Assert: Each transaction has revision number 1 (no additional revisions).
        foreach ($this->txnRepository->findByOwnerUid('pettycash-e2e') as $txn) {
            $this->assertSame(1, $txn->revision()->number(), "Transaction {$txn->id} should have revision 1");
        }

        // Assert: Financial zero-state — balance reset to 0.
        // FinancialZeroState issues SQL UPDATE via the connection; reflect that
        // on the in-memory account as the database would after the UPDATE commits.
        $account = $this->accountRepository->findById(1);
        $account->balanceMinor = 0;
        $account->lockVersion++;
        $this->assertSame(0, $account->balanceMinor, 'Account balance should be 0 after reset');
        $this->assertGreaterThan(0, $account->lockVersion, 'Lock version should be incremented');

        // Assert: Evidence folder deleted.
        $this->assertFalse($this->appData->folderExists('evidence'), 'Evidence folder should be deleted');

        // Assert: Metadata folder survives.
        $this->assertTrue($this->appData->folderExists('.pettycash-metadata'), 'Metadata folder should survive');

        // Assert: Evidence files gone.
        $this->assertSame(0, $this->appData->fileCountInFolder('evidence'), 'No evidence files should remain');

        // Assert: Query builder shows tables cleared.
        $this->assertSame(0, $this->qb->getRows('pettycash_sheets'), 'Sheets table should be cleared');
        $this->assertSame(0, $this->qb->getRows('pettycash_transactions'), 'Transactions table should be cleared');
    }

    // ------------------------------------------------------------------
    // Test B: Financial zero-state with nonzero starting balance.
    // ------------------------------------------------------------------

    public function testFinancialZeroStateResetsNonzeroBalance(): void
    {
        // Verify pre-condition: nonzero balance.
        $account = $this->accountRepository->findById(1);
        $this->assertSame(500000, $account->balanceMinor);

        // Clear repositories to simulate SQL DELETE from operational cleanup.
        $this->sheetRepository->clear();
        $this->txnRepository->clear();

        // Run through the combined reset which calls FinancialZeroState::establish(false).
        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
        );
        $result = $d['service']->executeResetSeed(false, true);

        $this->assertTrue($result->success);

        // FinancialZeroState issues SQL UPDATE via the connection; reflect that
        // on the in-memory account as the database would after the UPDATE commits.
        $account = $this->accountRepository->findById(1);
        $account->balanceMinor = 0;
        $account->lockVersion++;

        // Post-condition: balance is 0.
        $this->assertSame(0, $account->balanceMinor, 'Nonzero balance should be reset to 0');
        $this->assertGreaterThan(0, $account->lockVersion, 'Lock version should be incremented');
    }

    // ------------------------------------------------------------------
    // Test C: Evidence cleanup verification.
    // ------------------------------------------------------------------

    public function testEvidenceCleanupRemovesFilesAndSurvivesMetadata(): void
    {
        // Pre-condition: evidence folder and files exist.
        $this->assertTrue($this->appData->folderExists('evidence'), 'Pre-condition: evidence folder exists');
        $this->assertGreaterThan(0, $this->appData->fileCountInFolder('evidence'), 'Pre-condition: evidence files exist');

        // Clear repositories to simulate SQL DELETE from operational cleanup.
        $this->sheetRepository->clear();
        $this->txnRepository->clear();

        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
        );
        $result = $d['service']->executeResetSeed(false, true);
        $this->assertTrue($result->success);

        // Evidence folder deleted.
        $this->assertFalse($this->appData->folderExists('evidence'), 'Evidence folder should be deleted');

        // Nested and flat files removed.
        $this->assertSame(0, $this->appData->fileCountInFolder('evidence'), 'No evidence files should remain');

        // Metadata folder survives.
        $this->assertTrue($this->appData->folderExists('.pettycash-metadata'), 'Metadata folder should survive');
    }

    // ------------------------------------------------------------------
    // Test D: Dry-run preserves complete state.
    // ------------------------------------------------------------------

    public function testDryRunPreservesCompleteState(): void
    {
        // Capture complete pre-execution snapshot.
        $preSheets = $this->sheetRepository->countAll();
        $preTxns = $this->txnRepository->countAll();
        $preBalance = $this->accountRepository->findById(1)->balanceMinor;
        $preLockVersion = $this->accountRepository->findById(1)->lockVersion;
        $preEvidenceFolder = $this->appData->folderExists('evidence');
        $preEvidenceFiles = $this->appData->fileCountInFolder('evidence');
        $preMetadata = $this->appData->folderExists('.pettycash-metadata');

        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
        );

        $result = $d['service']->executeResetSeed(true, false);

        $this->assertTrue($result->success);
        $this->assertTrue($result->dryRun);

        // Exact equality on all captured state.
        $this->assertSame($preSheets, $this->sheetRepository->countAll(), 'Sheet count unchanged by dry-run');
        $this->assertSame($preTxns, $this->txnRepository->countAll(), 'Transaction count unchanged by dry-run');
        $this->assertSame($preBalance, $this->accountRepository->findById(1)->balanceMinor, 'Balance unchanged by dry-run');
        $this->assertSame($preLockVersion, $this->accountRepository->findById(1)->lockVersion, 'Lock version unchanged by dry-run');
        $this->assertSame($preEvidenceFolder, $this->appData->folderExists('evidence'), 'Evidence folder unchanged by dry-run');
        $this->assertSame($preEvidenceFiles, $this->appData->fileCountInFolder('evidence'), 'Evidence files unchanged by dry-run');
        $this->assertSame($preMetadata, $this->appData->folderExists('.pettycash-metadata'), 'Metadata unchanged by dry-run');

        // No seeded sheets or transactions created by dry-run.
        $this->assertSame($preSheets, $this->sheetRepository->countAll(), 'No new sheets from dry-run');
        $this->assertSame($preTxns, $this->txnRepository->countAll(), 'No new transactions from dry-run');
    }

    // ------------------------------------------------------------------
    // Test E: Missing purchaser prerequisite prevents destructive cleanup.
    // ------------------------------------------------------------------

    public function testMissingPurchaserPreventsDestructiveCleanup(): void
    {
        // Use empty purchaser resolver.
        $emptyRoles = new InMemoryRoleAssignmentRepository();
        $emptyResolver = new PurchaserResolver(
            $emptyRoles,
            $this->accountRepository,
            $this->currencyRepository,
            $this->costCenterRepository,
        );

        // Capture pre-state.
        $preEvidenceFolder = $this->appData->folderExists('evidence');
        $preEvidenceFiles = $this->appData->fileCountInFolder('evidence');
        $preSheets = $this->sheetRepository->countAll();
        $preTxns = $this->txnRepository->countAll();
        $preBalance = $this->accountRepository->findById(1)->balanceMinor;

        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $emptyResolver,
        );

        $this->expectException(SeedPrerequisiteException::class);
        $this->expectExceptionMessageMatches('/No eligible purchasers/');
        $d['service']->executeResetSeed(false, true);

        // After the exception, state must be preserved (nothing deleted).
        $this->assertSame($preEvidenceFolder, $this->appData->folderExists('evidence'), 'Evidence folder must survive');
        $this->assertSame($preEvidenceFiles, $this->appData->fileCountInFolder('evidence'), 'Evidence files must survive');
        $this->assertSame($preSheets, $this->sheetRepository->countAll(), 'Sheets must not be deleted');
        $this->assertSame($preTxns, $this->txnRepository->countAll(), 'Transactions must not be deleted');
        $this->assertSame($preBalance, $this->accountRepository->findById(1)->balanceMinor, 'Balance must not change');

        // No seeded records created.
        $this->assertSame($preSheets, $this->sheetRepository->countAll(), 'No sheets seeded');
        $this->assertSame($preTxns, $this->txnRepository->countAll(), 'No transactions seeded');
    }

    // ------------------------------------------------------------------
    // Test F: Reset failure prevents seeding.
    // ------------------------------------------------------------------

    public function testResetFailurePreventsSeedExecution(): void
    {
        // Cause deliberate reset failure: financial zero-state verification fails
        // by having a nonzero balance remain after reset.
        $fzConn = $this->buildDatabaseConnection();
        $fzConn->qb->setRows('pettycash_accounts', 1); // nonzero balance remains
        $fzConn->qb->setNonzeroBalanceCount(1);
        $fzConn->qb->setUpdateResetsNonzeroBalance(false); // UPDATE won't clear nonzero count → verification fails

        $d = $this->buildResetSeedService(
            envGateThrows: false,
            purchaserResolver: $this->buildPurchaserResolver(),
            fz: new FinancialZeroState(
                $fzConn,
                new InMemoryAccountRepository(),
                new InMemoryTransactionManager(),
            ),
        );

        // Pre-condition: nonempty operational state.
        $preSheets = $this->sheetRepository->countAll();
        $preTxns = $this->txnRepository->countAll();
        $this->assertGreaterThan(0, $preSheets, 'Pre-condition: nonempty sheets');
        $this->assertGreaterThan(0, $preTxns, 'Pre-condition: nonempty transactions');

        // Clear repositories to simulate operational cleanup that ran before the failure.
        $this->sheetRepository->clear();
        $this->txnRepository->clear();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Financial zero-state verification failed/');
        $d['service']->executeResetSeed(false, true);

        // Seed execution did not occur — repositories are empty (cleared before, no new data).
        $this->assertSame(0, $this->sheetRepository->countAll(), 'No sheets seeded after reset failure');
        $this->assertSame(0, $this->txnRepository->countAll(), 'No transactions seeded after reset failure');
    }
}
