# Bug Assessment: Senior queue includes sheets with unresolved Cost Center returns

- **Slug**: senior-queue-cc-gate-not-enforced
- **Created**: 2026-12-28T20:24:50Z
- **Source**: Product owner report; no URL supplied
- **Verdict**: valid
- **Severity**: high

## Report (verbatim / summarized)

A five-transaction Cost Sheet contains two Cost Center rejections (final), one Return for Correction (non-final), and two Cost Center approvals (final). The sheet appears in the Senior Manager queue while disappearing from the Cost Center queue. The returned transaction is visible in purchaser-facing views but is read-only — the purchaser can open only its read-only detail view and cannot edit it.

Per owner D1, `specs/007-senior-manager-cost-sheet-review/spec.md` Workflow Reconciliation, `FR-007-013`, and the 001 `FR-037` amendment (recorded 2026-11-08), a sheet MUST NOT enter the Senior Manager queue until every transaction in it has a final Cost Center decision. A Return for Correction is not final. The sheet-wide gate is backend-enforced and is the only source for Senior queue inclusion.

## Symptom

A Cost Sheet containing a transaction returned for correction appears in the Senior queue. Expected: the sheet is excluded from the Senior queue until the returned transaction completes correction and receives a subsequent final Cost Center decision.

## Suspected Code Paths

- `lib/Application/Workflow/ManagementReviewService.php:1158` — `getSeniorQueue()` returns senior-stage **transactions** with no sheet-wide gate. This is the `GET /api/v1/queues/{stage}` (`review#index`) source for `stage=senior` (`appinfo/routes.php:70`).
- `lib/Application/Workflow/ManagementReviewService.php:732` — `getSeniorSheetsForManager()` computes `allTransactionsCostCenterDecided` from `ccGateUnresolved` but does **not** filter out sheets where it is `false`. Sheets with unresolved Cost Center gates (including pending Returns) remain listed. This is the `GET /api/v1/queues/senior/sheets` (`review#seniorSheets`) source (`appinfo/routes.php:60`).
- `lib/Application/Workflow/ManagementReviewService.php:595` — `getSeniorSheetForManager()` correctly computes `$allTransactionsCostCenterDecided` by iterating every sheet transaction (`hasFinalCostCenterDecision()` at `:883` treats `Decision::Return` as non-final). This is the per-sheet detail read (`review#seniorSheet`, `:57`), not the queue listing — it answers whether a specific sheet may be read, not whether it appears in the queue.
- `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:200` — `seniorSheetListRows()` correctly computes `ccGateUnresolved` at SQL level over every sheet transaction, counting rows with no CC decision, a CC `Return`, or an awaiting-purchaser-correction state as unresolved (`:294-299`). The projection is correct; the service layer does not consume it as an inclusion filter.

## Root Cause Hypothesis

**Confirmed (high confidence):** The sheet-wide Cost Center completion gate is computed but not enforced as an inclusion criterion for Senior queue inclusion.

- `getSeniorQueue()` (`ManagementReviewService.php:1158`) returns per-transaction senior-stage items with no sheet-wide gate whatsoever. Any transaction at the Senior stage appears regardless of its sheet's CC state.
- `getSeniorSheetsForManager()` (`ManagementReviewService.php:732`) computes `allTransactionsCostCenterDecided` (`:781`) and `reviewStatus` (`:772`) but contains no `continue` or filter that excludes sheets where `ccGateUnresolved !== 0`. The only exclusion is `$awaitingSenior === 0 && $decidedBySenior === 0` (`:760`), which skips sheets with no senior-scoped activity — not sheets with unresolved CC gates.

## Confirmed Root Cause

The sheet-wide CC-completion gate is **not enforced for Senior queue inclusion**. `getSeniorSheetsForManager()` lists sheets whose `allTransactionsCostCenterDecided` is `false`, and `getSeniorQueue()` returns senior-stage transactions without consulting the gate at all.

## Evidence

Source-verified:
- `ManagementReviewService.php:732-828` — `getSeniorSheetsForManager()` builds aggregates for every candidate sheet, sets `allTransactionsCostCenterDecided` from `ccGateUnresolved === 0`, but never filters by it.
- `ManagementReviewService.php:1158-1177` — `getSeniorQueue()` returns `findByCostCenterIds($managedCostCenterIds, WorkflowStage::Senior)` through `paginateUniqueQueue()` with no sheet aggregation or gate check.
- `DbExpenseTransactionRepository.php:200-321` — `seniorSheetListRows()` correctly computes `ccGateUnresolved` at SQL level over all sheet transactions.

Test evidence:
- `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php:560-616` (`testAMixedSheetWithAnIncompleteCostCenterDecisionIsNeverReportedCompleted`): a sheet with one transaction at Finance (CC-decided + Senior-decided) and a sibling still awaiting Cost Center stays listed with `allTransactionsCostCenterDecided === false` and `reviewStatus === PENDING_REVIEW`. The test asserts the sheet is listed (`assertNotNull($item)` at line 587) — current behavior is to list, not exclude.
- `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php:540-558` (`testASheetWithASiblingStillAwaitingCostCenterIsNotCompletedButStaysListed`): same pattern — sheet with unresolved CC gate remains listed.

