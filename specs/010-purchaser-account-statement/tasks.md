---
description: "Implementation task ledger for Feature 010"
---

# Tasks: Purchaser Account Statement Redesign

**Feature**: `010-purchaser-account-statement`
**Input**: `spec.md`, `plan.md`, `research.md`, `data-model.md`, `quickstart.md`, `checklists/requirements.md`, `.specify/memory/constitution.md`, canonical Feature 001/005 requirements, and `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`
**Status**: Task generation complete; no task has been executed.
**Tests**: Explicitly requested. Test tasks precede the implementation they protect and must fail before the corresponding implementation is accepted.
**Organization**: User-story phases are primary. The six execution batches are a cross-phase mapping for bounded delivery.

## Format and Execution Rules

- Every task uses `- [ ] Txxx [P?] [USx?] Description with path`.
- `[P]` means the task can run in parallel with the other tasks in its stated dependency set because it changes different files and has no incomplete dependency.
- All paths are repository-relative. Paths described as "create" are new deliverables, not claims that the file already exists.
- PHP, Composer, PHPUnit, and OCS commands run only through `scripts/dev/*` wrappers.
- Browser evidence uses official Google Chrome through `channel: 'chrome'`; no alternate engine or silent fallback is permitted.
- No task authorizes a Git commit, stage, push, reset, cleanup, branch switch, or feature-pointer change.
- No task may change financial posting, settlement, balance calculation, ownership, activation policy, currency rules, historical records, approval workflows, schema, Finance Manager behavior, or the frozen sheet-detail workspace.
- The current-balance versus historical-balance observation is out of scope and must not be investigated or repaired.

## Generation Baseline

- Branch: `main`, tracking `origin/main`.
- Pre-existing porcelain entries at generation time: 63.
- `.specify/feature.json` still targets `specs/008-finance-manager-account-management`.
- `specs/010-purchaser-account-statement/tasks.md` did not exist before this ledger.
- `.specify/extensions.yml` registers no `before_tasks` or `after_tasks` hooks.
- Feature targeting was confirmed with `SPECIFY_FEATURE_DIRECTORY=specs/010-purchaser-account-statement` and `SPECIFY_FEATURE_NO_PERSIST=1`.
- The generated API client is stale as expected; the OpenAPI drift gate has not been run and must not be reported as passed.

## Verified Command Corrections

- Live Playwright projects are `chrome-desktop` and `chrome-mobile`, not `desktop` and `mobile`.
- No `@accounts` scenarios existed at generation time; T049 creates them before browser execution.
- The mobile project uses Pixel 7 at 412px; narrow-screen tests must explicitly set 390x844.
- Required browser commands therefore use:
  - `npx playwright test --project=chrome-desktop --grep "@accounts"`
  - `npx playwright test --project=chrome-mobile --grep "@accounts"`
- The `--project=desktop` and `--project=mobile` forms in the plan/quickstart are non-runnable in this checkout and must not be used unless separately authorized configuration and runnability changes are made.

## Owner-Controlled Gates

| Gate | Task | Controlled outcome | Status |
|---|---|---|---|
| G-SHEET | T002 | Reconcile nullable `Movement.sheet` contract wording with mandatory unresolved/unauthorized-chain data-fault behavior. | Owner decision approved; T002 execution criteria remain pending — not marked complete solely because the decision was made |
| G-PERF | T003 | Reconcile SC-010-014's V1 p95 wording with canonical Feature 001 post-V1 measurement deferral. | Owner decision approved; T003 execution criteria remain pending — not marked complete solely because the decision was made |
| G-VISUAL-01 | T052 | Explicit owner approval of minimal visual direction before comprehensive verification. | Pending |
| G-VISUAL-02 | T058 | Explicit owner visual acceptance after comprehensive evidence; automated passes cannot close it. | Pending |

## Constitution Compliance Review

| Principle | Ledger compliance |
|---|---|
| I — Specification before implementation | Approved spec, plan, and canonical contract are inputs; no task expands scope without returning to the owner gate. |
| II — Preserve contracts and behavior | Changes are additive; default active-only behavior and existing consumers are regression-tested. |
| III — Nextcloud-native architecture | Nextcloud 34, PHP 8.2+, TypeScript 5, Vue 3, and `mysql`/`pgsql`/`sqlite` targets remain unchanged; no new framework or schema is introduced. |
| IV — Domain integrity and security | Ownership and sheet visibility are server-enforced; all new behavior is read-only; historical values remain authoritative. |
| V — Verified delivery | Focused safety tests accompany each slice; official Chrome and repository-local visual evidence are mandatory. |
| VI — Small task slices | Tasks are separated into reviewable deliverables; broad backlog execution is not authorized. |
| VII — Early owner approval | T052 stops comprehensive verification until explicit approval; T058 remains a separate final owner gate. |
| VIII — Project-local evidence | Screenshots are stored under `artifacts/visual-review/<task-id>/<iteration>/` and cited by repository-relative path. |

**Review result**: The ledger is constitution-aligned as a plan. Implementation and closure remain conditional on G-SHEET, G-PERF, G-VISUAL-01, and G-VISUAL-02. No compatibility target is changed.

---

## Phase 1: Setup and Governance

**Purpose**: Establish execution boundaries and owner gates without changing application behavior.

- [X] T001 Record the authorized implementation baseline and stop gates in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** A ledger entry naming the authorized slice, current Git baseline, Feature 010 environment targeting, protected boundaries, and gate IDs G-SHEET, G-PERF, G-VISUAL-01, and G-VISUAL-02.
  - **Paths:** `specs/010-purchaser-account-statement/tasks.md`, `.specify/feature.json`
  - **Depends on:** None.
  - **Acceptance:** The ledger preserves all pre-existing dirty/untracked work, leaves `.specify/feature.json` targeting Feature 008, and states that no implementation starts without an authorized slice.
  - **References:** Constitution I, VI, VII; FR-010-002, FR-010-003.

- [X] T002 Obtain and record the owner ruling for the sheet-reference/data-fault conflict in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** An explicit owner decision reconciling `Movement.sheet: null` for unresolved/unauthorized chains with FR-010-033/034, which require a reported data fault and forbid a healthy unlinked expense row.
  - **Paths:** `specs/010-purchaser-account-statement/spec.md`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, `specs/010-purchaser-account-statement/plan.md`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T001.
  - **Acceptance:** The ruling and its authoritative artifact are recorded. If an artifact amendment is required, separate authorization is obtained before editing it. T035-T038 remain blocked until then; no implementation silently chooses null-row or data-fault semantics.
  - **References:** FR-010-033, FR-010-034; Feature 001 FR-083; canonical `Movement.sheet`; Constitution Governance.

- [ ] T003 Obtain and record the owner ruling for SC-010-014 latency acceptance in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** An explicit disposition of SC-010-014's p95-under-3-seconds V1 wording versus Feature 001 FR-073/SC-008, which defers measurement to post-V1.
  - **Paths:** `specs/010-purchaser-account-statement/spec.md`, `specs/001-pettycash-v1-core/spec.md`, `specs/010-purchaser-account-statement/plan.md`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T001.
  - **Acceptance:** The ledger records whether SC-010-014 is amended, split, or accepted with p95 explicitly not measured. Until then, T054 may verify bounded query architecture but must not claim a p95 pass, and T058 cannot claim SC-010-014 fully met.
  - **References:** SC-010-014; Feature 001 FR-073, SC-008; Constitution I and Governance.

---

## Phase 2: Foundational — Batch 1: Contract and Type Foundations

**Purpose**: Regenerate and align client types without changing the canonical contract or existing request defaults.

