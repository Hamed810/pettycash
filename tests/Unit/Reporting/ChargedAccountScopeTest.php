<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Reporting;

use OCA\PettyCash\Application\Reporting\ChargedAccountScope;
use OCA\PettyCash\Application\Audit\ConfigurationEventType;
use OCA\PettyCash\Domain\Account\PettyCashAccount;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Configuration\Currency;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountMovementRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAccountRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTransactionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository;
use PHPUnit\Framework\TestCase;

/**
 * A04: charged-account reporting eligibility is per-officer. An officer's charged accounts are
 * the union of:
 *  1. Their own funding events (ACCOUNT_FUNDED by actor_uid)
 *  2. Their own charging events (ACCOUNT_CHARGED by actor_uid) — legacy + aggregate trigger
 *  3. Their effective approval contributions to posted aggregate movements
 */
final class ChargedAccountScopeTest extends TestCase
{
    private const ACTOR = 'officer-1';

    private InMemoryAuditEventRepository $audit;
    private InMemoryAccountRepository $accounts;
    private InMemoryAccountMovementRepository $movements;
    private InMemoryExpenseSheetRepository $sheets;
    private InMemoryExpenseTransactionRepository $transactions;
    private InMemoryWorkflowDecisionRepository $decisions;
    private ChargedAccountScope $scope;

    protected function setUp(): void
    {
        $this->audit = new InMemoryAuditEventRepository();
        $this->accounts = new InMemoryAccountRepository();
        $this->movements = new InMemoryAccountMovementRepository();
        $this->sheets = new InMemoryExpenseSheetRepository();
        $this->transactions = new InMemoryExpenseTransactionRepository();
        $this->decisions = new InMemoryWorkflowDecisionRepository(
            null,
            $this->transactions
        );
        $this->scope = new ChargedAccountScope(
            $this->audit,
            $this->accounts,
            $this->movements,
            $this->sheets,
            $this->transactions,
            $this->decisions
        );
    }

    public function testItReturnsTheAccountsThatThisActorHasCharged(): void
    {
        $account = $this->account('acc-1', 11);
        $this->charge('acc-1', self::ACTOR);

        self::assertSame([11], $this->scope->chargedAccountDbIds(self::ACTOR));
        self::assertSame($account->id, 'acc-1');
    }

    /**
     * A04: a charge by another officer does not count toward this officer's scope.
     */
    public function testAChargeByAnotherOfficerDoesNotCountForThisOfficer(): void
    {
        $this->account('acc-2', 12);
        $this->charge('acc-2', 'someone-else');

        self::assertSame(
            [],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'another officer\'s charge does not widen this officer\'s scope'
        );

        // The other officer does see their own charge.
        self::assertSame(
            [12],
            $this->scope->chargedAccountDbIds('someone-else'),
            'each officer sees only their own charged accounts'
        );
    }

    public function testRepeatedChargesOfOneAccountYieldItOnce(): void
    {
        $this->account('acc-1', 11);
        $this->charge('acc-1', self::ACTOR);
        $this->charge('acc-1', self::ACTOR);
        $this->charge('acc-1', self::ACTOR);

        self::assertSame([11], $this->scope->chargedAccountDbIds(self::ACTOR));
    }

    /**
     * A charge naming an account that no longer resolves is dropped: the report has no owner,
     * currency or balance to show for it.
     */
    public function testAChargeNamingAnUnresolvableAccountIsDropped(): void
    {
        $this->account('acc-1', 11);
        $this->charge('acc-missing', self::ACTOR);
        $this->charge('acc-1', self::ACTOR);

        self::assertSame(
            [11],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'an unresolvable account is dropped, and does not take the resolvable one with it'
        );
    }

    /**
     * An officer who has charged nothing sees nothing.
     */
    public function testAnUnchargedActorYieldsAnEmptyScopeNotEverything(): void
    {
        self::assertSame([], $this->scope->chargedAccountDbIds(self::ACTOR));
    }

