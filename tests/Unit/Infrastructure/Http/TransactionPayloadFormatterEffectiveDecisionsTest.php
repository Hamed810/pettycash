<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowDecision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Http\TransactionPayloadFormatter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTransactionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository;
use PHPUnit\Framework\TestCase;

/**
 * FR-094: `TransactionDetail.effectiveDecisions` is the server-computed projection the
 * purchaser decision summary consumes.
 *
 * The selection semantics are the existing authoritative ones — active-revision scoping plus
 * `SheetTotals::effectiveOutcome()` — so this suite pins them at the seam the frontend reads:
 * a draft and a return-concluded revision present `[]`, a pending-review transaction keeps the
 * approvals it has already earned, a terminal rejection keeps the approvals before it, and a
 * resubmitted transaction presents only its own revision's decisions. The full `decisions[]`
 * history beside it is asserted unchanged in the same payloads, because the projection must
 * never become a replacement for the audit history it is computed from.
 */
final class TransactionPayloadFormatterEffectiveDecisionsTest extends TestCase
{
    private const TYPE_UUID = '33333333-3333-4333-8333-333333333333';

    public function testADraftWithoutDecisionsPresentsNoEffectiveDecisions(): void
    {
        $payload = $this->formatter()->detail($this->transaction($this->revision('rev-1', 1, true)));

        self::assertSame([], $payload['effectiveDecisions'], 'A draft has no effective decisions');
    }

    public function testACostCenterApprovalSurvivesWhileSeniorReviewIsPending(): void
    {
        // FR-094's retention rule: an awaiting-review transaction is not an empty one. The
        // cost-center approval is recorded on the active revision and remains effective while
        // the next stage has not decided.
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertCount(1, $projection);
        self::assertSame('COST_CENTER', $projection[0]['stage']);
        self::assertSame('APPROVE', $projection[0]['decision']);
    }

