<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

require_once __DIR__ . '/../../../TestDoubles/OcpInterfaceStubs.php';

use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Application\ResetSeed\DeterministicSeeder;
use OCA\PettyCash\Application\ResetSeed\PurchaserResolver;
use OCA\PettyCash\Application\ResetSeed\SeedOrchestrator;
use OCA\PettyCash\Application\ResetSeed\SeedResult;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAdministratorCheck;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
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
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserSession;
use OCA\PettyCash\Tests\TestDoubles\TestOcpUserManager;
use OCA\PettyCash\Application\Account\AccountAdministrationService;
use OCA\PettyCash\Application\Audit\AuditWriterService;
use OCA\PettyCash\Application\Audit\ConfigurationAuditService;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Application\Configuration\CurrencyService;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Application\ResetSeed\Exception\SeedPrerequisiteException;
use PHPUnit\Framework\TestCase;

/**
 * T028 — `SeedOrchestratorTest`, deterministic seed orchestration.
 *
 * Verifies:
 * - SheetService and TransactionService are required constructor dependencies
 * - SeedResult has expected properties
 * - PurchaserResolver and DeterministicSeeder are used correctly
 * - execute(false) creates 20 sheets and 100 transactions with real dependencies
 */
final class SeedOrchestratorTest extends TestCase
{
    public function testSheetServiceAndTransactionServiceAreRequired(): void
    {
        $purchaserResolver = new PurchaserResolver(
            $this->createMock(RoleAssignmentRepository::class),
            $this->createMock(AccountRepository::class),
            $this->createMock(CurrencyRepository::class),
            $this->createMock(CostCenterRepository::class),
        );
        $deterministicSeeder = new DeterministicSeeder(
            $this->createMock(CostCenterRepository::class),
            $this->createMock(ExpenseTypeRepository::class),
        );

        $this->expectException(\TypeError::class);
        new SeedOrchestrator(
            $purchaserResolver,
            $deterministicSeeder,
            null,
            null,
            null,
            null,
            null,
        );
    }

    public function testTransactionServiceIsRequired(): void
    {
        $this->expectException(\TypeError::class);
        new SeedOrchestrator(
            new PurchaserResolver(
                $this->createMock(RoleAssignmentRepository::class),
                $this->createMock(AccountRepository::class),
                $this->createMock(CurrencyRepository::class),
                $this->createMock(CostCenterRepository::class),
            ),
            new DeterministicSeeder(
                $this->createMock(CostCenterRepository::class),
                $this->createMock(ExpenseTypeRepository::class),
            ),
            null,
            null,
            null,
            null,
            null,
        );
    }

    public function testSeedResultHasExpectedProperties(): void
    {
        $result = new SeedResult(
            sheetsPlanned: 20,
            transactionsPlanned: 100,
            sheetsCreated: 20,
            transactionsCreated: 100,
            dryRun: true,
        );

        $this->assertSame(20, $result->sheetsPlanned);
        $this->assertSame(100, $result->transactionsPlanned);
        $this->assertSame(20, $result->sheetsCreated);
        $this->assertSame(100, $result->transactionsCreated);
        $this->assertTrue($result->dryRun);
    }

    public function testPurchaserResolverIsInstantiable(): void
    {
        $resolver = new PurchaserResolver(
            $this->createMock(RoleAssignmentRepository::class),
            $this->createMock(AccountRepository::class),
            $this->createMock(CurrencyRepository::class),
            $this->createMock(CostCenterRepository::class),
        );

        $this->assertInstanceOf(PurchaserResolver::class, $resolver);
    }

    public function testDeterministicSeederIsInstantiable(): void
    {
        $seeder = new DeterministicSeeder(
            $this->createMock(CostCenterRepository::class),
            $this->createMock(ExpenseTypeRepository::class),
        );

        $this->assertSame('Dev Reset Seed · Sheet 1', $seeder->getSheetTitle(0));
        $this->assertSame('Dev Reset Seed · Sheet 20', $seeder->getSheetTitle(19));
    }

