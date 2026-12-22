# PettyCash Constitution

<!--
Sync Impact Report — Constitution amendment v1.4.0 → v2.0.0 (2026-12-22)

- Version change: 1.4.0 → 2.0.0 (MAJOR: redefines the previously mandatory database migration-management governance rule and adds a binding pre-production principle).
- Ratified: 2026-09-19 (preserved).
- Last Amended: 2026-12-22.
- Approval authority: Product Owner (2026-12-22).
- Modified sections:
  * Added Principle IX — Pre-Production Database Schema Management (sections IX.A–IX.F).
  * Principle I — Specification Before Implementation (pre-production baseline changes still require spec/plan/task).
  * Principle II — Preserve Contracts and Existing Behavior (forward-safe migration/history rules scoped to released data; pre-production baseline per IX).
  * Principle III — Nextcloud-Native, Boundary-Conscious Architecture (declared compatibility targets unchanged; PettyCash development schema isolated from Nextcloud platform migrations per IX.D).
  * Principle V — Verified and Documented Delivery (documentation of pre-production baseline changes; production release gate IX.F).
  * Architecture and Quality Constraints (destructive-migration/history-rewrite prohibition scoped to released schemas; pre-production baseline consolidation exempt per IX).
  * Delivery and Change Management (pre-production baseline management is an approved exception; compatibility targets unchanged).
  * Governance compliance checks (constitution compliance review includes Principle IX; exception expires at production release gate).
- Added sections: Principle IX.
- Removed sections: none.
- Follow-up TODOs: Specification synchronization (FR-081 and related artifacts) identified but NOT executed — this amendment's write boundary is limited to `.specify/memory/constitution.md`. The precise required amendments to specs/plans/tasks/AGENTS.md are reported in the completion summary and remain outstanding, separate authorized work.
-->
## Core Principles

### I. Specification Before Implementation

Every material feature or behavior change MUST begin with a specification that states the user
outcome, scope, acceptance criteria, affected roles, and relevant business rules. Significant work
MUST proceed in the order specification, plan, tasks, then implementation. Plans MUST resolve or
explicitly defer architecture, data-model, workflow, API, migration, security, and testing
decisions. Implementations MUST remain traceable to approved tasks and acceptance criteria.

The constitution and feature specifications under `specs/` govern delivery. Existing requirements
under `DOC/Requirements/` are the current business-domain baseline and MUST be consulted when
writing or changing a specification. Because those documents contain draft and open decisions,
ambiguities MUST be made explicit in the feature specification rather than silently resolved in
code. Changes to business processes, rules, roles, or lifecycle states MUST first be recorded and
reviewed in the applicable requirements or specification artifact.
Database baseline changes during pre-production are governed by Principle IX and MUST still be captured in the governing specification, plan, and task before being applied to the development schema.

Rationale: the project is intentionally at the skeleton stage; premature implementation would
turn unresolved business and architecture decisions into accidental contracts.

### II. Preserve Contracts and Existing Behavior

Changes MUST preserve existing behavior, data meaning, and public contracts unless an approved
specification explicitly authorizes a change and provides a compatibility or migration plan. The
application identity `pettycash`, PHP namespace `OCA\PettyCash`, Nextcloud application boundary,
supported runtime baseline, and documented business invariants MUST NOT change incidentally.

Refactoring MUST be behavior-preserving and MUST include evidence appropriate to the risk. Data
migrations MUST be forward-safe, preserve historical records, and define rollback or recovery
steps before execution. The legacy backup is a reference for migration analysis only and MUST NOT
be treated as the architecture or implementation base for V1. Shared Nextcloud infrastructure,
Docker volumes, other applications, and unrelated projects MUST NOT be deleted or modified as a
side effect of PettyCash work.
This principle's forward-safe migration and history-preservation obligations apply to released operational data. During pre-production, the canonical PettyCash database baseline MAY be amended or consolidated directly per Principle IX without preserving upgrade paths between unpublished development versions, and without modifying Nextcloud core schema, Nextcloud core migration records, or unrelated application data.

Rationale: PettyCash operates inside an existing Nextcloud environment and manages financial and
historical information for which silent contract or data changes are unacceptable.

### III. Nextcloud-Native, Boundary-Conscious Architecture

