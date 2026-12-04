# Bug Assessment: Sheets page load error

- **Slug**: sheets-page-load-error
- **Created**: 2026-12-01
- **Source**: pasted report (product owner browser screenshots, ~2026-12-01)
- **Verdict**: likely valid, needs reproduction
- **Severity**: high

## Report (summarised)

The Sheets page (`/sheets`) fails to load and shows `pettycash.error.unexpected`. The owner captured this in a browser screenshot. No stack trace or network payload was supplied.

## Symptom

Navigating to the Sheets list surface results in an error state instead of the sheet list. The message `pettycash.error.unexpected` is displayed. This is the caller-facing text for HTTP 500 `UNEXPECTED_FAILURE` emitted by `OcsErrorMapper`'s default arm (`lib/Infrastructure/Http/OcsErrorMapper.php:163`).

## Reproduction

1. Open the application as a purchaser (any authenticated user with the PettyCash app enabled).
2. Navigate to the Sheets page (`/sheets`).
3. Observe: `pettycash.error.unexpected` error state instead of the sheet list.

[NEEDS CLARIFICATION: whether the failure occurs for all users or only users who own sheets with incomplete stored references. Whether it occurs on first load or after a specific action such as applying a filter.]

## Affected routes and components

- **Route**: `GET /api/v1/sheets` (`appinfo/routes.php`, `sheet#index`)
- **Controller**: `lib/Controller/SheetController.php:94-122` (`index()`)
- **Frontend view**: `src/views/sheets/SheetListView.vue`
- **Frontend store**: `src/stores/sheets.ts` (`loadSheets()`, `listError`)
- **API service**: `src/services/sheetsApi.ts` (`listSheets()`)

## Relevant API endpoints

- `GET /api/v1/sheets` — returns `SheetPage` (`items: SheetSummary[]`, `total`, `page`, `pageSize`)

## Suspected code paths

1. `SheetController::index()` (`lib/Controller/SheetController.php:94`)
   - `SheetListFilterFactory::fromQuery()` — validates `status`, `currency`, `from`, `to`; throws `InvalidArgumentException` → 422 `VALIDATION_FAILED`
   - `SheetService::listSheets()` → `DbExpenseSheetRepository::findByOwnerUid()` → `array_map([$this, 'mapRow'], $rows)`
   - `DbExpenseSheetRepository::mapRow()` (`lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:344`) — calls `getCurrencyCode()` and `getAccountReference()`, both throw `UnreadableRecordData` → 422 `DATA_FAULT`
   - `SheetPayloadFormatter::summaries()` → `summary()` per sheet — calls `totals()`, `latestActiveRevisionNumber()`, `expenseDateRangeForSheet()`
   - `latestActiveRevisionNumber()` → `transactionRepository->findBySheetId()` → `DbExpenseTransactionRepository::mapRow()` → `findActiveByTransactionId()` → `UnreadableRecordData` if no active revision

2. `OcsErrorMapper::map()` (`lib/Infrastructure/Http/OcsErrorMapper.php:65-164`)
   - `UnreadableRecordData` → 422 `DATA_FAULT` (line 133)
   - Default (any other `\Throwable`) → 500 `UNEXPECTED_FAILURE`, message `pettycash.error.unexpected` (line 163)

## Root-cause hypothesis

The observed `pettycash.error.unexpected` is an HTTP 500 from `OcsErrorMapper`'s default arm. This means the exception is **not** `UnreadableRecordData` (which maps to 422 `DATA_FAULT`). The specific exception type has not been identified from source inspection alone.

Candidate sources of a non-`UnreadableRecordData` exception in the `GET /sheets` path:

- A `Doctrine\DBAL\Exception` or PDO exception from `findByOwnerUid()`, `countByOwnerUid()`, `expenseDateRanges()`, `totalsForSheet()`, or `findBySheetId()` — e.g. a missing index, a type mismatch, or a backend-specific SQL incompatibility.
- A PHP `TypeError` / `ValueError` from enum coercion (`SheetStatus::from()`, `TransactionStatus::from()`) in `mapRow()`.
- An exception from `UserDirectory::displayName()` or `UserDirectory::exists()` in `SheetPayloadFormatter::displayNameOf()`.

