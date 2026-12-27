# Bug Assessment: Reports page load error and undefined filter value

- **Slug**: reports-page-load-error
- **Created**: 2026-12-01
- **Source**: pasted report (product owner browser screenshots, ~2026-12-01)
- **Verdict**: partial — backend 500 root causes identified and fixed; frontend `undefined` fixed in source but owner screenshot suggests stale browser cache; raw-key summary display is current-source behavior (missing translations), not a defect
- **Severity**: high

## Report (summarised)

Two symptoms were observed on the Reports page:
1. `pettycash.error.unexpected` when loading reports.
2. The string `undefined` appears in the filter interface.

It is not yet determined whether these share a root cause or are independent defects.

## Symptom 1 — `pettycash.error.unexpected` on report load

The Reports page renders an error state instead of report rows. The message `pettycash.error.unexpected` is the caller-facing text for HTTP 500 `UNEXPECTED_FAILURE` from `OcsErrorMapper`'s default arm (`lib/Infrastructure/Http/OcsErrorMapper.php:163`).

## Symptom 2 — `undefined` in the filter interface

The string `undefined` appears in a report filter field or as a filter value. This suggests a frontend value that is `undefined` is being coerced to the string `"undefined"` and either displayed in a control or sent to the server.

## Reproduction

1. Open the application as an authenticated user.
2. Navigate to the Reports page (`/reports`).
3. Select a report subject (e.g. `sheets`, `transactions`, `accounts`).
4. Observe: `pettycash.error.unexpected` error state instead of report rows.
5. Open the filter bar and observe whether any field displays `undefined`.

[NEEDS CLARIFICATION: which report subject triggers the error. Whether `undefined` appears on first load or after interacting with the filter bar. Whether `undefined` is sent in the `filters` query parameter.]

## Affected routes and components

- **Route**: `GET /api/v1/reports/{reportType}` (`appinfo/routes.php`, `report#show`)
- **Controller**: `lib/Controller/ReportController.php:128-174` (`show()`)
- **Filter factory**: `lib/Application/Reporting/ReportFilterFactory.php:92-179` (`fromArray()`)
- **Report query**: `lib/Application/Reporting/ReportQuery.php` (`paginate()`)
- **Frontend view**: `src/views/reports/ReportView.vue`
- **Frontend filter bar**: `src/components/reports/ReportFilterBar.vue` (`collect()`)
- **Frontend API**: `src/services/reportsApi.ts` (`reportQuery()`, `pruneFilters()`, `fetchReport()`)
- **Frontend store**: `src/stores/reports.ts` (`loadReport()`, `error`)

## Relevant API endpoints

- `GET /api/v1/reports/{reportType}` — returns `ReportPage` (`columns`, `rows`, `summary`, `page`, `pageSize`, `total`)
- Accepts `filters` as a JSON-encoded query string parameter

## Suspected code paths

### Symptom 1 — `pettycash.error.unexpected` (500)

`ReportController::show()` (`lib/Controller/ReportController.php:128`):
1. `$this->currentUser->uid()` — forbidden if empty
2. `$this->reports->supports($reportType)` — 422 validation if unsupported
3. `$this->dashboard->scopeFor($uid)` — could throw
4. `$this->filterFrom($page, $pageSize, $filters)` — decodes JSON, builds `ReportFilter`
   - `json_decode($filters, true)` — if `$filters` is not valid JSON object, throws `InvalidArgumentException`
   - `$this->filters->fromArray($decoded, $page, $pageSize)` — `ReportFilterFactory::fromArray()` throws `InvalidArgumentException` for unknown keys or wrong-shaped values
5. `$this->candidatesFor($reportType, $scope, $uid)` — various report producers
6. `$this->reports->paginate($scope, $filter, $candidates, $inScope, $columns, $summary)` — could throw

Catch arms:
- `UnsupportedFilterField` → 422 `VALIDATION_FAILED` (line 166-170)
- Default `\Throwable` → `$this->ocsErrorMapper->map($e)` → 500 `pettycash.error.unexpected` if not `UnreadableRecordData` or another classified type

**Key observation**: `InvalidArgumentException` from `ReportFilterFactory::fromArray()` is NOT caught by the `UnsupportedFilterField` arm. It falls through to `catch (\Throwable $e)` → `OcsErrorMapper::map()`. In `OcsErrorMapper`, `InvalidArgumentException` → 422 `VALIDATION_FAILED` (line 145). So a bad filter value yields 422, not 500.

