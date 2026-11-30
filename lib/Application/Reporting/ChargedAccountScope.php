<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\Reporting;

use OCA\PettyCash\Application\Audit\ConfigurationEventType;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Account\Repository\AccountMovementRepository;
use OCA\PettyCash\Domain\Account\Repository\AccountRepository;
use OCA\PettyCash\Domain\Audit\Repository\AuditEventRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\Repository\WorkflowDecisionRepository;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;

/**
 * FR-016 and FR-055: which accounts a finance officer may see beyond their own.
 *
 * ## Why this exists as its own collaborator
 *
 * FR-055 requires configuration audit to be visible to finance officers "for accounts they charge",
 * and until T294 nothing recorded a charge at all, so there was no such thing as a charged account
 * to scope over. T106 hit the resulting gap and stopped rather than inventing a way to answer it:
 * the one row that *did* hold the answer was `pettycash_command_results.actor_uid`, reachable only
 * one command at a time, and deriving the answer from there would have coupled
 * `IdempotencyService`'s port to a reporting concern.
 *
 * T294 removed that trap. A charge now writes an `ACCOUNT_CHARGED` event to the configuration audit
 * stream naming the account in `entity_id`, which is the record FR-017 asks for anyway — so the
 * derivation reads the audit trail rather than the command log, needs no schema change, and does
 * not touch a port that idempotency depends on. No migration, and so no approval-gated baseline
 * reset.
 *
 * ## Two event types, because FR-055 names two kinds of thing
 *
 * FR-055 says an officer's charged accounts are the subjects of their own "account funding **and**
 * balance-charging" configuration audit events, and that an event type outside that pair "MUST NOT
 * count toward the set, because touching an account is not charging it". So the pair is a set of two
 * event types and this method reads both.
 *
 * Until T369 it read one. `AccountService::charge()` wrote no configuration event at all, so an
 * officer who had **funded** an account and had not yet settled anything against it had no event of
 * either kind naming that account — and therefore no configuration-audit visibility, and no place in
 * the `accounts` report. The requirement's own clarification had anticipated exactly this: "relying
 * on the transaction-audit decision alone would leave this scope empty for every officer who had
 * actually charged an account." T294 closed the settlement half of that sentence; this closes the
 * funding half.
 *
 * ## Per-officer derivation (A04)
 *
 * Charged-account reporting eligibility is per-officer, not instance-wide. An officer's charged
 * accounts are the subjects of *that officer's own* funding/charging events — not every event in
 * the stream. A rejecting trigger actor who wrote no charge appears nowhere here, so rejection alone
 * confers no eligibility.
 *
 * ## Eligibility sources (A04 / T019)
 *
 * Charged-account eligibility is the union of three legitimate sources:
 *
 * 1. **Actual funding performed by the officer** — `ACCOUNT_FUNDED` configuration events where
 *    `actor_uid` matches the officer.
 * 2. **Actual legacy consumption attributable to the officer** — `ACCOUNT_CHARGED` configuration
 *    events where `actor_uid` matches the officer (legacy per-transaction charges written before
 *    aggregate settlement, plus the trigger actor's own aggregate charge).
 * 3. **Effective approval contributions to posted aggregate movements** — for each aggregate
 *    movement (one carrying `sheet_public_id`), resolve the sheet's transactions whose effective
 *    final outcome is `APPROVED`, their finance-stage APPROVE decisions, and the actual approving
 *    actor identities. An officer whose approval contributed to a posted aggregate movement is
 *    eligible for the account that movement charged.
 *
 * A rejection-triggered aggregate movement must not establish eligibility for its rejecting actor
 * merely because that actor triggered the posting. The rejecting trigger writes no
 * `ACCOUNT_CHARGED` event of their own (settlement writes exactly one, attributed to the trigger
 * actor as the executor of the financial posting), and contribution eligibility comes only from
 * source #3 above — which excludes rejected transactions.
 *
 * Pending approvals and fully rejected sheets grant no financial reporting eligibility: no
 * aggregate movement exists for them, so source #3 finds nothing, and sources #1 and #2 find no
 * events written by the officer for those accounts.
 *
 * An account that cannot be resolved is dropped rather than reported as a scope member, because
 * `configurationAuditScope()` widens from the ids it is given and a fabricated id would widen the
 * visible set to include an account the caller cannot name.
 *
 * Returned as dbIds because that is what `ReportQuery::configurationAuditScope()` takes.
 */
