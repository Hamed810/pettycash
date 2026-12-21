# Implementation Plan: Petty Cash Administration Settings Redesign

**Branch**: `feat/014-nextcloud-admin-settings` | **Date**: 2026-12-17 | **Spec**: `specs/014-nextcloud-admin-settings/spec.md`

**Input**: Feature specification from `specs/014-nextcloud-admin-settings/spec.md`

**Note**: This plan is produced by the DOC-014-FINAL documentation alignment + PLAN-014 technical planning mission. It is a planning artifact only; no application source, contract, migration, test, build, or runtime change is authorized or performed in this mission.

## Summary

Native Nextcloud Administration Settings workspace for Petty Cash configuration: a single administration entry exposing seven internal sections (Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit) plus a configuration overview. Configuration moves into the native Nextcloud administration workspace; financial operations, review workflows, and business reporting remain in the main Pettycash application. The plan supports incremental source-package delivery (IMP-014-A through IMP-014-F), integration into the live repository, targeted verification, and preservation of the approved Revision 5 visual design baseline (`docs/UI/014-nextcloud-admin-settings/`). Thirteen architecture decisions (D-014-01 through D-014-13), eight user stories (US1–US8), and ten technical gaps (GAP-01 through GAP-10) govern the design.

## Technical Context

**Language/Version**: PHP 8.2+ (backend), TypeScript 5 + Vue 3 (frontend), Nextcloud 34

**Primary Dependencies**: Nextcloud OCP (`ocp`/`server`), `@nextcloud/vue` 9.x, pinia, vue-router, Nextcloud IDBConnection (DBAL)

**Storage**: MySQL / MariaDB / PostgreSQL / SQLite via Nextcloud IDBConnection; existing `pc_*`/`pettycash_*` schema; no new migrations authorized

**Testing**: PHPUnit (backend unit/integration), Vitest + Playwright (frontend unit/E2E)

**Target Platform**: Nextcloud 34 web application, custom app `pettycash` mounted at `/apps/pettycash/`

**Project Type**: Nextcloud app (PHP OCS API backend + Vue 3 TypeScript frontend)

**Performance Goals**: V1 scale <100 active users, <10,000 expense transactions per year; no speculative distributed systems

**Constraints**:
- No custom authentication/authorization system; Nextcloud remains authoritative
- No Vuetify; approved UI library is `@nextcloud/vue` 9.x
- No database schema or migration changes authorized
- No canonical OCS API contract changes authorized; additive feature-local contract proposals only
- No generated API type changes authorized
- No application source changes authorized in this planning mission
- Existing route names/paths preserved; authorization-aware destination handling added
- Currency-level default IRR protection distinct from individual rial account rules

**Scale/Scope**: <100 active users, <10,000 expense transactions per year; seven administration sections; configuration-only overview

### NEEDS CLARIFICATION (to be resolved in Phase 0 research)

1. **Native settings registration mechanism**: The supported Nextcloud 34 API for registering a settings entry within Nextcloud Administration Settings (section registration, settings entry implementation, host template, frontend mounting).
2. **Frontend mounting for native settings**: Whether a dedicated administration frontend entry point is required separate from the existing `/apps/pettycash/` single-page application, and how assets are generated/loaded for the native settings page.
3. **Existing identifier sufficiency for stable-identity operations**: Whether existing database identifiers (cost center ID, finance assignment ID, expense type ID, currency ID, account ID) are sufficient for stable-identity administrative targeting (D-014-10, D-014-11) without new identifiers/migrations.
4. **ConfigurationAuditService::record() entity coverage**: Whether the existing audit recording service supports cost center, finance assignment, expense type, currency, and account entity types with stable entity identity.
5. **FinanceAssignmentService future-assignment editing**: Whether the existing upsert/revocation semantics can target future assignments by stable identity without modifying the currently effective assignment (D-014-09, D-014-10).
6. **CurrencyService default IRR protection**: Whether CurrencyService can enforce currency-level default IRR protection (immutable code, zero precision, deactivation prohibited) distinct from account-level rial deactivation (D-014-12).
7. **ExpenseTypeService stable identity**: Whether ExpenseTypeService can target expense types by stable identity rather than solely by display title (D-014-11).
8. **Route compatibility for legacy administration URLs**: Whether existing `/admin/configuration` and `/admin/funding` routes remain compatible through authorization-aware destination handling (Feature 004 amendment).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|-----------|--------|----------|
| I. Specification Before Implementation | PASS | Feature 014 spec.md approved; this plan derives from it; no implementation in this mission |
| II. Preserve Contracts and Existing Behavior | PASS | Plan preserves existing routes, services, domain rules; no canonical API contract changes; no migrations |
| III. Nextcloud-Native, Boundary-Conscious Architecture | PASS | Nextcloud 34, PHP 8.2+, Vue 3, `@nextcloud/vue` 9.x; Nextcloud authoritative for auth/identity |
| IV. Domain Integrity, Security, and Auditability | PASS | Server-authoritative authorization; append-only audit via `ConfigurationAuditService::record()`; no history rewriting |
| V. Verified and Documented Delivery | PASS | Verification strategy defined in §11; no tests executed in this mission (planning only) |
| VI. Small, Independently Reviewable Task Slices | PASS | Six implementation batches (IMP-014-A through IMP-014-F), each independently verifiable |
| VII. Early Owner Approval and Explicit Stop Gates | PASS | Decisions D-014-01 through D-014-13 owner-approved; visual Revision 5 owner-approved |
| VIII. Project-Local Visual Evidence | N/A (planning only) | No visual evidence generated in this mission; preserved for implementation phase |