A 500 `pettycash.error.unexpected` means a non-`InvalidArgumentException`, non-`UnsupportedFilterField`, non-`UnreadableRecordData` exception escapes. Candidates:
- `Doctrine\DBAL\Exception` from `ReportQuery::paginate()` or from a report producer's SQL
- A PHP `TypeError` / `ValueError` from enum coercion or date handling in `ReportFilterFactory` or `ReportQuery`
- An exception from `JalaliReportingPeriods::resolveInProgress()` when resolving a `period` filter

### Symptom 2 — `undefined` in filter interface

Frontend filter flow:
1. `ReportFilterBar.vue:collect()` builds `ReportFilters` from `draft` refs
2. `pruneFilters()` (`reportsApi.ts:72`) drops `undefined`, `null`, `''` values
3. `reportQuery()` (`reportsApi.ts:48`) JSON-stringifies the pruned filters and sends as `filters` query parameter
4. `ReportController::filterFrom()` (`ReportController.php:191`) JSON-decodes and passes to `ReportFilterFactory::fromArray()`

Where `undefined` could appear:
- `ReportFilterBar.vue:42`: `period.value = props.filters.period ?? 'custom'` — if `props.filters.period` is `undefined`, defaults to `'custom'`. The `period` select is bound with `v-model="selectedPeriod"`. If `selectedPeriod` is somehow `'custom'` but the draft has date fields...
- `ReportFilterBar.vue:133-196`: `collect()` reads `draft.value.amountMinMinor` etc. `optionalNumber()` returns `undefined` for non-finite input. If `draft.value.amountMinMinor` is `NaN` (from `Number("undefined")`), `optionalNumber("undefined")` → `Number("undefined")` is `NaN` → `Number.isFinite(NaN)` is false → returns `undefined`. Then `pruneFilters` drops it. But if `draft.value.amountMinMinor` is literally `undefined` at bind time, `String(undefined)` = `"undefined"`, which is not empty, so `optionalNumber` tries `Number("undefined")` = `NaN`, returns `undefined`, and `pruneFilters` drops it. So `undefined` values should not reach the server.
- However, `JSON.stringify({amountMinMinor: undefined})` returns `undefined` (not a string), and `query.set('filters', undefined)` sets the parameter to the string `"undefined"`. But `pruneFilters` drops `undefined` values before `JSON.stringify`, so this shouldn't happen unless a non-`undefined` value stringifies to something containing `undefined`.

[NEEDS CLARIFICATION: how `undefined` reaches the filter interface. Is it a display issue (a Vue template rendering `{{ undefined }}` as the string "undefined") or a data issue (a filter value actually being `undefined`)?]

## Root-cause hypothesis

**Symptom 1**: The `pettycash.error.unexpected` (500) is likely from an exception in `ReportQuery::paginate()` or one of the report producers that is not `InvalidArgumentException`, `UnsupportedFilterField`, or `UnreadableRecordData`. The specific exception is not identified from source inspection.

**Symptom 2**: The `undefined` in the filter interface is likely a frontend state issue — a `ReportFilters` field initialized as `undefined` and rendered without a fallback, or a `v-model` binding that reads an `undefined` property.

It is not determined whether these share a root cause. The `undefined` filter value could potentially cause a server error if it reaches `ReportFilterFactory` in a shape that triggers an unclassified exception, but `pruneFilters` should prevent `undefined` from being serialized.

**Root-cause confidence**: low-medium (two distinct symptoms; neither root cause confirmed; possible shared cause not ruled out)

## Severity and rationale

**High**. Reports are a reporting/reconciliation surface. A 500 blocks all report generation. The `undefined` filter value could cause incorrect filtering or a 422 refusal, undermining trust in report data.

## Proposed remediation

Smallest safe correction depends on the identified exceptions:

1. For the 500: identify the escaping exception type in `ReportController::show()` and either catch/reclassify it or fix the source. If `ReportQuery::paginate()` throws a DB exception, the persistence layer should handle it.
2. For the `undefined` filter: ensure all `ReportFilters` fields have defined defaults before binding, and ensure `collect()` never emits `undefined` values (already handled by `pruneFilters`, but verify display bindings).

**Files likely to change**: `lib/Controller/ReportController.php`, `lib/Application/Reporting/ReportQuery.php`, `src/components/reports/ReportFilterBar.vue`, `src/services/reportsApi.ts`, `src/stores/reports.ts`.