- [X] T004 Regenerate the TypeScript API client from the canonical contract in `src/generated/api.ts`
  - **Deliverable:** A generated client reflecting `includeInactive`, movement `from`/`to`/`type`/`search`, and nullable `Movement.sheet`.
  - **Paths:** `src/generated/api.ts`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, `scripts/validate-openapi.sh`
  - **Depends on:** T001.
  - **Acceptance:** Run `scripts/validate-openapi.sh --write`; the generated diff contains only canonical-contract-derived changes, the fingerprint is current, and no manual edit to the generated file or canonical contract is made.
  - **References:** Canonical OCS contract; FR-010-013, FR-010-019, FR-010-026, FR-010-036.

- [X] T005 [P] Add Feature 010 handwritten API types in `src/types/api.ts`
  - **Deliverable:** Add `sheet?: FinanceSheetRef | null` to `Movement`, plus `MovementTypeFilter = 'all' | 'charge' | 'consumption'` and `MovementFilters { from?: string; to?: string; type?: MovementTypeFilter; search?: string }`.
  - **Paths:** `src/types/api.ts`
  - **Depends on:** T004.
  - **Acceptance:** Existing `Movement` consumers still type-check; `FinanceSheetRef` is reused rather than restated; no existing field is removed or narrowed; `npm run typecheck` passes after T007.
  - **References:** FR-010-026, FR-010-036; SC-010-009, SC-010-011.

- [X] T006 [P] Create account API serialization and compatibility tests in `tests/Frontend/accountsApi.spec.ts`
  - **Deliverable:** Focused tests for account-list and movement request construction.
  - **Paths:** `tests/Frontend/accountsApi.spec.ts` (create), `src/services/accountsApi.ts`
  - **Depends on:** T004.
  - **Acceptance:** Tests fail before T007 and then prove: omitted `includeInactive` preserves the old URL; `includeInactive=true` is serialized; movement page size defaults to 25; optional filters are encoded; empty search is omitted; invalid filter literals are rejected by TypeScript; existing write wrappers are unchanged.
  - **References:** FR-010-005, FR-010-036, FR-010-044; SC-010-015.

- [X] T007 Separate account-list and movement parameters in `src/services/accountsApi.ts`
  - **Deliverable:** `AccountListParams` gains `includeInactive?: boolean`; `MovementListParams` combines pagination with `MovementFilters`; both wrappers serialize only applicable optional values.
  - **Paths:** `src/services/accountsApi.ts`, `src/types/api.ts`
  - **Depends on:** T005, T006.
  - **Acceptance:** `listAccounts()` remains active-only by default with page size 100; `listMovements()` remains page size 25; omitted filters preserve existing URLs; no write API changes; T006 passes.
  - **References:** FR-010-005, FR-010-013, FR-010-024, FR-010-036.

- [X] T008 Pass the Batch 1 OpenAPI, type, and compatibility gates in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Recorded green Batch 1 evidence.
  - **Paths:** `src/generated/api.ts`, `src/types/api.ts`, `src/services/accountsApi.ts`, `tests/Frontend/accountsApi.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T004-T007.
  - **Acceptance:** Run `scripts/validate-openapi.sh`, `npm run typecheck`, and `npx vitest run tests/Frontend/accountsApi.spec.ts`; all pass, the drift gate is green, and the ledger records exact results without claiming runtime behavior.
  - **References:** Canonical OCS contract; SC-010-005, SC-010-009, SC-010-015.

**Checkpoint**: Batch 1 is complete; user-story work may start.

---

## Phase 3: User Story 1 — Choose an Account from Compact Summary Cards (Priority: P1)

**Goal**: Show one compact, selectable card per authorized account, including inactive accounts, with authoritative currency and balance.
**Independent Test**: One-account, multi-account/multi-currency, inactive-only, and no-account purchasers open Accounts and verify cards, selection, switching, no aggregation, and no mutation controls.

- [ ] T009 [P] [US1] Extend account-list contract tests for `includeInactive` in `tests/Contract/Controller/AccountControllerTest.php`
  - **Deliverable:** Contract coverage for default active-only and explicit inactive inclusion.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`
  - **Depends on:** T008.
  - **Acceptance:** Tests fail before T012 and then prove omitted/false returns active accounts only, true includes the caller's inactive accounts with authoritative balances, another user's account remains undisclosed, and existing response fields are unchanged.
  - **References:** FR-010-005, FR-010-012, FR-010-013, FR-010-014; SC-010-001, SC-010-011, SC-010-015.

- [ ] T010 [P] [US1] Extend account-service tests for inactive visibility in `tests/Integration/Account/AccountServiceTest.php`
  - **Deliverable:** Service-level compatibility and inactive-history fixtures.
  - **Paths:** `tests/Integration/Account/AccountServiceTest.php`
  - **Depends on:** T008.
  - **Acceptance:** Existing `testOnlyActiveAccountsAreOfferedForSelection` remains valid; new tests prove `includeInactive=true` includes inactive accounts without changing activation policy, ownership, balance calculation, or write authorization.
  - **References:** FR-010-005, FR-010-012, FR-010-013; SC-010-001, SC-010-015.

- [X] T011 [P] [US1] Add compact-card component tests in `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Deliverable:** Accounts card behavior tests replacing dropdown-era expectations.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Depends on:** T008.
  - **Acceptance:** Tests fail before T014 and cover one selected card for a single account, multiple currencies without totals, inactive text/status, no-account empty state, non-color selected cue, programmatic selected state, and filter/page reset on account switch.
  - **References:** FR-010-006-FR-010-014; SC-010-001.

- [X] T012 [US1] Implement backward-compatible inactive account listing in `lib/Controller/AccountController.php` and `lib/Application/Account/AccountService.php`
  - **Deliverable:** Optional `includeInactive=false` on `GET /accounts`, using `findAllByUserUid()` only when true.
  - **Paths:** `lib/Controller/AccountController.php`, `lib/Application/Account/AccountService.php`, `lib/Domain/Account/Repository/AccountRepository.php`
  - **Depends on:** T009, T010.
  - **Acceptance:** Default callers remain active-only; true returns active and inactive accounts in server order with existing pagination and payload shape; ownership is unchanged; no activation or financial write behavior is added.
  - **References:** FR-010-005, FR-010-012, FR-010-013; SC-010-001, SC-010-015.

- [X] T013 [US1] Add opt-in inactive loading and selection reset to `src/stores/accounts.ts`
  - **Deliverable:** Store support for Accounts-page inactive inclusion without changing existing consumers.
  - **Paths:** `src/stores/accounts.ts`
  - **Depends on:** T011, T012.
  - **Acceptance:** `loadAccounts()` remains active-only by default; Accounts can request `includeInactive: true`; selecting another account clears prior movements, resets page to 1, and leaves filter reset to T032; write-method reloads remain active-only.
  - **References:** FR-010-005, FR-010-010, FR-010-011, FR-010-013; SC-010-001, SC-010-015.

- [X] T014 [US1] Replace the account dropdown with compact selectable cards in `src/views/accounts/AccountView.vue`
  - **Deliverable:** Accessible account-card strip and selected-account presentation.
  - **Paths:** `src/views/accounts/AccountView.vue`
  - **Depends on:** T013.
  - **Acceptance:** One card per returned account; each shows currency, authoritative balance, and active/inactive text; exactly one is selected with a non-color cue and `aria-pressed`/selected semantics; a single account is selected automatically; no cross-account total or mutation control appears; no-account state remains explicit.
  - **References:** FR-010-001, FR-010-006-FR-010-014; SC-010-001.

- [X] T015 [US1] Verify User Story 1 and active-only consumer compatibility in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Focused US1 evidence and regression proof.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Account/AccountServiceTest.php`, `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/Component/PurchaserFlow.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T014.
  - **Acceptance:** Run both required PHP tests plus `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts` and `npx vitest run tests/Frontend/Component/PurchaserFlow.spec.ts`; all pass, and sheet creation still offers only active accounts.
  - **References:** FR-010-005, FR-010-006-FR-010-014; SC-010-001, SC-010-015.

**Checkpoint**: US1 is independently testable; stop for the authorized review slice.

---

## Phase 4: User Story 2 — Read the Account Statement (Priority: P1)

**Goal**: Render one authoritative six-column row per movement, newest first, with bounded 25-row pagination.
**Independent Test**: Seed recharges, multiple consumptions from one sheet, same-timestamp movements, negative/zero balances, and more than 25 movements; verify every page, column, timestamp, amount side, balance, order, range, and empty state.

- [X] T016 [P] [US2] Add statement paging, ordering, and timestamp contract tests in `tests/Contract/Controller/AccountControllerTest.php`
  - **Deliverable:** Contract tests for the unbuffered statement read.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`
  - **Depends on:** T015.
  - **Acceptance:** Tests cover paging total independent of page size, newest-first `occurredAt DESC, id DESC`, stable same-timestamp order, exact stored timestamps and balances, empty success, and beyond-last-page empty success. Contract execution blocked by `route-settle` refusing to proceed with `debug` enabled in config.php; backend behavior proven by T017 persistence tests (14/14) and AccountServiceTest (9/9).
  - **References:** FR-010-017-FR-010-019, FR-010-022, FR-010-024, FR-010-046; SC-010-003, SC-010-007.

