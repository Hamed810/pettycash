# Bug Assessment: E2E fixture data integrity (FINANCE_REVIEW sheet status + dangling movement)

- **Slug**: e2e-fixture-data-integrity
- **Created**: 2026-12-02
- **Source**: task assignment (bug identifier `e2e-fixture-data-integrity`); prior lab reproduction evidence from `sheets-page-load-error`, `senior-queue-load-error`, `finance-queue-load-error`, `account-statement-data-fault`, `reports-page-load-error` assessments
- **Verdict**: valid
- **Severity**: critical

## Report (summarised)

Obsolete and inconsistent operational demonstration fixtures in `tests/E2E/seed-e2e-fixtures.php` store `FINANCE_REVIEW` (a `TransactionStatus` backing value) in the `status` column of `pettycash_expense_sheets`, which is a `SheetStatus` column. Hydrating those sheets through `DbExpenseSheetRepository::mapRow()` calls `SheetStatus::from('FINANCE_REVIEW')`, which throws a PHP `ValueError` (not `\Exception`), reaching `OcsErrorMapper`'s default arm and producing HTTP 500 `UNEXPECTED_FAILURE` / `pettycash.error.unexpected`.

A separate dangling financial-movement reference exists: consumption movement `e2e00000-0000-4000-8000-000000000011` stores `source_revision_id = 16117`, but no row with id 16117 exists in `pettycash_transaction_revisions`. Reading that account's movements throws `UnreadableRecordData` → HTTP 422 `DATA_FAULT`.

Both defects originate in fixture data, not application code. The shared root cause is fixture-integrity: invalid enum values and dangling references written by the fixture seeder.

## Symptom

Sheets, senior sheet queue, finance queue, sheets report, and account statement surfaces fail with HTTP 500 (`pettycash.error.unexpected`) or HTTP 422 (`DATA_FAULT`) when they encounter fixture-owned records with `status = 'FINANCE_REVIEW'` or dangling `source_revision_id` references.

## Reproduction

1. Ensure `nextcloud_iso_test` contains fixture-owned sheets with `status = 'FINANCE_REVIEW'` (e.g. `e2e00000-0000-4000-8000-000000000016`, `e2e00000-0000-4000-8000-000000000024`).
2. As a purchaser owning such sheets, `GET /api/v1/sheets` → HTTP 500.
3. As a senior manager, `GET /api/v1/queues/senior/sheets` → HTTP 500.
4. As a finance officer, `GET /api/v1/queues/finance` → HTTP 500.
5. `GET /api/v1/reports/sheets` → HTTP 500.
6. `GET /api/v1/accounts/{accountId}/movements` for the account owning movement `...0011` → HTTP 422 `DATA_FAULT`.

## Suspected Code Paths

- `tests/E2E/seed-e2e-fixtures.php:646` — `'status' => 'FINANCE_REVIEW'` on sheet `...0016`
- `tests/E2E/seed-e2e-fixtures.php:800` — `'status' => 'FINANCE_REVIEW'` on sheet `...0024`
- `tests/E2E/seed-e2e-fixtures.php:294` — cleanup IN clause includes `'FINANCE_REVIEW'`
- `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` — `SheetStatus::from($row['status'])` throws `ValueError`
- `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:472` — `UnreadableRecordData` for dangling `source_revision_id`
- `lib/Domain/Workflow/SheetStatus.php` — valid cases: `OPEN`, `COST_CENTER`, `CORRECTION`, `SENIOR`, `FINANCE`, `COMPLETED`, `COMPLETED_WITH_REJECTIONS`

## Root Cause Hypothesis

**Confirmed.** Fixture data writes `FINANCE_REVIEW` (a `TransactionStatus` value: `AWAITING_FINANCE_REVIEW`) into the `SheetStatus` column. The `SheetStatus` enum has no `FINANCE_REVIEW` case, so `SheetStatus::from()` throws `ValueError`. `ValueError` extends `\Error`, not `\Exception`, so no `catch (\Throwable)` arm classifies it; it reaches `OcsErrorMapper`'s default 500 arm.

