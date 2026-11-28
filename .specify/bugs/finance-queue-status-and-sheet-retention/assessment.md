# Bug Assessment: Finance queue misclassifies completion and drops decided sheets

- **Slug**: finance-queue-status-and-sheet-retention
- **Created**: 2026-11-26
- **Source**: pasted report (owner-reported Finance queue defects against `Workflow Sheet 06`, prefix `deeab836`)
- **Verdict**: valid
- **Severity**: high

## Severity rationale

Defect A makes the Finance queue report zero sheets needing attention and zero transactions to review while sheets that genuinely require Finance decisions sit in the `Review completed` tab and the `Awaiting your decision` tab is empty. That directly hides work a Finance officer is authorized and expected to decide. Defect B makes previously Finance-visible sheets disappear once their transactions are decided or returned, so there is no discoverable record of Finance-handled sheets in the Finance workspace. Both defects sit at the Finance authorization boundary and distort the reviewer's view of pending vs. resolved work.

No URL was supplied, so the URL trust policy did not apply and nothing was fetched.

## Defect A — Incorrect Finance completion classification

### Confirmed observed behavior

- Finance queue summary cards show `Sheets needing attention: 0` and `Transactions to review: 0`.
- Every Finance-visible sheet is labelled `Review completed`; the `Awaiting your decision` tab is empty.
- Opening one of those sheets (`Workflow Sheet 06`, prefix `deeab836`) shows 23 finance-visible transactions, 0 of 23 decided, senior-approved, Finance stage undecided, with Finance Approve/Reject/Return actions available.

This is a direct contradiction between the Finance queue and its review modal.

### Expected behavior

- Sheets with at least one transaction that still requires a Finance decision appear in the `Awaiting your decision` tab and are counted in `awaitingSheetCount` / `awaitingTransactionCount`.
- Sheets whose active-revision transactions are all finally decided (approved/rejected) appear as `Review completed`.
- The Status column badge, sorting, and returned-transaction indicator reflect actual Finance decisions, not a status no code path produces.

### Applicable requirement IDs

- FR-009-003, FR-009-004, FR-009-007, FR-009-008, FR-009-009
- FR-009-033 (exactly two primary statuses: `Awaiting your decision` / `Review completed`)
- FR-009-034 (returned-transaction secondary indicator)
- 001 FR-033, FR-036, FR-037, FR-038, FR-039, FR-040

### Root cause (confirmed implementation defect)

The Finance queue frontend classifies "Finance action required" using the predicate `tx.status === 'AWAITING_FINANCE_REVIEW'`. That status is produced by **no code path**. The actual Finance-eligible statuses are `SENIOR_APPROVED` and `SENIOR_REJECTED` at the `Finance` stage.

`ExpenseTransaction::applyDecision()` (`lib/Domain/Expense/ExpenseTransaction.php:114-191`) sets `TransactionStatus::SeniorApproved` or `TransactionStatus::SeniorRejected` with stage `WorkflowStage::Finance` on a senior decision. It never sets `AwaitingFinanceReview`.

`DbExpenseTransactionRepository::findForFinanceQueue()` (`lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:337-367`) selects `current_stage = Finance` AND `current_status IN (SENIOR_APPROVED, SENIOR_REJECTED)`. Its own comments confirm these are the actual Finance-reachable statuses.

`TransactionStatus` enum (`lib/Domain/Workflow/TransactionStatus.php`) declares `AwaitingFinanceReview = 'AWAITING_FINANCE_REVIEW'` but nothing transitions a transaction into it.

Because `tx.status === 'AWAITING_FINANCE_REVIEW'` never matches a finance-visible transaction:

- `awaitingSheetCount` (`FinanceQueueView.vue:375-379`) → always 0.
- `awaitingTransactionCount` (`:382-385`) → always 0.
- `visibleSheets` / `statusOf` (`:417-446`) classifies every sheet as `REVIEW_COMPLETED` → `Review completed` tab fills, `Awaiting your decision` tab stays empty.
- `sheetSortAccess` (`:518-528`) sorts all sheets by `REVIEW_COMPLETED`.
- Status badge (`:600-614`) renders `success`/`Review completed` for every row.
- `spanReturnedIndicator` (`:620-632`) skips every transaction (`tx.status !== 'AWAITING_FINANCE_REVIEW' continue`), so the returned-transaction indicator never appears.

This is a confirmed implementation defect, not a specification gap. The frontend predicate contradicts the server-authoritative Finance-eligible statuses.

### Frontend/backend/contract impact

Frontend only. The backend contract (`GET /queues/finance` → `findForFinanceQueue`) already returns the correct statuses (`SENIOR_APPROVED`, `SENIOR_REJECTED`). No API contract, database, or workflow change is needed for Defect A.