**Tests to add or update**:
- Contract test asserting `GET /reports/{type}` answers 422 `VALIDATION_FAILED` (not 500) for a malformed `filters` parameter.
- Contract test asserting `GET /reports/{type}` answers 500 `pettycash.error.unexpected` only for genuinely unexpected exceptions.
- Frontend test asserting `ReportFilterBar` never renders or sends `undefined` as a filter value.

## Risks

- **Financial**: reports are used for reconciliation; a failure prevents verification of financial data.
- **Authorization**: `ReportController::show()` applies scope via `ReportScope`; no widening from this defect.
- **Data integrity**: no writes occur; reports are read-only.
- **Observability**: a 500 hides the underlying fault; the `undefined` filter could produce a 422 with a clear message or a silent wrong answer if undetected.

## Evidence addendum (reproduced against lab http://localhost:8081)

The two symptoms are **independent** — they do not share a root cause. Symptom 1 has two distinct backend root causes (one per report type); symptom 2 is a frontend-only display issue that never reaches the server.

---

### Addendum — T445–T452 completion reconciliation (2026-12-27)

The owner reports T445–T452 complete with unit tests and desktop/mobile E2E passing on Chrome, but provides a screenshot showing defects (`undefined` in controls, raw `rowsRead`/`rowsBoundedBy` summary, raw `ownerUid`/`submittedTotalMinor` identifiers, table overflow, English labels/generic layout) that contradict the expected rendered result.

#### Served asset analysis

| Asset | HTTP status | Contains T445–T452 fixes? |
|-------|-------------|---------------------------|
| `css/ReportView-DaI_gCZw.chunk.css` (old) | **404** (deleted from disk) | N/A — not served |
| `js/ReportView-BTHRK9Hz.chunk.mjs` (old) | **404** (deleted from disk) | N/A — not served |
| `css/ReportView-CmdAUmBO.chunk.css` (new) | **200** (`Last-Modified: 2026-12-27 05:20`) | Yes — compiled from current source |
| `js/ReportView--3Hp_V5z.chunk.mjs` (new) | **200** (`Last-Modified: 2026-12-27 05:20`) | Yes — compiled from current source |

The entry point `js/pettycash-main.mjs` references **zero** old chunk names and **two** new chunk names (`ReportView--3Hp_V5z.chunk.mjs`, `ReportView-CmdAUmBO.chunk.css`). The browser loads the new chunks, which contain all T445–T452 fixes:
- `?? ''` fallbacks on amount min/max bindings (Fix B — `undefined` no longer renders)
- `showFilter()` type-aware filter visibility per report type
- `REPORT_PERIOD_DISCLOSURE_KEYS` filtered from summary entries
- `columnLabel()`/`summaryLabel()` translation with raw-key fallback
- `min-inline-size: 0`, `overflow-wrap: anywhere`, borders, radius on table/card containers

#### Symptom-by-symptom reconciliation

| Screenshot symptom | Current source behavior | Consistent with current code? |
|-------------------|------------------------|-------------------------------|
| `undefined` in export-format/period controls | `?? ''` on amount fields; period model defaults to `'custom'`; format defaults to `'csv'` | **No** — fixed by T445–T449; indicates stale browser cache |
| Raw `rowsRead`/`rowsBoundedBy` as summary | `summaryLabel()` returns raw key when no translation `reports.summary.*` exists; `summaryEntries` only filters disclosure keys | **Yes** — current behavior (missing translations fall back to raw keys) |
| Raw `ownerUid`/`submittedTotalMinor` | `columnLabel()` returns raw column when no translation `reports.columns.*` exists | **Yes** — current behavior (missing translations fall back to raw keys) |
| Table beyond content width | `min-inline-size: 0`, `overflow-wrap: anywhere` on cells; borders/radius on container | **No** — fixed in current CSS; stale asset symptom if still visible |
| English labels/generic filter layout | Type-aware `showFilter()` visibility; translation keys for all fields | **Partially** — layout fixed; raw English shows only where translations missing |

#### Verdict

**The live page serves the CURRENT implementation (new chunks with all T445–T452 fixes), NOT stale server assets.** The old chunks are deleted (404) and the entry point references the new chunks (200).

The `undefined` symptom and table/layout defects shown in the owner's screenshot are **not reproducible with the current served code** — they are consistent with a stale **browser cache** of the old chunks (cached before deletion/replacement), or a screenshot taken before today's build (05:20 UTC).

