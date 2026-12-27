# Bug Verification: Transaction details final visual polish

- **Slug**: `transaction-details-final-visual-polish`
- **Tested**: 2026-12-27
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: **verified** (frontend presentation fixes; targeted tests pass)

## Summary

All three visual defects (VP-01, VP-02, VP-03) were corrected and verified through targeted Vitest tests, production build, ESLint, and `git diff --check`. Browser-level E2E and screenshot capture could not be executed due to missing E2E credentials in this environment.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| VP-01 regression: localized Preview label | `npx vitest run tests/Frontend/Component/EvidencePreview.spec.ts` | **18/18 passed** | New test asserts `[data-test="evidence-preview-label"]` renders "Preview", not raw key `evidence.preview` |
| VP-02 regression: separated status CSS | `npx vitest run tests/Frontend/Component/EvidenceListMobileLayout.spec.ts` | **7/7 passed** | New test asserts `.evidence-item__status`, `.evidence-item__membership`, `.evidence-item__lifecycle--active`, `.evidence-item__lifecycle--deactivated` exist; old `evidence-active-badge` absent |
| VP-03 regression: self-contained field cells | `npx vitest run tests/Frontend/Component/TransactionSurface.spec.ts` | **25/25 passed** | New test asserts 5 `.transaction-surface__field` cells each with exactly one `dt` and one `dd` |
| All targeted tests combined | `npx vitest run EvidencePreview.spec.ts TransactionSurface.spec.ts EvidenceListMobileLayout.spec.ts` | **50/50 passed** | 3 test files, 50 tests |
| TypeScript typecheck | `npx vue-tsc --noEmit` | **pre-existing error** | Error in `tests/Frontend/Component/ReportingExport.spec.ts` (unrelated to these changes) |
| ESLint on changed files | `npx eslint <changed files>` | **0 errors** | Pre-existing warnings only; `NcChip` unused-import error fixed |
| Production build | `npm run build` | **succeeded** | Built in 9.81s |
| Whitespace check | `git diff --check` | **passed** | No whitespace errors |
| l10n catalog completeness | `npx vitest run tests/Frontend/l10nCatalog.spec.ts` | **pre-existing failure** | `settingsAdmin.form.createTitle`/`editTitle` missing from `l10n/fa.json` (unrelated) |
| E2E Playwright | `npx playwright test tests/E2E/012-us5-shared-modal.spec.ts --project=chrome-desktop` | **not run** | Requires `PETTYCASH_E2E_USER`/`PETTYCASH_E2E_PASSWORD` credentials not available |
| Browser PDF preview | — | **not run** | Requires authenticated lab session and browser automation not available |
| Final acceptance screenshots | — | **not captured** | Requires authenticated lab session and browser automation not available |

## Test Details

### VP-01 — Evidence preview localization

**Test**: `tests/Frontend/Component/EvidencePreview.spec.ts` — "renders the localized Preview label, not the raw key (VP-01)"

Mounts `EvidencePreview` with an active image evidence item, flushes promises, then asserts:
- `[data-test="evidence-preview-label"]` exists
- Its text content is exactly `"Preview"`
- Its text content is not `"evidence.preview"` (the raw key)

The `t` mock was updated with a `tDict` mapping `'evidence.preview'` → `'Preview'` so the rendered value reflects the catalog entry.

### VP-02 — Historical evidence status clarity

**Test**: `tests/Frontend/Component/EvidenceListMobileLayout.spec.ts` — "separates historical membership from current lifecycle status (VP-02)"

Reads the component source CSS and asserts:
- `.evidence-item__status` declaration block exists (separated status block)
- `.evidence-item__membership` declaration block exists (historical membership label)
- `.evidence-item__lifecycle--active` declaration block exists (active lifecycle label)
- `.evidence-item__lifecycle--deactivated` declaration block exists (deactivated lifecycle label)
- Source does not contain `evidence-active-badge` (old conflated chip removed)

### VP-03 — Transaction information layout

**Test**: `tests/Frontend/Component/TransactionSurface.spec.ts` — "renders each transaction information field as a self-contained cell with vertically stacked label and value (VP-03)"

Mounts `TransactionSurface` with a transaction detail (version 4), then asserts:
- Exactly 5 `.transaction-surface__field` elements exist
- Each field contains exactly one `<dt>` and one `<dd>`
- Each field's `dt` and `dd` are found within the same field wrapper (self-contained cell)

## Residual Risks

- **Browser-level verification not performed**: The E2E test suite requires `PETTYCASH_E2E_USER` and `PETTYCASH_E2E_PASSWORD` credentials. Without them, Playwright's global setup throws before any test runs. Browser-level PDF preview verification (D4) and final acceptance screenshots (items 1-10 in §9) could not be captured.
- **Pre-existing tool failures**: `vue-tsc` has a pre-existing type error in `ReportingExport.spec.ts`; `l10nCatalog.spec.ts` has a pre-existing missing-key failure for `settingsAdmin.form.*` keys. Neither is related to these changes.
- **No screenshots**: The 10 required final acceptance screenshots (desktop/mobile/EN/FA/dark-theme/PDF preview) could not be captured without an authenticated browser session.

## Git state

`git diff --check` passed with no output (no whitespace errors). Working tree contains only the intended changes listed in fix.md. No files were staged, committed, or pushed.

## Stop condition

T084 remains pending owner visual acceptance. Feature 012 is NOT declared complete. No product-owner visual approval has been recorded.