    // ------------------------------------------------------------------
    // New: execute(false) with real dependencies
    // ------------------------------------------------------------------

    public function testExecuteCreatesSheetsAndTransactions(): void
    {
        $roles = new InMemoryRoleAssignmentRepository();
        $accounts = new InMemoryAccountRepository();
        $currencies = new InMemoryCurrencyRepository();
        $costCenters = new InMemoryCostCenterRepository();

        $roles->save(\OCA\PettyCash\Domain\Configuration\RoleAssignment::create(
            'pettycash-e2e',
            Role::Purchaser,
            null,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));
        // Cost center manager role for authorized cost center access
        $roles->save(\OCA\PettyCash\Domain\Configuration\RoleAssignment::create(
            'pettycash-e2e',
            Role::CostCenterManager,
            1,
            new \DateTimeImmutable('2026-01-01'),
            null
        ));

        $currency = Currency::create('IRR', 'Iranian Rial', 0);
        $account = PettyCashAccount::create('acc-1', 'pettycash-e2e', $currency);
        $account->dbId = 1;
        $accounts->save($account);

        $costCenter = $costCenters->findByCode('CC001');
        $costCenter->publicId = 'cc-001';

        $purchaserResolver = new PurchaserResolver($roles, $accounts, $currencies, $costCenters);
        $seeder = new DeterministicSeeder($costCenters, new InMemoryExpenseTypeRepository());

        $sheetRepository = new InMemoryExpenseSheetRepository();
        $currentUser = new InMemoryCurrentUser('pettycash-e2e');
        $tm = new InMemoryTransactionManager();
        $sharedAdvisoryLockDir = sys_get_temp_dir() . '/pettycash-test-' . uniqid('', true);
        @mkdir($sharedAdvisoryLockDir, 0777, true);
        $sharedAdvisoryLock = new SharedAdvisoryLock($sharedAdvisoryLockDir);

        $auditWriter = new InMemoryAuditWriter();
        $auditEventRepo = new InMemoryAuditEventRepository();
        $configAudit = new ConfigurationAuditService($auditWriter, $tm);
        $currencyService = new CurrencyService($currencies, new InMemoryAdministratorCheck(), $configAudit, $accounts);
        $accountAdmin = new AccountAdministrationService($accounts, $currencyService, $auditWriter);

        $sheetService = new SheetService(
            $sheetRepository,
            $accounts,
            $currentUser,
            $tm,
            $accountAdmin,
            $sharedAdvisoryLock,
        );

        $txnRepository = new InMemoryExpenseTransactionRepository();
        $revisionRepository = new InMemoryTransactionRevisionRepository();
        $evidenceRepository = new \OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository();
        $fileStore = new InMemoryPrivateFileStore();

        $userDirectory = new InMemoryUserDirectory();
        $txnAuditWriter = new AuditWriterService(
            $auditEventRepo,
            $currentUser,
            $userDirectory,
            $auditEventRepo,
        );

        $commandResultRepo = new InMemoryCommandResultRepository();
        $idempotencyService = new IdempotencyService($commandResultRepo);

        $transactionService = new TransactionService(
            $sheetRepository,
            $txnRepository,
            $revisionRepository,
            $costCenters,
            new InMemoryExpenseTypeRepository(),
            $evidenceRepository,
            $fileStore,
            $currentUser,
            $tm,
            $txnAuditWriter,
            $idempotencyService,
            $sharedAdvisoryLock,
        );

        $orchestrator = new SeedOrchestrator(
            $purchaserResolver,
            $seeder,
            $sheetService,
            $transactionService,
            new TestOcpUserSession(),
            new TestOcpUserManager(),
            $tm,
        );

        $result = $orchestrator->execute(false);

        $this->assertFalse($result->dryRun);
        $this->assertSame(20, $result->sheetsCreated);
        $this->assertSame(100, $result->transactionsCreated);
        $this->assertCount(20, $result->sheetReports);

        $sheetCount = $sheetRepository->countAll();
        $this->assertSame(20, $sheetCount, 'Expected 20 cost sheets');

        $txnCount = $txnRepository->countAll();
        $this->assertSame(100, $txnCount, 'Expected 100 transactions');

        $openSheets = $sheetRepository->findByStatus(\OCA\PettyCash\Domain\Workflow\SheetStatus::Open);
        $this->assertSame(20, count($openSheets), 'All sheets should be OPEN');

        $draftTxns = $txnRepository->findByStageAndStatus(
            \OCA\PettyCash\Domain\Workflow\WorkflowStage::Draft,
            \OCA\PettyCash\Domain\Workflow\TransactionStatus::Draft
        );
        $this->assertSame(100, count($draftTxns), 'All transactions should be DRAFT');

        foreach ($openSheets as $sheet) {
            $sheetTxns = $txnRepository->findBySheetId($sheet->dbId ?? 0);
            $this->assertSame(5, count($sheetTxns), "Sheet {$sheet->id} should have 5 transactions");
        }
    }

