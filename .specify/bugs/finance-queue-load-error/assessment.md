# Bug Assessment: Finance queue load error

- **Slug**: finance-queue-load-error
- **Created**: 2026-12-01
- **Source**: pasted report (product owner browser screenshots, ~2026-12-01)
- **Verdict**: likely valid, needs reproduction
- **Severity**: high

## Report (summarised)

The Finance queue page fails to load and shows `pettycash.error.unexpected`. The owner captured this in a browser screenshot. No stack trace or network payload was supplied.

## Symptom

Navigating to the Finance Queue surface results in an error state instead of the finance-pending sheet/transaction list. The message `pettycash.error.unexpected` is displayed. This is the caller-facing text for HTTP 500 `UNEXPECTED_FAILURE` emitted by `OcsErrorMapper`'s default arm (`lib/Infrastructure/Http/OcsErrorMapper.php:163`).

## Reproduction

1. Open the application as a user with the `FINANCE` role.
2. Navigate to the Finance Queue page.
3. Observe: `pettycash.error.unexpected` error state instead of the queue.

[NEEDS CLARIFICATION: whether the failure occurs for all finance officers or only those with specific data conditions (e.g. sheets with incomplete references).]

## Affected routes and components

- **Route**: `GET /api/v1/queues/finance` (`appinfo/routes.php`, `review#index` with `stage=finance`)
- **Controller**: `lib/Controller/ReviewController.php:62-104` (`index()`)
- **Service**: `lib/Application/Workflow/FinanceQueue.php:30-49` (`getQueue()`)
- **Repository**: `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php:557-587` (`findForFinanceQueue()`)
- **Projection**: `lib/Controller/ReviewController.php:613-641` (`financeQueueItems()`) — calls `stageApprovedTotalsForSheets()` and `financeSheetMetadataBySheets()`
- **Frontend view**: `src/views/reviews/FinanceQueueView.vue`
- **Frontend store**: `src/stores/reviews.ts` (`fetchFinanceQueue()`, `fetchFinanceSheets()`, `error`)

## Relevant API endpoints

- `GET /api/v1/queues/finance` — returns transaction summaries stamped with sheet metadata (`sheetTitle`, `sheetOwnerId`, `sheetOwnerDisplayName`, `sheetSubmittedAt`, `stageApprovedTotals`)

## Suspected code paths

1. `ReviewController::index()` (`lib/Controller/ReviewController.php:62`)
   - Translates the `stage` slug to `WorkflowStage::Finance`
   - Calls `FinanceQueue::getQueue($page, $pageSize)`
   - For Finance only: calls `financeQueueItems($result['items'])` which stamps `stageApprovedTotals` and sheet metadata
   - Maps through `formatSummary()` → `TransactionPayloadFormatter::summary()`
   - Catches `\Throwable` → `$this->ocsErrorMapper->map($e)`

2. `FinanceQueue::getQueue()` (`lib/Application/Workflow/FinanceQueue.php:30`)
   - Checks the caller has the `FINANCE` role via `getUserRoles()`
   - Calls `transactionRepository->findForFinanceQueue($offset, $pageSize)` (`DbExpenseTransactionRepository.php:557`)
   - Also calls `findForFinanceQueue(0, 1000)` for the total count
   - `findForFinanceQueue()` selects transactions where `current_stage = Finance` AND `current_status IN (SENIOR_APPROVED, SENIOR_REJECTED)`, then maps each row through `mapRow()`
   - `mapRow()` (`DbExpenseTransactionRepository.php:810`) calls `$this->revisionRepository->findActiveByTransactionId()` and throws `UnreadableRecordData` if no active revision exists (line 827)

3. `ReviewController::financeQueueItems()` (`lib/Controller/ReviewController.php:613`)
   - Collects distinct sheet dbIds from the page's transactions
   - Calls `SheetPayloadFormatter::stageApprovedTotalsForSheets($sheetDbIds)` → `SheetSummaryQuery::totalsForSheet()` per sheet
   - Calls `SheetPayloadFormatter::financeSheetMetadataBySheets($sheetDbIds)` → loads sheets via `ExpenseSheetRepository::findById()` and projects metadata via `managerSummary()` → `SheetPayloadFormatter::mapRow()` → `getCurrencyCode()`/`getAccountReference()` → `UnreadableRecordData`