PettyCash MUST remain a Nextcloud application compatible with the declared Nextcloud 34.x and PHP
8.2+ baseline. Any change to a declared compatibility target MUST be recorded as an entry in the
**Approved Compatibility Change** register before it is relied upon, and MUST satisfy that entry's
approval, impact-analysis, migration, and compatibility-verification conditions; a plan asserting
that a change "narrows" or "supersedes" a declared target is not by itself an approval. Backend
code MUST remain within the `OCA\PettyCash` PSR-4 boundary. Browser-facing functionality MUST use
the established Vue 3 and TypeScript direction and MUST preserve the Persian RTL, responsive user
experience required for V1. Compatibility with every declared V1 database backend (`mysql`, `pgsql`,
`sqlite`, per the compatibility-targets list and ACC-002) MUST be retained through
Nextcloud-supported database and migration mechanisms; MariaDB is the local development backend
only and is not itself a declared target. Pre-production management of the PettyCash-owned development database baseline is governed by Principle IX; it does not alter the declared V1 database compatibility targets (ACC-001, ACC-002) and does not authorize modification of Nextcloud core schema, Nextcloud core migrations, or migration records of unrelated applications (Principle IX.D). Application code MUST NOT depend on
environment-specific credentials or direct container access.

Nextcloud facilities MUST remain authoritative for authentication, user identity, file access,
security controls, and technical logging. PettyCash MUST NOT introduce a parallel authentication
system, an independent technical-log subsystem, or unmanaged document storage. Domain modules
MUST keep business rules, persistence, transport, and presentation concerns separable so they can
be tested and changed without bypassing access control or workflow rules. Detailed internal
architecture, schemas, APIs, and component structures MUST be decided in feature plans, not
assumed from the skeleton or legacy application.

Rationale: using platform services preserves compatibility and security while separation of
concerns keeps still-open architecture decisions reversible. The PHP floor is stated as 8.2+
because that is the minimum the declared Nextcloud 34 platform itself requires, not because
PettyCash chose a narrower range; see ACC-001 for the evidence and approval.

### IV. Domain Integrity, Security, and Auditability

The expense transaction is the primary decision unit; an expense sheet groups transactions and
derives its state from them. Implementations MUST enforce workflow transitions, role and scope
authorization, ownership, required evidence, and financial effects on the server side regardless
of client behavior. Sensitive multi-record operations MUST be atomic: they complete fully or leave
no partial business-state change.

After formal submission, corrections MUST create a new transaction revision; prior revisions and
decisions MUST remain intact. Business audit records MUST be append-only, non-editable, and
non-deletable, including for administrators, and MUST remain distinct from technical logs.
Historical actor identity and role-at-event MUST survive account disablement or deletion. Document
and export access MUST follow transaction visibility and MUST not expose data beyond the caller's
role and responsibility scope. Any deliberate change to these invariants requires a constitution
amendment in addition to a feature specification and migration plan.

Rationale: financial workflow correctness depends on authorization, immutable history, and
reconstructable decisions rather than only on the current record state.

### V. Verified and Documented Delivery

Every change MUST define verification before implementation and MUST produce evidence that the
acceptance criteria pass. Deterministic business rules and pure domain logic MUST have automated
unit tests when introduced. Workflow transitions, permissions, persistence, revisions, audit
records, migrations, and Nextcloud integration boundaries MUST have automated integration tests
when a suitable harness exists. A plan that temporarily relies on manual verification MUST state
why automation is not yet feasible, list repeatable test steps, and create follow-up work for
the missing coverage.

Verification MUST be risk-based. Implementation slices MUST run focused checks as they are built.
Before owner review, a visual change MUST produce the minimal browser evidence needed for the
approval decision; the comprehensive regression run belongs after approval or at a required
milestone gate. Risk-based sequencing MUST NOT defer or weaken mandatory focused safety tests for
financial logic, authorization, destructive operations, persistence, or security. Those safety
tests are part of the implementation slice, not the post-approval regression pass.

