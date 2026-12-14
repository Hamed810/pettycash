# Bug Assessment: Returned indicator visual prominence

- **Slug**: returned-indicator-prominence
- **Created**: 2026-12-11T22:05:00Z
- **Source**: pasted text (product owner second live inspection)
- **Verdict**: valid
- **Severity**: low

## Report (verbatim)

The shortened Returned label now fits correctly (truncation fix verified). However, the indicator lacks visual prominence — it needs warning foreground/background conventions.

## Symptom

`src/views/sheets/SheetListView.vue`:
- `.sheet-identity__returned-text` (line 1689) has no color/background styling — inherits default text color only.
- `.sheet-identity__returned` (line 1672) uses `color: var(--color-text-maxcontrast)` which is neutral, not warning.
- No warning icon or badge treatment.

## Reproduction

1. Open the Sheets list.
2. Locate a sheet containing transactions awaiting purchaser correction.
3. Observe the "Returned" indicator has no visual prominence — looks like secondary text rather than a status indicator.

## Suspected Code Paths

- `src/views/sheets/SheetListView.vue:1672-1690` — `.sheet-identity__returned`, `.sheet-identity__returned-icon`, `.sheet-identity__returned-text` CSS rules.
- `src/views/sheets/SheetListView.vue:491-499` — indicator markup (icon + text).
- Nextcloud warning conventions: `color-warning-element`, `color-warning-text`, warning background tints.

## Root Cause Hypothesis

Confidence: high. The returned indicator was styled with neutral text color (`--color-text-maxcontrast`) and no warning background or foreground conventions, making it visually indistinguishable from ordinary secondary text.

## Proposed Remediation

**Preferred**:
1. Add warning background tint to `.sheet-identity__returned` (e.g. `color-mix(in srgb, var(--color-warning-element) 8%, var(--color-main-background))`).
2. Add warning foreground to `.sheet-identity__returned-text` (e.g. `color: var(--color-warning-text)`).
3. Keep the warning icon (already present via `.sheet-identity__returned-icon`).
4. Do not rely on color alone — the icon + text + background tint combination provides multiple cues.
5. Do not alter the indicator's data source or primary sheet status.
6. Do not change three-state data semantics.

**Files likely to change**:
- `src/views/sheets/SheetListView.vue`

**Tests to add or update**:
- `tests/Frontend/Component/SheetListView.spec.ts`: assert returned indicator uses warning color classes.

## Risks & Considerations

- Warning conventions must work in both light and dark themes (Nextcloud tokens handle this).
- No API, database, authorization, or financial-rule changes.
- Do not alter the three-state honesty (confirmed returned / confirmed absence / unavailable).

## Open Questions

- None.