    /**
     * FR-055: an event type outside funding and charging must not count.
     */
    public function testChargesOfOtherEventTypesAreNotCounted(): void
    {
        $this->account('acc-1', 11);
        $this->account('acc-2', 12);
        $this->account('acc-3', 13);
        $this->charge('acc-1', self::ACTOR, 'CURRENCY_UPDATED');
        $this->charge('acc-2', self::ACTOR, 'ACCOUNT_DEACTIVATED');
        $this->charge('acc-3', self::ACTOR, 'ACCOUNT_CHARGED');

        self::assertSame(
            [13],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'only funding and charging count; a rename or a deactivation is touching an account, not charging it'
        );
    }

    /**
     * FR-015's funding half of the pair, asserted on its own.
     */
    public function testAFundingChargeCountsWithoutAnySettlement(): void
    {
        $this->account('acc-1', 11);
        $this->charge('acc-1', self::ACTOR, 'ACCOUNT_FUNDED');

        self::assertSame(
            [11],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'FR-055 scopes by account funding as well as by balance-charging'
        );
    }

    /**
     * Both halves of the pair on one account.
     */
    public function testFundingAndChargingOneAccountYieldItOnce(): void
    {
        $this->account('acc-1', 11);
        $this->charge('acc-1', self::ACTOR, 'ACCOUNT_FUNDED');
        $this->charge('acc-1', self::ACTOR, 'ACCOUNT_CHARGED');
        $this->charge('acc-1', self::ACTOR, 'ACCOUNT_FUNDED');

        self::assertSame(
            [11],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'the pair is a set of event types, and an account appears in it once'
        );
    }

    public function testAnEntityIdlessEventIsNotCounted(): void
    {
        $this->audit->save($this->event(null, self::ACTOR));

        self::assertSame(
            [],
            $this->scope->chargedAccountDbIds(self::ACTOR),
            'an event with no subject cannot name an account'
        );
    }

    /**
     * A04 source #3: an officer whose approval contributed to a posted aggregate movement
     * is eligible for the account that movement charged.
     *
     * Officer A approves transaction A, Officer B approves transaction B, both on the same sheet.
     * Settlement posts one aggregate movement charging acc-1. Both A and B are eligible for acc-1.
     */
    public function testContributingOfficerIsEligibleForAggregateMovementCharge(): void
    {
        $sheet = $this->sheet('sheet-1', 100);
        $account = $this->account('acc-1', 200);

        // Officer A approves transaction A.
        $txA = $this->transaction('tx-a', $sheet->dbId, 'officer-a', Decision::Approve, 'APPROVED');
        $this->transactions->save($txA);

        // Officer B approves transaction B.
        $txB = $this->transaction('tx-b', $sheet->dbId, 'officer-b', Decision::Approve, 'APPROVED');
        $this->transactions->save($txB);

        // Aggregate movement posted for the sheet, charging acc-1.
        $movement = new \OCA\PettyCash\Domain\Account\AccountMovement(
            'mov-1',
            MovementType::Consumption,
            \OCA\PettyCash\Domain\Shared\Money::of(125000, CurrencyCode::fromString('TST')),
            \OCA\PettyCash\Domain\Shared\Money::of(0, CurrencyCode::fromString('TST')),
            'Aggregate settlement',
            'cmd-1',
            'rev-a',
            null,
            1,
            null,
            $account->id,
            'dec-a',
            $sheet->publicId
        );
        $this->movements->mapAccount(200, 'acc-1');
        $this->movements->save($movement);

        // Both contributing officers are eligible for the charged account.
        self::assertSame([200], $this->scope->chargedAccountDbIds('officer-a'), 'A contributed an approval');
        self::assertSame([200], $this->scope->chargedAccountDbIds('officer-b'), 'B contributed an approval');
        self::assertSame([], $this->scope->chargedAccountDbIds('officer-c'), 'C contributed nothing');
    }