V1 acceptance MUST also include documented functional checks for the complete affected workflow.
UI changes MUST be checked in official Google Chrome at desktop and mobile viewports, including
Persian RTL layout. All Playwright browser tests MUST run in official Google Chrome using the
`chrome` channel (`{ browserName: 'chromium', channel: 'chrome' }`); bundled Chromium, Firefox,
WebKit, and Edge MUST NOT be used, and no silent browser fallback is permitted. Desktop and mobile
emulation MUST both use Google Chrome. If Google Chrome is unavailable, browser verification MUST
stop and the blocker MUST be reported; substituting another engine is prohibited. Fixes MUST
include a regression test or a repeatable regression procedure. Documentation, requirements,
specs, plans, task status, operational notes, and migration instructions MUST be updated in the
same change whenever their claims are affected.
Pre-production PettyCash database baseline changes made under Principle IX MUST have their migration instructions, operational notes, and schema documentation updated in the same change, and the production release gate in Principle IX.F MUST be satisfied before the first operational release.

Rationale: the current requirements identify manual functional testing as the V1 baseline, while
repeatable automation is necessary as executable business behavior is added. A single, explicitly
named browser engine makes automated evidence reproducible and prevents a passing run on an
unapproved engine from being mistaken for the required check. Separating minimal pre-approval
evidence from post-approval regression keeps review cheap without weakening safety coverage.

### VI. Small, Independently Reviewable Task Slices

Every implementation task MUST be narrow enough to be reviewed independently and MUST produce one
meaningful deliverable per execution slice. Tasks SHOULD represent approximately 30-60 minutes of
focused work where practical; a task that cannot be split into such a slice MUST state why in the
plan. A slice MUST NOT be expanded during execution to absorb unrelated work. Execution runs MUST
NOT automatically execute an entire backlog, a whole phase, or every remaining task; they MUST stop
at the authorized slice boundary.

Splitting MUST NOT separate a mandatory safety test from the change it protects, and MUST NOT split
an atomic financial or persistence operation into independently shippable halves. A small slice is a
review unit, not permission to weaken atomicity, authorization, or audit coverage.

Rationale: small slices make review evidence traceable and keep a failed assumption cheap to
reverse. Automatic backlog execution turns a review gate into a batch release and hides which change
produced which result.

### VII. Early Owner Approval and Explicit Stop Gates

The mandatory delivery sequence is:

`Small Task -> Minimal Risk-Based Verification -> Owner Review -> Approval -> Comprehensive Verification -> Closure`

No slice may skip owner review, and approval MUST be explicit and recorded in the task ledger with
its gate identifier, date, and authorized scope. For visual changes, owner approval MUST be obtained
before expensive browser matrices and comprehensive regression; the minimal focused browser evidence
needed for the decision is produced first. Mandatory focused safety tests for financial logic,
authorization, destructive operations, persistence, and security MUST NOT be deferred to the
post-approval phase; only broad regression may follow approval.

Execution MUST stop after each authorized review slice. A passing test suite is not visual approval.
Work whose visual result has not been approved MUST NOT be marked fully accepted or complete, and
the next task MUST NOT start without authorization even when the current task is green. Silence, an
unreviewed screenshot, or an automated pass MUST NOT be treated as approval.

Rationale: the expensive verification steps are only worth running on a direction the owner has
accepted. Explicit stop gates prevent a green test run from becoming an implicit release decision.

### VIII. Project-Local Visual Evidence

All generated review screenshots MUST be stored under `artifacts/visual-review/`, organized by task
and review iteration (for example `artifacts/visual-review/<task-id>/<iteration>/`). The canonical
evidence location MUST be inside the repository; external temporary directories, including `/tmp`,
MUST NOT be used as canonical evidence storage. Evidence MUST be preserved until the owner review is
recorded, and the completion report MUST cite exact repository-relative screenshot paths.

The visual-evidence tree MUST be excluded from Git and from OCI semantic indexing. Existing OCI
generated-asset exclusions (`js/**` and `css/**`) MUST be preserved. Excluding generated evidence
MUST NOT exclude the task ledger, specification, or report that cites it. Adding an exclusion MUST
NOT trigger a forced reindex or a rebuild of the semantic index.

Rationale: evidence that lives only in a temporary directory disappears before review and cannot be
audited with the change. Keeping it project-local while excluding it from Git and indexing preserves
reviewability without polluting the repository or the semantic index.

### IX. Pre-Production Database Schema Management

PettyCash is currently an unreleased application with no production deployments. Until the first operational release, the project MUST prioritize a clean, reproducible database baseline over maintaining incremental upgrade paths between unpublished development versions.

