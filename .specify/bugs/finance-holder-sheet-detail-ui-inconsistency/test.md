# Bug Test: finance-holder-sheet-detail-ui-inconsistency

- **Slug**: `finance-holder-sheet-detail-ui-inconsistency`
- **Tested**: 2026-12-02
- **Owner visual acceptance**: approved 2026-12-03
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Owner acceptance and closure (2026-12-03)

The product owner explicitly approved the implemented Finance Holder
completed-sheet presentation on **2026-12-03** after inspecting the actual
application. This is the terminal bug record; the earlier
pending-owner-review status lines in `assessment.md` and `fix.md` are
retained as historical snapshots.

| Acceptance item | Recorded status |
|-----------------|-----------------|
| Owner visual acceptance | **Approved** — 2026-12-03, after inspecting the actual application |
| Actual shared modal and transaction component reuse | **Accepted** — `SheetDetailsModal`, `TransactionReviewCard`, `TransactionInlineDetail`, `SheetApprovalsSummary`, and `EvidencePreview` |
| Targeted automated verification | **175 tests passed** across the seven affected suites (2026-12-02 evidence) |
| Chrome desktop and mobile verification | **Passed** — official Google Chrome (`channel: 'chrome'`), desktop and Pixel 7 mobile journeys |
| Read-only network behavior | **Verified** — zero PettyCash OCS `POST`/`PUT`/`PATCH`/`DELETE` requests during the completed-sheet journey |
| Persian RTL and theme variation | **Not exercised** — the live acceptance session was English LTR |
| Five fixture-dependent Finance Manager E2E failures | **Unresolved** — hardcoded fixture rows are absent from the running lab; not a shared-modal failure |
| Existing `RechargeDialog` unhandled rejection | **Unresolved** — pre-existing and unrelated to this bug |
| Embedded PDF rendering in headless Chrome | **Limitation** — the browser reports a content-block notice; the preview shell, layering, and navigation were verified |

### Terminal status rationale

The installed Bug Test criteria are met: all critical checks for this bug
passed, and the original symptom no longer reproduces in the actual
application as confirmed by the product owner.

- The owner accepted the actual shared modal and transaction components,
  not an independent completed-sheet layout.
- The completed status renders through the canonical
  `sheets.status.completed` /
  `sheets.status.completed_with_rejections` labels; the previous `Active`
  label is gone.
- Desktop and mobile Chrome journeys passed, including the shared inline
  detail, approvals, overview, history, ledger preservation, focus
  restoration, and evidence layering.
- The browser journey recorded zero PettyCash mutation requests.
- The five Finance Manager E2E failures occur because that separate suite
  hardcodes completed-sheet fixture rows that are absent from the running
  lab. They fail before exercising the completed surface; the same
  surface passed in the holder and direct-URL Chrome journeys and was
  accepted by the owner. They remain recorded as unresolved.
- The `RechargeDialog` unhandled rejection is a pre-existing unrelated
  teardown issue and does not affect this bug.
- Persian RTL and light/dark theme variation remain unexercised and are
  recorded as a residual verification gap, not as a failure of this bug.

No application source, fixture, financial record, specification, API
contract, or database schema was changed during this documentation-only
closure. No successful test was re-run. The implementation was not
reopened.

`finance-ledger-balance-discrepancy` remains open and deferred. The
Dashboard redesign remains deferred.

---

## Reopened verification — shared-modal reuse (2026-12-02)

> **Historical snapshot (2026-12-02).** Owner visual acceptance was
> pending when these checks were run; it was approved on 2026-12-03 and
> is recorded in the terminal section above.

The owner reopened the bug because the first fix verified an independent
card layout rather than reuse of the actual management-review modal. This
section records the reopened implementation's verification. The report
below is the historical first verification and is superseded for the
presentation requirement.

### Checks actually run

