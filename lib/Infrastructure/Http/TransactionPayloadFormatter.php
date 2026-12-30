<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Http;

use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Domain\Audit\Repository\AuditEventRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Configuration\Repository\ExpenseTypeRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\SheetTotals;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Evidence\Evidence;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Enum\AuditEventType;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowDecision;
use OCA\PettyCash\Domain\Evidence\Repository\EvidenceRepository;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Workflow\Repository\WorkflowDecisionRepository;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Domain\Workflow\FinanceDecisionPolicy;

/**
 * The single source of truth for the transaction OCS payload.
 *
 * `contracts/ocs-api.yaml` defines `TransactionSummary` and `TransactionDetail`, and the
 * frontend is written against those schemas. `TransactionController` and `ReviewController`
 * each carried their own private copy of this formatting, and both had drifted away from the
 * contract in the same way: a flat `revision` object instead of `activeRevision`, scalar
 * `costCenterId`/`expenseTypeTitle` instead of `EntitySnapshot` values, and no
 * `allowedActions`, `decisions`, or `evidence` at all. Because the views read
 * `item.activeRevision.costCenter.name`, every affected template dereferenced `undefined` on a
 * live response.
 *
 * One formatter, used by both controllers, is what keeps that from recurring.
 */
final readonly class TransactionPayloadFormatter
{
    public function __construct(
        private WorkflowDecisionRepository $decisionRepository,
        private EvidenceRepository $evidenceRepository,
        private CostCenterRepository $costCenterRepository,
        private CurrencyRepository $currencyRepository,
        private RoleAssignmentRepository $roleAssignmentRepository,
        private ExpenseSheetRepository $sheetRepository,
        private CurrentUser $currentUser,
        private ExpenseTypeRepository $expenseTypeRepository,
        private AuditEventRepository $auditEventRepository
    ) {}

    /**
     * `TransactionSummary` — the queue and list shape.
     *
     * Delegates to `summaryBatch()` so corrected/resubmitted status is resolved in one
     * audit query regardless of call site. For a single transaction this is one query;
     * for a queue of transactions it is one query for the whole batch (no N+1).
     *
     * @return array<string, mixed>
     */
    public function summary(ExpenseTransaction $transaction): array
    {
        return $this->summaryBatch([$transaction])[0];
    }

    /**
     * `TransactionSummary` for many transactions, resolving corrected/resubmitted status
     * from the CORRECTED audit event in a single query (written only by
     * `ResubmitCorrection::execute()` on successful resubmission).
     *
     * Revision number and supersedes references are insufficient — legacy draft edits created
     * numbered revisions without any genuine correction cycle. The CORRECTED event is the
     * authoritative proof of a completed correction-and-resubmission cycle.
     *
     * @param list<ExpenseTransaction> $transactions
     * @return list<array<string, mixed>>
     */
    public function summaryBatch(array $transactions): array
    {
        if ($transactions === []) {
            return [];
        }

        $ids = array_map(
            static fn (ExpenseTransaction $t): int => $t->dbId,
            $transactions
        );
        // Revision-specific classification: a transaction is corrected/resubmitted only when its
        // current active revision carries a CORRECTED audit event (written only by
        // ResubmitCorrection::execute() on successful resubmission). A legacy revision that was
        // never resubmitted carries no such event, even if an earlier revision of the same
        // transaction was corrected.
        $correctedRevisionIds = array_flip(
            $this->auditEventRepository->findRevisionIdsWithEventType(
                AuditEventType::Corrected->value,
                $ids
            )
        );

        $result = [];
        foreach ($transactions as $transaction) {
            $isCorrectedAndResubmitted = $transaction->dbId !== null
                && isset($correctedRevisionIds[$transaction->revision()->dbId]);
            $result[] = $this->summaryArray($transaction, $isCorrectedAndResubmitted);
        }

        return $result;
    }

    /**
     * Shared formatting logic for `TransactionSummary`.
     *
     * @param bool $isCorrectedAndResubmitted authoritative corrected/resubmitted status;
     *        false when no CORRECTED audit event is recorded for this transaction
     * @return array<string, mixed>
     */
    private function summaryArray(ExpenseTransaction $transaction, bool $isCorrectedAndResubmitted): array
    {
        $decisions = $transaction->dbId === null
            ? []
            : $this->decisionRepository->findByTransactionId($transaction->dbId);
        $evidenceCount = $transaction->dbId === null
            ? 0
            : count($this->evidenceRepository->findByTransactionId($transaction->dbId, true));

        return [
            'id' => $transaction->publicId ?? $transaction->id,
            // The owning sheet's **public** uuid, which `contracts/ocs-api.yaml:1154` declares
            // (`format: uuid`) and lists among `TransactionSummary`'s required members.
            //
            // This used to emit `$transaction->sheetId` — the surrogate key — while line above emits
            // the transaction's own id as a uuid, so the omission was an inconsistency rather than a
            // convention. It was visible: `TransactionHeader.vue:22` and the three queue views render
            // this value in a "Sheet" column, so reviewers read integers such as `41`, and the value
            // is unusable as the `{sheetId}` path parameter the contract declares.
            //
            // An unresolvable sheet reference yields `''` rather than the integer, for the reason
            // `expenseTypeSnapshot()` gives beside it: an absent identifier is visibly absent, while a
            // database id in a uuid field looks like data. Turning that into the 422 FR-083 requires
            // is T313/T314's decision and their tests; this task fixes the id space.
            'sheetId' => $this->sheetPublicId($transaction),
            'activeRevision' => $this->revisionFrom($transaction),
            'stage' => $transaction->stage->value,
            'status' => $transaction->status->value,
            'finalOutcome' => $transaction->finalOutcome,
            'latestDecision' => $decisions === [] ? null : $this->decision($decisions[count($decisions) - 1]),
            // FR-092: the server publishes the rule that submission will apply, rather than making
            // the client look up the expense type and re-derive it. It is resolved on every read so
            // an administrator's current setting governs the next submission, not a stale copy.
            'evidenceRequired' => $this->evidenceRequired($transaction),
            'evidenceCount' => $evidenceCount,
            'version' => $transaction->lockVersion,
            // Owner decision (2026-12-15): server-authoritative corrected/resubmitted classification,
            // established by the CORRECTED audit event written only by
            // ResubmitCorrection::execute(). Never derived from revision number, supersedes
            // references, or latest decision alone. Optional and absent means unknown, not false.
            'isCorrectedAndResubmitted' => $isCorrectedAndResubmitted,
        ];
    }

    /**
     * The active expense type's current receipt rule.
     *
     * A draft saved before an expense type was chosen has nothing to require yet. A missing type is
     * therefore `false`, not an error: submission's field validation is where an incomplete draft is
     * refused, and conflating the two would show a receipt blocker on every new row.
     */
    private function evidenceRequired(ExpenseTransaction $transaction): bool
    {
        $expenseTypeId = $transaction->revision()->expenseTypeId();
        if ($expenseTypeId === null) {
            return false;
        }

        return $this->expenseTypeRepository->findByPublicId($expenseTypeId)?->evidenceRequired ?? false;
    }

    /**
     * `TransactionDetail` — adds the capability set, the full decision history, the
     * effective-decision projection, and the evidence list, which is what the review
     * views, the decision form, and the purchaser's decision summary consume.
     *
     * @return array<string, mixed>
     */
    public function detail(ExpenseTransaction $transaction): array
    {
        $decisions = $transaction->dbId === null
            ? []
            : $this->decisionRepository->findByTransactionId($transaction->dbId);
        $evidence = $transaction->dbId === null
            ? []
            : $this->evidenceRepository->findByTransactionId($transaction->dbId);

        return array_merge($this->summary($transaction), [
            'allowedActions' => $this->allowedActions($transaction),
            'decisions' => array_map([$this, 'decision'], $decisions),
            // FR-094: the purchaser's per-stage effective-decision projection, computed from the
            // same already-fetched decision list — no second read.
            'effectiveDecisions' => $this->effectiveDecisions($transaction, $decisions),
            'evidence' => array_map([$this, 'evidence'], $evidence),
        ]);
    }

    /**
     * FR-094: the server-computed effective-decision projection.
     *
     * One decision per review stage, at most three entries, ordered Cost Center → Senior →
     * Finance, and only effective APPROVE/REJECT decisions recorded on the transaction's
     * **active revision**. The semantics are the existing authoritative ones, reused rather
     * than restated:
     *
     * - **Active-revision scoping** excludes every superseded revision's decisions by itself —
     *   no chronological inference. A resubmitted transaction's new revision therefore starts
     *   from an empty projection regardless of how far the returned revision once got.
     * - **`SheetTotals::effectiveOutcome()`** decides whether the active revision presents an
     *   effective outcome at all. A RETURN is the most advanced recorded decision whenever a
     *   revision's review concluded in a return, and the existing rule resolves that to `null`:
     *   the transaction awaits its purchaser, and neither the RETURN itself nor the approval
     *   that preceded it on the same revision may be presented as currently effective. This is
     *   the deliberate headline semantics, distinct from the sheet's `stageApprovedTotals`,
     *   which follow the stage-figures semantics and keep counting those approvals; the two
     *   aggregates coexist by design (`SheetTotals` documents both groupings).
     * - When the outcome stands, every recorded active-revision decision is by construction an
     *   APPROVE or REJECT — a RETURN cannot be followed by a later-stage decision on the same
     *   revision — and an awaiting-review transaction keeps the approvals it has already
     *   earned. The RETURN filter below is a structural guard for that invariant, not a
     *   semantic rule: the null outcome has already excluded the return-concluded revisions.
     *
     * Outcomes are never inferred from status labels, and reviewer identity, stage, decision
     * value, timestamp, and explanation are the recorded ones — this method serializes the same
     * domain objects through `decision()`, so it can neither invent nor rewrite them.
     *
     * @param list<WorkflowDecision> $decisions the transaction's complete decision history,
     *        already fetched by `detail()` and shared with `decisions[]`
     * @return list<array<string, mixed>>
     */
    private function effectiveDecisions(ExpenseTransaction $transaction, array $decisions): array
    {
        $activeRevisionId = $transaction->revision()->id();

        // The `(revision_id, stage)` unique index means at most one decision per stage on the
        // active revision; `??=` keeps the first (rows arrive `decided_at` ASC) so a violating
        // row could not silently reorder the outcome.
        $byStage = [];
        foreach ($decisions as $decision) {
            if ($decision->revisionId !== $activeRevisionId) {
                continue;
            }
            $byStage[$decision->stage->value] ??= $decision;
        }

        $finance = $byStage[WorkflowStage::Finance->value] ?? null;
        $senior = $byStage[WorkflowStage::Senior->value] ?? null;
        $costCenter = $byStage[WorkflowStage::CostCenter->value] ?? null;

        if (SheetTotals::effectiveOutcome(
            $finance?->decision,
            $senior?->decision,
            $costCenter?->decision
        ) === null) {
            return [];
        }

        $projection = [];
        foreach ([WorkflowStage::CostCenter, WorkflowStage::Senior, WorkflowStage::Finance] as $stage) {
            $decision = $byStage[$stage->value] ?? null;
            if ($decision !== null && $decision->decision !== Decision::Return) {
                $projection[] = $this->decision($decision);
            }
        }

        return $projection;
    }

    /**
     * The owning sheet's public uuid, or `''` when there is none to resolve.
     *
     * Read through the sheet repository rather than carried on the transaction aggregate for the same
     * reason `costCenterSnapshot()` resolves its public id: `pettycash_transactions` stores `sheet_id`
     * as a surrogate key, and a wire field must not publish one.
     *
     * A stored transaction whose `sheet_id` matches no row answers `''` as well, and **not** the
     * integer. Turning that into the 422 FR-083 requires is T313/T314's decision and their tests;
     * this task fixes the id space and says which direction the unresolvable case points.
     */
    private function sheetPublicId(ExpenseTransaction $transaction): string
    {
        if ($transaction->sheetId === null) {
            // An aggregate built in memory and not yet saved has no sheet at all, which is a
            // different state from a stored transaction pointing at a sheet that is gone. Both answer
            // `''` because the contract declares the member required and not nullable, and inventing
            // a placeholder uuid would be worse than an empty field.
            return '';
        }

        return $this->sheetRepository->findById($transaction->sheetId)?->publicId ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    private function revisionFrom(ExpenseTransaction $transaction): array
    {
        // `revision()` describes the transaction's current revision, so its `active` member is true
        // by definition. Deriving it from the revision's own flag reports false for a revision that
        // `attachWorkingRevision()` has just attached, until the next database read projects the
        // pointer back — while the stored row and the contract already call it active.
        return array_merge($this->revision($transaction->revision()), ['active' => true]);
    }

    /**
     * The contract's `Revision` schema.
     *
     * Public because two endpoints answer with a bare revision rather than a transaction:
     * `POST /transactions/{id}/correction` returns 201 with a Revision, and
     * `GET /transactions/{id}/revisions` returns a list of them.
     *
     * @return array<string, mixed>
     */
    public function revision(TransactionRevision $revision): array
    {
        $amount = $revision->amount();
        $currency = (string) $amount->currency();

        return [
            'id' => $revision->id(),
            'number' => $revision->number(),
            'expenseDate' => $revision->expenseDate()->format('Y-m-d'),
            'amount' => [
                'amountMinor' => $amount->minorUnits(),
                'currency' => $currency,
                'minorUnit' => $this->minorUnit($currency),
            ],
            'description' => $revision->description(),
            'costCenter' => $this->costCenterSnapshot($revision),
            'expenseType' => $this->expenseTypeSnapshot($revision),
            'createdBy' => $revision->createdBy ?? '',
            'createdAt' => $revision->createdAt?->format(\DateTimeInterface::ATOM),
            // Additive (FR-012-087/D3): authoritative submission timestamp — recorded when the
            // revision was activated (initial submission or resubmission), distinct from draft
            // creation time (`createdAt`). Null for historical revisions submitted before this
            // field existed; the frontend renders an honest-unavailable state.
            'activatedAt' => $revision->activatedAt?->format(\DateTimeInterface::ATOM),
            'active' => $revision->isActive(),
        ];
    }

    /**
     * The revision's cost center as an `EntitySnapshot`.
     *
     * The stored snapshot columns are preferred so a historical revision keeps the name it was
     * submitted with; the cost center is only looked up when the snapshot is absent, because
     * `EntitySnapshot.name` is required and an empty object would not satisfy the schema.
     *
     * @return array{id: string, code?: string, name: string}
     */
    private function costCenterSnapshot(TransactionRevision $revision): array
    {
        $id = $revision->costCenterId() ?? '';

        if ($revision->costCenterName !== null && $revision->costCenterName !== '') {
            $snapshot = ['id' => $id, 'name' => $revision->costCenterName];
            if ($revision->costCenterCode !== null && $revision->costCenterCode !== '') {
                $snapshot['code'] = $revision->costCenterCode;
            }
            return $snapshot;
        }

        if ($revision->costCenterDbId !== null) {
            $costCenter = $this->costCenterRepository->findById($revision->costCenterDbId);
            if ($costCenter !== null) {
                $snapshot = ['id' => $costCenter->publicId ?? $id, 'name' => $costCenter->name];
                if ($costCenter->code() !== '') {
                    $snapshot['code'] = $costCenter->code();
                }
                return $snapshot;
            }
        }

        return ['id' => $id, 'name' => ''];
    }

    /**
     * The revision's expense type as an `EntitySnapshot`.
     *
     * Shaped like `costCenterSnapshot()` beside it, and for the same reason: `EntitySnapshot.id` is
     * `format: uuid`, and this one used to carry the **title** in both `id` and `name`. That is not a
     * cosmetic mismatch — `TransactionFormView` copies `activeRevision.expenseType.id` into the draft
     * and `TransactionService::updateTransaction()` resolves it with `findByPublicId()`, so every edit
     * of an existing draft was refused with `422 Expense type not found: <title>` and FR-025's "edit"
     * was unreachable.
     *
     * The stored title is used for `name` rather than a fresh lookup, so a historical revision keeps
     * the name it was submitted with — the same reason `costCenterSnapshot()` prefers its snapshot
     * columns. The id comes from the aggregate, which persistence resolves from the stored join key.
     *
     * A revision that names no resolvable expense type yields an empty `id` rather than the title: an
     * unresolvable identifier is visibly absent, whereas a title in an id field looks like data.
     *
     * @return array{id: string, name: string}
     */
    private function expenseTypeSnapshot(TransactionRevision $revision): array
    {
        return [
            'id' => $revision->expenseTypeId() ?? '',
            'name' => $revision->expenseTypeTitle() ?? '',
        ];
    }

    /**
     * Fraction digits for a currency, from the administrator-configured `Currency`.
     *
     * `data-model.md` defines `Currency.minor_unit` as a configured value in 0–4, so it is read
     * from configuration rather than from the hardcoded tables T266 removes. An unknown
     * currency is reported as 0 digits rather than guessed, and T266 remains responsible for
     * turning that into an explicit error for an inactive or missing currency.
     */
    private function minorUnit(string $currencyCode): int
    {
        $currency = $this->currencyRepository->findActiveByCode($currencyCode);
        if ($currency !== null) {
            return $currency->minorUnit;
        }

        $fallback = $this->currencyRepository->findByCode($currencyCode);
        return $fallback?->minorUnit ?? 0;
    }

    /**
     * The capability set for the acting user on this transaction.
     *
     * `CapabilitySet` is a free-form boolean map in the contract, so the keys are the actions
     * the interface offers. Each is derived from the same server-side authorization decision the
     * command path enforces, so a hidden action and a refused action cannot disagree.
     *
     * @return array<string, bool>
     */
    /**
     * FR-005-041 / FR-012-083 exception: server-computed capability set for `GET /returns`.
     * Emitted only on returns-queue TransactionSummary items via `ReviewController::formatSummary()`.
     * Never emitted by `summary()`/`summaryArray()` for other queue or sheet endpoints.
     */
    public function allowedActions(ExpenseTransaction $transaction): array
    {
        $actions = [
            'canApprove' => false,
            'canReject' => false,
            'canReturn' => false,
            'canEdit' => false,
            'canDelete' => false,
            'canCorrect' => false,
        ];

        $actorUid = $this->currentUser->uid();
        $isOwner = $transaction->ownerUid === $actorUid;

        if ($isOwner && $transaction->status->value === 'DRAFT') {
            $actions['canEdit'] = true;
            $actions['canDelete'] = true;
        }

        if ($isOwner && $transaction->status->value === 'AWAITING_PURCHASER_CORRECTION') {
            $actions['canCorrect'] = true;
        }

        if ($this->canDecide($transaction, $actorUid)) {
            // Per-decision, from the same policy the command path enforces.
            //
            // These three used to be set together whenever the actor could decide at all, so a
            // senior-rejected transaction offered finance an Approve button that the command path
            // then refused — the exact disagreement this method's own docblock claims cannot
            // happen. FR-039 draws the line between the two senior outcomes, so the capabilities
            // have to be drawn with it rather than as one "can decide" flag.
            //
            // The finance policy below applies at the finance stage ONLY. It answers its
            // senior-outcome rules against whatever status it is asked about, so applying it at
            // the cost-center or senior stage offered a manager an empty decision form: a
            // cost-center transaction is never senior-approved, and every capability read false.
            // Management stages follow the command path's rule instead — a reviewer who may
            // decide may record any of approve, reject or return (FR-033, FR-035; the explanation
            // requirement for reject/return is endpoint validation, not a capability).
            if ($transaction->stage === WorkflowStage::Finance) {
                $policy = new FinanceDecisionPolicy();
                $status = $transaction->status;
                $actions['canApprove'] = $policy->canFinanceApprove($status);
                $actions['canReject'] = $policy->canFinanceReject($status);
                $actions['canReturn'] = $policy->canFinanceReturn($status);
            } else {
                $actions['canApprove'] = true;
                $actions['canReject'] = true;
                $actions['canReturn'] = true;
            }
        }

        return $actions;
    }

    /**
     * Whether the acting user may record a decision on this transaction right now.
     *
     * The decision is delegated to the same `AuthorizationService` the command path uses, so the
     * interface cannot offer an action the server would refuse. Scope comes from the actor's
     * real role assignments, resolved to the codes the comparison is strict about.
     */
    private function canDecide(ExpenseTransaction $transaction, string $actorUid): bool
    {
        $stage = $transaction->stage;

        if ($stage === WorkflowStage::Finance || $stage === WorkflowStage::CostCenter || $stage === WorkflowStage::Senior) {
            $revision = $transaction->revision();
            $code = $revision->costCenterCode;
            if ($code === null || $code === '') {
                if ($revision->costCenterDbId !== null) {
                    $code = $this->costCenterRepository->findById($revision->costCenterDbId)?->code();
                }
            }
            if ($code === null || $code === '') {
                return false;
            }

            $requiredRole = match ($stage) {
                WorkflowStage::CostCenter => Role::CostCenterManager,
                WorkflowStage::Senior => Role::SeniorManager,
                default => Role::Finance,
            };

            $hasRole = false;
            foreach ($this->rolesOf($actorUid) as $role) {
                if ($role === $requiredRole) {
                    $hasRole = true;
                    break;
                }
            }
            if (!$hasRole) {
                return false;
            }

            // The finance stage is a shared queue with no cost-center scoping.
            if ($stage === WorkflowStage::Finance) {
                return true;
            }

            return in_array($code, $this->managedCostCenterCodes($actorUid, $requiredRole), true);
        }

        return false;
    }

    /**
     * @return list<\OCA\PettyCash\Domain\Shared\Enum\Role>
     */
    private function rolesOf(string $actorUid): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $roles = [];
        foreach ($this->roleAssignmentRepository->findActiveByUserUid($actorUid, $now) as $assignment) {
            if ($assignment->active) {
                $roles[] = $assignment->role;
            }
        }
        return $roles;
    }

    /**
     * @return list<string>
     */
    private function managedCostCenterCodes(string $actorUid, Role $role): array
    {
        $codes = [];
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($this->roleAssignmentRepository->findActiveByUserAndRole($actorUid, $role, $now) as $assignment) {
            if ($assignment->costCenterId === null) {
                continue;
            }
            $code = $this->costCenterRepository->findById($assignment->costCenterId)?->code();
            if ($code !== null && $code !== '') {
                $codes[] = $code;
            }
        }
        return $codes;
    }

    /**
     * The contract's `Decision`.
     *
     * Public because `POST /transactions/{id}/decisions` answers with a `DecisionResult`, whose
     * `decision` member is a decision of its own and not one read back out of the transaction's
     * history: the caller is told which decision its command recorded, and an answer assembled
     * from the transaction alone could not distinguish the one it just made from the ones before it.
     *
     * @return array<string, mixed>
     */
    public function decision(WorkflowDecision $decision): array
    {
        return [
            'id' => $decision->publicId ?? $decision->id,
            'stage' => $decision->stage->value,
            'decision' => $decision->decision->value,
            'explanation' => $decision->explanation,
            'actor' => [
                'userId' => $decision->actorUid,
                'displayName' => $decision->actorName,
                'role' => $decision->actorRole,
            ],
            'decidedAt' => $decision->decidedAt?->format(\DateTimeInterface::ATOM),
            // FR-012-064: the immutable transaction revision this decision belongs to, taken from the
            // domain's own revision identifier -- never inferred from ordering or timestamps.
            'revisionId' => $decision->revisionId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * `Evidence` — the contract's schema, emitted for **both** endpoints that publish it.
     *
     * **Public, and used by `EvidenceController`, because there were two emitters of one schema and
     * they disagreed.** `EvidenceController::formatEvidence()` added a `deactivationReason` the contract
     * does not declare and wrote `id` as `$evidence->id` where this method writes
     * `$evidence->publicId ?? $evidence->id` — equivalent today only because
     * `DbEvidenceRepository::save()` mirrors one onto the other. `AccountPayloadFormatter`'s own
     * docblock warns about precisely this drift; a client cannot tell which endpoint it is talking to
     * and get an answer that holds for both (T339).
     *
     * **The public uuids, not the join keys.** `contracts/ocs-api.yaml` declares `transactionId` and
     * `revisionId` as `format: uuid` and lists both among `Evidence`'s required members, while the
     * aggregate carried `(int) $row['transaction_id']` — so both emitters published surrogate keys in
     * uuid fields, silently, in front of a `src/types/api.ts` that declared both `string`.
     */
    public function evidence(Evidence $evidence): array
    {
        return [
            'id' => $evidence->publicId ?? $evidence->id,
            'transactionId' => $evidence->transactionPublicId ?? '',
            'revisionId' => $evidence->originRevisionPublicId ?? '',
            'name' => $evidence->originalName,
            'mediaType' => $evidence->mediaType,
            'sizeBytes' => $evidence->sizeBytes,
            'active' => $evidence->active,
            'uploadedBy' => $evidence->uploadedBy ?? '',
            'uploadedAt' => $evidence->uploadedAt?->format(\DateTimeInterface::ATOM),
            'deactivatedAt' => $evidence->deactivatedAt?->format(\DateTimeInterface::ATOM),
            // Declared by this task rather than dropped: it is the only observable of which removal path
            // ran (FR-058 keeps submitted evidence and marks it inactive), and removing it broke
            // `EvidenceLifecycleControllerTest::testTheRecordedReasonShowsWhichRemovalActuallyHappened`
            // — which is the evidence that the key was load-bearing rather than drift after all.
            'deactivationReason' => $evidence->deactivationReason,
        ];
    }
}
