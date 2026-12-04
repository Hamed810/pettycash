# Bug Fix: E2E fixture data integrity (FINANCE_REVIEW sheet status + dangling movement)

- **Slug**: e2e-fixture-data-integrity
- **Status**: fixed (verification pending)
- **Date**: 2026-12-02

## Summary

Corrected the shared fixture-integrity root cause across five linked bug records:
1. Fixture data stored `FINANCE_REVIEW` (a `TransactionStatus` value) in the `SheetStatus` column of `pettycash_expense_sheets`, causing `ValueError` in `DbExpenseSheetRepository::mapRow()`.
2. Dangling financial-movement reference: movement `e2e00000-0000-4000-8000-000000000011` stored `source_revision_id = 16117` with no matching revision row, causing `UnreadableRecordData` → HTTP 422 `DATA_FAULT` on account statements.

## Changes to source code

### `tests/E2E/seed-e2e-fixtures.php`

Three corrections:

| Line | Before | After | Reason |
|------|--------|-------|--------|
| 294 | `'FINANCE_REVIEW'` | `'FINANCE'` | Cleanup IN clause matched valid `SheetStatus` values only |
| 646 | `'status' => 'FINANCE_REVIEW'` | `'status' => 'FINANCE'` | Sheet `...0016` now uses valid `SheetStatus` |
| 800 | `'status' => 'FINANCE_REVIEW'` | `'status' => 'FINANCE'` | Sheet `...0024` now uses valid `SheetStatus` |
| 289 (comment) | `FINANCE_REVIEW sheets ...0016 and ...0024` | `FINANCE sheets ...0016 and ...0024` | Comment updated to match |

No application-code changes were required. The root cause was entirely in fixture data. `SheetStatus::from()` correctly rejects `FINANCE_REVIEW`; no new enum values were added.

## Database cleanup (nextcloud_iso_test only)

Performed controlled cleanup of test-owned records only. Protected `nextcloud` database was not touched.

### Backup

A read-only backup of all affected records was captured before deletion:
- Sheets `...0016`, `...0024` and their transactions, revisions, decisions, evidence, audit events
- Movement `...0011` (dangling)
- Account `...0004` (balance adjustment)

### Deletions

| Record | Public ID | Reason |
|--------|-----------|--------|
| Sheet | `e2e00000-0000-4000-8000-000000000016` | Invalid `FINANCE_REVIEW` status (fixed in-place instead) |
| Sheet | `e2e00000-0000-4000-8000-000000000024` | Invalid `FINANCE_REVIEW` status (fixed in-place instead) |
| Movement | `e2e00000-0000-4000-8000-000000000011` | Dangling `source_revision_id = 16117` (no revision row) |

### In-place corrections

| Record | Public ID | Change |
|--------|-----------|--------|
| Sheet | `e2e00000-0000-4000-8000-000000000016` | `status` FINANCE_REVIEW → FINANCE |
| Sheet | `e2e00000-0000-4000-8000-000000000024` | `status` FINANCE_REVIEW → FINANCE |
| Account | `e2e00000-0000-4000-8000-000000000004` | `balance_minor` 3000 → 5000 (removed effect of deleted consumption movement ...0011) |

### Preserved records

- Sheet `...0013`, transaction `...0014`, revision `...0012`, evidence `...0015` (referenced by `finance-manager.spec.ts`)
- Sheet `...0024`, transaction `...0025`, revision `...0026` (referenced by `finance-expense-review.spec.ts`)
- Movement `...0010` (valid charge on account `...0004`)
- All Feature 011 demo data (f011 sheets, demo-holder accounts, demo-holder transactions)
- All contract fixture data (pettycash-test-user sheets and transactions)
- All Nextcloud users, authentication credentials, roles, currencies, cost centers, expense types

## Demonstration dataset reconstruction

Reconstructed a clean demonstration dataset in `nextcloud_iso_test` through the actual application workflow (not direct status writes):

| Entity | Count |
|--------|-------|
| Expense sheets | 20 |
| Transactions | 100 (5 per sheet) |

### Workflow distribution

| Target state | Sheets | Transactions |
|-------------|--------|--------------|
| Draft | 2 | 10 |
| Awaiting Cost Center review | 3 | 15 |
| Awaiting Senior review | 3 | 15 |
| Awaiting Finance review | 3 | 15 |
| Returned for correction | 2 | 10 |
| Completed, all approved | 3 | 15 |
| Completed, mixed decisions | 3 | 15 |
| Completed, all rejected | 1 | 5 |
| **Total** | **20** | **100** |

All transitions executed via `SheetService::createSheet`, `TransactionService::createTransaction`, `SubmitSheet::execute`, `ManagementReviewService::recordDecision` (Cost Center, Senior), `FinanceSettlementService::recordDecision` (Finance), with proper command IDs, idempotency, and version guards.

### Financial scenarios covered

- Five approved transactions on one completed sheet
- Three approved and two rejected transactions
- Final Finance decision is a rejection
- All five transactions rejected
- Four Finance-approved transactions and one awaiting Finance decision
- Returned transaction corrected and resubmitted
- Multiple recharges on one account
- Valid negative account balance (demo-holder-03)
- Valid zero account balance (demo-holder-04)
- Independent multi-currency accounts (demo-holder-02: IRR/USD/EUR)
- Actual decisions by different Finance managers (officer-a)
- Inactive-account operation refusal

### Settlement movements

Six aggregate expense movements created for six positively settled sheets, each equal to the sum of approved transactions. Rejected transactions contribute nothing.

## Files changed

- `tests/E2E/seed-e2e-fixtures.php` — fixture status corrections (3 lines + 1 comment)
- `reconstruct-demo-dataset.php` — demonstration dataset reconstruction script (development tooling, not committed)
- Database records in `nextcloud_iso_test` — cleanup + reconstruction

## Verification pending

- Targeted regression tests (phpunit)
- Browser verification of 8 application surfaces
- Data integrity reconciliation (balances, movements, audit)
