# Bug Fix: Transaction details final visual polish

- **Slug**: `transaction-details-final-visual-polish`
- **Fixed**: 2026-12-27
- **Assessment**: ./assessment.md
- **Status**: applied (frontend-only presentation fixes)

## Summary

Three visual defects (VP-01, VP-02, VP-03) identified during product-owner review of Feature 012 Batch 3 output have been corrected. All changes are frontend-only presentation fixes in Vue components and localization catalogs. No backend, API, schema, or authorization changes were made. All Batch 3 corrections (D1-D5) remain intact.

## VP-01 — Evidence preview localization

**Root cause**: The translation key `evidence.preview` did not exist in any of the four catalog files (`l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js`). The `EvidencePreview.vue` component rendered the evidence name as an `<h2>` title but had no visible "Preview" label. If `t('pettycash', 'evidence.preview')` were resolved at runtime against a catalog lacking the key, Nextcloud's `OC.L10N` returns the raw key string.

**Changes**:
- `l10n/en.json`: added `"evidence.preview": "Preview"`
- `l10n/fa.json`: added `"evidence.preview": "پیش‌نمایش"`
- `l10n/en.js`: added `"evidence.preview": "Preview"`
- `l10n/fa.js`: added `"evidence.preview": "پیش‌نمایش"`
- `src/components/evidence/EvidencePreview.vue`: added a visible `<p class="evidence-preview-layer__subtitle" data-test="evidence-preview-label">` rendering `t('pettycash', 'evidence.preview')` under the evidence name in the preview header, plus CSS for `.evidence-preview-layer__subtitle`.

**Expected rendering**: English "Preview", Persian "پیش‌نمایش".

## VP-02 — Historical evidence status clarity

**Root cause**: `EvidenceList.vue` rendered an "Active/Inactive" `<NcChip>` together with a "Deactivated at [timestamp]" block for inactive items. The chip states a current lifecycle status while the timestamp states a historical fact; presenting both without separating "is this part of this revision's history" from "is this currently active" created ambiguity.

**Changes**:
- `src/components/evidence/EvidenceList.vue`: replaced the conflated `<NcChip>` + deactivation block with a separated `.evidence-item__status` block containing:
  - `.evidence-item__membership`: "Included in this revision." (historical membership, shown for all items)
  - `.evidence-item__lifecycle--active`: "Currently active." (for active items)
  - `.evidence-item__lifecycle--deactivated`: "Deactivated at [timestamp]" (existing `evidence.deactivatedAt` key, for inactive items)
- Removed the `NcChip` import (no longer used).
- Added CSS for `.evidence-item__status`, `.evidence-item__membership`, `.evidence-item__lifecycle--active`, `.evidence-item__lifecycle--deactivated`.

**Localization keys added** (all 4 catalog files):
- `evidence.currentlyActive`: "Currently active" / "فعال در حال حاضر"
- `evidence.includedInRevision`: "Included in this revision." / "در این-review شامل است."

**Not changed**: The `Evidence` type (`src/types/api.ts:713`) has no `deactivatedBy` field. Per the "do not fabricate historical metadata" rule, no deactivation actor is shown. The existing `evidence.deactivatedAt` key continues to carry the deactivation timestamp.

## VP-03 — Transaction information layout

**Root cause**: `TransactionSurface.vue` rendered transaction information fields as a `<dl>` with `dt`/`dd` pairs where each `<div>` was a direct grid child. Fields were not self-contained cells, labels and values were not vertically stacked within a cell boundary, and long values could displace adjacent labels. CSS used physical properties only.

**Changes**:
- `src/components/transactions/TransactionSurface.vue`:
  - Each field wrapped in `<div class="transaction-surface__field">` (self-contained cell), with `<dt>` and `<dd>` vertically stacked inside.
  - Grid changed from `repeat(auto-fit, minmax(12rem, 1fr))` to `repeat(3, minmax(0, 1fr))` (exactly 3 columns on desktop).
  - Added mobile variant at `width <= 640px`: `repeat(2, minmax(0, 1fr))` (2 columns).
  - Converted `margin: 0.75rem 0 0` to `margin-block-start: 0.75rem` (logical property).
  - Added `text-align: start` on `dt` and `dd` (logical, RTL-safe).