### Requirement conflicts or gaps

None. FR-009-033's two-status contract is satisfied once the predicate matches the real statuses. No specification amendment is required for Defect A.

### Proposed minimal remediation

Replace `tx.status === 'AWAITING_FINANCE_REVIEW'` with a Finance-pending classification that recognizes `SENIOR_APPROVED` and `SENIOR_REJECTED` at the Finance stage as "Finance action required," in all six locations:

- `FinanceQueueView.vue:375-379` (`awaitingSheetCount`)
- `FinanceQueueView.vue:382-385` (`awaitingTransactionCount`)
- `FinanceQueueView.vue:431-434` (`statusOf`)
- `FinanceQueueView.vue:518-528` (`sheetSortAccess`)
- `FinanceQueueView.vue:600-614` (Status badge variant/label)
- `FinanceQueueView.vue:620-632` (`spanReturnedIndicator`)

The classification helper should be centralized (one `isFinancePending(tx)` predicate) so the six sites cannot drift again. `financeCardDecided()` (`:756-760`) already correctly reads actual FINANCE decisions from `latestDecision`/detail decisions and is not part of this defect.

### Required regression coverage

- Senior-approved pending Finance review: sheet counts as awaiting, badge `Awaiting your decision`.
- Senior-rejected pending Finance review: sheet counts as awaiting, badge `Awaiting your decision`; Approve not offered (FR-039).
- Partially decided sheets: counted as awaiting while any active revision lacks a Finance decision.
- Fully decided sheets: `Review completed`, excluded from awaiting counts.
- Returned sheets: returned-transaction secondary indicator shown; not treated as terminal.
- Active vs. superseded revisions: decisions on superseded revisions must not be read as decisions on the current active revision.
- Refresh and page reload: counts and tab membership stable.
- Correct statistics and tab membership.
- Unchanged authorization and Finance decision permissions.

### Product owner decision needed

No for Defect A.

### Risks to financial and authorization boundaries

None — the fix only reclassifies already-visible, authorized Finance transactions; it exposes no new transaction, evidence, purchaser, or decision data.

---

## Defect B — Sheets disappear after Finance decisions

### Confirmed observed behavior

Sheets disappear from the Finance queue after their Finance-visible transactions are decided (Approved/Rejected) or returned for correction. The owner expects previously Finance-visible sheets to remain discoverable in the Finance workspace, including after Finance decisions and returns.

### Expected behavior

Per the owner's proposed matrix (spec `FR-009-033`/`FR-009-034` area, not yet a ratified amendment):

| Sheet state | All sheets | Awaiting your decision | Review completed |
|---|---|---|---|
| At least one current Finance action required | Yes | Yes | No |
| Partially Finance-decided, pending work remains | Yes | Yes | No |
| All active revisions finally approved/rejected | Yes | No | Yes |
| Returned, awaiting purchaser correction, no other pending Finance action | Yes | No | No |
| Corrected, eligible for Finance review again | Yes | Yes | No |

So a decided/returned sheet must remain in **All sheets** even when it is no longer in Pending or Completed.

### Applicable requirement IDs

- FR-009-033 (exactly two primary statuses; currently no third status for returned/awaiting-correction sheets)
- FR-009-034 (returned-transaction secondary indicator only)
- FR-009-028 (aggregate disclosure only; no history widening)
- FR-009-023, FR-009-024 (Finance authorization unchanged; no Feature 008 reuse)
- 001 FR-033, FR-036, FR-037, FR-038, FR-039, FR-040

### Root cause (specification gap; implementation behavior is intentional per current contract)

Tracing a Finance decision:

1. Successful Finance decision response → `FinanceSettlementService::recordDecisionInTransaction()` (`lib/Application/Workflow/FinanceSettlementService.php:123-466`) calls `transaction->recordDecision(WorkflowStage::Finance, $decision, ...)`.
2. `ExpenseTransaction::applyDecision()` (`lib/Domain/Expense/ExpenseTransaction.php:160-182`) transitions:
   - Approve → `CompletedApproved`, stage `Final`
   - Reject → `CompletedRejected`, stage `Final`
   - Return → `AwaitingPurchaserCorrection`, stage `Correction`
   Then `recalculateSheet()` refreshes sheet status.
3. `findForFinanceQueue()` (`lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:337-367`) selects only `current_stage = Finance` AND `current_status IN (SENIOR_APPROVED, SENIOR_REJECTED)`. A decided transaction (Final stage) or returned transaction (Correction stage / `AwaitingPurchaserCorrection`) no longer matches.
4. Queue API response (`ReviewController::index`, `lib/Controller/ReviewController.php:60-103`) returns only currently actionable transactions; the sheet drops out when all its transactions leave the finance-eligible set.
5. Frontend `onDecided()` (`FinanceQueueView.vue:971-1001`) refetches the queue and sets `openSheetItem.value = nextSheet ?? null`, closing the sheet modal when the sheet no longer has any finance-pending transaction.
6. Sheet grouping (`buildFinanceSheetQueue`, `src/composables/useFinanceQueue.ts:129-149`) and tab membership (`visibleSheets`, `:417-446`) operate over the now-smaller set, so the row is gone.