    /**
     * A04 source #3: a rejected transaction's actor does NOT gain eligibility merely from
     * being on the sheet. Only APPROVED transactions contribute.
     */
    public function testRejectingOfficerIsNotEligibleFromAggregateMovement(): void
    {
        $sheet = $this->sheet('sheet-2', 101);
        $account = $this->account('acc-2', 201);

        // Officer A approves (contributes).
        $txA = $this->transaction('tx-c', $sheet->dbId, 'officer-a', Decision::Approve, 'APPROVED');
        $this->transactions->save($txA);

        // Officer C rejects (does NOT contribute).
        $txC = $this->transaction('tx-d', $sheet->dbId, 'officer-c', Decision::Reject, 'REJECTED');
        $this->transactions->save($txC);

        $movement = new \OCA\PettyCash\Domain\Account\AccountMovement(
            'mov-2',
            MovementType::Consumption,
            \OCA\PettyCash\Domain\Shared\Money::of(50000, CurrencyCode::fromString('TST')),
            \OCA\PettyCash\Domain\Shared\Money::of(0, CurrencyCode::fromString('TST')),
            'Aggregate settlement',
            'cmd-2',
            'rev-c',
            null,
            2,
            null,
            $account->id,
            'dec-c',
            $sheet->publicId
        );
        $this->movements->mapAccount(201, 'acc-2');
        $this->movements->save($movement);

        self::assertSame([201], $this->scope->chargedAccountDbIds('officer-a'), 'A contributed');
        self::assertSame([], $this->scope->chargedAccountDbIds('officer-c'), 'C rejected — no eligibility');
    }

    /**
     * T017: historical revision exclusion — only effective final APPROVE decisions contribute.
     * A finance APPROVE recorded on a transaction whose final outcome is not APPROVED
     * (e.g. superseded by a later return) does not grant eligibility.
     */
    public function testHistoricalRevisionDoesNotContributeToEligibility(): void
    {
        $sheet = $this->sheet('sheet-4', 103);
        $account = $this->account('acc-4', 203);

        // Officer A's finance APPROVE, final outcome APPROVED — contributes.
        $txA = $this->transaction('tx-f', $sheet->dbId, 'officer-a', Decision::Approve, 'APPROVED');
        $this->transactions->save($txA);

        // Officer B's finance APPROVE was superseded: final outcome REJECTED — does not contribute.
        $txB = $this->transaction('tx-g', $sheet->dbId, 'officer-b', Decision::Approve, 'REJECTED');
        $this->transactions->save($txB);

        $movement = new \OCA\PettyCash\Domain\Account\AccountMovement(
            'mov-4',
            MovementType::Consumption,
            \OCA\PettyCash\Domain\Shared\Money::of(50000, CurrencyCode::fromString('TST')),
            \OCA\PettyCash\Domain\Shared\Money::of(0, CurrencyCode::fromString('TST')),
            'Aggregate settlement',
            'cmd-4',
            'rev-g',
            null,
            4,
            null,
            $account->id,
            'dec-g',
            $sheet->publicId
        );
        $this->movements->mapAccount(203, 'acc-4');
        $this->movements->save($movement);

        self::assertSame([203], $this->scope->chargedAccountDbIds('officer-a'), 'A\'s effective approval contributes');
        self::assertSame([], $this->scope->chargedAccountDbIds('officer-b'), 'B\'s historical approval does not');
    }

    /**
     * A pending transaction (finalOutcome null) does NOT contribute to eligibility.
     */
    public function testPendingTransactionDoesNotContributeToEligibility(): void
    {
        $sheet = $this->sheet('sheet-3', 102);
        $account = $this->account('acc-3', 202);

        // Officer A's transaction is still pending (no final outcome).
        $txA = $this->transaction('tx-e', $sheet->dbId, 'officer-a', Decision::Approve, null);
        $this->transactions->save($txA);

        $movement = new \OCA\PettyCash\Domain\Account\AccountMovement(
            'mov-3',
            MovementType::Consumption,
            \OCA\PettyCash\Domain\Shared\Money::of(50000, CurrencyCode::fromString('TST')),
            \OCA\PettyCash\Domain\Shared\Money::of(0, CurrencyCode::fromString('TST')),
            'Aggregate settlement',
            'cmd-3',
            'rev-e',
            null,
            3,
            null,
            $account->id,
            'dec-e',
            $sheet->publicId
        );
        $this->movements->mapAccount(202, 'acc-3');
        $this->movements->save($movement);

        self::assertSame([], $this->scope->chargedAccountDbIds('officer-a'), 'pending — no eligibility yet');
    }

