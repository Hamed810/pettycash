# Bug Assessment: Transaction details final visual polish

- **Slug**: `transaction-details-final-visual-polish`
- **Created**: 2026-12-27
- **Source**: Product owner review of Feature 012 Batch 3 output, defects VP-01, VP-02, VP-03
- **Verdict**: **three frontend UI defects confirmed; all in scope for Batch 4**
- **Severity**: **medium** (visual/localization defects, no data or authorization impact)

## Report (summarized)

The product owner reviewed the Batch 3 implementation and identified three remaining visual defects in the transaction details surface and evidence presentation:

1. **VP-01 — Evidence preview localization**: A raw translation key `evidence.preview` is visible in the interface instead of a localized label. Expected: English "Preview", Persian "پیش‌نمایش".
2. **VP-02 — Historical evidence status clarity**: Evidence rows show an ambiguous combination of "Active/Inactive" chip and "Deactivated at [timestamp]" together, making it impossible to distinguish historical membership from current lifecycle state at a glance.
3. **VP-03 — Transaction information layout**: Transaction information fields in `TransactionSurface.vue` use an inconsistent `dt`/`dd` grid arrangement where labels and values are not consistently presented as self-contained cells, risking overlap or displacement of long values.

## Investigation

### VP-01 — Evidence preview localization

Searched all of `src/` for `t('pettycash', 'evidence.preview')` — no direct call site found. The key `evidence.preview` does **not** exist in any of the four catalog files (`l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js`). The related keys `evidence.previewNamed`, `evidence.previewFailed`, `evidence.previewUnavailable`, `evidence.previewNavigationLabel`, `evidence.previewPrevious`, `evidence.previewNext`, `evidence.previewCounter` all exist. `common.preview` exists with values "Preview" / "پیش‌نمایش".

The `EvidencePreview.vue` component (`src/components/evidence/EvidencePreview.vue`) renders the evidence name as an `<h2>` title but has no visible "Preview" label anywhere in its header or body. If `t('pettycash', 'evidence.preview')` is resolved at runtime against a catalog that lacks the key, Nextcloud's `OC.L10N` returns the raw key string — matching the observed defect.

**Root cause**: Missing `evidence.preview` catalog entry; no visible "Preview" label in the preview layer header.

### VP-02 — Historical evidence status clarity

`EvidenceList.vue` (`src/components/evidence/EvidenceList.vue`) renders, for each non-draft evidence item:

- A chip showing `ev.active ? 'evidence.active' : 'evidence.inactive'` ("Active" / "Inactive")
- A deactivation block showing `evidence.deactivatedAt` + timestamp when `!ev.active`

For inactive rows, both "Inactive" and "Deactivated at [timestamp]" appear together. The chip states a lifecycle status while the timestamp states a historical fact; the two are presented without separating "is this part of this revision's history" from "is this currently active". The `Evidence` type (`src/types/api.ts:713`) carries `deactivatedAt?: string | null` and `deactivationReason?: string | null` but **no** `deactivatedBy` field — the deactivation actor is not available in the payload and must not be fabricated.

**Root cause**: Historical membership (part of this revision) and current lifecycle (active vs deactivated) are conflated in a single chip + timestamp block.

### VP-03 — Transaction information layout

`TransactionSurface.vue` (`src/components/transactions/TransactionSurface.vue:504-525`) renders transaction information fields as a `<dl>` with `dt`/`dd` pairs inside a CSS grid:

```html
<dl class="transaction-surface__fields">
  <div><dt>label</dt><dd>value</dd></div>
  ...
</dl>
```

```css
.transaction-surface__fields {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
  gap: 0.75rem;
}
```

Each field is not a self-contained cell — the `dt`/`dd` are direct grid children, so long values can displace adjacent labels and the label/value pairing is not visually grouped. The CSS uses physical properties only.

**Root cause**: Field rows are not self-contained layout cells; label/value are not vertically stacked within a cell boundary; physical (non-logical) CSS properties limit RTL robustness.

## Proposed Remediation

### VP-01
1. Add `evidence.preview` to `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js` with values "Preview" / "پیش‌نمایش".
2. Add a visible "Preview" label to `EvidencePreview.vue` header (using `common.preview`, which already exists and matches).
3. Add a regression assertion to `EvidencePreview.spec.ts` verifying the rendered label is localized, not the raw key.

### VP-02
1. Replace the "Active/Inactive" chip + deactivation block with two separated lines:
   - Historical membership: "Included in this revision." (new key `evidence.includedInRevision`)
   - Current lifecycle: "Currently active." (new key `evidence.currentlyActive`) for active items; "Deactivated at [timestamp]" (existing key `evidence.deactivatedAt`) for inactive items.
2. Add `evidence.currentlyActive` and `evidence.includedInRevision` to all four catalog files.
3. Keep the `ev.deactivatedAt` timestamp for inactive rows (already localized).
4. Do not add `deactivatedBy` — not present in the `Evidence` type; fabricating it would violate the "do not fabricate historical metadata" rule.
5. Add regression test assertions to `EvidenceList`-related specs.

### VP-03
1. Restructure `TransactionSurface.vue` fields so each field is a self-contained cell (`<div class="transaction-surface__field">` wrapping `<dt>` + `<dd>` vertically stacked).
2. Change grid to `grid-template-columns: repeat(3, minmax(0, 1fr))` on desktop and a two-column mobile variant at ≤640px.
3. Use CSS logical properties (`margin-inline-start`, `padding-inline-start`, `text-align: start`, etc.) for RTL/LTR compatibility.
4. Preserve existing Batch 3 fixes (D1 field alignment, D3 dark-theme scrim, D5 header composition).

## Files likely to change

- `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.json` — catalog additions
- `src/components/evidence/EvidencePreview.vue` — visible Preview label
- `src/components/evidence/EvidenceList.vue` — separated status presentation
- `src/components/transactions/TransactionSurface.vue` — self-contained field cells
- `src/components/transactions/__tests__/TransactionSurface.spec.ts` (or existing surface test) — regression assertions
- `src/components/evidence/__tests__/EvidenceList*.spec.ts` — regression assertions (if exist)

## Tests to add or update

- `npx vitest run` — targeted component specs for EvidencePreview, EvidenceList, TransactionSurface
- `npx vitest run tests/Frontend/l10nCatalog.spec.ts` — catalog completeness gate
- `npx vue-tsc --noEmit` — typecheck
- `npx eslint <changed files>` — lint
- `npm run build` — production build
- `git diff --check` — whitespace check

## Risks & Considerations

- VP-01: No direct call site for `evidence.preview` found in `src/`; adding the key to catalogs is harmless and prevents future raw-key display if the key is referenced. The visible "Preview" label in `EvidencePreview.vue` uses the existing `common.preview` key.
- VP-02: `deactivatedBy` is not in the `Evidence` type; the deactivation actor cannot be shown without a backend API change, which is out of scope. The existing `evidence.deactivatedAt` key continues to carry the deactivation timestamp.
- VP-03: CSS grid changes must preserve the three-column desktop and two-column mobile layouts already approved in Batch 3 (D1). Logical properties must not break RTL (Persian) layout.
- No backend, API, schema, or authorization changes. All changes are frontend-only presentation.

## Open Questions

- None blocking. All three defects are frontend presentation fixes within the authorized scope of Batch 4.