    public function testExecuteThrowsWhenNoPurchasers(): void
    {
        $roles = new InMemoryRoleAssignmentRepository();
        $accounts = new InMemoryAccountRepository();
        $currencies = new InMemoryCurrencyRepository();
        $costCenters = new InMemoryCostCenterRepository();

        $purchaserResolver = new PurchaserResolver($roles, $accounts, $currencies, $costCenters);
        $seeder = new DeterministicSeeder($costCenters, new InMemoryExpenseTypeRepository());

        $sheetRepository = new InMemoryExpenseSheetRepository();
        $currentUser = new InMemoryCurrentUser('pettycash-e2e');
        $tm = new InMemoryTransactionManager();
        $sharedAdvisoryLockDir = sys_get_temp_dir() . '/pettycash-test-' . uniqid('', true);
        @mkdir($sharedAdvisoryLockDir, 0777, true);
        $sharedAdvisoryLock = new SharedAdvisoryLock($sharedAdvisoryLockDir);

        $auditWriter = new InMemoryAuditWriter();
        $configAudit = new ConfigurationAuditService($auditWriter, $tm);
        $currencyService = new CurrencyService($currencies, new InMemoryAdministratorCheck(), $configAudit, $accounts);
        $accountAdmin = new AccountAdministrationService($accounts, $currencyService, $auditWriter);

        $sheetService = new SheetService(
            $sheetRepository, $accounts, $currentUser, $tm, $accountAdmin, $sharedAdvisoryLock
        );

        $txnRepository = new InMemoryExpenseTransactionRepository();
        $revisionRepository = new InMemoryTransactionRevisionRepository();
        $evidenceRepository = new \OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository();
        $fileStore = new InMemoryPrivateFileStore();
        $userDirectory = new InMemoryUserDirectory();
        $txnAuditWriter = new AuditWriterService(
            new InMemoryAuditEventRepository(), $currentUser, $userDirectory, new InMemoryAuditEventRepository()
        );
        $commandResultRepo = new InMemoryCommandResultRepository();
        $idempotencyService = new IdempotencyService($commandResultRepo);

        $transactionService = new TransactionService(
            $sheetRepository, $txnRepository, $revisionRepository,
            $costCenters, new InMemoryExpenseTypeRepository(),
            $evidenceRepository, $fileStore, $currentUser, $tm,
            $txnAuditWriter, $idempotencyService, $sharedAdvisoryLock,
        );

        $orchestrator = new SeedOrchestrator(
            $purchaserResolver, $seeder, $sheetService, $transactionService,
            new TestOcpUserSession(), new TestOcpUserManager(), $tm,
        );

        $this->expectException(SeedPrerequisiteException::class);
        $orchestrator->execute(false);
    }
}