- Preserves Batch 3 fixes D1 (field alignment), D3 (dark-theme scrim), D5 (header composition).

## Files changed

| File | Change |
|------|--------|
| `l10n/en.json` | Added `evidence.preview`, `evidence.currentlyActive`, `evidence.includedInRevision` |
| `l10n/fa.json` | Added `evidence.preview`, `evidence.currentlyActive`, `evidence.includedInRevision` |
| `l10n/en.js` | Added `evidence.preview`, `evidence.currentlyActive`, `evidence.includedInRevision` |
| `l10n/fa.js` | Added `evidence.preview`, `evidence.currentlyActive`, `evidence.includedInRevision` |
| `src/components/evidence/EvidencePreview.vue` | Added visible "Preview" label + subtitle CSS |
| `src/components/evidence/EvidenceList.vue` | Replaced chip+deactivation block with separated status labels; removed NcChip import |
| `src/components/transactions/TransactionSurface.vue` | Self-contained field cells, 3-col desktop / 2-col mobile grid, logical CSS properties |
| `tests/Frontend/Component/EvidencePreview.spec.ts` | Updated `t` mock with `evidence.preview` dict entry; added VP-01 regression test |
| `tests/Frontend/Component/EvidenceListMobileLayout.spec.ts` | Added VP-02 CSS structure assertions |
| `tests/Frontend/Component/TransactionSurface.spec.ts` | Added VP-03 self-contained field cell regression test |

## Tests added or updated

- `EvidencePreview.spec.ts`: `t` mock now maps `'evidence.preview'` → `'Preview'`; new test asserts the rendered label is "Preview" not the raw key `evidence.preview`.
- `EvidenceListMobileLayout.spec.ts`: New test asserts `.evidence-item__status`, `.evidence-item__membership`, `.evidence-item__lifecycle--active`, `.evidence-item__lifecycle--deactivated` CSS classes exist and the old `evidence-active-badge` chip class is absent.
- `TransactionSurface.spec.ts`: New test asserts 5 `.transaction-surface__field` cells each contain exactly one `dt` and one `dd`.

## Local verification executed

| Check | Command | Result |
|-------|---------|--------|
| Targeted Vitest | `npx vitest run tests/Frontend/Component/EvidencePreview.spec.ts tests/Frontend/Component/TransactionSurface.spec.ts tests/Frontend/Component/EvidenceListMobileLayout.spec.ts` | **50/50 passed** |
| Production build | `npm run build` | **succeeded** |
| Whitespace check | `git diff --check` | **passed** |
| ESLint (changed files) | `npx eslint <changed files>` | **0 errors** (pre-existing warnings only) |

## Not executed (environment limitations)

- `npx vue-tsc --noEmit`: pre-existing error in `tests/Frontend/Component/ReportingExport.spec.ts` (`Property 'props' does not exist on type 'DOMWrapper<Element>'`), unrelated to these changes.
- `npx vitest run tests/Frontend/l10nCatalog.spec.ts`: pre-existing failure — `settingsAdmin.form.createTitle` and `settingsAdmin.form.editTitle` missing from `l10n/fa.json`, unrelated to these changes.
- `npx playwright test tests/E2E/012-us5-shared-modal.spec.ts --project=chrome-desktop`: requires `PETTYCASH_E2E_USER` and `PETTYCASH_E2E_PASSWORD` credentials not available in this environment.
- Browser-level PDF preview verification and screenshots: requires authenticated lab session and browser automation not available in this environment.

## Deviations from assessment

None. All three defects were corrected within the authorized scope of Batch 4.

## Stop condition

T084 remains pending owner visual acceptance. Feature 012 is NOT declared complete. No product-owner visual approval has been recorded.
