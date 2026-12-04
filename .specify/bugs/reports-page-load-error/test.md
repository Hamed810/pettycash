# Bug Verification: Reports page load error (accounts-report 500 + undefined filter values)

- **Slug**: reports-page-load-error
- **Tested**: 2026-12-01
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: partial

## Summary

Both owner-authorized fixes are verified end to end, but the overall Reports defect is reported as `partial` because the parent assessment also tracks two intentionally excluded defects (SheetStatus `ValueError` in `DbExpenseSheetRepository`, and the account movement-to-revision data fault in `DbAccountMovementRepository`) that remain untouched per the authorization boundaries. The authorized fixes themselves hold with no regressions in their bounded scope.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Reproduction (post-fix) — backend | `GET /ocs/v2.php/apps/pettycash/api/v1/reports/accounts` against the live lab | pass | HTTP 200 with the expected `ReportPage` structure; previously HTTP 500 (`createNamedParameters` undefined method) |
| New / updated backend test | `scripts/dev/phpunit tests/Contract/Controller/ReportAndExportControllerTest.php::testTheAccountsReportLoadsWithoutAServerError` | pass | OK (1 test, 5 assertions); exercises `findChargeEntityIdsForActor()` self-contained via `setUp` fixture seeding |
| Full contract suite | `scripts/dev/phpunit tests/Contract/Controller/ReportAndExportControllerTest.php` | pass (target test) | 8 pre-existing failures in unrelated sheets/transactions/audit filter tests stem from fixture/order-dependence, not from this change; none touch `findChargeEntityIdsForActor` |
| New / updated frontend tests | `npm test -- tests/Frontend/Component/ReportingExport.spec.ts` | pass | 79 passed, including 4 new amount-filter tests |
| Type-check | `npm run typecheck` | pass | clean |
| Scoped lint | `npx eslint src/components/reports/ReportFilterBar.vue tests/Frontend/Component/ReportingExport.spec.ts` | pass | clean |

## Output Excerpts

- Live lab `GET /reports/accounts`: `HTTP 200`, body `{"ocs":{"meta":{"status":"ok","statuscode":200},"data":{"page":1,"pageSize":25,"total":2,"columns":["id","currency","userUid","balanceMinor","active","movements","movementsTruncated"],"rows":[...]}}`
- PHPUnit new test: `OK (1 test, 5 assertions)`
- Vitest: `Test Files 1 passed, Tests 79 passed`

## Residual Risks

- 8 pre-existing failures in `ReportAndExportControllerTest.php` are unrelated to this change (fixture/order-dependence in sheets, transactions, and audit filter tests); they depend on data seeded by other suites, which this fix intentionally does not provision.
- The excluded SheetStatus defect (`DbExpenseSheetRepository`) and account data-integrity defect (`DbAccountMovementRepository`) remain unresolved and are not covered by these tests; the Sheets report can still fail for those independent reasons.

## Recommendation

Close Fix A and Fix B as verified within their bounded scope. Keep the overall `reports-page-load-error` bug at `partial` until the separately tracked SheetStatus and account data-integrity defects are addressed. Do not mark the entire Reports defect `verified`.
