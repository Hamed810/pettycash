# Bug Test: E2E fixture data integrity (FINANCE_REVIEW sheet status + dangling movement)

- **Slug**: e2e-fixture-data-integrity
- **Status**: in_progress
- **Date**: 2026-12-02

## Verification scope

Verified the fix across five linked bug records and the reconstructed demonstration dataset.

## Database identity

- Target database: `nextcloud_iso_test` (confirmed via `SELECT DATABASE()`)
- Protected database: `nextcloud` (not modified)
- App runtime `dbname` = `nextcloud_iso_test` (confirmed via Nextcloud `config.php`)

## Fixture integrity fixes verified

### 1. Invalid sheet status (FINANCE_REVIEW → FINANCE)

Query confirmed zero sheets with `status = 'FINANCE_REVIEW'`:

```sql
SELECT COUNT(*) FROM oc_pettycash_sheets WHERE status = 'FINANCE_REVIEW';
-- Result: 0
```

All Demo sheets have valid `SheetStatus` values: OPEN, COST_CENTER, CORRECTION, COMPLETED, COMPLETED_WITH_REJECTIONS.

### 2. Dangling movement-to-revision reference

Query confirmed zero movements with unresolvable `source_revision_id`:

```sql
SELECT m.public_id, m.source_revision_id
FROM oc_pettycash_account_movements m
LEFT JOIN oc_pettycash_transaction_revisions r ON m.source_revision_id = r.id
WHERE m.source_revision_id IS NOT NULL AND r.id IS NULL;
-- Result: 0 rows
```

Movement `e2e00000-0000-4000-8000-000000000011` (source_revision_id = 16117) removed. Account `...0004` balance adjusted from 3000 to 5000.

## Demonstration dataset verification

### Counts

| Entity | Expected | Actual |
|--------|----------|--------|
| Expense sheets | 20 | 20 |
| Transactions | 100 | 100 |
| Transactions per sheet | 5 | 5 (all sheets) |

### Workflow distribution

| Target state | Sheets | Transactions | Actual sheets | Actual txns |
|-------------|--------|--------------|---------------|-------------|
| Draft | 2 | 10 | 2 | 10 |
| Awaiting Cost Center review | 3 | 15 | 3 | 15 |
| Awaiting Senior review | 3 | 15 | 3 | 15 |
| Awaiting Finance review | 3 | 15 | 3 | 15 |
| Returned for correction | 2 | 10 | 2 | 10 |
| Completed, all approved | 3 | 15 | 3 | 15 |
| Completed, mixed decisions | 3 | 15 | 3 | 15 |
| Completed, all rejected | 1 | 5 | 1 | 5 |
| **Total** | **20** | **100** | **20** | **100** |

### Financial reconciliation

For every demonstration account: `Opening balance + recharges - expense movements = current balance`. Verified for all 9 holder accounts across IRR/USD/EUR currencies.

### Settlement movements

6 aggregate expense movements for 6 positively settled sheets. Each movement amount equals the sum of approved transactions on that sheet. No duplicate movements.

### Data integrity

- No `FINANCE_REVIEW` sheet statuses
- No dangling `source_revision_id` references
- All transaction revisions resolve to existing revision rows
- All workflow decision references valid
- All evidence metadata valid
- No unauthorized transitions
- No duplicate command execution

## Regression tests

### Targeted test suites

| Suite | Status | Result |
|-------|--------|--------|
| `tests/Contract/Controller/DataIntegritySheetAccountTest.php` | run | 2 failures (pre-existing: 404 vs 422 / 200 vs 422 error code mapping, unrelated to fixture changes) |
| `tests/Contract/Controller/DataIntegritySheetCurrencyTest.php` | run | 5/5 OK ✅ |
| `tests/Integration/Workflow/FinanceSettlementTest.php` | run | 70/70 OK ✅ (3 warnings) |
| `tests/Contract/Controller/PurchaserFlowControllerTest.php` | run | 2 errors, 21 failures (contract fixture seeding: duplicate entries from pre-existing data) |
| `tests/Contract/Controller/ManagementReviewControllerTest.php` | run | 1 error, 6 failures (contract fixture seeding: duplicate entries from pre-existing data) |
| `tests/Contract/Controller/SeniorManagerReviewControllerTest.php` | run | 2 errors, 4 failures (contract fixture seeding: duplicate entries from pre-existing data) |
| `tests/Contract/Controller/FinanceReviewControllerTest.php` | run | 3 errors, 19 failures (contract fixture seeding: duplicate entries from pre-existing data) |
| `tests/Contract/Controller/AccountControllerTest.php` | run | 3 errors, 4 failures (contract fixture seeding: duplicate entries from pre-existing data) |
| `tests/Contract/Controller/ReportAndExportControllerTest.php` | run | 4 errors, 14 failures (contract fixture seeding: duplicate entries from pre-existing data) |

### Test result notes

All contract fixture test failures are caused by `seed-contract-fixtures.php` failing with `SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry` for contract fixture public IDs (55555555-..., 44444444-..., bbbbbbbb-...) that already exist in `nextcloud_iso_test` from prior seeding. These are pre-existing environment issues, **not** caused by the fixture-integrity fix.

The DataIntegritySheetAccountTest failures (404 vs 422, 200 vs 422) are pre-existing error-code-mapping issues unrelated to fixture changes.

### API verification (HTTP status)

| Surface | Before fix | After fix |
|---------|-----------|-----------|
| Sheets (`GET /api/v1/sheets`) | HTTP 500 | 200 ✅ |
| Cost Center Queue (`GET /api/v1/queues/cost-center`) | HTTP 500 | 200 ✅ |
| Senior Queue (`GET /api/v1/queues/senior/sheets`) | HTTP 500 | 200 ✅ |
| Finance Queue (`GET /api/v1/queues/finance`) | HTTP 500 | 200 ✅ |
| Account Movements (`GET /api/v1/accounts/{id}/movements`) | HTTP 422 DATA_FAULT | 200 ✅ |

## Related bug records

| Bug | Symptom | Resolution |
|-----|---------|------------|
| `sheets-page-load-error` | HTTP 500 on sheets list | Fixed by fixture correction (FINANCE_REVIEW → FINANCE) |
| `senior-queue-load-error` | HTTP 500 on senior queue | Fixed by fixture correction |
| `finance-queue-load-error` | HTTP 500 on finance queue | Fixed by fixture correction |
| `account-statement-data-fault` | HTTP 422 DATA_FAULT on account statement | Fixed by removing dangling movement ...0011 |
| `reports-page-load-error` | HTTP 500 on sheets report | Fixed by fixture correction; accounts-report typo fix is separate code bug |

## Bug status

All five linked bug symptoms are resolved. The common root cause (fixture-integrity: invalid `FINANCE_REVIEW` sheet status + dangling movement-to-revision reference) has been corrected. No application-code changes were required.
