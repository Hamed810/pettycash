# Feature Specification: Petty Cash Administration Settings Redesign

**Feature Branch**: `feat/014-nextcloud-admin-settings`

**Created**: 2026-12-15

**Status**: Draft

**Input**: User description: Native Nextcloud Administration Settings workspace for petty cash configuration (Feature 014). Seven internal sections (Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit), eight user stories (US1–US8), thirteen approved architecture decisions (D-014-01 to D-014-13), ten classified technical gaps (GAP-01 to GAP-10), explicit exclusions, required acceptance scenarios, and the approved Revision 5 visual design baseline (docs/UI/014-nextcloud-admin-settings/). Both product clarifications (GAP-08 via D-014-07, GAP-09 via D-014-08) are resolved. Specification and quality checklist only; no implementation.

---

## 1. Scope, authority, and reuse baseline

### 1.1 What this feature is

This feature specifies a **Petty Cash administration entry within Nextcloud Administration Settings**, containing seven internal configuration sections, plus a configuration overview. It is a requirements and UX specification only. Configuration moves into the native Nextcloud administration workspace; financial operations, review workflows, and business reporting remain in the main Pettycash application. Nextcloud remains authoritative for user identity, authentication, and platform administration. Existing Pettycash application services and domain rules remain authoritative for business operations.

### 1.2 What this feature is not

- An independent role-management workspace or custom role/permission subsystem.
- A parallel administration backend, authorization system, or financial subsystem.
- A business report redesign, transaction review/approval center, or workflow monitoring center.
- Account funding, recharge, settlement, or currency conversion; these remain in the main application (the administration workspace may link to the existing authorized funding operation only).
- Direct balance editing, physical deletion of business entities, or production reset/seed functionality.
- User or group administration duplicating Nextcloud, or technical server-log management.
- Audit history modification or deletion; audit export is out of initial scope unless separately approved.
- A visual design or final visual approval; architectural approval is not final visual approval.

### 1.3 Authority order

Intended behavior is governed by `.specify/memory/constitution.md`, the active feature `spec.md`/`plan.md`/`tasks.md`, approved contracts, and recorded owner decisions. Implemented behavior is the current source code. Observed behavior is produced only by correctly executed checks. Where these disagree, the conflict is reported and not silently resolved. No business or financial rule is invented in this specification; product choices are recorded in the Clarifications section or as non-blocking assumptions.

---

## 2. Authoritative references and preserved requirements

This specification preserves and explicitly references the following established requirements. It does not redefine them; it builds on them and cites them for traceability.

### 2.1 Feature 001 — Pettycash V1 core (`specs/001-pettycash-v1-core`)

- **FR-001 through FR-009**: roles and authorization.
- **FR-010 through FR-017**: configuration, accounts, assignments, funding, and audit.
- **FR-018 through FR-020**: purchaser access and account provisioning.
- **FR-040 through FR-042**: financial posting and atomicity.
- **FR-055 through FR-057**: audit visibility, separation, and retention.
- **FR-065**: reporting.
- Supporting contract: `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`.

### 2.2 Feature 002 — Admin dashboard parity (`specs/002-admin-dashboard-parity`)

- **FR-001 through FR-005**: platform administrator recognition, internal role assignment compatibility, administrative visibility without automatic decision authority.

### 2.3 Feature 004 — In-app navigation (`specs/004-in-app-navigation`)

- **FR-001 and FR-002**: administration and funding navigation.
- **FR-004 and FR-005**: navigation and existing route compatibility.
- **FR-006 and FR-007**: authorization separation and RTL responsiveness.
- Moving configuration into Nextcloud Administration Settings affects these existing navigation and direct-route requirements; the approved Feature 004 amendment is documented in §7.3 and applied to `specs/004-in-app-navigation/spec.md` in this mission (existing route names and paths are preserved; authorization-aware destination handling is added).

### 2.4 Feature 008 — Finance manager account management (`specs/008-finance-manager-account-management`)

- Existing holder directory and account-detail patterns.
- **FR-008-039 through FR-008-046**: recharge behavior.

### 2.5 Feature 011 — Finance holder settlement (`specs/011-finance-holder-settlement`)

- **FR-011-001 through FR-011-003**: holder directory, account cards, ledger, and filtering.
- **FR-011-004 through FR-011-012**: settlement protection, account eligibility, and financial integrity where relevant.

### 2.6 Feature 013 — Dev reset/seed (`specs/013-dev-reset-seed`)

- Existing development-only reset and seed boundaries; production reset/seed is out of scope for this feature.

### 2.7 Preserved invariants (cross-feature)

- Existing role and scope semantics; Nextcloud identity authority; purchaser configuration selectors; review-stage sequencing; transaction revision history; historical manager attribution; account provisioning; Finance review and recharge; aggregate and legacy settlement behavior; account ownership restrictions; currency precision; audit completeness and retention; existing authorized reports; existing approved purchaser and reviewer layouts.

---

## 3. User Scenarios & Testing *(mandatory)*

User stories are prioritized as user journeys ordered by importance. Each is independently testable.

### User Story 1 - Native Nextcloud Administration Workspace (Priority: P1)

An authorized Nextcloud administrator opens the Petty Cash administration entry in Nextcloud Administration Settings and works across seven internal sections (Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit) using native host appearance, clear internal navigation, keyboard access, and responsive layouts. Existing legitimate administrator access is preserved, loading/empty/error/forbidden states are handled, and unsaved changes are protected.

**Why this priority**: It is the foundation of the feature; every other story depends on the administration entry being reachable and authorized.

**Independent Test**: Open the Petty Cash administration entry as an authorized Nextcloud administrator; confirm all seven sections are reachable via internal navigation, native light/dark theme compatibility, RTL/LTR rendering, keyboard operability with visible focus, and correct loading/empty/error/forbidden states at desktop and mobile widths.

**Acceptance Scenarios**:

1. **Given** an authorized Nextcloud administrator, **When** they open Nextcloud Administration Settings, **Then** one Petty Cash administration entry is present and opens the seven-section workspace.
2. **Given** the administration entry is open, **When** the administrator navigates between sections, **Then** internal navigation is clear and native host appearance/theme compatibility is preserved.
3. **Given** an unauthorized user attempts direct navigation or an API request to administration surfaces, **When** the request is made, **Then** it is forbidden and no configuration data is exposed.
4. **Given** a multi-role user (e.g., both administrator and purchaser), **When** they access the administration entry, **Then** server-authoritative authorization applies and legitimate internal administrator access is preserved.
5. **Given** existing administration links and bookmarks, **When** they are followed, **Then** they remain compatible with existing administration routes.
6. **Given** a form with unsaved changes, **When** the user attempts to leave, **Then** unsaved-change protection is offered.
7. **Given** `fa` RTL and `en` LTR at desktop and mobile, light and dark themes, **When** the workspace is operated by keyboard, **Then** it is fully usable with visible focus and meaning conveyed through text and indicators rather than color alone.
8. **Given** an internal Pettycash Administrator without Nextcloud administrator status, **When** they attempt to open the Petty Cash administration entry in Nextcloud Administration Settings or call its API surfaces, **Then** access is forbidden and no configuration data is exposed; the user's legitimate internal Administrator capabilities remain available in the main Pettycash application.

---

### User Story 2 - Cost Center Administration (Priority: P1)

An administrator manages cost centers through a searchable, filterable, sortable, paginated directory showing active, inactive, expired, and future-valid centers with code, name, description, validity, and current managers. Centers can be created and edited (with all existing values prepopulated), cost center manager and senior manager assigned (one current each where applicable), and activated or deactivated without physical deletion. Nextcloud-compatible user selection is used, and sensitive changes require explanations. Configuration history is shown. Inactive or invalid centers are visible to administrators but never selectable in purchaser workflows.

**Why this priority**: Cost centers are core configuration referenced by purchaser workflows; their administration must be correct and safe before other configuration sections.

