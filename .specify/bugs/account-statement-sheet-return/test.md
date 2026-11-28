# Bug Test: account-statement-sheet-return

**Slug:** `account-statement-sheet-return`  
**Feature:** `010-purchaser-account-statement`  
**Status:** Tests added, verification pending

## Regression Test Location

`tests/Frontend/Component/SheetWorkspace.spec.ts` — new describe block `workspace return origin (account-statement-sheet-return)`.

## Tests Added

| # | Test | Verifies |
|---|---|---|
| 1 | Returns to Accounts when opened from Accounts (header close) | Accounts-origin explicit Close via header button |
| 2 | Returns to Sheets when opened from Sheets (header close) | Sheets-origin explicit Close via header button |
| 3 | Falls back to Sheets on direct entry (header close) | Direct-entry fallback via header button |
| 4 | Returns to Accounts when opened from Accounts (Escape) | Keyboard dismissal (Escape) respects Accounts origin |
| 5 | Returns to Sheets when opened from Sheets (Escape) | Keyboard dismissal (Escape) respects Sheets origin |
| 6 | Returns to Accounts when opened from Accounts (scrim click) | Backdrop/backdrop dismissal respects Accounts origin |
| 7 | Returns to Sheets when opened from Sheets (scrim click) | Backdrop dismissal respects Sheets origin |
| 8 | Returns to Accounts when opened from Accounts (footer close) | Footer close button respects Accounts origin |
| 9 | Returns to Sheets when opened from Sheets (footer close) | Footer close button respects Sheets origin |
| 10 | Does not inherit stale Accounts origin when opening from Sheets later | Stale-origin isolation across sequential sheet openings |

All tests exercise the real workspace Close action (clicking `data-test="close-sheet-workspace"`, `data-test="close-sheet-workspace-footer"`, triggering Escape keydown, or clicking `data-test="sheet-workspace-scrim"`), not simulated router navigation.

## Test Setup

Tests mount `SheetListView` at the appropriate route (which renders `SheetDetailView` as the sheet-detail workspace overlay) and assert `router.currentRoute.value.name` after close. The router's `beforeEach` hook in `accountStatementSession.ts` records the entry origin during navigation.

## Additional Targeted Suites

Per the mission, the following existing suites are run as regression checks:

- `tests/Frontend/Component/SheetDetailsModal.spec.ts`
- `tests/Frontend/Component/Navigation.spec.ts`
- `tests/Frontend/Component/FinanceReview.spec.ts`
- `tests/Frontend/accountsStore.spec.ts`

## Browser Verification

E2E tests in `tests/E2E/accounts-statement.spec.ts` cover the sheet-detail round trip on official Google Chrome (desktop and mobile). The existing scenario "return from sheet restores statement context" exercises browser Back; the fix ensures Close also returns correctly.

## Verification Status

- [ ] Unit tests pass (`npx vitest run tests/Frontend/Component/SheetWorkspace.spec.ts`)
- [ ] Regression suites pass (SheetDetailsModal, Navigation, FinanceReview, accountsStore)
- [ ] `npm run typecheck` passes
- [ ] `npm run lint` passes
- [ ] `npm run stylelint` passes
- [ ] `npm run build` passes
- [ ] E2E browser tests pass on Chrome desktop and mobile
- [ ] Original product-owner reproduction passes: Accounts → Sheet Detail → Close → Accounts
