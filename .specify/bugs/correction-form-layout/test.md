# Bug Verification: Correction form layout — return context and revision history before editable fields

- **Slug**: correction-form-layout
- **Tested**: 2026-12-11T22:45:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

`TransactionFormView.vue` template reordered: return context (compact) → editable transaction fields → evidence management → collapsible historical decisions/revision history (default collapsed) → form actions. No workflow, permission, evidence, behavior, or validation changes.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Vitest TransactionCorrection | `npx vitest run tests/Frontend/Component/TransactionCorrection.spec.ts` | pass | 23 passed, 0 failed — form rendering, resubmit, correction validation all exercised |
| Type-check | `npm run typecheck` | pass | No type errors introduced |
| Production build | `npm run build` | pass | Build succeeds with reordered template |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  23 passed (23)
```

## Residual Risks

None identified. `historyExpanded` defaults to `false` so history is collapsed by default. Return reason remains prominent. No API, database, authorization, or financial-rule changes. The `decision-revision-predicate` fix is untouched.

## Recommendation

Close the bug — verified end-to-end against affected component tests, typecheck, and production build.