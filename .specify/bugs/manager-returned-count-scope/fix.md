# Bug Fix Report

- **Bug slug**: manager-returned-count-scope
- **Assessment verdict (pre-fix)**: valid (Option B correction appended to assessment.md)
- **Severity**: medium
- **Fix model**: Kilo
- **Status after post-fix verification**: fix applied, verified (see test.md)
- **Bug ID**: UX-012-BUG-BATCH-01 / B01

## Pre-fix reproduction rerun

Reproduced by source inspection (no runtime in the assessment stage); the fix is verified by the
new regression tests in test.md.

- `sheetReturnedCount()` in `CostCenterQueueView.vue` counted `managerState ===
  'AWAITING_MANAGER_DECISION'` transactions whose full `decisions[]` contained a `COST_CENTER`
  RETURN — keyed to the **returning** stage, not to current reviewer eligibility.
- `spanReturnedIndicator()` in `SeniorQueueView.vue` counted any transaction whose `decisions[]`
  contained a `SENIOR` RETURN, with **no** eligibility guard (a superseded Senior return was
  counted regardless of the active revision).
- `spanReturnedIndicator()` in `FinanceQueueView.vue` read `financeReturnedCount`, which is the
  **opposite** set (transactions returned **from** Finance and awaiting the purchaser,
  `AWAITING_CORRECTION`), not the FR-012-041 corrected-awaiting-decision semantic.
- `Decision` carries no revision attribution (`src/types/api.ts`), so the client cannot reconstruct
  current-revision scoping from `decisions[]`; only the server can.

## Root cause

The Cost Center and Senior secondary counts were computed client-side by filtering the transaction's
full `decisions[]` history for a RETURN at the reviewer's own stage, and the Finance count used a
different semantic (`financeReturnedCount` = awaiting purchaser correction). No surface shared one
role-independent, current-revision counting rule (FR-012-041 / FR-012-054 / SC-012-004), and
FR-012-050 ("a corrected transaction not yet eligible for a given reviewer MUST NOT be counted")
was not enforced.

## Fix applied (owner-approved Option B)

One canonical server-side calculation, exposed additively on all three authorized queue/sheet
responses; the three queue views changed only their count **data source**. `financeReturnedCount`
is preserved unchanged (name, type, meaning, backend calculation, Finance UI behavior, contract
tests).

- **Backend (canonical projection)**:
  - `lib/Application/Workflow/ManagementReviewService.php` — new private
    `correctedAwaitingDecisionCount(iterable, WorkflowStage)` + `requiresDecisionAt()` (the shared
    current-revision eligibility rule). A transaction is counted only when its **active** revision
    number > 1 (corrected/resubmitted) AND it currently requires this stage's decision AND no
    decision for that stage exists on the active revision. The returning role is never consulted.
    Exposed on `getCostCenterSheetForManager()`, `getSeniorSheetForManager()`, `getFinanceSheet()`,
    and the Senior/Finance list rows. Extracted `inManagedCostCenterScope()` (pure refactor).
  - `lib/Controller/ReviewController.php` — passes `correctedAwaitingDecisionCount` through on the
    Cost Center / Senior / Finance sheet reads and the Senior/Finance list rows.
  - `lib/Infrastructure/Http/SheetPayloadFormatter.php` — the Senior list row carries the count.
  - `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php` +
    `lib/Domain/Expense/Repository/ExpenseTransactionRepository.php` — set-based
    `correctedAwaitingSenior` / `correctedAwaitingFinance` aggregate columns (identical predicate to
    the PHP rule; no per-sheet N+1 follows).
  - `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` — additive
    `CorrectedAwaitingDecisionCount` schema + required field on the five response shapes;
    `src/generated/api.ts` regenerated.
- **Frontend (data source only; layouts/indicators unchanged)**:
  - `src/types/api.ts` — additive `correctedAwaitingDecisionCount` on `ManagerSheetReview`,
    `SeniorSheetListRow`, `SeniorSheetQueueItem`, `FinanceSheetQueueItem`, `FinanceSheetReview`,
    `SeniorManagerSheetReview`.
  - `src/views/reviews/CostCenterQueueView.vue` — `sheetReturnedCount()` returns
    `sheetReview(sheet)?.correctedAwaitingDecisionCount ?? 0`; client `decisions[]` filtering removed.
  - `src/views/reviews/SeniorQueueView.vue` — `spanReturnedIndicator()` reads
    `sheet.correctedAwaitingDecisionCount`; client `decisions[]` filtering removed.
  - `src/views/reviews/FinanceQueueView.vue` — `spanReturnedIndicator()` reads
    `sheet.correctedAwaitingDecisionCount` (was `financeReturnedCount`).

- **Symptom addressed**: all three manager surfaces now consume the authoritative, current-revision,
  returner-independent server projection; a transaction returned by any stage is counted only when
  its active revision currently awaits **this** reviewer; transactions awaiting purchaser correction
  and not-yet-eligible transactions are excluded.
- **Scope discipline**: no change to B02/B03 (`effectiveDecisions`) behavior, Finance retention
  semantics, settlement rules, authorization, workflow states, manager page layouts, transaction
  card design, UX-012 prototypes, or Feature 012 specifications/plans/task ledgers. No DB migration,
  no new endpoint, no authorization/financial change.

## Contract change checklist

- [x] **affected** — additive, backward-compatible: new optional-on-the-wire (required-in-schema)
  `correctedAwaitingDecisionCount` integer field on the Cost Center / Senior / Finance sheet reads
  and the Senior / Finance list rows. No field removed/renamed; no error code change; no request
  change. `financeReturnedCount` unchanged.

## Post-fix reproduction rerun

- Verdict: **fixed** — the new regression tests exercise the original symptom (returner-dependent
  and history-derived counts) against the fixed source; see test.md for executed results.

## Risks & considerations

- Additive and backward-compatible; existing `financeReturnedCount` / `AWAITING_CORRECTION` behavior
  is untouched.
- The set-based SQL aggregate and the PHP predicate are kept identical; both are covered by the
  integration tests (active-revision scoping, returner independence, no double-count across cycles).
- No financial/settlement rule touched (FR-012-049 preserved).

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: the single canonical `correctedAwaitingDecisionCount` projection is implemented server-side
and consumed by all three manager queue views; the client-side `decisions[]`-RETURN filtering is
removed; `financeReturnedCount` is preserved. See test.md for the executed frontend, contract, and
integration evidence.

---

Code intelligence: CGC=not needed (known paths/symbols; per-view change is single-purpose);
Serena=not needed (exact symbols read from source); Context7=not needed; source=verified
(ManagementReviewService.php, ReviewController.php, SheetPayloadFormatter.php,
DbExpenseTransactionRepository.php, api.ts, ocs-api.yaml, CostCenterQueueView.vue,
SeniorQueueView.vue, FinanceQueueView.vue); tests=executed (see test.md).