    public function testASeniorApprovalKeepsBothStagesWhileFinanceReviewIsPending(): void
    {
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Approve));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(
            ['COST_CENTER', 'SENIOR'],
            array_column($projection, 'stage'),
            'Both earned approvals remain effective while finance has not decided'
        );
    }

    public function testASeniorRejectionPresentsTheCostCenterApprovalAndTheSeniorRejection(): void
    {
        // A rejection is terminal, not an invalidation: the approval recorded before it on the
        // same revision stays true, and the owner-approved scenario presents both.
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Reject));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(
            [['stage' => 'COST_CENTER', 'decision' => 'APPROVE'], ['stage' => 'SENIOR', 'decision' => 'REJECT']],
            array_map(static fn (array $entry): array => ['stage' => $entry['stage'], 'decision' => $entry['decision']], $projection)
        );
    }

    public function testAFinanceRejectionPresentsAllThreeStagesInOrder(): void
    {
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Approve));
        $this->givenDecision($this->decision('d-finance', 'rev-1', WorkflowStage::Finance, Decision::Reject));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(['COST_CENTER', 'SENIOR', 'FINANCE'], array_column($projection, 'stage'));
        self::assertSame('REJECT', $projection[2]['decision']);
    }

    public function testFinalApprovalPresentsThreeApproveDecisions(): void
    {
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Approve));
        $this->givenDecision($this->decision('d-finance', 'rev-1', WorkflowStage::Finance, Decision::Approve));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(['COST_CENTER', 'SENIOR', 'FINANCE'], array_column($projection, 'stage'));
        self::assertSame(['APPROVE', 'APPROVE', 'APPROVE'], array_column($projection, 'decision'));
    }

    public function testAReturnPresentsNoDecisionAtAll(): void
    {
        // A revision whose review concluded in a RETURN presents nothing as currently effective:
        // the RETURN itself is never shown and the approval that preceded it on the same
        // revision is not resurrected (FR-094; `SheetTotals::effectiveOutcome()` resolves the
        // return to pending).
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-return', 'rev-1', WorkflowStage::Senior, Decision::Return));

        $payload = $this->formatter()->detail($transaction);

        self::assertSame([], $payload['effectiveDecisions']);
        self::assertCount(2, $payload['decisions'], 'The full history, including the RETURN, is unchanged');
    }

    public function testAReturnAtTheFirstStagePresentsNoDecision(): void
    {
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-return', 'rev-1', WorkflowStage::CostCenter, Decision::Return));

        self::assertSame([], $this->formatter()->detail($transaction)['effectiveDecisions']);
    }

    public function testSupersededRevisionDecisionsAreExcluded(): void
    {
        // The active revision carries no decisions yet; every recorded decision belongs to the
        // superseded revision and is excluded by the active-revision scoping alone.
        $transaction = $this->transaction($this->revision('rev-2', 2, true));
        $this->givenDecision($this->decision('d-old-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve));
        $this->givenDecision($this->decision('d-old-senior', 'rev-1', WorkflowStage::Senior, Decision::Approve));

        $payload = $this->formatter()->detail($transaction);

        self::assertSame([], $payload['effectiveDecisions'], 'A resubmitted transaction presents only its own revision');
        self::assertCount(2, $payload['decisions'], 'The superseded history stays in decisions[]');
    }

    public function testAResubmittedTransactionPresentsOnlyItsOwnRevisionDecision(): void
    {
        // The correction lifecycle: revision 1 was approved at cost center and returned at
        // senior; the resubmitted revision 2 has been approved at cost center again. The
        // projection shows the new revision's approval — never revision 1's — while the full
        // history keeps all three decisions.
        $transaction = $this->transaction($this->revision('rev-2', 2, true));
        $this->givenDecision($this->decision('d-r1-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve, at: '2026-11-20 09:00:00'));
        $this->givenDecision($this->decision('d-r1-return', 'rev-1', WorkflowStage::Senior, Decision::Return, at: '2026-11-20 10:00:00'));
        $this->givenDecision($this->decision('d-r2-cc', 'rev-2', WorkflowStage::CostCenter, Decision::Approve, at: '2026-11-21 09:00:00'));

        $payload = $this->formatter()->detail($transaction);

        $projection = $payload['effectiveDecisions'];
        self::assertCount(1, $projection);
        self::assertSame('d-r2-cc', $projection[0]['id'], 'Only the active revision\'s decision is presented');
        self::assertSame('COST_CENTER', $projection[0]['stage']);
        self::assertSame('APPROVE', $projection[0]['decision']);
        self::assertCount(3, $payload['decisions'], 'decisions[] keeps the complete cross-revision history');
    }

    public function testOrderingIsCostCenterThenSeniorThenFinanceRegardlessOfDecisionTime(): void
    {
        // The senior approved before the cost center did (clock skew or backdated rows); the
        // presentation order is still the stage order, not the decision order.
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve, at: '2026-11-20 12:00:00'));
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Approve, at: '2026-11-20 08:00:00'));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(['COST_CENTER', 'SENIOR'], array_column($projection, 'stage'));
    }

    public function testAtMostOneDecisionPerStageIsPresented(): void
    {
        // Defensive against a unique-index violation: the first recorded decision at a stage
        // wins and no stage ever contributes two entries.
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision($this->decision('d-first', 'rev-1', WorkflowStage::CostCenter, Decision::Approve, at: '2026-11-20 08:00:00'));
        $this->givenDecision($this->decision('d-second', 'rev-1', WorkflowStage::CostCenter, Decision::Reject, at: '2026-11-20 09:00:00'));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertCount(1, $projection);
        self::assertSame('d-first', $projection[0]['id']);
        self::assertNotSame('REJECT', $projection[0]['decision']);
    }

    public function testTheProjectionReusesTheDecisionSerializationVerbatim(): void
    {
        // Reviewer identity, stage, decision value, timestamp and explanation are the recorded
        // ones, serialized through the same `decision()` mapper as the history — the projection
        // cannot invent or rewrite them.
        $transaction = $this->transaction($this->revision('rev-1', 1, true));
        $this->givenDecision(
            $this->decision('d-cc', 'rev-1', WorkflowStage::CostCenter, Decision::Approve, actorName: 'Alice Reviewer', role: 'MANAGER')
        );
        $this->givenDecision($this->decision('d-senior', 'rev-1', WorkflowStage::Senior, Decision::Reject, actorName: 'Bob Senior', role: 'SENIOR'));

        $projection = $this->formatter()->detail($transaction)['effectiveDecisions'];

        self::assertSame(
            [
                [
                    'id' => 'd-cc',
                    'stage' => 'COST_CENTER',
                    'decision' => 'APPROVE',
                    'explanation' => null,
                    'actor' => ['userId' => 'manager-d-cc', 'displayName' => 'Alice Reviewer', 'role' => 'MANAGER'],
                    'decidedAt' => '2026-11-20T08:00:00+00:00',
                    'revisionId' => 'rev-1',
                ],
                [
                    'id' => 'd-senior',
                    'stage' => 'SENIOR',
                    'decision' => 'REJECT',
                    'explanation' => 'Explanation for d-senior',
                    'actor' => ['userId' => 'manager-d-senior', 'displayName' => 'Bob Senior', 'role' => 'SENIOR'],
                    'decidedAt' => '2026-11-20T08:00:00+00:00',
                    'revisionId' => 'rev-1',
                ],
            ],
            $projection
        );
    }

    private function givenDecision(WorkflowDecision $decision): void
    {
        $this->decisionRepository->save($decision);
    }

    private function decision(
        string $id,
        string $revisionId,
        WorkflowStage $stage,
        Decision $decision,
        string $actorName = 'Reviewer',
        string $role = 'MANAGER',
        string $at = '2026-11-20 08:00:00'
    ): WorkflowDecision {
        // `create()` enforces the domain's explanation rule (REJECT/RETURN carry one); the
        // persistence-shaped fields are set afterwards exactly as `mapRow()` would.
        $recorded = WorkflowDecision::create(
            $id,
            'tx-1',
            $revisionId,
            $stage,
            $decision,
            $decision === Decision::Approve ? null : 'Explanation for ' . $id,
            'cmd-' . $id
        );
        $recorded->decidedAt = new DateTimeImmutable($at, new DateTimeZone('UTC'));
        $recorded->actorUid = 'manager-' . $id;
        $recorded->actorName = $actorName;
        $recorded->actorRole = $role;
        $recorded->publicId = $id;

        return $recorded;
    }

    private function transaction(TransactionRevision $activeRevision, int $dbId = 7): ExpenseTransaction
    {
        $transaction = new ExpenseTransaction(
            'tx-1',
            'purchaser-1',
            $activeRevision,
            null,
            dbId: $dbId,
            publicId: 'tx-1'
        );
        $this->transactions->save($transaction);

        return $transaction;
    }

    private function revision(string $id, int $number, bool $active): TransactionRevision
    {
        $revision = TransactionRevision::draft(
            $id,
            $number,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(50000, CurrencyCode::fromString('IRR'))
        );
        $revision->complete('Description', 'cc-1', 'CC-1', 'Cost Center', 7, 'Travel', 9, false, self::TYPE_UUID);
        if ($active) {
            $revision->activate();
        }

        return $revision;
    }

    private function formatter(): TransactionPayloadFormatter
    {
        return new TransactionPayloadFormatter(
            $this->decisionRepository,
            new InMemoryEvidenceRepository(),
            new InMemoryCostCenterRepository(),
            new InMemoryCurrencyRepository(),
            new InMemoryRoleAssignmentRepository(),
            new InMemoryExpenseSheetRepository(),
            new InMemoryCurrentUser('purchaser-1'),
            new InMemoryExpenseTypeRepository(),
            new InMemoryAuditEventRepository()
        );
    }

    private InMemoryWorkflowDecisionRepository $decisionRepository;

    private InMemoryExpenseTransactionRepository $transactions;

    protected function setUp(): void
    {
        $this->transactions = new InMemoryExpenseTransactionRepository();
        $this->decisionRepository = new InMemoryWorkflowDecisionRepository(transactions: $this->transactions);
    }
}
