# Bug Fix: account-statement-sheet-return

**Slug:** `account-statement-sheet-return`  
**Feature:** `010-purchaser-account-statement`  
**Status:** Fix implemented, verification pending

## Changes

### 1. `src/utils/accountStatementSession.ts`

Added sheet-detail origin tracking so `requestClose()` can distinguish an Accounts-originated sheet visit from a Sheets-list-originated or direct-entry visit.

- Added module-level `sheetDetailOrigin: 'accounts' | null = null` (line 37).
- Extended `installStatementReturnTracking()` router `beforeEach` hook (lines 63-68) to record `sheetDetailOrigin = 'accounts'` when entering `sheet-detail` from `accounts`, and `null` otherwise. Origin is only set when `from.name !== 'sheet-detail'` so internal sheet-detail navigation (e.g. transaction surface) does not reset it.
- Exported `isSheetDetailFromAccounts()` (lines 77-80) to read the current origin.
- Extended `resetStatementSession()` (line 118) to reset `sheetDetailOrigin = null`.

### 2. `src/views/sheets/SheetDetailView.vue`

- Added import of `isSheetDetailFromAccounts` from `@/utils/accountStatementSession` (line 3).
- Modified `requestClose()` (lines 341-356) to route based on origin:
  - `isSheetDetailFromAccounts() === true` → `router.push({ name: 'accounts' })`
  - Otherwise → `router.push({ name: 'sheets' })` (existing fallback)

All dismissal mechanisms (header close, footer close, Escape, scrim/backdrop click) go through `requestClose()`, so all respect the origin.

## Navigation Behavior After Fix

| Entry origin | Close destination | Mechanism |
|---|---|---|
| Accounts | Accounts | `requestClose()` → `router.push({ name: 'accounts' })` |
| Sheets list | Sheets list | `requestClose()` → `router.push({ name: 'sheets' })` (unchanged) |
| Direct entry | Sheets list | `requestClose()` → `router.push({ name: 'sheets' })` (unchanged fallback) |

Browser Back from sheet-detail naturally returns to the previous history entry (Accounts or Sheets) because `router.push()` is used (not `replace`).

## Return-Context Restoration

When closing from Accounts, navigation to `accounts` triggers the existing `installStatementReturnTracking` hook (`returning = true`), which causes `AccountView.onMounted` to call `accountStore.restoreStatementContext()` (restoring selected account, filters, page) and refetch authoritative balances and movements. Scroll position is restored via the existing `restoreScrollOffset()` call in `AccountView.vue:359-360`.

## Stale-Origin Isolation

`sheetDetailOrigin` is only set when entering `sheet-detail` from a non-`sheet-detail` route. A later sheet opening from the Sheets list resets it to `null`, so an unrelated sheet opening never inherits a stale Accounts origin.

## Files Not Modified

- `SheetDetailView.vue` appearance, layout, tabs, transaction surface, deletion dialog, readiness, history, or any behavior other than `requestClose()` navigation destination.
- `AccountView.vue`, `SheetListView.vue`, `sheetListSession.ts`, `router/index.ts` (no changes needed).
- All PHP/backend, contract, schema, and financial code.