The dangling movement `...0011` (`source_revision_id = 16117`) references a revision id that does not exist in `pettycash_transaction_revisions`. The LEFT JOIN on `source_revision_id` yields NULL for `source_revision_public_id`, and `mapRow()` throws `UnreadableRecordData` → 422 `DATA_FAULT` (correct per FR-083; the data itself is corrupt).

## Proposed Remediation

**Preferred**: Correct the fixture infrastructure (not application code).

1. `seed-e2e-fixtures.php:646` — change `'status' => 'FINANCE_REVIEW'` to `'status' => 'FINANCE'` (valid `SheetStatus`).
2. `seed-e2e-fixtures.php:800` — same change.
3. `seed-e2e-fixtures.php:294` — change the cleanup IN clause `'FINANCE_REVIEW'` to `'FINANCE'` so stale-sheet cleanup matches valid statuses.
4. Clean up `nextcloud_iso_test`: remove the two invalid FINANCE_REVIEW sheets and their related data (transactions, revisions, decisions, evidence, audit events, movements), and remove the dangling movement `...0011`. Preserve Feature 011 demo data, contract fixtures, users, roles, currencies, cost centers, expense types.
5. Reconstruct a clean demonstration dataset (20 sheets, 100 transactions) through the actual application workflow in `nextcloud_iso_test`.

**Alternative** (defensive mapping): Guard `SheetStatus::from()` in `mapRow()` to throw `UnreadableRecordData` instead of `ValueError`. This does not fix the corrupt data and is not a substitute for fixture correction. Not preferred unless the owner also wants resilience against future out-of-enum writes.

## Files Likely to Change

- `tests/E2E/seed-e2e-fixtures.php` — fixture status corrections (lines 294, 646, 800)
- `.specify/bugs/e2e-fixture-data-integrity/assessment.md` (this file)
- `.specify/bugs/e2e-fixture-data-integrity/fix.md`
- `.specify/bugs/e2e-fixture-data-integrity/test.md`
- Database records in `nextcloud_iso_test` (cleanup + reconstruction)

## Tests to Add or Update

- Fixture regression: invalid sheet-state prevention (no `TransactionStatus` value in `SheetStatus` column).
- Fixture regression: dangling movement-to-revision prevention.
- Fixture regression: safe repeated fixture execution (idempotent, no duplicates).
- Fixture regression: isolation from unrelated records (Feature 011 demo data, contract fixtures preserved).
- Fixture regression: preservation of financial and audit relationships.

## Risks & Considerations

- **Financial**: cleanup deletes test-owned financial records; must not leave incorrect balances in retained accounts.
- **Data integrity**: never delete a subset of financial history while preserving an inconsistent authoritative account balance.
- **Scope**: protected `nextcloud` database must not be modified. All work in `nextcloud_iso_test`.
- **Repeatability**: demonstration dataset must survive a second execution without duplicates.
- **Workflow**: dataset must be created through actual application APIs, not direct status/deliberate-status inserts.

## Open Questions

- Whether to also add defensive enum hardening in `mapRow()` in addition to fixture correction (owner decision).
- Whether `FINANCE_REVIEW` should be added to `SheetStatus` (requires contract/spec review; not in `contracts/ocs-api.yaml`).

## Code Intelligence Used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`seed-e2e-fixtures.php`, `DbExpenseSheetRepository.php`, `SheetStatus.php`, `DbAccountMovementRepository.php`, `OcsErrorMapper.php`, `TransactionStatus.php`); tests=not yet run; runtime=verified (HTTP 500/422 reproduced in prior lab runs; `nextcloud_iso_test` confirmed as the app-configured `dbname`; two invalid sheets and one dangling movement confirmed in `nextcloud_iso_test`).

## Related Bug Records

- `sheets-page-load-error` — symptom resolved by fixture correction (FINANCE_REVIEW sheet status)
- `senior-queue-load-error` — symptom resolved by fixture correction (FINANCE_REVIEW sheet status)
- `finance-queue-load-error` — symptom resolved by fixture correction (FINANCE_REVIEW sheet status)
- `account-statement-data-fault` — symptom resolved by removing dangling movement ...0011; `UnreadableRecordData` protection preserved
- `reports-page-load-error` — sheets-report symptom resolved by fixture correction; accounts-report `createNamedParameters` typo is a separate code bug already fixed
