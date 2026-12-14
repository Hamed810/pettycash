# Bug Verification: Revision history — date formatting and enum localization

- **Slug**: revision-history-presentation
- **Tested**: 2026-12-11T22:55:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

`RevisionHistory.vue` now formats expense dates via `formatSheetDate`, localizes audit-event types via `eventLabel()`, and localizes audit-event stages via `stageKey()`. No stored dates, audit records, or revision semantics changed.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Type-check | `npm run typecheck` | pass | No type errors introduced |
| Production build | `npm run build` | pass | Build succeeds with formatting and localization changes |
| l10n catalog | `npx vitest run tests/Frontend/l10nCatalog.spec.ts` | pass | 7 passed — en.js/fa.js synced with en.json/fa.json |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  7 passed (7)
```

## Residual Risks

Unknown event types fall back to raw value (honest degradation). No API, database, authorization, or financial-rule changes. The `decision-revision-predicate` fix is untouched.

## Recommendation

Close the bug — verified end-to-end against typecheck, production build, and l10n catalog.