# Tasks: Petty Cash Administration Settings (Feature 014)

**Input**: Design documents from `/specs/014-nextcloud-admin-settings/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md, data-model.md, contracts/, quickstart.md

**Tests**: Test tasks are included per spec section 3 (User Scenarios & Testing, mandatory) and per batch descriptions in TASKS-014 which explicitly request targeted tests for each batch. Tests MUST be written and FAIL before implementation per the template rules.

**Organization**: Tasks are grouped by user story to enable independent implementation and testing of each story. Tasks map to implementation batches IMP-014-A through IMP-014-F as noted in descriptions.

**Source baseline**: `1a6da9abfba033ad7f476c3adda8d373ed60bda0` (confirmed HEAD on `feat/014-nextcloud-admin-settings`)

**Constraints**: No application source changes during task generation. No database migrations. No canonical OCS API contract changes. No generated type changes. No git writes. Primary worktree unchanged.

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Project initialization and basic structure confirmation for Feature 014.

- [ ] T001 Verify source baseline commit `1a6da9abfba033ad7f476c3adda8d373ed60bda0` and working-tree state per plan.md §C07 (`pwd`, `git branch --show-current`, `git rev-parse HEAD`, `git status --short`)
- [ ] T002 Confirm all seven planning artifacts exist and are current: plan.md, research.md, data-model.md, quickstart.md, contracts/administration-settings.yaml, contracts/configuration-read.yaml, contracts/configuration-write.yaml
- [ ] T003 Review constitution constraints (AGENTS.md, .specify/memory/constitution.md) for Feature 014 compliance: no custom auth, Nextcloud authoritative, `@nextcloud/vue` 9.x only, no Vuetify, no schema migrations
- [ ] T004 [P] Confirm existing service references are intact: lib/Controller/ConfigurationController.php, lib/Application/Configuration/FinanceAssignmentService.php, lib/Application/Configuration/ExpenseTypeService.php, lib/Application/Configuration/CurrencyService.php, lib/Application/Account/AccountService.php, lib/Application/Audit/ConfigurationAuditService.php
- [ ] T005 [P] Confirm existing frontend references are intact: src/views/admin/ConfigurationView.vue, src/views/admin/FundingView.vue, src/router/index.ts, src/stores/configuration.ts, src/services/configurationApi.ts, vite.config.ts, src/l10n.ts

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Core infrastructure that MUST be complete before ANY user story can be implemented.

**⚠️ CRITICAL**: No user story work can begin until this phase is complete.

- [ ] T006 [P] Confirm `NextcloudAdministratorCheck` (lib/Infrastructure/Nextcloud/NextcloudAdministratorCheck.php) implements `$groups->isAdmin($uid)` for native settings authorization gate (D-014-07, FR-014-012)
- [ ] T007 [P] Confirm `FinanceAccess::hasEffectiveFinanceAssignment()` requires active in-window `Role::FINANCE` assignment row and never consults `AdministratorCheck` (lib/Application/Finance/FinanceAccess.php) — platform sysadmin alone grants nothing
- [ ] T008 [P] Confirm `ConfigurationAuditService::record()` wraps mutation + audit append in `TransactionManager::transactional()` for atomicity (lib/Application/Audit/ConfigurationAuditService.php, lib/Application/Port/TransactionManager.php) — C01 confirmed
- [ ] T009 Confirm `SharedAdvisoryLock` (lib/Application/ResetSeed/SharedAdvisoryLock.php) exists for account-level optimistic concurrency; role-assignment table (`pettycash_role_assignments`) has no `lock_version` column — C02 confirmed
- [ ] T010 Confirm existing route names/paths preserved: appinfo/routes.php (`admin-configuration`, `admin-funding`, OCS routes) and src/router/index.ts (`admin-configuration`, `admin-funding`, `finance-holders`, etc.) — C03 confirmed, router unchanged
- [ ] T011 Confirm design artifacts reference exact proposed paths: settings class `lib/Controller/Settings/PettyCashSettingsController.php`, frontend entry `src/admin-main.ts`, Vite entry in `vite.config.ts` — research.md Item 1/2

**Checkpoint**: Foundation ready — user story implementation can now begin in parallel

---

## Phase 3: User Story 1 - Native Nextcloud Administration Workspace (Priority: P1) 🎯 MVP

**Goal**: Authorized Nextcloud administrator opens Petty Cash administration entry in Nextcloud Administration Settings and works across seven internal sections (Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit) using native host appearance, clear internal navigation, keyboard access, responsive layouts, loading/empty/error/forbidden states, and unsaved-change protection.

**Independent Test**: Open the Petty Cash administration entry as an authorized Nextcloud administrator; confirm all seven sections reachable via internal navigation, native light/dark theme compatibility, RTL/LTR rendering, keyboard operability with visible focus, correct loading/empty/error/forbidden states at desktop and mobile widths; unauthorized users forbidden; internal Pettycash Administrator without Nextcloud sysadmin status forbidden from native entry but retains main-app capabilities.

**Batch mapping**: IMP-014-A (Native settings infrastructure)

### Tests for User Story 1 (OPTIONAL — spec section 3 mandatory; batch descriptions request tests)

- [ ] T012 [P] [US1] Contract test for native settings entry registration in tests/Contract/Controller/PettyCashSettingsControllerTest.php — verify entry present and seven sections listed (SC-014-001)
- [ ] T013 [P] [US1] Frontend unit test for SettingsWorkspaceView in tests/Frontend/Component/SettingsWorkspaceView.spec.ts — verify seven-section shell renders with internal navigation (SC-014-002)
- [ ] T014 [P] [US1] Authorization test: native settings entry forbidden for internal Pettycash Administrator without Nextcloud sysadmin status (tests/Unit/Application/Configuration/NativeSettingsAuthorizationTest.php) (SC-014-001)
- [ ] T015 [P] [US1] Frontend test: loading/empty/error/forbidden states presented (tests/Frontend/Component/LoadingErrorForbiddenStates.spec.ts)

### Implementation for User Story 1

- [ ] T016 [P] [US1] Declare Native settings section registration in appinfo/info.xml (`<settings>` declaration as a direct child of `<info>` per Nextcloud app schema; NOT under `<dependencies>`) per research.md Item 1
- [ ] T017 [P] [US1] Create settings registration class `lib/Controller/Settings/PettyCashSettingsController.php` exposing seven sections per research.md Item 1 (no canonical OCS contract change)
- [ ] T018 [P] [US1] Create dedicated frontend entry point `src/admin-main.ts` mounting seven-section workspace within Nextcloud settings host container per research.md Item 2
- [ ] T019 [US1] Add Vite second entry/build target for `src/admin-main.ts` in vite.config.ts per research.md Item 2
- [ ] T020 [P] [US1] Create SettingsWorkspaceView.vue seven-section shell under `src/views/settings/` per plan.md project structure (FR-014-001, FR-014-002)
- [ ] T021 [P] [US1] Implement internal navigation between seven sections in SettingsWorkspaceView.vue (FR-014-001, FR-014-002, FR-014-004)
- [ ] T022 [P] [US1] Implement platform administrator authorization gate using `NextcloudAdministratorCheck` → `AdministratorCheck` port for native settings access (D-014-07, FR-014-012)
- [ ] T023 [P] [US1] Implement native settings access refusal for internal Pettycash Administrator without Nextcloud sysadmin status — 403, no configuration data exposed (FR-014-012)
- [ ] T024 [P] [US1] Preserve legacy `/admin/configuration` route → `ConfigurationView.vue` (main app) — direct URL compatibility, no redirect loop (FR-005, FR-014-005, FR-014-006)
- [ ] T025 [P] [US1] Preserve legacy `/admin/funding` route → `FundingView.vue` (main app) — funding remains operational function (D-014-04, FR-014-205)
- [ ] T026 [P] [US1] Implement native light/dark theme compatibility via Nextcloud host theming + `@nextcloud/vue` 9.x (FR-014-003, SC-014-017)
- [ ] T027 [P] [US1] Implement Persian RTL and English LTR support via Nextcloud host direction (FR-014-009, SC-014-016)
- [ ] T028 [P] [US1] Implement responsive desktop and mobile layouts (FR-014-008, SC-014-016)
- [ ] T029 [P] [US1] Implement keyboard navigation and accessible controls with visible focus (FR-014-010)
- [ ] T030 [P] [US1] Implement loading, empty, error, and forbidden states (FR-014-007, SC-014-019)
- [ ] T031 [P] [US1] Implement unsaved-change protection on forms (FR-014-011, SC-014-018)
- [ ] T032 [US1] Verify multiple-role user (administrator + purchaser) receives server-authoritative authorization without entitlement assumptions (FR-014-200) (FR-014-201, FR-014-202, FR-014-203, FR-014-204)

**Checkpoint**: At this point, User Story 1 should be fully functional and testable independently (MVP scope)

---

## Phase 4: User Story 2 - Cost Center Administration (Priority: P1)

**Goal**: Administrator manages cost centers through a searchable, filterable, sortable, paginated directory showing active, inactive, expired, and future-valid centers with code, name, description, validity, and current managers. Centers creatable/editable with prepopulated values, manager/senior manager assigned, activated/deactivated without physical deletion. Nextcloud-compatible user selection, sensitive changes require explanations, configuration history shown. Inactive/invalid centers visible to administrators but never selectable in purchaser workflows.

**Independent Test**: Create a cost center with both required managers, edit it confirming existing values are prepopulated and not cleared, reassign managers confirming historical decisions are not altered, and confirm an inactive/expired center is visible to the administrator but not selectable by a purchaser.

**Batch mapping**: IMP-014-B (Cost centers and Finance Manager assignments)

### Tests for User Story 2

- [ ] T033 [P] [US2] Contract test for cost center create/update in tests/Contract/Controller/CostCenterControllerTest.php — verify both managers required, prepopulated values on edit
- [ ] T034 [P] [US2] Unit test for CostCenterService lifecycle in tests/Unit/Application/Configuration/CostCenterServiceLifecycleTest.php — verify activation/deactivation, manager reassignment preserves attribution
- [ ] T035 [P] [US2] Frontend test for cost center directory in tests/Frontend/Component/CostCenterDirectory.spec.ts — verify search/filter/sort/pagination, lifecycle states

### Implementation for User Story 2

- [ ] T036 [P] [US2] Create cost center directory view `src/views/cost-centers/CostCenterDirectory.vue` — searchable, filterable, sortable, paginated directory per FR-014-020
- [ ] T037 [P] [US2] Implement cost center creation with both required managers (Cost Center Manager + Senior Manager where applicable) per FR-014-023, SC-014-003; cite data-model.md CostCenter.managerUserId / seniorManagerUserId (FR-014-024, FR-014-025)
- [ ] T038 [US2] Implement cost center edit with all existing values prepopulated (code, name, description, validity, manager fields, description) — values NOT accidentally cleared per FR-014-028, SC-014-004; cite data-model.md CostCenter.code, CostCenter.name, CostCenter.description, CostCenter.validFrom, CostCenter.validTo
- [ ] T039 [P] [US2] Implement cost center manager/senior manager assignment via Nextcloud-compatible user selection per FR-014-027, D-014-02 (FR-014-096)
- [ ] T040 [P] [US2] Implement cost center activation/deactivation without physical deletion per FR-014-026; cite data-model.md CostCenter.active
- [ ] T041 [P] [US2] Implement lifecycle presentation: active, inactive, expired, future-valid per FR-014-021; cite data-model.md CostCenter.validFrom / CostCenter.validTo derived states (FR-014-032)
- [ ] T042 [P] [US2] Implement search/filter/sort/pagination per FR-014-020 — server-authoritative pagination, counts reflect complete dataset not page-limited (FR-014-113, SC-014-012)
- [ ] T043 [P] [US2] Ensure inactive/expired/future-valid centers NOT selectable in purchaser workflows per FR-014-031, SC-014-006
- [ ] T044 [P] [US2] Implement configuration history per FR-014-029 (FR-014-022, FR-014-044)
- [ ] T045 [P] [US2] Implement required change explanations for sensitive cost center changes per FR-014-030, recorded atomically via `ConfigurationAuditService::record()`
- [ ] T046 [US2] Implement historical assignment/decision attribution preservation per FR-014-033, SC-014-005 — manager reassignment does not change historical decision attribution
- [ ] T047 [P] [US2] Implement `lock_version` optimistic concurrency for cost center updates per data-model.md CostCenter.version — 409 `ConfigurationConflict::staleVersion` on mismatch (SC-014-015)
- [ ] T048 [US2] Track GAP-02 as separate bug-assessment dependency — do not mark defect verified without required bug workflow (plan.md GAP table)

**Checkpoint**: At this point, User Story 2 should be fully functional and testable independently

---

## Phase 5: User Story 3 - Finance Manager Administration (Priority: P1)

**Goal**: Administrator manages finance assignments through a searchable, paginated directory showing active, inactive, historical, expired, and future assignments with user identity, validity period, and assignment status. Assignments creatable, modifiable, revocable, reappointable with required change explanations, reusing existing assignment lifecycle (upsert/revocation; historical ended assignments preserved). Shared Finance review queue preserved. No cost-center-specific, currency-specific, or purchaser-specific Finance Managers, approval limits, custom roles, or custom permission definitions introduced.

**Independent Test**: Create a finance assignment, revoke it, and reappoint it; confirm historical ended assignments remain and the shared Finance review queue is unchanged.

**Batch mapping**: IMP-014-B (Cost centers and Finance Manager assignments)

### Tests for User Story 3

- [ ] T049 [P] [US3] Contract test for finance assignment create/update/revoke in tests/Contract/Controller/FinanceAssignmentControllerTest.php — verify stable identity targeting, future assignment edit
- [ ] T050 [P] [US3] Unit test for FinanceAssignmentService lifecycle in tests/Unit/Application/Configuration/FinanceAssignmentServiceLifecycleTest.php — verify reactivate-in-place vs new-for-ended, no duplicate effective assignments
- [ ] T051 [P] [US3] Frontend test for finance assignment directory in tests/Frontend/Component/FinanceAssignmentDirectory.spec.ts — verify active/inactive/expired/future presentation

### Implementation for User Story 3

- [ ] T052 [P] [US3] Create finance assignment directory view `src/views/finance-managers/FinanceAssignmentDirectory.vue` — searchable, paginated directory per FR-014-040
- [ ] T053 [P] [US3] Implement finance assignment creation per FR-014-042 — recorded with user identity, validity period, status; Nextcloud-compatible user selection per FR-014-049, D-014-02 (FR-014-041)
- [ ] T054 [P] [US3] Implement finance assignment revocation — historical ended assignment preserved and not overwritten per FR-014-042, FR-014-045 (SC-014-007)
- [ ] T055 [US3] Implement reappointment: inactive-but-valid reactivated by updating same record; ended assignment preserved historically, reappointment creates new assignment per FR-014-042, D-014-09 — cite data-model.md FinanceAssignment.validFrom / FinanceAssignment.validTo / FinanceAssignment.active
- [ ] T056 [US3] Implement future assignment editing by stable existing identity per D-014-10, FR-014-073 — targets exact assignment record, not user-keyed upsert (SC-014-023)
- [ ] T057 [US3] Implement future assignment edit protection: does not modify currently effective assignment per FR-014-074; does not create unintended duplicates per FR-014-075 (SC-014-023)
- [ ] T058 [US3] Implement future assignment permission gating: does not grant effective Finance Manager permissions before validity begins per FR-014-076; cite data-model.md FinanceAssignment.validFrom / FinanceAssignment.validTo (SC-014-023)
- [ ] T059 [US3] **Finance assignment concurrency mechanism (owner-gated)**: Establish and verify a supported concurrency mechanism across finance assignment write paths (concurrent creation, reappointment, stable-identity editing, overlapping validity windows) per TASKS-014 §3.2 — role-assignment table has NO `lock_version` column, existing FinanceAssignmentService does not require expectedVersion, stable public identity alone insufficient, shared-mode advisory locking must not be assumed to serialize concurrent writes. If a material architectural or schema decision is required, escalate as owner-gated dependency. Do not invent persisted version field or authorize migration.
- [ ] T060 [P] [US3] Implement change explanations for assignment changes per FR-014-043, recorded atomically via `ConfigurationAuditService::record()`
- [ ] T061 [P] [US3] Preserve shared Finance review queue behavior per FR-014-046
- [ ] T062 [P] [US3] Verify no cost-center-specific, currency-specific, or purchaser-specific Finance Managers per FR-014-047; no approval limits/custom roles/custom permissions per FR-014-048

**Checkpoint**: At this point, User Story 3 should be fully functional and testable independently

---

## Phase 6: User Story 6 - Petty Cash Account Administration (Priority: P1)

**Goal**: Administrator works in a holder-first account workspace. Main directory shows user identity with search, currency filter, account status filter, server-authoritative pagination, account count, available currencies, active/inactive visibility. Account details show selectable currency-specific account cards with identity, currency, status, authorized balance, authorized ledger, configuration history. Administrator can open account, activate/deactivate existing account, view permitted account information, navigate to existing authorized funding operation. Account identity, one-account-per-user-and-currency, provisioning rules, inactive default-account protections, financial posting/settlement behavior, exact monetary precision, recharge authorization, historical movements, concurrency/idempotency safeguards preserved. Account creation and funding separate operations. No direct balance editing, no deletion of financial movements, no balance calculation from filtered/paginated ledger, no balance aggregation across currencies, no weakening of personal-account ownership boundary.

**Independent Test**: Open a holder's multi-currency accounts, activate and deactivate one currency-specific account, view authorized balance and ledger, navigate to existing funding operation; confirm no direct balance editing offered and cross-owner access through personal-account surfaces blocked; confirm administrator-scoped directory permits authorized access to another holder's account.

**Batch mapping**: IMP-014-D (Account administration)

### Tests for User Story 6

- [ ] T063 [P] [US6] Contract test for holder directory in tests/Contract/Controller/AccountControllerTest.php — verify search, currency filter, status filter, pagination, account count
- [ ] T064 [P] [US6] Integration test for account lifecycle in tests/Integration/Account/AccountLifecycleTest.php — verify activation/deactivation preserves movements, no direct balance editing
- [ ] T065 [P] [US6] Frontend test for account cards in tests/Frontend/Component/AccountCard.spec.ts — verify currency-specific cards with identity, currency, status, balance, ledger

### Implementation for User Story 6

- [ ] T066 [P] [US6] Create holder-first directory view `src/views/accounts/HolderDirectory.vue` — user identity, search, currency filter, account status filter, server-authoritative pagination, account count, available currencies, active/inactive visibility per FR-014-080 (FR-014-085)
- [ ] T067 [P] [US6] Create account details view `src/views/accounts/AccountDetails.vue` — selectable currency-specific account cards with identity, currency, status, authorized balance, authorized ledger, configuration history per FR-014-081 (FR-014-082)
- [ ] T068 [P] [US6] Implement account activation/deactivation per FR-014-083/FR-014-084 — status changes without physical deletion, financial movements preserved; cite data-model.md Account.status (SC-014-009)
- [ ] T069 [P] [US6] Implement authoritative balance and ledger reads per FR-014-089 — balances NOT calculated from filtered/paginated ledger (FR-014-093), NOT aggregated across currencies (FR-014-094); cite data-model.md Account.authorizedBalance / Account.authorizedLedger
- [ ] T070 [P] [US6] Implement navigation to existing authorized funding operation in main application per FR-014-086, D-014-04, FR-014-205 (SC-014-011) (FR-014-087, FR-014-090)
- [ ] T071 [P] [US6] Enforce personal-account ownership boundary — `AccountController::index()` refuses `$userId` naming another user; `AccountService::listMovements()` refuses `userUid !== $actorUid` per FR-014-095, SC-014-010; cite data-model.md Account.holderUserId
- [ ] T072 [P] [US6] Permit administrator-scoped directory access to another holder's account without weakening ownership boundary per FR-014-095, SC-014-010
- [ ] T073 [P] [US6] Implement one-account-per-user-and-currency per FR-014-088
- [ ] T074 [P] [US6] Preserve inactive default-account protections per FR-014-088
- [ ] T075 [P] [US6] Preserve financial posting/settlement behavior, exact monetary precision, recharge authorization per FR-014-089 (SC-014-011)
- [ ] T076 [P] [US6] Implement concurrency/idempotency safeguards per FR-014-089 — cite data-model.md Account.version (`lockVersion`)
- [ ] T077 [P] [US6] Confirm no direct balance editing (FR-014-091), no financial movement deletion (FR-014-092)

**Checkpoint**: At this point, User Story 6 should be fully functional and testable independently

---

## Phase 7: User Story 4 - Expense Type Administration (Priority: P2)

**Goal**: Administrator manages expense types through a searchable, filterable directory showing active and inactive types with title, description, and evidence requirement. Types creatable and supported-edited, activated/deactivated, with authorized configuration history and required change explanations. Historical transaction information preserved; receipt validation and correction/resubmission rules unchanged. No expense type identifier changes or renaming semantics without separate approval. Inactive expense types unavailable for new purchaser selections.

**Independent Test**: Create and deactivate an expense type; confirm it remains visible to administrators but unavailable to purchasers, and that historical transactions referencing it are unchanged.

**Batch mapping**: IMP-014-C (Expense types and currencies)

### Tests for User Story 4

- [ ] T078 [P] [US4] Contract test for expense type create/update in tests/Contract/Controller/ExpenseTypeControllerTest.php — verify stable identity targeting, title immutability
- [ ] T079 [P] [US4] Unit test for ExpenseTypeService in tests/Unit/Application/Configuration/ExpenseTypeServiceTest.php — verify reactivation refusal on title collision, historical associations unchanged

### Implementation for User Story 4

- [ ] T080 [P] [US4] Create expense type directory view `src/views/expense-types/ExpenseTypeDirectory.vue` — searchable, filterable directory showing active and inactive types per FR-014-050, FR-014-051, FR-014-052
- [ ] T081 [P] [US4] Implement expense type creation with title, description, evidence requirement per FR-014-053 — cite data-model.md ExpenseType.title / ExpenseType.description / ExpenseType.evidenceRequired
- [ ] T082 [US4] Implement expense type editing by stable existing identity (NOT title-based) per D-014-11, FR-014-053 — cite data-model.md ExpenseType.expenseTypeId / ExpenseType.title (FR-014-057, FR-014-058)
- [ ] T083 [US4] Implement title immutability after creation per D-014-11, FR-014-059 — cite data-model.md ExpenseType.title validation
- [ ] T084 [US4] Implement title reuse after deactivation per D-014-11, FR-014-059 — permitted reuse after earlier type with same title becomes inactive
- [ ] T085 [US4] Implement reactivation refusal when another active type holds same title per D-014-11, FR-014-059, SC-014-024 — canonical title-comparison rules
- [ ] T086 [P] [US4] Implement activation/deactivation affecting only selected record per FR-014-054 — cite data-model.md ExpenseType.active (FR-014-057, FR-014-058)
- [ ] T087 [P] [US4] Ensure inactive types visible to administrators but unavailable for purchaser selection per FR-014-060, SC-014-006
- [ ] T088 [P] [US4] Implement change explanations per FR-014-056 and configuration history per FR-014-055

**Checkpoint**: At this point, User Story 4 should be fully functional and testable independently

---

## Phase 8: User Story 5 - Currency Administration (Priority: P2)

**Goal**: Administrator manages currencies through a directory of active and inactive currencies with code, name, and decimal precision. Currencies creatable/supported-edited, activated/deactivated, with configuration history and clear explanations of restricted operations. Currency code immutable after creation. Default rial protections preserved. Decimal precision cannot change when recorded financial amounts affected. No exchange rates, currency conversion, cross-currency monetary aggregation. Change explanations not fabricated.

**Independent Test**: Attempt to change decimal precision on a currency with recorded amounts; confirm blocked. Confirm currency code cannot be changed after creation. Confirm default rial protections hold.

**Batch mapping**: IMP-014-C (Expense types and currencies)

### Tests for User Story 5

- [ ] T089 [P] [US5] Contract test for currency create/update in tests/Contract/Controller/CurrencyControllerTest.php — verify code immutability, default IRR protection, change explanation required
- [ ] T090 [P] [US5] Integration test for currency atomic audit in tests/Integration/Audit/CurrencyAtomicAuditTest.php — verify mutation + audit in same transaction, rollback on audit failure (FailingAuditWriter pattern) (SC-014-022)
- [ ] T091 [P] [US5] Frontend test for currency directory in tests/Frontend/Component/CurrencyDirectory.spec.ts — verify active/inactive currencies with code, name, precision

### Implementation for User Story 5

- [ ] T092 [P] [US5] Create currency directory view `src/views/currencies/CurrencyDirectory.vue` — directory of active and inactive currencies with code, name, decimal precision per FR-014-061, FR-014-062
- [ ] T093 [P] [US5] Implement currency creation with change explanation per FR-014-063, FR-014-071 — cite data-model.md Currency.currencyCode / Currency.minorUnit / Currency.name (FR-014-065, FR-014-066)
- [ ] T094 [US5] Implement currency code immutability after creation per D-014-12, FR-014-067, FR-014-077 — cite data-model.md Currency.currencyCode validation
- [ ] T095 [US5] Implement default IRR currency-level protection: code immutable, precision zero, deactivation prohibited — server-authoritative per D-014-12, FR-014-077, FR-014-078; cite data-model.md Currency.isDefaultIRR / Currency.minorUnit (zero for default IRR) (SC-014-025)
- [ ] T096 [US5] Implement decimal precision block when recorded financial amounts affected per FR-014-069 (SC-014-008) — cite data-model.md Currency.minorUnit validation
- [ ] T097 [P] [US5] Implement currency activation/deactivation per FR-014-064 — default IRR deactivation prohibited at currency level (distinct from account-level rial rules per D-014-12, FR-014-068) (FR-014-079)
- [ ] T098 [P] [US5] Implement mandatory validated change explanation for all currency mutations per D-014-08, FR-014-071 — non-empty, not whitespace-only, server-authoritative; recorded atomically via `ConfigurationAuditService::record()` / `TransactionManager::transactional()` / `NextcloudTransactionManager` (SC-014-021)
- [ ] T099 [P] [US5] Implement version conflict handling per data-model.md Currency.version — 409 `ConfigurationConflict::staleVersion` on mismatch (SC-014-015)
- [ ] T100 [US5] Verify no exchange rates, currency conversion, cross-currency monetary aggregation per FR-014-070; change explanations not fabricated per FR-014-072

**Checkpoint**: At this point, User Story 5 should be fully functional and testable independently

---

## Phase 9: User Story 7 - Configuration Audit (Priority: P2)

**Goal**: Administrator views a centralized, read-only Configuration Audit workspace showing timestamp, actor identity, entity type, entity identity, operation, recorded explanation, recorded previous value, recorded new value. Supports date-range, entity, actor, operation filtering, search, pagination, entity-specific configuration history. Covers cost centers, cost center/senior manager assignments, finance assignments, expense types, currencies, petty cash account creation/lifecycle changes. Distinction between configuration audit and transaction audit preserved. Missing historical information shown as honestly unavailable.

**Independent Test**: Filter the audit workspace by entity type, actor, date range, operation; confirm entity-specific history shown; confirm missing previous/new values show as unavailable rather than fabricated; confirm no transaction audit records appear.

**Batch mapping**: IMP-014-E (Configuration audit and overview)

### Tests for User Story 7

- [ ] T101 [P] [US7] Contract test for audit read surface in tests/Contract/Controller/ConfigurationAuditControllerTest.php — verify filtering, pagination, entity-specific history (SC-014-013)
- [ ] T102 [P] [US7] Unit test for audit filtering in tests/Unit/Application/Audit/ConfigurationAuditFilteringTest.php — verify date-range, entity, actor, operation filters

### Implementation for User Story 7

- [ ] T103 [P] [US7] Create configuration audit workspace view `src/views/configuration-audit/ConfigurationAuditWorkspace.vue` — read-only, shows timestamp, actor identity, entity type, entity identity, operation, explanation, previous value, new value per FR-014-100, FR-014-101
- [ ] T104 [P] [US7] Implement date-range, entity, actor, operation filtering plus search and pagination per FR-014-102 — server-authoritative pagination
- [ ] T105 [P] [US7] Implement entity-specific configuration history per FR-014-103
- [ ] T106 [P] [US7] Implement honest presentation of missing historical information — previous/new values/explanations shown only where authoritative records provide them; missing shown as unavailable, not fabricated per FR-014-107, FR-014-108, SC-014-014
- [ ] T107 [P] [US7] Preserve distinction between configuration audit and transaction audit — no competing subsystem per FR-014-105; existing audit visibility/retention preserved per FR-014-106 (FR-014-109, FR-014-110)
- [ ] T108 [P] [US7] Cover cost centers, cost center/senior manager assignments, finance assignments, expense types, currencies, petty cash account creation/lifecycle changes per FR-014-104

**Checkpoint**: At this point, User Story 7 should be fully functional and testable independently

---

## Phase 10: User Story 8 - Configuration Overview (Priority: P2)

**Goal**: Administrator views an administration overview presenting configuration information and configuration-related attention items: active cost centers, currently valid Finance Managers, active expense types, active currencies, account holders, active and inactive accounts, recent authorized configuration changes, navigation to corresponding sections. Supplementary: approaching assignment expiry, approaching cost center expiry using fixed 30-day look-ahead window. All counts use clear definitions and authoritative complete datasets. Attention items informational only; no automatic changes to roles/accounts/workflows.

**Independent Test**: Open the overview; confirm counts match authoritative complete datasets (not page-limited counts), attention items informational only, navigation to each section works.

**Batch mapping**: IMP-014-E (Configuration audit and overview)

### Tests for User Story 8

- [ ] T109 [P] [US8] Contract test for overview counts in tests/Contract/Controller/ConfigurationOverviewControllerTest.php — verify counts reflect complete datasets
- [ ] T110 [P] [US8] Frontend test for overview attention items in tests/Frontend/Component/ConfigurationOverview.spec.ts — verify 30-day window, informational only

### Implementation for User Story 8

- [ ] T111 [P] [US8] Create configuration overview view `src/views/overview/ConfigurationOverview.vue` — shows active cost centers, currently valid Finance Managers, active expense types, active currencies, account holders, active/inactive accounts, recent authorized configuration changes, navigation to sections per FR-014-111
- [ ] T112 [US8] Implement authoritative counts independent of pagination per FR-014-113, SC-014-012 — counts reflect complete datasets, not page-limited
- [ ] T113 [US8] Implement fixed 30-calendar-day look-ahead expiry attention window per D-014-13, FR-014-112 — identifies cost centers and Finance Manager assignments approaching end of validity within approved window using authoritative application date/validity semantics; records without expiry date do not generate warnings; already expired records not misrepresented (SC-014-026)
- [ ] T114 [P] [US8] Ensure attention items informational only — no automatic changes to assignments/accounts/cost centers/permissions/workflows per FR-014-114, SC-014-020; attention items may navigate to corresponding authorized administrative details
- [ ] T115 [P] [US8] Verify no configurable warning-window settings page introduced per FR-014-114; no financial analytics/business analytics per FR-014-115

**Checkpoint**: At this point, User Story 8 should be fully functional and testable independently

---

## Phase 11: Polish & Cross-Cutting Concerns

**Purpose**: Improvements that affect multiple user stories — final integration, localization, themes, accessibility, visual conformity.

**Batch mapping**: IMP-014-F (Integration, localization, final verification)

- [ ] T116 [P] Cross-section integration — verify all seven sections accessible from native settings entry, navigation between sections works (US1 + all sections)
- [ ] T117 [P] Contract compatibility verification — verify feature-local proposed contracts under `specs/014-nextcloud-admin-settings/contracts/` are compatible with canonical OCS contract `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`; distinguish authorized additive contract extensions from unauthorized breaking changes; no canonical OCS contract changes, no generated type changes, no route changes in this mission
- [ ] T118 [P] Localization completeness — verify `src/l10n.ts` extended with administration section keys; all user-facing strings localized
- [ ] T119 Persian RTL and English LTR verification — verify workspace fully usable in `fa` RTL at desktop/mobile and `en` LTR (FR-014-009, SC-014-016)
- [ ] T120 [P] Light/dark theme compatibility — verify both themes render correctly (FR-014-003, SC-014-017)
- [ ] T121 [P] Desktop and mobile verification — responsive layouts at desktop and 390px mobile width (FR-014-008)
- [ ] T122 [P] Accessibility verification — keyboard navigation with visible focus, meaning conveyed through text/indicators not color alone (FR-014-010)
- [ ] T123 Approved Revision 5 visual conformity — verify production views match `docs/UI/014-nextcloud-admin-settings/` prototype (HTML/CSS/JS/screenshots untouched); document any prototype-to-requirement discrepancies; production behavior follows canonical requirements
- [ ] T124 Final verification — run existing regression tests (ConfigurationControllerTest, CostCenterServiceTest, FinanceAssignmentServiceTest, ExpenseTypeServiceTest, CurrencyServiceTest, AccountServiceTest, ConfigAuditScopeTest, Navigation.spec.ts) for no regressions; run `scripts/dev/phpunit`, Vitest, Playwright (chrome channel) per plan.md §Verification

**Checkpoint**: All user stories complete and verified independently

---

## Phase 12: Contract Implementation (Future — Not Modified in This Mission)

**Purpose**: Authorized future implementation tasks for canonical OCS contract amendments, route registrations, generated API type synchronization, and dependent frontend service/type changes. These tasks describe required implementation but make no source changes in this mission. The prohibition against changing canonical OCS contract, generated types, and routes applied to planning missions; it does not permanently prohibit necessary, authorized implementation changes. Contract changes precede type generation; type generation precedes dependent consumers.

**Batch mapping**: These tasks span IMP-014-B (finance assignments), IMP-014-C (expense types/currencies), IMP-014-D (accounts), and IMP-014-E (audit/overview).

- [ ] T125 Contract amendment — `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`: add stable-identity finance assignment operations, expense type operations, currency change explanations, administrator-scoped reads, configuration audit reads, and overview operations; identify which operations reuse existing routes vs. need new routes (future implementation — not modified in this mission)
- [ ] T126 Route registration — `appinfo/routes.php`: register required routes for new/extended administration operations; preserve existing route names/paths; no duplicate endpoints; no unnecessary endpoints added
- [ ] T127 Generated API type synchronization — `src/generated/api.ts` and `src/types/api.ts`: regenerate/synchronize with amended OCS contract; contract changes precede type generation
- [ ] T128 Frontend service updates — `src/services/configurationApi.ts` and related service modules: update for amended contract and generated types; dependent consumers updated after type generation completes
- [ ] T129 Contract compatibility verification — verify feature-local contracts under `specs/014-nextcloud-admin-settings/contracts/` are compatible with amended canonical OCS contract; confirm no breaking changes to existing consumers

**Dependencies**: T125 → T126 → T127 → T128 (sequential due to shared file dependencies); T129 runs after T128 completes.

---

## IMP-014-A Source Manifest

**Source files for native Nextcloud administration integration (IMP-014-A)**:

Existing files to modify (bounded patches only):
- `appinfo/info.xml` — T016: additive `<settings>` section declaration as direct child of `<info>` (NOT under `<dependencies>`)
- `vite.config.ts` — T019: second entry/build target for `src/admin-main.ts`

New files to create:
- `lib/Controller/Settings/PettyCashSettingsController.php` — T017: settings registration class exposing seven sections
- `src/admin-main.ts` — T018: dedicated frontend entry point mounting workspace in Nextcloud settings host container
- `src/views/settings/SettingsWorkspaceView.vue` — T020: seven-section shell (Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit)
- `tests/Contract/Controller/PettyCashSettingsControllerTest.php` — T012
- `tests/Frontend/Component/SettingsWorkspaceView.spec.ts` — T013
- `tests/Unit/Application/Configuration/NativeSettingsAuthorizationTest.php` — T014
- `tests/Frontend/Component/LoadingErrorForbiddenStates.spec.ts` — T015

Shared files requiring bounded patches:
- `appinfo/info.xml` (T016) — additive settings declaration only
- `vite.config.ts` (T019) — additive entry target only

Contract and generated type dependencies:
- `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` — T125 (future implementation; not modified in this mission)
- `appinfo/routes.php` — T126 (future implementation; not modified in this mission)
- `src/generated/api.ts` and `src/types/api.ts` — T127 (future implementation; not modified in this mission)
- `src/services/configurationApi.ts` — T128 (future implementation; not modified in this mission)

Required test files:
- `tests/Contract/Controller/PettyCashSettingsControllerTest.php` (T012)
- `tests/Frontend/Component/SettingsWorkspaceView.spec.ts` (T013)
- `tests/Unit/Application/Configuration/NativeSettingsAuthorizationTest.php` (T014)
- `tests/Frontend/Component/LoadingErrorForbiddenStates.spec.ts` (T015)

Acceptance criteria (IMP-014-A):
- SC-014-001: 100% authorized navigation reaches correct destination; 0 unauthorized direct navigations succeed
- SC-014-002: All seven sections render with working internal navigation; 0 broken section links
- SC-014-016: Workspace usable in Persian RTL and English LTR at desktop and mobile
- SC-014-017: Light and dark theme states render correctly
- SC-014-018: Unsaved-form-change protection triggers on specified leaving events
- SC-014-019: Loading, empty, error, forbidden states presented correctly

Integration sequence: IMP-014-A → IMP-014-B → IMP-014-C → IMP-014-D → IMP-014-E → IMP-014-F

Unimplemented sections (US2–US8) are NOT presented as operationally complete.

---

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies — can start immediately. Verifies baseline commit `1a6da9abfba033ad7f476c3adda8d373ed60bda0` and working-tree cleanliness.
- **Foundational (Phase 2)**: Depends on Setup completion — BLOCKS all user stories. Confirms authorization mechanisms, atomic audit, concurrency facts, route preservation.
- **User Stories (Phase 3–10)**: All depend on Foundational phase completion.
  - User Story 1 (US1, IMP-014-A) is the foundation — all other stories depend on the native settings entry existing.
  - User Stories 2 (US2), 3 (US3) depend on US1 (IMP-014-A → IMP-014-B).
  - User Story 6 (US6) depends on US1 (IMP-014-A → IMP-014-D).
  - User Stories 4 (US4), 5 (US5) depend on US1 (IMP-014-A → IMP-014-C).
  - User Stories 7 (US7), 8 (US8) depend on US1 and US5 (IMP-014-A → IMP-014-E, IMP-014-C → IMP-014-E).
- **Polish (Phase 11)**: Depends on all user stories complete (IMP-014-F).
- **Contract Implementation (Phase 12)**: Depends on all user stories and contracts verified (T125→T126→T127→T128 sequential due to shared file dependencies; T129 after T128). These tasks describe future implementation and are not executed in this mission.

### User Story Execution Order (by priority)

1. **US1** (P1) — Native Nextcloud Administration Workspace — MVP scope
2. **US2** (P1) — Cost Center Administration — depends on US1
3. **US3** (P1) — Finance Manager Administration — depends on US1 (includes owner-gated concurrency task T059)
4. **US6** (P1) — Petty Cash Account Administration — depends on US1
5. **US4** (P2) — Expense Type Administration — depends on US1
6. **US5** (P2) — Currency Administration — depends on US1
7. **US7** (P2) — Configuration Audit — depends on US1, US5
8. **US8** (P2) — Configuration Overview — depends on US1, US5

User stories can proceed in parallel after Foundational phase if staffed, or sequentially in priority order (P1 → P2). Each story independently testable.

### Within Each User Story

- Tests (if included) MUST be written and FAIL before implementation
- Services before views where services are prerequisites
- Core implementation before integration
- Story complete before moving to next priority

### Parallel Opportunities

- All Setup tasks (T001–T005) marked [P] can run in parallel
- All Foundational tasks (T006–T011) marked [P] can run in parallel
- Tests within each user story phase marked [P] can run in parallel
- Model/service tasks within a story marked [P] can run in parallel (different files, no dependencies)
- Contract implementation tasks (T125–T129) are NOT parallelizable — sequential dependencies: contract → routes → types → services → compatibility verification
- Once Foundational phase completes, all user stories can start in parallel (if team capacity allows)
- Polish phase tasks (T116–T124) marked [P] can run in parallel

### Parallel Example: User Story 1

```bash
# Launch all tests for User Story 1 together:
Task: "Contract test for native settings entry registration in tests/Contract/Controller/PettyCashSettingsControllerTest.php"
Task: "Frontend unit test for SettingsWorkspaceView in tests/Frontend/Component/SettingsWorkspaceView.spec.ts"
Task: "Authorization test: native settings entry forbidden for internal Pettycash Administrator without Nextcloud sysadmin status"
Task: "Frontend test: loading/empty/error/forbidden states presented"