The three existing `UnreadableRecordData` contract tests (`DataIntegritySheetCurrencyTest`, `DataIntegritySheetAccountTest`) assert 422 `DATA_FAULT` for broken sheet currency and account references, confirming those paths are already mapped correctly. A 500 therefore indicates a different fault class.

## Confirmed root cause

None confirmed from source inspection. The `pettycash.error.unexpected` message is confirmed to be the 500 default-arm text; the underlying exception type is not yet identified.

**Root-cause confidence**: medium (error message class confirmed; specific exception not yet identified)

## Severity and rationale

**High**. The Sheets page is a primary purchaser surface. A 500 blocks the entire list workflow: no sheet creation, editing, submission, or deletion can begin from this surface. All users are affected, not only those with corrupt data, if the fault is in a shared code path (e.g. `summaries()` or `totals()`).

## Proposed remediation

Smallest safe correction depends on the identified exception:

1. If a raw DB exception escapes `listSheets()` or `summaries()`: wrap or translate it so `UnreadableRecordData` (data faults) answers 422 and other faults are logged and answered 500 with the unexpected message — which is already the `OcsErrorMapper` behavior. The fix would be in the persistence or service layer to catch and reclassify.
2. If a PHP type/enum error occurs in `mapRow()`: guard the coercion or clean the offending data.
3. If `UserDirectory` throws: guard the display-name resolution.

**Files likely to change**: `lib/Controller/SheetController.php`, `lib/Application/Expense/SheetService.php`, `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php`, `lib/Infrastructure/Http/SheetPayloadFormatter.php`, `lib/Infrastructure/Http/OcsErrorMapper.php` (only if the classification itself needs adjustment).

**Tests to add or update**:
- Contract test asserting `GET /sheets` answers 422 `DATA_FAULT` (not 500) when a sheet in the caller's list has an unreadable currency or account reference — extends the existing `DataIntegritySheetCurrencyTest` / `DataIntegritySheetAccountTest` pattern to the list endpoint path through `summaries()`.
- Contract test asserting `GET /sheets` answers 500 `pettycash.error.unexpected` only for genuinely unexpected exceptions, not for data faults.

## Risks

- **Financial**: none directly — no data is mutated by a read.
- **Authorization**: none — the endpoint is already owner-scoped.
- **Data integrity**: none — no writes occur.
- **Observability**: a 500 with `pettycash.error.unexpected` hides the underlying fault from the caller and logs it; an operator cannot distinguish a transient server fault from a data fault without inspecting the log.

## Evidence addendum (reproduced against lab http://localhost:8081)

### Reproduction status: confirmed (user-dependent)

`GET /api/v1/sheets` returns HTTP 500 `UNEXPECTED_FAILURE` for `pettycash-e2e` (who owns sheets with `status = 'FINANCE_REVIEW'`), but HTTP 200 for `pettycash-test-user` (who owns no such sheets). The failure is data-dependent, not universal.

### Exact failing request and response

Request: `GET /ocs/v2.php/apps/pettycash/api/v1/sheets?page=1&pageSize=25` as `pettycash-e2e`

Response: HTTP 500
```xml
<ocs>
 <meta>
  <status>failure</status>
  <statuscode>500</statuscode>
  <message></message>
 </meta>
 <data>
  <error>
   <code>UNEXPECTED_FAILURE</code>
   <message>pettycash.error.unexpected</message>
  </error>
 </data>
</ocs>
```

### Confirmed root cause

`ValueError`: `"FINANCE_REVIEW" is not a valid backing value for enum OCA\PettyCash\Domain\Workflow\SheetStatus`

Thrown at `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`:
```php
$sheet->status = SheetStatus::from($row['status']);
```