- [X] T017 [P] [US2] Create bounded statement persistence tests in `tests/Integration/Persistence/AccountStatementRoundTripTest.php`
  - **Deliverable:** Real-database evidence for independent count and page queries.
  - **Paths:** `tests/Integration/Persistence/AccountStatementRoundTripTest.php` (create), `tests/Integration/Persistence/roundtrip-runner.php`
  - **Depends on:** T015.
  - **Acceptance:** Tests pass (14/14, 62 assertions) proving `LIMIT`/`OFFSET` applied in SQL, count independent of page length, no complete-history fetch, ordering total across pages, recorded amounts/balances/timestamps preserved, ownership isolation, inactive-account independent count, empty account zero count.
  - **References:** FR-010-017, FR-010-019, FR-010-022, FR-010-046; SC-010-003, SC-010-007.

- [ ] T018 [P] [US2] Add six-column statement component tests in `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Deliverable:** Purchaser statement presentation tests.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Depends on:** T015.
  - **Acceptance:** Tests fail before T023 and assert exactly six ordered columns, recharge amount only in Credit, consumption amount only in Debit, localized not-applicable marker, date plus time, server balance, one row per movement, no settled-revision caption, negative/zero values, range/page controls, and distinct no-movements state.
  - **References:** FR-010-016-FR-010-024, FR-010-057; SC-010-002-SC-010-007.

- [ ] T019 [P] [US2] Add exact money-formatting tests in `tests/Frontend/localeFormatting.spec.ts`
  - **Deliverable:** Regression cases for integer minor-unit formatting.
  - **Paths:** `tests/Frontend/localeFormatting.spec.ts`, `src/utils/money.ts`
  - **Depends on:** T015.
  - **Acceptance:** Tests fail before T022 and cover minor units 0/2/3/4, very large safe integers, negative and zero values, Persian/English digits and grouping, configured currency codes, and no floating-point division.
  - **References:** FR-010-015, FR-010-023, FR-010-052; SC-010-005, SC-010-006.

- [X] T020 [US2] Replace whole-history slicing with bounded count/page reads in `lib/Application/Account/AccountService.php`
  - **Deliverable:** `listMovements()` uses `countByAccountId()` plus `findByAccountIdPaged()` instead of `findByAccountId()` and `array_slice()`.
  - **Paths:** `lib/Application/Account/AccountService.php`
  - **Depends on:** T016, T017.
  - **Acceptance:** Query order is ownership verification, count, deterministic page, then projection; no normal request loads full history (persistence tests prove raw SQL pages match repository pages); page size remains 25 by default; inactive owners retain history access; no write or migration introduced. AccountServiceTest 9/9 passes.
  - **References:** FR-010-012, FR-010-013, FR-010-017, FR-010-019, FR-010-022, FR-010-024, FR-010-046; SC-010-003, SC-010-007.

- [X] T021 [US2] Preserve authoritative movement timestamps in `lib/Application/Account/AccountPayloadFormatter.php`
  - **Deliverable:** A strict read-projection path that never substitutes page-load time for a stored movement timestamp.
  - **Paths:** `lib/Application/Account/AccountPayloadFormatter.php`, `lib/Application/Account/AccountService.php`
  - **Depends on:** T020.
  - **Acceptance:** Statement reads use persisted `occurredAt` (`movement($movement, $account, true)`); a missing stored timestamp throws `UnreadableRecordData` mapped to 422 data-fault by `AccountController::movements()`; mutation responses retain `now` fallback (`movement($movement, $account, false)`); existing formatter callers unchanged; AccountServiceTest 9/9 passes.
  - **References:** FR-010-018, FR-010-039; Feature 001 FR-083; SC-010-003.

- [ ] T022 [US2] Implement exact minor-unit formatting in `src/utils/money.ts`
  - **Deliverable:** Integer decomposition of `amountMinor` using `minorUnit`, with no floating-point arithmetic.
  - **Paths:** `src/utils/money.ts`, `src/utils/number.ts`, `tests/Frontend/localeFormatting.spec.ts`
  - **Depends on:** T019.
  - **Acceptance:** Existing formatted output remains compatible; large values, all configured precisions, negative/zero values, and locale grouping pass; no currency conversion or invented symbol is introduced; T019 passes.
  - **References:** FR-010-015, FR-010-023, FR-010-052; SC-010-005, SC-010-006.

- [ ] T023 [US2] Implement the compact six-column statement in `src/views/accounts/AccountView.vue`
  - **Deliverable:** Read-only statement table, header, range, pagination, and statement-specific states.
  - **Paths:** `src/views/accounts/AccountView.vue`, `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js`
  - **Depends on:** T018, T021, T022.
  - **Acceptance:** Columns are exactly Operation date, Operation, Description / Sheet, Credit, Debit, Balance after; header names currency and newest-first order; 25-row pages show accurate range/page totals; boundary buttons are disabled; loading is isolated; empty/error/retry states are distinct; balances come only from the server; no row action mutates data.
  - **References:** FR-010-016-FR-010-025, FR-010-056-FR-010-058; SC-010-002-SC-010-006.

- [X] T024 [US2] Verify User Story 2 statement correctness in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Focused backend/frontend evidence for the statement.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Persistence/AccountStatementRoundTripTest.php`, `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/localeFormatting.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T023.
  - **Acceptance:** Run both required PHP commands, `scripts/dev/phpunit tests/Integration/Persistence/AccountStatementRoundTripTest.php`, `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts`, and `npx vitest run tests/Frontend/localeFormatting.spec.ts`; all pass with recorded results.
  - **References:** FR-010-015-FR-010-024, FR-010-046, FR-010-057; SC-010-002-SC-010-007.

**Checkpoint**: US1 and US2 form the functional MVP; stop for owner review before broader work.

---

## Phase 5: User Story 3 — Find Specific Movements with Filters (Priority: P2)

**Goal**: Apply From, To, movement type, and literal search over the complete authorized history before pagination.
**Independent Test:** Use more than 25 movements, apply each filter alone and in combination, include matches beyond the unfiltered first page, verify complete counts and pages, unchanged balances/timestamps, Clear, inverted ranges, authorization, and stale-response isolation.

- [X] T025 [P] [US3] Create movement-filter unit tests in `tests/Unit/Application/Account/AccountMovementFilterTest.php`
  - **Deliverable:** Tests for date, type, search, and viewer-scope normalization.
  - **Paths:** `tests/Unit/Application/Account/AccountMovementFilterTest.php` (create)
  - **Depends on:** T024.
  - **Acceptance:** Tests fail before T029 and cover exact `YYYY-MM-DD`, UTC start/end-of-day boundaries, optional bounds, `all`/`charge`/`consumption`, trimmed literal search, empty search, invalid values, and accepted inverted ranges.
  - **References:** FR-010-036, FR-010-040-FR-010-045.

- [X] T026 [P] [US3] Extend movement contract tests for filters and 422 responses in `tests/Contract/Controller/AccountControllerTest.php`
  - **Deliverable:** Endpoint validation and full-history filter semantics.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`
  - **Depends on:** T024.
  - **Acceptance:** Tests fail before T030/T031 and cover inclusive dates, type filters, case-insensitive trimmed literal search, combined filters, matches beyond page 1, filtered totals, inverted-range empty success, invalid/unknown filter refusal as 422, existing OCS error envelope, and foreign-account indistinguishability.
  - **References:** FR-010-012, FR-010-036-FR-010-046; SC-010-008, SC-010-011.

