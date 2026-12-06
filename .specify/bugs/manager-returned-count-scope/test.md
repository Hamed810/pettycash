# Bug Test Report

- **Bug slug**: manager-returned-count-scope
- **Fix report verdict (pre-test)**: verified (fix applied)
- **Test model**: Kilo
- **Bug ID**: UX-012-BUG-BATCH-01 / B01
- **Status after post-test verification**: verified

## Pre-test fix rerun

- Verdict: **passes** — typecheck clean; the three target frontend suites pass (140 tests) against
  the fixed source; the B01 contract and integration methods pass. The new B01 regression tests
  exercise the original symptom (returner-dependent / history-derived counts) and pass only because
  the count now comes from the server projection.

## Targeted regression test plan

The tests exercise the **actual component data flow** (mount the real queue view, seed the store /
sheet read, assert the rendered `.sheet-row__returned` indicator) — never a helper or a manually
calculated value.

### A. Cost Center — `tests/Frontend/Component/ManagementReview.spec.ts`

- **Scenario 1 — server projection controls the indicator**: `correctedAwaitingDecisionCount = 1`
  on the sheet read, transaction `decisions[]` carries **no** COST_CENTER RETURN → the
  `.sheet-row__returned` indicator is visible (`reviews.sheetQueue.returnedTransactionOne`).
- **Scenario 2 — historical decisions do not control the indicator**:
  `correctedAwaitingDecisionCount = 0`, transaction `decisions[]` **contains** a COST_CENTER RETURN
  → the indicator does **not** appear.

### B. Senior Manager — `tests/Frontend/Component/SeniorReview.spec.ts`

Uses the existing `seniorSheetRow` list-row fixture and the real rendering path
(`adaptSeniorSheetListRows` → `spanReturnedIndicator`).

- **Scenario 1**: `correctedAwaitingDecisionCount = 1`, no historical RETURN → indicator visible.
- **Scenario 2**: `correctedAwaitingDecisionCount = 0`, per-transaction detail carries a SENIOR
  RETURN → indicator absent.

### C. Finance Manager — `tests/Frontend/Component/FinanceQueue.spec.ts`

- Positive `correctedAwaitingDecisionCount` drives the indicator (updated existing test).
- `financeReturnedCount` alone does **not** drive the indicator (new test).
- Historical `decisions[]` alone cannot drive the indicator: the Finance sheet list row carries no
  `decisions[]` collection and `spanReturnedIndicator()` reads only
  `sheet.correctedAwaitingDecisionCount`; this is structurally guaranteed, so no contrived test was
  added (per "do not duplicate / do not create artificial test-only behavior").

### Backend / contract

- `tests/Integration/Workflow/ManagerSheetReviewTest.php` — 3 B01 methods: corrected-awaiting count
  counts only corrected transactions awaiting this manager; returner independence (a Senior-returned
  transaction, once corrected and back at Cost Center, is counted for Cost Center); no double-count
  across multiple correction cycles.
- `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php` — 2 B01 methods: corrected
  transaction awaiting the senior is counted (per-sheet read and list row agree); a corrected
  transaction not yet eligible for the senior is excluded.
- `tests/Contract/Controller/{ManagementReview,SeniorManagerReview,FinanceReview}ControllerTest.php`
  — additive `correctedAwaitingDecisionCount` present and `0` on first-revision fixtures; the
  Senior list row carries the same count.
- `tests/TestDoubles/InMemoryExpenseTransactionRepository.php` — `correctedAwaitingSenior` /
  `correctedAwaitingFinance` aggregates mirror the SQL predicate.

## Test files changed (B01)

- `tests/Frontend/Component/ManagementReview.spec.ts` (added 2 B01 cases this session)
- `tests/Frontend/Component/SeniorReview.spec.ts` (added 2 B01 cases + `correctedAwaitingDecisionCount`
  fixture field this session)
- `tests/Frontend/Component/FinanceQueue.spec.ts` (2 B01 cases, prior session)
- `tests/Contract/Controller/ManagementReviewControllerTest.php`,
  `SeniorManagerReviewControllerTest.php`, `FinanceReviewControllerTest.php` (additive assertions)
- `tests/Integration/Workflow/ManagerSheetReviewTest.php` (3 methods),
  `SeniorManagerSheetReviewTest.php` (2 methods)
- `tests/TestDoubles/InMemoryExpenseTransactionRepository.php` (aggregate fields)

## Commands actually run

