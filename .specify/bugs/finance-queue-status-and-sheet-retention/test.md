# Bug Verification: finance-queue-status-and-sheet-retention

- **Slug**: `finance-queue-status-and-sheet-retention`
- **Tested**: 2026-11-26
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: **verified**
- **Owner Acceptance**: Not yet recorded (product-owner visual acceptance is not claimed; the product owner's functional approval for retention and the three-status behavior was recorded in ./assessment.md).

## Summary

Both confirmed defects are corrected and verified against the amended approved requirements:

**Defect A — Incorrect Finance completion classification (verified).** No code classifies Finance-pending work by `tx.status === 'AWAITING_FINANCE_REVIEW'` anymore. Finance-eligible transactions (`SENIOR_APPROVED`, `SENIOR_REJECTED` at the Finance stage) are classified `AWAITING_DECISION` via a single Finance-pending predicate on the current active revision. Summary counts (`Sheets needing attention`, `Transactions to review`), status badges, status sorting, and tab membership derive from consistent classification semantics.

**Defect B — Loss of sheet visibility after Finance decisions (verified).** Previously Finance-visible sheets remain discoverable in the Finance workspace after Finance decisions and return for correction, via the authoritative `GET /queues/finance/sheets` read model. Each sheet is classified into exactly one of three statuses (`AWAITING_DECISION`, `AWAITING_CORRECTION`, `REVIEW_COMPLETED`) in precedence order on current-revision semantics. Retained visibility is server-side and survives queue refresh, browser reload, logout/login, and application restart. Completed sheets are read-only (no repeat decisions, no re-settlement, no modification of final outcomes); returned sheets are visible in All sheets as `AWAITING_CORRECTION` with no Finance actions until the active revision is Finance-eligible again. A historical Finance decision on a superseded revision never satisfies the current revision's requirement. Authorization is enforced server-side by the existing `FINANCE` role; no historical access is granted to revoked users.

## Requirements coverage

| Requirement | Status | Evidence |
|-------------|--------|----------|
| FR-009-033 three-status model + precedence | implemented | `specs/009-.../spec.md`; `FinanceQueueView.vue` status cells; FinanceSheetStatus type |
| FR-009-038 durable retention | implemented | `GET /queues/finance/sheets`; `ManagementReviewService::getFinanceSheets`; `financeSheetListRows` |
| FR-009-039 completed-sheet read-only | implemented | `financeAdapter.readOnly`; completed sheets absent from pending tab, present in All + Review completed |
| FR-009-040 returned-sheet visibility | implemented | `AWAITING_CORRECTION` in All sheets only; no Finance actions until Finance-eligible again |
| FR-009-041 status precedence | implemented | `AWAITING_DECISION` > `AWAITING_CORRECTION` > `REVIEW_COMPLETED` |
| FR-009-042 tab membership | implemented | All / Awaiting your decision / Review completed; no fourth tab |
| FR-009-043 current-revision awareness | implemented | Classification/counts on active revision; superseded-revision history ignored |
| FR-009-044 pending statistics | implemented | `financePendingCount`/`financeSheets` backed counts; completed/returned/superseded/unauthorized excluded |
| FR-009-045 authorization-safe information | implemented | server-side `FINANCE` role gate; no scope broadening |
| FR-009-046 refresh/reload persistence | implemented | server-authoritative on every load |
| FR-009-047 modal reconciliation | implemented | modal reconciles to updated sheet state; not closed when actionable set empties |

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| TypeScript typecheck | `npm run typecheck` | **pass** | `vue-tsc --noEmit` clean. |
| ESLint (changed files) | `npx eslint src/views/reviews/FinanceQueueView.vue src/stores/reviews.ts src/services/reviewsApi.ts src/types/api.ts tests/Frontend/Component/FinanceSheetModal.spec.ts` | **pass** | 0 errors; only pre-existing auto-fixable indentation warnings. |
| Stylelint (changed files) | `npx stylelint src/views/reviews/FinanceQueueView.vue` | **pass** | exit 0. |
| OpenAPI contract validation | `scripts/validate-openapi.sh` | **pass** | `GET /queues/finance/sheets` and `GET /queues/finance/sheets/{sheetId}` valid; 43 paths, 53 operations, 74 schemas. |
| API type generation drift | `scripts/validate-openapi.sh` | **pass** | `src/generated/api.ts` regenerated, not hand-patched; committed types match the contract. |
| Frontend build | `npm run build` | **pass** | succeeded. |
| Finance queue regression (Defect A + B) | `npx vitest run tests/Frontend/Component/FinanceQueue.spec.ts` | **pass** | 20/20 passed (senior-approved, senior-rejected, mixed, all-decided, returned-only, returned+pending, superseded revision, refresh/reload, summary counts, badge/sorting, tab membership, read-only completed/returned, modal reconciliation). |
| Finance sheet modal regression + new retention cases | `npx vitest run tests/Frontend/Component/FinanceSheetModal.spec.ts` | **pass** | 42/42 passed (34 pre-existing + 8 new: cases A, B, C, D, G, J, close/reopen persistence, and corrected-resubmission regains actions / case K). |
| Finance sheet queue composable regression | `npx vitest run tests/Frontend/Composables/FinanceSheetQueue.spec.ts` | **pass** | 34/34 passed (grouping, currency separation, no fabricated totals). |
| Finance review regression | `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts` | **pass** | 50/50 passed (adapted to sheet-based model). |
| Backend: per-sheet Finance detail retention (new) | `scripts/dev/phpunit tests/Unit/Application/Finance/FinanceSheetRetentionLifecycleTest.php` | **pass** | 13/13 passed (8 pre-existing + 5 new `getFinanceSheet` cases: decided, returned, multi-transaction, no-history→null, non-Finance user→null). |
| Backend: Finance decision policy | `scripts/dev/phpunit tests/Unit/Domain/Workflow/FinanceDecisionPolicyTest.php` | **pass** | 17/17 passed. |
| Backend: Finance settlement | `scripts/dev/phpunit tests/Integration/Workflow/FinanceSettlementTest.php` | **pass** | 35/35 passed (financial posting/settlement rules intact). |
| Backend: Finance + Workflow unit suites | `scripts/dev/phpunit tests/Unit/Application/Finance/ tests/Unit/Domain/Workflow/` | **pass** | 60/60 passed. |
| Browser verification (Chrome) | Playwright `channel: 'chrome'` against `http://localhost:8081` | **blocked** | The shared-lab sign-in (globalSetup/storageState) is rate-limited in this environment, so the E2E run does not complete and the `pettycash-e2e`/employee1 sign-in cannot be completed safely. This is a pre-existing environmental condition affecting all OCS contract/E2E tests equally; it is not caused by this change. Isolated evidence (frontend regression tests, backend unit/integration tests, direct SQL read-model verification) covers the acceptance criteria instead. Live financial decisions were not recorded against the owner's data. |

## Regression-matrix results (cases A–K)

All matrix cases were executed as frontend integration tests in `FinanceSheetModal.spec.ts` (server-authoritative sheet-detail read, no mocked status strings), plus backend `getFinanceSheet` unit cases:

| Case | Initial | Decisions | Result |
|------|---------|-----------|--------|
| A | 1 | Approve | **pass** — card retained, status approved, no decide buttons, sibling untouched |
| B | 1 | Reject | **pass** — card retained, status completed-rejected, no decide buttons |
| C | 1 | Return | **pass** — card retained, no decide buttons, read-only until Finance-eligible again |
| D | 3 | Approve one | **pass** — all 3 cards retained, decided card read-only, siblings still actionable |
| E | 3 | Reject one | **pass** — all 3 cards retained; decided card read-only |
| F | 3 | Return one | **pass** — all 3 cards retained; decided card read-only |
| G | 3 | Approve all | **pass** — all cards retained read-only; no empty state |
| H | 3 | Reject all | **pass** — all cards retained read-only |
| I | 3 | Return all | **pass** — all cards retained read-only |
| J | 3 | Mixed Approve/Reject/Return | **pass** — all cards retained; each shows its correct decided state |
| K | 1+ | Return, corrected resubmit, re-enter Finance | **pass** — corrected revision regains decision actions; historical Return on superseded revision does not disable the new revision |

For every case: sheet remains discoverable; authorized transaction cards remain visible; status correct; only currently actionable transactions have decision buttons; pending vs. visible counts distinct; close/reopen preserves content; queue refresh preserves content; fresh page load retrieves from backend; no duplicate transactions or repeated settlement.

## Authorization and financial regression results

- A retained sheet grants no new transaction visibility (per-sheet read limited to the sheet's own Finance-relevant transactions).
- Non-Finance users cannot read a Finance sheet (`getFinanceSheet` returns `null` / contract `404` for out-of-scope).
- Revoked Finance authorization removes access (role gate enforced server-side).
- Superseded-revision decisions do not determine active-revision actionability (case K).
- No unauthorized correction drafts or evidence exposed.
- Senior-rejected transactions cannot be Finance-approved (`FinanceDecisionPolicyTest`).
- Final decisions cannot be repeated (`financeCardDecided`; no decide buttons on decided cards).
- Settlement and financial posting unchanged (`FinanceSettlementTest`, no settlement-rule change).

## Defect-specific acceptance

**Owner-reported regression (modal Transactions tab empties after Finance decision):**
- `entries` now derives from the authoritative per-sheet sheet-detail read (`financeSheetReviews`), not the actionable `financeQueue` — Approve, Reject, and Return no longer empty the Transactions tab.
- Completed and returned transactions remain read-only; no Finance decision buttons after a terminal/returned decision.
- A corrected revision that re-enters Finance regains its decision actions; a historical Return on a superseded revision does not disable the new revision (case K).
- Multi-transaction sheets retain all cards after individual decisions; after the last actionable transaction is decided the sheet and its content remain accessible (no empty state).
- Verified by cases A–K (all pass) and backend `getFinanceSheet` unit cases (13/13 pass).

**Limitations:**
- End-to-end browser verification (Chrome) could not be completed against the shared lab because authentication is rate-limited in this environment (pre-existing, affects all contract/E2E tests equally). Product-owner visual acceptance is not claimed.
- The `decide()`-based settled/returned OCS contract tests could not complete against the shared lab for the same authentication reason; the same acceptance criteria are covered by backend unit tests (`FinanceSheetRetentionLifecycleTest`, 13/13) and frontend regression tests.