The following rules are binding:

**A. Development schema changes**

- New incremental PettyCash migrations MUST NOT be created merely to preserve compatibility with an unpublished development schema.
- Approved schema changes MUST update the canonical baseline schema definition directly.
- Corresponding changes MAY be applied directly to the authorized PettyCash development database.
- Direct database changes MUST be explicitly scoped, documented, reproducible, and approved within the relevant implementation task.
- The live development schema and repository baseline MUST remain consistent.
- Direct development database operations MUST NOT become a runtime application dependency.

**B. Clean installation**

- PettyCash MUST remain installable from scratch using the standard Nextcloud application installation mechanism.
- Existing baseline migration classes MAY be amended or consolidated during pre-production development.
- Clean installation MUST produce the complete current schema, including tables, columns, indexes, constraints, and required initialization data.
- Compatibility with discarded, unpublished PettyCash schemas is not required.
- Existing declared database compatibility targets MUST remain unchanged.

**C. Development data and recovery**

- Development test data MAY be reset or regenerated when explicitly authorized by the owner.
- Destructive operations MUST have a documented scope and recovery procedure.
- A recoverable backup MUST exist before destructive or materially risky database operations.
- Direct schema changes MUST respect the configured Nextcloud table prefix.
- Agents MUST NOT fabricate financial records, historical decisions, audit events, or evidence history to compensate for missing data.
- Application-level financial, authorization, workflow, and audit invariants remain binding.

**D. Nextcloud isolation**

This policy applies exclusively to PettyCash-owned development database structures and explicitly authorized PettyCash test data.

It MUST NOT be interpreted as permission to:

- Modify Nextcloud core schema directly.
- Disable or bypass Nextcloud core migrations.
- Modify migration records belonging to Nextcloud core or unrelated applications.
- Mark unverified platform migrations as executed.
- Delete shared databases, Docker volumes, or unrelated application data.
- Bypass standard Nextcloud installation, security, or upgrade mechanisms.

Any explicitly authorized PettyCash migration-state reset MUST be restricted to the PettyCash application ID.

**E. Development version management**

Application version numbers MUST NOT be increased merely to force execution of routine development schema changes.

Any application version change MUST be intentional and consistent with the installed application state and standard Nextcloud version-management mechanisms.

**F. Production release gate**

Before the first operational release, or before accepting non-disposable operational data, whichever occurs first:

- The canonical database baseline MUST be finalized and verified.
- Clean installation MUST be verified against the declared compatibility targets.
- The production migration strategy MUST be documented and approved.
- Recovery and backup procedures MUST be established.
- The pre-production schema-management exception MUST expire.

After that gate, released schemas MUST NOT be rewritten to avoid migrations. Subsequent structural changes MUST use controlled, versioned, forward-safe migrations with appropriate compatibility, data-preservation, recovery, and verification procedures.

Rationale: Maintaining incremental upgrade paths between disposable development versions creates unnecessary complexity without protecting operational data. A reproducible baseline and controlled development schema changes provide a simpler development process while preserving installation integrity and preparing the application for production-grade migration management.

## Architecture and Quality Constraints

- The repository's current skeleton is the starting architecture: Nextcloud app metadata and
  routes in `appinfo/`, PHP application code in `lib/`, TypeScript in `js/`, and styles in `css/`.
  New top-level layers or frameworks require justification in the approved plan.
- Compatibility targets are Nextcloud 34.x, PHP 8.2+, and TypeScript 5; the browser application uses
  Vue 3; and the supported database backends are the Nextcloud types `mysql`, `pgsql` and `sqlite`.
  PHP 8.2 is set by ACC-001 and the database set by ACC-002; neither is a PettyCash preference, and
  both were established by verification against the platform rather than by choice. A change to any
  target in this list MUST first be recorded in the register below and MUST NOT be applied only by
  editing `plan.md`. Declaring a backend in `appinfo/info.xml` is a **stated intent**; it becomes a
  verified target only when the owning entry's verification plan has actually been executed and its
  result recorded.
- Application identifiers and namespaces MUST be consistent across metadata, routes, dependency
  injection, PHP autoloading, assets, migrations, and tests.
- Authentication, authorization, input validation, and business invariants MUST be enforced at
  trusted backend boundaries. Client-side checks are usability aids and MUST NOT be the only
  enforcement.
