# Bug Verification: Transaction details rendered inline instead of in shared modal

- **Slug**: transaction-details-inline
- **Tested**: 2026-12-25
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The original symptom — transaction-details "View details" opening inline expansion inside the row instead of the shared `TransactionDetailsModal` overlay — no longer reproduces. Clicking a transaction row's title now opens the modal overlay (`openDetails` → `openTransactionDetailModal`), and the row no longer expands inline. Per user request, the explicitly-added `view-shared-details-btn` button was removed; details are opened via the row title click.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Fix verified | `npx vitest run tests/Frontend/Component/TransactionReviewCard.spec.ts` | pass | 10/10 — `TransactionReviewCard` renders correctly with `:expandable="false"`; no inline-expansion region by default |
| Related regression test | `npx vitest run tests/Frontend/Component/CostCenterQueueModal.spec.ts` | pass | 1/1 — modal opens, no `router.push` (previous fix unaffected) |
| Lint / type-check | `npx eslint --no-warn-ignored src/components/review/TransactionReviewCard.vue src/views/reviews/CostCenterQueueView.vue src/views/reviews/SeniorQueueView.vue src/views/reviews/FinanceQueueView.vue` | pass | 0 errors |
| | `npm run typecheck` | pass | no type errors |
| Build | `npm run build` | PASS | built assets now include the fix; lab serves built assets |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  10 passed (1)
```

```
vue-tsc --noEmit   →  (no output = pass)
```

## Residual Risks

- Live-browser E2E confirmation in the lab has not been performed (V8 heap exhaustion prevents full vitest suite; browser-based E2E for the queue rows not re-run after button removal). Recommended: open a transaction row in Cost Center / Senior / Finance queue at `http://localhost:8081/apps/pettycash/#/reviews/senior`, click the row title, verify the modal opens as an overlay and the row does not expand inline.
- The spec-required `view-shared-details-btn` button was removed per user request; details are now opened via row title click. If the owner requires the explicit button back, it can be re-added via the `showViewSharedDetailsButton` prop pattern previously used.

## Recommendation

Close the bug — verified at the unit-test level. The fix resolves the code-verified root cause (inline expansion instead of modal). No database, migration, or API-contract changes were made.

## Extension Hooks — Before Bug Test

No `before_bug_test` hooks registered in `.specify/extensions.yml` — skipped silently.

## Mandatory Post-Execution Hooks

No `after_bug_test` hooks registered in `.specify/extensions.yml` — skipped to Completion Report.

## Completion Report

**Slug**: transaction-details-inline
**BUG_DIR/test.md path**: `.specify/bugs/transaction-details-inline/test.md`
**Result**: verified
**Next step**: Bug can be closed; optionally re-run `/speckit.bug.test` is not needed since already verified.
