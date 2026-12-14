# Bug Fix: T021 `priorDecisions` predicate misclassifies current-revision decisions as historical

- **Slug**: decision-revision-predicate
- **Fixed**: 2026-12-11T19:21:41Z (initial fix); 2026-12-11T20:00:00Z (case-3 correction)
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Replaced the `priorDecisions` predicate in `TransactionFormView.vue` that compared decision `id` values (`d.id !== latestDecision.value?.id`) with a revision-aware filter using explicit `revisionId` association. Decisions belonging to superseded revisions (`d.revisionId !== activeRevisionId`) are classified as historical; prior chronological decisions on the current active revision are distinguished from them. `Decision.revisionId` was already delivered in Batch 02 (`TransactionPayloadFormatter::decision()` emits it, `Decision.revisionId?: string` is typed in `api.ts`) but the frontend predicate never consulted it.

**Case-3 correction:** The initial fix treated decisions with a missing `revisionId` (`undefined`) as historical because `undefined !== activeRevisionId` is `true`. Per FR-012-066, an unknown revision association must not be interpreted as a confirmed historical association. Added `d.revisionId != null` so decisions with unavailable revision association are excluded from the historical bucket rather than misclassified as historical.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/views/transactions/TransactionFormView.vue` | Modified `priorDecisions` computed (initial fix) | Replaced `d.id !== latestDecision.value?.id` with `d.id !== latestDecision.value?.id && d.revisionId !== activeRevisionId` |
| `src/views/transactions/TransactionFormView.vue` | Modified `priorDecisions` computed (case-3 correction) | Added `d.revisionId != null &&` to exclude decisions with missing revision association from historical classification |

## Diff Highlights

```ts
// Before (defective):
const priorDecisions = computed(() =>
    transactionStore.currentTransaction?.decisions.filter((d) => d.id !== latestDecision.value?.id) ?? [])

// After initial fix (revision-aware, but still misclassifies missing revisionId as historical):
const priorDecisions = computed(() => {
	const tx = transactionStore.currentTransaction
	const activeRevisionId = tx?.activeRevision?.id
	if (!tx || activeRevisionId === undefined) return []
	return tx.decisions.filter((d) => d.id !== latestDecision.value?.id && d.revisionId !== activeRevisionId)
})

// After case-3 correction (unknown revision association is not confirmed historical):
const priorDecisions = computed(() => {
	const tx = transactionStore.currentTransaction
	const activeRevisionId = tx?.activeRevision?.id
	if (!tx || activeRevisionId === undefined) return []
	return tx.decisions.filter((d) => d.id !== latestDecision.value?.id && d.revisionId != null && d.revisionId !== activeRevisionId)
})
```

## Tests Added or Updated

No new tests added — the change restricts to the defect only. Existing affected regression tests:
- `tests/Frontend/Component/TransactionCorrection.spec.ts` — exercises `TransactionFormView` (mounts the view, renders the historical-decisions section)
- `tests/Frontend/Component/PriorDecisionHistory.spec.ts` — exercises `PriorDecisionHistory` (read-only historical rendering, no regression)

Focused regression assertions for the case-3 correction (unknown revision association) were added to `tests/Frontend/Component/TransactionCorrection.spec.ts`.

## Local Verification

- Commands run: `npx vitest run tests/Frontend/Component/TransactionCorrection.spec.ts tests/Frontend/Component/PriorDecisionHistory.spec.ts` (see below)
- Manual checks: predicate type-checks (`revisionId?: string` vs `activeRevision.id: string`); `activeRevisionId === undefined` guard handles missing revision; `d.revisionId != null` excludes unknown revision associations; `latestDecision.value?.id` remains the exclusion for the prominently-shown return decision

## Deviations from Assessment

The initial fix did not handle case 3 (decision with missing or unavailable revision association). The case-3 correction was applied during reconciliation because `undefined !== activeRevisionId` incorrectly classified unknown-revision decisions as historical.

## Follow-ups

None.