- Database and workflow changes MUST preserve revision, audit, and historical-reference integrity.
  Destructive migrations and history rewriting are prohibited.
  During pre-production, the canonical PettyCash database baseline MAY be amended or consolidated directly per Principle IX without preserving upgrade paths between unpublished development versions; this exemption applies only to PettyCash-owned development schema, does not weaken the prohibition on destructive migrations or history rewriting of released schemas, and does not change the declared compatibility targets.
- Technical errors MUST use standard Nextcloud logging. Business audit events MUST use the domain
  audit model and MUST NOT include secrets or rely on technical logs as the historical record.
- The UI MUST remain usable in Persian RTL on desktop and mobile and MUST be structured so future
  localization is possible without embedding translatable text in domain or persistence logic.
- Designs MUST target the documented V1 scale of fewer than 100 active users and fewer than
  10,000 expense transactions per year without introducing speculative distributed systems or
  services. Added complexity MUST be justified by a measured or specified requirement.
- Browser automation used as required evidence MUST run on official Google Chrome through the
  Playwright `chrome` channel. Bundled Chromium, Firefox, WebKit, Edge, and silent fallback are
  prohibited for required evidence; a missing Chrome installation is a blocker to report.
- Generated visual-review evidence under `artifacts/visual-review/` MUST be Git-ignored and
  OCI-excluded. `.opencode/codebase-index.json` MUST retain the existing `js/**` and `css/**`
  exclusions and MUST add the visual-evidence tree; it MUST NOT be regenerated or force-reindexed
  merely to apply the exclusion.

### Approved Compatibility Change

Every approved change to a compatibility target is recorded here as an `ACC-NNN` entry. The
register is the authoritative record of which compatibility decisions are approved, on what
evidence, and what remains owed. An entry is binding on all specifications, plans, and tasks; a
plan or task that contradicts an entry is non-conformant, and a plan or task that merely *asserts*
a change is approved without an entry is non-conformant.

Each entry MUST record, at minimum: the old and new target, the approval date and approving role,
the evidence basis that made the change necessary, an impact analysis, a migration path, and a
compatibility verification plan. An entry MAY record follow-up work that the approval does not
itself discharge; such work is a plan-side deliverable and its absence does not make the approved
target provisional, but it MUST remain tracked until closed.

Rationale: a compatibility target that can be moved by editing a plan is not a governance
constraint. Recording the decision, its evidence, and its approval separately is what makes a
narrowing reviewable instead of self-certifying.

#### ACC-001 -- PHP runtime floor 8.1 -> 8.2

- **Old target**: PHP 8.1+ (declared in Principle III and in the compatibility-targets list).
- **New target**: PHP 8.2+.
- **Approved**: 2026-09-30, by the project maintainer.
- **Evidence basis** (verified against the pinned platform, not inferred):
  `nextcloud/ocp` `dev-stable34` declares `"php": "~8.2 || ~8.3 || ~8.4 || ~8.5"`, and Nextcloud 34
  core in the runtime declares `"php": "8.2"`. Every declared runtime and development dependency
  floors at 8.2 as well: `phpoffice/phpspreadsheet` `^8.2`, `tecnickcom/tc-lib-pdf` `^8.2`,
  `phpunit/phpunit` `>=8.2`. `composer.json` already requires `>=8.2 <8.6`.
- **Impact analysis**: PHP 8.1 was never a satisfiable runtime for this application. A PHP 8.1
  host could not load the declared Nextcloud 34 platform, so no conformant deployment, artifact,
  or test run of this constitution ever required it. The 8.1 declaration was stale text inherited
  from the skeleton, and it was **inconsistent with this same constitution's Nextcloud-34
  requirement**, which is the defect this entry corrects. Because 8.1 was already impossible, the
  change withdraws no working support: it removes a claim that could not be honoured. Blast radius
  is confined to documentation and declared metadata; no stored data, schema, migration,
  identifier, or contract is affected, so Principles II and IV are untouched. The repository
  requires `>=8.2 <8.6`; the upper bound is unchanged by this entry.
- **Migration path**: none is required, because no conformant environment needs to move and no
  persisted state changes. Deployments must already satisfy 8.2 to run Nextcloud 34. `composer.json`
  is the enforcing declaration; whether `appinfo/info.xml` can also carry the floor is unverified.
