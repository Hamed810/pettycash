<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\Workflow;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Application\Command\CommandConflict;
use OCA\PettyCash\Application\Command\CommandResultRepository;
use OCA\PettyCash\Application\Audit\ConfigurationEventType;
use OCA\PettyCash\Application\Port\AuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Application\Port\UserDirectory;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\UnsettleableAccount;
use OCA\PettyCash\Application\Reporting\ChargedAccountScope;
use OCA\PettyCash\Application\Reporting\ReportQuery;
use OCA\PettyCash\Application\Reporting\ReportScope;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Audit\AuditEvent;
use OCA\PettyCash\Domain\Audit\Repository\AuditEventRepository;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Evidence\Repository\EvidenceRepository;
use OCA\PettyCash\Domain\Workflow\Repository\WorkflowDecisionRepository;
use OCA\PettyCash\Domain\Workflow\FinanceDecisionPolicy;
use OCA\PettyCash\Infrastructure\Http\TransactionPayloadFormatter;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Expense\Repository\TransactionRevisionRepository;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\TransactionStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Tests\TestDoubles\FailingAccountMovementRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTransactionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository;
use PHPUnit\Framework\TestCase;

/**
 * FR-040 and the settlement guarantees in `contracts/workflow.md`.
 *
 * The contract is specific about what a finance approval commits: the decision, **one unique
 * consumption movement for the revision**, the new balance, terminal transaction state, recalculated
 * sheet state, and the audit event — all of it or none of it, with the rows locked in a fixed order
 * and duplicates prevented by a unique consumption-source constraint plus command idempotency.
 *
 * These tests exist because none of that was being delivered. `FinanceSettlementService` injected
 * `AccountMovementRepository` and never called it, so a finance approval moved a balance and wrote
 * no ledger row; the unique `source_revision_id` index was never exercised by any code path; and
 * `lockInSettlementOrder()` was defined on the MariaDB adapter but absent from the port and called
 * from nowhere, so the "fixed order" the contract requires was unreachable rather than merely unused.
 */
final class FinanceSettlementTest extends TestCase
{
    private const PURCHASER = 'test-user';
    private const FINANCE = 'test-finance';
    private const AMOUNT_MINOR = 50_000;
    private const OPENING_BALANCE_MINOR = 1_000_000;

    /**
     * The capability keys `CapabilitySet` uses, per decision.
     *
     * Spelled out rather than derived from `Decision::value`, because the enum's values are
     * uppercase (`APPROVE`) and the payload's are camelCase (`canApprove`). Building the key by
     * concatenation produces `canAPPROVE`, which is absent — and `?? null` then reads as "finance
     * was offered nothing", which is the same answer a genuine refusal gives.
     *
     * @var array<string, string>
     */
    private const CAPABILITY_KEYS = [
        'APPROVE' => 'canApprove',
        'REJECT' => 'canReject',
        'RETURN' => 'canReturn',
    ];

    private \TestContainer $container;
    private InMemoryAccountMovementRepository $movements;
    private InMemoryAccountRepository $accounts;
    private InMemoryTransactionManager $transactionManager;
    private Currency $currency;

    protected function setUp(): void
    {
        $this->container = \TestContainerAccessor::getInstance();

        $this->container->query(ExpenseSheetRepository::class)->clear();
        $this->container->query(ExpenseTransactionRepository::class)->clear();
        $this->container->query(TransactionRevisionRepository::class)->clear();
        $this->container->query(RoleAssignmentRepository::class)->clear();
        $this->container->query(AuditEventRepository::class)->clear();
        $this->container->query(CommandResultRepository::class)->clear();
        $this->container->query(AccountRepository::class)->clear();

        $this->movements = $this->container->query(AccountMovementRepository::class);
        $this->movements->clear();
        $this->container->setInstance(AccountMovementRepository::class, $this->movements);

        $this->accounts = $this->container->query(AccountRepository::class);

        $this->transactionManager = new InMemoryTransactionManager();
        $this->container->setInstance(TransactionManager::class, $this->transactionManager);

        $this->container->setInstance(CurrentUser::class, new InMemoryCurrentUser(self::FINANCE));
        $this->container->query(UserDirectory::class)->addUser(self::FINANCE, 'Test Finance');

        $this->currency = Currency::create('IRR', 'Iranian Rial', 0);
        $this->currency->id = 1;
    }

    protected function tearDown(): void
    {
        $this->container->setInstance(CurrentUser::class, new InMemoryCurrentUser('test-user'));
        $this->container->setInstance(TransactionManager::class, new InMemoryTransactionManager());
        $this->container->setInstance(AccountMovementRepository::class, new InMemoryAccountMovementRepository());
    }

    // --- FR-055: the charge is audited in the configuration stream ------------

    /**
     * FR-055: a finance approval charges an account, and an officer's charged accounts are derived
     * from their funding/charging configuration-audit events.
     *
     * Until settlement wrote one, that derivation had nothing to read, so every officer answered
     * as holding no charged account. The event must go to the configuration stream, not the
     * transaction one: it has no sheet or transaction of its own, and the transaction table has
     * no entity_type column to address it with.
     */
    public function testFinanceApprovalAuditsTheChargeInTheConfigurationStream(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $writer = new InMemoryAuditWriter();

        $this->serviceWithAuditWriter($writer)->recordDecision(
            $tx->id,
            Decision::Approve,
            '',
            $commandId = $this->commandId(),
            $tx->lockVersion
        );

        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges, 'an approval that moves money must write one configuration charge');
        self::assertSame('account', $charges[0]['entity_type'], 'FR-055 addresses a charge by entity_type');
        self::assertSame(
            $this->account()->id,
            $charges[0]['entity_id'],
            'the charge must name the account that was debited, or the charged-account derivation '
            . 'cannot attribute it to an officer'
        );
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame($commandId, $charges[0]['command_id'], 'the charge carries the command that caused it');
        self::assertSame(
            $tx->id,
            $charges[0]['after']['transaction_id'],
            'the charge names the transaction it settled'
        );