**Gate result**: PASS. No violations requiring justification.

## Project Structure

### Documentation (this feature)

```text
specs/014-nextcloud-admin-settings/
├── spec.md            # Approved feature specification (DOC-014-FINAL)
├── plan.md            # This file (PLAN-014 output)
├── research.md        # Phase 0 output (NEEDS CLARIFICATION resolutions)
├── data-model.md      # Phase 1 output (entities, validation, state transitions)
├── quickstart.md      # Phase 1 output (validation/run guide)
├── contracts/         # Phase 1 output (feature-local proposed API contracts)
│   ├── administration-settings.yaml   # Native settings entry contract proposal
│   ├── configuration-read.yaml        # Administrator-scoped read contract proposals
│   └── configuration-write.yaml       # Additive mutation contract proposals
└── tasks.md           # Phase 2 output (/speckit.tasks - NOT created by /speckit.plan)
```

### Source Code (repository root)

```text
appinfo/
├── info.xml              # Existing; no change authorized (app metadata preserved)
└── routes.php            # Existing; OCS routes preserved; no route changes in planning
lib/
├── Application/
│   ├── Configuration/
│   │   ├── FinanceAssignmentService.php   # Existing; reuse (D-014-09, D-014-10)
│   │   ├── ExpenseTypeService.php         # Existing; reuse (D-014-11)
│   │   ├── CurrencyService.php            # Existing; reuse (D-014-12)
│   │   └── ...existing services reused
│   ├── Account/
│   │   └── AccountService.php             # Existing; reuse (US6)
│   ├── Audit/
│   │   └── ConfigurationAuditService.php  # Existing; reuse (D-014-05)
│   └── Port/
│       ├── AdministratorCheck.php         # Existing; reuse for authorization
│       └── CurrentUser.php                # Existing; reuse
├── Controller/
│   ├── ConfigurationController.php        # Existing; OCS actions preserved
│   └── AccountController.php              # Existing; reuse
├── Infrastructure/
│   ├── Nextcloud/
│   │   └── NextcloudAdministratorCheck.php # Existing; reuse
│   └── Persistence/
│       └── Configuration/
│           └── DbRoleAssignmentRepository.php # Existing; reuse
js/  (or src/)
├── views/
│   ├── admin/
│   │   ├── ConfigurationView.vue          # Existing reference-data view
│   │   └── FundingView.vue                # Existing funding view
│   ├── settings/                          # New: native settings workspace entry
│   │   └── SettingsWorkspaceView.vue      # Seven-section shell
│   ├── cost-centers/                      # New/extended views
│   ├── finance-managers/
│   ├── expense-types/
│   ├── currencies/
│   ├── accounts/
│   ├── configuration-audit/
│   └── overview/
├── stores/
│   ├── configuration.ts                   # Existing; extend for new sections
│   ├── cost-centers.ts                    # New (proposed)
│   ├── finance-assignments.ts             # New (proposed)
│   ├── expense-types.ts                   # New (proposed)
│   ├── currencies.ts                      # New (proposed)
│   ├── accounts.ts                        # Existing; extend
│   ├── configuration-audit.ts             # New (proposed)
│   └── overview.ts                        # New (proposed)
├── services/
│   ├── configurationApi.ts                # Existing; extend
│   ├── auditApi.ts                        # Existing; extend
│   ├── accountsApi.ts                     # Existing; extend
│   └── ...new API service modules (proposed)
├── types/api.ts                           # Existing generated types; NO changes authorized
└── router/index.ts                        # Existing; no route changes in planning
tests/
├── Contract/                              # Existing contract tests; reuse patterns
├── Unit/                                  # Existing unit tests; reuse patterns
├── Integration/                           # Existing integration tests; reuse patterns
└── Frontend/                              # Existing frontend tests; reuse patterns
```

**Structure Decision**: Single Nextcloud app project (DEFAULT). Source under `lib/` (PHP backend) and `src/`/`js/` (Vue 3 frontend). Documentation under `specs/014-nextcloud-admin-settings/`. No separate frontend/backend split; the app is a single Nextcloud application. Existing directory layout preserved; new files added only within the Feature 014 surface.

