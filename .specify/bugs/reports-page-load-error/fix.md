# Bug Fix: Reports page load error (accounts-report 500 + undefined filter values)

- **Slug**: reports-page-load-error
- **Fixed**: 2026-12-01
- **Assessment**: ./assessment.md
- **Status**: partial

## Summary

Two owner-approved defects in the Reports module were fixed without touching financial rules, database records, API contracts, or unrelated report functionality.

**Fix A (backend)** — `GET /reports/accounts` answered HTTP 500 because
`DbAuditEventRepository::findChargeEntityIdsForActor()` called the unsupported plural
`QueryBuilder::createNamedParameters()` when building the `event_type IN (...)` predicate.
It now binds each event type (`ACCOUNT_FUNDED`, `ACCOUNT_CHARGED`) as an individual named
parameter through the supported `createNamedParameter()` singular API, using an `orX` of two
`eq` predicates that preserves the original `IN` semantics and SQL portability.

**Fix B (frontend)** — Empty amount min/max fields rendered the literal word `undefined`
because `:model-value` was bound directly to `draft.amountMinMinor` /
`draft.amountMaxMinor` (both `undefined` when unfilled). Both bindings now fall back to `''`
(`?? ''`), matching every other field in the component. `collect()` already omits `undefined`,
`pruneFilters()` already drops it, and numeric zero is preserved (`0 ?? ''` is `0`).

## Changes

| File | Change | Notes |
|------|--------|-------|
| `lib/Infrastructure/Persistence/Audit/DbAuditEventRepository.php` | Modified | Replaced `createNamedParameters([...])` with `orX(eq(createNamedParameter(...)), eq(createNamedParameter(...)))` in `findChargeEntityIdsForActor()` |
| `src/components/reports/ReportFilterBar.vue` | Modified | `:model-value="draft.amountMinMinor ?? ''"` and `:model-value="draft.amountMaxMinor ?? ''"` |
| `tests/Contract/Controller/ReportAndExportControllerTest.php` | Modified | Added `testTheAccountsReportLoadsWithoutAServerError` regression test |
| `tests/Frontend/Component/ReportingExport.spec.ts` | Modified | Added 4 amount-filter regression tests (blank render ×2, zero preserved, cleared dropped) |

## Diff Highlights

`lib/Infrastructure/Persistence/Audit/DbAuditEventRepository.php:426`
```php
->where($qb->expr()->orX(
    $qb->expr()->eq('event_type', $qb->createNamedParameter(ConfigurationEventType::AccountFunded->value)),
    $qb->expr()->eq('event_type', $qb->createNamedParameter(ConfigurationEventType::AccountCharged->value)),
))
```

`src/components/reports/ReportFilterBar.vue:264,272`
```html
:model-value="draft.amountMinMinor ?? ''"
:model-value="draft.amountMaxMinor ?? ''"
```

## Tests Added or Updated

- `tests/Contract/Controller/ReportAndExportControllerTest.php::testTheAccountsReportLoadsWithoutAServerError` — asserts `GET /reports/answers` returns HTTP 200 (previously 500) and returns a rows list with a stated scope; self-contained via `setUp` fixture seeding.
- `tests/Frontend/Component/ReportingExport.spec.ts` — four `ReportFilterBar` amount-filter tests: empty min/max render blank, zero is preserved, a cleared amount is dropped from the emitted filters.

## Local Verification

- `scripts/dev/opcache-settle` → settled
- `scripts/dev/phpunit tests/Contract/Controller/ReportAndExportControllerTest.php::testTheAccountsReportLoadsWithoutAServerError` → OK (1 test, 5 assertions)
- Direct read-only `GET /ocs/v2.php/apps/pettycash/api/v1/reports/answers` against the live lab → HTTP 200 with the expected `ReportPage` structure (`page`, `pageSize`, `total`, `columns`, `rows`).
- `npm test -- tests/Frontend/Component/ReportingExport.spec.ts` → 79 passed
- `npm run typecheck` → clean
- `npx eslint src/components/reports/ReportFilterBar.vue tests/Frontend/Component/ReportingExport.spec.ts` → clean

## Deviations from Assessment

None. The remediation matched the assessment: the plural `createNamedParameters()` was replaced with per-value `createNamedParameter()` bindings (not a scalar replacement that would break the multi-value `IN`), and the frontend fix is display-only (`collect()`/`pruneFilters()` semantics unchanged).

## Follow-ups

- Record the overall bug status as `partial` because the parent assessment also tracks the excluded SheetStatus (`DbExpenseSheetRepository`) and account data-integrity (`DbAccountMovementRepository`) defects, which remain intentionally untouched per the owner's authorization boundaries.