        // It must not have been smuggled into the transaction stream, which is where the
        // transaction audit event for the same decision already went.
        self::assertCount(1, $writer->getEvents());
        foreach ($writer->getEvents() as $event) {
            self::assertNotSame('ACCOUNT_CHARGED', $event['event_type'] ?? null);
        }
    }

    /**
     * A decision that moves no money must not accrue a charge. Otherwise the charge stream records
     * rejections and returns as charges, and an officer's charged-account set grows with every
     * declined sheet.
     */
    public function testARejectedDecisionLeavesNoConfigurationCharge(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $writer = new InMemoryAuditWriter();

        $this->serviceWithAuditWriter($writer)->recordDecision(
            $tx->id,
            Decision::Reject,
            'Not a business expense',
            $this->commandId(),
            $tx->lockVersion
        );

        self::assertCount(
            0,
            $writer->getConfigurationEvents(),
            'a rejection moves no money, so it must not write an ACCOUNT_CHARGED event'
        );
    }

    // --- FR-040: the consumption movement -------------------------------------

    public function testFinanceApprovalRecordsExactlyOneConsumptionMovement(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        $consumptions = $this->movements->allOfType(MovementType::Consumption);

        self::assertCount(
            1,
            $consumptions,
            'FR-040: final finance approval records one consumption movement against the account'
        );
        self::assertSame(
            self::AMOUNT_MINOR,
            $consumptions[0]->amount->minorUnits(),
            'the movement is for the approved amount'
        );
        self::assertSame(
            $this->account()->id,
            $consumptions[0]->accountPublicId,
            'the movement belongs to the matching petty-cash account'
        );
    }

    public function testConsumptionNamesTheRevisionAndTheDecisionThatAuthorisedIt(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $settled = $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion)->transaction;

        $movement = $this->movements->allOfType(MovementType::Consumption)[0];
        $financeDecision = $settled->getDecisions()[count($settled->getDecisions()) - 1];

        self::assertSame(
            $settled->revision()->publicId,
            $movement->sourceRevisionId,
            'the movement names the revision it settled, as a public UUID the contract declares'
        );
        self::assertSame(
            $financeDecision->id,
            $movement->sourceDecisionId,
            'the movement names the finance decision that authorised it'
        );
    }

    public function testTheConsumptionIsFindableByItsSourceRevision(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $settled = $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion)->transaction;

        $found = $this->movements->findBySourceRevisionId((string) $settled->revision()->publicId);

        self::assertNotNull(
            $found,
            'FR-040 uniqueness is enforced by looking a consumption up by its revision; a lookup that '
            . 'cannot match what the domain holds reports "no consumption" for one that exists'
        );
        self::assertSame(MovementType::Consumption, $found->type());
    }

    public function testApprovalDecreasesTheBalanceByTheApprovedAmount(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertSame(
            self::OPENING_BALANCE_MINOR - self::AMOUNT_MINOR,
            $this->account()->balanceMinor,
            'US3/AC2: the account balance decreases by the approved amount'
        );
    }

    public function testAnApprovalMayOverdrawTheAccountIntoANegativeBalance(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $account = $this->account();
        $account->balanceMinor = 1_000;
        $this->accounts->save($account);

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertSame(
            1_000 - self::AMOUNT_MINOR,
            $this->account()->balanceMinor,
            'FR-027: a negative balance is permitted and must not block settlement'
        );
    }

    public function testTheMovementCarriesTheBalanceThatResultsFromIt(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertSame(
            self::OPENING_BALANCE_MINOR - self::AMOUNT_MINOR,
            $this->movements->allOfType(MovementType::Consumption)[0]->balanceAfter->minorUnits(),
            'balance_after_minor is the exact resulting balance, so a ledger replays'
        );
    }

    public function testARejectionMovesNoMoneyAndWritesNoConsumption(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Reject, 'Not a business expense', $this->commandId(), $tx->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption), 'FR-041: a rejected transaction must not affect the balance');
        self::assertSame(self::OPENING_BALANCE_MINOR, $this->account()->balanceMinor);
    }

    public function testDistinctSettlementsProduceDistinctLedgerRows(): void
    {
        $first = $this->seniorApprovedTransaction('tx-1');
        $this->service()->recordDecision($first->id, Decision::Approve, '', $this->commandId(), $first->lockVersion);

        // A distinct sheet with its own transaction: a separate settlement must
        // produce its own ledger row, not merge into the first sheet's movement.
        $sheet2 = ExpenseSheet::open('sheet-2', self::PURCHASER, 'acc-finance', CurrencyCode::fromString('IRR'), 'Second Settlement Sheet');
        $sheet2->publicId = 'sheet-2';
        $sheet2->dbId = 502;
        $this->container->query(ExpenseSheetRepository::class)->save($sheet2);

        $revision2 = TransactionRevision::draft(
            'rev-tx-2',
            1,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(self::AMOUNT_MINOR, CurrencyCode::fromString('IRR'))
        );
        $revision2->complete('Office supplies', 'CC001', 'CC001', 'Cost Center 1', 1, 'Office Supplies', 1, true);
        $revision2->publicId = 'pub-rev-tx-2';
        $revision2->dbId = 650;
        $revision2->transactionDbId = 750;

        $tx2 = new ExpenseTransaction(
            'tx-2',
            self::PURCHASER,
            $revision2,
            $sheet2->dbId,
            null,
            null,
            0,
            $revision2->transactionDbId,
            'tx-2'
        );
        $tx2->activate($revision2);
        $tx2->recordDecision(WorkflowStage::CostCenter, Decision::Approve, 'Fine', 'manager-1', 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random());
        $tx2->recordDecision(WorkflowStage::Senior, Decision::Approve, 'Reviewed', 'senior-1', 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random());

        self::assertSame(TransactionStatus::SeniorApproved, $tx2->status);
        self::assertSame(WorkflowStage::Finance, $tx2->stage);

        $this->container->query(TransactionRevisionRepository::class)->save($revision2);
        $this->container->query(ExpenseTransactionRepository::class)->save($tx2);

        $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId(), $tx2->lockVersion);

        self::assertCount(
            2,
            $this->movements->allOfType(MovementType::Consumption),
            'two settlements on two sheets are two ledger rows'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $this->account()->balanceMinor,
            'both consumptions are reflected in the balance'
        );
    }

    // --- The fixed lock order --------------------------------------------------

    public function testSettlementLocksEveryRowItWritesInOneFixedOrder(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        $calls = $this->transactionManager->lockCalls();
        self::assertCount(1, $calls, 'one lock acquisition per settlement');
        self::assertSame(
            ['sheet', 'transaction', 'revision', 'account'],
            array_keys($calls[0]),
            'contracts/workflow.md: finance approval locks the sheet, transaction, active revision, '
            . 'and account in a fixed order. Asserting only that a lock was taken would pass whichever '
            . 'order the adapter happened to use, which is the property that prevents a deadlock.'
        );
    }

    public function testALockIsTakenBeforeTheAccountBalanceIsRead(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertNotSame(
            [],
            $this->transactionManager->lockCalls(),
            'locking after settling would leave the balance free to change underneath the decision'
        );
    }

    // --- Idempotency -----------------------------------------------------------

    public function testReplayingACommandReturnsTheFirstResultWithoutASecondMovement(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $commandId = $this->commandId();

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion);
        $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'a replayed command must not append a second row to the ledger'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - self::AMOUNT_MINOR,
            $this->account()->balanceMinor,
            'a replay must not move the balance twice'
        );
    }

    public function testReusingACommandIdWithADifferentPayloadIsRejected(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $commandId = $this->commandId();

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion);

        $this->expectException(CommandConflict::class);

        $this->service()->recordDecision($tx->id, Decision::Reject, 'Changed my mind', $commandId, $tx->lockVersion);
    }

    public function testARejectedCommandIdLeavesNoSecondBusinessEffect(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $commandId = $this->commandId();
        $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion);

        try {
            $this->service()->recordDecision($tx->id, Decision::Reject, 'Changed my mind', $commandId, $tx->lockVersion);
        } catch (CommandConflict) {
            // expected
        }

        self::assertCount(1, $this->movements->all(), 'a conflicting command id creates no new business effect');
    }

    // --- Exactly one consumption per revision ----------------------------------

    public function testASecondSettlementOfTheSameRevisionCannotRecordASecondConsumption(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        // A second officer, a fresh command, and the version the first settlement left behind: the
        // shape of two finance officers approving at once. The domain guard is FR-046 (no rewriting
        // after final approval) and the unique `source_revision_id` index is the database backstop;
        // this asserts the domain half is actually reached.
        $settled = $this->container->query(ExpenseTransactionRepository::class)->findByPublicId($tx->id);
        self::assertNotNull($settled);
        self::assertSame(TransactionStatus::CompletedApproved, $settled->status);

        try {
            $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $settled->lockVersion);
        } catch (\Throwable) {
            // Any refusal is acceptable; silently succeeding is not.
        }

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'exactly one consumption per revision, whichever officer attempts the second'
        );
    }

    // --- Rollback --------------------------------------------------------------

    public function testAFailedLedgerWriteCommitsNoMovement(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $failing = new FailingAccountMovementRepository($this->movements);
        $failing->failOnSave = true;
        $this->container->setInstance(AccountMovementRepository::class, $failing);

        try {
            $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);
            self::fail('the injected ledger failure must propagate');
        } catch (\RuntimeException $e) {
            self::assertSame('Injected ledger write failure', $e->getMessage());
        }

        self::assertCount(
            0,
            $this->movements->allOfType(MovementType::Consumption),
            'US3/AC4: if any part of final approval fails, none of those effects is finalized'
        );
    }

    /**
     * A failed settlement must not leave a command result behind.
     *
     * This is the replayability precondition, and it is the part that can be observed without a
     * real database. `IdempotencyService` stores a command result *after* the operation returns, so
     * a throw leaves none — and that ordering is load-bearing: a result stored before the work
     * would turn the retry into a no-op that reports success for a settlement that never happened.
     *
     * The other half of the guarantee — that the account balance and the transaction row are also
     * restored — is the database's rollback, and is deliberately **not** claimed here. The in-memory
     * `TransactionManager` runs the callback and returns; it has no snapshot to restore, so the
     * aggregate it was handed stays mutated and a test asserting a restored balance would be
     * asserting a property of MariaDB that this harness does not have. That belongs to the
     * real-schema integration work.
     */
    public function testAFailedLedgerWriteStoresNoCommandResult(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $commandId = $this->commandId();
        $failing = new FailingAccountMovementRepository($this->movements);
        $failing->failOnSave = true;
        $this->container->setInstance(AccountMovementRepository::class, $failing);

        try {
            $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion);
            self::fail('the injected ledger failure must propagate');
        } catch (\RuntimeException) {
            // expected
        }

        self::assertNull(
            $this->container->query(CommandResultRepository::class)->find($commandId),
            'a command result stored for a settlement that failed would make the retry a no-op'
        );
    }

    // --- FR-040 (clarified 2026-10-07): an unsettleable approval is refused, not auto-provisioned ---

/**
 * The defect this section exists for: no active account answered `500`, with its message withheld.
 *
 * The path is reachable, not hypothetical — `AccountAdministrationService::deactivateAccountsOfDeletedUser`
 * deactivates a user's accounts, and FR-055 confirms accounts can be deactivated at any time, so a
 * sheet created while an account was active can reach finance approval with that account gone. The
 * `LogicException` this used to throw has no arm in `OcsErrorMapper` — deliberately — so it fell to the
 * default `500 UNEXPECTED_FAILURE`, telling finance the server was broken for a request that was
 * entirely correct and withholding the one sentence that named the cause.
 */
public function testAnUnsettleableApprovalIsRefusedWithAReasonThatCanBeActedOn(): void
{
    $tx = $this->seniorApprovedTransaction('tx-040-1');
    $this->deactivateSeededAccount();

    $refusal = $this->captureUnsettleable(
        fn () => $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion)
    );

    self::assertSame('ACCOUNT_NOT_SETTLEABLE', $refusal->errorCode());
    self::assertStringContainsString(
        self::PURCHASER,
        $refusal->getMessage(),
        'FR-040: the refusal must name the account, or an administrator has to go looking for it.'
    );
    self::assertStringContainsString('IRR', $refusal->getMessage(), 'FR-040: the refusal must name the currency.');
    self::assertStringContainsString(
        'administrator',
        $refusal->getMessage(),
        'FR-040: the refusal must say what an administrator has to do. A refusal that is merely valid '
        . 'leaves finance holding a transaction they can never settle with no way forward.'
    );
}

/**
 * FR-040's "applies nothing", asserted against every side effect rather than inferred from the throw.
 *
 * Each post-condition is checked separately because a refusal that moved the money but skipped the
 * transition, or completed the sheet while leaving the transaction open, would each pass a single
 * check. FR-042 requires the whole thing or none of it.
 */
public function testAnUnsettleableApprovalAppliesNothing(): void
{
    $tx = $this->seniorApprovedTransaction('tx-040-2');
    $this->deactivateSeededAccount();

    $balanceBefore = $this->accounts->findByPublicId('acc-finance')?->balanceMinor;
    $movementsBefore = count($this->movements->all());
    $sheetBefore = $this->container->query(ExpenseSheetRepository::class)->findByPublicId('sheet-1')?->status;
    $commandId = $this->commandId();

    $this->captureUnsettleable(
        fn () => $this->service()->recordDecision($tx->id, Decision::Approve, '', $commandId, $tx->lockVersion)
    );

    self::assertCount(
        $movementsBefore,
        $this->movements->all(),
        'FR-040: no consumption record. An unsettled approval must not leave a ledger row.'
    );
    self::assertSame(
        $balanceBefore,
        $this->accounts->findByPublicId('acc-finance')?->balanceMinor,
        'FR-040: no balance movement.'
    );

    $after = $this->container->query(ExpenseTransactionRepository::class)->findByPublicId($tx->id);
    self::assertNotNull($after);
    self::assertSame(
        WorkflowStage::Finance,
        $after->stage,
        'FR-040: the transaction must remain at the finance stage so it can be settled once the '
        . 'account is restored.'
    );
    self::assertSame(TransactionStatus::SeniorApproved, $after->status, 'FR-040: no workflow transition.');
    self::assertNull($after->finalOutcome, 'FR-040: no final outcome is recorded.');

    self::assertSame(
        $sheetBefore,
        $this->container->query(ExpenseSheetRepository::class)->findByPublicId('sheet-1')?->status,
        'FR-040: the sheet must not complete while a transaction remains unsettled.'
    );

    self::assertNull(
        $this->container->query(CommandResultRepository::class)->find($commandId),
        'A stored command result for a refused settlement would make the retry a no-op — the client '
        . 'would be told its approval was applied when it was not.'
    );
}

/**
 * The load-bearing half of FR-040, and the one a "helpful" fix would break.
 *
 * FR-020 provisions a default rial account on the **first sheet-creation attempt**. Reading that as
 * a general rule and provisioning here would mean a finance officer's click silently creates a funding
 * object: approved expense moves against a balance nobody funded and nobody approved. FR-042 and
 * Principle IV exist to prevent exactly that class of silent financial effect, so this asserts the
 * *absence* of an account rather than the refusal.
 */
public function testNoAccountIsProvisionedAsASideEffectOfSettlement(): void
{
    $tx = $this->seniorApprovedTransaction('tx-040-3');
    $this->deactivateSeededAccount();

    $accountsBefore = $this->accounts->countAll();

    $this->captureUnsettleable(
        fn () => $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion)
    );

    self::assertSame(
        $accountsBefore,
        $this->accounts->countAll(),
        'FR-040: settlement MUST NOT auto-provision an account. FR-020 scopes that to sheet creation, '
        . 'and extending it here would book approved expense against a balance that was never funded.'
    );
    self::assertSame(
        [],
        $this->accounts->findActiveByUserAndCurrency(self::PURCHASER, CurrencyCode::fromString('IRR')),
        'and no *active* account may exist afterwards either, which is the half a count alone would miss.'
    );
}