| Check | Command / action | Result |
|-------|------------------|--------|
| Sheet-detail component | `npx vitest run tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts` | 12 passed |
| Holder/ledger context | `npx vitest run tests/Frontend/Component/Finance/HolderAccountList.spec.ts` | 12 passed |
| Shared shell | `npx vitest run tests/Frontend/Component/SheetDetailsModal.spec.ts` | 46 passed |
| Shared card/approvals/evidence | `npx vitest run tests/Frontend/Component/TransactionReviewCard.spec.ts tests/Frontend/Component/SheetApprovalsSummary.spec.ts tests/Frontend/Component/EvidencePreview.spec.ts` | 90 passed |
| Combined targeted suites | `npx vitest run` on the seven affected suites | 175 passed across 7 files |
| Finance component directory | `npx vitest run tests/Frontend/Component/Finance` | 206 tests passed across 11 files; one pre-existing unrelated unhandled rejection remains in `RechargeDialog.spec.ts` (`BalanceAmount` null during teardown) |
| Typecheck | `npx vue-tsc --noEmit` | clean |
| Lint | `npm run lint` | exit 0; 0 errors, 1001 pre-existing warnings |
| Stylelint | `npm run stylelint` | clean |
| Build | `npm run build` | succeeded (`✓ built in 11.26s` on the final run) |
| Chrome desktop journey | `npx playwright test --project=chrome-desktop tests/E2E/finance-holder-browser-verify.spec.ts` | pass |
| Chrome mobile journey | `npx playwright test --project=chrome-mobile tests/E2E/finance-holder-browser-verify.spec.ts` | pass |
| Direct-URL Chrome detail | `npx playwright test --project=chrome-desktop tests/E2E/finance-holder-screenshot.spec.ts --grep "completed-sheet detail"` | pass |
| Finance-manager scenarios 6–8 | `npx playwright test --project=chrome-desktop tests/E2E/finance-manager.spec.ts --grep "Scenario (6\|7\|8)"` | 4 passed, 5 failed — the running lab does not contain the hardcoded `e2e00000-0000-4000-8000-000000000013/…014` fixture rows; the completed list serves the demo completed sheets. Not a shared-modal selector failure; the same selectors pass in the holder and direct-URL journeys. |

All browser evidence uses official Google Chrome
(`browserName: 'chromium', channel: 'chrome'`).

### What the browser journey proves

- The shared `sheet-details-modal` is visible and is the actual
  `SheetDetailsModal`; the holder modal and `account-ledger-table` remain
  mounted behind it.
- The computed shared-modal `z-index` is greater than the holder modal's;
  the evidence preview renders inside the shared layer above it.
- Shared `transaction-review-card-*` cards render with completed
  approved/rejected status; expanding one shows the shared inline detail
  with Cost Center, Senior, and Finance decisions and no decide bar.
- The Approvals tab renders the shared `SheetApprovalsSummary`; History
  renders the established honest unavailable state.
- Overview shows the aggregate posted amount and posting count once, with
  the completion date; mobile shows all six values in a compact stack.
- The shared dialog uses the full mobile frame at 412px and resets each
  tab's scroll position on switch.
- Closing returns to the mounted ledger and restores focus to the
  originating `ledger-sheet-link`.
- The journey records every PettyCash OCS `POST`/`PUT`/`PATCH`/`DELETE`
  request and asserts the list is empty (no mutation request).
- The completed status is rendered through the canonical
  `sheets.status.completed` / `sheets.status.completed_with_rejections`
  labels; `financeAccounts.status.active` does not appear.

### Screenshots

Under `artifacts/visual-review/finance-holder-shared-sheet-modal/`:

- `desktop/08-sheet-detail-opened.png` — shared modal, header, completed
  status, shared transaction cards.
- `desktop/09-expanded-decisions.png` — shared inline detail with the
  three stage decisions and no mutation controls.
- `desktop/10-overview.png` — counts, aggregate posted amount once,
  posting count, completion date.
- `desktop/10b-approvals.png` — shared `SheetApprovalsSummary` with the
  honest unavailable stage aggregates.
- `desktop/10c-history.png` — established history-unavailable state.
- `desktop/12-back-to-ledger.png` — ledger restored after close.
- `mobile/08-sheet-detail-opened.png`, `mobile/09-expanded-decisions.png`,
  `mobile/10-overview.png`, `mobile/10b-approvals.png`,
  `mobile/10c-history.png`, `mobile/12-back-to-ledger.png` — mobile
  emulation in Chrome; the 412px frame, all overview values, and the
  shared Approvals/History tabs are visible.
- `04-shared-sheet-detail-dialog.png`, `05-evidence-preview.png`,
  `06-back-to-list.png` — direct-URL route and evidence layering.
- `desktop/01`–`07` and `mobile/01`–`07` — holder directory, accounts,
  ledger, recharge open/review/cancel, and ledger interactivity.

The evidence preview screenshot shows the shared preview layer above the
sheet modal; the embedded PDF document itself reports a browser
content-block notice in headless Chrome, which is outside this
presentation fix.

### Limitations

- Owner visual acceptance is not claimed; the screenshots are submitted
  for owner review.
- Persian RTL and light/dark theme variation were not exercised in this
  batch; the lab session was English LTR.
- The finance-manager fixture-dependent scenarios 6–8 fail because their
  hardcoded completed-sheet fixture is absent from the running lab; no
  fixture, database, or seed change was made.
