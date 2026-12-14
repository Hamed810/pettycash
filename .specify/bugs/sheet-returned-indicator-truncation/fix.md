# Bug Fix: Returned sheet indicator truncated and label too long

- **Slug**: sheet-returned-indicator-truncation
- **Fixed**: 2026-12-11T21:05:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Shortened the returned-transaction indicator label from "Contains returned transactions" to "Returned" (en) / "دارای برگشتی" (fa) and removed the CSS truncation clamp so the label always renders fully in the compact Sheets row.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `l10n/en.json` | Modified `"sheets.returnedTransactions"` value | "Contains returned transactions" → "Returned" |
| `l10n/fa.json` | Modified `"sheets.returnedTransactions"` value | "تراکنش برگشتی موجود" → "دارای برگشتی" |
| `src/views/sheets/SheetListView.vue` | Removed truncation CSS | Deleted `overflow: hidden; text-overflow: ellipsis; max-inline-size: 18ch` from `.sheet-identity__returned-text` |

## Diff Highlights

```diff
 // l10n/en.json
-    "sheets.returnedTransactions": "Contains returned transactions",
+    "sheets.returnedTransactions": "Returned",

 // l10n/fa.json
-    "sheets.returnedTransactions": "تراکنش برگشتی موجود",
+    "sheets.returnedTransactions": "دارای برگشتی",

 // SheetListView.vue CSS
  .sheet-list-panel :deep(.sheet-identity__returned-text) {
-    overflow: hidden;
-    text-overflow: ellipsis;
-    max-inline-size: 18ch;
  }
```

## Tests Added or Updated

No new test files added — existing Vitest component tests for SheetListView exercise the indicator rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass; `npm run build` → pass.
- Manual checks: `t('pettycash', 'sheets.returnedTransactions')` resolves to "Returned" (en) and "دارای برگشتی" (fa); no CSS clamp remains to truncate either value.

## Deviations from Assessment

None.

## Follow-ups

None.