# Bug Assessment: Finance queue /sheets endpoint returns HTTP 500

- **Slug**: finance-queue-sheets-500
- **Created**: 2026-12-25
- **Source**: pasted text (browser console stack trace, no URL)
- **Verdict**: valid
- **Severity**: high

## Report (verbatim)

```
Finance queue error . http.ts:106  GET http://192.168.183.129:8081/ocs/v2.php/apps/pettycash/api/v1/queues/finance/sheets?page=1&pageSize=100 500 (Internal Server Error)
(anonymous) @ xhr.js:275
(anonymous) @ xhr.js:18
(anonymous) @ dispatchRequest.js:52
Promise.then
_request @ Axios.js:203
request @ Axios.js:42
(anonymous) @ bind.js:12
ocs @ http.ts:106
fetchFinanceSheets @ reviewsApi.ts:164
fetchAllFinanceSheets @ reviewsApi.ts:198
fetchFinanceSheets @ reviews.ts:469
(anonymous) @ pinia.mjs:1400
refresh @ FinanceQueueView.vue:1093
```

## Symptom

Opening/refreshing the Finance Queue makes `refresh()` (`FinanceQueueView.vue:1093`) call `reviewsStore.fetchFinanceSheets()`, which issues `GET /ocs/v2.php/apps/pettycash/api/v1/queues/finance/sheets?page=1&pageSize=100` via `reviewsApi.fetchAllFinanceSheets()` → `fetchFinanceSheets()` (`reviewsApi.ts:164`) → `ocs()` (`http.ts:106`). The backend answers HTTP 500 `Internal Server Error` instead of a `FinanceSheetListPage`. The same `ValueError → 500` root cause already confirmed for `GET /queues/finance` (bug `finance-queue-load-error`) applies here because both endpoints hydrate sheets through `DbExpenseSheetRepository::mapRow()`.

## Reproduction

1. Log in as a user with the `FINANCE` role.
2. Open the Finance Queue page (triggers `refresh()` → `fetchFinanceSheets()`).
3. Observe: `GET /queues/finance/sheets?page=1&pageSize=100` returns HTTP 500; the store records the failure and the sheet list renders its error state.

[NEEDS CLARIFICATION: whether a sheet with `status = 'FINANCE_REVIEW'` exists in the connected database/scope, since the throw only fires when hydrating such a sheet; confirmed present in the lab for `finance-queue-load-error`.]

## Suspected Code Paths

- `src/services/reviewsApi.ts:164` (`fetchFinanceSheets`) — issues `ocs('/queues/finance/sheets', ...)`; matches the stack frame.
- `src/services/reviewsApi.ts:198` (`fetchAllFinanceSheets`) — all-pages loop using pageSize=100; matches the reported `pageSize=100` and `page=1`.
- `src/stores/reviews.ts:469` (`fetchFinanceSheets`) — store wrapper that surfaces the error.
- `src/views/reviews/FinanceQueueView.vue:1093` (`refresh`) — caller that invokes both `fetchFinanceQueue()` and `fetchFinanceSheets()`.
- `src/services/http.ts:106` (`ocs`) — the Axios call that surfaces the 500.
- `appinfo/routes.php:64` — `GET /api/v1/queues/finance/sheets` → `review#financeSheets`.
- `lib/Controller/ReviewController.php:282` (`financeSheets`) — calls `getFinanceSheets()` then `stageApprovedTotalsForSheets()`; catches `\Throwable` → `ocsErrorMapper->map($e)`.
- `lib/Application/Workflow/ManagementReviewService.php:1337` (`getFinanceSheets`) — calls `financeSheetListRows()` then hydrates each page's sheet via `findById()` (line 1411).
- `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` (`mapRow`) — `$sheet->status = SheetStatus::from($row['status']);` throws `ValueError` for `status = 'FINANCE_REVIEW'`.
- `lib/Domain/Workflow/SheetStatus.php` — enum has no `FINANCE_REVIEW` case (OPEN, COST_CENTER, CORRECTION, SENIOR, FINANCE, COMPLETED, COMPLETED_WITH_REJECTIONS), so `SheetStatus::from('FINANCE_REVIEW')` throws.
- `lib/Infrastructure/Http/OcsErrorMapper.php:163` — default arm maps non-`UnreadableRecordData` throwables to HTTP 500 `UNEXPECTED_FAILURE` / `pettycash.error.unexpected`.

## Root Cause Hypothesis

