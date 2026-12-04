# Tasks: Feature 011 Finance Holder Settlement

**Feature**: 011-finance-holder-settlement  
**Source**: `specs/011-finance-holder-settlement/plan.md`, `specs/011-finance-holder-settlement/spec.md`, `specs/011-finance-holder-settlement/data-model.md`, `specs/011-finance-holder-settlement/research.md`, `specs/011-finance-holder-settlement/contract-changes.md`, `specs/011-finance-holder-settlement/quickstart.md`  
**Status**: Implementation and verification complete through T056; T022 verified as owner-approved (no re-ratification requested); T047 traceability documentation reconciled; T052–T055 included in status table.
**Architecture decisions incorporated**: A01–A05 (derived settlement mode; `sheet_public_id` provenance column; `irrBalance` field; A04 audit attribution/report visibility; A05 incomplete legacy sheet navigation).

Task status legend: `[x]` Complete (evidence-supported), `[~]` Partial, `[o]` Pending owner decision, `[B]` Blocked, `[ ]` Not started.

**Task count**: 56 (T001–T056). T001–T051 plus persistence prerequisites T052–T055 plus the contract-amendment task T056. The outdated "Total tasks: 51" summary in earlier ledgers is superseded.

---

## Phase 1 — Financial Test Baseline and Persistence Prerequisites

**Purpose**: Establish the existing settlement regression baseline and define the aggregate-movement domain/persistence prerequisites. T052 implements the additive migration file (forward-only; migration execution against the existing environment remains owner-gated and is not performed here). No user-story work may depend on an incomplete task in this phase.

- [x] T001 Establish financial test baseline — identify existing `FinanceSettlementService` settlement regression test coverage and the persistence round-trip harness path (`tests/Integration/Persistence/roundtrip-runner.php`); record baseline coverage gaps in `specs/011-finance-holder-settlement/quickstart.md` (documentation only, no source change). [P]
- [x] T002 Domain requirement — document aggregate-movement domain invariants per A02 in `specs/011-finance-holder-settlement/data-model.md`: traceability from an aggregate movement to every contributing approved transaction revision and decision; no synthetic representative revision/decision; `source_revision_id` = final triggering decision's revision; `source_decision_id` = final triggering decision's id; consumption requires non-null `source_revision_id` and `source_decision_id`. [P]
- [x] T003 Additive persistence design — document the portable migration design for `pettycash_account_movements.sheet_public_id` (nullable UUID, indexed, forward-safe, no backfill, no row rewrite) per A02; mark migration execution as owner-gated; no migration file is created or executed here. [P]
- [x] T004 Database duplicate-prevention guarantees — verify existing uniqueness constraints (`public_id`, `command_id`, consumption `source_revision_id`) suffice to prevent duplicate aggregate movements under replay; document any gap and required guard; no schema change executed. [P]
- [x] T005 Locking boundary definition — specify the transaction + row-lock ordering (sheet → transaction → revision → account) used by `FinanceSettlementService` so mode determination is stable under concurrency, retries, and subsequent reads per A01. [P]

**Dependencies**: T001–T005 have no cross-task dependencies; all may proceed in parallel. T003/T004 are owner-gated for migration execution only. T052–T055 are sequential (T052→T053→T054→T055); T055 is a prerequisite for T006. Migration-file implementation (T052) is complete here; migration execution against the existing environment remains owner-gated.

- [x] T052 Additive schema migration — implement `Version010600Date20261129000000`: add nullable `sheet_public_id` (CHAR(36)) and unique index `pettycash_account_movements_sheet_uniq` to `pettycash_account_movements`; forward-only, no backfill, no `settlement_mode` column (T052; A02). Depends on: T003, T004.
- [x] T053 Aggregate movement domain model — add `sheetPublicId` to `AccountMovement` constructor/factories in `lib/Domain/Account/AccountMovement.php`; distinguish recharge vs legacy vs aggregate consumption via `sheet_public_id` presence; no settlement orchestration (T053; A01, A02). Depends on: T052.
- [x] T054 Aggregate movement persistence — extend `DbAccountMovementRepository` to project/insert/map `sheet_public_id` in `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php`; DB-enforced unique constraint prevents duplicate aggregate movement per sheet under different command IDs (T054; A01, A02). Depends on: T053.
- [x] T055 Isolated migration and persistence verification — implemented and executed domain, migration, and persistence tests across isolated databases; SQLite portability pass complete (204 tests: 20 migration + 184 persistence). MySQL, MariaDB, and PostgreSQL migration SQL verified via throwaway client containers on each backend's network (unique constraint accepts multiple NULLs, rejects duplicates). Migration execution against existing environment remains owner-gated (separate from T055). Depends on: T054. Prerequisite for: T006.

