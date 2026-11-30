# Bug Assessment: Aggregate settlement skips movement creation and balance decrease

- **Slug**: aggregate-settlement-skips-movement
- **Created**: 2026-11-29T21:32:00Z
- **Source**: pasted text (verified against source code and real MariaDB execution)
- **Verdict**: valid
- **Severity**: critical

## Report (verbatim / summarized)

Real Nextcloud instances and MariaDB repositories were used. Two independent PHP worker processes executed `FinanceSettlementService::recordDecision` concurrently against the same sheet. Both decisions were persisted successfully. However:

- No aggregate consumption movement was created.
- The sheet reached COMPLETED status.
- The account balance remained unchanged.
- Expected balance: 875,000 IRR.
- Actual balance: 1,000,000 IRR.

The isolated test database was `nextcloud_iso_test`. Migration 010600 was applied only to this isolated database. The shared application database remains untouched.

## Symptom

When the final finance decision on a sheet is recorded, `areAllTransactionsTerminal()` returns `false` even though all transactions on the sheet are terminal. As a result, `recordAggregateConsumption()` is never invoked: no aggregate movement is written, the account balance is not decreased, yet `recalculateSheet()` proceeds to mark the sheet `COMPLETED`. A completed positive-total aggregate-mode sheet ends up with zero aggregate movements — a direct violation of the financial lifecycle invariant.

## Reproduction

1. Set up an isolated MariaDB with migration 010600 applied (sheet_public_id column + UNIQUE index).
2. Create one aggregate-mode sheet with two senior-approved transactions (INSERT fixture rows directly via SQL, since revision↔transaction circular keys prevent repository construction).
3. Worker 1 calls `FinanceSettlementService::recordDecision(tx1, APPROVE, ...)` — persists decision, transaction saved to DB as `CompletedApproved`.
4. Worker 2 calls `FinanceSettlementService::recordDecision(tx2, APPROVE, ...)` — persists decision.
5. Observe: both decisions persisted, sheet status `COMPLETED`, zero `oc_pettycash_account_movements` rows with non-null `sheet_public_id`, account balance unchanged at 1,000,000.

The same failure occurs **sequentially**: settling the last transaction on a sheet produces no movement because that transaction's own in-memory terminal state is not yet visible to the DB-backed terminality query.

