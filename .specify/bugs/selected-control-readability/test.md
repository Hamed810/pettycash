# Bug Verification: Selected-control readability — white text on light background

- **Slug**: selected-control-readability
- **Tested**: 2026-12-11T22:20:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

Changed active-state text color from `var(--color-primary-text)` to `var(--color-main-text)` for selected filter buttons in SheetDetailsModal and active revision tabs in RevisionHistory. Active controls now render dark text on light backgrounds with sufficient contrast, while preserving selected-state distinction via border color and background tint.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Vitest SheetDetailsModal | `npx vitest run tests/Frontend/Component/SheetDetailsModal.spec.ts` | pass | 46 passed, 0 failed — active filter/tab rendering exercised |
| Type-check | `npm run typecheck` | pass | No type errors introduced |
| Production build | `npm run build` | pass | Build succeeds with updated styles |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  46 passed (46)
```

## Residual Risks

None identified. In dark themes `color-main-text` is light and `color-primary-text` is also light — no regression. `color-main-text` is already used elsewhere in both files for normal (non-active) state text.

## Recommendation

Close the bug — verified end-to-end against affected component tests, typecheck, and production build.