**Independent Test**: Create a cost center with both required managers, edit it confirming existing values are prepopulated and not cleared, reassign managers confirming historical decisions are not altered, and confirm an inactive/expired center is visible to the administrator but not selectable by a purchaser.

**Acceptance Scenarios**:

1. **Given** the Cost Centers section, **When** the administrator creates a cost center with both required managers, **Then** the center is created with one current Cost Center Manager and one current Senior Manager where applicable.
2. **Given** an existing cost center, **When** the administrator opens it for editing, **Then** existing code, name, description, validity, and manager values are prepopulated and not accidentally cleared.
3. **Given** a cost center, **When** the administrator reassigns its manager, **Then** historical assignment and decision attribution are preserved and not reattributed.
4. **Given** active, inactive, expired, and future-valid cost centers, **When** the administrator views the directory, **Then** all lifecycle states are presented with correct status.
5. **Given** an inactive or invalid cost center, **When** a purchaser configures a workflow, **Then** the center is not selectable despite being visible to administrators.
6. **Given** a sensitive cost center change, **When** it is submitted, **Then** a required explanation is recorded per canonical rules and configuration history is updated.

---

### User Story 3 - Finance Manager Administration (Priority: P1)

An administrator manages finance assignments through a searchable, paginated directory showing active, inactive, historical, expired, and future assignments with user identity, validity period, and assignment status. Assignments can be created, modified, revoked, and reappointed with required change explanations, reusing the existing assignment lifecycle (upsert/revocation; historical ended assignments preserved). The shared Finance review queue is preserved. No cost-center-specific, currency-specific, or purchaser-specific Finance Managers, approval limits, custom roles, or custom permission definitions are introduced.

**Why this priority**: Finance assignments govern who can act on accounts and expenses; their administration must preserve the existing lifecycle and review queue.

**Independent Test**: Create a finance assignment, revoke it, and reappoint it; confirm historical ended assignments remain and the shared Finance review queue is unchanged.

**Acceptance Scenarios**:

1. **Given** the Finance Managers section, **When** the administrator assigns a finance manager, **Then** the assignment is recorded with user identity, validity period, and status.
2. **Given** an active finance assignment, **When** the administrator revokes it, **Then** the historical ended assignment is preserved and not overwritten.
3. **Given** an inactive assignment whose validity period still covers today, **When** the administrator reappoints the same user, **Then** the existing assignment is reactivated by updating the same record and no duplicate effective assignment is created; **Given** an assignment whose validity period has ended, **When** the administrator reappoints the user, **Then** a new assignment is created and the historical ended assignment remains intact with its attribution unchanged.
4. **Given** the assignment directory, **When** it is searched and paginated, **Then** active, inactive, historical, expired, and future assignments are shown with correct status.
5. **Given** a future finance assignment, **When** the administrator edits it by its stable existing identity, **Then** only that assignment record is modified and the currently effective assignment is not accidentally changed.
6. **Given** a future finance assignment edit, **When** it is submitted, **Then** no unintended duplicate assignment is created and the required change explanation is recorded.
7. **Given** a future finance assignment whose validity period has not yet begun, **When** it is viewed or listed, **Then** it does not grant effective Finance Manager permissions.
8. **Given** the Finance Managers section, **When** revocation and reappointment are performed, **Then** the shared Finance review queue behavior remains unchanged.

---

### User Story 4 - Expense Type Administration (Priority: P2)

An administrator manages expense types through a searchable, filterable directory showing active and inactive types with title, description, and evidence requirement. Types can be created and supported-edited, activated and deactivated, with authorized configuration history and required change explanations under existing requirements. Historical transaction information is preserved; receipt validation and correction/resubmission rules are unchanged. No expense type identifier changes or renaming semantics are introduced without separate approval. Inactive expense types remain unavailable for new purchaser selections.

**Why this priority**: Expense types drive purchaser selection and receipt rules; their administration must not alter historical transactions or purchaser-visible availability.

**Independent Test**: Create and deactivate an expense type; confirm it remains visible to administrators but unavailable to purchasers, and that historical transactions referencing it are unchanged.

**Acceptance Scenarios**:

1. **Given** the Expense Types section, **When** the administrator creates an expense type with title, description, and evidence requirement, **Then** it is created as active.
2. **Given** an active expense type, **When** the administrator deactivates it, **Then** it is shown as inactive to administrators but is unavailable for new purchaser selections.
3. **Given** historical transactions referencing an inactive expense type, **When** they are viewed, **Then** the historical transaction information is preserved.
4. **Given** an expense type edit, **When** it is submitted, **Then** required change explanations are recorded and authorized configuration history is updated.

---

### User Story 5 - Currency Administration (Priority: P2)

An administrator manages currencies through a directory of active and inactive currencies with code, name, and decimal precision. Currencies can be created and supported-edited, activated and deactivated, with configuration history and clear explanations of restricted operations. Currency code is immutable after creation. Default rial protections are preserved. Decimal precision cannot be changed when recorded financial amounts would be affected. No exchange rates, currency conversion, or cross-currency monetary aggregation are introduced. Change explanations are not fabricated.

**Why this priority**: Currency precision directly affects financial integrity; its administration must protect recorded amounts and the default rial.

**Independent Test**: Attempt to change decimal precision on a currency with recorded amounts; confirm it is blocked. Confirm currency code cannot be changed after creation. Confirm default rial protections hold.

**Acceptance Scenarios**:

1. **Given** the Currencies section, **When** the administrator views the directory, **Then** active and inactive currencies are shown with code, name, and decimal precision.
2. **Given** a currency with recorded financial amounts, **When** the administrator attempts to change its decimal precision, **Then** the change is blocked with a clear explanation.
3. **Given** an existing currency, **When** the administrator attempts to change its code, **Then** the change is refused because currency code is immutable after creation.
4. **Given** the default rial currency, **When** any operation affects it, **Then** existing default rial protections are preserved.
5. **Given** the Currencies section, **When** the administrator creates a currency with a meaningful change explanation, **Then** the currency is created and the explanation is recorded in the configuration audit stream.
6. **Given** an existing currency, **When** the administrator submits a supported edit without a change explanation, **Then** the mutation is refused server-authoritatively and no currency attribute is changed.
7. **Given** an existing currency, **When** the administrator submits a whitespace-only change explanation, **Then** the explanation is treated as invalid and the mutation is refused.
8. **Given** a currency, **When** the administrator activates or deactivates it, **Then** the status changes and the change explanation is recorded in the configuration audit stream with actor, timestamp, entity, operation, and previous and new values.
9. **Given** a currency mutation whose configuration audit recording fails, **When** the mutation is attempted, **Then** the mutation is not finalized and no configuration change is persisted.

---

### User Story 6 - Petty Cash Account Administration (Priority: P1)

An administrator works in a holder-first account workspace. The main directory shows user identity with search, currency filter, account status filter, server-authoritative pagination, account count, available currencies, and active/inactive account visibility. Account details show selectable currency-specific account cards with identity, currency, status, authorized balance, authorized ledger, and configuration history. An administrator can open an account, activate or deactivate an existing account, view permitted account information, and navigate to the existing authorized funding operation. Account identity, one-account-per-user-and-currency, provisioning rules, inactive default-account protections, financial posting and settlement behavior, exact monetary precision, recharge authorization, historical movements, and concurrency/idempotency safeguards are preserved. Account creation and funding are separate operations. No direct balance editing, no deletion of financial movements, no balance calculation from a filtered/paginated ledger, no balance aggregation across currencies, and no weakening of the personal-account ownership boundary.

**Why this priority**: Accounts hold financial balances; their administration must be accurate, authorized, and protective of financial integrity.

**Independent Test**: Open a holder's multi-currency accounts, activate and deactivate one currency-specific account, view the authorized balance and ledger, and navigate to the existing funding operation; confirm no direct balance editing is offered and cross-owner access through personal-account surfaces is blocked; confirm an administrator-scoped directory permits authorized access to another holder's account.

**Acceptance Scenarios**:

1. **Given** the Petty Cash Accounts section, **When** the administrator views the main directory, **Then** user identity, search, currency filter, status filter, server-authoritative pagination, account count, available currencies, and active/inactive visibility are present.
2. **Given** a holder with multiple currency accounts, **When** the administrator opens account details, **Then** selectable currency-specific account cards show identity, currency, status, authorized balance, and authorized ledger.
3. **Given** an existing account, **When** the administrator activates or deactivates it, **Then** the status changes without physical deletion and financial movements are preserved.
4. **Given** an account, **When** the administrator navigates to funding, **Then** they reach the existing authorized funding operation in the main application.
5. **Given** accounts belonging to different holders, **When** an unauthorized user attempts to view another holder's account through a personal-account surface, **Then** account ownership isolation is enforced and cross-owner access is denied.
6. **Given** accounts belonging to different holders, **When** an authorized Nextcloud administrator views another holder's account through the administrator-scoped directory, **Then** the account is shown and authorized cross-holder access is permitted without weakening the personal-account ownership boundary.
7. **Given** an account, **When** the administrator views its details, **Then** no direct balance editing is offered and no financial movements are deleted.

---

### User Story 7 - Configuration Audit (Priority: P2)

An administrator views a centralized, read-only Configuration Audit workspace showing timestamp, actor identity, entity type, entity identity, operation, recorded explanation, recorded previous value, and recorded new value. It supports date-range, entity, actor, and operation filtering, search, pagination, and entity-specific configuration history. It covers cost centers, cost center and senior manager assignments, finance assignments, expense types, currencies, petty cash account creation and lifecycle changes, and other applicable configuration events. The distinction between configuration audit and transaction audit is preserved; existing audit visibility and retention requirements are preserved. Previous values, new values, and explanations are shown only where authoritative records provide them; missing historical information is shown as honestly unavailable. No historical events are reconstructed or invented; no sensitive unrelated audit payloads or technical logs are exposed. Audit export is out of initial scope unless separately approved.

**Why this priority**: Configuration history is a read-only compliance surface; it must be honest about what is and is not recorded.

**Independent Test**: Filter the audit workspace by entity type, actor, date range, and operation; confirm entity-specific history is shown; confirm missing previous/new values show as unavailable rather than fabricated; confirm no transaction audit records appear.

**Acceptance Scenarios**:

1. **Given** the Configuration Audit section, **When** the administrator views it, **Then** it is read-only and shows timestamp, actor identity, entity type, entity identity, operation, explanation, previous value, and new value where recorded.
2. **Given** date-range, entity, actor, and operation filters plus search and pagination, **When** the administrator applies them, **Then** results are filtered and paginated accurately.
3. **Given** an entity-specific configuration history request, **When** it is opened, **Then** the history for that entity is shown.
4. **Given** a historical record missing previous value, new value, or explanation, **When** it is shown, **Then** an honest unavailable state is displayed and no value is fabricated.

---

### User Story 8 - Configuration Overview (Priority: P2)

An administrator views an administration overview presenting configuration information and configuration-related attention items: active cost centers, currently valid Finance Managers, active expense types, active currencies, account holders, active and inactive accounts, recent authorized configuration changes, and navigation to corresponding sections. Supplementary lower-priority items include approaching assignment expiry, approaching cost center expiry, configuration completeness warnings, and installed application version. All counts use clear definitions and authoritative complete datasets; no limited result-page count is presented as a system-wide total. Attention items are informational only; no automatic changes to roles, accounts, or workflows are introduced. No financial analytics, transaction-stage monitoring, or workflow decision actions are introduced.

**Why this priority**: The overview gives administrators a configuration-level status picture without duplicating business reporting.

**Independent Test**: Open the overview; confirm counts match authoritative complete datasets (not page-limited counts), attention items are informational only, and navigation to each section works.

**Acceptance Scenarios**:

1. **Given** the Overview section, **When** it renders, **Then** it shows active cost centers, currently valid Finance Managers, active expense types, active currencies, account holders, active and inactive accounts, recent authorized configuration changes, and navigation to sections.
2. **Given** an attention item such as approaching assignment expiry, **When** it is shown, **Then** it is informational only and triggers no automatic change to roles, accounts, or workflows.
3. **Given** a count beyond one result page, **When** it is displayed, **Then** it reflects the authoritative complete dataset, not a limited result-page count.
4. **Given** cost centers and finance assignments approaching the end of their validity within the fixed 30-day look-ahead window, **When** the overview renders, **Then** they appear as informational expiry attention items; records without an expiry date do not generate warnings and already expired records are not misrepresented as approaching expiry; attention items may navigate to the corresponding authorized administrative details and trigger no automatic change.

---

### Edge Cases

- Unauthorized direct navigation and API requests to administration surfaces are forbidden with no data leakage.
- Multiple-role users (administrator + purchaser/reviewer) receive server-authoritative authorization without entitlement assumptions.
- Cost center creation without both required managers is refused; editing does not clear prepopulated values.
- Manager reassignment does not change historical decision attribution.
- Active, inactive, expired, and future-valid cost centers and assignments are presented correctly; active and inactive expense types and currencies are presented correctly.
- Finance assignment revocation and reappointment preserve historical assignments.
- Inactive expense types are visible to administrators but excluded from purchaser selection.
- Currency decimal precision cannot change when recorded amounts would be affected; currency code is immutable; default rial protections hold.
- Multiple currency accounts belonging to one holder are supported; account activation/deactivation preserves movements.
- Existing administrator and Finance Manager recharge behavior is unchanged.
- Account ownership isolation prevents unauthorized cross-owner access through personal-account surfaces; authorized administrator-scoped directory access to another holder's account remains permitted; settlement behavior when an account becomes inactive is preserved.
- Administrative counts remain accurate beyond one result page.
- Configuration audit filtering and authorized detail access work; missing historical fields show as unavailable.
- Concurrent configuration updates do not lose updates or leave partial state; failed mutations leave no unintended state changes.
- Persian RTL and English LTR; desktop, mobile, light-theme, and dark-theme states.
- Unsaved form changes are protected; loading, empty, error, and forbidden states are presented.

---

## 4. Requirements *(mandatory)*

