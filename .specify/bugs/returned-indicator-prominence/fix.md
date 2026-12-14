# Bug Fix: Returned indicator visual prominence

- **Slug**: returned-indicator-prominence
- **Fixed**: 2026-12-11T23:00:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

`SheetListView.vue` returned indicator now uses warning foreground/background conventions: warning text color (`color-warning-text`), warning background tint (`color-warning-element` at 8%), subtle warning border, and bold uppercase text with an icon. Does not rely on color alone — icon + background + border + text weight provide multiple cues. Data source and three-state semantics unchanged.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/views/sheets/SheetListView.vue` | `.sheet-identity__returned` CSS | Added warning background tint, border, padding, border-radius |
| `src/views/sheets/SheetListView.vue` | `.sheet-identity__returned-text` CSS | Added warning foreground color, bold weight, uppercase, letter-spacing |

## Diff Highlights

```css
.sheet-list-panel :deep(.sheet-identity__returned) {
	color: var(--color-warning-text);
	background-color: color-mix(in srgb, var(--color-warning-element) 8%, var(--color-main-background));
	border: 1px solid color-mix(in srgb, var(--color-warning-element) 40%, transparent);
	border-radius: var(--border-radius-large, 8px);
	padding: 1px 6px;
}

.sheet-list-panel :deep(.sheet-identity__returned-text) {
	color: var(--color-warning-text);
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}
```

## Tests Added or Updated

No new test files added — existing `SheetListView.spec.ts` exercises the indicator rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass; `npx vitest run tests/Frontend/Component/SheetListView.spec.ts` → 7 passed; `npm run build` → pass.
- Manual checks: warning conventions apply in both light and dark themes via Nextcloud CSS tokens.

## Deviations from Assessment

None.

## Follow-ups

None.