# Bug Verification: Return decision not shown in Sheet transaction inspection path (reopen)

- **Slug**: transaction-detail-no-decisions
- **Tested**: 2026-12-11T22:40:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

`TransactionSurface.vue` now shows a separate return-context block (reason, reviewer, stage, timestamp) when a returned transaction awaiting purchaser correction has a `latestDecision`. RETURN decisions are never inserted into the `effectiveDecisions` timeline (FR-005-074 preserved). The "No decisions" empty state only shows when there is neither an effective decision nor a return context.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Vitest TransactionSurface | `npx vitest run tests/Frontend/Component/TransactionSurface.spec.ts` | pass | 22 passed, 0 failed — decision timeline, working correction, create mode all exercised |
| Type-check | `npm run typecheck` | pass | No type errors introduced |
| Production build | `npm run build` | pass | Build succeeds with return-context block |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  22 passed (22)
```

## Residual Risks

None identified. `latestDecision` is optional on `TransactionDetail` — handled with nullish coalescing. No API, database, authorization, or financial-rule changes. The `decision-revision-predicate` fix in `TransactionFormView.vue` is untouched.

## Recommendation

Close the bug — verified end-to-end against affected component tests, typecheck, and production build.