So the current queue contract provides **only currently actionable transactions** — there is no read model that retains previously Finance-visible sheets after their transactions are decided or returned. This is why sheets "disappear."

### Frontend/backend/contract impact

This spans backend read model + API contract + frontend:

- Backend: `GET /queues/finance` (via `FinanceQueue::getQueue` → `findForFinanceQueue`) returns only currently actionable transactions. No historical sheet retention read model exists.
- Contract: `contracts/ocs-api.yaml` `GET /queues/{stage}` describes a paged transaction summary for the caller's stage queue; it does not declare a retained/decided sheet set.
- Frontend: `FinanceQueueView.vue` groups and tabs over whatever the queue returns; there is no retained-sheet surface.

### Requirement conflicts or gaps

**Specification gap.** FR-009-033 defines exactly two primary statuses (`Awaiting your decision` / `Review completed`) and says a sheet is `Review completed` when every current active revision has a terminal Approved/Rejected decision. The owner's Defect B asks for previously Finance-visible sheets to remain in **All sheets** after decisions/returns — including returned sheets awaiting purchaser correction, which fit neither primary status. FR-009-033's matrix currently has no place for "returned and awaiting purchaser correction" in any tab, yet the owner's matrix marks it "Yes" for All sheets.

This is a product-owner decision: whether to add an explicit third state (e.g. `Awaiting correction`) for retained returned sheets, and whether `All sheets` should include decided sheets at all. The assessment must not amend the spec or introduce a third status before the owner decides (per mission rule).

Also: Feature 008's completed-sheet history (`GET /finance/completed-sheets`) is terminal-only and must not be reused here — incorrect authorization semantics and a different scope (Feature 008, Module B).

### Proposed minimal remediation (not applied)

Do not implement yet; awaiting product-owner decision on Defect B's retention scope.

1. **Backend read model**: an additive, Finance-scoped, read-only projection of sheets that have ever been Finance-visible within the acting Finance officer's scope, including decided and returned sheets, gated by the same Finance authorization (`Role::Finance`). Must not widen transaction/evidence/purchaser/decision-history visibility beyond what the officer already sees through the Finance queue (FR-009-028 aggregate-disclosure discipline; FR-009-024 Module B exclusion).
2. **API contract**: additive endpoint or additive field on `GET /queues/finance` items indicating retained status, only if the owner approves retained-sheet visibility.
3. **Frontend**: an `All sheets` tab/surface that merges the current finance-eligible set with retained decided/returned sheets, without fabricating completed rows and without presenting partial membership as complete.
4. **Specification amendment**: ratify whether retained returned sheets need a third status (`Awaiting correction`) and define tab membership for each retained state.

### Required regression coverage

- Decided sheet remains in All sheets after all transactions Approved/Rejected.
- Returned sheet remains in All sheets; not in Pending or Completed; returned-transaction indicator shown.
- Corrected and resubmitted transaction returns to Pending tab.
- Unchanged authorization: non-Finance users see nothing; Finance scope not broadened.
- Unchanged Finance decision permissions (Approve/Reject/Return matrix per FR-039).
- No Feature 008 completed-history reuse; no unauthorized disclosure of purchaser/evidence/decision history.
- Refresh and page reload: retained set stable.

### Product owner decision record (APPROVED)

The product owner has explicitly approved the retention and three-status behavior for this bug:

- Previously Finance-visible sheets remain in `All sheets` after Finance decisions/returns (durable retention, Defect B).
- Returned sheets awaiting purchaser correction get the explicit third state `Awaiting correction` (FR-009-033 amended to three statuses).
- Retained visibility is provided by an additive authoritative Finance sheet read model (`GET /queues/finance/sheets`), not frontend caching; the existing actionable `GET /queues/finance` contract is preserved.

The three-status model, status precedence, tab membership, summary statistics, and read-only completed/returned modal behavior described in the mission are ratified. Defect B is now a confirmed defect to fix, not a requirement gap.

No further owner decision is needed to implement.

### Risks to financial and authorization boundaries

Previously Finance-visible sheets must not become a mechanism for unauthorized transaction, evidence, purchaser, or decision-history disclosure. Any retained-sheet read model must be gated by the existing Finance role/scope and must not widen disclosure beyond what `GET /queues/finance` already authorizes. Do not reuse Feature 008 history (different authorization semantics). Do not relax Finance authorization or manipulate database status directly.