# Launch all independent implementation tasks for User Story 1 together:
Task: "Declare Native settings section registration in appinfo/info.xml"
Task: "Create settings registration class lib/Controller/Settings/PettyCashSettingsController.php"
Task: "Create dedicated frontend entry point src/admin-main.ts"
Task: "Create SettingsWorkspaceView.vue seven-section shell under src/views/settings/"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Complete Phase 1: Setup
2. Complete Phase 2: Foundational (CRITICAL — blocks all stories)
3. Complete Phase 3: User Story 1
4. **STOP and VALIDATE**: Test User Story 1 independently
5. Deploy/demo if ready

### Incremental Delivery

1. Complete Setup + Foundational → Foundation ready
2. Add User Story 1 → Test independently → Deploy/Demo (MVP!)
3. Add User Story 2 → Test independently → Deploy/Demo
4. Add User Story 3 → Test independently → Deploy/Demo
5. Add User Story 6 → Test independently → Deploy/Demo
6. Add User Story 4 → Test independently → Deploy/Demo
7. Add User Story 5 → Test independently → Deploy/Demo
8. Add User Story 7 → Test independently → Deploy/Demo
9. Add User Story 8 → Test independently → Deploy/Demo
10. Complete Phase 11: Polish & Cross-Cutting Concerns