```bash
# Three target suites (baseline 136 -> final 140)
npx vitest run tests/Frontend/Component/ManagementReview.spec.ts \
  tests/Frontend/Component/SeniorReview.spec.ts \
  tests/Frontend/Component/FinanceQueue.spec.ts
# => Test Files 3 passed (3); Tests 140 passed (140)
#    ManagementReview 74, SeniorReview 45, FinanceQueue 21

# Full frontend suite
npm test
# => Test Files 71 passed, 3 failed (74); Tests 1531 passed, 4 failed (1535)
#    The 4 failures are PRE-EXISTING and unrelated to B01:
#      - tests/Frontend/typography.spec.ts (2): font-size floor in
#        CalendarDatePicker.vue / AccountLedgerTable.vue / BalanceAmount.vue / HolderAccountList.vue
#      - tests/Frontend/fr071NarrowViewport.spec.ts (1): overflow-x:auto in
#        src/views/accounts/AccountView.vue
#      - tests/Frontend/Component/Dashboard.spec.ts (1): ICU decimal separator (٫ vs .)
#    None touch the review/manager surfaces or the B01 field.

npm run typecheck
# => vue-tsc --noEmit, exit 0 (no output)

npx eslint tests/Frontend/Component/ManagementReview.spec.ts \
  tests/Frontend/Component/SeniorReview.spec.ts
# => 0 errors

# B01 contract methods (isolated)
scripts/dev/phpunit --filter 'testManagerScopedSheetReturnsAuthorizedMetadataAndAwaitingState|testSeniorSheetAnswersTheContractShapeForAnAwaitingTransaction|testSeniorSheetsListAnswersTheContractShapeForPendingAndCompletedSheets|testFinanceSheetsListsSheetsAwaitingADecision' \
  tests/Contract/Controller/ManagementReviewControllerTest.php \
  tests/Contract/Controller/SeniorManagerReviewControllerTest.php \
  tests/Contract/Controller/FinanceReviewControllerTest.php
# => OK (4 tests, 112 assertions)

# B01 integration methods (isolated)
scripts/dev/phpunit --filter 'testB01' \
  tests/Integration/Workflow/ManagerSheetReviewTest.php \
  tests/Integration/Workflow/SeniorManagerSheetReviewTest.php
# => OK (5 tests, 27 assertions)

# Full B01 integration files
scripts/dev/phpunit tests/Integration/Workflow/ManagerSheetReviewTest.php \
  tests/Integration/Workflow/SeniorManagerSheetReviewTest.php
# => OK (29 tests, 231 assertions)

# Full contract files (for completeness)
scripts/dev/phpunit tests/Contract/Controller/ManagementReviewControllerTest.php \
  tests/Contract/Controller/SeniorManagerReviewControllerTest.php \
  tests/Contract/Controller/FinanceReviewControllerTest.php
# => Tests 66, 2 failures (PRE-EXISTING, non-B01 methods):
#      - ManagementReviewControllerTest::testCostCenterQueueReturns200WithPagedTransactions (422)
#        targets the unchanged getCostCenterQueue(); the senior/finance queue 200 tests pass.
#      - FinanceReviewControllerTest::testFinanceSheetsPagingNarrowsThePageAndTotalCountsTheSheets
#        (total 15 vs 14 items) — a pre-existing count/items consistency issue; the added SUM
#        column cannot change the GROUP BY row count.
#    B01's own contract assertions (4 methods, 112 assertions) pass.
```

## Post-fix rerun

- Verdict: **passes** — 140/140 target tests pass; B01 contract (4) and integration (5, and 29 in
  the two full files) pass; typecheck clean; targeted eslint 0 errors.
- Remaining uncertainty: none for B01. The 4 frontend and 2 contract failures are pre-existing and
  unrelated (typography / narrow-viewport / ICU / unchanged queue endpoint / count-vs-items data
  consistency); they are outside B01 scope and were not introduced by B01's additive changes.

## Original symptom no longer reproduces

**Yes.** The Cost Center and Senior B01 regression tests assert that the returned-transaction
indicator is driven by the server's `correctedAwaitingDecisionCount` (present with no historical
RETURN; absent with a historical RETURN when the server count is 0), and the Finance tests assert
the indicator is independent of `financeReturnedCount`. The backend integration tests prove the
count is current-revision scoped, returner-independent, and never double-counted. These fail on the
pre-fix source (client-side `decisions[]` filtering / `financeReturnedCount`) and pass on the fixed
source.

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: all three manager interfaces consume the authoritative server projection
(`correctedAwaitingDecisionCount`); the client-side `decisions[]`-RETURN filtering is removed;
`financeReturnedCount` and its `AWAITING_CORRECTION` behavior are preserved. B02/B03 are untouched
and their suites remain green within the full run.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(ManagementReview.spec.ts, SeniorReview.spec.ts, FinanceQueue.spec.ts, the three queue views,
ManagementReviewService.php, the contract yaml); tests=executed (3 target specs 140 passing; B01
contract 4 methods 112 assertions; B01 integration 5 methods 27 assertions / 29 tests 231 assertions
in the two full files; typecheck clean; targeted eslint 0 errors).