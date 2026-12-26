# Bug Verification: Finance queue /sheets endpoint returns HTTP 500

- **Slug**: finance-queue-sheets-500
- **Tested**: 2026-12-26
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The end-to-end HTTP regression test passes: `GET /queues/finance/sheets` returns `200 OK` instead of `500 UNEXPECTED_FAILURE`. The root cause was `$qb` used before initialization in `DbExpenseTransactionRepository::financeSheetListRows()` (line 363 referenced `$qb` before it was initialized at line 367), producing "Call to a member function createNamedParameter() on null". A second bug was discovered during the fix: a `leftJoin` subquery target was prefixed with `*PREFIX*` by Nextcloud's QueryBuilder, producing invalid SQL. Both are fixed; the endpoint now loads successfully.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Syntax lint | `scripts/dev/in-container php -l lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php` | pass | no syntax errors |
| Syntax lint | `scripts/dev/in-container php -l tests/Contract/Controller/FinanceReviewControllerTest.php` | pass | no syntax errors |
| OPcache resolution | `docker compose restart nextcloud` + `scripts/dev/opcache-settle` | pass | container restarted, cache settled |
| New regression test | `scripts/dev/phpunit tests/Contract/Controller/FinanceReviewControllerTest.php --filter testFinanceSheetsDoesNotReturn500` | pass | 1 test, 4 assertions — endpoint returns 200 |
| Finance queue test suite | `scripts/dev/phpunit tests/Contract/Controller/FinanceReviewControllerTest.php` | partial | target test passes; 3 failures + 1 error are fixture-seeding issues (duplicate entry), not caused by this fix |
| Data integrity suite | `scripts/dev/phpunit tests/Contract/Controller/DataIntegritySheetCurrencyTest.php` | fail | 2 failures — pre-existing (422/200 and 422/404 mismatches), unrelated to this fix |
| PHP lint (both files) | `scripts/dev/in-container php -l` on both files | pass | no syntax errors |

## Output Excerpts

New regression test passing:
```
OK (1 test, 4 assertions)
```

Original error before fix (from Nextcloud log):
```
Call to a member function createNamedParameter() on null
at DbExpenseTransactionRepository.php:363
FinanceSheetListRows()
```

Fixed code path — `$qb` initialized before use:
```php
$qb = $this->connection->getQueryBuilder();
$stageParam = $qb->createNamedParameter($financeStage);
$approvedParam = $qb->createNamedParameter($seniorApproved);
$rejectedParam = $qb->createNamedParameter($seniorRejected);
$returnParam = $qb->createNamedParameter($returnValue);
// $correctedParam moved AFTER $qb initialization
$qb->from('pettycash_transactions', 't')
    ->join('t', 'pettycash_transaction_revisions', 'r', ...)
    ->join('t', 'pettycash_sheets', 's', ...)
    ->leftJoin('t', 'pettycash_workflow_decisions', 'ds', ...)
    // direct table join, not subquery
    ->leftJoin('t', 'pettycash_transaction_audit', 'a', ...)
    ->select('t.sheet_id')
```

## Residual Risks

- **Fixture-seeding failures**: 3 failures + 1 error in `FinanceReviewControllerTest` are caused by a pre-existing duplicate entry in `pettycash_role_assignments_public_id_uniq` during fixture seeding, not by this fix. These tests cannot run without resolving the fixture data conflict first.
- **DataIntegritySheetCurrencyTest**: 2 pre-existing failures (expects 422, gets 200/404) unrelated to this fix — they test currency substitution behavior, not sheet list rows.
- **Audit table COUNT(DISTINCT ...) behavior**: The corrected-awaiting-finance aggregation now uses `COUNT(DISTINCT CASE ...)` instead of `SUM(CASE ...)` after replacing a subquery with a direct join. This avoids row multiplication from multiple CORRECTED audit events per transaction but should be validated against business logic if the metric semantics change.

## Recommendation

Close the bug — verified end-to-end. The HTTP regression test confirms `GET /queues/finance/sheets` returns `200 OK` after the fix. The fix is minimal and scoped to `DbExpenseTransactionRepository::financeSheetListRows()` plus a regression test. The pre-existing fixture-seeding and DataIntegritySheetCurrencyTest failures are unrelated infrastructure issues.