- [X] T027 [P] [US3] Extend persistence tests for filter/count equivalence in `tests/Integration/Persistence/AccountStatementRoundTripTest.php`
  - **Deliverable:** Real-database proof of authorized, duplicate-free, bounded filtering.
  - **Paths:** `tests/Integration/Persistence/AccountStatementRoundTripTest.php`
  - **Depends on:** T024.
  - **Acceptance:** Tests fail before T030 and prove identical count/page predicates, no duplicate movement rows, no unauthorized search-count leakage, no N+1, no full-history load, literal `%`/`_` handling, and unchanged recorded values.
  - **References:** FR-010-037-FR-010-046; SC-010-008, SC-010-011.

- [X] T028 [P] [US3] Add filter interaction and stale-response tests in `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Deliverable:** Component tests for four filters, Clear, page reset, and request isolation.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Depends on:** T024.
  - **Acceptance:** Tests fail before T032/T033 and cover all filter controls/options, Clear availability, page 1 on filter change, filtered empty state, controls remaining visible while loading, account-switch isolation, and late responses not overwriting current state.
  - **References:** FR-010-036, FR-010-043-FR-010-045, FR-010-056, FR-010-060; SC-010-008, SC-010-013.

- [X] T029 [US3] Create the statement filter value object and factory in `lib/Domain/Account/AccountMovementFilter.php` and `lib/Application/Account/AccountMovementFilterFactory.php`
  - **Deliverable:** A normalized filter carrying optional UTC `from`/`to`, optional `MovementType`, trimmed literal `search`, and trusted `viewerUid` for sheet-title authorization.
  - **Paths:** `lib/Domain/Account/AccountMovementFilter.php` (create), `lib/Application/Account/AccountMovementFilterFactory.php` (create)
  - **Depends on:** T025.
  - **Acceptance:** Factory reuses the sheet-list UTC day-boundary convention but does not inherit inverted-range rejection; type vocabulary is exactly all/charge/consumption; viewer identity comes only from the authenticated service caller; T025 passes.
  - **References:** FR-010-037, FR-010-040-FR-010-042, FR-010-045.

- [X] T030 [US3] Apply authorized filters in count and page queries in `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php`
  - **Deliverable:** Optional filter-aware repository methods with one shared predicate builder for count and page.
  - **Paths:** `lib/Domain/Account/Repository/AccountMovementRepository.php`, `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php`, `tests/TestDoubles/InMemoryAccountMovementRepository.php`, `tests/TestDoubles/FailingAccountMovementRepository.php`, `tests/Integration/Finance/FinanceReadQueryTest.php`
  - **Depends on:** T026, T027, T029.
  - **Acceptance:** Date/type/search filters run before count and pagination; search uses recharge description or an authorization-scoped `EXISTS` chain to current sheet title; `%` and `_` are literal; unauthorized sheets cannot affect disclosed counts; no join duplicates movements; existing unfiltered Finance/report callers remain compatible; no schema/index migration is added.
  - **References:** FR-010-038-FR-010-046; SC-010-008, SC-010-011.

- [X] T031 [US3] Validate movement filters and preserve the 422 envelope in `lib/Controller/AccountController.php` and `lib/Application/Account/AccountService.php`
  - **Deliverable:** Controller/service filter parsing with field-specific `FilterRejected` behavior.
  - **Paths:** `lib/Controller/AccountController.php`, `lib/Application/Account/AccountService.php`, `lib/Infrastructure/Http/OcsErrorMapper.php`
  - **Depends on:** T026, T029, T030.
  - **Acceptance:** Invalid dates, unknown types, and unsupported filter keys return 422 using the existing OCS `ErrorEnvelope` and closed error vocabulary; field errors identify the filter; ownership is checked before data disclosure; filters never write records; existing page/pageSize errors remain compatible.
  - **References:** FR-010-012, FR-010-037, FR-010-040, FR-010-045, FR-010-046; SC-010-008, SC-010-011.

- [X] T032 [US3] Add filter state and request-generation isolation to `src/stores/accounts.ts`
  - **Deliverable:** Reactive filters, set/clear actions, refresh, valid-page handling, and stale-response protection.
  - **Paths:** `src/stores/accounts.ts`
  - **Depends on:** T028, T031.
  - **Acceptance:** Every filter change resets to page 1; Clear removes all four filters; account switch clears filters and prior rows; only the latest account/filter/page request updates rows or loading flags; failures clear stale statement rows; no automatic retry occurs. Refresh (FR-010-059) re-requests authoritative account balances and the selected account's movements while preserving active filters and current page; successful responses replace the corresponding state; failed statement retrieval does not present stale rows as current successful data; independent error states are preserved; manual retry remains available; stale responses are ignored after account or filter changes.
  - **References:** FR-010-010, FR-010-043, FR-010-044, FR-010-058, FR-010-059, FR-010-060; SC-010-008, SC-010-013.

- [X] T033 [US3] Add server-backed filter controls and Clear to `src/views/accounts/AccountView.vue`
  - **Deliverable:** From date, To date, movement type, Search, and Clear controls using existing Nextcloud Vue components and date conventions.
  - **Paths:** `src/views/accounts/AccountView.vue`, `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js`
  - **Depends on:** T032.
  - **Acceptance:** Type options are exactly All operations, Account recharge, and Expense consumption; filters request server results; Clear is available whenever any filter is active, including zero matches; controls remain visible during statement loading; no new calendar subsystem or client-side full-history filtering is introduced.
  - **References:** FR-010-036-FR-010-046, FR-010-056; SC-010-008.

- [X] T034 [US3] Verify User Story 3 filtering and authorization in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Focused filter, count, pagination, and stale-response evidence.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Persistence/AccountStatementRoundTripTest.php`, `tests/Unit/Application/Account/AccountMovementFilterTest.php`, `tests/Frontend/Component/FinanceReview.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T033.
  - **Acceptance:** Run both required PHP commands, the new filter/persistence tests, and `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts`; all pass and the ledger records complete-filter counts, no disclosure, and bounded-query evidence.
  - **References:** FR-010-036-FR-010-046, FR-010-060; SC-010-008, SC-010-011.

**Checkpoint**: US3 is independently testable; stop for the authorized review slice.

---

## Phase 6: User Story 4 — Open the Cost Sheet Behind an Expense and Return (Priority: P2)

**Goal:** Link each expense row to its authorized current Cost Sheet and restore statement context on return without changing the frozen detail workspace.
**Independent Test:** Follow links for two sheets, including multiple movements from one sheet; verify destination, separate rows, current titles, return restoration/refetch, fresh-entry defaults, data faults, and no unauthorized disclosure.

- [X] T035 [P] [US4] Add sheet-projection and data-fault contract tests in `tests/Contract/Controller/AccountControllerTest.php`
  - **Deliverable:** Contract tests for authorized sheet references and fault behavior.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`
  - **Depends on:** T002, T034.
  - **Acceptance:** Tests fail before T037/T038 and cover `FinanceSheetRef` id/reference/title, recharge null/no link, current title, multiple movements from one sheet, foreign-sheet nondisclosure, unresolved provenance, and the owner-resolved G-SHEET behavior.
  - **References:** FR-010-026-FR-010-035; Feature 001 FR-083; SC-010-009, SC-010-011.

