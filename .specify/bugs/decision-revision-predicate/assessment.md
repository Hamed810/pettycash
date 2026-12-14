# Bug Assessment: T021 `priorDecisions` predicate misclassifies current-revision decisions as historical

- **Slug**: decision-revision-predicate
- **Created**: 2026-12-11T19:21:41Z
- **Source**: pasted text (Feature 012 Batch 07 convergence report task T021)
- **Verdict**: valid
- **Severity**: medium

## Report (summarized)

The Batch 07 convergence report incorrectly states that `Decision.revisionId` has not been delivered. Investigation confirms `Decision.revisionId` IS delivered:

- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:533` emits `'revisionId' => $decision->revisionId` in `decision()`.
- `src/types/api.ts:698` declares `revisionId?: string` on the `Decision` interface.
- plan.md Data and API Boundaries §2-3 confirms both `Decision.revisionId` and `AuditEvent.revisionId` were implemented and verified in Batch 02.

The actual defect: `src/views/transactions/TransactionFormView.vue:164-165` computes `priorDecisions` using the predicate `d.id !== latestDecision.value?.id`, which compares decision `id` values rather than using explicit `revisionId` association. This incorrectly classifies decisions belonging to the current active revision (but not the single `latestDecision`) as "prior/historical" decisions, and does not distinguish prior chronological decisions from decisions belonging to superseded revisions as required by FR-012-064/FR-012-065 and FR-050.

## Symptom

The correction form's "historical decisions" section (`priorDecisions`) includes decisions on the current active revision simply because their `id` differs from `latestDecision.id`, instead of using `revisionId` to identify only decisions belonging to superseded revisions. Current-revision decisions are mislabeled as historical.

## Reproduction

1. Open a returned transaction awaiting purchaser correction that has multiple decisions on its active revision (e.g., Cost Center APPROVE then Senior RETURN).
2. Observe the `historical-decisions` section: the Cost Center APPROVE (same active revision, different `id` than `latestDecision`) appears as "historical" although it belongs to the current revision.
3. Expected: decisions are classified by `revisionId` — only decisions with `revisionId !== activeRevision.id` (superseded revisions) are historical; prior chronological decisions on the current revision are distinguished separately.

## Suspected Code Paths

- `src/views/transactions/TransactionFormView.vue:164-165` — `priorDecisions` computed uses `d.id !== latestDecision.value?.id` instead of `revisionId` comparison.
- `src/types/api.ts:698` — `Decision.revisionId?: string` exists and is populated by the backend (Batch 02).
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:518-535` — `decision()` emits `revisionId` (Batch 02 delivered).

## Root Cause Hypothesis

Confidence: high. The predicate at `TransactionFormView.vue:165` compares decision `id` values to `latestDecision.id` rather than comparing each decision's `revisionId` against the active revision's `id`. Since `Decision.revisionId` was delivered in Batch 02 but the frontend predicate never consults it, current-revision decisions are swept into the "prior/historical" bucket solely by ID inequality.

## Proposed Remediation

**Preferred**: Change `priorDecisions` to filter by explicit revision association: exclude `latestDecision` and exclude any decision whose `revisionId` equals the active revision's `id` — i.e., only decisions belonging to superseded revisions (`d.revisionId !== activeRevisionId`) plus prior chronological decisions on the current revision are classified distinctly. The minimal change: replace `d.id !== latestDecision.value?.id` with a revision-aware filter using `transactionStore.currentTransaction?.activeRevision?.id`.

**Files likely to change**:
- `src/views/transactions/TransactionFormView.vue` — the `priorDecisions` computed.

**Tests to add or update**:
- `tests/Frontend/Component/TransactionCorrection.spec.ts` — add regression coverage that decisions on the active revision are not misclassified as historical when their `id` differs from `latestDecision.id`.
- `tests/Frontend/Component/PriorDecisionHistory.spec.ts` — already covers read-only historical rendering; verify no regression.

**Risks & Considerations**:
- No API, database, or authorization changes — purely frontend classification.
- `latestDecision` remains shown prominently in the return context panel (unchanged).
- Must preserve FR-012-046: historical decisions from `decisions[]` remain read-only history; effective current-revision decisions come from `effectiveDecisions`.

## Open Questions

- None. `revisionId` is delivered and typed; no further authorization needed.