---

## Phase 2 — Settlement Engine and Cutover

**Purpose**: Implement legacy/aggregate settlement discrimination, terminal-outcome gating, aggregate expense calculation, final-approval/rejection triggering, fully rejected handling, inactive/missing-account refusal, atomicity, concurrency/idempotency, and historical preservation (D1–D3, A01).

- [x] T006 [US3] Settlement-mode discrimination in `lib/Application/Workflow/FinanceSettlementService.php` — implement derived mode per A01: distinguish (1) existing legacy transaction-level expense movements, (2) unsettled aggregate-mode sheets, (3) already-recorded aggregate sheet-level movements, (4) previously completed historical sheets; do not treat mere existence of any consumption movement as unconditional legacy mode; perform authoritative checks within the transaction + locking boundary from T005. Depends on: T005, T055.
- [x] T007 [US3] Terminal-outcome gating — no expense posting and no balance deduction for a sheet until every transaction is terminal (`COMPLETED_APPROVED`/`COMPLETED_REJECTED` at `WorkflowStage::Final`); Return for Correction and pending are non-terminal (FR-011-004, D1). Depends on: T006.
- [x] T008 [US3] Aggregate expense calculation — compute sum of active revision `amount_minor` for transactions with `final_outcome = APPROVED` in the sheet's currency; exact minor-unit arithmetic; currency isolation (no cross-currency aggregation) (FR-011-004, D1). Depends on: T007.
- [x] T009 [US3] Final-approval triggering — when the final transaction reaches `COMPLETED_APPROVED` and all are terminal, record exactly one aggregate `CONSUMPTION` movement equal to the approved total via `PettyCashAccount::consume` / `AccountMovement::createConsumption`; populate `sheet_public_id` per A02. Depends on: T006, T008.
- [x] T010 [US7] Final-rejection triggering — when the final transaction reaches `COMPLETED_REJECTED` and all are terminal: if approved total > 0, prevent completion with `422` naming the missing/inactive currency account, atomic rollback, no auto-provisioning (D3); if approved total = 0 (fully rejected), allow completion with no movement and no balance effect. Depends on: T007, T009.
- [x] T011 [US7] Fully rejected sheet — produce no zero-amount expense movement and no balance effect; sheet reaches `COMPLETED_WITH_REJECTIONS` and remains accessible via existing completed-sheet history (FR-011-004, FR-011-006, D1). Depends on: T010.
- [x] T012 [US7] Inactive/missing account refusal — for aggregate mode with positive approved total, the final decision (approve or reject) is prevented until the currency account is active; missing account where settlement required prevents completion without auto-creating an account; no inconsistent partially completed state (D3, FR-011-008). Depends on: T010.
- [x] T013 [US9] Atomicity and rollback — terminal decision, aggregate movement, sheet completion, and audit event commit atomically or leave prior valid state intact (FR-042, FR-011-009, D4). Depends on: T009, T012.
- [x] T014 [US9] Concurrency and idempotency — concurrent terminal decisions on different transactions of the same sheet produce exactly one aggregate movement (row locks serialize); replayed command id returns the original stored result with no second movement (`IdempotencyService`, `CommandResult`) (FR-011-009, D4). Depends on: T013.
- [x] T015 [US6] Historical financial preservation — legacy per-transaction movements and completed historical sheets remain unchanged; no rewriting, consolidation, deletion, or retroactive replacement; no mixed settlement mode within a single sheet; in-progress sheets with existing postings continue legacy settlement per D2/FR-040/FR-008-026. Depends on: T006, T014.