**Confidence: high.** The same root cause already confirmed for bug `finance-queue-load-error`: any finance-visible sheet persisted with `status = 'FINANCE_REVIEW'` causes `SheetStatus::from('FINANCE_REVIEW')` to throw a PHP `ValueError` (which extends `\Error`, not `\Exception`) at `DbExpenseSheetRepository::mapRow()` (`lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`) during sheet hydration. `GET /queues/finance/sheets` hydrates sheets in two places — `ManagementReviewService::getFinanceSheets()` via `findById()` (line 1411) and `ReviewController::financeSheets()` via `stageApprovedTotalsForSheets()` (line 291) — so the first `FINANCE_REVIEW` sheet on the page throws. The `catch (\Throwable $e)` in `financeSheets()` (line 305) catches it and `OcsErrorMapper::map()` routes it to the default 500 arm because it is not `UnreadableRecordData`. This is systemic, not isolated: the finance queue is a shared scope, so every finance officer is affected when any finance-visible sheet carries `FINANCE_REVIEW`.

## Proposed Remediation

**Preferred**: Reuse the remediation already approved for `finance-queue-load-error` (owner decision pending there), applied once and benefiting both endpoints:

- **Option A (data repair)**: Update `FINANCE_REVIEW` sheets in `pettycash_expense_sheets` to a valid `SheetStatus` value (e.g. `FINANCE`). Fastest, no code change, but does not prevent recurrence if the status can be written again.
- **Option B (defensive mapping)**: Guard `SheetStatus::from()` in `DbExpenseSheetRepository::mapRow()` (`lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`) so an out-of-enum persisted status throws `UnreadableRecordData` → 422 `DATA_FAULT` instead of `ValueError` → 500. Keeps the endpoint alive and surfaces a classified fault. This is the layer fix that prevents recurrence regardless of endpoint.
- **Option C (enum hardening)**: Audit all `BackedEnum::from()` calls on persisted columns and/or add `FINANCE_REVIEW` to `SheetStatus` (requires contract/spec review).

The smallest safe change for this batch is **Option B** in `DbExpenseSheetRepository::mapRow()`, since the throw site is shared by every sheet-hydrating path (`/queues/finance`, `/queues/finance/sheets`, `/queues/finance/sheets/{sheetId}`, `/returns`, etc.).

**Files likely to change**:
- `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php` (mapRow guard)
- `tests/Contract/Controller/FinanceReviewControllerTest.php` (contract regression test)

**Tests to add or update**:
- Contract test: `GET /queues/finance/sheets` answers 422 `DATA_FAULT` (not 500) when a finance-visible sheet has an out-of-enum `status` such as `FINANCE_REVIEW`.
- Contract test: `GET /queues/finance/sheets` answers 200 for all sheets with valid statuses (regression guard).
- Extend the existing `financeSheets()` helper (`tests/Contract/Controller/FinanceReviewControllerTest.php:876`) coverage with the out-of-enum-status scenario.

## Risks & Considerations

- **Financial**: none directly — reads only, no data mutated.
- **Authorization**: none — endpoint already gated by the `FINANCE` role in `getFinanceSheets()`.
- **Data integrity**: none — no writes occur.
- **Observability**: a 500 with `pettycash.error.unexpected` hides the underlying `ValueError` from the caller (logged server-side); Option B converts it to a classified 422.
- **API breakage**: none — changing 500 → 422 for out-of-enum sheets is a status correction on a previously-broken path; clients already treat 500 as an error.
- **Relationship to existing bug**: same confirmed root cause as `.specify/bugs/finance-queue-load-error/` (already verified); this assessment covers a distinct endpoint (`/queues/finance/sheets`) manifesting the same defect.

## Open Questions

- [NEEDS CLARIFICATION: owner decision on whether to apply data repair (Option A), defensive mapping (Option B), or both — tracked under `finance-queue-load-error`; this endpoint is fixed by the same change.]
- [NEEDS CLARIFICATION: whether `FINANCE_REVIEW` should be added to the `SheetStatus` enum (Option C), which requires contract/spec review.]

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`reviewsApi.ts:164,198`, `http.ts:102-113`, `reviews.ts:465-477`, `FinanceQueueView.vue:1091-1103`, `routes.php:64`, `ReviewController.php:282-308`, `ManagementReviewService.php:1337-1431`, `DbExpenseTransactionRepository.php:357`, `DbExpenseSheetRepository.php:375`, `SheetStatus.php`, `OcsErrorMapper.php:163`, `SheetPayloadFormatter.php:422-472`, `FinanceReviewControllerTest.php:876-885`); tests=not run.

---
**Next suggested step**: `/speckit.bug.fix slug=finance-queue-sheets-500`