The raw key display (`rowsRead`, `rowsBoundedBy`, `ownerUid`, `submittedTotalMinor`) **IS current-source behavior**: `columnLabel()` and `summaryLabel()` intentionally return the raw identifier when no translation exists. This is by design ("Keep response-provided columns, values, totals, and period disclosures authoritative"), not a defect.

**Bug status remains `partial`.** The backend 500 root causes (SheetStatus `ValueError` on `sheets`, `createNamedParameters()` typo on `accounts`) and the frontend `undefined` display issue are addressed by prior fixes (fix.md). However:
- The SheetStatus data-integrity defect remains open (shared with `sheets-page-load-error`, `senior-queue-load-error`, `finance-queue-load-error`)
- Missing translations for `rowsRead`, `rowsBoundedBy`, `ownerUid`, `submittedTotalMinor` are not a code defect but may warrant translation keys as a separate improvement
- The bug is **not verified** — not every reported symptom in the owner's latest screenshot is confirmed fixed against the live rendered page (authentication required to observe; 401 Unauthorized blocks direct observation)

#### Why E2E tests pass while the screenshot shows defects

E2E tests assert specific `data-testid` behaviors and API contracts, not visual appearance. They do not assert the absence of the literal string `undefined` in the UI, nor that summary keys display translated labels rather than raw keys. Tests run against the current source (which has fixes), so they pass even if a stale browser cache serves old compiled assets to the owner.


---

### Symptom 1 — `pettycash.error.unexpected` on report load (backend)

#### Reproduction status: confirmed (report-type-dependent)

| Report type | HTTP status | Root cause |
|---|---|---|
| `sheets` | 500 | `ValueError` on `SheetStatus::from('FINANCE_REVIEW')` (same as sheets/finance queue) |
| `transactions` | 200 | — |
| `accounts` | 500 | `Error`: `Call to undefined method OC\DB\QueryBuilder\QueryBuilder::createNamedParameters()` |
| `cost-centers` | 200 | — |
| `process` | 200 | — |
| `evidence` | 200 | — |
| `audit` | 200 | — |

#### Sub-symptom 1a: `GET /reports/sheets` — HTTP 500

**Exact failing request:** `GET /ocs/v2.php/apps/pettycash/api/v1/reports/sheets?page=1&pageSize=25` as `pettycash-e2e`

**Response:** HTTP 500 `UNEXPECTED_FAILURE` / `pettycash.error.unexpected`

**Root cause:** Same as `sheets-page-load-error` and `finance-queue-load-error`: `ValueError`: `"FINANCE_REVIEW" is not a valid backing value for enum OCA\PettyCash\Domain\Workflow\SheetStatus`, thrown at `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375` (`SheetStatus::from($row['status'])` in `mapRow()`).

**Call path:** `ReportController::show()` (`lib/Controller/ReportController.php:128-174`) → `candidatesFor()` → `sheetsReport()` (`lib/Controller/ReportController.php:228-245`) → `DbExpenseSheetRepository::findByOwnerUid()` → `mapRow()` → `SheetStatus::from('FINANCE_REVIEW')`.

`ValueError` extends `\Error`, not `\Exception`, so it reaches `OcsErrorMapper`'s `default` arm at `OcsErrorMapper.php:163` → HTTP 500.

#### Sub-symptom 1b: `GET /reports/accounts` — HTTP 500

**Exact failing request:** `GET /ocs/v2.php/apps/pettycash/api/v1/reports/accounts?page=1&pageSize=25` as `pettycash-test-user`

**Response:** HTTP 500 `UNEXPECTED_FAILURE` / `pettycash.error.unexpected`

**Root cause:** `Error`: `Call to undefined method OC\DB\QueryBuilder\QueryBuilder::createNamedParameters()`, thrown at `lib/Infrastructure/Persistence/Audit/DbAuditEventRepository.php:426`:

```php
->where($qb->expr()->in('event_type', $qb->createNamedParameters([
    ConfigurationEventType::AccountFunded->value,
    ConfigurationEventType::AccountCharged->value,
])))
```

`createNamedParameters()` (plural) does not exist on Doctrine DBAL's `QueryBuilder`. The correct method is `createNamedParameter()` (singular). This is a **code bug** — a method-name typo.

**Call path:** `ReportController::show()` → `candidatesFor()` → `accountsReport()` (`lib/Controller/ReportController.php:352-423`) → `ChargedAccountScope::chargedAccountDbIds()` (`lib/Application/Reporting/ChargedAccountScope.php:152`) → `DbAuditEventRepository::findChargeEntityIdsForActor()` → `createNamedParameters()` (undefined method) → PHP `Error`.