The database contains sheets with `status = 'FINANCE_REVIEW'` (e.g. sheet `e2e00000-0000-4000-8000-000000000016`, "E2E Finance Review Sheet"), but `FINANCE_REVIEW` is **not** a case of the `SheetStatus` backed enum (`lib/Domain/Workflow/SheetStatus.php` declares `OPEN`, `COST_CENTER`, `CORRECTION`, `SENIOR`, `FINANCE`, `COMPLETED`, `COMPLETED_WITH_REJECTIONS` only). `FINANCE_REVIEW` is a `TransactionStatus` value (`AWAITING_FINANCE_REVIEW`), not a sheet status.

`ValueError` extends `\Error`, not `\Exception`, so no `catch (\Throwable)` arm in `OcsErrorMapper` classifies it — it reaches the `default` arm at `OcsErrorMapper.php:163` → HTTP 500 `UNEXPECTED_FAILURE` with `pettycash.error.unexpected`. The exception message is logged in full but withheld from the caller.

### Relevant source location

- Throw site: `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` (`SheetStatus::from($row['status'])` in `mapRow()`)
- Call path: `SheetController::index()` (`lib/Controller/SheetController.php:94-122`) → `SheetService::listSheets()` → `DbExpenseSheetRepository::findByOwnerUid()` → `array_map([$this, 'mapRow'], $rows)`
- Enum definition: `lib/Domain/Workflow/SheetStatus.php`
- Error mapper default arm: `lib/Infrastructure/Http/OcsErrorMapper.php:163`

### Affected data

Sheets with `status = 'FINANCE_REVIEW'` in `pettycash_expense_sheets`. Confirmed in the lab: sheet `e2e00000-0000-4000-8000-000000000016` and sheet `e2e00000-0000-4000-8000-000000000024`. Any user who owns such a sheet hits the 500 on `GET /sheets`.

### Isolated or systemic

**Systemic within the data condition.** Every code path that hydrates a sheet row through `DbExpenseSheetRepository::mapRow()` and calls `SheetStatus::from()` on a `FINANCE_REVIEW` status will throw `ValueError` → 500. This includes `GET /sheets`, `GET /reports/sheets`, and the per-sheet review reads that call `SheetPayloadFormatter::summary()`/`managerSummary()`. It is not limited to one endpoint.

### Recommended minimal remediation

Owner decision required. Candidate approaches:

1. **Data repair**: Update the `FINANCE_REVIEW` sheets in `pettycash_expense_sheets` to a valid `SheetStatus` value (e.g. `FINANCE`). This fixes the symptom but not the latent fragility: any future sheet written with an out-of-enum status repeats the fault.
2. **Defensive mapping**: Guard `SheetStatus::from()` in `DbExpenseSheetRepository::mapRow()` (and any other `::from()` enum coercion on stored data) so an unreadable status throws `UnreadableRecordData` → 422 `DATA_FAULT` instead of `ValueError` → 500. This makes the endpoint resilient to out-of-enum stored values.
3. **Broader enum hardening**: Audit all `BackedEnum::from()` calls on persisted columns for the same class of fault.

No source modification is authorized in this batch.

### Required regression tests

- Contract test: `GET /sheets` answers 422 `DATA_FAULT` (not 500) when a listed sheet has an out-of-enum `status` value.
- Contract test: `GET /sheets` answers 200 for all sheets with valid statuses (regression guard).
- Unit test: `DbExpenseSheetRepository::mapRow()` handles an out-of-enum `status` without throwing `ValueError`.

### Remaining owner decisions

- Whether to repair the `FINANCE_REVIEW` sheet rows in the database, or to harden the mapping layer (or both).
- Whether `FINANCE_REVIEW` should be added to the `SheetStatus` enum (requires contract/spec review since it is not in `contracts/ocs-api.yaml`).

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`SheetController.php`, `DbExpenseSheetRepository.php`, `SheetStatus.php`, `OcsErrorMapper.php`); tests=not run (PHPUnit suite timed out in lab); runtime=verified (HTTP 500 reproduced; Nextcloud log captured `ValueError` with full stack trace).

---
**Next suggested step**: `bug-fix slug=sheets-page-load-error` (pending owner review of this assessment).