# Bug Assessment: account-statement-sheet-return

**Slug:** `account-statement-sheet-return`  
**Feature:** `010-purchaser-account-statement`  
**Affected tasks:** T040-T042  
**Status:** Confirmed defect

## Observed Behavior

1. Open the purchaser Accounts page.
2. Click an authorized Cost Sheet title in the statement.
3. The Sheet Detail workspace opens correctly.
4. Close the workspace.
5. The application navigates to the Sheets list instead of returning to Accounts.

## Expected Behavior

Closing the Sheet Detail workspace must return to the originating context:

| Entry origin | Close destination |
|---|---|
| Accounts | Accounts |
| Sheets list | Sheets list |
| Direct entry (no valid origin) | Sheets list |

## Root Cause

`src/views/sheets/SheetDetailView.vue:347` — `requestClose()` unconditionally calls `router.push({ name: 'sheets' })`:

```ts
void router.push({ name: 'sheets' }).catch(() => undefined)
```

It does not consult the account-statement return context. The `accountStatementSession.ts` module already tracks whether an arrival at Accounts is a return from sheet-detail (`installStatementReturnTracking`, `isReturningToStatement`), and `AccountView.vue` already captures/restores statement context on mount/unmount. However, `SheetDetailView.requestClose()` never checks the origin, so it always routes to the Sheets list.

## Existing Mechanisms (preserved, not modified)

- `src/utils/accountStatementSession.ts` — router-tracked statement return context; `isReturningToStatement()`, `rememberStatementContext()`, `takeStatementContext()` already exist and are wired in `src/router/index.ts:126`.
- `src/views/accounts/AccountView.vue` — captures context on `onBeforeUnmount`, restores + refetches on `onMounted`.
- `src/router/index.ts` — `installStatementReturnTracking(router)` already installed.

## Affected Dismissal Mechanisms

All paths through `requestClose()`:

- Header close button (`data-test="close-sheet-workspace"`)
- Footer close button (`data-test="close-sheet-workspace-footer"`)
- Escape key (`onDialogKeydown` → `requestClose()`)
- Workspace backdrop/scrim click (`@click="requestClose"` on the scrim div)

All currently route to `sheets` regardless of origin.

## Verification Gap

Previous automated navigation verification did not catch this because it did not exercise the real workspace Close action from an Accounts origin. The product owner observed the failure in the running application after US5.

## Safety Boundaries

The fix is confined to origin-aware close/navigation behavior in `SheetDetailView.requestClose()` and the companion origin tracking in `accountStatementSession.ts`. No changes to:

- Sheet Detail appearance or layout
- Transaction editing or nested-dialog behavior
- Financial calculations
- Posting or settlement rules
- Account or sheet authorization
- API contracts
- Database schemas
- Unrelated views
- Feature 008 or Feature 009
- `.specify/feature.json`
