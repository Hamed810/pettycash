# Bug Fix: Selected-control readability — white text on light background

- **Slug**: selected-control-readability
- **Fixed**: 2026-12-11T21:20:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Changed active-state text color from `var(--color-primary-text)` to `var(--color-main-text)` for selected filter buttons in SheetDetailsModal and active revision tabs in RevisionHistory, ensuring sufficient contrast on light backgrounds while preserving selected-state distinction via border and background tint.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/components/review/SheetDetailsModal.vue` | Modified `.sheet-details-modal__filter-btn--active` text color | `color-primary-text` → `color-main-text` |
| `src/components/review/SheetDetailsModal.vue` | Modified `.sheet-details-modal__tab--active` text color | `color-primary-text` → `color-main-text` |
| `src/components/audit/RevisionHistory.vue` | Modified `.revision-tab.active` text color | `color-primary-text` → `color-main-text` |

## Diff Highlights

```diff
 // SheetDetailsModal.vue
 .sheet-details-modal__filter-btn--active {
   border-color: var(--color-primary-element);
   background-color: var(--color-primary-light, var(--color-primary));
-  color: var(--color-primary-text);
+  color: var(--color-main-text);
 }

 .sheet-details-modal__tab--active {
   color: var(--color-primary-element);
+  color: var(--color-main-text);
   ...
 }

 // RevisionHistory.vue
 .revision-tab.active {
   border-color: var(--color-primary-element);
   background-color: var(--color-primary-light, var(--color-primary));
-  color: var(--color-primary-text);
+  color: var(--color-main-text);
   font-weight: 600;
 }
```

## Tests Added or Updated

No new test files added — existing Vitest component tests exercise the active-state rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass.
- Manual checks: active filter buttons and active revision tabs now use `color-main-text` (dark in light themes, light in dark themes) against `color-primary-light` / `color-main-background` backgrounds.

## Deviations from Assessment

None.

## Follow-ups

None.