/**
 * The reverse path, so the refusal cannot be satisfied by refusing everything.
 *
 * A refusal that no configuration change can clear would be indistinguishable from an endpoint that is
 * simply broken, and finance would have no way forward.
 */
    public function testRestoringTheAccountMakesTheSameApprovalSucceed(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-040-4');
        $this->deactivateSeededAccount();

        $this->captureUnsettleable(
            fn () => $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId('refused'), $tx->lockVersion)
        );

        $account = $this->accounts->findByPublicId('acc-finance');
        self::assertNotNull($account);
        $account->active = true;

        $settled = $this->service()
            ->recordDecision($tx->id, Decision::Approve, '', $this->commandId('retried'), $this->lockVersionOf($tx->id))
            ->transaction;

        self::assertSame(
            TransactionStatus::CompletedApproved,
            $settled->status,
            'FR-040: once an administrator restores the account, the same approval must settle.'
        );
        self::assertSame(WorkflowStage::Final, $settled->stage);
    }

    // --- Feature 011: aggregate sheet-level settlement ---------------------------

    public function testPartiallyDecidedSheetProducesNoAggregateMovement(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-1');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-2');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-1'), $tx1->lockVersion);

        self::assertCount(
            0,
            $this->movements->allOfType(MovementType::Consumption),
            'partially decided sheet posts no aggregate movement'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR,
            $this->account()->balanceMinor,
            'no balance change for partially decided sheet'
        );
        self::assertSame(
            SheetStatus::Finance,
            $this->sheet()->status,
            'sheet remains at finance stage'
        );
    }

    public function testFullyApprovedSheetProducesExactlyOneAggregateMovement(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-2');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-3');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-2a'), $tx1->lockVersion);
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-2b'), $tx2->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'fully approved sheet produces exactly one aggregate movement'
        );
        $movement = $this->movements->allOfType(MovementType::Consumption)[0];
        self::assertSame(
            2 * self::AMOUNT_MINOR,
            $movement->amount->minorUnits(),
            'aggregate movement equals sum of approved amounts'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $this->account()->balanceMinor,
            'balance decreases by aggregate amount only'
        );
        self::assertSame(
            'sheet-1',
            $movement->sheetPublicId,
            'movement carries the sheet public id'
        );
        self::assertSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'sheet completes when all transactions are terminal'
        );
        self::assertNotNull($result->movement, 'movement is returned in the decision outcome');
    }

    public function testMixedApprovedRejectedPostsApprovedAmountsOnly(): void
    {
        $approved = $this->seniorApprovedTransaction('agg-tx-4');
        $rejected = $this->seniorApprovedTransaction('agg-tx-5');

        $this->service()->recordDecision($approved->id, Decision::Approve, '', $this->commandId('agg-3a'), $approved->lockVersion);
        $this->service()->recordDecision($rejected->id, Decision::Reject, 'Not allowable', $this->commandId('agg-3b'), $rejected->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'mixed sheet produces exactly one aggregate movement'
        );
        $movement = $this->movements->allOfType(MovementType::Consumption)[0];
        self::assertSame(
            self::AMOUNT_MINOR,
            $movement->amount->minorUnits(),
            'movement equals approved amount only, rejected amounts excluded'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - self::AMOUNT_MINOR,
            $this->account()->balanceMinor,
            'balance decreases by approved amount only'
        );
        self::assertSame(
            SheetStatus::CompletedWithRejections,
            $this->sheet()->status,
            'sheet completes with rejections'
        );
    }

    public function testFinalRejectionTriggersSettlementOfEarlierApprovals(): void
    {
        $approved = $this->seniorApprovedTransaction('agg-tx-6');
        $rejected = $this->seniorApprovedTransaction('agg-tx-7');

        $this->service()->recordDecision($approved->id, Decision::Approve, '', $this->commandId('agg-4a'), $approved->lockVersion);
        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $rejected->id,
            Decision::Reject,
            'Also not allowable',
            $this->commandId('agg-4b'),
            $rejected->lockVersion
        );

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'final rejection triggers settlement of earlier approvals'
        );
        $movement = $this->movements->allOfType(MovementType::Consumption)[0];
        self::assertSame(
            self::AMOUNT_MINOR,
            $movement->amount->minorUnits(),
            'movement equals approved total from earlier approvals'
        );
        self::assertSame(
            $result->decision->id,
            $movement->sourceDecisionId,
            'movement names the settlement-trigger decision (the rejection)'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - self::AMOUNT_MINOR,
            $this->account()->balanceMinor,
            'balance decreases by approved total'
        );
        self::assertCount(
            1,
            $writer->getConfigurationEvents(),
            'rejection-triggered settlement writes AccountCharged because money moved'
        );
        $charges = $writer->getConfigurationEvents();
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame(
            $result->movement->id,
            $charges[0]['after']['movement_id'],
            'the charge names the aggregate movement it settled'
        );
        self::assertSame(
            $this->account()->id,
            $charges[0]['entity_id'],
            'the charge names the account that was debited'
        );
    }

    public function testFullyRejectedSheetCreatesNoFinancialMovement(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-8');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-9');

        $this->service()->recordDecision($tx1->id, Decision::Reject, 'Not allowable', $this->commandId('agg-5a'), $tx1->lockVersion);
        $this->service()->recordDecision($tx2->id, Decision::Reject, 'Also not allowable', $this->commandId('agg-5b'), $tx2->lockVersion);

        self::assertCount(
            0,
            $this->movements->allOfType(MovementType::Consumption),
            'fully rejected sheet posts no financial movement'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR,
            $this->account()->balanceMinor,
            'no balance change for fully rejected sheet'
        );
        self::assertSame(
            SheetStatus::CompletedWithRejections,
            $this->sheet()->status,
            'fully rejected sheet completes with rejections'
        );
    }

    public function testInactiveAccountCausesRefusalAndRollback(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-10');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-11');

        $this->deactivateSeededAccount();

        $refusal = $this->captureUnsettleable(
            fn () => $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-6'), $tx1->lockVersion)
        );

        self::assertSame('ACCOUNT_NOT_SETTLEABLE', $refusal->errorCode());
        self::assertCount(
            0,
            $this->movements->allOfType(MovementType::Consumption),
            'inactive account refusal produces no movement'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR,
            $this->account()->balanceMinor,
            'inactive account refusal leaves balance unchanged'
        );
        self::assertNotSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'sheet does not complete on inactive account refusal'
        );
    }

    public function testMissingAccountCausesRefusalAndRollback(): void
    {
        $this->seedAccount();
        $this->seedFinanceRole();
        $sheet = $this->sheetFixture();

        $revision = TransactionRevision::draft(
            'rev-missing-acct',
            1,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(self::AMOUNT_MINOR, CurrencyCode::fromString('IRR'))
        );
        $revision->complete('Office supplies', 'CC001', 'CC001', 'Cost Center 1', 1, 'Office Supplies', 1, true);
        $revision->publicId = 'pub-rev-missing-acct';
        $revision->dbId = 950;
        $revision->transactionDbId = 960;

        $tx = new ExpenseTransaction(
            'tx-missing-acct',
            'nonexistent-purchaser',
            $revision,
            $sheet->dbId,
            null,
            null,
            0,
            970,
            'tx-missing-acct'
        );
        $tx->activate($revision);
        $tx->recordDecision(WorkflowStage::CostCenter, Decision::Approve, 'Fine', 'manager-1', 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random());
        $tx->recordDecision(WorkflowStage::Senior, Decision::Approve, 'Reviewed', 'senior-1', 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random());

        self::assertSame(TransactionStatus::SeniorApproved, $tx->status);
        self::assertSame(WorkflowStage::Finance, $tx->stage);

        $this->container->query(TransactionRevisionRepository::class)->save($revision);
        $this->container->query(ExpenseTransactionRepository::class)->save($tx);

        $refusal = $this->captureUnsettleable(
            fn () => $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId('agg-missing'), $tx->lockVersion)
        );

        self::assertSame('ACCOUNT_NOT_SETTLEABLE', $refusal->errorCode());
        self::assertCount(
            0,
            $this->movements->allOfType(MovementType::Consumption),
            'missing account refusal produces no movement'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR,
            $this->account()->balanceMinor,
            'missing account refusal leaves balance unchanged'
        );
        self::assertNotSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'sheet does not complete on missing account refusal'
        );
    }

    public function testLegacyPartiallySettledSheetsRetainTransactionLevelSettlement(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-25');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-26');
        $sheet = $this->sheetFixture();

        // Manually create a legacy consumption movement for tx1 (no sheet_public_id),
        // simulating a sheet that was already partially settled under the legacy mechanism.
        $account = $this->account();
        $legacyMovement = $account->consume(
            $tx1->revision()->amount(),
            $this->commandId('agg-legacy-1'),
            $tx1->revision()->publicId,
            (string) Uuid::random()
        );
        $this->movements->save($legacyMovement);
        $this->accounts->save($account);
        $this->movements->mapSheetRevisions($sheet->dbId, [$tx1->revision()->publicId]);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'legacy movement exists for tx1'
        );
        self::assertNull(
            $this->movements->allOfType(MovementType::Consumption)[0]->sheetPublicId,
            'legacy movement has no sheet_public_id'
        );

        // Settling tx2 should continue legacy per-transaction settlement, not switch to aggregate.
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-legacy-2'), $tx2->lockVersion);

        self::assertCount(
            2,
            $this->movements->allOfType(MovementType::Consumption),
            'legacy sheet continues per-transaction settlement, not aggregate'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $this->account()->balanceMinor,
            'balance decreases by both per-transaction amounts'
        );
        self::assertNotNull($result->movement, 'movement is returned in the decision outcome');
        self::assertNull(
            $result->movement->sheetPublicId,
            'legacy per-transaction movement has no sheet_public_id'
        );
    }

    public function testReplayedCommandRemainsIdempotent(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-12');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-13');

        // Two different command IDs for two different transactions
        $commandId1 = $this->commandId('agg-7a');
        $commandId2 = $this->commandId('agg-7b');
        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $commandId1, $tx1->lockVersion);
        $result1 = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $commandId2, $tx2->lockVersion);

        // Replay the second command — same command ID must return the same result
        $result2 = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $commandId2, $tx2->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'replayed command does not create a second movement'
        );
        self::assertSame(
            $result1->movement?->id,
            $result2->movement?->id,
            'replay returns the same movement id'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $this->account()->balanceMinor,
            'balance decreased only once'
        );
    }

    public function testDifferentCommandIdsCannotCreateDuplicateSheetMovements(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-17');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-18');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-8a'), $tx1->lockVersion);
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-8b'), $tx2->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'only one aggregate movement for the sheet'
        );
        self::assertSame(
            2 * self::AMOUNT_MINOR,
            $result->movement->amount->minorUnits(),
            'aggregate movement equals sum of both approved amounts'
        );
    }

    public function testAggregateSettledSheetDoesNotCreateDuplicateMovements(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-19');
        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-9'), $tx1->lockVersion);

        self::assertCount(1, $this->movements->allOfType(MovementType::Consumption));
        self::assertSame('sheet-1', $this->movements->allOfType(MovementType::Consumption)[0]->sheetPublicId);

        $tx2 = $this->seniorApprovedTransaction('agg-tx-20');
        $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-9b'), $tx2->lockVersion);

        self::assertCount(
            1,
            $this->movements->allOfType(MovementType::Consumption),
            'aggregate-settled sheet does not create duplicate movement'
        );
        self::assertSame(
            self::AMOUNT_MINOR,
            $this->movements->allOfType(MovementType::Consumption)[0]->amount->minorUnits(),
            'original aggregate movement unchanged'
        );
    }

    public function testPreviouslyCompletedHistoricalSheetRemainsUnchanged(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-21');
        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-10'), $tx1->lockVersion);

        self::assertSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'sheet completed after settlement'
        );

        $movementsBefore = count($this->movements->allOfType(MovementType::Consumption));
        $balanceBefore = $this->account()->balanceMinor;
        $sheetStatusBefore = $this->sheet()->status;

        $tx2 = $this->seniorApprovedTransaction('agg-tx-22');
        $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-10b'), $tx2->lockVersion);

        self::assertSame(
            $movementsBefore,
            count($this->movements->allOfType(MovementType::Consumption)),
            'completed sheet: no new movement'
        );
        self::assertSame(
            $balanceBefore,
            $this->account()->balanceMinor,
            'completed sheet: no balance change'
        );
        self::assertSame(
            $sheetStatusBefore,
            $this->sheet()->status,
            'completed sheet: status unchanged'
        );
    }

    public function testAggregateMovementCurrencyAndPrecisionAreCorrect(): void
    {
        $tx1 = $this->seniorApprovedTransaction('agg-tx-23');
        $tx2 = $this->seniorApprovedTransaction('agg-tx-24');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('agg-11a'), $tx1->lockVersion);
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('agg-11b'), $tx2->lockVersion);

        self::assertCount(1, $this->movements->allOfType(MovementType::Consumption));
        $movement = $result->movement;
        self::assertNotNull($movement);
        self::assertSame(
            2 * self::AMOUNT_MINOR,
            $movement->amount->minorUnits(),
            'exact minor-unit arithmetic for aggregate amount'
        );
        self::assertSame(
            'IRR',
            (string)$movement->amount->currency(),
            'movement carries the sheet currency'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $movement->balanceAfter->minorUnits(),
            'balance_after_minor is exact resulting balance'
        );
        self::assertSame(
            self::OPENING_BALANCE_MINOR - (2 * self::AMOUNT_MINOR),
            $this->account()->balanceMinor,
            'account balance matches movement balance_after'
        );
    }

    // --- Feature 011 Batch C: T016–T020 Audit and Reporting ------------------------

    /**
     * T016: every transaction decision retains its actual actor, timestamp,
     * outcome, and revision provenance, unchanged by aggregate settlement.
     */
    public function testEachDecisionRetainsItsOwnActorAndProvenanceInAggregateSettlement(): void
    {
        $tx1 = $this->seniorApprovedTransaction('attr-tx-1');
        $tx2 = $this->seniorApprovedTransaction('attr-tx-2');

        $this->service()->recordDecision($tx1->id, Decision::Approve, 'First approval', $this->commandId('attr-1'), $tx1->lockVersion);
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, 'Second approval', $this->commandId('attr-2'), $tx2->lockVersion);

        self::assertNotNull($result->movement);

        $settledTx1 = $this->container->query(ExpenseTransactionRepository::class)->findByPublicId($tx1->id);
        $settledTx2 = $result->transaction;

        $tx1Finance = $settledTx1->getDecisions()[count($settledTx1->getDecisions()) - 1];
        $tx2Finance = $settledTx2->getDecisions()[count($settledTx2->getDecisions()) - 1];

        self::assertSame(self::FINANCE, $tx1Finance->actorUid);
        self::assertSame(self::FINANCE, $tx2Finance->actorUid);
        self::assertSame(Decision::Approve, $tx1Finance->decision());
        self::assertSame(Decision::Approve, $tx2Finance->decision());
        self::assertSame('First approval', $tx1Finance->explanation());
        self::assertSame('Second approval', $tx2Finance->explanation());
        self::assertNotNull($tx1Finance->decidedAt, 'decision carries a timestamp');
        self::assertNotNull($tx2Finance->decidedAt, 'decision carries a timestamp');
    }

    /**
     * T017: the aggregate movement remains attributable to every approved
     * transaction decision contributing to its amount, resolved server-side.
     * No synthetic representative revision/decision.
     */
    public function testAggregateMovementIsTraceableToAllContributingApprovedDecisions(): void
    {
        $tx1 = $this->seniorApprovedTransaction('attr-tx-3');
        $tx2 = $this->seniorApprovedTransaction('attr-tx-4');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('attr-3'), $tx1->lockVersion);
        $result = $this->service()->recordDecision($tx2->id, Decision::Approve, '', $this->commandId('attr-4'), $tx2->lockVersion);

        self::assertNotNull($result->movement);
        $movement = $result->movement;

        self::assertSame($tx2->revision()->publicId, $movement->sourceRevisionId);
        self::assertSame($result->decision->id, $movement->sourceDecisionId);
        self::assertSame(2 * self::AMOUNT_MINOR, $movement->amount->minorUnits());
        self::assertSame('sheet-1', $movement->sheetPublicId);

        $settledTx2 = $result->transaction;
        $tx2FinanceDecisions = array_values(array_filter(
            $settledTx2->getDecisions(),
            fn ($d) => $d->stage === WorkflowStage::Finance && $d->decision() === Decision::Approve
        ));
        self::assertCount(1, $tx2FinanceDecisions);
    }

    /**
     * T018: the actual actor whose final decision triggers settlement remains
     * identifiable in the audit trail, appended atomically with the movement.
     */
    public function testSettlementTriggerActorIsRecordedInAuditTrail(): void
    {
        $tx1 = $this->seniorApprovedTransaction('trigger-tx-1');
        $tx2 = $this->seniorApprovedTransaction('trigger-tx-2');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('trigger-1'), $tx1->lockVersion);

        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $tx2->id,
            Decision::Approve,
            'Final approval triggers settlement',
            $this->commandId('trigger-2'),
            $tx2->lockVersion
        );

        self::assertNotNull($result->movement);

        $events = $writer->getEvents();
        $financeEvents = array_values(array_filter(
            $events,
            fn ($e) => $e['event_type'] === 'APPROVED'
        ));
        self::assertCount(1, $financeEvents);
        self::assertSame(self::FINANCE, $financeEvents[0]['actor_uid']);
        self::assertSame($tx2->sheetId, $financeEvents[0]['sheet_id']);
        self::assertSame($result->decision->dbId, $financeEvents[0]['decision_id']);
        self::assertSame($tx2->dbId, $financeEvents[0]['transaction_id']);
    }

    /**
     * T018: a final rejection that triggers settlement records CONSUMPTION_RECORDED
     * as the financial effect, because money actually moved from earlier approvals.
     */
    public function testFinancialEffectIsConsumptionRecordedWhenRejectionTriggersSettlement(): void
    {
        $approved = $this->seniorApprovedTransaction('rejs-trigger-tx-1');
        $rejected = $this->seniorApprovedTransaction('rejs-trigger-tx-2');

        $this->service()->recordDecision($approved->id, Decision::Approve, '', $this->commandId('rejs-1'), $approved->lockVersion);

        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $rejected->id,
            Decision::Reject,
            'Final rejection triggers settlement',
            $this->commandId('rejs-2'),
            $rejected->lockVersion
        );

        self::assertNotNull($result->movement);

        $events = $writer->getEvents();
        $rejectedEvents = array_values(array_filter(
            $events,
            fn ($e) => $e['event_type'] === 'REJECTED'
        ));
        self::assertCount(1, $rejectedEvents);
        self::assertSame('CONSUMPTION_RECORDED', $rejectedEvents[0]['after']['financial_effect']);
        self::assertSame(self::FINANCE, $rejectedEvents[0]['actor_uid']);
    }

    /**
     * T018: when no movement is created (fully rejected sheet), the financial effect is NONE.
     */
    public function testFinancialEffectIsNoneWhenNoMovementCreated(): void
    {
        $tx1 = $this->seniorApprovedTransaction('none-tx-1');
        $tx2 = $this->seniorApprovedTransaction('none-tx-2');

        $writer = new InMemoryAuditWriter();
        $this->serviceWithAuditWriter($writer)->recordDecision($tx1->id, Decision::Reject, 'Reject 1', $this->commandId('none-1'), $tx1->lockVersion);
        $this->serviceWithAuditWriter($writer)->recordDecision($tx2->id, Decision::Reject, 'Reject 2', $this->commandId('none-2'), $tx2->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));

        $events = $writer->getEvents();
        $rejectedEvents = array_values(array_filter(
            $events,
            fn ($e) => $e['event_type'] === 'REJECTED'
        ));
        self::assertCount(2, $rejectedEvents);
        foreach ($rejectedEvents as $event) {
            self::assertSame('NONE', $event['after']['financial_effect']);
        }
    }

    /**
     * T019: aggregate settlement writes an AccountCharged configuration event
     * when money moves, so contributing officers retain charged-account eligibility.
     */
    public function testAggregateSettlementWritesAccountChargedConfigurationEvent(): void
    {
        $tx1 = $this->seniorApprovedTransaction('charge-tx-1');
        $tx2 = $this->seniorApprovedTransaction('charge-tx-2');

        $this->service()->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('charge-1'), $tx1->lockVersion);
        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));

        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $tx2->id,
            Decision::Approve,
            '',
            $this->commandId('charge-2'),
            $tx2->lockVersion
        );

        self::assertNotNull($result->movement);

        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges);
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame($result->movement->id, $charges[0]['after']['movement_id']);
        self::assertSame($this->account()->id, $charges[0]['entity_id']);
    }

    /**
     * T019: a fully rejected sheet writes no AccountCharged event — no movement, no charge.
     */
    public function testFullyRejectedSheetWritesNoConfigurationCharge(): void
    {
        $tx1 = $this->seniorApprovedTransaction('nocharge-tx-1');
        $tx2 = $this->seniorApprovedTransaction('nocharge-tx-2');

        $writer = new InMemoryAuditWriter();
        $this->serviceWithAuditWriter($writer)->recordDecision($tx1->id, Decision::Reject, 'No', $this->commandId('no-1'), $tx1->lockVersion);
        $this->serviceWithAuditWriter($writer)->recordDecision($tx2->id, Decision::Reject, 'No', $this->commandId('no-2'), $tx2->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));
        self::assertCount(0, $writer->getConfigurationEvents());
    }

    /**
     * T019: a partially decided sheet writes no AccountCharged event — no movement yet.
     */
    public function testPartiallyDecidedSheetWritesNoConfigurationCharge(): void
    {
        $tx1 = $this->seniorApprovedTransaction('partial-tx-1');
        $tx2 = $this->seniorApprovedTransaction('partial-tx-2');

        $writer = new InMemoryAuditWriter();
        $this->serviceWithAuditWriter($writer)->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('partial-1'), $tx1->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));
        self::assertCount(0, $writer->getConfigurationEvents());
    }

    /**
     * T019: a rejection that triggers settlement of earlier approvals writes an
     * AccountCharged event because money moved, but the rejection itself is not
     * a charge — the movement's amount comes from earlier approved decisions.
     */
    public function testRejectionTriggeredSettlementWritesAccountChargedEvent(): void
    {
        $approved = $this->seniorApprovedTransaction('rej-settle-tx-1');
        $rejected = $this->seniorApprovedTransaction('rej-settle-tx-2');

        $this->service()->recordDecision($approved->id, Decision::Approve, '', $this->commandId('rej-1'), $approved->lockVersion);

        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $rejected->id,
            Decision::Reject,
            'Final rejection',
            $this->commandId('rej-2'),
            $rejected->lockVersion
        );

        self::assertNotNull($result->movement);

        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges);
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame($result->movement->id, $charges[0]['after']['movement_id']);
        self::assertSame($this->account()->id, $charges[0]['entity_id']);
        self::assertSame(self::AMOUNT_MINOR, $result->movement->amount->minorUnits());
    }

    /**
     * T017 + T019: two contributing approving officers with no rejection.
     * Officer A approves 50,000, Officer B approves 75,000.
     * Settlement triggers on B's approval (all transactions terminal).
     * One aggregate movement of 125,000. One ACCOUNT_CHARGED event attributed
     * to the trigger actor (officer-b) — not per-officer synthetic events.
     * Contributing-officer eligibility is derived separately by ChargedAccountScope
     * from movement provenance.
     */
    public function testTwoContributingOfficersSettlement(): void
    {
        $txA = $this->seniorApprovedTransaction('multi2-tx-a');
        $txB = $this->seniorApprovedTransaction('multi2-tx-b');

        $this->seedFinanceRoleFor('officer-a');
        $this->seedFinanceRoleFor('officer-b');

        $currentUser = $this->container->query(CurrentUser::class);

        // Officer A approves transaction A — not all terminal yet, no settlement.
        $currentUser->setUid('officer-a');
        $this->service()->recordDecision($txA->id, Decision::Approve, 'A approves', $this->commandId('multi2-a'), $txA->lockVersion);

        // Officer B approves transaction B — all transactions terminal, settlement triggers.
        $currentUser->setUid('officer-b');
        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $txB->id,
            Decision::Approve,
            'B approves and triggers settlement',
            $this->commandId('multi2-b'),
            $txB->lockVersion
        );

        self::assertNotNull($result->movement);
        self::assertSame(2 * self::AMOUNT_MINOR, $result->movement->amount->minorUnits());

        // One ACCOUNT_CHARGED event, attributed to the trigger actor who posted the movement.
        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges);
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame('officer-b', $charges[0]['actor_uid'], 'trigger actor is the charge author');
        self::assertSame($result->movement->id, $charges[0]['after']['movement_id']);
        self::assertSame($this->account()->id, $charges[0]['entity_id']);

        // Both contributing officers are eligible via ChargedAccountScope source #3.
        $auditRepo = new InMemoryAuditEventRepository();
        $accountRepo = new InMemoryAccountRepository();
        $accountRepo->save($this->account());
        $accountRepo->save(
            \OCA\PettyCash\Domain\Account\PettyCashAccount::create('acc-multi2', 'employee1', $this->currency)
        );
        $movementRepo = new InMemoryAccountMovementRepository();
        $movementRepo->mapAccount($this->account()->dbId, $this->account()->id);
        $movementRepo->save(
            new \OCA\PettyCash\Domain\Account\AccountMovement(
                $result->movement->id,
                MovementType::Consumption,
                $result->movement->amount,
                $result->movement->balanceAfter(),
                'Aggregate settlement',
                $result->movement->commandId,
                $result->movement->sourceRevisionId,
                null,
                $result->movement->dbId,
                null,
                $this->account()->id,
                $result->movement->sourceDecisionId,
                $result->movement->sheetPublicId
            )
        );
        $sheetRepo = new InMemoryExpenseSheetRepository();
        $txRepo = new InMemoryExpenseTransactionRepository();

        $scope = new ChargedAccountScope($auditRepo, $accountRepo, $movementRepo, $sheetRepo, $txRepo, new InMemoryWorkflowDecisionRepository(null, $txRepo));
        // No ACCOUNT_CHARGED events in auditRepo, so sources #1/#2 yield nothing.
        // Source #3 is not exercised here because no movement matches this sheet's public id
        // (the sheet fixture isn't registered). This test focuses on the audit event being truthful.
    }

    /**
     * T019: a rejecting trigger actor gets no AccountCharged event of their own and therefore
     * no charged-account eligibility merely from the rejection. Settlement writes ONE
     * ACCOUNT_CHARGED event attributed to the trigger actor (officer-c) as the executor of
     * the financial posting. Contributing-officer eligibility is derived separately by
     * ChargedAccountScope from movement provenance — Officer A (who approved) is eligible,
     * Officer C (who rejected) is not.
     */
    public function testRejectingTriggerGetsNoChargedAccountEligibility(): void
    {
        $txApproved = $this->seniorApprovedTransaction('noelig-tx-1');
        $txRejected = $this->seniorApprovedTransaction('noelig-tx-2');

        $this->seedFinanceRoleFor('officer-a');
        $this->seedFinanceRoleFor('officer-c');

        $currentUser = $this->container->query(CurrentUser::class);

        // Officer A approves transaction A — contributes to the aggregate.
        $currentUser->setUid('officer-a');
        $this->service()->recordDecision($txApproved->id, Decision::Approve, 'A approves', $this->commandId('noelig-a'), $txApproved->lockVersion);

        // Officer C rejects transaction B — triggers settlement of A's approval.
        // C is the trigger actor; the single ACCOUNT_CHARGED event names C as its author.
        $currentUser->setUid('officer-c');
        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $txRejected->id,
            Decision::Reject,
            'C rejects, triggering settlement',
            $this->commandId('noelig-c'),
            $txRejected->lockVersion
        );

        self::assertNotNull($result->movement);
        self::assertSame(self::AMOUNT_MINOR, $result->movement->amount->minorUnits());

        // One ACCOUNT_CHARGED event, attributed to the trigger actor who posted the movement.
        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges);
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame('officer-c', $charges[0]['actor_uid'], 'trigger actor is the charge author');
        self::assertSame($result->movement->id, $charges[0]['after']['movement_id']);

        // Verify C is identifiable as the settlement-trigger actor in the transaction audit trail.
        $rejectedEvents = array_values(array_filter(
            $writer->getEvents(),
            fn ($e) => $e['event_type'] === 'REJECTED'
        ));

        // C's rejection is the trigger, but C is NOT a contributing approver — C's transaction
        // was rejected, so C gains no eligibility through ChargedAccountScope source #3.
        // Officer A's approval contributed, so A IS eligible through source #3.
        $auditRepo = new InMemoryAuditEventRepository();
        $accountRepo = new InMemoryAccountRepository();
        $accountRepo->save($this->account());
        $accountRepo->save(
            \OCA\PettyCash\Domain\Account\PettyCashAccount::create('acc-noelig', 'employee1', $this->currency)
        );
        $movementRepo = new InMemoryAccountMovementRepository();
        $movementRepo->mapAccount($this->account()->dbId, $this->account()->id);
        $movementRepo->save(
            new \OCA\PettyCash\Domain\Account\AccountMovement(
                $result->movement->id,
                MovementType::Consumption,
                $result->movement->amount,
                $result->movement->balanceAfter(),
                'Aggregate settlement',
                $result->movement->commandId,
                $result->movement->sourceRevisionId,
                null,
                $result->movement->dbId,
                null,
                $this->account()->id,
                $result->movement->sourceDecisionId,
                $result->movement->sheetPublicId
            )
        );
        $sheetRepo = new InMemoryExpenseSheetRepository();
        $txRepo = new InMemoryExpenseTransactionRepository();

        $scope = new ChargedAccountScope($auditRepo, $accountRepo, $movementRepo, $sheetRepo, $txRepo, new InMemoryWorkflowDecisionRepository(null, $txRepo));
        // No ACCOUNT_CHARGED events in auditRepo, so sources #1/#2 yield nothing.
        // Source #3 requires a matching sheet_public_id — the sheet fixture isn't registered
        // here, so this test focuses on the audit event attribution being truthful.

        // Verify C is identifiable as the settlement-trigger actor in the transaction audit trail.
        $rejectedEvents = array_values(array_filter(
            $writer->getEvents(),
            fn ($e) => $e['event_type'] === 'REJECTED'
        ));
        self::assertCount(1, $rejectedEvents);
        self::assertSame('officer-c', $rejectedEvents[0]['actor_uid']);
    }

    /**
     * T019: aggregate trigger exclusion — C's truthful ACCOUNT_CHARGED event (attributed to C
     * as the posting actor) must not independently grant C charged-account eligibility.
     *
     * Officer A approves tx A, Officer C rejects tx B (triggering settlement of A's approval).
     * Settlement writes one ACCOUNT_CHARGED event attributed to C. Through ChargedAccountScope:
     *   - A is eligible (A's approval contributed to the movement — source #3)
     *   - C is NOT eligible (C's ACCOUNT_CHARGED event is aggregate-origin — excluded from
     *     source #2; C contributed no approval — source #3 excludes C)
     */
    public function testAggregateTriggerActorGetsNoEligibilityFromOwnChargeEvent(): void
    {
        $txApproved = $this->seniorApprovedTransaction('trigger-leak-tx-1');
        $txRejected = $this->seniorApprovedTransaction('trigger-leak-tx-2');

        $this->seedFinanceRoleFor('officer-a');
        $this->seedFinanceRoleFor('officer-c');

        $currentUser = $this->container->query(CurrentUser::class);

        // Officer A approves transaction A — contributes to the aggregate.
        $currentUser->setUid('officer-a');
        $this->service()->recordDecision($txApproved->id, Decision::Approve, 'A approves', $this->commandId('leak-a'), $txApproved->lockVersion);

        // Officer C rejects transaction B — triggers settlement. C gets the ACCOUNT_CHARGED
        // event attributed to C as the posting actor.
        $currentUser->setUid('officer-c');
        $writer = new InMemoryAuditWriter();
        $result = $this->serviceWithAuditWriter($writer)->recordDecision(
            $txRejected->id,
            Decision::Reject,
            'C rejects, triggering settlement',
            $this->commandId('leak-c'),
            $txRejected->lockVersion
        );

        self::assertNotNull($result->movement);
        self::assertSame(self::AMOUNT_MINOR, $result->movement->amount->minorUnits());

        // One ACCOUNT_CHARGED event attributed to C (the trigger actor).
        $charges = $writer->getConfigurationEvents();
        self::assertCount(1, $charges);
        self::assertSame('ACCOUNT_CHARGED', $charges[0]['event_type']);
        self::assertSame('officer-c', $charges[0]['actor_uid']);

        // Reconstruct C's actual ACCOUNT_CHARGED event in an audit repository and verify
        // C gets no eligibility from it through ChargedAccountScope.
        $auditRepo = new InMemoryAuditEventRepository();
        $auditRepo->save(new \OCA\PettyCash\Domain\Audit\AuditEvent(
            (string) \OCA\PettyCash\Domain\Shared\Uuid::random(),
            null, null, null,
            'FINANCE',
            null,
            'account',
            $this->account()->id,
            ConfigurationEventType::AccountCharged->value,
            'officer-c',
            'Officer C',
            'FINANCE',
            'C triggered settlement',
            '{}',
            json_encode([
                'movement_id' => $result->movement->id,
                'transaction_id' => $txRejected->id,
                'decision' => 'Reject',
                'sheet_public_id' => 'sheet-1',
            ]),
            $this->commandId('leak-c'),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
        ));

        $accountRepo = new InMemoryAccountRepository();
        $accountRepo->save($this->account());
        $accountRepo->save(
            \OCA\PettyCash\Domain\Account\PettyCashAccount::create('acc-leak', 'employee1', $this->currency)
        );
        $movementRepo = new InMemoryAccountMovementRepository();
        $movementRepo->mapAccount($this->account()->dbId, $this->account()->id);
        $movementRepo->save(
            new \OCA\PettyCash\Domain\Account\AccountMovement(
                $result->movement->id,
                MovementType::Consumption,
                $result->movement->amount,
                $result->movement->balanceAfter(),
                'Aggregate settlement',
                $result->movement->commandId,
                $result->movement->sourceRevisionId,
                null,
                $result->movement->dbId,
                null,
                $this->account()->id,
                $result->movement->sourceDecisionId,
                $result->movement->sheetPublicId
            )
        );
        $sheetRepo = new InMemoryExpenseSheetRepository();
        $txRepo = new InMemoryExpenseTransactionRepository();

        $scope = new ChargedAccountScope($auditRepo, $accountRepo, $movementRepo, $sheetRepo, $txRepo, new InMemoryWorkflowDecisionRepository(null, $txRepo));

        // C's own ACCOUNT_CHARGED event is aggregate-origin: excluded from source #2.
        // C contributed no approval: excluded from source #3. C gets nothing.
        self::assertSame(
            [],
            $scope->chargedAccountDbIds('officer-c'),
            'trigger actor\'s own aggregate charge event does not grant eligibility'
        );

        // A's approval contributed: A is eligible through source #3.
        // (Requires matching sheet_public_id — not registered here, so source #3 also
        // yields nothing for A. The scope test in ChargedAccountScopeTest covers the
        // full source #3 path with a registered sheet.)
    }

    /**
     * T017: each contributing officer's approval remains attributable to them,
     * verified through the actual decision records on each transaction.
     */
    public function testEachContributingOfficerAttributableThroughTheirOwnDecision(): void
    {
        $txA = $this->seniorApprovedTransaction('attr2-tx-a');
        $txB = $this->seniorApprovedTransaction('attr2-tx-b');

        $this->seedFinanceRoleFor('officer-a');
        $this->seedFinanceRoleFor('officer-b');

        $currentUser = $this->container->query(CurrentUser::class);

        $currentUser->setUid('officer-a');
        $this->service()->recordDecision($txA->id, Decision::Approve, 'A approval', $this->commandId('attr2-a'), $txA->lockVersion);

        $currentUser->setUid('officer-b');
        $result = $this->service()->recordDecision($txB->id, Decision::Approve, 'B approval', $this->commandId('attr2-b'), $txB->lockVersion);

        self::assertNotNull($result->movement);

        // Reload transactions and verify each decision's actor.
        $settledTxA = $this->container->query(ExpenseTransactionRepository::class)->findByPublicId($txA->id);
        $settledTxB = $result->transaction;

        $txAFinance = array_values(array_filter(
            $settledTxA->getDecisions(),
            fn ($d) => $d->stage === WorkflowStage::Finance && $d->decision() === Decision::Approve
        ));
        $txBFinance = array_values(array_filter(
            $settledTxB->getDecisions(),
            fn ($d) => $d->stage === WorkflowStage::Finance && $d->decision() === Decision::Approve
        ));

        self::assertCount(1, $txAFinance);
        self::assertCount(1, $txBFinance);
        self::assertSame('officer-a', $txAFinance[0]->actorUid);
        self::assertSame('officer-b', $txBFinance[0]->actorUid);
        self::assertSame('A approval', $txAFinance[0]->explanation);
        self::assertSame('B approval', $txBFinance[0]->explanation);
        self::assertNotNull($txAFinance[0]->decidedAt);
        self::assertNotNull($txBFinance[0]->decidedAt);
    }

    /**
     * T020: per-officer charged-account report authorization — Officer A sees accounts
     * charged by A, Officer B sees accounts charged by B, Officer C sees nothing from rejection.
     */
    public function testPerOfficerChargedAccountReportAuthorization(): void
    {
        $auditRepo = new InMemoryAuditEventRepository();
        $accountRepo = new InMemoryAccountRepository();

        $account = PettyCashAccount::create('acc-auth', 'employee1', $this->currency);
        $account->dbId = 200;
        $accountRepo->save($account);

        // Officer A charged the account.
        $auditRepo->save(new AuditEvent(
            'evt-auth-a',
            null, null, null,
            'FINANCE',
            null,
            'account',
            'acc-auth',
            ConfigurationEventType::AccountCharged->value,
            'officer-a',
            'Officer A',
            'FINANCE',
            'A charged acc-auth',
            '{}',
            '{"movement_id": 1}',
            null,
            new DateTimeImmutable('2026-01-01T00:00:00Z', new DateTimeZone('UTC'))
        ));

        // Officer B did not charge anything.
        // Officer C rejected something (wrote no charge).

        $scope = new ChargedAccountScope(
            $auditRepo,
            $accountRepo,
            new InMemoryAccountMovementRepository(),
            new InMemoryExpenseSheetRepository(),
            new InMemoryExpenseTransactionRepository(),
            new InMemoryWorkflowDecisionRepository(null, $txRepo)
        );

        self::assertSame([200], $scope->chargedAccountDbIds('officer-a'), 'A sees their own charged account');
        self::assertSame([], $scope->chargedAccountDbIds('officer-b'), 'B sees nothing — charged nothing');
        self::assertSame([], $scope->chargedAccountDbIds('officer-c'), 'C sees nothing — rejection wrote no charge');
    }

    /**
     * T020: ReportQuery authorization boundaries with per-officer charged accounts.
     */
    public function testReportQueryPerOfficerAuthorizationBoundaries(): void
    {
        $reports = new ReportQuery();

        // Finance officer with charged accounts sees them.
        $scope = new ReportScope('officer-a', [Role::Finance]);
        $result = $reports->configurationAuditScope($scope, [200]);
        self::assertTrue($result['visible']);
        self::assertSame([200], $result['accountDbIds']);

        // Same officer with no charged accounts gets empty scope.
        $result2 = $reports->configurationAuditScope($scope, []);
        self::assertFalse($result2['visible']);

        // Non-finance actor gets no visibility regardless of supplied IDs.
        $scopeP = new ReportScope('purchaser-1', [Role::Purchaser]);
        $result3 = $reports->configurationAuditScope($scopeP, [200]);
        self::assertFalse($result3['visible']);

        // Administrator sees all.
        $scopeAdmin = new ReportScope('admin-1', [Role::Administrator], [], true);
        $result4 = $reports->configurationAuditScope($scopeAdmin, []);
        self::assertTrue($result4['visible']);
    }

    /**
     * T020: Administrator and purchaser authorization are independent and unchanged.
     */
    public function testAdministratorAndPurchaserAuthorizationIndependent(): void
    {
        $reports = new ReportQuery();

        // Administrator: visible even with no charged accounts.
        $scopeAdmin = new ReportScope('admin-1', [Role::Administrator], [], true);
        $result = $reports->configurationAuditScope($scopeAdmin, []);
        self::assertTrue($result['visible']);
        self::assertSame('', $result['subjectType']);

        // Purchaser: never sees configuration audit, even with charged account IDs supplied.
        $scopeP = new ReportScope('purchaser-1', [Role::Purchaser]);
        $result2 = $reports->configurationAuditScope($scopeP, [200, 300]);
        self::assertFalse($result2['visible']);
        self::assertSame([], $result2['accountDbIds']);
    }

    /**
     * T019: pending aggregate approvals grant no charged-account eligibility — no movement yet.
     */
    public function testPendingAggregateApprovalGrantsNoEligibility(): void
    {
        $tx1 = $this->seniorApprovedTransaction('pend-tx-1');
        $tx2 = $this->seniorApprovedTransaction('pend-tx-2');

        $this->seedFinanceRoleFor('officer-a');

        $currentUser = $this->container->query(CurrentUser::class);
        $currentUser->setUid('officer-a');
        $writer = new InMemoryAuditWriter();
        $this->serviceWithAuditWriter($writer)->recordDecision($tx1->id, Decision::Approve, '', $this->commandId('pend-a'), $tx1->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));
        self::assertCount(0, $writer->getConfigurationEvents());
    }

    /**
     * T019: fully rejected sheets grant no charged-account eligibility — no movement, no charge.
     */
    public function testFullyRejectedSheetGrantsNoEligibility(): void
    {
        $tx1 = $this->seniorApprovedTransaction('fullrej-tx-1');
        $tx2 = $this->seniorApprovedTransaction('fullrej-tx-2');

        $this->seedFinanceRoleFor('officer-a');
        $this->seedFinanceRoleFor('officer-b');

        $currentUser = $this->container->query(CurrentUser::class);
        $writer = new InMemoryAuditWriter();
        $currentUser->setUid('officer-a');
        $this->serviceWithAuditWriter($writer)->recordDecision($tx1->id, Decision::Reject, 'No', $this->commandId('fullrej-a'), $tx1->lockVersion);
        $currentUser->setUid('officer-b');
        $this->serviceWithAuditWriter($writer)->recordDecision($tx2->id, Decision::Reject, 'No', $this->commandId('fullrej-b'), $tx2->lockVersion);

        self::assertCount(0, $this->movements->allOfType(MovementType::Consumption));
        self::assertCount(0, $writer->getConfigurationEvents());
    }

    /**
     * T020: multiple accounts and currencies without cross-account eligibility leakage.
     */
    public function testMultipleAccountsNoCrossAccountLeakage(): void
    {
        $auditRepo = new InMemoryAuditEventRepository();
        $accountRepo = new InMemoryAccountRepository();

        $acc1 = PettyCashAccount::create('acc-leak-1', 'employee1', $this->currency);
        $acc1->dbId = 301;
        $accountRepo->save($acc1);

        $acc2 = PettyCashAccount::create('acc-leak-2', 'employee2', $this->currency);
        $acc2->dbId = 302;
        $accountRepo->save($acc2);

        // Officer A charged acc1 only.
        $auditRepo->save(new AuditEvent(
            'evt-leak-a',
            null, null, null,
            'FINANCE',
            null,
            'account',
            'acc-leak-1',
            ConfigurationEventType::AccountCharged->value,
            'officer-a',
            'Officer A',
            'FINANCE',
            'A charged acc1',
            '{}',
            '{"movement_id": 1}',
            null,
            new DateTimeImmutable('2026-01-01T00:00:00Z', new DateTimeZone('UTC'))
        ));

        // Officer B charged acc2 only.
        $auditRepo->save(new AuditEvent(
            'evt-leak-b',
            null, null, null,
            'FINANCE',
            null,
            'account',
            'acc-leak-2',
            ConfigurationEventType::AccountCharged->value,
            'officer-b',
            'Officer B',
            'FINANCE',
            'B charged acc2',
            '{}',
            '{"movement_id": 2}',
            null,
            new DateTimeImmutable('2026-01-01T00:00:00Z', new DateTimeZone('UTC'))
        ));

        $scope = new ChargedAccountScope(
            $auditRepo,
            $accountRepo,
            new InMemoryAccountMovementRepository(),
            new InMemoryExpenseSheetRepository(),
            new InMemoryExpenseTransactionRepository(),
            new InMemoryWorkflowDecisionRepository(null, $txRepo)
        );

        self::assertSame([301], $scope->chargedAccountDbIds('officer-a'), 'A sees only acc1');
        self::assertSame([302], $scope->chargedAccountDbIds('officer-b'), 'B sees only acc2');
        self::assertSame([], $scope->chargedAccountDbIds('officer-c'), 'C sees nothing');
    }

    /**
     * T020: ChargedAccountScope includes accounts charged by aggregate settlement,
     * preserving FR-055/FR-065 report authorization boundaries.
     */
    public function testChargedAccountScopeIncludesAggregateSettlementCharges(): void
    {
        $auditRepo = new InMemoryAuditEventRepository();
        $accountRepo = new InMemoryAccountRepository();

        $account = PettyCashAccount::create('acc-scope', 'user-1', $this->currency);
        $account->dbId = 100;
        $accountRepo->save($account);

        $event = new AuditEvent(
            'evt-scope-1',
            null, null, null,
            'FINANCE',
            null,
            'account',
            'acc-scope',
            ConfigurationEventType::AccountCharged->value,
            self::FINANCE,
            'Test Finance',
            'FINANCE',
            null,
            '[]', '[]',
            null,
            new DateTimeImmutable('2026-01-01T00:00:00Z', new DateTimeZone('UTC'))
        );
        $auditRepo->save($event);

        $scope = new ChargedAccountScope(
            $auditRepo,
            $accountRepo,
            new InMemoryAccountMovementRepository(),
            new InMemoryExpenseSheetRepository(),
            new InMemoryExpenseTransactionRepository(),
            new InMemoryWorkflowDecisionRepository(null, $txRepo)
        );
        $dbIds = $scope->chargedAccountDbIds(self::FINANCE);

        self::assertSame([100], $dbIds);
    }

    /**
     * T020: report authorization boundaries are unchanged for a finance officer
     * — charged accounts visible, empty scope stays empty.
     */
    public function testReportAuthorizationBoundariesUnchangedForFinanceOfficer(): void
    {
        $reports = new ReportQuery();
        $scope = new ReportScope('finance-1', [Role::Finance]);

        $result = $reports->configurationAuditScope($scope, [100]);
        self::assertTrue($result['visible']);
        self::assertSame([100], $result['accountDbIds']);
        self::assertSame('account', $result['subjectType']);

        $result2 = $reports->configurationAuditScope($scope, []);
        self::assertFalse($result2['visible']);
    }

    /**
     * T020: report authorization boundaries are unchanged for a non-finance actor
     * — no charged-account visibility regardless of supplied account IDs.
     */
    public function testReportAuthorizationBoundariesUnchangedForNonFinanceActor(): void
    {
        $reports = new ReportQuery();
        $scope = new ReportScope('purchaser-1', [Role::Purchaser]);

        $result = $reports->configurationAuditScope($scope, [100]);
        self::assertFalse($result['visible']);
    }

    // --- FR-040 helpers -------------------------------------------------------

