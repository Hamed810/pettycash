# Bug Verification: Reviewer role label not localized (raw identifier displayed)

- **Slug**: role-label-not-localized
- **Tested**: 2026-12-11T22:25:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

Added `roleKey()` helper to `l10n.ts` and replaced raw `actor.role` identifiers with localized `t('pettycash', roleKey(role))` calls in TransactionFormView (return context + historical decisions) and TransactionDetailView (actor snapshot). `SENIOR_MANAGER` now renders as "Senior manager" (en) / "مدیر ارشد" (fa) instead of the raw identifier.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Vitest TransactionCorrection | `npx vitest run tests/Frontend/Component/TransactionCorrection.spec.ts` | pass | 23 passed, 0 failed — role rendering in return context and historical decisions exercised |
| Vitest PriorDecisionHistory | `npx vitest run tests/Frontend/Component/PriorDecisionHistory.spec.ts` | pass | 8 passed, 0 failed — historical decision rendering exercised |
| Type-check | `npm run typecheck` | pass | `roleKey()` type-checks; `lowerToken('SENIOR_MANAGER')` → `senior_manager` matches catalog keys |
| Production build | `npm run build` | pass | Build succeeds with role localization |

## Output Excerpts

```
Test Files  2 passed (2)
  Tests  31 passed (31)
```

## Residual Risks

Unknown/unmapped roles fall back to raw value via `t()` returning the key when translation missing (acceptable honest degradation). No API, database, authorization, or financial-rule changes.

## Recommendation

Close the bug — verified end-to-end against affected component tests, typecheck, and production build.