- **Compatibility verification plan**: the floor is verified by three independent signals, all of
  which MUST hold for a change to be considered verified: (1) the platform's own requirement --
  `nextcloud/ocp` `dev-stable34` and Nextcloud 34 core -- floors at 8.2; (2) the dependency closure
  resolves under `"php": ">=8.2 <8.6"` with `composer install` succeeding; (3) the PHPUnit and
  contract suites execute green on the declared runtime. Signal (3) is the container runtime,
  because PHP is a container-only execution environment in this project; a PHP version observed on
  a development host MUST NOT be used as evidence. Verification results are recorded per change in
  the task report, not asserted by the plan.
- **Outstanding, tracked as plan-side follow-up** (does not make 8.2 provisional): `plan.md`'s
  Constitution Check currently passes this change on the reasoning that raising the floor "narrows
  rather than replaces" the 8.1+ declaration. That reasoning is superseded by this entry and MUST
  be corrected in `plan.md`.

#### ACC-002 -- Database target MariaDB -> `mysql` / `pgsql` / `sqlite`

- **Old registered target**: "MariaDB" -- a single concrete engine, named in the
  compatibility-targets list without a declared Nextcloud database type. It was under-specified
  in kind, because MariaDB is not itself a Nextcloud `<database>` type (the type covering MariaDB
  is `mysql`), and over-narrow in scope, because it excluded two backend families the platform
  documents as supported.
- **New target**: the Nextcloud database types `mysql` (MySQL 8.0/8.4 and MariaDB 10.6/10.11/11.4/
  11.8), `pgsql` (PostgreSQL 14/15/16/17/18), and `sqlite` (SQLite 3.24+, declared for compatibility
  verification rather than as a production recommendation). Oracle/`oci` is explicitly **outside**
  scope and MUST NOT be declared in `appinfo/info.xml`.
- **Approved**: 2026-09-30, by the project maintainer.
- **Evidence basis**: `specs/001-pettycash-v1-core/research.md` Decision 16 (accepted 2026-09-25),
  which consulted the Nextcloud 34 Administration Manual *System requirements*, the Nextcloud 34
  Developer Manual *Database access*, and `OCP\IDBConnection`, and recorded the documented backends
  and Nextcloud's own qualifications for each: MariaDB and PostgreSQL recommended, MySQL supported,
  SQLite recommended only for testing and minimal instances, Oracle only under an enterprise
  subscription. The supporting requirement is FR-077, and the supporting acceptance criterion is
  SC-013.
- **Rationale**: naming one concrete engine as the target made MariaDB-specific behaviour a silent
  application dependency and made a MariaDB-only green test run indistinguishable from proof of
  portability. Declaring the types explicitly makes the supported set auditable at
  `appinfo/info.xml` and forces the persistence layer onto the portable Nextcloud query APIs that
  work across all three. The declared set is a widening: it adds obligations and withdraws nothing.
- **Impact analysis**: the blast radius is the persistence layer
  (`lib/Infrastructure/Persistence/`), the forward-only migrations (`lib/Migration/`), and the
  test suites -- not the domain, the application services, the OCS contracts, or the frontend.
  `appinfo/info.xml` already declares `mysql`, `pgsql` and `sqlite`, so no metadata change is
  required; the constitution was the outlier.
  Three concrete portability hazards are recorded in Decision 16 and MUST hold: PostgreSQL rejects
  the empty string that PHP produces when casting `false`, so `Doctrine\DBAL\Types` constants MUST
  NOT be referenced and `getTypedQueryBuilder()` MUST be preferred; MySQL/MariaDB
  `ONLY_FULL_GROUP_BY` rejects non-aggregated `GROUP BY` projections, which binds the totals and
  reporting queries; and SQLite requires a result cursor to be closed after custom `execute` calls,
  which is stricter than the other declared backends. Multi-row deletes MUST NOT rely on a `LIMIT`
  clause, and `IN` lists MUST be chunked where a backend limit is detectable through
  `IDBConnection::getDatabaseProvider()`. Oracle-derived limits (27-character table names, boolean
  columns never `NOT NULL`, 4,000-character strings, 30-character identifiers) are **not** adopted
  as V1 requirements, because no declared backend requires them; they MUST NOT be used to justify
  renaming a table or adding a migration. MariaDB 11.4 remains the local development backend only,
  and is not a declared supported backend in its own right.