4. `OcsErrorMapper::map()` (`lib/Infrastructure/Http/OcsErrorMapper.php:65-164`)
   - `UnreadableRecordData` → 422 `DATA_FAULT` (line 133)
   - Default → 500 `UNEXPECTED_FAILURE`, message `pettycash.error.unexpected` (line 163)

## Root-cause hypothesis

The observed `pettycash.error.unexpected` is an HTTP 500 from `OcsErrorMapper`'s default arm. This means the exception is **not** `UnreadableRecordData` (which maps to 422 `DATA_FAULT`). The specific exception type has not been identified from source inspection alone.

Candidate sources of a non-`UnreadableRecordData` exception in the `GET /queues/finance` path:

- A `Doctrine\DBAL\Exception` or PDO exception from `findForFinanceQueue()` — the query filters by `current_stage` and `current_status` with an `IN` clause; a backend-specific SQL incompatibility could surface here.
- A PHP `TypeError` / `ValueError` from `WorkflowStage::from($row['current_stage'])` or `TransactionStatus::from($row['current_status'])` in `DbExpenseTransactionRepository::mapRow()`.
- A `Doctrine\DBAL\Exception` from `stageApprovedTotalsForSheets()` or `financeSheetMetadataBySheets()` — these run batched queries over distinct sheet IDs.
- An exception from `UserDirectory::displayName()` in `SheetPayloadFormatter::displayNameOf()` when projecting sheet metadata.

## Confirmed root cause

None confirmed from source inspection. The `pettycash.error.unexpected` message is confirmed to be the 500 default-arm text; the underlying exception type is not yet identified.

**Root-cause confidence**: medium (error message class confirmed; specific exception not yet identified)

## Relationship to existing bug assessments

This is distinct from:
- `.specify/bugs/fin-queue-metadata/` — already verified/fixed; that defect was missing sheet metadata fields, not a 500 error.
- `.specify/bugs/finance-queue-status-and-sheet-retention/` — already verified; Defect A was a frontend status-classification bug, Defect B was a specification gap about retained sheets. Neither produced `pettycash.error.unexpected`.

This assessment covers a new failure mode: the Finance queue endpoint itself returning HTTP 500.

## Severity and rationale

**High**. The Finance queue is the primary work surface for finance officers. A 500 blocks all finance decisions (approve/reject/return) and prevents settlement processing. This directly blocks workflow progression at the Finance stage.

## Proposed remediation

Smallest safe correction depends on the identified exception:

1. If a raw DB exception escapes `findForFinanceQueue()`, `stageApprovedTotalsForSheets()`, or `financeSheetMetadataBySheets()`: the persistence or service layer should catch and reclassify so `UnreadableRecordData` answers 422 `DATA_FAULT` and other faults answer 500 via `OcsErrorMapper` (already the default behavior).
2. If a PHP type/enum error occurs in `mapRow()`: guard the coercion.

**Files likely to change**: `lib/Controller/ReviewController.php`, `lib/Application/Workflow/FinanceQueue.php`, `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php`, `lib/Infrastructure/Http/SheetPayloadFormatter.php`, `lib/Infrastructure/Http/OcsErrorMapper.php` (only if classification needs adjustment).

**Tests to add or update**:
- Contract test asserting `GET /queues/finance` answers 422 `DATA_FAULT` (not 500) when a transaction in scope has no active revision or a sheet has an unreadable currency/account reference.
- Contract test asserting `GET /queues/finance` answers 500 `pettycash.error.unexpected` only for genuinely unexpected exceptions.

## Risks

- **Financial**: none directly — no data is mutated by a read.
- **Authorization**: none — the endpoint is already gated by the `FINANCE` role inside `FinanceQueue::getQueue()`.
- **Data integrity**: none — no writes occur.
- **Observability**: a 500 with `pettycash.error.unexpected` hides the underlying fault from the caller and logs it.

## Evidence addendum (reproduced against lab http://localhost:8081)

### Reproduction status: confirmed

`GET /api/v1/queues/finance` returns HTTP 500 `UNEXPECTED_FAILURE` for both `pettycash-test-user` and `pettycash-e2e` (any user with the FINANCE role who has finance-visible sheets with `status = 'FINANCE_REVIEW'`).

### Exact failing request and response

Request: `GET /ocs/v2.php/apps/pettycash/api/v1/queues/finance?page=1&pageSize=25` as `pettycash-test-user`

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

Same root cause as `sheets-page-load-error` and `senior-queue-load-error`: `ValueError`: `"FINANCE_REVIEW" is not a valid backing value for enum OCA\PettyCash\Domain\Workflow\SheetStatus`

