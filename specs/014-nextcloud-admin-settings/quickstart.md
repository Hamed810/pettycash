# Quickstart Validation Guide: Feature 014

**Feature**: 014-nextcloud-admin-settings
**Branch**: `feat/014-nextcloud-admin-settings`
**Date**: 2026-12-17
**Purpose**: Runnable validation scenarios proving the feature works end-to-end. Validation guide only — no implementation code, model/service/controller bodies, migrations, or complete test suites. References contracts and data-model.md instead of duplicating them.

**Prerequisites**:
- Pettycash repository checked out on branch `feat/014-nextcloud-admin-settings`
- Nextcloud 34 lab environment running (`pettycash-lab-nextcloud-1`, `pettycash-lab-db-1`)
- Lab URL: `http://localhost:8081`
- Node/npm, Vite, Vitest, TypeScript (`vue-tsc`), ESLint, Stylelint, Playwright installed on host
- PHP wrappers available: `scripts/dev/phpunit`, `scripts/dev/occ`, `scripts/dev/composer`
- No host PHP/Composer/PHPUnit/OCC used directly (per AGENTS.md §5.3)

**Reference artifacts**:
- Specification: `specs/014-nextcloud-admin-settings/spec.md`
- Plan: `specs/014-nextcloud-admin-settings/plan.md`
- Research: `specs/014-nextcloud-admin-settings/research.md`
- Data model: `specs/014-nextcloud-admin-settings/data-model.md`
- Contracts: `specs/014-nextcloud-admin-settings/contracts/`
- Approved visual baseline: `docs/UI/014-nextcloud-admin-settings/` (Revision 5)

---

## 1. Baseline checks (before implementation)

Run these once to confirm the starting state is consistent:

| Check | Command | Expected outcome |
|-------|---------|------------------|
| Git branch | `git branch --show-current` | `feat/014-nextcloud-admin-settings` |
| Baseline commit | `git rev-parse HEAD` | `1a6da9abfba033ad7f476c3adda8d373ed60bda0` |
| Git status | `git status --short` | 4 modified spec files (DOC-014-FINAL) + 5 untracked planning artifacts (PLAN-014-R1); no unrelated changes |
| Spec decisions present | `grep -c "D-014-1[0-3]" specs/014-nextcloud-admin-settings/spec.md` | 4 (D-014-09 through D-014-13 each appear) |
| Feature 004 amendment | `grep "FR-001" specs/004-in-app-navigation/spec.md` | FR-001 references Nextcloud Administration Settings |
| Feature 001 FR-013 | `grep "default IRR" specs/001-pettycash-v1-core/spec.md` | Default IRR currency-level protection clause present |
| Visual baseline exists | `ls docs/UI/014-nextcloud-admin-settings/` | APPROVAL.md, README.md, requirement-traceability.md, index.html, preview.html |
| Checklist passes | `grep "PASS" specs/014-nextcloud-admin-settings/checklists/requirements.md` | PASS (all items) |
| Seven sections | `grep -c "Configuration Audit" specs/014-nextcloud-admin-settings/data-model.md` | Exactly 7 sections including Overview; no "eighth section" wording |

---

## 2. Backend validation (targeted, no full suite)

Run targeted PHPUnit tests for affected services using the prescribed wrapper:

| Test area | Command | Expected outcome |
|-----------|---------|------------------|
| Configuration controller contract | `scripts/dev/phpunit tests/Contract/Controller/ConfigurationControllerTest.php` | Existing contract tests green; no regressions |
| Cost center service | `scripts/dev/phpunit tests/Unit/Application/Configuration/CostCenterServiceTest.php` | Existing tests green |
| Cost center update | `scripts/dev/phpunit tests/Unit/Application/Configuration/CostCenterServiceUpdateTest.php` | Existing tests green |
| Finance assignment service | `scripts/dev/phpunit tests/Unit/Application/Configuration/FinanceAssignmentServiceTest.php` | Existing tests green |
| Expense type service | `scripts/dev/phpunit tests/Unit/Application/Configuration/ExpenseTypeServiceTest.php` | Existing tests green |
| Currency service | `scripts/dev/phpunit tests/Unit/Application/Configuration/CurrencyServiceTest.php` | Existing tests green |
| Currency scale change | `scripts/dev/phpunit tests/Unit/Application/Configuration/CurrencyScaleChangeTest.php` | Existing tests green |
| Account service | `scripts/dev/phpunit tests/Integration/Account/AccountServiceTest.php` | Existing tests green |
| Account funding audit | `scripts/dev/phpunit tests/Integration/Account/AccountFundingAuditTest.php` | Existing tests green |
| Account open audit | `scripts/dev/phpunit tests/Integration/Account/AccountOpenAuditTest.php` | Existing tests green |
| Config audit scope | `scripts/dev/phpunit tests/Integration/Audit/ConfigAuditScopeTest.php` | Existing tests green |
| Config mutation audit | `scripts/dev/phpunit tests/Integration/Audit/ConfigurationMutationAuditTest.php` | Existing tests green |
| Retention policy | `scripts/dev/phpunit tests/Integration/Audit/RetentionPolicyTest.php` | Existing tests green |

**Note**: These are existing regression references; no new tests are implemented or executed in this planning mission. New targeted tests for Feature 014 behavior are planned for implementation batches (IMP-014-A through IMP-014-F).

---

## 3. Frontend validation (targeted, no full suite)

| Test area | Command | Expected outcome |
|-----------|---------|------------------|
| Navigation component | `npm run test -- tests/Frontend/Component/Navigation.spec.ts` | Existing navigation tests green |
| Type check | `npx vue-tsc --noEmit` | No type errors in existing code |
| Lint | `npm run lint` | No lint errors in existing code |
| Stylelint | `npm run stylelint` | No stylelint errors in existing code |

**Note**: Frontend tests are run against existing code only; no new Feature 014 frontend tests are implemented in this planning mission.

---

## 4. End-to-end validation scenarios (planned, not executed)

These scenarios define what verification should cover during implementation. They are not executed in this planning mission.

### 4.1 Native settings navigation (US1)

1. Open Nextcloud Administration Settings as an authorized Nextcloud administrator.
2. Confirm one Petty Cash administration entry is present.
3. Open the entry; confirm all seven sections reachable via internal navigation.
4. Confirm native light/dark theme compatibility, RTL/LTR rendering, keyboard operability with visible focus.
5. Confirm loading/empty/error/forbidden states at desktop and mobile widths.
6. Confirm an internal Pettycash Administrator without Nextcloud administrator status is forbidden from the entry; main-app capabilities preserved.

**Expected**: All seven sections render with working internal navigation; 0 broken section links (SC-014-002); 0 unauthorized navigations succeed (SC-014-001).

### 4.2 Cost centers (US2)

1. Create a cost center with both required managers.
2. Edit it; confirm existing values prepopulated and not cleared.
3. Reassign manager; confirm historical attribution preserved.
4. View directory; confirm active/inactive/expired/future-valid centers shown.
5. Confirm inactive center not selectable by purchaser.

**Expected**: SC-014-003 through SC-014-006.

### 4.3 Finance assignments (US3)

1. Create, revoke, and reappoint a finance assignment.
2. Confirm historical ended assignment preserved and not overwritten.
3. Reactivate inactive-but-valid assignment by updating same record.
4. Reappoint ended assignment; confirm new assignment created.
5. Edit future assignment by stable identity; confirm effective assignment not changed.
6. Confirm future assignment does not grant effective permissions before validity begins.
7. Confirm shared Finance review queue unchanged.

**Expected**: SC-014-007, SC-014-023.

### 4.4 Expense types (US4)