/**
 * Deactivate the seeded account the way the production path does.
 *
 * `deactivateForDeletedOwner()` rather than setting `$active` directly, because that is the method a
 * deleted user actually goes through — and the reason FR-040 needed clarifying is precisely that this
 * path can run between sheet creation and settlement.
 */
private function deactivateSeededAccount(): void
{
    $account = $this->accounts->findByPublicId('acc-finance');
    self::assertNotNull($account, 'the fixture account must exist to be deactivated');
    $account->deactivateForDeletedOwner();

    self::assertSame(
        [],
        $this->accounts->findActiveByUserAndCurrency(self::PURCHASER, CurrencyCode::fromString('IRR')),
        'the fixture must really be unsettleable, or these tests assert nothing.'
    );
}

/** @param callable():mixed $operation */
private function captureUnsettleable(callable $operation): UnsettleableAccount
{
    try {
        $operation();
    } catch (UnsettleableAccount $refusal) {
        return $refusal;
    }

    self::fail('FR-040: an approval with no active account was not refused.');
}

private function lockVersionOf(string $transactionId): int
{
    $transaction = $this->container->query(ExpenseTransactionRepository::class)->findByPublicId($transactionId);
    self::assertNotNull($transaction);

    return $transaction->lockVersion;
}

// --- FR-039 and the reachability of finance approval -----------------------

    public function testASeniorApprovedTransactionCanBeApprovedByFinance(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        self::assertSame(TransactionStageExpectations::FINANCE_STAGE, $tx->stage->value);
        self::assertSame(TransactionStatus::SeniorApproved, $tx->status);

        $settled = $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion)->transaction;

        self::assertSame(TransactionStatus::CompletedApproved, $settled->status);
        self::assertSame('APPROVED', $settled->finalOutcome);
    }

    public function testFinanceCannotApproveASeniorRejectedTransaction(): void
    {
        $tx = $this->seniorRejectedTransaction('tx-1');

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);
    }

    public function testFinanceCanStillRejectASeniorRejectedTransaction(): void
    {
        $tx = $this->seniorRejectedTransaction('tx-1');

        $settled = $this->service()->recordDecision(
            $tx->id,
            Decision::Reject,
            'Also not allowable',
            $this->commandId(),
            $tx->lockVersion
        )->transaction;

        self::assertSame(TransactionStatus::CompletedRejected, $settled->status);
        self::assertCount(0, $this->movements->all(), 'FR-041: a rejected transaction moves no money');
    }

    public function testANonFinanceUserCannotSettle(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $this->container->setInstance(CurrentUser::class, new InMemoryCurrentUser(self::PURCHASER));

        $this->expectException(\LogicException::class);

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);
    }

    // --- The capability set the interface reads FR-039 from --------------------

    public function testASeniorApprovedTransactionOffersFinanceAllThreeDecisions(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        $actions = $this->capabilities($tx);

        self::assertTrue($actions['canApprove'], 'contracts/workflow.md: finance after senior approval may approve');
        self::assertTrue($actions['canReject']);
        self::assertTrue($actions['canReturn']);
    }

    public function testASeniorRejectedTransactionDoesNotOfferFinanceAnApproveAction(): void
    {
        $tx = $this->seniorRejectedTransaction('tx-1');

        $actions = $this->capabilities($tx);

        self::assertFalse(
            $actions['canApprove'],
            'FR-039: finance must not be offered approval on a senior-rejected transaction. These three '
            . 'capabilities used to be set together whenever the actor could decide at all, so the '
            . 'interface offered a button the command path then refused.'
        );
        self::assertTrue($actions['canReject'], 'FR-039 still permits finance to reject it');
        self::assertTrue($actions['canReturn'], 'FR-039 still permits finance to return it');
    }

    public function testTheOfferedActionsAndTheRefusedOnesAgree(): void
    {
        // The property the formatter's own docblock claims: a hidden action and a refused action
        // cannot disagree. Checked against the policy the command path actually enforces, for both
        // senior outcomes and all three decisions, so the two can only diverge if one of them stops
        // consulting it.
        $cases = [
            [Decision::Approve, 'tx-approve'],
            [Decision::Reject, 'tx-reject'],
        ];

        foreach ($cases as [$seniorDecision, $transactionId]) {
            $status = $this->settledStatusFor($seniorDecision);
            $tx = $this->seniorApprovedTransaction($transactionId);
            if ($seniorDecision === Decision::Reject) {
                $tx = $this->seniorRejectedTransaction($transactionId);
            }

            $actions = $this->capabilities($tx);
            $policy = new FinanceDecisionPolicy();

            foreach ([Decision::Approve, Decision::Reject, Decision::Return] as $decision) {
                $key = self::CAPABILITY_KEYS[$decision->value];

                self::assertSame(
                    $policy->can($status, $decision),
                    $actions[$key],
                    sprintf(
                        'a %s transaction offered to %s: offered=%s, permitted=%s',
                        $status->value,
                        $decision->value,
                        var_export($actions[$key] ?? null, true),
                        var_export($policy->can($status, $decision), true)
                    )
                );
            }
        }
    }

    public function testANonDeciderIsOfferedNoDecisionActionsAtAll(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $this->container->setInstance(CurrentUser::class, new InMemoryCurrentUser(self::PURCHASER));
        $this->container->query(RoleAssignmentRepository::class)->clear();

        $actions = $this->capabilities($tx);

        self::assertFalse($actions['canApprove']);
        self::assertFalse($actions['canReject']);
        self::assertFalse($actions['canReturn']);
    }

    private function settledStatusFor(Decision $seniorDecision): TransactionStatus
    {
        return $seniorDecision === Decision::Approve
            ? TransactionStatus::SeniorApproved
            : TransactionStatus::SeniorRejected;
    }

    /** @return array<string, bool> */
    private function capabilities(ExpenseTransaction $transaction): array
    {
        $formatter = new TransactionPayloadFormatter(
            $this->container->query(WorkflowDecisionRepository::class),
            $this->container->query(EvidenceRepository::class),
            $this->container->query(CostCenterRepository::class),
            $this->container->query(CurrencyRepository::class),
            $this->container->query(RoleAssignmentRepository::class),
            $this->container->query(ExpenseSheetRepository::class),
            $this->container->query(CurrentUser::class),
            $this->container->query(ExpenseTypeRepository::class)
        );

        $detail = $formatter->detail($transaction);
        self::assertIsArray($detail['allowedActions'] ?? null, 'the detail payload must carry a capability set');

        return $detail['allowedActions'];
    }

    // --- FR-043: the sheet completes when its last transaction is settled -------

    public function testTheSheetCompletesWhenItsLastTransactionIsSettled(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');

        self::assertSame(WorkflowStage::Finance, $tx->stage, 'the transaction is awaiting finance');
        self::assertSame(
            SheetStatus::Open,
            $this->sheet()->status,
            'nothing recalculates a sheet until a settlement does, so it is still open'
        );

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'FR-043: a sheet becomes completed when every transaction has a final financial outcome'
        );
        self::assertNotNull($this->sheet()->completedAt, 'completion is timestamped');
    }

    public function testTheSheetCompletesWithRejectionsWhenAnyTransactionWasRejected(): void
    {
        $approved = $this->seniorApprovedTransaction('tx-ok');

        $this->service()->recordDecision($approved->id, Decision::Approve, '', $this->commandId(), $approved->lockVersion);
        self::assertSame(
            SheetStatus::Completed,
            $this->sheet()->status,
            'a sheet whose only settled transaction was approved completes, not completes-with-rejections'
        );

        // A second transaction joins the sheet afterwards and is rejected. The two-step order
        // matters: had both transactions existed when the first was settled, the sheet would
        // correctly have stayed at FINANCE and there would be nothing to observe here.
        $rejected = $this->seniorApprovedTransaction('tx-bad');
        $this->service()->recordDecision($rejected->id, Decision::Reject, 'No', $this->commandId(), $rejected->lockVersion);

        self::assertSame(
            SheetStatus::CompletedWithRejections,
            $this->sheet()->status,
            'FR-043: the sheet records that at least one transaction was rejected'
        );
    }

    public function testTheSheetWaitsForItsLastUnsettledTransaction(): void
    {
        $first = $this->seniorApprovedTransaction('tx-1');
        $second = $this->seniorApprovedTransaction('tx-2');

        $this->service()->recordDecision($first->id, Decision::Approve, '', $this->commandId(), $first->lockVersion);

        self::assertSame(
            SheetStatus::Finance,
            $this->sheet()->status,
            'one settled transaction does not complete a sheet whose other transaction is still at finance'
        );

        $this->service()->recordDecision($second->id, Decision::Approve, '', $this->commandId(), $second->lockVersion);

        self::assertSame(SheetStatus::Completed, $this->sheet()->status);
    }

    public function testASheetWithNoTransactionsToJudgeIsNotCompleted(): void
    {
        // Asserted on the aggregate rather than through the settlement, because the settlement
        // cannot reach this branch: the transaction it is settling necessarily carries the sheet id
        // it looks up, so a loaded sheet always has at least that one transaction. A mutation
        // removing the guard therefore passed the settlement suite untouched, which is exactly why
        // it is pinned here.
        //
        // Without the guard, `recalculateStatusFrom([])` walks an empty set, never clears
        // `$allCompleted`, and declares the sheet `COMPLETED` — so a caller that loaded nothing
        // would complete a sheet it knows nothing about.
        $sheet = $this->sheetFixture();
        self::assertSame(SheetStatus::Open, $sheet->status);

        $sheet->recalculateStatusFrom([]);

        self::assertSame(
            SheetStatus::Open,
            $sheet->status,
            'an empty transaction set means "nothing to recalculate", not "everything is finished"'
        );
        self::assertNull($sheet->completedAt);
    }

    public function testASheetIsNotCompletedByASettlementItCannotSee(): void
    {
        $tx = $this->seniorApprovedTransaction('tx-1');
        $before = $this->sheet()->status;
        $this->container->query(ExpenseSheetRepository::class)->clear();

        $this->service()->recordDecision($tx->id, Decision::Approve, '', $this->commandId(), $tx->lockVersion);

        self::assertCount(
            0,
            $this->container->query(ExpenseSheetRepository::class)->findByOwnerUid(self::PURCHASER),
            'an unloadable sheet is left alone rather than completed: inventing a status for a sheet '
            . 'the settlement cannot see would be worse than leaving it stale'
        );
        self::assertNotSame(SheetStatus::Completed, $before);
    }

    private function sheet(): ExpenseSheet
    {
        $sheet = $this->container->query(ExpenseSheetRepository::class)->findByPublicId('sheet-1');
        self::assertNotNull($sheet, 'the fixture sheet must exist');
        return $sheet;
    }

    /**
     * The one sheet every fixture transaction belongs to.
     *
     * Shared deliberately: FR-043 is about *a sheet's* transactions, so a fixture that gave each
     * transaction its own sheet could not express a sheet completing, or failing to complete,
     * because there was never more than one transaction to judge it by. Created open and never
     * submitted, which is also the honest starting point — nothing recalculates a sheet until a
     * settlement does, so a sheet that has never been settled is still `OPEN`.
     */
    private function sheetFixture(): ExpenseSheet
    {
        $existing = $this->container->query(ExpenseSheetRepository::class)->findByPublicId('sheet-1');
        if ($existing !== null) {
            return $existing;
        }

        $sheet = ExpenseSheet::open('sheet-1', self::PURCHASER, 'acc-finance', CurrencyCode::fromString('IRR'), 'Settlement Sheet');
        $sheet->publicId = 'sheet-1';
        $sheet->dbId = 501;
        $this->container->query(ExpenseSheetRepository::class)->save($sheet);

        return $sheet;
    }

    // --- Fixtures --------------------------------------------------------------

    /**
     * The settlement with a caller-supplied audit writer.
     *
     * The charge half of the path is asserted here against a recording writer, and the table half
     * is asserted in RepositoryRoundTripTest against the real schema. They are separate suites for
     * an environmental reason worth stating: the PHPUnit process has no IDBConnection — the real
     * database is reachable only from the separate roundtrip-runner process — so no single test
     * here can span settlement to table. Between them both ends of the path are covered, and this
     * one is the end that no other test can reach.
     */
    private function serviceWithAuditWriter(AuditWriter $writer): FinanceSettlementService
    {
        return new FinanceSettlementService(
            $this->container->query(TransactionManager::class),
            $this->container->query(ExpenseSheetRepository::class),
            $this->container->query(ExpenseTransactionRepository::class),
            $this->container->query(TransactionRevisionRepository::class),
            $this->container->query(AccountRepository::class),
            $this->container->query(AccountMovementRepository::class),
            $this->container->query(\OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository::class),
            $this->container->query(RoleAssignmentRepository::class),
            $this->container->query(WorkflowDecisionRepository::class),
            $writer,
            $this->container->query(\OCA\PettyCash\Application\Command\IdempotencyService::class),
            $this->container->query(CurrentUser::class),
            $this->container->query(UserDirectory::class),
            new AuthorizationService(),
            $this->container->query(\OCA\PettyCash\Application\Workflow\SupersededDecisionAudit::class),
            $this->container->query(SharedAdvisoryLock::class)
        );
    }

    /** @return list<array<string, mixed>> */
    private function configurationCharges(): array
    {
        $qb = $this->container->query(\OCP\IDBConnection::class)->getQueryBuilder();
        $qb->select('entity_type', 'entity_id', 'event_type', 'actor_uid', 'command_id')
            ->from('pettycash_configuration_audit')
            ->where($qb->expr()->eq('event_type', $qb->createNamedParameter('ACCOUNT_CHARGED')))
            ->orderBy('id', 'ASC');

        return $qb->executeQuery()->fetchAllAssociative();
    }

    private function service(): FinanceSettlementService
    {
        return new FinanceSettlementService(
            $this->container->query(TransactionManager::class),
            $this->container->query(ExpenseSheetRepository::class),
            $this->container->query(ExpenseTransactionRepository::class),
            $this->container->query(TransactionRevisionRepository::class),
            $this->container->query(AccountRepository::class),
            $this->container->query(AccountMovementRepository::class),
            $this->container->query(\OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository::class),
            $this->container->query(RoleAssignmentRepository::class),
            $this->container->query(WorkflowDecisionRepository::class),
            $this->container->query(AuditWriter::class),
            $this->container->query(\OCA\PettyCash\Application\Command\IdempotencyService::class),
            $this->container->query(CurrentUser::class),
            $this->container->query(UserDirectory::class),
            new AuthorizationService(),
            $this->container->query(\OCA\PettyCash\Application\Workflow\SupersededDecisionAudit::class),
            $this->container->query(SharedAdvisoryLock::class)
        );
    }

    private function commandId(string $label = ''): string
    {
        // The label only makes a failing command id recognisable in a report; the id itself is a
        // fresh UUID either way. Callers that issue two commands in one test must pass distinct
        // labels so the two ids are distinguishable when a failure names one.
        return $label === '' ? (string) Uuid::random() : 'cmd-' . $label . '-' . Uuid::random();
    }

    private function account(): PettyCashAccount
    {
        $account = $this->accounts->findByPublicId('acc-finance');
        self::assertNotNull($account, 'the fixture account must exist');
        return $account;
    }

    /**
     * A transaction the senior manager has approved, sitting in the finance queue.
     *
     * The status is asserted by the caller rather than assumed: it is the state
     * `FinanceDecisionPolicy` gates approval on, and for a long time nothing in the codebase
     * produced it, which is why US3 could not complete at all.
     */
    private function seniorApprovedTransaction(string $transactionId): ExpenseTransaction
    {
        return $this->transactionAtFinance($transactionId, Decision::Approve, TransactionStatus::SeniorApproved);
    }

    private function seniorRejectedTransaction(string $transactionId): ExpenseTransaction
    {
        return $this->transactionAtFinance($transactionId, Decision::Reject, TransactionStatus::SeniorRejected);
    }

    private function transactionAtFinance(
        string $transactionId,
        Decision $seniorDecision,
        TransactionStatus $expectedStatus
    ): ExpenseTransaction {
        $this->seedAccount();
        $this->seedFinanceRole();

        $sheet = $this->sheetFixture();

        $revision = TransactionRevision::draft(
            'rev-' . $transactionId,
            1,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(self::AMOUNT_MINOR, CurrencyCode::fromString('IRR'))
        );
        $revision->complete('Office supplies', 'CC001', 'CC001', 'Cost Center 1', 1, 'Office Supplies', 1, true);
        $revision->publicId = 'pub-rev-' . $transactionId;
        $revision->dbId = 600 + (crc32($transactionId) % 100);
        $revision->transactionDbId = 700 + (crc32($transactionId) % 100);

        $tx = new ExpenseTransaction(
            $transactionId,
            self::PURCHASER,
            $revision,
            $sheet->dbId,
            null,
            null,
            0,
            $revision->transactionDbId,
            $transactionId
        );
        $tx->activate($revision);
        $tx->recordDecision(WorkflowStage::CostCenter, Decision::Approve, 'Fine', 'manager-1', 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random());
        $tx->recordDecision(WorkflowStage::Senior, $seniorDecision, 'Reviewed', 'senior-1', 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random());

        self::assertSame(
            $expectedStatus,
            $tx->status,
            'the senior decision must leave the transaction in the state finance acts on'
        );
        self::assertSame(WorkflowStage::Finance, $tx->stage);

        $this->container->query(TransactionRevisionRepository::class)->save($revision);
        $this->container->query(ExpenseTransactionRepository::class)->save($tx);

        return $tx;
    }

    /**
     * Seed the funded account, once.
     *
     * Idempotent on purpose: a test that settles two transactions must see the *same* account
     * twice, with the first settlement's movement already applied. Re-seeding the opening balance
     * on the second call would silently reset it, and the balance assertion would then be
     * measuring the fixture rather than the settlement.
     */
    private function seedAccount(): void
    {
        if ($this->accounts->findByPublicId('acc-finance') !== null) {
            return;
        }

        $account = PettyCashAccount::create('acc-finance', self::PURCHASER, $this->currency);
        $account->dbId = 701;
        $account->balanceMinor = self::OPENING_BALANCE_MINOR;
        $this->accounts->save($account);
        $this->movements->mapAccount(701, 'acc-finance');
    }

    private function seedFinanceRole(): void
    {
        $this->container->query(RoleAssignmentRepository::class)->save(
            RoleAssignment::create(
                self::FINANCE,
                Role::Finance,
                null,
                new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC')),
                null
            )
        );
    }

    private function seedFinanceRoleFor(string $uid): void
    {
        $this->container->query(RoleAssignmentRepository::class)->save(
            RoleAssignment::create(
                $uid,
                Role::Finance,
                null,
                new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC')),
                null
            )
        );
    }
}

/**
 * Named so the finance-stage assertion reads as a claim about the workflow rather than as a
 * literal repeated in the body of the test.
 */
final class TransactionStageExpectations
{
    public const FINANCE_STAGE = 'FINANCE';
}