Each story adds value without breaking previous stories. Source packages target baseline commit `1a6da9abfba033ad7f476c3adda8d373ed60bda0` plus the four uncommitted DOC-014-FINAL spec amendments.

### Parallel Team Strategy

With multiple developers:

1. Team completes Setup + Foundational together
2. Once Foundational is done:
   - Developer A: User Story 1 (native settings infrastructure)
   - Developer B: User Story 2 (cost centers)
   - Developer C: User Story 3 (finance assignments, includes owner-gated concurrency task)
   - Developer D: User Story 6 (account administration)
3. Stories complete and integrate independently in Phase 11

---

## Data Model Citations

The following constrained fields from `data-model.md` are cited in implementing tasks:

- **CostCenter.version** — optimistic concurrency, 409 `ConfigurationConflict::staleVersion` on mismatch (T047)
- **CostCenter.code** — non-empty, unique among active (T037, T038)
- **CostCenter.name** — non-empty (T037, T038)
- **CostCenter.description** — may be empty, prepopulated on edit (T038)
- **CostCenter.validFrom / CostCenter.validTo** — validity window, derived lifecycle states (T041)
- **CostCenter.managerUserId / CostCenter.seniorManagerUserId** — Nextcloud-valid user IDs, one current each (T037, T038, T039)
- **CostCenter.active** — activation flag, deactivation not deletion (T040)
- **ExpenseType.title** — non-empty, immutable after creation (T082, T083, T084, T085)
- **ExpenseType.description / ExpenseType.evidenceRequired** — creation fields (T081)
- **ExpenseType.active** — activation flag (T086)
- **ExpenseType.expenseTypeId** — stable existing identity, not title-based (T082)
- **Currency.currencyCode** — immutable after creation, ISO 4217 (T093, T094)
- **Currency.minorUnit** — 0–4 decimal precision, zero for default IRR (T093, T095, T096)
- **Currency.name** — non-empty (T093)
- **Currency.isDefaultIRR** — derived (code == 'IRR'), default IRR protection (T095, T097)
- **FinanceAssignment.validFrom / FinanceAssignment.validTo / FinanceAssignment.active** — validity window, derived states, reactivate-in-place vs new-for-ended (T055, T056, T058)
- **FinanceAssignment.publicId** — stable existing identity, no `lock_version` column on `pettycash_role_assignments` (T056, T059)
- **Account.holderUserId** — Nextcloud-valid user ID, personal-account ownership boundary (T071, T072)
- **Account.status** — active/inactive activation flag (T068)
- **Account.authorizedBalance / Account.authorizedLedger** — authoritative balance, not calculated from filtered/paginated ledger (T069)
- **Account.version** — `lockVersion`, optimistic concurrency (T076)

All task-specific constraints are additive to or narrowing of canonical definitions and do not contradict data-model.md.

---

## Format Validation

- All 129 tasks follow the checklist format: `- [ ] [TaskID] [P?] [Story?] Description with file path`
- Task IDs sequential T001–T129 in execution order
- `[P]` marker only on parallelizable tasks (different files, no dependencies)
- `[Story]` label on all user story phase tasks ([US1] through [US8]); no story label on Setup, Foundational, Polish, or Contract Implementation tasks
- Every task description includes exact file path
- Data model citations reference exact `Entity.field` from `data-model.md`