final readonly class ChargedAccountScope
{
    /**
     * The configuration events that put an account in a finance officer's scope: FR-015's funding and
     * FR-043's settlement consumption.
     *
     * A `const` list rather than a second literal, so the vocabulary lives in
     * {@see ConfigurationEventType} and this class cannot come to name a third thing as a charge
     * without the enum changing too. Order is irrelevant — the result is a set.
     *
     * @var list<string>
     */
    public function __construct(
        private AuditEventRepository $configurationAudit,
        private AccountRepository $accounts,
        private AccountMovementRepository $movements,
        private ExpenseSheetRepository $sheets,
        private ExpenseTransactionRepository $transactions,
        private WorkflowDecisionRepository $decisions
    ) {}

    /**
     * The surrogate keys of every account *this actor* has funded or charged, plus every account
     * charged by an aggregate movement to which this actor contributed an approval.
     *
     * Derived per-officer (A04): only events whose `actor_uid` matches `$actorUid` count for
     * sources #1 and #2. For source #3, the movement's provenance is resolved server-side from
     * the actual posted aggregate movement — its sheet, its APPROVED transactions, and their
     * finance approval decisions — never from role assignments, actor names, or client data.
     *
     * ## Source #2 excludes aggregate-origin charges
     *
     * `ACCOUNT_CHARGED` events are written truthfully by settlement — attributed to the trigger
     * actor as the executor of the financial posting — but an `ACCOUNT_CHARGED` event whose
     * movement is an aggregate movement must not independently grant eligibility to that actor.
     * Otherwise the rejecting trigger actor would gain charged-account eligibility merely from
     * posting the movement. `findChargeEntityIdsForActor()` excludes these by matching
     * `after_json.movement_id` against the aggregate movement IDs from
     * `AccountMovementRepository::findAggregateMovementIds()`. Legacy per-transaction charges
     * (whose movements carry `sheet_public_id = NULL`) are unaffected.
     *
     * An officer who has charged nothing and contributed to no posted aggregate sees nothing —
     * an empty scope, never "all", which is the safe direction to fail. FR-055 requires that empty
     * case to stay a *true* zero rather than becoming a widened scope.
     *
     * @param string $actorUid the officer whose charged accounts are being derived
     * @return list<int>
     */
    public function chargedAccountDbIds(string $actorUid): array
    {
        $dbIds = [];

        // Load aggregate movements once: their IDs exclude aggregate-origin charges from source
        // #2, and their provenance drives source #3.
        $aggregateMovements = $this->movements->findAggregateMovements();
        $aggregateMovementIds = array_map(
            static fn (AccountMovement $m): string => $m->id,
            $aggregateMovements
        );

        // Source #1 + #2: accounts this officer personally funded or charged, from their own
        // configuration audit events. ACCOUNT_CHARGED events from aggregate settlement are
        // excluded here — their eligibility is decided by source #3 only.
        $chargedEntityIds = $this->configurationAudit->findChargeEntityIdsForActor(
            $actorUid,
            $aggregateMovementIds
        );
        foreach ($chargedEntityIds as $publicId) {
            $account = $this->accounts->findByPublicId($publicId);
            if ($account !== null && $account->dbId !== null) {
                $dbIds[] = $account->dbId;
            }
        }

        // Source #3: accounts charged by aggregate movements to which this officer contributed
        // an effective approval. Resolve the movement's provenance server-side.
        foreach ($aggregateMovements as $movement) {
            if ($movement->sheetPublicId === null || $movement->accountPublicId === null) {
                continue;
            }

            $sheet = $this->sheets->findByPublicId($movement->sheetPublicId);
            if ($sheet === null) {
                continue;
            }

            if (!$this->officerContributedToSheet($actorUid, $sheet)) {
                continue;
            }

            $account = $this->accounts->findByPublicId($movement->accountPublicId);
            if ($account !== null && $account->dbId !== null) {
                $dbIds[] = $account->dbId;
            }
        }

        return array_values(array_unique($dbIds));
    }

    /**
     * Whether `$actorUid` contributed an effective approval to `$sheet`'s posted aggregate
     * movement. Only transactions whose effective final outcome is `APPROVED` contributed;
     * rejected or pending transactions are excluded. Historical decisions that did not
     * contribute to the recorded movement are excluded.
     *
     * @return bool
     */
    private function officerContributedToSheet(string $actorUid, \OCA\PettyCash\Domain\Expense\ExpenseSheet $sheet): bool
    {
        $transactions = $this->transactions->findBySheetId((int)$sheet->dbId);

        // Collect surrogate keys of APPROVED-final transactions for a batched decision read.
        // `ExpenseTransaction::getDecisions()` returns an empty array for database-loaded
        // transactions (decisions are not hydrated by mapRow), so decisions must be resolved
        // through the WorkflowDecisionRepository instead.
        $approvedTxIds = [];
        foreach ($transactions as $tx) {
            if ($tx->finalOutcome === 'APPROVED') {
                $approvedTxIds[] = $tx->dbId;
            }
        }
        if ($approvedTxIds === []) {
            return false;
        }

        // Index decisions by transaction public UUID for lookup.
        $decisionMap = [];
        foreach ($this->decisions->findByTransactionIds($approvedTxIds) as $decision) {
            $decisionMap[$decision->transactionId][] = $decision;
        }

        foreach ($transactions as $tx) {
            if ($tx->finalOutcome !== 'APPROVED') {
                continue;
            }
            foreach ($decisionMap[$tx->publicId] ?? [] as $decision) {
                if ($decision->stage === WorkflowStage::Finance
                    && $decision->decision() === Decision::Approve
                    && $decision->actorUid === $actorUid
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