1. Create an expense type; confirm active.
2. Deactivate it; confirm visible to admins, unavailable to purchasers.
3. Confirm historical transactions referencing it unchanged.
4. Edit; confirm required change explanation recorded.
5. Confirm title immutable; reactivation refused when another active type holds same title.

**Expected**: SC-014-024.

### 4.5 Currencies (US5)

1. View directory; confirm active and inactive currencies shown.
2. Attempt to change decimal precision on currency with recorded amounts; confirm blocked.
3. Attempt to change currency code; confirm refused (immutable).
4. Confirm default IRR code immutable, precision zero, deactivation prohibited (server-authoritative).
5. Confirm individual rial account deactivation/reactivation still permitted (distinct from currency-level).
6. Create currency with meaningful change explanation; confirm recorded in audit.
7. Submit edit without explanation; confirm refused server-authoritatively.
8. Simulate audit recording failure; confirm mutation not finalized.

**Expected**: SC-014-008, SC-014-009, SC-014-021, SC-014-022, SC-014-025.

### 4.6 Accounts (US6)

1. View holder directory; confirm search, currency filter, status filter, pagination, account count.
2. Open account details; confirm currency-specific cards with balance and ledger.
3. Activate/deactivate an account; confirm status changes without deletion, movements preserved.
4. Navigate to funding; confirm reach existing authorized funding operation.
5. Confirm no direct balance editing; no movements deleted.
6. Confirm account ownership isolation; cross-owner access denied through personal surfaces.
7. Confirm administrator-scoped directory permits cross-holder access without weakening ownership.

**Expected**: SC-014-010, SC-014-011.

### 4.7 Configuration audit (US7)

1. View audit workspace; confirm read-only with timestamp, actor, entity, operation, explanation, previous/new values.
2. Apply date-range, entity, actor, operation filters plus search and pagination.
3. Open entity-specific history; confirm history shown.
4. Confirm missing values shown as unavailable, not fabricated.
5. Confirm no transaction audit records appear.

**Expected**: SC-014-013, SC-014-014, SC-014-015.

### 4.8 Overview (US8)

1. View overview; confirm counts match authoritative complete datasets (not page-limited).
2. Confirm attention items informational only; no automatic changes.
3. Confirm cost centers/finance assignments within 30-day window appear as expiry attention items.
4. Confirm records without expiry date do not generate warnings; expired records not misrepresented.

**Expected**: SC-014-012, SC-014-020, SC-014-026.

### 4.9 Cross-cutting

1. Confirm server-authoritative authorization (client-side checks not sole enforcement).
2. Confirm no parallel administration backend/authorization/financial subsystem.
3. Confirm no custom roles, permissions, approval limits.
4. Confirm no physical deletion of business entities.
5. Confirm funding/recharge remain in main application.
6. Confirm Persian RTL and English LTR; desktop/mobile; light/dark themes.
7. Confirm unsaved-change protection; loading/empty/error/forbidden states.

**Expected**: SC-014-016 through SC-014-019; FR-014-200–205 preserved.

### 4.10 Authorization matrix verification (positive and negative cases)

**Positive cases (access granted)**:
1. Nextcloud system administrator opens native Administration Settings → Petty Cash entry visible; all seven sections reachable.
2. Nextcloud system administrator performs configuration mutation in native settings → succeeds; audit record written.
3. Internal Pettycash Administrator (`Role::Administrator` assignment row, not platform admin) activates/deactivates an account in main app → succeeds via `setActive()`.
4. Internal Pettycash Administrator opens an account for another user in main app → succeeds via `createFor()`.
5. Finance Manager (`Role::Finance`) charges an account → succeeds via `charge()`.
6. Purchaser opens their own account → succeeds (self-service path in `createFor()`).
7. Purchaser views their own accounts and ledger → succeeds (ownership check passes).
8. Multiple-role user (Nextcloud sysadmin + Finance) funds an account → recorded as `FINANCE` actor role (`actorRoleFor()` prefers `Role::Finance`).