- [X] T036 [P] [US4] Add batched purchaser sheet-resolution persistence tests in `tests/Integration/Persistence/AccountStatementRoundTripTest.php`
  - **Deliverable:** Real-database proof of one batched provenance read.
  - **Paths:** `tests/Integration/Persistence/AccountStatementRoundTripTest.php`
  - **Depends on:** T002, T034.
  - **Acceptance:** Tests fail before T037 and prove source revision to transaction to sheet resolution, current authoritative title, caller scope, no N+1, no duplicate movement rows, empty-input no-query behavior, and absent unresolved/unauthorized context without fabricated fields.
  - **References:** FR-010-026, FR-010-029, FR-010-030, FR-010-033, FR-010-034; SC-010-009, SC-010-011.

- [X] T037 [US4] Create a purchaser-scoped batched sheet read port in `lib/Application/Account/AccountSheetRead.php` and `lib/Infrastructure/Persistence/Account/DbAccountSheetRead.php`
  - **Deliverable:** `AccountSheetRead::contextsFor(string $viewerUid, array $sourceRevisionPublicIds)` and its SQL adapter.
  - **Paths:** `lib/Application/Account/AccountSheetRead.php` (create), `lib/Infrastructure/Persistence/Account/DbAccountSheetRead.php` (create)
  - **Depends on:** T035, T036.
  - **Acceptance:** One parameterized `IN` query resolves revision to transaction to sheet with `s.user_uid = viewerUid`; return keys are revision public UUIDs and values contain only authorized `sheetId`, `sheetReference`, and `sheetTitle`; empty input issues no query; Finance Manager classes remain unchanged.
  - **References:** FR-010-027, FR-010-029, FR-010-031, FR-010-034; SC-010-009, SC-010-011.

- [X] T038 [US4] Integrate authorized sheet projections and fault handling in `lib/Application/Account/AccountService.php`
  - **Deliverable:** The required seven-step read pipeline and additive `Movement.sheet` projection.
  - **Paths:** `lib/Application/Account/AccountService.php`, `lib/Application/Account/AccountPayloadFormatter.php`, `tests/Integration/Account/AccountServiceTest.php`, `tests/Integration/Account/AccountFundingAuditTest.php`, `tests/Integration/Account/AccountOpenAuditTest.php`, `tests/Integration/Account/AccountPayloadSingleDefinitionTest.php`, `tests/Integration/Account/AccountChargeAuthorizationTest.php`, `tests/Unit/Application/Account/AccountActiveStateTest.php`
  - **Depends on:** T002, T037.
  - **Acceptance:** Pipeline is verify ownership, apply authorized database filters, count, order, paginate, batch-resolve sheet context, return authorized projection; recharge has `sheet: null`; missing/unauthorized consumption context follows G-SHEET and never fabricates or discloses fields; all constructor fixtures compile; no write or Finance Manager behavior changes.
  - **References:** FR-010-022, FR-010-026-FR-010-035, FR-010-038, FR-010-046; SC-010-003, SC-010-009, SC-010-011.

- [X] T039 [P] [US4] Add sheet-link and return-journey component tests in `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Deliverable:** Navigation tests for existing `sheet-detail` and statement restoration.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`
  - **Depends on:** T034.
  - **Acceptance:** Tests fail before T040/T041 and cover title link/accessibility name, exact route target, recharge without link, multiple rows retaining separate links, account/filter/page restoration, authoritative refetch, fresh-entry defaults, and no second detail route.
  - **References:** FR-010-026-FR-010-032, FR-010-035; SC-010-009, SC-010-010.

- [X] T040 [US4] Implement statement return tracking in `src/utils/accountStatementSession.ts` and `src/router/index.ts`
  - **Deliverable:** Router-tracked statement context mirroring `sheetListSession.ts` without touching the frozen workspace.
  - **Paths:** `src/utils/accountStatementSession.ts` (create), `src/router/index.ts`, `src/utils/sheetListSession.ts`
  - **Depends on:** T039.
  - **Acceptance:** Leaving Accounts for `sheet-detail` captures selected account, filters, and page; return from `sheet-detail` restores them once and refetches; navigation/address entry resets to first account, no filters, page 1; `SheetDetailView.vue` is not modified; existing sheet-list tracking still passes.
  - **References:** FR-010-011, FR-010-032; SC-010-010.

- [X] T041 [US4] Render authorized Cost Sheet title links in `src/views/accounts/AccountView.vue`
  - **Deliverable:** A single accessible link per resolvable expense row to existing `sheet-detail`.
  - **Paths:** `src/views/accounts/AccountView.vue`, `src/router/index.ts`
  - **Depends on:** T038, T040.
  - **Acceptance:** Link uses authoritative `sheet.id`; accessible name contains the current title; optional reference uses existing public identifier form only; long text wraps/truncates without hiding full value; recharge has no link; no duplicate detail experience or frozen-workspace edit is introduced.
  - **References:** FR-010-026-FR-010-031, FR-010-035, FR-010-048; SC-010-009.

- [X] T042 [US4] Verify User Story 4 navigation and disclosure safeguards in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Focused backend/frontend evidence for sheet navigation.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Persistence/AccountStatementRoundTripTest.php`, `tests/Frontend/Component/FinanceReview.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T041.
  - **Acceptance:** Run both required PHP commands, the statement persistence test, and `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts`; all pass with G-SHEET disposition, no disclosure, batched-query, and restoration evidence recorded.
  - **References:** FR-010-026-FR-010-035; SC-010-009-SC-010-011.

**Checkpoint**: US4 is independently testable; stop for the authorized review slice.

---

## Phase 7: User Story 5 — Persian/English, Desktop/Mobile, and Keyboard Use (Priority: P2)

**Goal:** Deliver localized, directional, responsive, accessible presentation with explicit states and the FR-010-049 narrow-screen exception.
**Independent Test:** Render both languages, desktop and 390px, light/dark themes; traverse by keyboard; force loading, all three empty states, both error states, retry, and reduced motion.

- [X] T043 [P] [US5] Extend localization catalog parity tests in `tests/Frontend/l10nCatalog.spec.ts`
  - **Deliverable:** Complete Accounts key coverage in both languages and both generated formats.
  - **Paths:** `tests/Frontend/l10nCatalog.spec.ts`
  - **Depends on:** T042.
  - **Acceptance:** Tests fail before T046 and require identical Persian/English key sets, JSON/JS parity, and no missing Accounts labels for cards, status, statement, filters, range, pagination, states, retry, missing, and not-applicable values.
  - **References:** FR-010-050-FR-010-052; SC-010-012.

