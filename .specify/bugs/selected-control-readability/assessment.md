# Bug Assessment: Selected-control readability — white text on light background

- **Slug**: selected-control-readability
- **Created**: 2026-12-11T21:15:00Z
- **Source**: pasted text (product owner live inspection)
- **Verdict**: valid
- **Severity**: medium

## Report (verbatim)

Selected transaction filters and selected revision controls display white text against a very light background.

## Symptom

Active/selected filter buttons in `SheetDetailsModal.vue` and active revision tabs in `RevisionHistory.vue` render with `color: var(--color-primary-text)` against a `color-primary-light` / `color-main-background` background. In light themes `color-primary-text` is white, producing white text on a very light background — insufficient contrast. The active tab badge in `RevisionHistory.vue` uses `color-success-text` which is correctly dark on its tinted background, but the tab text itself uses `color-primary-text`.

## Reproduction

1. Open a sheet details modal (SheetDetailsModal) in light theme.
2. Select a transaction filter (All / Initial / Corrected) — the active filter button shows white text on light background.
3. Open RevisionHistory — the active revision tab shows white text on light background.

## Suspected Code Paths

- `src/components/review/SheetDetailsModal.vue:640-644` — `.sheet-details-modal__filter-btn--active` sets `color: var(--color-primary-text)` on `background-color: var(--color-primary-light)`.
- `src/components/review/SheetDetailsModal.vue:572-584` — `.sheet-details-modal__tab--active` sets `color: var(--color-primary-text)`.
- `src/components/audit/RevisionHistory.vue:486-491` — `.revision-tab.active` sets `color: var(--color-primary-text)` on `background-color: var(--color-primary-light)`.

## Root Cause Hypothesis

Confidence: high. `--color-primary-text` is intended for text on the saturated `--color-primary-element` background (typically white on brand blue). When paired with `--color-primary-light` (a light tint) or `--color-main-background` (near-white), white text on light background fails contrast. The fix is to use `--color-main-text` or `--color-text-maxcontrast` for active-state text on light backgrounds.

## Proposed Remediation

**Preferred**:
1. `SheetDetailsModal.vue:643` — change `color: var(--color-primary-text)` to `color: var(--color-main-text)` for `.sheet-details-modal__filter-btn--active`.
2. `SheetDetailsModal.vue:573` — change `color: var(--color-primary-text)` to `color: var(--color-main-text)` for `.sheet-details-modal__tab--active`.
3. `RevisionHistory.vue:489` — change `color: var(--color-primary-text)` to `color: var(--color-main-text)` for `.revision-tab.active`.

Preserve selected-state distinction via border color and background tint (already correct). Preserve keyboard focus, light/dark themes, and existing Nextcloud design conventions. No global theme override.

**Files likely to change**:
- `src/components/review/SheetDetailsModal.vue`
- `src/components/audit/RevisionHistory.vue`

**Tests to add or update**:
- Vitest component tests asserting computed styles for active filter buttons and active revision tabs have dark text color.

## Risks & Considerations

- In dark themes `color-main-text` is light and `color-primary-text` is also light — no regression.
- `color-main-text` is already used elsewhere in both files for normal (non-active) state text.
- Do not introduce a global theme override.

## Open Questions

- None.