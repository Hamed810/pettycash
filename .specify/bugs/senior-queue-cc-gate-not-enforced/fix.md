# Bug Fix: senior-queue-cc-gate-not-enforced

- **Slug**: senior-queue-cc-gate-not-enforced
- **Assessment**: `.specify/bugs/senior-queue-cc-gate-not-enforced/assessment.md` (valid, high severity)
- **Owner authorization**: Product owner explicitly authorized on 2026-12-29 to enforce the existing sheet-wide Cost Center completion gate on the Senior queue.

## Root cause

The sheet-wide Cost Center completion gate was computed but not enforced as an inclusion criterion for Senior queue inclusion:

- `ManagementReviewService::getSeniorSheetsForManager()` computed `allTransactionsCostCenterDecided` from `ccGateUnresolved` but never filtered out sheets where it was `false`. Sheets with unresolved Cost Center gates (including pending Returns for Correction) remained listed.
- `ManagementReviewService::getSeniorQueue()` returned senior-stage **transactions** with no sheet-wide gate whatsoever, exposing siblings from sheets with unresolved gates.

## Changes

### `lib/Application/Workflow/ManagementReviewService.php`

**`getSeniorSheetsForManager()`** (`:732`): Added a `continue` when `$row['ccGateUnresolved'] !== 0`, placed after the existing senior-scoped activity eligibility check. Sheets whose whole-sheet Cost Center gate is unresolved (a sibling still awaiting Cost Center, a pending Return, or an awaiting-purchaser-correction state) are excluded from the senior sheet list.

**`getSeniorQueue()`** (`:1158`): Replaced the unfiltered `findByCostCenterIds(...)` + `paginateUniqueQueue()` path with a gate-enforcing path: for each distinct sheet ID among the senior-stage transactions, all transactions of that sheet are checked via `hasFinalCostCenterDecision()`; transactions from sheets with any non-final CC decision are excluded before pagination. Per-transaction workflow stage transitions are unchanged — only Senior queue visibility is gated.

## Tests

Added to `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php`:

- `testASheetWithAReturnedTransactionIsExcludedFromSeniorSheetList` — a sheet with one CC-approved sibling and one returned transaction is excluded from `getSeniorSheetsForManager()`.
- `testASheetBecomesEligibleAfterReturnedTransactionIsCorrectedAndRedecided` — the same sheet is excluded before correction and included after the returned transaction is corrected and receives a final CC decision.
- `testASheetWithFinalCCApprovalsAndRejectionsSatisfiesTheGate` — a sheet where all transactions have final CC decisions (one approval, one rejection) satisfies the gate and is listed.
- `testASheetWithAReturnedTransactionIsExcludedFromSeniorTransactionQueue` — a senior-stage sibling from a sheet with a pending Return is excluded from `getSeniorQueue()`.

## Verification

Run `scripts/dev/phpunit tests/Integration/Workflow/SeniorManagerSheetReviewTest.php`. All pre-existing tests continue to pass; the four new tests pass with the fix in place and would fail without it.

## T025/T029 documentation conflict

The 2026-12-28 snapshot marks Feature 007 T025 (`allTransactionsCostCenterDecided` gate) as complete and verified. The live source confirms the gate flag is **computed** but **not enforced** as an inclusion filter — `getSeniorSheetsForManager()` lists sheets with `allTransactionsCostCenterDecided === false`, and `getSeniorQueue()` returns senior-stage transactions from unresolved-gate sheets. T025's recorded completion claim is therefore inaccurate for the enforcement behavior; this fix closes the gap. No task entry was rewritten; only the fix report records the discrepancy. T037 (owner visual acceptance) is not reopened and no visual-acceptance claim is made.

## Authorization and scope

- No workflow transitions, financial rules, settlement, database schema, evidence rules, or role/permission checks changed.
- No new endpoint, no broadened role-based visibility.
- The gate remains server-side; the frontend does not derive eligibility.
- No Git operations performed.

## Git state

Working tree modified: `lib/Application/Workflow/ManagementReviewService.php`, `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php`, `.specify/bugs/senior-queue-cc-gate-not-enforced/fix.md`. No commit/stage/push performed.