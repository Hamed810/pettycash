# Bug Assessment: Senior Manager queue load error

- **Slug**: senior-queue-load-error
- **Created**: 2026-12-01
- **Source**: pasted report (product owner browser screenshots, ~2026-12-01)
- **Verdict**: likely valid, needs reproduction
- **Severity**: high

## Report (summarised)

The Senior Manager queue page fails to load and shows `pettycash.error.unexpected`. The owner captured this in a browser screenshot. No stack trace or network payload was supplied.

## Symptom

Navigating to the Senior Queue surface results in an error state instead of the senior-pending sheet list. The message `pettycash.error.unexpected` is displayed. This is the caller-facing text for HTTP 500 `UNEXPECTED_FAILURE` emitted by `OcsErrorMapper`'s default arm (`lib/Infrastructure/Http/OcsErrorMapper.php:163`).

## Reproduction

1. Open the application as a user with the `SENIOR_MANAGER` role and at least one active cost-centre assignment.
2. Navigate to the Senior Queue page.
3. Observe: `pettycash.error.unexpected` error state instead of the queue.

[NEEDS CLARIFICATION: whether the failure occurs for all senior managers or only those with specific cost-centre scope or specific transaction data.]

## Affected routes and components

- **Route**: `GET /api/v1/queues/senior` (`appinfo/routes.php`, `review#index` with `stage=senior`)
- **Controller**: `lib/Controller/ReviewController.php:62-104` (`index()`)
- **Service**: `lib/Application/Workflow/ManagementReviewService.php:1016-1035` (`getSeniorQueue()`)
- **Repository**: `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:123-151` (`findByCostCenterIds()`)
- **Frontend view**: `src/views/reviews/SeniorQueueView.vue`
- **Frontend store**: `src/stores/reviews.ts` (`fetchSeniorQueue()`, `error`)

## Relevant API endpoints

- `GET /api/v1/queues/senior` — returns transaction summaries for the Senior stage queue

## Suspected code paths

1. `ReviewController::index()` (`lib/Controller/ReviewController.php:62`)
   - Translates the `stage` slug to `WorkflowStage::Senior`
   - Calls `ManagementReviewService::getSeniorQueue($page, $pageSize)`
   - Maps results through `formatSummary()` → `TransactionPayloadFormatter::summary()`
   - Catches `\Throwable` → `$this->ocsErrorMapper->map($e)`

2. `ManagementReviewService::getSeniorQueue()` (`lib/Application/Workflow/ManagementReviewService.php:1016`)
   - Resolves managed cost-centre IDs via `managedCostCenterIds()`
   - Calls `paginateUniqueQueue()` → `transactionRepository->findByCostCenterIds($managedCostCenterIds, WorkflowStage::Senior)`
   - `findByCostCenterIds()` (`lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:123`) joins `pettycash_transaction_revisions` and maps each row through `mapRow()`
   - `mapRow()` (`DbExpenseTransactionRepository.php:810`) calls `$this->revisionRepository->findActiveByTransactionId()` and throws `UnreadableRecordData` if no active revision exists (line 827)

3. `OcsErrorMapper::map()` (`lib/Infrastructure/Http/OcsErrorMapper.php:65-164`)
   - `UnreadableRecordData` → 422 `DATA_FAULT` (line 133)
   - Default → 500 `UNEXPECTED_FAILURE`, message `pettycash.error.unexpected` (line 163)

## Root-cause hypothesis

The observed `pettycash.error.unexpected` is an HTTP 500 from `OcsErrorMapper`'s default arm. This means the exception is **not** `UnreadableRecordData` (which maps to 422 `DATA_FAULT`). The specific exception type has not been identified from source inspection alone.

Candidate sources of a non-`UnreadableRecordData` exception in the `GET /queues/senior` path:

- A `Doctrine\DBAL\Exception` or PDO exception from `findByCostCenterIds()` — the query joins `pettycash_transactions` to `pettycash_transaction_revisions` on `active_revision_id` and filters by `r.cost_center_id IN (...)`. A missing index, type mismatch, or backend-specific SQL incompatibility could surface here.
- A PHP `TypeError` / `ValueError` from `WorkflowStage::from($row['current_stage'])` or `TransactionStatus::from($row['current_status'])` in `DbExpenseTransactionRepository::mapRow()`.
- A `Doctrine\DBAL\Exception` from `paginateUniqueQueue()`'s `usort()` or array operations (unlikely but possible if `dbId` is null on an unexpected row shape).

## Confirmed root cause

None confirmed from source inspection. The `pettycash.error.unexpected` message is confirmed to be the 500 default-arm text; the underlying exception type is not yet identified.

**Root-cause confidence**: medium (error message class confirmed; specific exception not yet identified)

## Severity and rationale

**High**. The Senior Queue is the primary work surface for senior managers. A 500 blocks all senior review decisions (approve/reject/return) for all transactions in scope. This directly prevents workflow progression at the Senior stage.

## Proposed remediation

Smallest safe correction depends on the identified exception:

1. If a raw DB exception escapes `findByCostCenterIds()` or `paginateUniqueQueue()`: the persistence or service layer should catch and reclassify so `UnreadableRecordData` answers 422 `DATA_FAULT` and other faults answer 500 via `OcsErrorMapper` (already the default behavior).
2. If a PHP type/enum error occurs in `mapRow()`: guard the coercion.

**Files likely to change**: `lib/Controller/ReviewController.php`, `lib/Application/Workflow/ManagementReviewService.php`, `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php`, `lib/Infrastructure/Http/OcsErrorMapper.php` (only if classification needs adjustment).