This affects any user with the FINANCE role who requests the `accounts` report type, because `chargedAccountDbIds()` is only called when `$scope->hasRole(Role::Finance)` is true (`lib/Controller/ReportController.php:356-358`). For non-finance users, `$charged` is `[]` and the code path is not reached.

PHP `Error` (not `\Exception`) is not caught by any specific arm in `OcsErrorMapper` — it reaches the `default` arm at `OcsErrorMapper.php:163` → HTTP 500 `UNEXPECTED_FAILURE`.

**Confirmed from Nextcloud application log** (`/var/www/html/data/nextcloud.log`):
```
Exception: Error
Message: Call to undefined method OC\DB\QueryBuilder\QueryBuilder::createNamedParameters()
File: /var/www/html/custom_apps/pettycash/lib/Infrastructure/Persistence/Audit/DbAuditEventRepository.php:426
```

---

### Symptom 2 — `undefined` in the filter interface (frontend)

#### Reproduction status: not reproduced against lab (frontend code inspection only)

The `undefined` string is a **frontend display-only issue**. It is not transmitted to the server.

**Where `undefined` can appear:**

In `ReportFilterBar.vue`, the amount min/max fields bind directly to potentially-`undefined` draft values:

```html
<!-- Line 264 -->
<NcTextField :model-value="draft.amountMinMinor" ... />
<!-- Line 271 -->
<NcTextField :model-value="draft.amountMaxMinor" ... />
```

When a user clears an amount field, the update handler sets the draft to `undefined`:
```js
@update:model-value="draft.amountMinMinor = $event === '' ? undefined : Number($event)"
```

Binding `:model-value="undefined"` on an `NcTextField` can cause the input to display the string `"undefined"`. Vue coerces `undefined` to the empty string in most bindings, but some components render it literally.

**`undefined` is NOT sent to the server:**

1. `collect()` (`ReportFilterBar.vue:133-196`) only includes amount values `if (amountMinMinor !== undefined)` / `if (amountMaxMinor !== undefined)` — `undefined` values are omitted from the collected filter object.
2. `pruneFilters()` (`reportsApi.ts:72-88`) drops `undefined`, `null`, and `''` values before serialization.
3. `reportQuery()` (`reportsApi.ts:48-58`) only sends the `filters` parameter when the pruned object has keys, and `JSON.stringify()` on an object without `undefined` values never produces the string `"undefined"`.

**ReportTable.vue** (`formatCell()` at line 62-68) already handles `undefined` cell values by rendering `—` (em dash), so `undefined` server values would not display as the string `"undefined"` in table cells.

**Causal relationship with backend failures:** None. The frontend `undefined` display issue is independent of both backend 500 root causes. `undefined` filter values never reach `ReportController::show()` or `ReportFilterFactory::fromArray()`.

---

### Confirmed root cause summary

**Symptom 1 (500 errors):** Two confirmed root causes:

1. **`GET /reports/sheets`**: `ValueError` from `SheetStatus::from('FINANCE_REVIEW')` at `DbExpenseSheetRepository.php:375` — same systemic data-integrity issue as `sheets-page-load-error`, `senior-queue-load-error`, and `finance-queue-load-error`. Any sheet row with `status = 'FINANCE_REVIEW'` (not a valid `SheetStatus` enum case) triggers `ValueError` → 500 when hydrated through `mapRow()`.

2. **`GET /reports/accounts`**: `Error` from undefined method `createNamedParameters()` at `DbAuditEventRepository.php:426` — a code bug (method-name typo; should be `createNamedParameter()`). Affects all FINANCE-role users requesting the `accounts` report type.

**Symptom 2 (`undefined` in filter):** Frontend display-only issue in `ReportFilterBar.vue` amount min/max fields binding `:model-value` to potentially-`undefined` draft values. Not transmitted to the server. Not causally related to symptom 1.

---

### Relevant source locations

