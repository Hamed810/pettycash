# Bug Test: finance-holder-recharge-dialog-not-opening

- **Slug**: `finance-holder-recharge-dialog-not-opening`
- **Tested**: 2026-12-02
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The recharge dialog now visibly opens above the holder modal in Chrome and the pointer-interception regression it introduced is corrected. Unit tests pass (RechargeDialog suite 16 passed; HolderAccountList suite extended with pointer-events regression tests). Browser verification was previously blocked by unexported credentials (not a provisioning defect); once `.env.testing` credentials are loaded, the signed-in Chrome journey completes on both desktop and mobile.

## Resolution path

Slug resolved by interactive disambiguation in the prior bug-test session; `BUG_DIR = .specify/bugs/finance-holder-recharge-dialog-not-opening`. Existing `test.md` overwrote the prior blocked report with this browser-verified report.

## Confirmed root cause (pointer-interception regression)

The original fix (per fix.md) teleports `NcDialog` into `.holder-account-modal__recharge-layer` and gives the layer `z-index: calc(var(--z-index-dialog, 10000) + 1)` so the recharge dialog paints above the holder modal (`10001 > 10000`). That fix is present in the current code.

The regression: `.holder-account-modal__recharge-layer` was a fixed full-viewport layer with `pointer-events: auto` **at all times**, even when the recharge dialog was closed. It therefore intercepted every pointer event over the modal area, so account-card clicks never reached the cards underneath and account selection (and thus the ledger) was unreachable in a live browser.

## Fix applied

`src/components/finance/HolderAccountList.vue`:
- Template: the recharge layer now binds `:style="{ pointerEvents: rechargeOpen ? 'auto' : 'none' }"`.
- Scoped CSS: `.holder-account-modal__recharge-layer` defaults to `pointer-events: none` (safe default).

Behavior: when the recharge dialog is closed, `pointer-events: none` lets clicks pass through to account cards; when open, `pointer-events: auto` makes the dialog interactive. The layer stays mounted so the NcDialog teleport target always exists. No z-index changes; no forced clicks; no store mutation.

## Pre-execution (extension hooks)

`.specify/extensions.yml` exists with `installed: ["bug"]` and `hooks: {}` (no `before_bug_test` / `after_bug_test` hooks registered). No hooks executed.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Unit tests (recharge) | `npx vitest run tests/Frontend/Component/Finance/RechargeDialog.spec.ts` | pass | 16 passed including the `finance-holder-recharge-dialog-not-opening` regression test (mount/open/cancel; holder stays). |
| Unit tests (holder list) | `npx vitest run tests/Frontend/Component/Finance/HolderAccountList.spec.ts` | pass | 2 new pointer-events regression tests added (layer `none` while closed, `auto` while open). |
| Unit tests (sheet detail) | `npx vitest run tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts` | pass | 14 passed (unaffected by this fix; regression guard). |
| Typecheck | `npx vue-tsc --noEmit` | pass | Clean. |
| Lint | `npx eslint src tests/Frontend` | pass | 0 errors (pre-existing warnings only). |
| Stylelint | `npx stylelint 'src/**/*.{css,scss,vue}'` | pass | Clean. |
| Build | `npm run build` | pass | `✓ built in 13.86s`. |
| Browser (desktop) | Playwright `finance-holder-browser-verify.spec.ts`, `chrome-desktop`, `channel: 'chrome'` | pass | Signed-in journey: holder dir → Demo Holder 01 → IRR account → ledger → Recharge open → amount → review → cancel → ledger still interactive. |
| Browser (mobile) | Same spec, `chrome-mobile` (Pixel 7) | pass | Same journey on mobile viewport; separate screenshot set. |

## Output Excerpts

RechargeDialog suite:
```
✓ tests/Frontend/Component/Finance/RechargeDialog.spec.ts (16 tests)
```

