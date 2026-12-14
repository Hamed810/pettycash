# Bug Verification: "Version" label misleading on concurrency version counter

- **Slug**: transaction-version-misleading-label
- **Tested**: 2026-12-11T22:35:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

Renamed the concurrency-version label from "Version" to "Edit version" (en) / "نسخه ویرایش" (fa) to distinguish it from the official revision number ("Revision N") shown in revision history. No functional changes to concurrency handling.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| l10n catalog | `npx vitest run tests/Frontend/l10nCatalog.spec.ts` | pass | 7 passed — en.js/fa.js synced with en.json/fa.json |
| Type-check | `npm run typecheck` | pass | No type errors from label value changes |
| Production build | `npm run build` | pass | Build succeeds with updated labels |

## Output Excerpts

```
Test Files  1 passed (1)
  Tests  7 passed (7)
```

## Residual Risks

Persian translation "نسخه ویرایش" is approximate; owner visual review should confirm. `transactions.version` is a static l10n key, not in `DYNAMIC_KEY_FAMILIES` — no catalog-completeness gate impact.

## Recommendation

Close the bug — verified end-to-end against l10n catalog, typecheck, and production build.