- **Migration implications**: none for stored data. No schema changes, no table renames, no data
  rewrites, and therefore no rollback path is required for state -- the forward-only migrations in
  `lib/Migration/` are unchanged by this entry, and the prohibition on destructive migrations and
  history rewriting is unaffected. The real obligation is **verification infrastructure**: the
  application MUST pass its migrations, persistence tests and representative workflow queries on
  every declared backend. The local MariaDB 11.4 Docker development environment MUST remain
  unchanged and unsupplanted; the additional engines exist only as CI-only ephemeral test services,
  and no CI job may modify or replace the shared Nextcloud database, Docker volumes, or another
  application's data.
- **Compatibility verification plan**: continuous integration MUST provide a matrix of **four**
  ephemeral database services -- MySQL, MariaDB, PostgreSQL and SQLite -- in which each job runs
  the forward-only migrations and schema creation, the persistence and repository integration tests,
  the representative transaction and workflow queries, and the migration and schema compatibility
  checks. **MySQL and MariaDB MUST be separate jobs**, because the `mysql` Nextcloud type covers two
  distinct concrete engines and a MariaDB pass is not evidence for MySQL. On top of those
  per-backend execution passes, a static portability check MUST run on every build and reject the
  vendor-specific constructs catalogued in Decision 16. A green MariaDB run alone MUST NOT be
  accepted as evidence of portability. Verification results MUST be recorded in the task report of
  the work that produced them, not asserted by a plan; T239 owns the CI matrix and T240 owns the
  static check.
- **Outstanding, tracked as plan-side follow-up** (does not make the three types provisional):
  ~~T239 is unchecked and the repository has no CI configuration at all, so the verification plan
  above is not yet satisfied and V1 acceptance under SC-013 cannot be claimed until it is.~~
  **RESOLVED 2026-10-09 by T239.** The repository now has a CI matrix providing four ephemeral
  backend jobs — MySQL, MariaDB, PostgreSQL and SQLite, with MySQL and MariaDB as separate jobs as
  this entry requires — and all four were executed green. Each job installs a fresh database, enables
  the app (which applies the forward-only migrations in version order), and runs the migration and
  schema compatibility checks, the persistence and repository integration tests, and the
  representative transaction and workflow queries. The MySQL/MariaDB separation is load-bearing rather
  than nominal: the run confirmed the two `mysql`-typed jobs resolve to two distinct engines
  (`MySQL84Platform` and `MariaDb1010Platform` respectively), which is exactly the evidence a single
  job could never have produced.
  The T240 static check runs alongside the matrix on every build, as this entry also requires, and is
  **not** treated as a substitute for it.
  **What this does not do:** it does not by itself claim SC-013. A success criterion is satisfied by
  the acceptance record, and a compatibility-suite pass on ephemeral CI instances is not the
  acceptance run. `appinfo/info.xml`'s declarations are now *verified against every declared backend*
  rather than stated intent, which is what this outstanding item blocked. The CI contract suite
  (`tests/Contract`) is deliberately outside the matrix, and `plan.md`'s Constitution Check asserting
  PASS without mentioning this register remains a separate, still-open correction.

## Delivery and Change Management

1. Before implementation, the change owner MUST identify the governing requirements and create or
   update the feature specification. Open questions that affect observable behavior MUST be
   resolved or explicitly deferred with a safe default.
2. The implementation plan MUST document affected architecture boundaries, data and migration
   impact, security and audit impact, compatibility risks, test strategy, documentation changes,
   and rollback or recovery steps where state can change.
Pre-production PettyCash database baseline changes are an approved exception governed by Principle IX: they require explicit scope, documentation, reproducibility, and owner approval within the task, a recoverable backup before destructive operations, and MUST NOT modify Nextcloud core schema, Nextcloud core migration records, or unrelated application data.
3. Tasks MUST be dependency-ordered, independently verifiable, and linked to acceptance criteria.
   Implementation MUST follow approved tasks; discoveries that materially change scope MUST return
   to the specification and plan before code continues. An execution run MUST stop at the authorized
   slice or review boundary and MUST NOT automatically execute the remaining backlog.