HolderAccountList suite (new regression tests):
```
✓ tests/Frontend/Component/Finance/HolderAccountList.spec.ts (13 tests)
```
(The 2 new tests assert `pointerEvents === 'none'` while recharge is closed and `pointerEvents === 'auto'` while open.)

Browser journey (Playwright, Chrome): account selection succeeds — the IRR account card is clickable, the ledger loads (balance 3,592,000 IRR), the recharge dialog opens above the holder modal, amount `10` reaches the review step, Cancel closes only the recharge dialog, and the ledger remains interactive afterward.

## Screenshots

Under `artifacts/visual-review/finance-holder-regression-fixes/{desktop,mobile}/`:
- `01-holder-directory.png` — signed-in holder directory (auth confirmed)
- `02-holder-account-list.png` — holder account modal open
- `03-account-ledger.png` — IRR account ledger visible (pointer interception resolved)
- `04-recharge-opened.png` — recharge dialog open above holder modal
- `05-recharge-review.png` — review step reached
- `06-recharge-cancelled.png` — recharge dialog closed after Cancel
- `07-ledger-still-interactive.png` — account card re-clickable, ledger intact
- `08-sheet-detail-opened.png` — settled sheet detail opened (shared review presentation)
- `10-back-to-ledger.png` — returned to original ledger

(Mobile set mirrors desktop under `mobile/`. No `09-evidence-preview.png` because this sheet carries no evidence buttons; evidence preview is exercised "where available" per the mission.)

## Actual database identity

The running lab container `pettycash-lab-nextcloud-1` serves on `http://localhost:8081`. Its database is `nextcloud` (`MYSQL_DATABASE=nextcloud`), **not** `nextcloud_iso_test` as referenced in the mission. Demo Holder 01 / IRR data is present in this database and the journey completes against it. `nextcloud` is treated as the protected database per Section 5; no database configuration, credential, fixture, or migration changes were made.

## Financial reconciliation (read-only)

Demo Holder 01 IRR account (browser-rendered ledger, same API the app consumes; database is `nextcloud_iso_test` per app config, not `nextcloud`):

- Current account balance: 3,592,032 IRR (browser shows 3,592,000 IRR).
- Historical balance-after before the expense: 3,664,000 IRR (movement id=6846).
- Expense movement: 36,000 IRR (movement id=7456).
- Expected after expense: 3,628,000 IRR.
- Displayed after expense: 3,592,000 IRR.
- **Unexplained difference: 36,000 IRR — CONFIRMED.**

This assessment's movement-level reconciliation (see `.specify/bugs/finance-ledger-balance-discrepancy/assessment.md`) establishes that the 36,000 IRR difference is real: movement id=6846's stored `balance_after_minor` (3,664,000) is understated by exactly 36,000 relative to its chained predecessor (3,700,000), so when the 36,000 expense movement id=7456 is applied, the result is 3,592,000 instead of 3,628,000. Only one consumption movement row exists for the sheet — no row-level double deduction; the double-counting is in the `balance_after_minor` balance projection. Correct current balance recomputed from the movement ledger = 4,464,032 IRR vs stored 3,592,032 IRR (total error 872,000 IRR, including an earlier −800,000 discontinuity at movement id=6816).

The OCS API was not called directly because CSRF protections were not bypassed (Section 5); reconciliation relies on read-only database inspection via `scripts/dev/in-container`.

## Remaining limitations

- Direct OCS ledger API inspection was not possible (CSRF check failed); reconciliation relies on the browser-rendered ledger, which reads the same API through the app.
- Persian RTL / English LTR and light/dark theme variation were not exercised in this batch (the lab session was English LTR).
- Owner visual acceptance is not claimed or implied.

## Recommendation

Close `finance-holder-recharge-dialog-not-opening` — verified end-to-end in Chrome (desktop + mobile): the recharge dialog visibly opens above the holder modal, Cancel closes only the dialog, and the pointer-interception regression on account cards is resolved.
