# Bug Fix: Transaction details rendered inline instead of in shared modal

- **Slug**: transaction-details-inline
- **Fixed**: 2026-12-25
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

In the Cost Center, Senior Manager, and Finance queue views, clicking a transaction row's details gesture opened an inline expansion drawer inside the row instead of the shared `TransactionDetailsModal` overlay, violating FR-012-084–095. Root cause: all three queue views passed `:expandable="true"` to `TransactionReviewCard`, so `onTitleActivate()` routed the details gesture to inline expansion (`toggleExpand` → `transaction-expanded-detail`) instead of the modal path (`openDetails` → `openTransactionDetailModal`). The shared `TransactionDetailsModal.vue` itself was a correct modal and was already mounted in all three views, but its `openDetails` wiring was dead code from the row.

Fix: set `:expandable="false"` in all three queue views so the title click emits `openDetails` → `openTransactionDetailModal` → modal overlay. A `view-shared-details-btn` button was initially added but removed per user request; details are now opened via the row title click.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/views/reviews/CostCenterQueueView.vue` | Modified | `:expandable="true"` → `:expandable="false"` |
| `src/views/reviews/SeniorQueueView.vue` | Modified | `:expandable="true"` → `:expandable="false"` |
| `src/views/reviews/FinanceQueueView.vue` | Modified | `:expandable="true"` → `:expandable="false"` |
| `src/components/review/TransactionReviewCard.vue` | Modified (then reverted) | `showViewSharedDetailsButton` prop and `view-shared-details-btn` button added then removed per user request; net change: none |

## Diff Highlights

Queue views (each):
```diff
-								:expandable="true"
+								:expandable="false"
```

TransactionReviewCard.vue — `showViewSharedDetailsButton` prop and `view-shared-details-btn` button added then removed (net: no change).

## Tests Added or Updated

- `tests/Frontend/Component/TransactionReviewCard.spec.ts` — no changes; original 10 tests pass unchanged (no button regression test since button was removed per user request).
- `tests/Frontend/Component/CostCenterQueueModal.spec.ts` — no changes (from previous cost-center-modal-stuck fix); 1/1 passed.

## Local Verification

- Commands run:
  - `npm run typecheck` → PASS (no type errors)
  - `npx eslint --no-warn-ignored src/components/review/TransactionReviewCard.vue src/views/reviews/CostCenterQueueView.vue src/views/reviews/SeniorQueueView.vue src/views/reviews/FinanceQueueView.vue` → 0 errors
  - `npx vitest run tests/Frontend/Component/TransactionReviewCard.spec.ts` → 10/10 passed
  - `npx vitest run tests/Frontend/Component/CostCenterQueueModal.spec.ts` → 1/1 passed (related previous fix, no regression)
  - `npm run build` → PASS (built assets now include the fix; lab serves built assets)

## Deviations from Assessment

- **Button removed per user request:** The assessment's preferred remediation included adding a `view-shared-details-btn` button per queue row (to satisfy FR-012-084–095 literally). The user explicitly asked for this button to be deleted, so it was removed. The core fix remains: `:expandable="false"` in all three queue views so the title click opens `TransactionDetailsModal` instead of inline expansion.
- `TransactionReviewCard.vue` `showViewSharedDetailsButton` prop added then removed (net: not present).

## Follow-ups

- When live browser reproduction is available, run the E2E scenario: management queue → click transaction title → verify `TransactionDetailsModal` opens as overlay, row unchanged (no inline expansion), modal closes via Escape/scrim/button, focus returns to row (`/speckit.bug.test slug=transaction-details-inline`).
- Verify `CompletedSheetDetail.vue` still renders correctly with `TransactionReviewCard` (it uses `expandable` without `showViewSharedDetailsButton` — unaffected by this change).