## Complexity Tracking

> **Fill ONLY if Constitution Check has violations that must be justified**

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| None | N/A | N/A |

---

## Phase 0: Research (research.md)

**Objective**: Resolve all NEEDS CLARIFICATION items from Technical Context.

Research tasks:
1. Native Nextcloud 34 settings registration mechanism (section registration, settings entry, host template, frontend mounting, asset generation/loading).
2. Existing identifier sufficiency for stable-identity administrative targeting (D-014-10, D-014-11).
3. ConfigurationAuditService::record() entity coverage and stable entity identity.
4. FinanceAssignmentService future-assignment editing by stable identity (D-014-09, D-014-10).
5. CurrencyService default IRR currency-level protection (D-014-12).
6. ExpenseTypeService stable identity targeting (D-014-11).
7. Route compatibility for legacy `/admin/configuration` and `/admin/funding` URLs (Feature 004 amendment).

**Output**: `research.md` with Decision / Rationale / Alternatives considered for each item.

---

## Phase 1: Design & Contracts (data-model.md, contracts/, quickstart.md)

**Prerequisites**: `research.md` complete; all NEEDS CLARIFICATION resolved.

### 1. data-model.md — Entities

From §4.10 Key Entities of the spec:
- Petty Cash administration entry (native settings entry)
- Administration section (7 sections)
- Cost center (code, name, description, validity, manager/senior manager)
- Cost center / senior manager assignment (time-bounded, historical attribution)
- Finance manager assignment (time-bounded, upsert/revocation, stable identity, reactivate-in-place vs new-for-ended)
- Expense type (stable identity, immutable title, description, evidence requirement, active/inactive)
- Currency (immutable code, name, decimal precision, active/inactive; default IRR currency-level protected)
- Petty cash account (holder+currency, identity, status, authorized balance, ledger; one per user-and-currency)
- Configuration audit record (timestamp, actor, entity type, entity identity, operation, explanation, previous value, new value)
- Change explanation (required, non-fabricated)

Validation rules from requirements; state transitions (active/inactive/expired/future-valid/ended).

### 2. contracts/ — Feature-local proposed API contracts

Additive, scoped proposals only; no canonical OCS contract changes:
- `administration-settings.yaml` — Native settings entry registration contract proposal
- `configuration-read.yaml` — Administrator-scoped read contract proposals (directory listings, overview counts, audit read surface)
- `configuration-write.yaml` — Additive mutation contract proposals (future assignment edit by stable ID, expense type by stable ID, default IRR guard)

For each operation: Purpose, Authorization, Request parameters, Response structure, Stable entity identity, Validation, Error semantics, Filtering/sorting/pagination, Concurrency behavior, Backward compatibility, Audit requirements, Relevant FR IDs.

Existing operations reusable unchanged: configuration list/create/update, account list/activate/deactivate, funding navigation, audit recording.

Existing operations requiring additive extensions: currency mutation (change explanation, default IRR guard), finance assignment update (stable identity, future assignment), expense type update (stable identity, title immutability).

New administrator-scoped read operations: overview counts, expiry attention items, configuration audit read surface.

No database migration or permission expansion authorized. If genuinely required, identify exact reason, alternatives, and owner decision required.

### 3. quickstart.md — Validation guide

Runnable validation scenarios proving the feature works end-to-end:
- Prerequisites, setup commands, test/run commands, expected outcomes
- Links/references to contracts and data-model.md (no duplication)
- No implementation code, model/service/controller bodies, migrations, or complete test suites

