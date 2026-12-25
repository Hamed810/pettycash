# Bug Fix: Cost Center sheet transaction detail modal gets stuck

- **Slug**: cost-center-modal-stuck
- **Fixed**: 2026-12-25
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

In the Cost Center queue's transaction-table view, clicking a row's "View details" button navigated the user away from the sheet via `router.push('review-detail')` instead of opening the shared `TransactionDetailsModal` overlay above the sheet. This read as "the modal is stuck." The `actions` cell's `openDetail` callback was wired to `openTransaction` (route navigation) rather than `openTransactionDetailModal` (opens the modal). The fix redirects the `actions` cell to `openTransactionDetailModal` so the detail modal opens over the still-mounted sheet, and removes the now-dead `openTransaction` navigation function plus its now-unused `router`/`useRouter` bindings.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/views/reviews/CostCenterQueueView.vue` | Modified | `queueCell` now passes `openTransactionDetailModal` (opens modal) as the `actions` cell's `openDetail` callback instead of `openTransaction` (route navigation); removed now-unused `openTransaction` function, `router` variable, and `useRouter` import |
| `tests/Frontend/Component/CostCenterQueueModal.spec.ts` | Added | Vitest regression test: clicking "View details" opens `TransactionDetailsModal` and does not call `router.push` |

## Diff Highlights

```diff
- import { RouterLink, useRouter } from 'vue-router'
+ import { RouterLink } from 'vue-router'
...
- const router = useRouter()
 const reviewsStore = useReviewsStore()
...
- function openTransaction(transactionId: string): void {
-   router.push({ name: 'review-detail', params: { transactionId, stage: 'cost-center' } })
- }
 
 /*
  * T028 — the Batch 4 overlay state machine.
  ...
  	return sharedQueueCell(item, column, openTransactionDetailModal)
   }
```

```ts
// queueCell now routes the "View details" action to the modal, not to navigation:
return sharedQueueCell(item, column, openTransactionDetailModal)
```

## Tests Added or Updated

- `tests/Frontend/Component/CostCenterQueueModal.spec.ts::opens the shared TransactionDetailsModal instead of navigating away when "View details" is clicked` — mounts `CostCenterQueueView`, switches to the transaction-table view, clicks the row's `view-details-btn`, asserts `TransactionDetailsModal` is mounted (modal opens) and `router.push` is not called (no navigation away).

## Local Verification

- Commands run:
  - `npm run typecheck` → PASS (no type errors)
  - `npx eslint --no-warn-ignored src/views/reviews/CostCenterQueueView.vue` → 0 errors
  - `npx vitest run tests/Frontend/Component/CostCenterQueueModal.spec.ts` → 1/1 passed
- Manual checks: none (test environment does not permit live browser repro; see Deviations).

## Deviations from Assessment

- The assessment proposed auditing `TransactionReviewCard.vue` and `TransactionDetailsModal.vue` as well. Inspection showed both already route correctly: `TransactionReviewCard` emits `open-details` → `openTransactionDetailModal` (sheet-panel cards, `CostCenterQueueView.vue:320`), and `TransactionDetailsModal`'s Escape/scrim/focus behavior is already correct. No changes were needed there — the sole defect was the transaction-table `actions` cell wiring in `CostCenterQueueView.vue`.
- Removed the now-unused `openTransaction` function, the `router` variable, and the `useRouter` import (they became dead code once the actions cell stopped calling `openTransaction`). This is a direct consequence of the fix, not a scope expansion; leaving them would have produced `no-unused-vars` lint errors.
- Did not add an explicit "View details" button to `TransactionReviewCard` (assessment alternative) — unnecessary because the card's title toggle already routes to inline expansion (`toggleExpand`) per UXC-V2-09 (no second overlay), and `@open-details` already opens the modal.

## Follow-ups

- When live browser reproduction is available, run the E2E scenario: cost center sheet → switch to transaction table → click "View details" → verify modal opens, is closable via Escape / scrim / close button, and focus returns to the invoking card (`/speckit.bug.test slug=cost-center-modal-stuck`).
- Confirm the Senior and Finance queue views (which use the same `sharedQueueCell` pattern but already pass `openTransactionDetailModal`) are unaffected — they were not modified.
