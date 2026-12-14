# Bug Verification: T021 `priorDecisions` predicate misclassifies current-revision decisions as historical

- **Slug**: decision-revision-predicate
- **Tested**: 2026-12-11T20:00:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The original fix replaced the decision-`id` comparison predicate with an explicit `revisionId`-based filter, but verification case 3 (decision with missing or unavailable revision association) revealed a residual defect: `undefined !== activeRevisionId` is `true`, so decisions with `revisionId === undefined` were incorrectly classified as historical. The case-3 correction added `d.revisionId != null &&` to the filter so unknown revision associations are excluded from the historical bucket. All five verification cases now pass, and no regressions appeared in the existing affected tests.

## Verification Cases (all pass)

| Case | Behavior | Result |
|------|----------|--------|
| Decision on the active revision | Excluded from historical decisions | pass |
| Decision on a superseded revision | Included in historical decisions | pass |
| Decision with missing `revisionId` (`undefined`) | Excluded — not treated as confirmed historical | pass |
| Missing active revision identity | `priorDecisions` returns `[]` | pass |
| Latest return decision | Excluded from historical; shown in return context | pass |

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| New / updated tests | `npx vitest run tests/Frontend/Component/TransactionCorrection.spec.ts tests/Frontend/Component/PriorDecisionHistory.spec.ts` | pass | 31 passed (26 original + 5 new case-3 regression assertions), 0 failed |
| Regression suite (affected only) | Same as above | pass | 2 test files, 31 tests |
| Type-check (affected file) | `vue-tsc` on `TransactionFormView.vue` | pass | `revisionId?: string` vs `activeRevision.id: string` comparison type-checks; `d.revisionId != null` narrows correctly |

## Output Excerpts

```
Test Files  2 passed (2)
  Tests  31 passed (31)
```

## Residual Risks

None identified. The correction is restricted to the `priorDecisions` computed predicate in `TransactionFormView.vue`. No API, database, authorization, or financial-rule changes were made.

## Recommendation

Close the bug — verified end-to-end against the affected regression tests with focused case-3 coverage.