No test asserts that a sheet with an unresolved CC gate (including a pending Return for Correction) is **excluded** from `getSeniorSheetsForManager()` or `getSeniorQueue()`. The gate flag is asserted as a payload field but never as an inclusion filter.

## Comparison with Existing Assessment: returns-queue-correction-authorization-projection

The existing assessment (`.specify/bugs/returns-queue-correction-authorization-projection/assessment.md`) covers the purchaser Returns Queue: the Correct action is never visible because `GET /returns` uses `TransactionPayloadFormatter::summary()` which omits `allowedActions`, and `allowedActions` on `TransactionSummary` is not authorized by FR-012-083.

**Material discrepancies with the reported purchaser read-only symptom:**

1. **Different symptom.** The existing assessment addresses the missing *Correct action button* on purchaser return rows (frontend gating on missing `allowedActions.canCorrect`). The reported symptom here is that the returned transaction is visible but **read-only** — the purchaser can open only a read-only detail view and cannot edit it. The existing assessment does not address the edit/lock restriction on returned transactions.

2. **Different surface.** The existing assessment concerns `GET /returns` (purchaser Returns Queue). The reported Senior queue inclusion concerns `GET /queues/senior` and `GET /queues/senior/sheets` (Senior Manager queue). They are distinct endpoints, roles, and features (Feature 012 vs Feature 007).

3. **Different root cause.** The existing assessment's root cause is a missing contract field (`allowedActions` on `TransactionSummary`) not projected by `summary()` and not authorized by FR-012-083. The reported issue's root cause is the unenforced sheet-wide CC gate in `getSeniorSheetsForManager()` / `getSeniorQueue()`.

4. **No overlap in proposed remediation.** The existing assessment proposes adding `allowedActions` to `TransactionSummary` on `GET /returns` (awaiting owner authorization under FR-012-083). That change would not affect Senior queue inclusion.

The existing assessment does not cover the purchaser's inability to edit returned transactions, nor the Senior queue gate failure. It is not a match for this defect and should not be updated for it.

## Matching Bug Assessment

None found. The closest existing assessment is `senior-queue-load-error` (HTTP 500 on `GET /queues/senior/sheets` due to `FINANCE_REVIEW` not being a valid `SheetStatus` enum value) — a different defect, different symptom, different root cause. No assessment exists for unenforced sheet-wide CC gate inclusion in the Senior queue.

## Severity and Rationale

**High.** The Senior Manager queue is the entry point to the Senior review journey (Feature 007 User Story 1, P1). A sheet with an unresolved Cost Center return appearing in the Senior queue violates owner D1 and `FR-007-013` / `001 FR-037` amendment. It exposes a sheet for Senior review before its Cost Center review is complete, potentially allowing Senior decisions on a sheet that should not yet be Senior-eligible.

## Proposed Remediation (NOT authorized by this assessment)

Enforce the gate as an inclusion filter in `getSeniorSheetsForManager()`: exclude (or mark ineligible) any sheet where `allTransactionsCostCenterDecided` is `false`, so sheets with pending Returns for Correction do not appear in the Senior queue. `getSeniorQueue()` should likewise not be used as a sheet-eligible source without sheet-wide gate proof. This requires separate owner backend authorization; this assessment does not implement it.

## Files Likely to Change (after authorization)

- `lib/Application/Workflow/ManagementReviewService.php` — `getSeniorSheetsForManager()` (`:732`) and/or `getSeniorQueue()` (`:1158`)
- `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php` — add exclusion assertion for sheets with unresolved CC gates including pending Returns

## Risks

- **Financial**: none directly — no data is mutated by a read, but unauthorized Senior exposure of incomplete sheets could lead to premature Senior decisions.
- **Authorization**: none — endpoints are already scoped to active `SENIOR_MANAGER` assignments.
- **Data integrity**: none — no writes occur.

## Implementation Gate

This Feature 007 assessment **does not itself authorize implementation of the backend gate.** The sheet-wide Senior queue-visibility gate is owner-confirmed (D1, recorded 2026-11-08) as a narrow amendment to `001 FR-037`, and the bounded backend batch remains separately governed and authorized. Implementation of `getSeniorSheetsForManager()` gate enforcement or any `getSeniorQueue()` change requires that separate authorization before any code, contract, test, or spec change.

## Git State

Working tree is clean (`git status --short` empty). Branch: `main`. No application code, test, spec, contract, or database changes were made. This assessment writes only `.specify/bugs/senior-queue-cc-gate-not-enforced/assessment.md`.

## Code Intelligence

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`ManagementReviewService.php`, `DbExpenseTransactionRepository.php`, `ReviewController.php`, `appinfo/routes.php`, `SeniorManagerSheetReviewTest.php`, `specs/007-senior-manager-cost-sheet-review/spec.md`, `specs/001-pettycash-v1-core/spec.md` FR-037 amendment); tests=inspected (integration test confirms current list-not-exclude behavior; no execution performed); runtime=not reproduced.