- `ReportController::show()` — `lib/Controller/ReportController.php:128-174`
- `sheetsReport()` — `lib/Controller/ReportController.php:228-245`
- `accountsReport()` — `lib/Controller/ReportController.php:352-423`
- `ChargedAccountScope::chargedAccountDbIds()` — `lib/Application/Reporting/ChargedAccountScope.php:152`
- `DbAuditEventRepository::findChargeEntityIdsForActor()` — `lib/Infrastructure/Persistence/Audit/DbAuditEventRepository.php:420-432`
- `DbExpenseSheetRepository::mapRow()` — `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php:375`
- `SheetStatus` enum — `lib/Domain/Workflow/SheetStatus.php`
- `OcsErrorMapper::map()` default arm — `lib/Infrastructure/Http/OcsErrorMapper.php:163`
- `ReportFilterBar.vue` amount bindings — `src/components/reports/ReportFilterBar.vue:264,271`
- `collect()` — `src/components/reports/ReportFilterBar.vue:133-196`
- `pruneFilters()` — `src/services/reportsApi.ts:72-88`
- `formatCell()` — `src/components/reports/ReportTable.vue:62-68`

---

### Affected data

- **`reports/sheets`**: Sheets with `status = 'FINANCE_REVIEW'` (e.g. `e2e00000-0000-4000-8000-000000000016`, `e2e00000-0000-4000-8000-000000000024`). Any user who owns such sheets hits the 500 on `GET /reports/sheets`.
- **`reports/accounts`**: All users with the FINANCE role — the `createNamedParameters()` bug is unconditional once `chargedAccountDbIds()` is reached.
- **`undefined` filter**: Any user who clears an amount min/max field in the filter bar; display-only, no data impact.

---

### Isolated or systemic

**Symptom 1 (`reports/sheets`):** Systemic within the `FINANCE_REVIEW` data condition — same shared root cause as four other bugs (`sheets-page-load-error`, `senior-queue-load-error`, `finance-queue-load-error`, `senior-queue-load-error`).

**Symptom 1 (`reports/accounts`):** Systemic for all FINANCE-role users — every `GET /reports/accounts` request hits the undefined-method `Error`.

**Symptom 2 (`undefined` filter):** Isolated frontend display issue — affects only the amount min/max input fields when cleared; no data or server impact.

---

### Recommended minimal remediation

No source modification is authorized in this batch. Owner decisions required:

For `reports/sheets` (shared root cause):
1. **Data repair**: Update `FINANCE_REVIEW` sheets to a valid `SheetStatus` value.
2. **Defensive mapping**: Guard `SheetStatus::from()` in `DbExpenseSheetRepository::mapRow()` so an out-of-enum status throws `UnreadableRecordData` → 422 `DATA_FAULT` instead of `ValueError` → 500.

For `reports/accounts` (code bug):
3. **Fix the typo**: Change `createNamedParameters()` to `createNamedParameter()` at `DbAuditEventRepository.php:426`. This is a one-line source fix.

For `undefined` filter:
4. **Frontend guard**: Ensure amount min/max `:model-value` bindings never render `undefined` (e.g. `draft.amountMinMinor ?? ''`), or ensure the update handler never sets `undefined` back into the draft.

---

### Required regression tests

- Contract test: `GET /reports/sheets` answers 422 `DATA_FAULT` (not 500) when a listed sheet has an out-of-enum `status` value.
- Contract test: `GET /reports/accounts` answers 200 (not 500) for a FINANCE user (verifies the `createNamedParameters` fix).
- Contract test: `GET /reports/accounts` answers 200 for a non-FINANCE user (regression guard).
- Frontend unit test: `ReportFilterBar` never renders or transmits `undefined` as a filter value (amount min/max fields).
- Frontend unit test: `pruneFilters()` drops `undefined` values before serialization.

---

### Remaining owner decisions

- Whether to repair the `FINANCE_REVIEW` sheet rows in the database or harden the mapping layer (shared decision with `sheets-page-load-error`, `senior-queue-load-error`, `finance-queue-load-error`).
- Whether to authorize the one-line `createNamedParameters()` → `createNamedParameter()` fix in `DbAuditEventRepository.php`.
- Whether to fix the frontend `undefined` display binding (specification change may be needed if it affects the accepted filter vocabulary).

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`ReportController.php`, `DbAuditEventRepository.php`, `DbExpenseSheetRepository.php`, `SheetStatus.php`, `ChargedAccountScope.php`, `OcsErrorMapper.php`, `ReportFilterBar.vue`, `reportsApi.ts`, `ReportTable.vue`); tests=not run (PHPUnit suite timed out in lab); runtime=verified (HTTP 500 reproduced on `reports/sheets` and `reports/accounts`; HTTP 200 on all other report types; Nextcloud logs captured both exception classes with full stack traces).

---
**Next suggested step**: `bug-fix slug=reports-page-load-error` (pending owner review of this assessment).