4. Reviews MUST verify constitution compliance, requirement traceability, preservation of existing
   behavior, server-side authorization, historical integrity, test evidence, documentation accuracy,
   the recorded owner-approval gate, and the visual-evidence path when the surface changed. A failed
   mandatory check blocks merge or release.
5. Changes MUST be small enough to review safely. Each execution slice SHOULD target approximately
   30-60 minutes of focused work where practical and MUST deliver one meaningful result. Unrelated
   refactors, dependency upgrades, and behavior changes MUST be separated unless the plan
   demonstrates that separation is impossible.
6. Breaking changes require explicit approval, a migration and compatibility strategy, release
   notes, and a MAJOR version decision for the affected public contract. Deprecations MUST state
   the replacement and removal conditions.
7. Operational actions MUST protect the shared development environment. Commands that can remove
   volumes, modify other Nextcloud apps, rewrite history, or destroy data require explicit human
   approval and verified backup or recovery instructions.
8. A task is complete only when implementation, tests or repeatable verification, documentation,
   and task/spec status agree. Known deviations MUST be recorded; they MUST NOT be hidden in code
   comments or informal messages alone.
9. A compatibility target named in the Architecture and Quality Constraints MUST NOT be changed in
   a feature plan or a task. Such a change MUST be approved as a constitution amendment, recorded
   as an `ACC-NNN` entry, and applied to the plans and specifications that assert the old target.
10. The delivery sequence in Principle VII is mandatory. A task MAY enter comprehensive verification
    only after an explicit approval is recorded in the ledger; a green test run is not approval and
    MUST NOT be reported as one.
11. A change to a visual surface MUST report at least one repository-relative screenshot path under
    `artifacts/visual-review/`, or record that the change has no visual surface. Evidence MUST remain
    available until the owner review is recorded.
12. Browser verification MUST use official Google Chrome. A missing Chrome installation is a blocker
    to report; substituting bundled Chromium, Firefox, WebKit, or Edge is a constitutional violation,
    not a workaround.

## Governance

This constitution governs engineering and delivery practices for PettyCash. It supersedes
conflicting informal conventions, while business behavior remains governed by the applicable
requirements and approved feature specifications. When artifacts conflict, work MUST stop long
enough to reconcile the conflict in the authoritative artifact rather than choosing silently.
Reconciling a conflict by reinterpreting one artifact's words -- for example by reading a narrowed
requirement as a clarification rather than as a change -- is itself a conflict and MUST NOT be used
to close one.

Amendments require a documented proposal, rationale, affected principles or sections, impact on
active specifications and plans, and approval by the project maintainer. Amendments that weaken
security, audit immutability, historical preservation, or specification-first delivery require an
explicit migration and risk-acceptance record. An amendment that changes a compatibility target
additionally MUST carry an `ACC-NNN` entry recording the evidence, impact analysis, migration path,
and compatibility verification plan. The amendment MUST update this file's Sync Impact Report,
version, and amendment date.

Constitution versions follow semantic versioning:

- MAJOR for removing or redefining a principle in a backward-incompatible way.
- MINOR for adding a principle or materially expanding mandatory governance.
- PATCH for clarifications that do not change required behavior.

Every feature specification, implementation plan, task list, review, and release readiness check
MUST include a constitution compliance review. That review MUST also confirm that every
compatibility target the reviewed artifacts assert matches the current register, and that no
artifact asserts an unregistered change. It MUST confirm that each execution slice stopped at its
authorized boundary, that owner approval is recorded before comprehensive verification, that visual
evidence is stored under `artifacts/visual-review/` and reported by repository-relative path, and
that Playwright evidence used official Google Chrome. For database work, the review MUST also confirm that any pre-production development-schema change complies with Principle IX and that the pre-production schema-management exception has not been relied upon past the production release gate (Principle IX.F). Exceptions MUST be written, scoped,
risk-assessed, approved by the project maintainer, and assigned an expiry or follow-up task.
Unrecorded exceptions are invalid.

An amendment that changes mandatory verification coverage -- the browser matrix, evidence storage,
or the approval sequence -- MUST state whether evidence produced under the previous rule remains
valid as historical evidence and MUST NOT retroactively invalidate completed tasks without an
explicit migration record.

**Version**: 2.0.0 | **Ratified**: 2026-09-19 | **Last Amended**: 2026-12-22