Thrown at `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`:
```php
$sheet->status = SheetStatus::from($row['status']);
```

Call path: `ReviewController::index()` (`lib/Controller/ReviewController.php:62-104`) → `FinanceQueue::getQueue()` → `ReviewController::financeQueueItems()` (`lib/Controller/ReviewController.php:613-641`) → `SheetPayloadFormatter::financeSheetMetadataBySheets()` (`lib/Infrastructure/Http/SheetPayloadFormatter.php:445-459`) → `DbExpenseSheetRepository::findById()` → `mapRow()` → `SheetStatus::from('FINANCE_REVIEW')`.

`ValueError` extends `\Error`, not `\Exception`, so it reaches `OcsErrorMapper`'s `default` arm at `OcsErrorMapper.php:163` → HTTP 500 `UNEXPECTED_FAILURE`. The exception message is logged in full but withheld from the caller.

The failure occurs in `financeQueueItems()` (the finance-only sheet metadata stamp), not in `findForFinanceQueue()` itself. The transaction rows are fetched fine; the 500 happens when stamping sheet metadata for sheets with `FINANCE_REVIEW` status.

### Relevant source location

- Throw site: `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` (`SheetStatus::from($row['status'])` in `mapRow()`)
- Call path: `ReviewController::financeQueueItems()` (`lib/Controller/ReviewController.php:613`) → `SheetPayloadFormatter::financeSheetMetadataBySheets()` (`lib/Infrastructure/Http/SheetPayloadFormatter.php:454`) → `DbExpenseSheetRepository::findById()` (`lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:30-38`)
- Enum definition: `lib/Domain/Workflow/SheetStatus.php`
- Error mapper default arm: `lib/Infrastructure/Http/OcsErrorMapper.php:163`

### Affected data

Sheets with `status = 'FINANCE_REVIEW'` in `pettycash_expense_sheets`. Confirmed in the lab: sheet `e2e00000-0000-4000-8000-000000000016` and sheet `e2e00000-0000-4000-8000-000000000024`. The finance queue fails for any finance officer whose scope includes such a sheet — which is all finance officers, since the finance stage is a shared queue with no cost-center scoping.

### Isolated or systemic

**Systemic.** Same root cause as `sheets-page-load-error` and `senior-queue-load-error`: any code path that hydrates a sheet row through `DbExpenseSheetRepository::mapRow()` on a `FINANCE_REVIEW` sheet throws `ValueError` → 500. Because the finance queue is a shared queue, every finance officer is affected when any finance-visible sheet has `FINANCE_REVIEW` status.

### Recommended minimal remediation

Owner decision required. Same candidates as `sheets-page-load-error`:

1. **Data repair**: Update `FINANCE_REVIEW` sheets to a valid `SheetStatus` value.
2. **Defensive mapping**: Guard `SheetStatus::from()` in `DbExpenseSheetRepository::mapRow()` so an out-of-enum status throws `UnreadableRecordData` → 422 `DATA_FAULT` instead of `ValueError` → 500.
3. **Broader enum hardening**: Audit all `BackedEnum::from()` calls on persisted columns.

No source modification is authorized in this batch.

### Required regression tests

- Contract test: `GET /queues/finance` answers 422 `DATA_FAULT` (not 500) when a finance-visible sheet has an out-of-enum `status` value.
- Contract test: `GET /queues/finance` answers 200 for all sheets with valid statuses (regression guard).
- Contract test: `GET /queues/finance` transaction items are still returned even when `financeQueueItems()` would fault on one sheet (partial-failure tolerance).

### Remaining owner decisions

- Whether to repair the `FINANCE_REVIEW` sheet rows in the database, or to harden the mapping layer (or both).
- Whether `FINANCE_REVIEW` should be added to the `SheetStatus` enum (requires contract/spec review).

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`ReviewController.php`, `FinanceQueue.php`, `DbExpenseSheetRepository.php`, `SheetPayloadFormatter.php`, `SheetStatus.php`, `OcsErrorMapper.php`); tests=not run (PHPUnit suite timed out in lab); runtime=verified (HTTP 500 reproduced; Nextcloud log captured `ValueError` with full stack trace showing `financeQueueItems()` → `financeSheetMetadataBySheets()` → `findById()` → `mapRow()` → `SheetStatus::from('FINANCE_REVIEW')`).

---
**Next suggested step**: `bug-fix slug=finance-queue-load-error` (pending owner review of this assessment).