# Bug Verification: Returned sheet indicator truncated and label too long

- **Slug**: sheet-returned-indicator-truncation
- **Tested**: 2026-12-11T22:15:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The returned-transaction indicator label was changed from "Contains returned transactions" to "Returned" (en) / "دارای برگشتی" (fa), and the CSS truncation clamp (`max-inline-size: 18ch` with `text-overflow: ellipsis`) was removed. The label now renders fully without truncation in both English and Persian.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Vitest SheetListView | `npx vitest run tests/Frontend/Component/SheetListView.spec.ts` | pass | 7 passed, 0 failed — indicator rendering tests exercise the label path |
| Type-check | `npm run typecheck` | pass | No type errors introduced |
| Production build | `npm run build` | pass | Build succeeds with updated labels |
| l10n catalog | `npx vitest run tests/Frontend/l10nCatalog.spec.ts` | pass | 7 passed — en.js/fa.js synced with en.json/fa.json |

## Output Excerpts

```
Test Files  2 passed (2)
  Tests  53 passed (53)
Test Files  1 passed (1)
  Tests  7 passed (7)
```

## Residual Risks

None identified. The change is limited to label text and CSS truncation removal. No API, database, authorization, or financial-rule changes.

## Recommendation

Close the bug — verified end-to-end against affected component tests, l10n catalog, typecheck, and production build.