---

## Summary

| Defect | Classification | Root cause | Owner decision needed? |
|---|---|---|---|
| Defect A — Incorrect Finance completion classification | Confirmed implementation defect | `FinanceQueueView.vue` uses `tx.status === 'AWAITING_FINANCE_REVIEW'` (a status no code path produces) in six places; the real Finance-eligible statuses are `SENIOR_APPROVED`/`SENIOR_REJECTED` per `findForFinanceQueue()` (`DbExpenseTransactionRepository.php:337-367`) | No |
| Defect B — Sheets disappear after Finance decisions | Specification gap | `GET /queues/finance` / `findForFinanceQueue()` returns only currently actionable transactions; decided transactions transition to `Final`/`Correction` stages and leave the set; no retained-sheet read model exists | Yes — retention scope, third status, and API contract |

## Checks actually run

- Source inspection of `FinanceQueueView.vue`, `useFinanceQueue.ts`, `reviews.ts`, `reviewsApi.ts`, `TransactionStatus.php`, `SheetStatus.php`, `FinanceDecisionPolicy.php`, `DbExpenseTransactionRepository.php`, `FinanceQueue.php`, `FinanceSettlementService.php`, `ReviewController.php`, `ExpenseTransaction.php` (all current checkout).
- Existing regression-test references inspected: `FinanceQueue.spec.ts`, `FinanceSheetQueue.spec.ts`, `FinanceDecisionPolicyTest.php`, `FinanceSettlementTest.php` (read-only; tests not executed).
- No production code, API contract, specification, database schema, financial data, workflow state, user role, authorization policy, or UI styling was modified. No builds executed. No fixture-generating E2E tests run against the live lab. No Git operations performed.

## Next suggested step

Run `/speckit.bug.fix slug=finance-queue-status-and-sheet-retention` to implement Defect A's frontend predicate correction and to scope Defect B pending the product owner's retention decision.

---
## Addendum — Owner-reported regression (modal Transactions tab empties after a Finance decision)

### Confirmed observed behavior

A retained Finance sheet (`V2-16 matrix senior mwrrer1l`, reference `e000f77e…ccf5`) remains discoverable in the Finance sheet queue (`All sheets`), but opening its Transactions tab renders:

`No transactions await finance review in this sheet.`

The sheet previously contained one transaction that Finance approved. Approve, Reject, and Return all empty the modal's Transactions tab on refresh/reopen because the tab's entries are derived from the currently-actionable Finance queue, which excludes transactions that have left the Finance-actionable stage.

### Root cause (confirmed in current checkout)

`FinanceQueueView.vue` computes the modal's `entries` from `financeQueue.value.items` (the actionable `GET /queues/finance` set) filtered by `sheetId`:

```
entries = (financeQueue.value.items ?? [])
    .filter((tx) => tx.sheetId === item.id)
    .map((tx) => patchedTransactions.value[tx.id] ?? tx)
```

`findForFinanceQueue()` (`DbExpenseTransactionRepository.php`) intentionally selects only `current_stage = Finance` AND `current_status IN (SENIOR_APPROVED, SENIOR_REJECTED)` — currently finance-actionable transactions. Once Finance records Approve (→ `Final`/`CompletedApproved`), Reject (→ `Final`/`CompletedRejected`), or Return (→ `Correction`/`AwaitingPurchaserCorrection`), the transaction no longer matches, so `entries` becomes `[]` and the Transactions tab reports zero transactions even though the sheet itself is retained authoritatively.

This affects Approve, Reject, and Return equally, for single- and multi-transaction sheets. Deciding one transaction in a multi-transaction sheet removes only that transaction's card while the sheet is retained; after the last actionable transaction is decided the tab goes empty.

### Required remediation (this focused batch)

`entries` must derive from the authoritative per-sheet Finance detail read (`GET /queues/finance/sheets/{sheetId}` → `financeSheetReviews`), which retains decided and returned transactions, not from the currently-actionable queue. `onDecided()` must refresh the sheet-detail cache post-decision so a close/reopen renders the retained content. The actionable `GET /queues/finance` contract, workflow state machine, settlement rules, and authorization are unchanged.

### Product owner decision needed

None — completed-sheet and returned-sheet read-only review was already approved (assessment.md product-owner decision record). The additive `GET /queues/finance/sheets/{sheetId}` read model is within the previously approved read-model scope.

### Risks to financial and authorization boundaries

None — the retained read model is gated by the existing `FINANCE` role, returns only the sheet's own Finance-relevant transactions, and exposes no new transaction, evidence, purchaser, or decision-history data beyond what `GET /queues/finance/sheets` already authorizes for the acting Finance manager.