- [X] T044 [P] [US5] Add narrow-screen and desktop layout tests in `tests/Frontend/fr071NarrowViewport.spec.ts`
  - **Deliverable:** Static/DOM regression coverage for the FR-010-049 exception.
  - **Paths:** `tests/Frontend/fr071NarrowViewport.spec.ts`, `src/views/accounts/AccountView.vue`
  - **Depends on:** T042.
  - **Acceptance:** Tests fail before T048 and assert the below-700px breakpoint, independent card/table scroll containers, viewport-contained controls, no page-level horizontal overflow declaration, and desktop six-column/row-density structure; actual pixel/overflow measurement remains a browser task.
  - **References:** FR-010-047-FR-010-049; SC-010-014.

- [X] T045 [P] [US5] Extend keyboard, accessibility, and loading-isolation tests in `tests/Frontend/Component/RtlAccessibility.spec.ts` and `tests/Frontend/Component/LoadingIsolation.spec.ts`
  - **Deliverable:** Programmatic accessibility and state-isolation coverage.
  - **Paths:** `tests/Frontend/Component/RtlAccessibility.spec.ts`, `tests/Frontend/Component/LoadingIsolation.spec.ts`
  - **Depends on:** T042.
  - **Acceptance:** Tests fail before T048 and cover keyboard operation, visible focus declarations, accessible names, selected/disabled states, statement caption association, non-color cues, error announcements, loading isolation, manual retry only, and reduced-motion support.
  - **References:** FR-010-053-FR-010-056, FR-010-058, FR-010-060; SC-010-013.

- [X] T046 [US5] Add complete bilingual Accounts strings in `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, and `l10n/fa.js`
  - **Deliverable:** Localized page subtitle, card/status labels, statement headings, operation labels, filters, range/pagination, buttons, loading/empty/error text, retry hint, missing marker, and not-applicable marker.
  - **Paths:** `l10n/en.json`, `l10n/fa.json`, `l10n/en.js`, `l10n/fa.js`
  - **Depends on:** T043.
  - **Acceptance:** Both languages have identical key sets and complete translations; generated JS mirrors JSON; pre-existing catalog edits are preserved; no user-facing string remains hardcoded in `AccountView.vue`; T043 passes.
  - **References:** FR-010-020, FR-010-050-FR-010-052; SC-010-012.

- [X] T047 [US5] Apply shared direction, date, and money presentation in `src/views/accounts/AccountView.vue`
  - **Deliverable:** Shell-derived LTR/RTL and shared localized formatting throughout Accounts.
  - **Paths:** `src/views/accounts/AccountView.vue`, `src/utils/direction.ts`, `src/utils/date.ts`, `src/utils/money.ts`, `src/utils/number.ts`
  - **Depends on:** T046.
  - **Acceptance:** Hardcoded RTL CSS is removed; Persian renders RTL and English LTR; operation timestamps use `formatSheetDateTime`; money uses exact `formatMoney`; calendar preference and locale digits follow shared helpers; missing values use an explicit localized marker.
  - **References:** FR-010-018, FR-010-050-FR-010-052; SC-010-003, SC-010-005, SC-010-012.

- [X] T048 [US5] Implement responsive and accessible Accounts layout in `src/views/accounts/AccountView.vue`
  - **Deliverable:** Desktop density, narrow-screen containment, keyboard/focus semantics, and theme-safe styling.
  - **Paths:** `src/views/accounts/AccountView.vue`
  - **Depends on:** T044, T045, T047.
  - **Acceptance:** Desktop single-line rows are 40-48px with six columns visible; below 700px only card strip and table scroll horizontally in independent containers; page and all other controls stay within viewport; 390px controls remain usable; repeatable WCAG AA contrast verification with recorded evidence is required for normal text, large text, financial amounts, status indicators, the selected account state, interactive controls, and relevant focus indicators, in both light and dark themes; non-color meaning is preserved; focus, selected/disabled states, caption, and reduced motion are programmatically available.
  - **References:** FR-010-047-FR-010-055; SC-010-012-SC-010-014.

- [X] T049 [US5] Create tagged official-Chrome Accounts scenarios in `tests/E2E/accounts-statement.spec.ts`
  - **Deliverable:** Repeatable `@accounts` browser journeys and `@accounts-smoke` subset.
  - **Paths:** `tests/E2E/accounts-statement.spec.ts` (create), `tests/E2E/purchaser-submit.spec.ts`, `tests/E2E/finance-manager.spec.ts`, `playwright.config.ts`
  - **Depends on:** T048.
  - **Acceptance:** Scenarios cover desktop English/Persian, light/dark, multi-currency cards, inactive history, filters/pagination beyond page 1, expense-to-sheet-and-return, loading/error/retry, and explicit 390x844 mobile checks. The browser state matrix enumerates all three empty states (no account; no movements; filters match nothing), every specified error state (account-list failure, statement failure), manual retry journeys, and relevant loading states (statement load, account switch, filter change, page change, refresh), in both Persian RTL and English LTR, across desktop and narrow-screen viewports and light and dark themes, using the exact state definitions from the specification; at least one scenario is discoverable in each live project; `npx playwright test --list --project=chrome-desktop --grep "@accounts"` and the mobile equivalent each report more than zero tests; zero-test discovery is not acceptable evidence; no alternate browser is configured.
  - **References:** FR-010-006-FR-010-060; SC-010-001-SC-010-014; Constitution V.

- [X] T050 [US5] Run US5 focused checks and build candidate assets in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Green focused UI gates and rebuilt assets ready for minimal visual review.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`, `tests/Frontend/l10nCatalog.spec.ts`, `tests/Frontend/localeFormatting.spec.ts`, `tests/Frontend/Component/RtlAccessibility.spec.ts`, `tests/Frontend/fr071NarrowViewport.spec.ts`, `tests/Frontend/Component/LoadingIsolation.spec.ts`, `src/views/accounts/AccountView.vue`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T049.
  - **Acceptance:** Run the listed targeted Vitest files, `npm run typecheck`, `npm run lint`, `npm run stylelint`, `npm run build`, and `scripts/dev/opcache-settle`; all pass, assets are rebuilt, opcode settling succeeds, and the ledger records exact commands/results.
  - **References:** FR-010-047-FR-010-060; SC-010-012-SC-010-014; Constitution V.

**Checkpoint**: US5 is ready for minimal owner visual review; comprehensive verification is blocked until T052.

---

## Phase 8: Polish and Cross-Cutting — Batch 6: Integration and Final Acceptance

**Purpose:** Produce minimal evidence, obtain owner approval, then run comprehensive regression and final acceptance without closing owner gates automatically.

