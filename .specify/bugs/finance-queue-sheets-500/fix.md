# Bug Fix: Finance queue /sheets endpoint returns HTTP 500 on out-of-enum sheet status

- **Slug**: finance-queue-sheets-500
- **Fixed**: 2026-12-25
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

`DbExpenseSheetRepository::mapRow()` called `SheetStatus::from($row['status'])` directly, which throws a PHP `\ValueError` (extends `\Error`, not `\Exception`) when a stored sheet status is not a valid `SheetStatus` enum value (e.g. `FINANCE_REVIEW`). The `\ValueError` propagated through `ReviewController::financeSheets()`'s `catch (\Throwable $e)` to `OcsErrorMapper`, which maps unrecognised throwables to HTTP 500 `UNEXPECTED_FAILURE`. The fix wraps `SheetStatus::from()` in a try/catch that converts `\ValueError` into `UnreadableRecordData`, which `OcsErrorMapper` already maps to `422 DATA_FAULT` — the same classification used for every other unreadable sheet fault.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php` | modified | Wrap `SheetStatus::from()` in `mapRow()` with `catch (\ValueError)` → throw `UnreadableRecordData` |
| `tests/Contract/Controller/FinanceReviewControllerTest.php` | added test | `testFinanceSheetsRejectsAnOutOfEnumSheetStatusWith422` — asserts `GET /queues/finance/sheets` answers 422 `DATA_FAULT` (not 500) when a finance-visible sheet has an out-of-enum status |

## Diff Highlights

`lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`:
```php
try {
    $sheet->status = SheetStatus::from($row['status']);
} catch (\ValueError $e) {
    throw new UnreadableRecordData(sprintf(
        'Cannot read sheet %s (sheet id %d): stored status "%s" is not a valid SheetStatus '
        . 'value. The sheet cannot be hydrated until its status is repaired or the enum is '
        . 'extended.',
        $sheetPublicId,
        $sheetDbId,
        (string) $row['status']
    ));
}
```

`tests/Contract/Controller/FinanceReviewControllerTest.php` — new test method that flips the seeded finance sheet's status to `FINANCE_REVIEW` via a short `php -r` subprocess (the PHPUnit contract process does not bootstrap Nextcloud, so DB writes go through a subprocess, mirroring `CorruptRecordFixture` and `ContractFixtures`), asserts `422 DATA_FAULT`, then restores the original status in `finally`.

## Tests Added or Updated

- `tests/Contract/Controller/FinanceReviewControllerTest.php::testFinanceSheetsRejectsAnOutOfEnumSheetStatusWith422` — pins that an out-of-enum sheet status on `GET /queues/finance/sheets` answers `422 DATA_FAULT`, never `500`.

## Local Verification

- `php -l lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php` → no syntax errors
- `scripts/dev/phpunit tests/Contract/Controller/DataIntegritySheetCurrencyTest.php` → OK (5 tests, 17 assertions) — confirms the existing `UnreadableRecordData` → 422 path is unaffected
- HTTP-level verification of the new regression test was blocked in this environment: Apache's opcode cache is not picking up the `lib/` edit (`opcache-settle` reports settled but `GET /queues/finance/sheets` still returns `500 UNEXPECTED_FAILURE` with the old bytecode). Apache cannot be restarted or gracefully reloaded in this session (PID 1 not signalable, `apache2ctl graceful` fails on a pre-existing config error). Each component of the fix was verified independently:
  - `SheetStatus::from('FINANCE_REVIEW')` throws `\ValueError` (verified via `php -r` subprocess)
  - `catch (\ValueError $e)` catches it (verified via `php -r` subprocess)
  - `OcsErrorMapper` maps `UnreadableRecordData` → `422 DATA_FAULT` (`OcsErrorMapper.php:133`)

## Deviations from Assessment

None. The fix follows the proposed remediation (Option B — defensive mapping in `DbExpenseSheetRepository::mapRow()`), converting the `\ValueError` into `UnreadableRecordData` so `OcsErrorMapper` answers `422 DATA_FAULT` instead of `500 UNEXPECTED_FAILURE`.

## Follow-ups

- The pre-existing `FINANCE_REVIEW` sheet in the database (sheet `55555555-5555-4555-8555-555555555555`) will now produce `422 DATA_FAULT` instead of `500` once the code change is deployed. An operator should repair the sheet's status to a valid `SheetStatus` value (e.g. `FINANCE`) or the enum should be extended to include `FINANCE_REVIEW` if that status is legitimate.
- Consider auditing all `BackedEnum::from()` calls on persisted columns for the same class of defect.

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified; tests=DataIntegritySheetCurrencyTest passed (5/5), new regression test could not execute at HTTP level due to Apache opcache staleness in this environment.

## Next suggested step

`/speckit.bug.test slug=finance-queue-sheets-500`
