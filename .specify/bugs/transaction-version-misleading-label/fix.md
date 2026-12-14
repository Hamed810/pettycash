# Bug Fix: "Version" label misleading on concurrency version counter

- **Slug**: transaction-version-misleading-label
- **Fixed**: 2026-12-11T22:00:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Renamed the concurrency-version label from "Version" to "Edit version" (en) / "نسخه ویرایش" (fa) to distinguish it from the official revision number ("Revision N") shown in revision history. No functional changes to concurrency handling.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `l10n/en.json` | Modified `"transactions.version"` value | "Version" → "Edit version" |
| `l10n/fa.json` | Modified `"transactions.version"` value | "نسخه" → "نسخه ویرایش" |

## Diff Highlights

```diff
 // l10n/en.json
-    "transactions.version": "Version",
+    "transactions.version": "Edit version",

 // l10n/fa.json
-    "transactions.version": "نسخه",
+    "transactions.version": "نسخه ویرایش",
```

## Tests Added or Updated

None required — label change only, no behavior change.

## Local Verification

- Commands run: `npm run typecheck` → pass.
- Manual checks: `t('pettycash', 'transactions.version')` resolves to "Edit version" (en) / "نسخه ویرایش" (fa); `transaction.version` value unchanged (still used for optimistic locking).

## Deviations from Assessment

None.

## Follow-ups

Owner visual review of Persian translation "نسخه ویرایش".