- The pre-existing `RechargeDialog.spec.ts` unhandled rejection is
  unrelated to this fix and was not modified.

---

## Historical first verification (superseded)

## Summary

The settled-sheet detail now renders the shared read-only review presentation in Chrome (desktop + mobile): compact identifiers, sheet-level aggregate posted amount (36,000 IRR) and posting count once, shared `SettlementLabel` / `ReviewStageMarkers` outcomes per transaction, evidence preview where available, no mutation controls, and closing restores the original ledger. Previously marked `partial` because the mandatory browser reproduction could not be exercised; that evidence is now complete, so the bug is `verified`. The pointer-interception regression on account cards (tracked under `finance-holder-recharge-dialog-not-opening`) that previously blocked reaching the ledger is corrected in `HolderAccountList.vue`.

## Resolution path

Slug resolved by interactive disambiguation; `BUG_DIR = .specify/bugs/finance-holder-sheet-detail-ui-inconsistency`. Existing `test.md` (the prior blocked report) overwrote with this browser-verified report, preserving the historical unit-test findings below.

## Pre-execution (extension hooks)

`.specify/extensions.yml` exists with `installed: ["bug"]` and `hooks: {}` (no `before_bug_test` / `after_bug_test` hooks registered). No hooks executed.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Unit tests (sheet detail) | `npx vitest run tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts` | pass | 14 passed (11 pre-existing + 3 `finance-holder-sheet-detail-ui-inconsistency` regression tests: compact identifiers, sheet-level posted amount once, settlement labels). |
| Unit tests (recharge) | `npx vitest run tests/Frontend/Component/Finance/RechargeDialog.spec.ts` | pass | 16 passed (regression guard; unaffected by sheet-detail fix). |
| Unit tests (holder list) | `npx vitest run tests/Frontend/Component/Finance/HolderAccountList.spec.ts` | pass | 13 passed including 2 new pointer-events regression tests. |
| Typecheck | `npx vue-tsc --noEmit` | pass | Clean. |
| Lint | `npx eslint src tests/Frontend` | pass | 0 errors (pre-existing warnings only). |
| Stylelint | `npx stylelint 'src/**/*.{css,scss,vue}'` | pass | Clean. |
| Build | `npm run build` | pass | `✓ built in 13.86s`. |
| Browser reproduction (desktop) | Playwright `finance-holder-browser-verify.spec.ts`, `chrome-desktop`, `channel: 'chrome'` | pass | Signed-in journey reaches the settled sheet detail; verifies read-only presentation, decisions, settlement info, close → back to ledger. |
| Browser reproduction (mobile) | Same spec, `chrome-mobile` (Pixel 7) | pass | Same journey on mobile viewport; separate screenshot set. |

## Output Excerpts

Sheet-detail suite:
```
✓ tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts (14 tests)
```

Browser journey (Playwright, Chrome): account selection succeeds (pointer-interception regression fixed), IRR ledger loads, settled sheet detail opens. The detail renders:
- `CompactIdentifier` references (sheet + per-transaction)
- Sheet-level posted amount `36,000 IRR` and posting count rendered once (shared `BalanceAmount`)
- `settlement-label-settled` and `settlement-label-rejected` via shared `SettlementLabel`
- Per-transaction decisions via `ReviewStageMarkers` (`completed-tx-stage-*`)
- Balance-after `3,592,000 IRR`
- Close (`completed-sheet-close`) returns to the original account ledger

No obsolete `.completed-sheet-detail__cell--outcome` / `.completed-sheet-detail__cell--decision` table cells remain (the assessment's overlapping-table defect is gone).

## Screenshots

Under `artifacts/visual-review/finance-holder-regression-fixes/{desktop,mobile}/`:
- `01-holder-directory.png` — signed-in holder directory (auth confirmed)
- `02-holder-account-list.png` — holder account modal open
- `03-account-ledger.png` — IRR account ledger visible
- `04-recharge-opened.png` — recharge dialog open above holder modal
- `05-recharge-review.png` — review step reached
- `06-recharge-cancelled.png` — recharge dialog closed after Cancel
- `07-ledger-still-interactive.png` — account card re-clickable, ledger intact
- `08-sheet-detail-opened.png` — settled sheet detail opened (shared read-only presentation)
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

Close `finance-holder-sheet-detail-ui-inconsistency` — verified end-to-end in Chrome (desktop + mobile): the settled-sheet detail now uses the shared read-only review presentation with compact identifiers, sheet-level aggregate once, actual decisions, no mutation controls, and correct ledger-context restoration. The overlapping-table defect from the assessment no longer reproduces.