**Negative cases (access denied)**:
1. Internal Pettycash Administrator without platform administrator status opens native Administration Settings → 403; entry not visible (D-014-07).
2. Purchaser attempts to activate/deactivate another user's account → 403 (`setActive()` requires `Role::Administrator`).
3. Purchaser attempts to open an account for another user → 403 (`createFor()` requires `Role::Administrator` when `$userUid !== $actorUid`).
4. Platform administrator without `Role::Finance` assignment attempts finance decision → no finance power gained (FR-007).
5. User without relevant authorization accesses legacy `/admin/configuration` direct URL → 403 from controller check.
6. Purchaser views another user's ledger via `movements()` → 404/403 (ownership enforced; "not yours" and "does not exist" answered identically).

**Server-side enforcement verification**: Confirm each negative case is refused at the service/controller layer, not merely hidden client-side. Client-side link hiding is a usability aid only; server-side authorization is the authority (FR-014-200).

### 4.11 Atomic audit and concurrency verification (planned, not executed)

**Atomic currency audit (C01)**:
1. Currency `update()` with valid change explanation → mutation committed and audit record written in the same transaction.
2. Currency `update()` where audit recording fails → transaction rolls back; configuration change not committed; 0 unrecorded changes (FR-014-071, SC-014-022, D-014-08).
3. Currency `update()` where mutation throws → no audit record written; 0 history entries for changes that did not happen.
4. Real-database verification via `tests/Integration/Persistence/roundtrip-runner.php` with `FailingAuditWriter` and real `NextcloudTransactionManager` — IMP-014-C acceptance gate (not yet executed).

**Concurrency (C02)**:
1. Cost center `update()` with stale `expectedVersion` → 409 `ConfigurationConflict::staleVersion`; no update applied.
2. Currency `update()` with stale `expectedVersion` → 409 `ConfigurationConflict::staleVersion`; no update applied.
3. Account `setActive()`/`charge()` with stale `lockVersion` → 409 `StaleAccountVersion`; no state change.
4. Concurrent writes to same currency/cost center/expense type → `lock_version` WHERE clause detects stale state; affected-row check enforces; correct version returned after successful update.
5. Expense type `update()` targeting by stable `id` (not title) → only the selected record modified; title immutable; historical associations unchanged.
6. Role assignment / finance assignment → no `lock_version` column on `pettycash_role_assignments`; concurrency guarded by unique `public_id` and application-level overlap checks (D-014-09, D-014-10).

---

## 5. Visual conformity (planned, not executed)

- Compare production views against approved Revision 5 prototype in `docs/UI/014-nextcloud-admin-settings/`.
- Verify layout, interactions, localization, RTL/LTR, themes, responsiveness match the approved baseline.
- Document any prototype-to-requirement discrepancies; production behavior follows canonical requirements.
- **Do not** modify approved prototype HTML/CSS/JavaScript/screenshots.
- **Do not** claim visual approval from automated checks; owner visual gate applies.

---

## 6. Expected outcomes summary

| Criterion | Expected |
|-----------|----------|
| All 13 architecture decisions represented | D-014-01 through D-014-13 in spec §7.4 |
| All 8 user stories intact | US1–US8 in spec §3 |
| All 7 administration sections | Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit |
| All 10 technical gaps documented | GAP-01 through GAP-10 in spec §10 |
| Visual baseline registered | `docs/UI/014-nextcloud-admin-settings/` Revision 5, owner-approved |
| Visual approval ≠ implementation acceptance | Documented in APPROVAL.md scope |
| No canonical API contract changes | Existing OCS contract preserved; additive proposals only |
| No database migrations | Existing schema reused |
| No prototype modifications | Approved artifacts byte-identical |

**Stop condition**: This quickstart is a validation guide. No application tests, builds, or runtime mutations are executed in this planning mission. Implementation batches (IMP-014-A through IMP-014-F) execute these scenarios during the implementation phase.