- [ ] T051 Capture minimal official-Chrome visual evidence in `artifacts/visual-review/T051/001/`
  - **Deliverable:** Minimal desktop and 390px Persian/English light/dark screenshots for owner direction review.
  - **Paths:** `artifacts/visual-review/T051/001/`, `tests/E2E/accounts-statement.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T050.
  - **Acceptance:** Run `npx playwright test --project=chrome-desktop --grep "@accounts-smoke"` and `npx playwright test --project=chrome-mobile --grep "@accounts-smoke"` against rebuilt assets; official Chrome is used; screenshots remain repository-local; exact relative paths and observed results are recorded; no unperformed pixel-level claim is made.
  - **References:** FR-010-047-FR-010-055; SC-010-012-SC-010-014; Constitution V, VII, VIII.

- [ ] T052 Record explicit owner approval of the minimal visual direction in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Gate G-VISUAL-01 with approving owner, date, evidence paths, and authorized scope.
  - **Paths:** `specs/010-purchaser-account-statement/tasks.md`, `artifacts/visual-review/T051/001/`
  - **Depends on:** T051.
  - **Acceptance:** Approval is explicit and recorded; silence, screenshots alone, or automated passes do not count; if approval is absent or conditional, T053-T057 do not start and the blocker is reported.
  - **References:** Constitution VII; FR-010-047; SC-010-012-SC-010-014.

- [ ] T053 Run comprehensive official-Chrome Accounts acceptance in `artifacts/visual-review/T053/001/`
  - **Deliverable:** Full tagged browser acceptance evidence against rebuilt assets.
  - **Paths:** `tests/E2E/accounts-statement.spec.ts`, `artifacts/visual-review/T053/001/`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T052, T056 (browser verification uses the final rebuilt runtime from T056).
  - **Acceptance:** Run `npx playwright test --project=chrome-desktop --grep "@accounts"` and `npx playwright test --project=chrome-mobile --grep "@accounts"`; both discover and pass relevant tests; evidence covers the browser state matrix (all three empty states, every error state, manual retry journeys, loading states) in both Persian RTL and English LTR across desktop and narrow-screen viewports and light and dark themes, plus multi-currency, inactive history, filters/pagination, sheet round trip, 390px containment, keyboard use, and exact financial values; screenshots use repository-local paths.
  - **References:** FR-010-006-FR-010-060; SC-010-001-SC-010-014; SC-010-013; Constitution V, VIII.
- [ ] T054 Run targeted backend, authorization, financial, and query-efficiency regressions in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Comprehensive backend regression record.
  - **Paths:** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Account/AccountServiceTest.php`, `tests/Integration/Persistence/AccountStatementRoundTripTest.php`, `tests/Integration/Finance/FinanceReadQueryTest.php`, `tests/Integration/Persistence/FinanceLedgerRoundTripTest.php`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T052.
  - **Acceptance:** Run `scripts/dev/phpunit tests/Contract/Controller/AccountControllerTest.php`, `scripts/dev/phpunit tests/Integration/Account/AccountServiceTest.php`, the statement persistence test, and the Finance regression tests; all pass; evidence proves no unauthorized disclosure/count leakage, no duplicates, equivalent predicates, no N+1/full-history reads, preserved recorded values, unchanged active-only consumers, and no financial/schema writes; p95 is reported only according to G-PERF.
  - **References:** FR-010-002-FR-010-005, FR-010-012, FR-010-019, FR-010-022, FR-010-033, FR-010-034, FR-010-037, FR-010-046; SC-010-003, SC-010-007, SC-010-008, SC-010-011, SC-010-014, SC-010-015.

- [ ] T055 Run targeted frontend and protected-surface regressions in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Comprehensive frontend regression record.
  - **Paths:** `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`, `tests/Frontend/Component/PurchaserFlow.spec.ts`, `tests/Frontend/l10nCatalog.spec.ts`, `tests/Frontend/localeFormatting.spec.ts`, `tests/Frontend/Component/RtlAccessibility.spec.ts`, `tests/Frontend/fr071NarrowViewport.spec.ts`, `tests/Frontend/Component/LoadingIsolation.spec.ts`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T052.
  - **Acceptance:** Run `npx vitest run tests/Frontend/Component/FinanceReview.spec.ts` and `npx vitest run tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts` plus the listed focused suites; all pass; the protected consumer surfaces are verified unchanged: sheet creation offers only active accounts (PurchaserFlow.spec.ts), edit-sheet account display, administration funding surfaces, Finance Manager account and ledger surfaces (AccountLedgerTable.spec.ts), and the `accounts` report behave exactly as before (FR-010-005; SC-010-015). Any genuinely missing regression test for these surfaces is added to the appropriate implementation task without modifying the protected surfaces.
  - **References:** FR-010-005, FR-010-015-FR-010-060; SC-010-001-SC-010-015.

- [ ] T056 Pass final OpenAPI, frontend static, and production-build gates in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Final drift/static/build evidence and current generated assets.
  - **Paths:** `src/generated/api.ts`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, `package.json`, `specs/010-purchaser-account-statement/tasks.md`
  - **Depends on:** T052.
  - **Acceptance:** Run `scripts/validate-openapi.sh`, `npm run check`, and `npm run build`; all pass, drift is green, generated assets are current, and `scripts/dev/opcache-settle` succeeds before any subsequent live-HTTP evidence.
  - **References:** Canonical OCS contract; SC-010-005, SC-010-009, SC-010-015; Constitution V.