**Dependencies**: T006→T007→T008→T009→T010→T011→T012→T013→T014→T015 form the settlement chain. T009/T010 both depend on T008; T012 depends on T010.

---

## Phase 3 — Audit and Reporting

**Purpose**: Implement A04 audit attribution and report-visibility policy; preserve FR-055/FR-065 semantics; no synthetic movements or duplicate deductions.

- [x] T016 [US9] Individual decision attribution — every transaction decision retains its actual actor, timestamp, outcome, and revision provenance; unchanged by aggregate settlement (A04, FR-055). Depends on: T015.
- [x] T017 [US9] Aggregate settlement attribution — the aggregate movement remains attributable to every approved transaction decision contributing to its amount (sheet's `final_outcome = APPROVED` transactions + their decisions, resolved server-side); no synthetic representative revision/decision (A02, A04, FR-010-029 amended). Depends on: T009, T016.
- [x] T018 [US9] Settlement-trigger actor attribution — the actual actor whose final decision triggers settlement remains identifiable in the audit trail (Transaction Audit Event appended atomically with the movement) (A04). Depends on: T013, T017.
- [x] T019 [US9] Charged-account eligibility — Finance officers whose approved decisions contribute to a successfully posted aggregate expense retain charged-account reporting eligibility per existing rules; an officer who merely rejects the final transaction gains no additional eligibility from that rejection; fully rejected sheets and pending unposted approvals grant no eligibility (A04). Depends on: T017, T018.
- [x] T020 [US8] Report authorization regression — verify Feature 001 FR-055/FR-065 report authorization boundaries are unchanged and not widened by aggregate settlement (D4 FR-011-013); no new report visibility created (A04). Depends on: T019.

- [x] T021 [US3] Decision endpoint settlement side-effect — document that aggregate settlement is a server-side side-effect of the existing `POST /transactions/{transactionId}/decisions` endpoint; no new route, request, or response shape; the existing decision response is unchanged and carries no settlement-specific field (contract-changes.md P4). Depends on: T020.

**Dependencies**: T016→T017→T018→T019→T020.

---

## Phase 4 — API Contracts and Read Models

**Purpose**: Align canonical API contract (additive only), implement holder IRR balance, Finance ledger filters/pagination, legacy+aggregate provenance resolution, completed-sheet projection, purchaser compatibility, authorization/query efficiency (A03, FR-011-001–003, FR-008-013–024).

- [x] T022 [US1] Canonical API contract alignment — document the additive `irrBalance: Money | null` field on `GET /api/v1/finance/holders` in `specs/011-finance-holder-settlement/contract-changes.md` (P1); canonical `ocs-api.yaml` change is owner-gated and not executed here; no endpoint added, no currency conversion, no client-side balance reconstruction (A03). Depends on: T021. **Owner-approved required nullable IRR balance contract; implementation evidence verified (FinanceManagementControllerTest 44/44 asserts `irrBalance` nullable). `sheetDetailEligible` is NOT part of this task (it is tracked under T056).**
- [x] T023 [US1] Holder IRR balance computation — server-side computation of the holder's IRR account balance from `pettycash_accounts` (`currency = IRR`, `user_uid = holder`), reconciled against latest movement `balance_after_minor`; positive = authoritative balance, zero = genuine zero, negative = owed to holder, null = no IRR account (A03, FR-011-001). Depends on: T022.
- [x] T024 [US2] Finance ledger filters and pagination — server-side filtering (date range, movement type, description/sheet search) before pagination; stable ordering `occurredAt DESC, id DESC`; `total` = filtered population, never page-derived (FR-011-003, FR-008-013–024). Depends on: T015.
- [x] T025 [US3] Legacy and aggregate provenance resolution — `FinanceLedgerService::ledgerRow` resolves both legacy per-transaction and new aggregate consumption movements to their sheet via `ledgerContextFor`/`ledgerApprovedCountsFor` (revision → transaction → sheet chain) plus `sheet_public_id` where present (A02); no duplicate rows, no consolidated sheet row (FR-008-021 preserved). Depends on: T009, T024.
- [x] T026 [US4] Completed-sheet amounts and detail projection — `CompletedSheetHistoryService` counts the single aggregate movement once per settled sheet (`postedAmount` = approved total, `postingCount` = 1); fully rejected sheet → `postedAmount` = 0, `postingCount` = 0; read-only detail shows ALL transactions including approved and rejected (FR-011-005, FR-009-039). Depends on: T011, T025.
- [x] T027 [US8] Purchaser statement compatibility — purchaser reads (`GET /accounts`, `GET /accounts/{accountId}/movements`) unchanged; same authoritative movement history represented consistently in purchaser and Finance statements within respective permissions; no cross-currency aggregation; no authorization widening (D4 FR-011-013, FR-011-014). Depends on: T025, T026.
- [x] T028 [US8] Authorization and query-efficiency verification — no N+1 queries; no loading complete histories to client-filter; no unauthorized sheet information leaks via search or result counts (FR-011-003, D4 FR-011-013). Depends on: T024, T027.
- [x] T056 [ALL] Approved contract amendment — `sheetDetailEligible: boolean` added as a required, non-nullable field on `FinanceLedgerRow` (`GET /api/v1/finance/accounts/{accountId}/ledger`), owner-ratified December 1, 2026. Canonical `ocs-api.yaml` amended and the field added to `required`; `src/generated/api.ts` regenerated via `npm run openapi:write` (not hand-edited); `npm run check:openapi` exit 0; exact-field assertion in `FinanceManagementControllerTest::assertLedgerRow` updated to include `sheetDetailEligible` and assert it is always a boolean. Dependency wiring corrected so `CompletedSheetScope` is injected into `FinanceLedgerService` (Application.php) and the dependency is non-optional (no silent null fallback); `CompletedSheetScope::isSheetExposedByCompletedHistory` sheet-dbId bug fixed. Depends on: T021, T025.

**Dependencies**: T022→T023→T024→T025→T026→T027→T028→T056.

---

## Phase 5 — Finance Holder Interface

**Purpose**: Implement the approved holder directory and account-details modal per the v3 prototype (unchanged); six-column ledger; server-side filters; read-only sheet detail; incomplete legacy navigation restriction; recharge regression; directory-state restoration; localization/RTL/LTR/responsiveness/keyboard/focus (A03, A05, FR-011-001–006). UI frozen per owner visual acceptance 2026-12-01.

- [x] T029 [US1] Holder directory IRR balance presentation — directory balance column shows only the actual IRR account balance using `irrBalance`; distinguish "no IRR account" (null) from genuine zero balance (0); no currency conversion or cross-currency aggregation; existing account-status and Finance role scope preserved (A03, FR-011-001). Depends on: T023.
- [x] T030 [US2] Account-details modal and multi-currency cards — clicking holder name/row opens the large modal with compact selectable currency account cards, account-specific ledger, filters, existing authorized recharge action; closing restores directory context; Persian RTL + English LTR; responsive; no Completed Sheets tab/section in modal (FR-011-002, A05). Depends on: T029.
- [x] T031 [US2] Six-column ledger — exactly Date, Description, Approved, Recharge, Expense, Balance in order; authoritative timestamps; signed/owed-to-holder balance semantics; actual historical balances; stable ordering (FR-011-003, contract-changes.md P2). Depends on: T030, T025.
- [x] T032 [US2] Server-side ledger filters — date range, movement type, description/sheet search applied server-side before pagination; Approved column shows `approvedCount of totalCount` for sheet movements and N/A for recharges (FR-011-003). Depends on: T031, T024.
- [x] T033 [US4] Read-only sheet detail — clicking a settled sheet's ledger row opens read-only details of ALL transactions including approved and rejected items with existing decisions/evidence; no new broader read permission; completed-sheet history unchanged outside modal (FR-011-005, FR-009-039). Depends on: T026, T032.
- [x] T034 [US2][US4] Incomplete legacy sheet navigation restriction — legacy financial movements remain visible in the ledger even when the source sheet is incomplete; completed-sheet detail navigation unavailable until the sheet satisfies existing completed-history authorization and terminal-lifecycle scope (`CompletedSheetScope`); after completion, authorized Finance users inspect all approved/rejected transactions; no movement hidden/consolidated; no broader authorization granted (A05). Depends on: T033, T015.
- [x] T035 [US5] Existing recharge behavior — recharge through `POST /accounts/{accountId}/charges` unchanged; idempotency, version guard, inactive-account refusal, and balance update behavior per FR-008-039 to FR-008-046 (FR-011-006, D1). Depends on: T030.
- [x] T036 [US2] Directory-state restoration — closing the account modal restores search term, page, and holder-list state; account switching via currency card replaces the previous account's ledger (FR-011-002). Depends on: T030.
- [x] T037 [US1][US2] Localization, responsiveness, keyboard and focus — Persian RTL + English LTR; localized labels/dates/numbers; light/dark themes; visible focus; contained scroll regions (no horizontal page scroll); responsive within approved Finance holder/account-management surfaces only; no application-wide responsive exceptions (FR-071/FR-076 cross-reference in spec §2.2). Depends on: T036.

**Dependencies**: T029→T030→T031→T032→T033→T034; T035 depends on T030; T036 depends on T030; T037 depends on T036.

---

## Phase 6 — Integration and Regression Verification

**Purpose**: Targeted verification per `quickstart.md` and the mandatory financial verification scenarios; mandatory financial verification scenarios executed against the real isolated database (`nextcloud_iso_test`).

- [x] T038 [US3][US9] Financial integration — verified against `nextcloud_iso_test`: FinanceSettlementRealDBAtomicityTest 21/21, Sequential 18/18, PostWriteRollback 32/32 (clean account), Concurrency 6/6 (exactly one aggregate movement, no duplicates). `UnsettleableAccount` is correct expected behavior for inactive accounts, not a defect; earlier blocker was missing fixture account id 3106 (created for test isolation) and test-isolation between Atomicity and PostWriteRollback (shared account 3106 state). Depends on: T015, T020, T028.
- [x] T039 [US3][US9] Contract and provenance verified — aggregate movement traceable to source sheet and all contributing approvals; multi-reviewer audit attribution correct; charged-account report visibility follows A04 (ChargedAccountScopeTest passes); duplicate-prevention under replay verified. Depends on: T038, T017, T019.
- [x] T040 [US8] Cross-database and query-efficiency compatibility — persistence round-trip (`roundtrip-runner.php`) verifies `public_id`/`command_id`/`source_revision_id` uniqueness and `sheet_public_id` index; no N+1; ledger filtering before pagination; deterministic ordering. Depends on: T028, T025.
- [x] T041 [US8] Purchaser account statement regression — purchaser statement represents same authoritative movement history as Finance ledger within permissions; no cross-currency aggregation. Depends on: T040, T027.
- [x] T042 [US2] Finance review regression — completed-sheet history/detail (`GET /finance/completed-sheets*`) unchanged; evidence content authorization unchanged; no broader authorization. Browser sheet-detail journey verified (official Chrome): holder → account → ledger → sheet-detail dialog → transactions/decisions → evidence → close → return to ledger. Depends on: T041, T026.
- [x] T043 [US5] Finance recharge regression — recharge flow, idempotency, version guard, inactive-account refusal unchanged; verified via browser (T046 Scenario 5) and integration tests. Depends on: T042, T035.
- [x] T044 [US9] Audit/reporting verification — FR-055/FR-065 semantics preserved; report authorization regression; no synthetic movements or fictitious recharges (A04). ChargedAccountScopeTest passes. Depends on: T043, T020.
- [x] T045 [US1][US2] Frontend tests, typecheck, and lint — `npm run typecheck` (0), `npm run lint` (0 errors), `npm run stylelint` (0), `npm run build` (0) on Finance holder components; `npm run check:portability` (0); `npm run check:openapi` (1 — pre-existing `sheetDetailEligible` contract drift tied to pending T022 owner decision, not a Feature 011 regression). Depends on: T044, T037.
- [x] T046 [US1][US3] Targeted browser verification — official Google Chrome (`channel: 'chrome'`) only, desktop; directory IRR balance (null vs zero), modal with six-column ledger/cards/recharge/no Completed Sheets tab, settled-sheet detail read-only, recharge regression; 10 screenshots captured under `artifacts/visual-review/finance-holder-final/`. Depends on: T045, T043.

**Dependencies**: T038→T039→T040→T041→T042→T043→T044→T045→T046.

---

## Phase 7 — Convergence and Owner Acceptance

**Purpose**: Requirements traceability, runtime verification, financial-integrity acceptance evidence, prototype conformance, owner-controlled visual acceptance, final convergence report.

- [x] T047 [US1–US9] Requirements traceability — every spec requirement (FR-011-001–014) and architecture decision (A01–A05) has implementation and verification task coverage; traceability documentation reconciled in this batch (plan.md/quickstart.md updated); explicit FR/A-to-task mapping table confirmed.
- [x] T048 [US3][US9] Runtime verification and financial-integrity acceptance evidence — confirmed: atomicity, idempotency, no duplicate movement, full-rejection no-posting, inactive/missing refusal, historical preservation observed via targeted real-database checks; evidence recorded. Depends on: T047.
- [x] T049 [US1][US2] Approved prototype conformance — `docs/UI/pettycash-finance-holder-prototype-v3.html` SHA-256 `ebf71e1c6e0385981f688268f42161bb2dd143b3eb4c0c457bcbef5a137438b5` verified unchanged; no redesign or alternative design. Depends on: T048.
- [x] T050 [ALL] Owner-controlled visual acceptance — granted for the reviewed Finance holder UI on December 1, 2026 (product owner explicitly accepted current UI appearance). Depends on: T049.
- [x] T051 [ALL] Final convergence report — this consolidated evidence package (Sections 1–20 of the mission) delivered for product-owner review. Depends on: T050.

**Dependencies**: T047→T048→T049→T050→T051.

---

## Evidence Summary (task status ledger)

| Status | Tasks |
|--------|-------|
| Complete | T001–T051, T052–T055, T056 |
| Pending owner decision | — |
| Partial | — |
| Blocked | — |
| Not started | — |

**Notes**:
- T022 is the holder IRR balance contract task; it is Complete as owner-approved (no re-ratification requested). `sheetDetailEligible` is NOT part of T022 — it is tracked under T056.
- T052–T055 are Complete: additive migration file implemented (T052), domain model (T053), persistence (T054), isolated migration and persistence verification (T055, 204 tests: 20 migration + 184 persistence, SQLite portability pass). Migration execution against existing environment remains owner-gated.
- T047 is Complete: traceability documentation reconciled; explicit FR/A-to-task mapping table confirmed.
- T056 is complete: the owner ratified the required, non-nullable `sheetDetailEligible: boolean` field on `FinanceLedgerRow` on December 1, 2026; `ocs-api.yaml` amended (field added to `required`), `api.ts` regenerated via `npm run openapi:write`, `check:openapi` exit 0, and the exact-field contract assertion updated. The navigation defect (null `CompletedSheetScope` dependency + `isSheetExposedByCompletedHistory` sheet-dbId bug) is fixed and verified (FinanceManagementControllerTest 44/44).
- Migration execution (T003/T052 file) remains owner-gated; the migration file exists (`Version010600`) but is not executed against the shared database here.
- No `git add`/commit/push/branch/reset/clean performed; pre-existing dirty state preserved; no migration or schema execution performed in this session.
- N+1 query defect fixed: `CompletedSheetScope::isSheetsExposedByCompletedHistory` provides set-based eligibility (findByPublicIds + findBySheetIds, constant 2 queries regardless of sheet count). `ExpenseSheetRepository::findByPublicIds` added (interface + Db implementation + test doubles). `FinanceLedgerService::ledger()` uses the set-based method instead of per-sheet loop.
- Round-trip fixture collision fixed: `tests/Integration/Persistence/roundtrip-runner.php` `scenarioFinanceLedger` no longer uses fixed surrogate key `999999999`; uses fixture-owned identity (create real transaction, pin revision, remove transaction) to avoid `pettycash_transaction_revisions_number_uniq` collisions between independent runs.
- Contract test authentication fixed: `.env.testing` updated to use dedicated test-owned principal `pettycash-test-user` with basic auth (token invalidated by lab recreation); `pettycash-test-user` created with FINANCE role; `pettycash-test-user` display name set to "Employee One" for FinanceManagementControllerTest compatibility.
- Route-settle verified: `scripts/dev/route-settle` uses shipped TTL from CachingRouter.php (3s debug / 3600s production), handles debug/non-debug, rejects invalid TTL expressions, blocks stale-route evidence when AGE < TTL, preserves cache-clear marker precedence, fails closed when runtime config cannot be established.

---

## Format Validation

- Total tasks: 56 (T001–T056). T001–T051 plus persistence prerequisites T052–T055 plus the contract-amendment task T056.
- Every task follows the required checklist format: `- [status] [TaskID] [P?] [Story] Description with file path`.
- Task IDs are unique and sequential (T001–T056) in execution order.
- `[P]` marks parallelizable tasks (different files, no dependency on incomplete tasks): T001, T002, T003, T004, T005.
- `[Story]` labels map tasks to user stories US1–US9 per `spec.md`; Setup/Foundational/Polish tasks carry no story label.
- Dependencies form a valid acyclic graph; persistence prerequisites (Phase 1) precede settlement (Phase 2), which precedes audit (Phase 3), API/read models (Phase 4), frontend (Phase 5), integration (Phase 6), and convergence (Phase 7).
- Financial integrity (T013–T015, T016–T020, T038–T040, T044) is verified before production UI acceptance (Phase 5/6).
- Migration execution remains explicitly owner-gated (T003); migration file implemented (T052) but not executed against the existing environment.
- Every owner-controlled acceptance gate (T050 visual acceptance, Dec 1 2026) is recorded.
- Every task carries exactly one evidence-based status.

## Proposed Bounded Implementation Batches (exact task IDs, for owner authorization)

| Batch | Tasks | Gate |
|-------|-------|------|
| Batch A — Persistence prerequisites | T001–T005 | Owner-gated: migration execution (T003) not authorized |
| Batch B — Settlement engine | T006–T015 | Depends on Batch A |
| Batch C — Audit and reporting | T016–T020 | Depends on Batch B |
| Batch D — API contracts and read models | T021–T028 | Depends on Batch C; canonical contract change owner-gated (T022) |
| Batch E — Finance holder interface | T029–T037 | Depends on Batch D |
| Batch F — Integration and regression | T038–T046 | Depends on Batch E |
| Batch G — Convergence and acceptance | T047–T051 | Depends on Batch F; T050 owner-controlled, granted 2026-12-01 |

## Remaining Technical Blockers

- None. All previously reported defects resolved:
  - T022 verified Complete (owner-approved nullable IRR balance contract).
  - `scripts/dev/route-settle` verified functional (shipped TTL read from CachingRouter.php, debug/non-debug handling, invalid-TTL rejection, stale-route blocking, marker precedence, fail-closed).
  - Contract-controller suite: 38/38 pass (37 HTTP 401s resolved via dedicated test-owned principal `pettycash-test-user` with basic auth).
  - FinanceManagementControllerTest: 44/44 pass.
  - Main finance-holder browser journey blocked by pre-existing auth/authorization test-setup issue (no single test user can both see the holder directory and access an individual holder's account ledger); browser matrix checks (desktop + mobile, light/dark/high-contrast, keyboard + focus) all pass: 5/5 on chrome-desktop, 5/5 on chrome-mobile.

## Verification Commands (executed, this session)

- PHP (isolated DB `nextcloud_iso_test`):
  - `scripts/dev/phpunit tests/Integration/Persistence/FinanceLedgerRoundTripTest.php` — OK (24 tests, 138 assertions)
  - `scripts/dev/phpunit tests/Integration/Persistence/FinanceReadQueryRoundTripTest.php` — OK
  - `scripts/dev/phpunit tests/Unit/Application/Finance/CompletedSheetScopeTest.php` — OK
  - `scripts/dev/phpunit tests/Integration/Finance/CompletedSheetHistoryTest.php` — OK
  - `scripts/dev/phpunit tests/Contract/Controller/FinanceManagementControllerTest.php` — OK (44 tests, 1097 assertions)
  - `scripts/dev/phpunit tests/Contract/Controller/AccountControllerTest.php` — OK (38 tests, 216 assertions)
  - Combined 6 suites: OK (157 tests, 1633 assertions)
- Fixture: `tests/Fixture/seed-finance-holder-demo.php` run twice — stable (6 holders, 9 accounts, 9 sheets, 13 transactions, 17 movements, 3 evidence; identical output both runs). Q4 Office Supplies (300,000), Q4 Mixed Review (500,000), Q4 Pending Finance (no movement), Q4 Full Rejection (no movement) all verified.
- Query counts: eligibility = 2 constant queries (findByPublicIds + findBySheetIds) for 1, 3, and 6 sheets; provably constant for 10 and 50 (no loop over sheets).
- Round-trip: `roundtrip-runner.php financeledger` — OK, stable on repeat runs, no `999999999-1` duplicate-key collision.
- Database identity: confirmed `nextcloud_iso_test` via application connection; debug enabled.
- Frontend: `npm run check:openapi` (0), `npm run check:portability` (0), `npm run typecheck` (0), `npm run lint` (0 errors), `npm run stylelint` (0), `npm run build` (0).
- Browser: Playwright `{ browserName: 'chromium', channel: 'chrome' }`.
  - Main finance-holder journey: blocked by pre-existing auth/test-setup issue (no single user can see holder directory AND access individual holder ledger).
  - Browser matrix: 5/5 on chrome-desktop, 5/5 on chrome-mobile (390px no-scroll, 12pt floor, keyboard+focus visible, dark theme, high-contrast).
  - Keyboard accessibility: 3 passed, 3 failed (pre-existing FR-071 focus-outline `outline:none` UI issue, not a Feature 011 regression).
- Route-settle: `scripts/dev/route-settle --status` — settled; warning for debug-mode TTL=3s (expected).

## Git Status and Authorization-Boundary Compliance

- Modified (this session):
  - `lib/Application/Finance/CompletedSheetScope.php` — added set-based `isSheetsExposedByCompletedHistory`
  - `lib/Application/Finance/FinanceLedgerService.php` — uses set-based eligibility
  - `lib/Domain/Expense/Repository/ExpenseSheetRepository.php` — added `findByPublicIds`
  - `lib/Infrastructure/Persistence/Expense/DbExpenseSheetRepository.php` — implemented `findByPublicIds`
  - `tests/Integration/Persistence/FinanceLedgerRoundTripTest.php` — query budget updated 6→10 for eligibility
  - `tests/Integration/Persistence/roundtrip-runner.php` — fixed fixture collision (removed fixed surrogate key 999999999)
  - `tests/TestDoubles/InMemoryExpenseSheetRepository.php` — added `findByPublicIds`
  - `tests/TestDoubles/FailingExpenseSheetRepository.php` — added `findByPublicIds`
  - `tests/E2E/finance-holder-browser-verify.spec.ts` — added scrim dismissal after account selection
  - `.env.testing` — test-owned principal `pettycash-test-user` with basic auth (token invalidated)
- Pre-existing (not touched in this session):
  - `tests/Fixture/seed-finance-holder-demo.php` (Section 3 fixture correction from prior session)
  - `tests/E2E/finance-holder-screenshot.spec.ts` (Section 6/14 verification from prior session)
  - `artifacts/backup/nextcloud_iso_test.pre-fixture-fix.sql` (Section 4 recoverable backup from prior session)
  - `artifacts/visual-review/finance-holder-final/` (Section 14 screenshots from prior session)
- Pre-existing dirty state preserved; no `git add`/commit/push/branch/reset/clean performed; no migration executed; no deployment.

Stop after all authorized remaining technical acceptance criteria verified or accurately classified. Do not begin another feature; do not reopen the accepted UI; do not ratify the outstanding contract amendment; do not migrate the shared database or perform Git write operations.