**Output**: data-model.md, contracts/*.yaml, quickstart.md.

---

## Implementation Batch Strategy

Six batches supporting incremental source-package delivery:

| Batch | Requirements Covered | Dependencies | Deliverables |
|-------|---------------------|--------------|--------------|
| IMP-014-A | Native settings infrastructure and navigation (US1, FR-014-001–012, Feature 004 amendment) | research.md, data-model.md | Settings workspace entry, host template, frontend mounting, authorization-aware legacy route handling |
| IMP-014-B | Cost centers and Finance Manager assignments (US2, US3, FR-014-020–049, FR-014-073–076, D-014-09, D-014-10) | IMP-014-A | Cost center directory, finance assignment directory, stable-identity targeting |
| IMP-014-C | Expense types and currencies (US4, US5, FR-014-050–079, D-014-11, D-014-12) | IMP-014-A | Expense type directory, currency directory, default IRR protection |
| IMP-014-D | Account administration (US6, FR-014-080–096) | IMP-014-A | Holder-first directory, account cards, activation/deactivation, funding navigation |
| IMP-014-E | Configuration audit and overview (US7, US8, FR-014-100–115, D-014-13) | IMP-014-A, IMP-014-C | Audit read surface, overview counts, 30-day expiry attention window |
| IMP-014-F | Integration, localization, and final verification (all) | IMP-014-A through IMP-014-E | RTL/LTR, themes, mobile, accessibility, visual conformity with Revision 5 |

**Shared files that must not be independently overwritten**: `lib/Controller/ConfigurationController.php`, `lib/Application/Configuration/*Service.php`, `lib/Application/Audit/ConfigurationAuditService.php`, `lib/Application/Account/AccountService.php`, `appinfo/routes.php`, `src/types/api.ts`, `src/router/index.ts`, `src/stores/configuration.ts`, `src/services/configurationApi.ts`.

## Authorization Matrix Summary (C01, C03)

The matrix below separates three distinct authorization boundaries:

1. **Native Nextcloud Administration Settings access** — restricted to actual Nextcloud system administrators only (D-014-07, FR-014-012). The gate is `NextcloudAdministratorCheck` → `$groups->isAdmin($uid)` via the `AdministratorCheck` port. An internal Pettycash Administrator assignment (`Role::Administrator` row) does NOT grant it.

2. **Main-application operations** — governed by existing role-based visibility enforced server-side (`AdministratorCheck` port / `AccountService::hasRole()` / `FinanceAccess`). `Role::Administrator` resolves to Nextcloud system administrator (platform shortcut via `isAdministrator()`) OR an active internal `Role::Administrator` assignment row.

3. **Finance cross-user reads** — `FinanceAccess::hasEffectiveFinanceAssignment()` requires an active, in-window `Role::Finance` assignment row. Platform administrator status deliberately grants NOTHING here; `FinanceAccess` never consults `AdministratorCheck`.

Platform administrator status does NOT automatically grant transaction approval or settlement authority. Finance powers require a `Role::Finance` assignment row even for platform administrators (FR-007, FinanceAccess class docblock). No new permissions are granted; no existing permissions are removed; no new permission subsystem is introduced.

| Operation | Nextcloud SysAdmin | Internal Pettycash Admin | Finance Manager | Purchaser | Cost Center Manager | Senior Manager |
|-----------|-------------------|-------------------------|-----------------|-----------|-------------------|----------------|
| Native settings entry access | Yes | No (D-014-07) | No | No | No | No |
| Native settings configuration mutations | Yes | No | No | No | No | No |
| Native settings administrator-scoped account reads | Yes | No | No | No | No | No |
| Native settings account lifecycle (activate/deactivate) | Yes | No | No | No | No | No |
| Main-app personal account reads (own accounts) | Yes | Yes | Yes | Yes (own only) | Yes | Yes |
| Main-app account creation (self) | Yes | Yes | Yes | Yes (own only) | Yes | Yes |
| Main-app account creation (for another user) | Yes | Yes (assignment row) | No | No | No | No |
| Main-app account lifecycle (activate/deactivate) | Yes | Yes (assignment row) | No | No | No | No |
| Main-app account funding / recharge | Yes | Yes | Yes | No | No | No |
| Finance Manager holder directory / holder accounts / ledger reads | Yes | No | Yes (effective FINANCE assignment) | No | No | No |
| Finance Manager completed sheets reads | Yes | No | Yes (effective FINANCE assignment) | No | No | No |
| Configuration audit reads (native settings) | Yes | No | No | No | No | No |
| Configuration overview (native settings) | Yes | No | No | No | No | No |

**Multiple-role users**: A user holding both Nextcloud system administrator and an effective `FINANCE` assignment can use Finance cross-user reads (the FINANCE assignment row is the gate, not platform status). A platform administrator without an effective `FINANCE` assignment row is refused from Finance cross-user reads (FinanceAccess never consults `AdministratorCheck`). A user holding both Nextcloud system administrator and an internal `Role::Administrator` assignment row can do everything both roles allow in their respective contexts, but native settings access still requires platform admin status (D-014-07). Multiple-role users receive only the capabilities supported by their effective roles.

**Server-side authorization mechanisms reused**:
- `NextcloudAdministratorCheck` (`$groups->isAdmin($uid)`) — Nextcloud system administrator check, bound to `AdministratorCheck` port (used by `ConfigurationController::requireAdministrator()`, `CurrencyService::requireAdministrator()`)
- `AdministratorCheck` port — injected into `AccountService`, `ConfigurationController`, etc.
- `AccountService::hasRole($uid, $role)` — role resolution; `Role::Administrator` has platform-admin shortcut (`isAdministrator()`), other roles require active assignment row
- `FinanceAccess::hasEffectiveFinanceAssignment()` — requires active, in-window `Role::FINANCE` assignment row; platform status grants nothing
- `CurrentUser` port — authenticated session uid (actor never taken from request)
- `OCSController` + `#[NoAdminRequired]` — endpoint reachability; authorization decision made in service layer
- `OcsErrorMapper` — 403/409/422 error translation
- `SharedAdvisoryLock` + `lockVersion` — optimistic concurrency on mutations

**Personal account ownership**: Every personal-account read is ownership-scoped. `AccountController::index()` refuses a `$userId` naming another user; `AccountService::listMovements()` refuses an account whose `userUid !== $actorUid`. Internal Pettycash Administrator and Finance Manager roles do NOT bypass personal-account ownership checks for personal reads. Administrator-scoped account reads are a separate native-settings surface only.

Mechanisms to reuse: `NextcloudAdministratorCheck`, `AdministratorCheck` port, `CurrentUser` port, `FinanceAccess`, existing role/scope checks in services, server-authoritative enforcement (FR-014-200).

## Legacy Navigation and Native Access Strategy (C04)

**Router remains unchanged**: `src/router/index.ts` and `appinfo/routes.php` are preserved exactly. No router source, route registration, or application navigation component is modified during this planning mission. No router modification is necessary because legacy routes remain and native settings is a separate Nextcloud host context outside the Vue router.

**Direct-URL navigation strategy**:

| Scenario | Legacy URL behavior | Native settings behavior |
|----------|-------------------|-------------------------|
| Nextcloud system administrator visits `/admin/configuration` | Reaches existing Vue `admin-configuration` route → `ConfigurationView.vue` (main app). Server-authorized via `ConfigurationController::requireAdministrator()` (`AdministratorCheck` / `$groups->isAdmin()`). | Can also open native Administration Settings entry → all seven sections. Native access gated to Nextcloud sysadmin status (D-014-07). |
| Nextcloud system administrator visits `/admin/funding` | Reaches existing Vue `admin-funding` route → `FundingView.vue` (main app). Server-authorized. | Native settings entry may link to funding (D-014-04); funding remains in main app. |
| Internal Pettycash Administrator (no platform admin status) visits `/admin/configuration` | Reaches `ConfigurationView.vue`. Authorized if holds `Role::Administrator` assignment row (`AdministratorCheck` shortcut covers platform admins; assignment rows covered by `hasRole()`). **Cannot** access native Administration Settings entry (D-014-07). | Entry not visible; direct access refused server-side. |
| Internal Pettycash Administrator visits `/admin/funding` | Reaches `FundingView.vue`. Funding permissions unchanged (Administrator or Finance via `AccountService::charge()`). | Funding remains in main app; native settings may only link to it. |
| User without relevant permissions visits legacy admin URL | 403 from controller service-layer authorization; client hides link but server is the authority. | Native settings entry not visible; direct access refused. |
| Direct access to native settings API operations | N/A (separate Nextcloud host context) | Server-authorized via controller checks (`AdministratorCheck`, `NextcloudAdministratorCheck`). Client-side visibility alone is not sufficient. |

**Preservation**: All existing route names, paths, and direct-URL behavior are preserved (FR-005). Bookmarks to legacy administration URLs remain functional. No redirect-loop is introduced: legacy URLs and native settings serve separate contexts; no automatic redirect between them.

**Native settings integration (confirmed mechanism)**:
- Settings registration class: `lib/Controller/Settings/PettyCashSettingsController.php` (proposed)
- Section implementation: seven-section shell within Nextcloud settings host container
- Host template: Nextcloud-provided Administration Settings page host container
- Supported Nextcloud interfaces: Nextcloud 34 native Administration Settings section registration (`appinfo/info.xml` `<settings>` declaration)
- Frontend entry point: `src/admin-main.ts` (proposed; mounts Vue app in Nextcloud settings host container)
- Asset loading: Vite build via `vite.config.ts` (proposed second entry/build target)
- Localization initialization: `src/l10n.ts` (existing; extended with administration section keys)
- Theme compatibility: Nextcloud host provides light/dark theme and RTL/LTR direction; `@nextcloud/vue` 9.x respects host theme

No separate application shell is introduced; the existing `/apps/pettycash/` SPA is preserved as the main application entry (D-014-01).

## Proposed API Contract Changes

Feature-local proposals only (no canonical OCS changes):
1. **Configuration write extension**: currency mutation accepts non-empty change explanation; default IRR guard (immutable code, zero precision, no deactivation).
2. **Finance assignment update extension**: stable-identity targeting; future-assignment edit without affecting effective assignment; no duplicate creation.
3. **Expense type update extension**: stable-identity targeting; title immutability; reactivation refusal on title collision.
4. **New administrator-scoped reads**: overview counts, expiry attention items, configuration audit read surface.

Existing operations reusable unchanged: configuration list/create/update, account list/activate/deactivate, funding navigation, audit recording.

## Data Model and Migration Assessment

No database schema changes authorized. Existing entities reuse existing tables/columns. Stable identities use existing primary keys. No migrations required for this planning scope. If a schema change is later deemed genuinely required, the exact reason, alternatives, and owner decision must be identified; no assumption of approval.

## Atomic Configuration Audit Strategy (C01)

**Confirmed**: The atomic configuration audit mechanism already exists and is used by `CurrencyService::create()` and `update()`.

- `ConfigurationAuditService::record()` runs the mutation **and** the audit append inside a single `TransactionManager::transactional()` call (mutation first, then audit append). If audit recording throws, the transaction rolls back and the configuration change is not committed unrecorded (FR-014-071, SC-014-022, D-014-08).
- `NextcloudTransactionManager` implements `beginTransaction()`, `commit()`, `rollback()`, and exception propagation over `OCP\IDBConnection`.
- Real-database verification already asserted via `tests/Integration/Persistence/roundtrip-runner.php` with `FailingAuditWriter` and a real `NextcloudTransactionManager`.

**Strategy**: Reuse the existing atomic mechanism. Currency mutations pass the validated non-empty change explanation into `ConfigurationAuditService::record()` via the `$changeReason` parameter. Rollback on audit failure is preserved by the existing transactional wrapper. No audit-first compensation strategy is introduced as a substitute for atomicity. Real-database verification remains an IMP-014-C acceptance gate (not yet executed).

**Not a blocker**: The previously assumed missing-atomicity architecture blocker is removed — the mechanism exists and is already in production use.

## Entity-Specific Concurrency Matrix (C02)

**Confirmed from source inspection**:

| Entity | Stable identifier | Persisted lock_version | Concurrency control | Conflict behavior | Additive contract extension | Migration required |
|--------|------------------|----------------------|---------------------|-------------------|---------------------------|-------------------|
| Cost center | `publicId` / `id` | Yes (`pettycash_cost_centers.lock_version`) | Optimistic: `lock_version` in WHERE clause + `expectedVersion` param | 409 `ConfigurationConflict::staleVersion` on mismatch | Yes (stable-ID update, change explanation) | No |
| Expense type | `publicId` / `id` | Yes (`pettycash_expense_types.lock_version`) | Optimistic: `lock_version` in WHERE clause | 409 on stale `lock_version` | Yes (stable-ID targeting, title immutability) | No |
| Currency | `code` (identity) | Yes (`pettycash_currencies.lock_version`) | Optimistic: `lock_version` in WHERE clause + `expectedVersion` param | 409 `ConfigurationConflict::staleVersion` on mismatch | Yes (change explanation, default IRR guard) | No |
| Petty cash account | `publicId` / `id` | Yes (`pettycash_accounts.lock_version`) | `SharedAdvisoryLock` + `lockVersion`/`expectedVersion` | 409 `StaleAccountVersion` on mismatch | Yes (change explanation) | No |
| Role assignment / finance assignment | `publicId` / `id` | **No** (`pettycash_role_assignments` has no `lock_version` column) | None via version; guarded by unique `public_id` and assignment rules | Not version-based | Yes (stable-ID targeting for future-assignment edits) | No |

**Important**: Domain objects (`CostCenter`, `ExpenseType`, `Currency`, `RoleAssignment`, `Account`) all declare `public int $lockVersion = 0`, but `DbRoleAssignmentRepository` explicitly documents that `pettycash_role_assignments` has no `lock_version` column — every role-assignment write that touched it failed with "Unknown column 'lock_version'". Do not prescribe persisted `lock_version` for role assignments or finance assignments.

**Finance assignment concurrency strategy (D-014-09, D-014-10)**: Existing `FinanceAssignmentService` does NOT require `expectedVersion`. For stable-identity future-assignment editing, use a bounded strategy:
1. **Assignment selection**: target by existing `publicId`/stable ID (D-014-10, FR-014-073).
2. **Validity overlap protection**: re-read the target row inside the mutation; reject edits that would create an overlap with the currently effective assignment for the same user (D-014-10, FR-014-074).
3. **Duplicate-effective-assignment prevention**: before committing a reactivation/reappointment, verify no other active/in-window assignment exists for the same user (D-014-09, FR-014-075).
4. **No schema change**: do not add `lock_version` to `pettycash_role_assignments`; rely on unique public ID and application-level overlap checks.

**Versioned entity verification** (IMP-014-B/C acceptance gates, not yet executed):
- Stale `expectedVersion` rejection → 409
- Concurrent writes → last writer wins via `lock_version` WHERE clause; affected-row check detects stale
- Repository affected-row handling → verify `executeStatement()` affected count
- Correct version returned after successful update → repository publishes `lockVersion = existing->lockVersion + 1` back onto aggregate
- No successful audit event for rejected mutation → atomic wrapper rolls back both mutation and audit append

**No schema changes authorized.**

## Implementation Batch Dependency Map

```
IMP-014-A → IMP-014-B → IMP-014-C
IMP-014-A → IMP-014-D → IMP-014-E
IMP-014-A → IMP-014-E
IMP-014-A through IMP-014-E → IMP-014-F
```

IMP-014-A is the foundation (native settings infrastructure, authorization, navigation). All other batches depend on it. IMP-014-F is final integration/verification.

## GAP-01 through GAP-10 Resolution Strategy

| GAP | Classification | Resolution Strategy |
|-----|---------------|---------------------|
| GAP-01 | New requirement | Cost center full lifecycle directory in IMP-014-B |
| GAP-02 | Existing requirement defect | Dedicated bug-assessment dependency; not closed through planning; relationship to Feature 014 recorded |
| GAP-03 | Contract gap — documentation resolved | Stable-identity expense type operations documented in D-014-11; API/schema unchanged; implementation in IMP-014-C |
| GAP-04 | New requirement | Inactive currency administration in IMP-014-C |
| GAP-05 | New requirement | Administrator-scoped holder directory in IMP-014-D |
| GAP-06 | New requirement | Configuration audit read surface in IMP-014-E |
| GAP-07 | Cross-feature conflict — documentation resolved | Feature 004 amendment applied; navigation implementation pending in IMP-014-A |
| GAP-08 | Product clarification — resolved | D-014-07; native settings access restricted to Nextcloud sysadmins |
| GAP-09 | Contract gap — resolved directionally | D-014-08; currency change explanation; future contract amendment approved in principle |
| GAP-10 | New requirement — documentation resolved | D-014-13; fixed 30-day expiry window; overview counts in IMP-014-E |

## Prototype Discrepancy Handling

Documented discrepancies between the Revision 5 prototype and canonical requirements (production behavior follows canonical requirements):
- Finance assignment reappointment/reactivation semantics (inactive-but-valid updated in place; ended creates new) — now canonical via D-014-09.
- Future-dated assignment editing may insert another row under current user-keyed upsert — addressed by D-014-10 stable-identity requirements (future contract extension as planning dependency).
- Expense type `updateByTitle()` / stable addressing — addressed by D-014-11 (documentation-resolved; API/schema unchanged).
- Default IRR availability guard — addressed by D-014-12 currency-level protection.
- 30-day expiry threshold as proposed design value — now approved product rule via D-014-13.
- None claimed as corrected without artifact change; prototype HTML/CSS/JS/screenshots untouched.

## Verification Strategy

Targeted verification per batch (no tests executed in this planning mission):
- Positive and negative authorization cases
- Assignment lifecycle and stable identity
- Historical attribution
- Expense type title reuse and reactivation
- Currency explanation validation and atomic audit failure handling
- Default IRR protection; individual rial account lifecycle
- Account ownership isolation; funding/settlement compatibility
- Pagination and authoritative totals
- Audit filtering and missing historical values
- Concurrent configuration updates
- Native settings navigation
- Persian RTL and English LTR; light/dark themes; mobile layouts
- Visual conformity with approved Revision 5

Repository-prescribed wrappers: `scripts/dev/phpunit`, Vitest, Playwright (chrome channel). No runtime mutations.

## Parallel Development and Synchronization Requirements

**Correction**: The absence of database schema changes does NOT eliminate shared runtime or test-data risks. Planning-only risk is distinct from future implementation and integration risk.

| Risk area | Description | Mitigation |
|-----------|-------------|------------|
| Shared runtime database | All implementation batches share the same Nextcloud lab database (`pettycash-lab-db-1`). Concurrent batch work could interfere via shared tables, fixtures, and seed data. | Sequence batch execution; use isolated test fixtures per batch; coordinate before implementation |
| Test fixture isolation | Existing test fixtures (DevSeedSheetsCommand, ResetCommand, SeedCommand, ResetSeedCommand in `appinfo/info.xml`) mutate shared data. Batch-specific test data must not leak between batches. | Fixture isolation per batch; cleanup after each batch; no cross-batch fixture dependencies |
| Shared frontend build output | The Vite build (`vite.config.ts`) produces shared asset output. Multiple batches adding entry points or assets could conflict in the build pipeline. | Coordinate Vite entry point registration; namespace new assets by batch; verify build integrity after each batch |
| Canonical API contract synchronization | `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` is shared across all features. Additive Feature 014 contract proposals must not conflict with other features' contract changes. | Feature-local contract proposals under `specs/014-nextcloud-admin-settings/contracts/`; no canonical contract changes; compare against other feature contracts before implementation |
| Generated type synchronization | `src/types/api.ts` and `src/generated/api.ts` are shared. No generated type changes are authorized in planning, but implementation may require type additions. | Coordinate type additions across batches; no manual edits to generated types during planning |
| Shared service conflicts | `lib/Controller/ConfigurationController.php`, `lib/Application/Configuration/*Service.php`, `lib/Application/Audit/ConfigurationAuditService.php`, `lib/Application/Account/AccountService.php` are shared across batches IMP-014-B through IMP-014-E. | Shared files must not be independently overwritten by multiple batches; bounded patches only; coordinate merge order |
| Runtime deployment coordination | No deployment occurs in this mission. Future deployment must synchronize opcode and route cache. | `scripts/dev/opcode-settle` after lib/appinfo PHP edits; `scripts/dev/route-settle` + `scripts/dev/route-cache-clear` after routes.php changes |
| Source-package baseline verification | Implementation source packages must target an identified source baseline (see Source Baseline Identification). | Verify baseline commit before each batch; confirm no unrelated uncommitted changes interfere |

**Files shared across implementation batches**:
- `lib/Controller/ConfigurationController.php` — IMP-014-B, IMP-014-C
- `lib/Application/Configuration/FinanceAssignmentService.php` — IMP-014-B
- `lib/Application/Configuration/ExpenseTypeService.php` — IMP-014-C
- `lib/Application/Configuration/CurrencyService.php` — IMP-014-C
- `lib/Application/Audit/ConfigurationAuditService.php` — IMP-014-E
- `lib/Application/Account/AccountService.php` — IMP-014-D
- `appinfo/routes.php` — all batches (read-only; no changes)
- `src/router/index.ts` — all batches (read-only; no changes)
- `src/stores/configuration.ts` — IMP-014-B, IMP-014-C
- `src/services/configurationApi.ts` — IMP-014-B, IMP-014-C
- `src/types/api.ts` — all batches (read-only; no changes)

**Non-destructive integration prerequisite**: Before any batch implementation, verify the source baseline commit (1a6da9abfba033ad7f476c3adda8d373ed60bda0), confirm only the four DOC-014-FINAL spec amendments are uncommitted, and ensure no unrelated uncommitted changes exist that could be overwritten by bounded patches.

## Source Baseline Identification (C05)

**Command results**:

| Command | Result |
|---------|--------|
| `pwd` | `/home/ubuntu/projects/pettycash-admin` |
| `git branch --show-current` | `feat/014-nextcloud-admin-settings` |
| `git rev-parse HEAD` | `1a6da9abfba033ad7f476c3adda8d373ed60bda0` |
| `git status --short` | 4 modified spec files + 7 untracked planning artifacts |

**Baseline commit**: `1a6da9abfba033ad7f476c3adda8d373ed60bda0` (confirmed actual HEAD; PLAN-014-R1 report stated this correctly).

**Committed repository baseline**: The repository is at commit `1a6da9abfba033ad7f476c3adda8d373ed60bda0` on branch `feat/014-nextcloud-admin-settings`. All committed source, configuration, and test files form the implementation target baseline.

**Uncommitted approved specification amendments (DOC-014-FINAL, preserved)**:
- `specs/001-pettycash-v1-core/spec.md` — FR-013 default IRR currency-level protection (D-014-12)
- `specs/004-in-app-navigation/spec.md` — Feature 004 navigation amendment (FR-001–FR-007, GAP-07 relationship)
- `specs/014-nextcloud-admin-settings/spec.md` — D-014-09 through D-014-13, decisions register, GAP updates, entities, success criteria
- `specs/014-nextcloud-admin-settings/checklists/requirements.md` — checklist updated for 13 decisions, new FRs, new SCs

**Untracked planning artifacts (PLAN-014-R1 / PLAN-014-R2 — seven total)**:
- `specs/014-nextcloud-admin-settings/plan.md`
- `specs/014-nextcloud-admin-settings/research.md`
- `specs/014-nextcloud-admin-settings/data-model.md`
- `specs/014-nextcloud-admin-settings/quickstart.md`
- `specs/014-nextcloud-admin-settings/contracts/administration-settings.yaml`
- `specs/014-nextcloud-admin-settings/contracts/configuration-read.yaml`
- `specs/014-nextcloud-admin-settings/contracts/configuration-write.yaml`

(PLAN-014-R1 reported "five untracked artifacts" in one passage but listed seven elsewhere; the correct count is seven.)

**Implementation source-package targeting**: Implementation source packages must target baseline commit `1a6da9abfba033ad7f476c3adda8d373ed60bda0` plus the four uncommitted DOC-014-FINAL spec amendments. No source files are committed, staged, stashed, reset, or cleaned in this mission. The primary worktree is not accessed, modified, merged, or rebased.

## Outstanding Owner Decisions / Technical Blockers

None blocking this planning mission. Future owner decisions may be required for:
- Any database schema change or authorization expansion genuinely required during implementation
- Canonical OCS API contract changes (currently outside scope; future currency contract amendment approved in principle only)

---

## Completed Planning Artifacts

- `specs/014-nextcloud-admin-settings/plan.md` (this file)
- To be generated: `research.md`, `data-model.md`, `contracts/*.yaml`, `quickstart.md`

**Stop condition**: Stop after Phase 1 design artifacts are generated. Do not proceed to `/speckit.tasks`, `/speckit.analyze`, implementation, or Git commit.
