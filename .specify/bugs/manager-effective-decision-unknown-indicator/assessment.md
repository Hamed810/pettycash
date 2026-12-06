# Bug Assessment: Unknown Effective Decision Indicator

- **Slug**: manager-effective-decision-unknown-indicator
- **Created**: 2026-12-05
- **Source**: owner-approved follow-up to `manager-historical-decision-projection` (B02)
- **Verdict**: valid
- **Severity**: low
- **Relationship**: follow-up to B02 (`manager-historical-decision-projection`). B02 is `verified`
  and its assessment/fix/test records are preserved unchanged. The canonical bug workflow has no
  reopen mechanism that preserves existing reports, so this is a separately identified follow-up.

## Report (summarized)

The compact transaction-card stage indicator (`ReviewStageMarkers.vue`, fed by `stageDecisionsFor()`
in the three manager queue views) rendered "No decision yet" when the server omitted the
`effectiveDecisions` projection (`undefined`). This conflated "delivered, no effective decision"
(`[]`) with "not delivered / unknown" (`undefined`), which FR-094 requires be kept distinct.

## Symptom

Expected (FR-094; owner-approved): three distinct states — effective decision exists; projection
delivered and empty ("No decision yet"); projection not delivered ("Decision status unavailable").
Actual: `undefined` rendered the same neutral "No decision yet" marker as `[]`.

## Reproduction

Static source inspection; reproduced by the new regression tests (fail on the pre-fix source, where
`undefined` rendered `reviews.decisionStage.noDecision`).

## Suspected Code Paths

- `src/components/review/ReviewStageMarkers.vue` — `presentationFor()` mapped `null`/absent to
  "No decision yet"; no "unavailable" state.
- `src/views/reviews/{CostCenterQueueView,SeniorQueueView,FinanceQueueView}.vue` —
  `stageDecisionsFor()` returned all-`null` for an `undefined` projection.
- `src/types/api.ts` — `TransactionDetail.effectiveDecisions?: Decision[]` (optional; `[]` vs
  `undefined` distinct).

## Root Cause Hypothesis

The compact indicator had only a binary decided/undecided vocabulary; the projection-level
"unknown" state was not representable, so `undefined` collapsed into "No decision yet". Confidence:
high.

## Proposed Remediation

Add a distinct `'unavailable'` per-stage marker state rendered with a neutral dashed glyph `?` and
the label `reviews.decisionStage.unavailable`; have `stageDecisionsFor()` emit `'unavailable'` for
every stage when `effectiveDecisions === undefined`. Preserve `[]` → "No decision yet" and effective
decisions unchanged. Add en/fa labels.

## Files likely to change

- `src/components/review/ReviewStageMarkers.vue`
- `src/views/reviews/CostCenterQueueView.vue`, `SeniorQueueView.vue`, `FinanceQueueView.vue`
- `l10n/en.json`, `l10n/en.js`, `l10n/fa.json`, `l10n/fa.js`
- `tests/Frontend/Component/ReviewStageMarkers.spec.ts`,
  `ManagementReview.spec.ts`, `SeniorSheetModal.spec.ts`, `FinanceSheetModal.spec.ts`,
  `QuickReviewWorkflow.spec.ts` (fixture carries the authoritative projection)

## Risks & Considerations

- No card layout/dimension/typography change; only a new state pill distinct by glyph and dashed
  border (not colour alone).
- No backend/contract/schema/authorization/financial change.
- B03 and all previous B02/B03 fixes remain intact.

## Open Questions

- None.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(ReviewStageMarkers.vue, the three queue views, api.ts, l10n); tests=executed (see test.md).