Functional requirements are user- and outcome-facing (WHAT), individually testable, and preserve existing behavior. Implementation specifics (components, classes, endpoints as code, schemas) are intentionally excluded and deferred to planning. Requirement identifiers are stable (FR-014-###).

### 4.1 US1 — Native Nextcloud Administration Workspace

- **FR-014-001**: The system MUST provide one Petty Cash administration entry within Nextcloud Administration Settings.
- **FR-014-002**: The entry MUST contain seven internal sections: Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, and Configuration Audit.
- **FR-014-003**: The workspace MUST use native host appearance and theme compatibility (light and dark themes).
- **FR-014-004**: The workspace MUST provide clear internal navigation between the seven sections.
- **FR-014-005**: Existing legitimate administrator access MUST be preserved.
- **FR-014-006**: Existing administration routes and bookmarks MUST remain compatible.
- **FR-014-007**: Loading, empty, error, and forbidden states MUST be presented.
- **FR-014-008**: Responsive desktop and mobile layouts MUST be supported.
- **FR-014-009**: Persian RTL and English LTR MUST be supported.
- **FR-014-010**: Keyboard navigation and accessible controls MUST be provided.
- **FR-014-011**: Unsaved-change protection MUST be provided on forms.
- **FR-014-012**: Access to native Nextcloud Administration Settings is restricted to authorized Nextcloud system administrators. A Pettycash internal Administrator assignment does not automatically grant access to native Nextcloud Administration Settings. Existing legitimate internal Administrator capabilities remain available within the main Pettycash application, including the authorized administrative dashboard, authorized reports, authorized account creation, authorized account lifecycle operations, and authorized account funding. Access to native Nextcloud Administration Settings is not equivalent to Pettycash administrator entitlements (D-014-07; GAP-08 resolved).

### 4.2 US2 — Cost Center Administration

- **FR-014-020**: The system MUST provide a searchable, filterable, sortable, paginated cost center directory.
- **FR-014-021**: Active, inactive, expired, and future-valid cost centers MUST be presented with correct status.
- **FR-014-022**: Cost center code, name, description, validity, and current managers MUST be shown.
- **FR-014-023**: Cost centers MUST be creatable and editable.
- **FR-014-024**: A cost center manager MUST be assignable; one current Cost Center Manager MUST be preserved where applicable.
- **FR-014-025**: A senior manager MUST be assignable; one current Senior Manager MUST be preserved where applicable.
- **FR-014-026**: Cost centers MUST be activatable and deactivatable; physical deletion MUST NOT be offered.
- **FR-014-027**: Nextcloud-compatible user selection MUST be used for manager/senior manager selection instead of manual user identifier entry.
- **FR-014-028**: Editing a cost center MUST prepopulate all existing values (including manager fields and description); existing values MUST NOT be accidentally cleared.
- **FR-014-029**: General information, management assignments, and configuration history MUST be shown for each cost center.
- **FR-014-030**: Required explanations for sensitive changes MUST be recorded per canonical rules.
- **FR-014-031**: Inactive or invalid cost centers visible to administrators MUST NOT become selectable in purchaser workflows.
- **FR-014-032**: No new persisted workflow or configuration statuses MUST be introduced merely for presentation.
- **FR-014-033**: Historical assignment and decision attribution MUST be preserved.

### 4.3 US3 — Finance Manager Administration

- **FR-014-040**: The system MUST provide a searchable and paginated finance assignment directory.
- **FR-014-041**: Active, inactive, historical, expired, and future assignments MUST be presented with user identity, validity period, and assignment status.
- **FR-014-042**: Finance assignments MUST be creatable, modifiable, revocable, and reappointable. An inactive assignment whose validity period still permits reactivation is reactivated by updating the same assignment record; an ended assignment is preserved historically and reappointment creates a new assignment; historical ended assignments MUST NOT be overwritten.
- **FR-014-043**: Required change explanations MUST be recorded for assignment changes.
- **FR-014-044**: Configuration history MUST be shown for finance assignments.
- **FR-014-045**: The existing assignment lifecycle (upsert and revocation semantics; historical ended assignments preserved) MUST be reused; no replacement assignment lifecycle MUST be introduced. Reappointment MUST NOT create unintended duplicate effective assignments, and historical transaction decisions and actor attribution MUST remain unchanged.
- **FR-014-046**: The shared Finance review queue MUST be preserved.
- **FR-014-047**: No cost-center-specific, currency-specific, or purchaser-specific Finance Managers MUST be introduced.
- **FR-014-048**: No approval limits, custom roles, or custom permission definitions MUST be introduced.
- **FR-014-049**: Nextcloud-compatible user selection MUST be used for Finance Manager assignment instead of manual user identifier entry; host-user validation and server-side authorization MUST be preserved; no new identity directory or unrestricted user lookup MUST be introduced.

#### Future assignments (D-014-10)

- **FR-014-073**: Administrative modification of a future finance assignment MUST target the exact assignment selected by the administrator using its stable existing identity.
- **FR-014-074**: Editing a future finance assignment MUST NOT modify the currently effective assignment.
- **FR-014-075**: Editing a future finance assignment MUST NOT create unintended duplicate assignments.
- **FR-014-076**: A future finance assignment MUST NOT grant effective Finance Manager permissions before its validity begins. Existing assignment validity and authorization rules remain authoritative; modification MUST preserve required audit explanations and historical records.

### 4.4 US4 — Expense Type Administration

- **FR-014-050**: The system MUST provide a searchable and filterable expense type directory.
- **FR-014-051**: Active and inactive expense types MUST be presented.
- **FR-014-052**: Title, description, and evidence requirement MUST be shown for each expense type.
- **FR-014-053**: Expense types MUST be creatable and supported-editable. Administrative editing and activation MUST affect only the selected expense type record, identified by its stable existing identity rather than solely by its display title.
- **FR-014-054**: Expense types MUST be activatable and deactivatable. Activation or deactivation affects only the selected expense type record; historical transaction associations MUST remain unchanged.
- **FR-014-055**: Authorized configuration history MUST be shown for expense types.
- **FR-014-056**: Required change explanations under existing requirements MUST be recorded.
- **FR-014-057**: Historical transaction information referencing expense types MUST be preserved.
- **FR-014-058**: Receipt validation and correction/resubmission rules MUST be preserved.
- **FR-014-059**: Expense type titles MUST remain immutable after creation. No expense type identifier changes or renaming semantics MUST be introduced without separate approval. Existing permitted reuse of a title after an earlier expense type with that title becomes inactive is preserved; reactivation MUST be refused when another active expense type already holds the same title under existing canonical title-comparison rules.
- **FR-014-060**: Inactive expense types MUST remain visible to authorized administrators but MUST remain unavailable for new purchaser selections. Historical configuration audit records that lack an unambiguous entity identity MUST NOT be assigned to a specific expense type by inference.

### 4.5 US5 — Currency Administration

- **FR-014-061**: The system MUST provide a directory of active and inactive currencies.
- **FR-014-062**: Currency code, currency name, and decimal precision MUST be shown for each currency.
- **FR-014-063**: Currencies MUST be creatable and supported-editable.
- **FR-014-064**: Currencies MUST be activatable and deactivatable.
- **FR-014-065**: Configuration history MUST be shown for currencies.
- **FR-014-066**: Clear explanations of restricted operations MUST be provided.
- **FR-014-067**: Currency code MUST remain immutable after creation.
- **FR-014-068**: Default rial protections are preserved at two distinct levels. Currency level (D-014-12): the default Iranian Rial (IRR) currency code is immutable, its decimal precision remains zero, and deactivation of the default IRR currency definition is prohibited; these restrictions are enforced server-authoritatively and the administrative interface explains restricted operations. Account level: authorized administrators may deactivate individual rial accounts and reactivate eligible existing rial accounts according to existing canonical account rules; account identity, financial movements, balances, and historical records remain preserved. The currency-level deactivation prohibition does not apply to individual rial accounts.
- **FR-014-069**: Decimal precision MUST NOT be changeable when recorded financial amounts would be affected.
- **FR-014-070**: No exchange rates, currency conversion, or cross-currency monetary aggregation MUST be introduced.
- **FR-014-071**: Any currency creation or actual currency configuration change — including editing supported currency attributes, activation, and deactivation — MUST require a meaningful, non-empty change explanation. Whitespace-only explanations are invalid. Validation is server-authoritative. The explanation is recorded in the existing authoritative configuration audit stream together with actor identity, timestamp, entity identity, operation, and applicable previous and new values. Currency configuration changes and their required audit records are atomic; if audit recording fails, the configuration mutation is not finalized. Historical currency audit records without explanations remain unchanged and are presented honestly as unavailable or not recorded (D-014-08; GAP-09 resolved directionally; the future currency contract amendment is approved in principle, API contract changes remain outside this mission).
- **FR-014-072**: Change explanations MUST NOT be fabricated.

#### Default IRR currency-level protection (D-014-12)

- **FR-014-077**: The default Iranian Rial (IRR) currency code is immutable and MUST NOT be changed by any administrative operation.
- **FR-014-078**: The default IRR currency decimal precision remains zero and MUST NOT be changed; deactivation of the default IRR currency definition is prohibited.
- **FR-014-079**: Default IRR currency restrictions are enforced server-authoritatively; the administrative interface MUST explain restricted operations. Account-level rial deactivation/reactivation remains governed by existing canonical account rules and is not subject to the currency-level prohibition. Settlement, provisioning, funding, and financial posting rules are unchanged.

### 4.6 US6 — Petty Cash Account Administration

- **FR-014-080**: The administration workspace MUST provide a holder-first main directory with user identity, search, currency filter, account status filter, server-authoritative pagination, account count, available currencies, and active/inactive account visibility.
- **FR-014-081**: Account details MUST show selectable currency-specific account cards with account identity, currency, status, authorized balance, authorized account ledger, and configuration history.
- **FR-014-082**: An administrator MUST be able to open an account.
- **FR-014-083**: An administrator MUST be able to activate an existing account.
- **FR-014-084**: An administrator MUST be able to deactivate an existing account.
- **FR-014-085**: An administrator MUST be able to view permitted account information.
- **FR-014-086**: The administration workspace MAY provide navigation to the existing authorized funding operation in the main application.
- **FR-014-087**: The Finance account presentation MAY be reused; Finance authorization MUST NOT be inherited implicitly.
- **FR-014-088**: Account identity, one-account-per-user-and-currency, existing account provisioning rules, and inactive default-account protections MUST be preserved.
- **FR-014-089**: Financial posting and settlement behavior, exact monetary precision, existing recharge authorization, historical movements, and concurrency/idempotency safeguards MUST be preserved.
- **FR-014-090**: Account creation and account funding MUST remain separate operations.
- **FR-014-091**: Direct balance editing MUST NOT be provided.
- **FR-014-092**: Financial movements MUST NOT be deleted.
- **FR-014-093**: Balances MUST NOT be calculated from a filtered or paginated ledger.
- **FR-014-094**: Balances MUST NOT be aggregated across currencies.
- **FR-014-095**: The personal-account ownership boundary (account listing restricted to the authenticated owner) MUST NOT be weakened; an administrator-scoped directory MUST be provided without weakening it.
- **FR-014-096**: Nextcloud-compatible user selection MUST be used for account holder selection during account creation instead of manual user identifier entry; host-user validation and server-side authorization MUST be preserved; no new identity directory or unrestricted user lookup MUST be introduced.

### 4.7 US7 — Configuration Audit

- **FR-014-100**: The system MUST provide a centralized, read-only Configuration Audit workspace.
- **FR-014-101**: Each audit record MUST show timestamp, actor identity, entity type, entity identity, operation, recorded explanation, recorded previous value, and recorded new value where available.
- **FR-014-102**: Date-range, entity, actor, and operation filtering plus search and pagination MUST be provided.
- **FR-014-103**: Entity-specific configuration history MUST be available within relevant administrative details.
- **FR-014-104**: Authoritative recorded configuration events MUST be covered for cost centers, cost center and senior manager assignments, finance assignments, expense types, currencies, petty cash account creation and lifecycle changes, and other existing applicable configuration events.
- **FR-014-105**: The distinction between configuration audit and transaction audit MUST be preserved; no competing audit subsystem MUST be created.
- **FR-014-106**: Existing audit visibility and retention requirements MUST be preserved.
- **FR-014-107**: Previous values, new values, and explanations MUST be shown only where authoritative records provide them; missing historical information MUST be shown as an honest unavailable state.
- **FR-014-108**: Historical events MUST NOT be reconstructed or invented.
- **FR-014-109**: Sensitive unrelated audit payloads and technical logs MUST NOT be exposed.
- **FR-014-110**: Audit export MUST NOT be included in the initial scope unless separately approved.

### 4.8 US8 — Configuration Overview

- **FR-014-111**: The overview MUST show active cost centers, currently valid Finance Managers, active expense types, active currencies, account holders, active and inactive accounts, recent authorized configuration changes, and navigation to corresponding sections.
- **FR-014-112**: Supplementary lower-priority capabilities MAY include approaching assignment expiry and approaching cost center expiry using a fixed 30-calendar-day look-ahead window, configuration completeness warnings, and installed application version. The 30-day window is an approved product rule, not an unresolved design assumption. Records without an expiry date MUST NOT generate expiry warnings; already expired records MUST NOT be misrepresented as approaching expiry.
- **FR-014-113**: All counts MUST use clear definitions and authoritative complete datasets; no limited result-page count MUST be presented as a system-wide total.
- **FR-014-114**: Attention items are informational only and identify currently relevant cost centers and Finance Manager assignments approaching the end of their validity within the approved 30-day window, using authoritative application date and validity semantics. Attention items MAY navigate to the corresponding authorized administrative details. No automatic changes to assignments, accounts, cost centers, permissions, or workflows occur; no configurable warning-window settings page is introduced.
- **FR-014-115**: No financial analytics, transaction-stage monitoring, or workflow decision actions MUST be introduced.

### 4.9 Cross-cutting authorization and preservation

- **FR-014-200**: Server-authoritative authorization MUST be preserved; client-side checks MUST NOT be the only enforcement.
- **FR-014-201**: No parallel administration backend, authorization system, or financial subsystem MUST be created.
- **FR-014-202**: Nextcloud MUST remain authoritative for user identity, authentication, and platform administration.
- **FR-014-203**: Existing Pettycash application services and domain rules MUST remain authoritative for business operations.
- **FR-014-204**: Administrative operations MUST NOT physically delete business entities or financial history; existing activation, deactivation, retirement, and validity mechanisms MUST be used; no destructive maintenance operations MUST be introduced.
- **FR-014-205**: Account funding and recharge MUST remain operational functions within the main Pettycash application; existing authorized funding capability for administrators and Finance Managers MUST be preserved.

### 4.10 Key Entities *(include if feature involves data)*

- **Petty Cash administration entry**: the single Nextcloud Administration Settings entry exposing the seven configuration sections.
- **Administration section**: one of Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit.
- **Cost center**: a configurable cost center with code, name, description, validity, and current manager/senior manager assignments.
- **Cost center / senior manager assignment**: a time-bounded assignment of a user to manage a cost center, with historical attribution preserved.
- **Finance manager assignment**: a time-bounded assignment of a user as Finance Manager, with upsert/revocation semantics; an inactive assignment whose validity period still permits reactivation is updated in place, an ended assignment is preserved historically and reappointment creates a new assignment, and historical ended assignments are not overwritten.
- **Expense type**: a purchaser-facing expense type with a stable existing identity, title (immutable after creation), description, evidence requirement, and active/inactive status; inactive types remain visible to administrators but unavailable to purchasers, and reactivation is refused when another active type holds the same title.
- **Currency**: a currency with code (immutable), name, decimal precision, and active/inactive status; default rial protections apply. The default Iranian Rial (IRR) currency definition is currency-level protected: its code is immutable, its decimal precision remains zero, and its deactivation is prohibited, enforced server-authoritatively; this is distinct from individual rial account deactivation/reactivation, which remains governed by existing canonical account rules.
- **Petty cash account**: a holder- and currency-specific account with identity, status, authorized balance, and authorized ledger; one per user-and-currency.
- **Configuration audit record**: a read-only record of an authorized configuration change with timestamp, actor, entity, operation, explanation, previous value, and new value.
- **Change explanation**: a required, non-fabricated explanation accompanying a sensitive configuration change.
- **Holder / user identity**: the Nextcloud-authoritative identity of an account holder.

---

## 5. Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-014-001**: 100% of authorized navigation paths reach the correct destination for the user's existing entitlement — native Nextcloud Administration Settings for authorized Nextcloud administrators, and the existing authorized administrative operations in the main Pettycash application for internal Pettycash administrators; 0 unauthorized direct navigations or API requests to administration surfaces succeed or expose configuration data.
- **SC-014-002**: All seven administration sections render with working internal navigation; 0 broken section links.
- **SC-014-003**: 100% of cost center creations require both required managers; 0 creations succeed without both.
- **SC-014-004**: 100% of cost center edits prepopulate existing values; 0 edits accidentally clear existing manager or description values.
- **SC-014-005**: 100% of manager reassignments preserve historical decision attribution; 0 historical decisions are reattributed.
- **SC-014-006**: 100% of inactive, expired, or future-valid cost centers and expense types visible to administrators are not selectable in purchaser workflows.
- **SC-014-007**: 100% of finance assignment revocations preserve historical assignments; inactive-but-valid assignments are reactivated by updating the same record; ended assignments are reappointed as new assignments; 0 historical assignments are overwritten and 0 unintended duplicate effective assignments are created.
- **SC-014-008**: 100% of currency decimal-precision changes that would affect recorded amounts are blocked; 0 unauthorized precision changes succeed.
- **SC-014-009**: 100% of default rial account-level protections are preserved: administrators may deactivate individual rial accounts and reactivate eligible existing rial accounts, with account identity, financial movements, balances, and historical records preserved; 0 default rial account violations occur. This is distinct from the currency-level default IRR prohibition (SC-014-025).
- **SC-014-010**: 100% of multi-currency holders can have their accounts activated/deactivated with movements preserved; 0 unauthorized cross-owner account accesses through personal-account surfaces succeed; 0 authorized administrator-scoped directory accesses to another holder's account are wrongly denied.
- **SC-014-011**: Existing administrator and Finance Manager recharge behavior is unchanged; settlement behavior when an account becomes inactive is preserved.
- **SC-014-012**: Administrative counts reflect authoritative complete datasets beyond one result page; 0 page-limited counts are presented as system-wide totals.
- **SC-014-013**: Configuration audit filtering and authorized detail access work; 0 unauthorized audit detail disclosures occur.
- **SC-014-014**: Missing historical audit fields are shown as unavailable; 0 fabricated values appear.
- **SC-014-015**: Concurrent configuration updates lose no updates and leave no partial state; 0 failed mutations leave unintended state changes.
- **SC-014-016**: The workspace is fully usable in Persian RTL at desktop and mobile and in English LTR.
- **SC-014-017**: Light-theme and dark-theme states render correctly.
- **SC-014-018**: Unsaved-form-change protection triggers on every specified leaving event; 0 prompts occur on a pristine form.
- **SC-014-019**: Loading, empty, error, and forbidden states are all presented correctly.
- **SC-014-020**: The overview's attention items are informational only; 0 automatic changes to roles, accounts, or workflows are triggered.
- **SC-014-021**: 100% of currency creation and actual currency configuration changes require a non-empty change explanation; 0 currency changes succeed with a missing or whitespace-only explanation.
- **SC-014-022**: 100% of currency mutations are atomic with their configuration audit records; 0 currency mutations are finalized when audit recording fails.
- **SC-014-023**: 100% of future finance assignment edits target the exact record selected by its stable identity; 0 edits modify the currently effective assignment or create unintended duplicates; 0 future assignments grant effective Finance Manager permissions before their validity begins.
- **SC-014-024**: 100% of expense type edits and activations affect only the selected record; expense type titles are immutable; 0 reactivations succeed when another active type holds the same title; 0 historical transaction associations are altered.
- **SC-014-025**: 100% of default IRR currency-level protections hold: the IRR code is immutable, its decimal precision remains zero, and its deactivation is prohibited, enforced server-authoritatively with the administrative interface explaining restricted operations; 0 individual rial accounts are subject to the currency-level deactivation prohibition.
- **SC-014-026**: 100% of overview expiry attention items cover only cost centers and finance assignments within the fixed 30-day look-ahead window using authoritative date and validity semantics; 0 records without an expiry date generate warnings; 0 already expired records are misrepresented as approaching expiry; 0 automatic changes to assignments, accounts, cost centers, permissions, or workflows are triggered.

---

## 6. Assumptions and dependencies

- Feature ID 014 is the next available sequential identifier (specs 001–013 exist; no `014` directory existed before this batch), confirmed with the installed Spec Kit numbering rules.
- The existing Pettycash application services, domain rules, OCS contract, role-based visibility, configuration audit recording (`ConfigurationAuditService::record()`), and the existing assignment lifecycle (upsert/revocation) are reused; no API, database, or permission change is required or authorized by this documentation-only mission. The approved future currency contract amendment (D-014-08) and any necessary administrator-scoped read contracts may be addressed in subsequent authorized planning; no contract or database change is made now.
- Nextcloud remains authoritative for user identity, authentication, and platform administration; Nextcloud-compatible user selection is used for administrator user selection.
- Existing legitimate administrator access is preserved; access to native Nextcloud Administration Settings is not equivalent to all Pettycash administrator entitlements (GAP-08 resolved by D-014-07).
- The existing funding/recharge capability in the main application is unchanged; the administration workspace may only link to it.
- "Authorized" means existing role- and scope-based visibility enforced server-side; this feature widens no visibility.
- No application tests, builds, runtime probes, browser tests, or implementation occur in this specification-only batch.
- Technical integration classes and frontend entry points for native Nextcloud administration belong to a subsequent technical plan and are out of scope here.
- Feature 004 navigation amendment (FR-001–FR-007) is applied to `specs/004-in-app-navigation/spec.md` in this mission; no router source, route registration, or application navigation component is modified.
- Feature 001 FR-013 is amended only for the default IRR currency-level protection (D-014-12); no account-level deactivation prohibition is applied to individual rial accounts.

---

## 7. Cross-feature requirement traceability and consistency

### 7.1 Traceability matrix (new → established)

| New requirement group | Story | Established requirements preserved / referenced |
|-----------------------|-------|--------------------------------------------------|
| FR-014-001–012 (native workspace) | US1 | 002 FR-001–005 (platform administrator recognition, role compatibility); 004 FR-001–007 (navigation, authorization separation, RTL responsiveness) |
| FR-014-020–033 (cost centers) | US2 | 001 FR-010–017 (configuration, assignments); FR-055–057 (audit) |
| FR-014-040–048 (finance managers) | US3 | 001 FR-010–017; existing FinanceAssignmentService upsert/revocation semantics |
| FR-014-050–060 (expense types) | US4 | 001 FR-010–017; receipt validation and correction/resubmission rules |
| FR-014-061–072 (currencies) | US5 | 001 FR-010–017, FR-017 (change explanation); default rial protections; decimal precision restriction |
| FR-014-080–095 (accounts) | US6 | 001 FR-010–017, FR-040–042 (posting/atomicity); 008 FR-008-039–046 (recharge); 011 FR-011-001–012 (settlement protection) |
| FR-014-100–110 (configuration audit) | US7 | 001 FR-055–057 (audit visibility, separation, retention); ConfigurationAuditService::record() |
| FR-014-111–115 (overview) | US8 | 001 FR-065 (reporting); no financial analytics introduced |
| FR-014-200–205 (cross-cutting) | All | Constitution Principles II–V; 001 FR-001–009 (roles/authorization), FR-040–042 (posting/atomicity) |
| Feature 003 (app-menu entry) | n/a | 003 FR-001–FR-004 (app-menu navigation); no material dependency — Feature 014's administration entry is a separate Nextcloud Administration Settings entry; Feature 003's menu entry points to the main app page and is unaffected. |
| Feature 005 (purchaser UI redesign) | US2, US4, US6 | 005 purchaser configuration selector and navigation protections; 014 FR-014-031/FR-014-060 preserve exclusion of inactive or invalid cost centers and expense types from purchaser selection; FR-014-200–205 confirm no entitlement widening. |
| Feature 012 (returned transaction management) | US2, US5, US6 | 012 correction and historical revision protections; 014 FR-014-033 (historical assignment and decision attribution preserved), FR-014-204 (no physical deletion), FR-014-069 (decimal precision restrictions protect recorded amounts); administrative configuration changes do not reopen the Feature 012 correction workflow. |

### 7.2 Consistency findings

- **No confirmed conflict** with Features 001, 002, 008, 011, or 013 was found. A known navigation requirement conflict with Feature 004 (GAP-07, cross-feature conflict) is acknowledged: the destination change to Nextcloud Administration Settings is architecturally approved, but the canonical Feature 004 amendment remains pending and is not resolved in this specification. The new requirements are additive and reuse existing behavior; they do not supersede any established requirement.
- The administration entry is additive within Nextcloud Administration Settings and does not replace the main Pettycash application; financial operations, review workflows, and business reporting remain in the main application (D-014-01, D-014-04).
- No physical deletion, destructive maintenance, custom roles, custom permissions, approval limits, currency conversion, or direct balance editing is introduced (D-014-03, §10 exclusions).
- The distinction between configuration audit and transaction audit is preserved; the canonical configuration audit stream is reused (D-014-05).
- The overview is configuration-only; business workflow monitoring, financial analytics, transaction processing, and review queues remain outside (D-014-06).

### 7.3 Required amendments

- **Feature 004 (`specs/004-in-app-navigation`)**: Moving configuration into Nextcloud Administration Settings affects existing navigation and direct-route requirements (FR-001, FR-002, FR-004, FR-005) and authorization separation/RTL responsiveness (FR-006, FR-007). Feature 004 is amended in this mission (§7.3 of Feature 004's spec.md). Existing route names, paths, and direct-URL behavior are preserved; authorization-aware destination handling is added; navigation does not expand authorization. GAP-07 is classified as documentation conflict resolved, navigation implementation still pending.

  **Approved navigation behavior:**
  - Native configuration access for authorized Nextcloud administrators: the Petty Cash administration entry opens from Nextcloud Administration Settings; in-app administration navigation (Feature 004) targets the native destination for authorized Nextcloud administrators.
  - Preservation of authorized account operations for internal Pettycash administrators within the main application: an internal Pettycash Administrator assignment alone does not grant native Administration Settings access, but authorized dashboards, reports, account creation, account lifecycle operations, and funding remain available in the main application (D-014-07, FR-014-012, FR-014-205).
  - Preservation of existing authorized funding access: funding remains an operational function within the main application; the administration workspace may only link to it (FR-014-086, FR-014-205, D-014-04).
  - Preservation of administrative dashboards and reports: existing administrator and Finance Manager dashboards, reports, and review queues are unchanged (D-014-01, D-014-06).
  - Authorization-aware compatibility for existing administrative routes and bookmarks: existing route names, paths, and direct-URL behavior are preserved; links and bookmarks remain compatible with existing administration routes, and all requests remain server-authorized (FR-005, FR-006, FR-014-006, FR-014-200).
  - No unintended authorization expansion: navigation adds discoverability only; hidden links grant no access, shown links bypass no server-side role/scope check, and no new role or permission subsystem is introduced (FR-006, FR-014-201).

  **Amendment to Feature 004:** FR-001 and FR-002 are amended so the administration entry denotes the native Nextcloud Administration Settings workspace reachable by authorized Nextcloud administrators (in-app visibility gated to Nextcloud administrator status, not to an internal Pettycash Administrator assignment); FR-004 and FR-005 are confirmed as requiring preservation of existing routes and visible return paths; FR-006 and FR-007 are confirmed as requiring navigation to remain a non-authorization mechanism with RTL/LTR usability. Acceptance scenarios are updated accordingly. No router source, route registration, or application navigation component is modified.

- **Feature 001 (`specs/001-pettycash-v1-core`)**: FR-013 is amended only for the default IRR currency-level protection (D-014-12): the default Iranian Rial currency code is immutable, its decimal precision remains zero, and its deactivation is prohibited at the currency level, enforced server-authoritatively. Account-level rial deactivation/reactivation remains governed by existing canonical account rules and is not subject to the currency-level prohibition. Settlement, provisioning, funding, and financial posting rules are unchanged.

- No other existing specification requires amendment to admit this feature. Any future amendment that would change an established requirement must go through the constitution's change process and is out of scope for this batch.

### 7.4 Approved architecture decisions

The following architecture decisions govern this feature and remain in force:

- **D-014-01 (Additive administration workspace)**: The Petty Cash administration entry is additive within Nextcloud Administration Settings; it does not replace the main Pettycash application, and financial operations, review workflows, and business reporting remain in the main application (FR-014-001, FR-014-002).
- **D-014-02 (Nextcloud-compatible user selection)**: Nextcloud-compatible user selection MUST be used for cost center manager, senior manager, Finance Manager, and account holder selection instead of manual user identifier entry (FR-014-027, FR-014-049, FR-014-096).
- **D-014-03 (No destructive maintenance)**: No physical deletion of business entities or financial history; existing activation, deactivation, retirement, and validity mechanisms are used (FR-014-026, FR-014-092, FR-014-204).
- **D-014-04 (Funding stays in the main application)**: Account funding and recharge remain operational functions within the main Pettycash application; the administration workspace may only link to the existing authorized funding operation (FR-014-086, FR-014-205).
- **D-014-05 (Canonical configuration audit reuse)**: The existing `ConfigurationAuditService::record()` stream is reused; no competing audit subsystem is created and no audit records are duplicated (FR-014-100–110).
- **D-014-06 (Configuration-only overview)**: The overview is configuration-only; business workflow monitoring, financial analytics, transaction processing, and review queues remain outside (FR-014-111–115).
- **D-014-07 (Administrative Authority Separation)**: Access to native Nextcloud Administration Settings is restricted to authorized Nextcloud system administrators; a Pettycash internal Administrator assignment does not automatically grant it; existing legitimate internal Administrator capabilities remain available in the main application; neither platform Administrator status nor internal Administrator assignment alone grants transaction authority beyond existing canonical authorization rules; server-authoritative authorization remains mandatory (FR-014-012, FR-014-200–205).
- **D-014-08 (Mandatory Currency Change Explanation)**: Currency creation and actual currency configuration changes (editing supported attributes, activation, deactivation) require a meaningful, non-empty, server-authoritative change explanation recorded atomically in the existing configuration audit stream; if audit recording fails the mutation is not finalized; historical records without explanations remain unchanged and are presented honestly; the future currency contract amendment is approved in principle, API contract changes remain outside this mission (FR-014-071, FR-014-072).
- **D-014-09 (Finance Assignment Lifecycle Preservation)**: Preserve the existing Finance Manager assignment lifecycle. An inactive assignment whose validity period still permits reactivation is reactivated by updating the same assignment; an ended assignment is preserved historically and reappointment creates a new assignment; historical ended assignments are not overwritten; historical transaction decisions and actor attribution remain unchanged; existing assignment audit records remain preserved; reappointment does not create unintended duplicate effective assignments; existing shared Finance review queue behavior remains unchanged (FR-014-042, FR-014-045, US3 scenario 3, SC-014-007). Distinct inactive, expired, ended, current, and future-valid assignments according to canonical semantics. No replacement assignment lifecycle is introduced.
- **D-014-10 (Stable-Identity Administration of Future Assignments)**: Finance Manager assignments with future validity support authorized administrative editing by stable existing identity. Administrative modification targets the exact assignment selected by the administrator using its stable existing identity; editing a future assignment does not modify the currently effective assignment or create unintended duplicates; existing validity and authorization rules remain authoritative; modification preserves required audit explanations and historical records; future assignments do not grant effective Finance Manager permissions before validity begins (FR-014-073–076, US3 acceptance scenarios 5–8, SC-014-023). Independently testable functional requirements and acceptance scenarios are added. No new database identifiers or migrations are prescribed; any necessary future contract extension is recorded as a planning dependency. No contract or implementation change is made in this mission.
- **D-014-11 (Stable Expense Type Identity)**: Administrative operations on expense types identify the exact existing expense type record rather than relying solely on its display title. Existing expense type identities are preserved; titles remain immutable after creation; historical records remain preserved; inactive types remain visible to authorized administrators; permitted reuse of a title after an earlier type with that title becomes inactive is preserved; reactivation is refused when another active type already holds the same title under existing canonical title-comparison rules; editing and activation affect only the selected record; historical transaction associations remain unchanged; historical audit records lacking an unambiguous entity identity are not assigned to a specific expense type by inference (FR-014-053–060, US4, GAP-03 documentation-resolved, SC-014-024). Stable-identity administrative operations are documented as a future requirement without modifying the API contract or database schema.
- **D-014-12 (Default Rial Currency Protection)**: Distinguish the default Iranian Rial currency definition from an individual user's rial-denominated account. Currency level: the default IRR currency code is immutable, its decimal precision remains zero, and its deactivation is prohibited, enforced server-authoritatively; the administrative interface explains restricted operations. Account level: administrators may deactivate individual rial accounts and reactivate eligible existing rial accounts per existing canonical rules; account identity, movements, balances, and history are preserved; inactive default-account protections remain in force; no direct balance editing or physical account deletion is introduced (FR-014-068, FR-014-077–079, US5, Feature 001 FR-013 amendment, SC-014-009, SC-014-025). Settlement, provisioning, funding, and financial posting rules are unchanged.
- **D-014-13 (Configuration Expiry Attention Window)**: The configuration overview includes informational expiry attention items using a fixed 30-calendar-day look-ahead window. Currently relevant cost centers and Finance Manager assignments approaching the end of their validity within the approved window are identified using authoritative application date and validity semantics; records without an expiry date do not generate warnings; already expired records are not misrepresented as approaching expiry; attention items are informational only and may navigate to authorized administrative details; no automatic changes to assignments, accounts, cost centers, permissions, or workflows occur; no configurable warning-window settings page is introduced (FR-014-112, FR-014-114, US8 scenario 4, SC-014-026). The approved 30-day window is no longer described as an unresolved design assumption.

---

## 8. Configuration audit requirements

- A centralized, read-only Configuration Audit workspace is provided (US7).
- It reuses the canonical configuration audit stream (`ConfigurationAuditService::record()`); no audit records are duplicated and no competing audit subsystem is created (D-014-05).
- Records cover cost centers, cost center and senior manager assignments, finance assignments, expense types, currencies, petty cash account creation and lifecycle changes, and other existing applicable configuration events.
- Each record shows timestamp, actor identity, entity type, entity identity, operation, explanation, previous value, and new value where the authoritative record provides them.
- Date-range, entity, actor, and operation filtering, search, pagination, and entity-specific configuration history are provided.
- The distinction between configuration audit and transaction audit is preserved; existing audit visibility and retention requirements are preserved.
- Missing historical information is shown as honestly unavailable; no historical events are reconstructed or invented; no sensitive unrelated audit payloads or technical logs are exposed.
- Audit export is out of initial scope unless separately approved.

---

## 9. Accessibility and localization requirements

- Persian RTL and English LTR interfaces are supported across all seven sections, including Overview.
- Responsive desktop and mobile layouts are supported.
- Keyboard navigation and accessible controls are provided; focus is visible.
- Meaning is conveyed through text and indicators rather than color alone.
- Light and dark theme states render correctly.
- Localization is consistent with the approved UI library and existing approved purchaser/reviewer layouts outside this scope.

---

## 10. Technical gap classification and clarification summary

The following ten technical gaps are recorded separately from the functional requirements and classified as one of: Already supported, New requirement, Existing requirement defect, Contract gap, Cross-feature conflict, or Product clarification. No gap is implemented or silently resolved here; suspected existing defects remain candidates for the dedicated Spec Kit bug workflow until independently assessed.

| Gap | Summary | Classification |
|-----|---------|----------------|
| GAP-01 | Cost center listing returns active centers valid on the requested date; administrative visibility needs the full authorized lifecycle. | New requirement |
| GAP-02 | Cost center editing initializes manager fields and description with empty values; assess against canonical update requirements. | Existing requirement defect |
| GAP-03 | Expense type listing returns active types; title-based update behavior needs assessment for inactive type reactivation. | Contract gap — documentation resolved by D-014-11 (Stable Expense Type Identity): administrative operations identify the exact existing expense type record by stable identity rather than solely by display title; titles immutable; inactive types remain visible to administrators; permitted title reuse after inactivation preserved; reactivation refused when another active type holds the same title; historical associations unchanged; audit records lacking unambiguous entity identity are not assigned to an expense type by inference. Stable-identity administrative operations are documented as a future requirement; API contract and database schema unchanged. Not implemented. |
| GAP-04 | Currency listing returns active currencies only; administrative visibility needs inactive currencies. | New requirement |
| GAP-05 | Personal account listing is restricted to the authenticated owner; an administrator-scoped directory is needed without weakening ownership authorization. | New requirement |
| GAP-06 | The configuration audit workspace needs a suitable authorized read surface over existing configuration audit records. | New requirement |
| GAP-07 | Moving configuration into Nextcloud Administration Settings affects existing navigation and direct-route requirements in Feature 004. | Cross-feature conflict — documentation conflict resolved by the Feature 004 amendment applied to `specs/004-in-app-navigation/spec.md` (FR-001–FR-007). Navigation implementation still pending; no router source, route registration, or application navigation component is modified. |
| GAP-08 | Pettycash administrator assignments and native Nextcloud administrator access may not be equivalent; preserve legitimate access and identify any required owner decision. | Product clarification — resolved by D-014-07 (Administrative Authority Separation). Technically unimplemented. |
| GAP-09 | Currency mutation contracts do not expose the same change explanation input as other configuration operations; assess consistency with FR-017. | Contract gap — resolved directionally by D-014-08 (Mandatory Currency Change Explanation). The future currency contract amendment is approved in principle; API contract changes and implementation remain future planned work. Unimplemented. |
| GAP-10 | Administrative overview counts and attention indicators need authoritative data definitions and complete aggregation. | New requirement — documentation resolved by D-014-13 (Configuration Expiry Attention Window): the fixed 30-calendar-day look-ahead window is an approved product rule, not an unresolved design assumption; records without an expiry date do not generate warnings; already expired records are not misrepresented as approaching expiry; attention items are informational only. Configuration-only overview scope preserved; not implemented. |

### Clarification markers

Both material product decisions previously marked `[NEEDS CLARIFICATION]` are resolved by owner decision:

1. **FR-014-012 (GAP-08)**: Resolved by D-014-07 (Administrative Authority Separation). Access to native Nextcloud Administration Settings is restricted to authorized Nextcloud system administrators; an internal Pettycash Administrator assignment does not automatically grant it; existing internal Administrator capabilities remain available in the main application.
2. **FR-014-071 (GAP-09)**: Resolved directionally by D-014-08 (Mandatory Currency Change Explanation). The currency write contract must accept a meaningful, non-empty change explanation for currency creation and actual currency changes (editing, activation, deactivation); whitespace-only explanations are invalid; validation is server-authoritative; the explanation is recorded atomically in the existing configuration audit stream; the future currency contract amendment is approved in principle, API contract changes remain outside this mission.

Product clarification resolution is distinguished from technical implementation completion: neither gap is implemented here. No `[NEEDS CLARIFICATION]` markers remain.

---

## 11. Exclusions

The following are outside Feature 014:

- Independent role management workspace.
- Custom role definitions.
- New permission management subsystem.
- Independent workflow monitoring center.
- Business report redesign.
- Transaction review or approval from administration settings.
- Financial rule changes.
- Settlement redesign.
- Currency conversion.
- Direct balance editing.
- Physical deletion of business entities.
- Production reset or seed functionality.
- User or group administration that duplicates Nextcloud.
- Technical server log management.
- Audit history modification or deletion.
- Audit export (initial scope; only if separately approved).
- No change to existing feature specifications.

---

## 12. Boundary and stop condition

**Authorized writes for this batch (documentation only):**
- `specs/014-nextcloud-admin-settings/spec.md` (this file).
- `specs/014-nextcloud-admin-settings/checklists/requirements.md` (specification quality checklist).
- `specs/004-in-app-navigation/spec.md` (Feature 004 navigation amendment, FR-001–FR-007, GAP-07 relationship).
- `specs/001-pettycash-v1-core/spec.md`, limited strictly to the default IRR currency-level protection in FR-013 (D-014-12); no account-level deactivation prohibition applied to individual rial accounts.

**Stop condition:** Stop after the documentation alignment and validation. Do not proceed to technical planning, tasks, implementation, or Git commit. No application source changes, test changes, builds, or runtime mutations occur in this batch. All existing uncommitted work is preserved.

---