[NEEDS CLARIFICATION: Whether the sheet's `submitted_total_minor` projection is also stale at completion time.]

## Suspected Code Paths

- `lib/Application/Workflow/FinanceSettlementService.php:338` — `areAllTransactionsTerminal($sheet)` is called here, before the current transaction's status is persisted.
- `lib/Application/Workflow/FinanceSettlementService.php:431` — `$this->transactionRepository->save($transaction)` persists the current transaction's status change, but this runs **after** the terminality check at line 338.
- `lib/Application/Workflow/FinanceSettlementService.php:441` — `$this->recalculateSheet($transaction->sheetId)` completes the sheet after the transaction save, so the sheet reaches COMPLETED without a preceding movement.
- `lib/Application/Workflow/FinanceSettlementService.php:673-688` — `areAllTransactionsTerminal()` queries the DB via `findBySheetId()`, so it sees only persisted (stale) statuses, not the current in-memory mutation.
- `lib/Application/Workflow/FinanceSettlementService.php:296-304` — `$transaction->recordDecision(...)` mutates the in-memory `$transaction` object (status → `CompletedApproved`, `finalOutcome` → `APPROVED`) but this mutation is not reflected in the DB until line 431.
- `lib/Infrastructure/Persistence/NextcloudTransactionManager.php` — wraps the entire flow in `transactional()` (beginTransaction/commit/rollBack) and `lockInSettlementOrder()` (sheet → transaction → revision → account), so all writes are atomic but ordered incorrectly relative to the terminality read.

## Root Cause Hypothesis

Confirmed (high confidence). The terminality evaluation at line 338 reads persisted transaction state from the database via `findBySheetId()`, but the current transaction's `recordDecision()` mutation (line 296-304) has not yet been written to the DB — that write occurs at line 431, after the terminality check. Therefore the current transaction always appears non-terminal to `areAllTransactionsTerminal()`, so `recordAggregateConsumption()` is skipped on the final decision. `recalculateSheet()` then marks the sheet COMPLETED anyway.

This occurs in **both** sequential and concurrent scenarios:
- **Sequential**: settling the final (last) transaction on a sheet — its own updated status is invisible to the terminality query → no movement → sheet completes without movement.
- **Concurrent**: each worker evaluates terminality against stale DB state; neither sees the other's persisted status at the right time, and neither sees its own in-progress status → no movement → sheet completes without movement.

Lock ordering (`sheet → transaction → revision → account`) is correctly preserved but does not fix the visibility problem, because the locks guard concurrent writes, not the read-visibility of the current transaction's own uncommitted-in-DB mutation.

## Proposed Remediation

**Preferred**: Persist the current transaction's decision to the database **before** evaluating terminality, so that `areAllTransactionsTerminal()` sees the authoritative current state. This means moving `$this->transactionRepository->save($transaction)` (currently line 431) to before the `determineSettlementMode()` / terminality evaluation block (currently lines 325-348), while keeping everything inside the existing `transactional()` boundary so rollback semantics are unchanged. The sheet recalculation at line 441 then correctly completes a sheet whose aggregate movement has just been recorded.

**Alternative**: Evaluate the current transaction's authoritative in-memory terminal state alongside persisted states — i.e., `areAllTransactionsTerminal()` should treat the current `$transaction` (whose `status`/`finalOutcome` were just mutated by `recordDecision()`) as terminal if its in-memory state is terminal, falling back to DB reads for sibling transactions. This avoids moving the save but couples terminality logic to the in-memory object more tightly.

**Files likely to change**:
- `lib/Application/Workflow/FinanceSettlementService.php`

**Tests to add or update**:
- Real-MariaDB integration test: sequential final approval on the last sheet transaction → exactly one aggregate movement, balance decreased, sheet COMPLETED.
- Real-MariaDB integration test: two concurrent final decisions → exactly one aggregate movement, correct balance, sheet COMPLETED.
- Regression test asserting no completed positive-total aggregate-mode sheet exists without a movement.

## Risks & Considerations

- Moving `transactionRepository->save()` earlier changes the write ordering within the transaction. The audit event at lines 364-396 references `$workflowDecision->dbId`, which is set by `decisionRepository->save()` at line 318 (already before the move), so that is unaffected.
- `recordAggregateConsumption()` calls `findBySheetId()` again at line 704 — must ensure it sees the just-saved terminal statuses.
- The lock ordering (`sheet → transaction → revision → account`) must remain unchanged; moving the save does not alter lock acquisition.
- Legacy settlement path (`determineSettlementMode` → `LEGACY`) calls `recordConsumption()` at line 352, which is independent of terminality and unaffected.
- No migration or schema change required; no authorization change; no API contract change.

## Open Questions

- [NEEDS CLARIFICATION: Whether `submitted_total_minor` on the sheet should also be refreshed before completion.]
- [NEEDS CLARIFICATION: Whether the audit `financial_effect` field should read `CONSUMPTION_RECORDED`/`NONE` based on whether a movement was actually written, matching the corrected flow.]

## T013/T014 Impact

- T013 (atomicity): Partially verified — injected decision-write failure rolls back cleanly; movement-write failure not reachable through real DB repos because the movement is never created (the defect masks it).
- T014 (concurrency): Partially verified — concurrent decisions persist without deadlock, but no aggregate movement is created and balance is not decreased; sheet reaches COMPLETED without movement.

## Exact Environment and Verification Evidence

- Isolated MariaDB: `nextcloud_iso_test` (migration 010600 applied: `sheet_public_id` column + `pettycash_account_movements_sheet_uniq` unique index).
- Shared application database: untouched.
- Test results (real DB path):
  - `FinanceSettlementRealDBAtomicityTest.php`: 18 PASS, 2 FAIL (movement/balance not created after rollback-and-retry due to this defect).
  - `RealDBConcurrencySetup` + 2 workers + `RealDBConcurrencyVerify`: both decisions persisted, sheet COMPLETED, 0 movements, balance unchanged at 1,000,000 (expected 875,000).
  - `FinanceSettlementTest.php` (in-memory doubles): 48 tests, 325 assertions, OK — but in-memory repos do not reproduce the DB-visibility issue, so they do not cover this defect.
  - `AggregateSettlementConcurrencyTest.php` (raw SQL uniqueness): 3 tests, 6 assertions, OK — tests UNIQUE constraint, not service-level concurrency.

## Git Status and Boundary Compliance

```
 M tests/Integration/Workflow/FinanceSettlementTest.php
?? tests/Integration/Workflow/FinanceSettlementRealDBAtomicityTest.php
?? tests/Integration/Workflow/RealDBConcurrencySetup.php
?? tests/Integration/Workflow/RealDBConcurrencyVerify.php
?? tests/Integration/Workflow/RealDBConcurrencyWorker.php
```

- No production source modified for the defect itself (fixed in prior batch: persist-before-terminality).
- T017–T020 (Batch C) completed: aggregate movement provenance, per-officer charged-account eligibility,
  settlement-trigger attribution, and authorization regression — all orthogonal to this defect.
- No migrations or schema changes.
- No shared application database migration.
- No frontend/API contract changes.
- No T021–T028 execution.
- No git staging/commit/push/reset/clean/branch.
- Pre-existing uncommitted `FinanceSettlementTest.php` change preserved.

Slug: aggregate-settlement-skips-movement