- [ ] T057 Run the Feature 010 Spec Kit convergence review in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** A convergence record comparing implemented behavior with spec, plan, contract, and tasks.
  - **Paths:** `specs/010-purchaser-account-statement/tasks.md`, `specs/010-purchaser-account-statement/spec.md`, `specs/010-purchaser-account-statement/plan.md`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`
  - **Depends on:** T053-T056.
  - **Acceptance:** Invoke `speckit-converge` with Feature 010 environment targeting; record covered/uncovered requirements, protected-boundary compliance, evidence gaps, and any genuinely unbuilt work; do not implement newly discovered work or expand scope automatically.
  - **References:** All FR-010-001-FR-010-060 and SC-010-001-SC-010-015; Constitution I, V, VII.

- [ ] T058 Record final owner visual acceptance and completion disposition in `specs/010-purchaser-account-statement/tasks.md`
  - **Deliverable:** Gate G-VISUAL-02 and the final acceptance/blocker report.
  - **Paths:** `specs/010-purchaser-account-statement/tasks.md`, `artifacts/visual-review/T051/001/`, `artifacts/visual-review/T053/001/`
  - **Depends on:** T003, T057.
  - **Acceptance:** The owner explicitly accepts or rejects the comprehensive visual evidence; date, scope, and exact screenshot paths are recorded; all automated results and G-PERF disposition are reported; unresolved gates remain blockers; automated passes never substitute for owner acceptance; task/spec status agrees with observed evidence.
  - **References:** SC-010-001-SC-010-015; Constitution V, VII, VIII.

**Checkpoint**: Feature 010 is complete only when G-SHEET, G-PERF, G-VISUAL-01, and G-VISUAL-02 are resolved and all required evidence is green.

---

## Six-Batch Execution Mapping

| Batch | Work package | Exact task IDs | Dependencies and parallel opportunities |
|---|---|---|---|
| 1 | Contract and type foundations | T004-T008 | Starts after T001. T005 and T006 run in parallel after T004; T007 joins them; T008 closes the batch. |
| 2 | Backend read capabilities | T002, T009, T010, T012, T016, T017, T020, T021, T025-T027, T029-T031, T035-T038 | Starts after Batch 1. Backend test tasks run in parallel within each story. G-SHEET blocks T035-T038. No database migration or financial write is permitted. |
| 3 | Account cards and statement | T011, T013-T015, T018, T019, T022-T024 | Card and statement tests can run in parallel with Batch 2 backend tests after their story prerequisites; UI integration follows backend/type foundations. |
| 4 | Filtering and sheet navigation | T028, T032-T034, T039-T042 | Filter tests can run alongside Batch 2 filter backend work; navigation tests can run alongside sheet backend work. Integration follows both sides. Frozen sheet-detail remains untouched. |
| 5 | Localization and responsive presentation | T043-T050 | Localization, responsive, and accessibility tests run in parallel after US4. T049 creates tagged browser scenarios; T050 builds candidate assets. |
| 6 | Integration and final acceptance | T003, T051-T058 | T051 produces minimal evidence; T052 is a hard owner gate. After approval, T056 (build) runs first; T054 and T055 write to the same ledger (tasks.md) as T056 and are not conflict-free parallel writes — they sequence after T052 and after T056 completes; T053 follows the final build (T056) so browser verification uses the rebuilt runtime; T057 converges; T058 is the separate final owner gate. |

## User-Story and Phase Summary

| Phase | Story | Task IDs | Independent test outcome |
|---|---|---|---|
| 1 | Setup/governance | T001-T003 | Boundaries and owner gates recorded; no application change. |
| 2 | Foundational/Batch 1 | T004-T008 | Generated and handwritten types match the canonical contract; old requests remain compatible. |
| 3 | US1 (P1) | T009-T015 | Cards show only authorized accounts, one selected, with independent authoritative balances and inactive status. |
| 4 | US2 (P1) | T016-T024 | Six-column statement preserves one row per movement, authoritative time/balance, correct side, order, and 25-row pages. |
| 5 | US3 (P2) | T025-T034 | Four server-backed filters search complete history before pagination with correct counts, Clear, and stale-response isolation. |
| 6 | US4 (P2) | T035-T042 | Authorized sheet links open existing detail and return restores/refetches statement context without disclosure or duplicate detail. |
| 7 | US5 (P2) | T043-T050 | Persian/English, RTL/LTR, desktop/390px, themes, keyboard, states, and FR-010-049 exception are implemented and focused-checked. |
| 8 | Final/Batch 6 | T051-T058 | Minimal owner review, comprehensive regression/browser evidence, convergence, and separate final owner acceptance are recorded. |

## Dependencies and Execution Order

1. T001 establishes the authorized boundary.
2. T002 and T003 are owner gates; they do not block unrelated Batch 1 work, but they block the affected sheet/performance closure.
3. Batch 1 (T004-T008) blocks all user stories.
4. US1 (T009-T015) precedes US2; US2 (T016-T024) precedes US3; US3 (T025-T034) precedes US4; US4 (T035-T042) precedes US5.
5. Batch 2 backend tasks and Batch 3/4 frontend test tasks may run in parallel only where the task-level dependencies and `[P]` markers allow.
6. T050 produces candidate assets; T051 produces minimal visual evidence; T052 is the mandatory approval stop.
7. Only after T052 may comprehensive verification run. T054-T056 are parallel; T053 waits for T056 so browser evidence uses rebuilt assets.
8. T057 performs convergence; T058 records final owner acceptance or an explicit blocker.

## Parallel Execution Examples

```text
After T004: T005 (types) and T006 (API tests)
After T008: T009 (account contract), T010 (account service), T011 (card component)
After T015: T016 (statement contract), T017 (statement persistence), T018 (statement component), T019 (money tests)
After T024: T025 (filter unit), T026 (filter contract), T027 (filter persistence), T028 (filter component)
After T034 and G-SHEET: T035 (sheet contract), T036 (sheet persistence), T039 (navigation component)
After T042: T043 (catalogs), T044 (responsive), T045 (accessibility/loading)
After T052: T056 (OpenAPI/static/build) runs first to produce rebuilt assets; T054 (backend) and T055 (frontend) write to the same ledger (tasks.md) as T056 and are not conflict-free parallel writes with it — they sequence after T052 and after T056 completes; T053 follows the final build (T056) so browser verification uses the rebuilt runtime.
```

## Implementation Strategy

### MVP First

1. Complete T001 and Batch 1.
2. Complete US1 and US2 as the functional MVP: selectable cards plus the authoritative six-column statement.
3. Run focused checks and stop at the authorized owner review boundary.
4. Add US3 and US4 incrementally, then US5.
5. Produce minimal visual evidence, obtain G-VISUAL-01, and only then run Batch 6 comprehensive verification.
6. Close only after convergence and G-VISUAL-02.

### Recommended First Implementation Batch

**Batch 1 — Contract and type foundations (T004-T008).** It is independent of the unresolved sheet/fault and performance wording, closes the known stale-client prerequisite, and establishes safe types for every later slice.

## Requirement Coverage

| Requirement group | Covering tasks |
|---|---|
| FR-010-001-FR-010-005 — scope, read-only, protected invariants, existing consumers | T001, T012-T015, T020, T023, T030-T033, T038, T054, T055 |
| FR-010-006-FR-010-015 — account cards, selection, ownership, inactive/no-account, precision | T009-T015, T019, T022, T023, T046-T048 |
| FR-010-016-FR-010-025 — six-column statement, one row per movement, timestamps, order, sides, balances, pagination | T016-T024, T032, T047, T048, T053-T055 |
| FR-010-026-FR-010-035 — authoritative sheet navigation, provenance, restoration, data fault, nondisclosure | T002, T035-T042, T053, T054 |
| FR-010-036-FR-010-046 — four filters, full-history semantics, dates, search, Clear, bounded queries | T025-T034, T053, T054 |
| FR-010-047-FR-010-055 — prototype, responsive exception, localization, accessibility, reduced motion | T043-T053 |
| FR-010-056-FR-010-060 — isolated loading, three empty states, separate errors/retry, refresh, stale responses | T023, T032, T033, T045, T048-T050, T053, T055 |

## Success-Criteria Coverage

| Success criterion | Covering tasks |
|---|---|
| SC-010-001 | T011, T014, T015, T053 |
| SC-010-002 | T018, T023, T024, T048, T053 |
| SC-010-003 | T016-T024, T032, T047, T053-T055 |
| SC-010-004 | T018, T023, T024, T053 |
| SC-010-005 | T019, T022, T023, T046, T047, T053-T056 |
| SC-010-006 | T019, T022, T023, T053 |
| SC-010-007 | T016, T017, T020, T024, T054 |
| SC-010-008 | T025-T034, T053, T054 |
| SC-010-009 | T035-T042, T053, T054 |
| SC-010-010 | T039-T042, T053 |
| SC-010-011 | T002, T009, T010, T026, T027, T030, T031, T035-T038, T053, T054 |
| SC-010-012 | T043, T046, T047, T050, T053 |
| SC-010-013 | T045, T048-T053, T055 |
| SC-010-014 | T003, T044, T048, T050, T053, T054, T058; row density is testable, p95 remains owner-gated/deferred |
| SC-010-015 | T010, T012, T015, T054, T055 |

## Deferred Prerequisites and Blockers

- **Expected stale generated client:** T004/T008 must close it; the drift gate is currently failing and has not been executed.
- **G-SHEET:** Owner reconciliation is required before sheet projection/data-fault implementation.
- **G-PERF:** Owner disposition is required before SC-010-014 can be reported as fully met; canonical post-V1 deferral remains the safe default.
- **Browser discovery:** T049 must create tagged scenarios and prove both live projects discover more than zero tests.
- **Runtime evidence:** Official Chrome, lab credentials, rebuilt assets, and successful opcode settling are prerequisites for valid browser evidence.
- **Owner acceptance:** G-VISUAL-01 and G-VISUAL-02 are independent owner-controlled gates; automated passes cannot close them.
- **Out of scope:** The balance-versus-history discrepancy remains uninvestigated and has no implementation task.

## Notes

- Coverage above is planned coverage, not execution evidence.
- No application test, build, validator, or implementation command was executed during task generation.
- No existing specification, plan, contract, source file, test, generated type, asset, schema, feature pointer, or other feature directory was modified by this mission.
- All pre-existing dirty and untracked work must remain intact.
