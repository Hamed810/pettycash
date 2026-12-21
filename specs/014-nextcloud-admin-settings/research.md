# Research: Feature 014 — Native Nextcloud Administration Settings

**Feature**: 014-nextcloud-admin-settings
**Branch**: `feat/014-nextcloud-admin-settings`
**Date**: 2026-12-17
**Purpose**: Resolve all NEEDS CLARIFICATION items from the Technical Context in `plan.md`. Each item records Decision / Rationale / Alternatives considered.

---

## Item 1 — Native Nextcloud 34 settings registration mechanism

**Question**: What is the supported Nextcloud 34 API for registering a settings entry within Nextcloud Administration Settings (section registration, settings entry implementation, host template, frontend mounting, asset generation/loading)?

**Decision**: Use Nextcloud 34's native Administration Settings section registration. The Petty Cash app declares a settings section in `appinfo/info.xml` (proposed `<settings>` block under `<dependencies>`), implements a settings entry class under `lib/Controller/Settings/` (proposed `lib/Controller/Settings/PettyCashSettingsController.php` or equivalent), mounts a dedicated Vue 3 frontend entry point (`src/admin-main.ts`, proposed) within the Nextcloud settings host container, and loads its assets through the existing Vite build (`vite.config.ts`, proposed additional entry point). The existing `/apps/pettycash/` single-page application is preserved as the main application entry; the native settings entry is a separate frontend mount point for the administration workspace.

**Rationale**:
- Nextcloud 34 provides a native Administration Settings mechanism where apps register settings sections that render their own frontend within the Nextcloud host chrome.
- The spec (D-014-01) requires the administration entry to be additive within Nextcloud Administration Settings, not a replacement of the main application.
- FR-014-006 and the Feature 004 amendment require existing route names/paths and bookmarks to remain compatible; existing routes (`page#index`, `admin-configuration`, `admin-funding`) are preserved.
- The existing Vite build (`vite.config.ts`, `src/main.ts`) mounts the main SPA at `#pettycash-app`; a native settings entry requires a separate mount target provided by the Nextcloud settings host.

**Exact proposed paths** (planning artifact; no source changes in this mission):
- Administration section registration: `appinfo/info.xml` (proposed `<settings>` declaration)
- Administration settings class: `lib/Controller/Settings/PettyCashSettingsController.php` (proposed)
- Host template: Nextcloud-provided settings host container (rendered within Administration Settings page)
- Frontend entry point: `src/admin-main.ts` (proposed; mounts seven-section workspace)
- Frontend mounting: Nextcloud settings host provides the mount container; `src/admin-main.ts` creates the Vue app and mounts it
- JavaScript and stylesheet loading: Vite build via `vite.config.ts` (proposed additional entry/build target for `src/admin-main.ts`)
- Vite build integration: `vite.config.ts` already exists; add `src/admin-main.ts` as a second entry point
- Localization initialization: `src/l10n.ts` (existing; extended with administration section keys)
- Theme compatibility: Nextcloud host provides light/dark theme and RTL/LTR direction; `@nextcloud/vue` 9.x components respect host theme