    /**
     * Multiple accounts and currencies without cross-account eligibility leakage.
     */
    public function testMultipleAccountsNoCrossAccountLeakage(): void
    {
        $acc1 = $this->account('acc-leak-1', 301);
        $acc2 = $this->account('acc-leak-2', 302);

        // Officer A charged acc-1 only.
        $this->charge('acc-leak-1', 'officer-a');

        // Officer B charged acc-2 only.
        $this->charge('acc-leak-2', 'officer-b');

        self::assertSame([301], $this->scope->chargedAccountDbIds('officer-a'), 'A sees only acc1');
        self::assertSame([302], $this->scope->chargedAccountDbIds('officer-b'), 'B sees only acc2');
        self::assertSame([], $this->scope->chargedAccountDbIds('officer-c'), 'C sees nothing');
    }

    private function charge(string $accountPublicId, string $actorUid, string $eventType = 'ACCOUNT_CHARGED'): void
    {
        $this->audit->save($this->event($accountPublicId, $actorUid, $eventType));
    }

    private function event(?string $entityId, string $actorUid, string $eventType = 'ACCOUNT_CHARGED'): \OCA\PettyCash\Domain\Audit\AuditEvent
    {
        return new \OCA\PettyCash\Domain\Audit\AuditEvent(
            (string) Uuid::random(),
            null,
            null,
            null,
            '',
            null,
            'account',
            $entityId,
            $eventType,
            $actorUid,
            'Officer',
            'FINANCE',
            null,
            '{}',
            '{}',
            (string) Uuid::random(),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC'))
        );
    }

    private function account(string $publicId, int $dbId): PettyCashAccount
    {
        $currency = Currency::create('TST', 'Charged Scope Test Currency', 2);
        $account = new PettyCashAccount(
            $publicId,
            'employee1',
            CurrencyCode::fromString('TST'),
            $currency,
            0,
            true,
            0,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            'employee1',
            null,
            null,
            $dbId
        );
        $this->accounts->save($account);

        self::assertNotNull(
            $this->accounts->findByPublicId($publicId),
            'the derivation resolves accounts by public id, so this fixture must be findable that way'
        );

        return $this->accounts->findByPublicId($publicId);
    }

    private function sheet(string $publicId, int $dbId): ExpenseSheet
    {
        $sheet = ExpenseSheet::open(
            $publicId,
            'employee1',
            'acc-sheet',
            CurrencyCode::fromString('TST'),
            'Test Sheet'
        );
        $sheet->dbId = $dbId;
        $this->sheets->save($sheet);

        return $this->sheets->findByPublicId($publicId);
    }

    private function transaction(
        string $publicId,
        int $sheetDbId,
        string $actorUid,
        Decision $financeDecision,
        ?string $finalOutcome
    ): \OCA\PettyCash\Domain\Expense\ExpenseTransaction
    {
        $currency = Currency::create('TST', 'Tx Test Currency', 2);
        $revision = \OCA\PettyCash\Domain\Expense\TransactionRevision::draft(
            'rev-' . $publicId,
            1,
            new \DateTimeImmutable('2026-01-01', new \DateTimeZone('UTC')),
            \OCA\PettyCash\Domain\Shared\Money::positive(50000, CurrencyCode::fromString('TST'))
        );
        $revision->complete('Test', 'CC001', 'CC001', 'Cost Center 1', 1, 'Office Supplies', 1, true);
        $revision->publicId = 'pub-rev-' . $publicId;
        $revision->dbId = 1;
        $revision->transactionDbId = 1;

        $tx = new \OCA\PettyCash\Domain\Expense\ExpenseTransaction(
            $publicId,
            'purchaser-1',
            $revision,
            $sheetDbId,
            null,
            null,
            0,
            null,
            $publicId
        );
        $tx->activate($revision);
        $d1 = $tx->recordDecision(WorkflowStage::CostCenter, Decision::Approve, 'Fine', 'manager-1', 'Manager One', 'COST_CENTER_MANAGER', (string) Uuid::random());
        $d2 = $tx->recordDecision(WorkflowStage::Senior, Decision::Approve, 'Reviewed', 'senior-1', 'Senior One', 'SENIOR_MANAGER', (string) Uuid::random());
        $d3 = $tx->recordDecision(WorkflowStage::Finance, $financeDecision, 'Finance decision', $actorUid, 'Officer', 'FINANCE', (string) Uuid::random());
        $this->decisions->save($d1);
        $this->decisions->save($d2);
        $this->decisions->save($d3);
        $tx->finalOutcome = $finalOutcome;

        return $tx;
    }
}