**Tests to add or update**:
- Contract test asserting `GET /queues/senior` answers 422 `DATA_FAULT` (not 500) when a transaction in scope has no active revision (unreadable record).
- Contract test asserting `GET /queues/senior` answers 500 `pettycash.error.unexpected` only for genuinely unexpected exceptions.

## Risks

- **Financial**: none directly — no data is mutated by a read.
- **Authorization**: none — the endpoint is already scoped to the acting senior manager's cost-centre assignments.
- **Data integrity**: none — no writes occur.
- **Observability**: a 500 with `pettycash.error.unexpected` hides the underlying fault from the caller and logs it.

## Evidence addendum (reproduced against lab http://localhost:8081)

### Reproduction status: confirmed (endpoint-dependent)

`GET /api/v1/queues/senior` (transaction queue) returns HTTP 200 for both `pettycash-test-user` and `pettycash-e2e`. `GET /api/v1/queues/senior/sheets` (senior sheet list) returns HTTP 500 `UNEXPECTED_FAILURE` for `pettycash-e2e` (who owns sheets with `status = 'FINANCE_REVIEW'`). The failure is in the senior **sheet list** endpoint, not the senior transaction queue.

### Exact failing request and response

Request: `GET /ocs/v2.php/apps/pettycash/api/v1/queues/senior/sheets?page=1&pageSize=100` as `pettycash-e2e`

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

Same root cause as `sheets-page-load-error`: `ValueError`: `"FINANCE_REVIEW" is not a valid backing value for enum OCA\PettyCash\Domain\Workflow\SheetStatus`

Thrown at `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`:
```php
$sheet->status = SheetStatus::from($row['status']);
```

Call path for the senior sheet list: `ReviewController::seniorSheets()` (`lib/Controller/ReviewController.php:204-227`) → `ManagementReviewService::getSeniorSheetsForManager()` → `SheetPayloadFormatter::seniorQueueSummary()` → `SheetPayloadFormatter::summary()` → `DbExpenseSheetRepository::mapRow()` → `SheetStatus::from('FINANCE_REVIEW')`.

`ValueError` extends `\Error`, not `\Exception`, so it reaches `OcsErrorMapper`'s `default` arm at `OcsErrorMapper.php:163` → HTTP 500 `UNEXPECTED_FAILURE`.

The senior **transaction queue** (`GET /queues/senior`) does not call `SheetPayloadFormatter::mapRow()` — it uses `TransactionPayloadFormatter::summary()` — so it returns 200 even when `FINANCE_REVIEW` sheets exist.

### Relevant source location

- Throw site: `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` (`SheetStatus::from($row['status'])` in `mapRow()`)
- Call path: `ReviewController::seniorSheets()` (`lib/Controller/ReviewController.php:204`) → `seniorQueueSummary()` → `summary()` → `mapRow()`
- Enum definition: `lib/Domain/Workflow/SheetStatus.php`
- Error mapper default arm: `lib/Infrastructure/Http/OcsErrorMapper.php:163`

### Affected data

Sheets with `status = 'FINANCE_REVIEW'` in `pettycash_expense_sheets`. Confirmed in the lab: sheet `e2e00000-0000-4000-8000-000000000016` and sheet `e2e00000-0000-4000-8000-000000000024`. The senior sheet list (`GET /queues/senior/sheets`) fails for any manager whose scope includes such a sheet.

### Isolated or systemic

**Systemic within the data condition.** Same root cause as `sheets-page-load-error` and `finance-queue-load-error`: any code path that hydrates a sheet row through `DbExpenseSheetRepository::mapRow()` on a `FINANCE_REVIEW` sheet throws `ValueError` → 500. This includes `GET /sheets`, `GET /reports/sheets`, `GET /queues/finance`, `GET /queues/senior/sheets`, and per-sheet review reads.

### Recommended minimal remediation

Owner decision required. Same candidates as `sheets-page-load-error`:

1. **Data repair**: Update `FINANCE_REVIEW` sheets to a valid `SheetStatus` value.
2. **Defensive mapping**: Guard `SheetStatus::from()` in `DbExpenseSheetRepository::mapRow()` so an out-of-enum status throws `UnreadableRecordData` → 422 `DATA_FAULT` instead of `ValueError` → 500.
3. **Broader enum hardening**: Audit all `BackedEnum::from()` calls on persisted columns.

No source modification is authorized in this batch.

### Required regression tests

- Contract test: `GET /queues/senior/sheets` answers 422 `DATA_FAULT` (not 500) when a listed sheet has an out-of-enum `status` value.
- Contract test: `GET /queues/senior/sheets` answers 200 for all sheets with valid statuses (regression guard).
- Contract test: `GET /queues/senior` (transaction queue) continues to answer 200 regardless of sheet status (it uses a different formatter path).

### Remaining owner decisions

- Whether to repair the `FINANCE_REVIEW` sheet rows in the database, or to harden the mapping layer (or both).
- Whether `FINANCE_REVIEW` should be added to the `SheetStatus` enum (requires contract/spec review).

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`ReviewController.php`, `DbExpenseSheetRepository.php`, `SheetStatus.php`, `OcsErrorMapper.php`, `SheetPayloadFormatter.php`); tests=not run (PHPUnit suite timed out in lab); runtime=verified (HTTP 500 reproduced on `queues/senior/sheets`; HTTP 200 on `queues/senior`; Nextcloud log captured `ValueError` with full stack trace).

---
**Next suggested step**: `bug-fix slug=senior-queue-load-error` (pending owner review of this assessment).