**Alternatives considered**:
1. Embed the entire main SPA into the administration settings page — Rejected (spec §1.2 excludes creating a second standalone shell or embedding the entire main app; D-014-01 requires additive, not replacement).
2. Reuse the existing `/admin/configuration` route as the native settings target — Rejected (that route is in the main app's hash-router; native settings is a separate Nextcloud host context; FR-005 preserves it but does not make it the native settings entry).
3. Create a new top-level Nextcloud app-menu entry — Rejected (spec §1.2 excludes user/group administration duplicating Nextcloud; Feature 003's app-menu entry points to the main app page and is unaffected).

**Evidence references**: `appinfo/info.xml` (app metadata, version 1.3.1, Nextcloud 34), `vite.config.ts` (`src/main.ts` entry), `src/router/index.ts` (existing routes), `src/l10n.ts` (localization contract), `.specify/memory/constitution.md` Principle III (Nextcloud 34, PHP 8.2+, Vue 3).

**Blocker**: None. The selected mechanism is Nextcloud 34 native settings section registration with a dedicated frontend entry point. No alternative remains unselected.

---

## Item 2 — Frontend mounting for native settings

**Question**: Whether a dedicated administration frontend entry point is required separate from the existing `/apps/pettycash/` single-page application, and how assets are generated/loaded for the native settings page.

**Decision**: Yes — a dedicated frontend entry point is required for the native settings mount. The existing `src/main.ts` mounts the main SPA; a new entry point (e.g., `src/admin-main.ts` or equivalent) mounts the seven-section administration workspace within the Nextcloud settings host. Vite configuration may need an additional entry point or build target for the native settings bundle, loaded by the Nextcloud settings host rather than by `createWebHashHistory` hash routing.

**Rationale**:
- Native Nextcloud Administration Settings sections are rendered within the Nextcloud host page, not as a standalone hash-routed SPA.
- The existing router (`src/router/index.ts`) uses `createWebHashHistory` and mounts at `#pettycash-app`; this is unsuitable for the native settings host context.
- FR-014-003 (native host appearance/theme compatibility), FR-014-008 (responsive layouts), FR-014-009 (RTL/LTR), FR-014-010 (keyboard access) all require the native settings frontend to integrate with Nextcloud host theming and direction.

**Alternatives considered**:
1. Reuse `src/main.ts` and hash routing for native settings — Rejected (hash routing and `#pettycash-app` mount are main-app-specific; native settings host provides its own mount container).
2. Duplicate the entire main app for native settings — Rejected (spec §1.2 excludes duplication; shared components should be reused, not duplicated).

**Evidence references**: `vite.config.ts`, `src/main.ts`, `src/router/index.ts`, `src/views/admin/ConfigurationView.vue` (existing admin view pattern to reuse).

---

## Item 3 — Existing identifier sufficiency for stable-identity operations

**Question**: Whether existing database identifiers (cost center ID, finance assignment ID, expense type ID, currency ID, account ID) are sufficient for stable-identity administrative targeting (D-014-10, D-014-11) without new identifiers/migrations.

**Decision**: Yes — existing primary-key identifiers are sufficient. No new database identifiers or migrations are prescribed (D-014-10 explicitly states this). Administrative operations target records by their existing stable ID (e.g., `costCenterId`, `financeAssignmentId`, `expenseTypeId`, `currencyId`, `accountId`) rather than solely by display title.

**Rationale**:
- D-014-10: "Do not prescribe new database identifiers or migrations when a suitable identity already exists."
- D-014-11: "Administrative operations on expense types must identify the exact existing expense type record rather than relying solely on its display title."
- Existing OCS routes already use `{costCenterId}`, `{currencyId}`, `{expenseTypeId}`, `{accountId}` path parameters (`appinfo/routes.php`).
- Existing services (`CostCenterService`, `FinanceAssignmentService`, `ExpenseTypeService`, `CurrencyService`, `AccountService`) operate on entity IDs.

**Alternatives considered**:
1. Introduce new UUID or surrogate identifiers — Rejected (D-014-10 prohibits new identifiers; existing IDs are stable and sufficient).
2. Use display title as the sole identity — Rejected (D-014-11 explicitly prohibits relying solely on display title; titles are immutable but not the administrative identity).

**Evidence references**: `appinfo/routes.php` (route path parameters), `lib/Application/Configuration/*Service.php` (service signatures), `specs/014-nextcloud-admin-settings/spec.md` §4.10 (Key Entities), D-014-10/D-014-11.

---

## Item 4 — ConfigurationAuditService::record() entity coverage and atomicity

**Question**: Whether the existing audit recording service supports cost center, finance assignment, expense type, currency, and account entity types with stable entity identity, and whether mutation + audit append are atomic.

**Decision**: Yes — both confirmed from source inspection.
- `ConfigurationAuditService::record()` is the canonical stream (D-014-05) and already covers cost centers, cost center/senior manager assignments, finance assignments, expense types, currencies, and petty cash account creation/lifecycle changes (spec §4.7 FR-014-104, §8). Stable entity identity is provided by the entity type + entity ID pair. Historical audit records lacking an unambiguous entity identity are shown as unavailable, not inferred (FR-014-060, FR-014-107).
- Atomicity confirmed: `ConfigurationAuditService::record()` runs the mutation **and** the audit append inside a single `TransactionManager::transactional()` call (mutation first, then audit append). If audit recording throws, the transaction rolls back and the configuration change is not committed unrecorded (FR-014-071, SC-014-022, D-014-08).
- `NextcloudTransactionManager` implements `beginTransaction()`, `commit()`, `rollback()`, and exception propagation over `OCP\IDBConnection`.
- Real-database verification already asserted via `tests/Integration/Persistence/roundtrip-runner.php` with `FailingAuditWriter` and a real `NextcloudTransactionManager` (not yet executed in this planning mission).
- `CurrencyService::create()` and `update()` already use `ConfigurationAuditService::record()`; currency mutations should pass the validated non-empty change explanation into the `$changeReason` parameter.

**Rationale**:
- D-014-05 mandates reuse of `ConfigurationAuditService::record()`; no competing audit subsystem.
- FR-014-101 requires each audit record to show entity type and entity identity.
- FR-014-060 and FR-014-107 require honest unavailable presentation for records lacking unambiguous entity identity.
- `ConfigurationController` already delegates to configuration services which record audit events (per existing `ConfigurationAuditService` usage).

**Alternatives considered**:
1. Create a new audit subsystem for Feature 014 — Rejected (D-014-05 prohibits; FR-014-105 preserves configuration/transaction audit distinction).
2. Infer entity identity from title or other non-unique fields — Rejected (FR-014-060, FR-014-107 prohibit inference; D-014-11 prohibits title-based identity).
3. Audit-first compensation strategy as a substitute for atomicity — Rejected; the existing transactional wrapper already provides atomicity (C01 blocker removed).

**Evidence references**: `lib/Application/Audit/ConfigurationAuditService.php`, `lib/Application/Configuration/CurrencyService.php`, `lib/Application/Port/TransactionManager.php`, `lib/Infrastructure/Persistence/NextcloudTransactionManager.php`, `tests/Integration/Persistence/roundtrip-runner.php`, `specs/014-nextcloud-admin-settings/spec.md` §4.7, §8, D-014-05, FR-014-101–110.

---

## Item 5 — FinanceAssignmentService future-assignment editing

**Question**: Whether the existing upsert/revocation semantics can target future assignments by stable identity without modifying the currently effective assignment (D-014-09, D-014-10).

**Decision**: The existing service implements user-keyed upsert: a row whose inclusive validity window covers today is updated in place even when inactive; after the validity window ends, a new row is created. For future-assignment editing by stable identity, the service must be extended to target a specific assignment record by its existing ID and validity window, without affecting the currently effective assignment or creating duplicates. This is a planning dependency (additive service extension, not a replacement lifecycle).

**Rationale**:
- D-014-09 preserves the existing lifecycle (upsert/revocation; historical ended assignments preserved; no replacement lifecycle).
- D-014-10 requires stable-identity targeting for future assignments; editing must not modify the currently effective assignment or create duplicates.
- The existing prototype (`docs/UI/014-nextcloud-admin-settings/README.md`) documents this exact distinction: user-keyed upsert updates in place when the window covers today; ended windows create new rows; future-dated rows are shown read-only in the sample.
- The service already supports create, revoke, and reappointment semantics; the extension is additive (target-by-ID for future assignments).

**Alternatives considered**:
1. Replace the upsert/revocation lifecycle — Rejected (D-014-09 explicitly prohibits a replacement assignment lifecycle).
2. Use title or user identity as the administrative target — Rejected (D-014-10 requires stable existing identity; not solely title-based).

**Evidence references**: `lib/Application/Configuration/FinanceAssignmentService.php`, `lib/Infrastructure/Persistence/Configuration/DbRoleAssignmentRepository.php`, `specs/014-nextcloud-admin-settings/spec.md` §4.3, D-014-09/D-014-10, `docs/UI/014-nextcloud-admin-settings/README.md` (lifecycle consistency issue).

---

## Item 6 — CurrencyService default IRR protection

**Question**: Whether CurrencyService can enforce currency-level default IRR protection (immutable code, zero precision, deactivation prohibited) distinct from account-level rial deactivation (D-014-12).

**Decision**: CurrencyService already enforces currency code immutability after creation and decimal precision restrictions while amounts exist (spec §4.5, FR-014-067/069, FR-023 clarification). The default IRR currency-level protection requires adding a server-authoritative guard: the default IRR currency definition cannot be deactivated, its code is immutable, and its precision remains zero. This is distinct from AccountService-level rial account deactivation/reactivation (D-014-12, FR-014-068, FR-014-077–079).

**Rationale**:
- D-014-12 explicitly distinguishes currency-level default IRR protection from account-level rial account rules.
- FR-014-077/078 require currency-level immutability of IRR code, zero precision, and deactivation prohibition.
- FR-014-009/025 (SC-014-009/025) confirm account-level deactivation/reactivation of individual rial accounts remains permitted.
- CurrencyService already has `currencyHoldsAmounts()`-style precision guards (per README GAP-04 and FR-023 correction); the default IRR guard is additive.

**Alternatives considered**:
1. Apply currency-level deactivation prohibition to individual rial accounts — Rejected (D-014-12 explicitly prohibits; FR-014-068 preserves account-level deactivation).
2. Handle default IRR protection only in the frontend — Rejected (D-014-12 requires server-authoritative enforcement; FR-014-200 requires server-authoritative authorization).

**Evidence references**: `lib/Application/Configuration/CurrencyService.php`, `specs/014-nextcloud-admin-settings/spec.md` §4.5, D-014-12, FR-014-068/077–079, `docs/UI/014-nextcloud-admin-settings/README.md` (GAP-04).

---

## Item 7 — ExpenseTypeService stable identity

**Question**: Whether ExpenseTypeService can target expense types by stable identity rather than solely by display title (D-014-11).

**Decision**: The existing `ExpenseTypeService::updateByTitle()` uses `findActiveByTitle()` (title-based lookup). For D-014-11 compliance, administrative operations must target the exact existing expense type record by stable ID rather than solely by display title. Titles remain immutable after creation; inactive types remain visible to administrators; reactivation is refused when another active type holds the same title under canonical title-comparison rules. This is a contract-gap documentation resolution (GAP-03); API contract and database schema unchanged in planning.

**Rationale**:
- D-014-11 requires stable-identity targeting; titles immutable; historical associations unchanged; audit records without unambiguous entity identity not inferred.
- GAP-03 is classified as "Contract gap — documentation resolved by D-014-11"; stable-identity administrative operations are documented as a future requirement.
- Existing `ExpenseTypeService` supports create, activate, deactivate; the extension is additive (target-by-ID for editing/activation).

**Alternatives considered**:
1. Use display title as the administrative key — Rejected (D-014-11 explicitly prohibits relying solely on display title; GAP-03 documents this).
2. Introduce new identifiers — Rejected (existing IDs sufficient; D-014-10 principle applied by analogy).

**Evidence references**: `lib/Application/Configuration/ExpenseTypeService.php`, `specs/014-nextcloud-admin-settings/spec.md` §4.4, D-014-11, GAP-03, `docs/UI/014-nextcloud-admin-settings/README.md` (GAP-03).

---

## Item 8 — Route compatibility for legacy administration URLs and native access

**Question**: Whether existing `/admin/configuration` and `/admin/funding` routes remain compatible through authorization-aware destination handling (Feature 004 amendment), and how direct visits to legacy admin URLs reach the correct authorized destination.

**Decision**: Yes — existing route names, paths, and direct-URL behavior are preserved (FR-005). No router source, route registration, or application navigation component is modified during this planning mission; no router modification is necessary because legacy routes remain and native settings is a separate Nextcloud host context outside the Vue router.

**Direct-URL navigation strategy** (planning artifact; no source changes in this mission):
- **Nextcloud system administrator** visits `/admin/configuration` → reaches existing Vue `admin-configuration` route → `ConfigurationView.vue` (main app). Server-authorized via `ConfigurationController::requireAdministrator()` (`AdministratorCheck` / `$groups->isAdmin()`). Can also open native Administration Settings entry → all seven sections (native access gated to Nextcloud sysadmin status, D-014-07).
- **Nextcloud system administrator** visits `/admin/funding` → reaches existing Vue `admin-funding` route → `FundingView.vue` (main app). Server-authorized. Native settings entry may link to funding (D-014-04); funding remains in main app.
- **Internal Pettycash Administrator** (no platform admin status, holds `Role::Administrator` assignment row) visits `/admin/configuration` → authorized via `hasRole()` / `AdministratorCheck`; retains full main-app access. **Cannot** access native Administration Settings entry (D-014-07).
- **Internal Pettycash Administrator** visits `/admin/funding` → authorized; funding permissions unchanged (Administrator or Finance via `AccountService::charge()`).
- **User without relevant permissions** visits any legacy admin URL → 403 from controller service-layer authorization; client hides link but server is the authority.
- **Direct access to native settings API operations** → server-authorized via controller checks (`AdministratorCheck`, `NextcloudAdministratorCheck`); client-side visibility alone is not sufficient.

**Rationale**:
- FR-005 requires all existing routes, route names, and direct-URL behavior to be preserved.
- The Feature 004 amendment adds authorization-aware destination handling without moving or renaming destinations.
- D-014-07 restricts native Administration Settings access to Nextcloud system administrators; internal Pettycash Administrators retain main-app capabilities.
- No redirect-loop is introduced: legacy URLs and native settings serve separate contexts; no automatic redirect between them.

**Evidence references**: `appinfo/routes.php` (OCS routes), `src/router/index.ts` (Vue routes: `admin-configuration`, `admin-funding`, `finance-holders`, etc.), `lib/Controller/ConfigurationController.php`, `lib/Controller/AccountController.php`, `lib/Controller/FinanceManagementController.php`, `lib/Application/Finance/FinanceAccess.php`, `lib/Infrastructure/Nextcloud/NextcloudAdministratorCheck.php`, `specs/004-in-app-navigation/spec.md` (FR-001–FR-007), `specs/014-nextcloud-admin-settings/spec.md` §7.3, D-014-07.

**Alternatives considered**:
1. Remove legacy `/admin/configuration` and `/admin/funding` routes — Rejected (FR-005 prohibits removing/renaming destinations; bookmarks and deep links depend on them).
2. Make legacy routes the native settings target — Rejected (legacy routes are main-app hash routes; native settings is a separate Nextcloud host context).

**Evidence references**: `appinfo/routes.php`, `src/router/index.ts`, `specs/004-in-app-navigation/spec.md` (FR-001–FR-007), `specs/014-nextcloud-admin-settings/spec.md` §7.3, D-014-07.

---

## Consolidated Research Outcome

All 8 NEEDS CLARIFICATION items are resolved. No item requires a change to the approved specification, canonical API contract, database schema, or application source during this planning mission. The resolutions are:
1. Native settings via Nextcloud 34 settings registration + dedicated frontend entry point.
2. Dedicated admin frontend entry point separate from main SPA; Vite entry/build target.
3. Existing primary-key IDs sufficient; no new identifiers/migrations.
4. `ConfigurationAuditService::record()` covers all needed entity types; honest unavailable for ambiguous records.
5. `FinanceAssignmentService` upsert/revocation preserved; additive stable-identity future-assignment editing extension.
6. `CurrencyService` default IRR guard additive; distinct from account-level rial rules.
7. `ExpenseTypeService` stable-ID targeting additive; title-based lookup not sole identity.
8. Legacy routes preserved; authorization-aware destination handling added.

**Output**: research.md complete. All NEEDS CLARIFICATION resolved. Proceed to Phase 1 design artifacts.
