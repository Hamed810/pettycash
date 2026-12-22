# Implementation Plan: PettyCash V1 Core Workflow

**Branch**: `001-pettycash-v1-core` | **Date**: 2026-09-20 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `specs/001-pettycash-v1-core/spec.md`

## Summary

Implement the full PettyCash V1 workflow as one modular Nextcloud application. Preserve the
existing application identity (`pettycash`), `OCA\PettyCash` namespace, AppFramework entry point,
explicit route file, and Vue 3/TypeScript direction. Extend the skeleton with thin Nextcloud page
and OCS controllers, application command/query services, explicit domain policies and workflow
state transitions, Nextcloud-backed persistence and private evidence storage, and a single
Nextcloud-mounted Vue application.

Delivery follows vertical slices: platform foundation; configuration and accounts; purchaser
capture; management review; correction/revisions; finance settlement; audit and visibility; then
reports, exports, and compatibility hardening. V1 tables use the logical app-scoped `pettycash_`
prefix, with indexes and constraints named `pettycash_<table>_<subject>_<kind>`; the instance
database prefix is applied by the Nextcloud database abstraction and is never hardcoded. V1 is a
fresh application, so legacy database import, schema migration, and table preservation are out of
scope, and prototype tables in the shared environment are left untouched and unmanaged.

**Status of the schema-namespace work (updated 2026-09-30): delivered, not planned.** The V1
baseline migrations `Version010000Date20260920000000` through `Version010400Date20260929000000`
**already create** the `pettycash_*` namespace; every repository, fixture and schema assertion has
**already been** rewritten to match (T260, T261); the approval-gated development-only reset of
PettyCash state is **already prepared** (T262); and the index and constraint names have **already
been** re-checked against the declared backends' identifier limits (T264). No `pc_`-prefixed table or
index name remains in V1. The earlier framing of this work as the `pc_*` → `pettycash_*` rename plus a
planned reset is superseded by that delivery and by FR-078, FR-080, FR-081 and SC-014. What remains
open is **T263** alone: replacing the legacy-database acceptance framing in `quickstart.md`, the
migration scenarios and the migration test suite, and — scope extended 2026-09-30, after this note was
first written and found stale — restating the two `oc_pcash_*` decision records in `spec.md` against the
measured reality, which is that the `oc_pcash_%` prefix matches 0 rows while the discarded
prototype's tables are `oc_pc_*`. Both `spec.md` references are decision records rather than schema
declarations, so the reconciliation preserves the decision they carry — that residual prototype tables
are unmanaged artifacts V1 MUST NOT read, write, migrate, rename or drop.

## Technical Context

**Language/Version**: PHP 8.2–8.5 for the Nextcloud runtime, recorded as compatibility change
**ACC-001** (evidence: `nextcloud/ocp` `dev-stable34` and Nextcloud 34 core both floor at 8.2);
TypeScript 5 and Vue 3 for the browser application; Node.js 20 LTS or a later toolchain explicitly
verified with the pinned frontend dependencies at build time

**Primary Dependencies**: Nextcloud 34 AppFramework and public OCP APIs; Nextcloud database,
identity, logging, localization, routing, and AppData services; Vue 3; `@nextcloud/vue` 9.x;
`@nextcloud/axios`; `@nextcloud/router`; `@nextcloud/l10n`; Pinia; Vue Router; Vite through the
official Nextcloud configuration; PhpSpreadsheet for XLSX; tc-lib-pdf for PDF; native CSV and ZIP
streaming; `morilog/jalali` ^3 for Jalali↔Gregorian period resolution per FR-068 (pure PHP, MIT,
no `ext-intl` requirement — see **Jalali Conversion Strategy (FR-068)**)

**Storage**: the declared V1 backends `mysql`, `pgsql` and `sqlite` (ACC-002) through Nextcloud
migrations, query builder, and database connection, with MariaDB 11.4 as the local development
backend only; private evidence and transient export artifacts through Nextcloud `IAppData`; no direct
container database access and no independent storage service

**Testing**: PHPUnit unit, integration, migration, storage, workflow, and controller-contract
tests; Psalm and Nextcloud coding standards; Vitest, Vue Test Utils, and strict type checking;
Playwright against the real Nextcloud 34 environment; manual Persian RTL browser and mobile
acceptance checks

**Target Platform**: Nextcloud 34.x web application in the existing Apache/MariaDB deployment;
Chrome 120+, Edge 120+, Firefox 115+ (ESR); responsive desktop and mobile-sized browser layouts

**Project Type**: Single deployable Nextcloud modular-monolith web application with PHP backend,
OCS JSON contracts, and an embedded Vue single-page interface

**Performance Goals**: At the V1 dataset of up to 100 active users and 10,000 annual expense
transactions, the design target is at least 95% of routine list, detail, history, and evidence views
usable within 3 seconds (p95 <3s), with error rate <0.1% and zero data loss; all list/report queries
are server-paginated and indexed. The three bounds are reported separately and are not
interchangeable (FR-073, clarified 2026-10-02 and 2026-10-07): **p95** is a design target whose measurement is deferred
to post-V1; **error rate** is 5xx responses over all acceptance-suite HTTP requests — 4xx, 409 and 422
excluded — recorded as a V1 release-readiness figure by T135; **zero data loss** is a correctness
invariant established by the atomicity and failure-injection suites. **Verification of the p95 bound is deferred to post-V1** (SC-008,
clarified 2026-10-02): the target governs how queries are built, but the measurement at the stated
scale is not a V1 acceptance gate, V1 release readiness records SC-008 as *not measured* with that
reason, and any V1 latency run is informational rather than evidence of the criterion.
**The error-rate figure has a second excluded class (FR-073, clarified 2026-10-07)**: an
**environment-induced response** — a brute-force `429`, an infrastructure or platform `5xx`, a
transport failure — is excluded from both numerator and denominator, the excluded count MUST be
published beside the figure, and **if the excluded share exceeds 1% of the requests the run issued the
figure MUST be recorded as *not measured* rather than reported**. A contended run is not evidence in
either direction: throttled responses inflate the denominator with traffic that never exercised
application code while suppressing the successful requests that would have exercised it. This project
shares one Nextcloud instance with other applications by design, so a contended run is an expected
operational condition, not a rare accident. See **research.md** Decision 17.

**Constraints**: Persian RTL V1 UI with all listed elements (sheet status, transaction status, current stage, prior decisions, history, evidence) visible without horizontal scroll at 390px viewport, status color/icon meeting WCAG AA contrast, text ≥12pt Persian font; server-authoritative authorization with explicit multi-role decision matrix: self-review permitted when user holds required review role + scope + stage permission, ownership grants purchaser rights only; append-only business audit with minimum 7-year retention; immutable prior revisions; no destructive migration of historical data; atomic workflow and ledger changes; shared finance queue; no automatic escalation or mutation retry; no independent authentication, logging, backup, or file system; evidence file size capped at 100 MB per file by a ceiling PettyCash enforces itself, refusing anything larger regardless of the host file service limit, with a host limit below 100 MB still rejecting first and reported separately as a host-limit failure (FR-074, clarified 2026-10-02); purchasers with no rial account record get a default rial account auto-created on first sheet creation (idempotent provisioning per FR-020); where a rial account exists but is inactive the attempt is refused with `422` and only an administrator restores it (FR-014/FR-020, clarified 2026-10-08); public evidence links have configurable TTL (default 30 days, max 1 year) with per-access audit logging in configuration audit per FR-031; reporting periods for group exports are **Jalali in-progress periods** (current month, quarter and year), resolved at query time to inclusive Gregorian date ranges in the requesting account's time zone, and are mutually exclusive with an explicit custom date range, per FR-068 as designed under **Jalali Reporting Periods (FR-068)**

**Scale/Scope**: Eight user journeys, **94** functional requirements, five business roles, three review
stages, **15** persistent entity families, a role-aware dashboard, reports, and Excel,
CSV, PDF, and grouped-evidence export. The 2026-10-23 clarification adds FR-089–FR-092 and SC-017
without adding a persisted entity: initial creation accepts all optional draft fields, receipts can be
selected before the first save, saving never requires a receipt, and submission/resubmission enforce
the active expense type's `evidence_required` rule per transaction. The 2026-11-27 reconciliation
counts FR-093 (added 2026-11-24, purchaser CREATE cancellation destination) and FR-094 (the
server-computed `effectiveDecisions` projection) — both additive response/documentation changes with
no persisted entity, no schema change, and no migration.

## Constitution Check

*GATE: Passed before Phase 0 research, re-checked after Phase 1 design, re-checked against the
Approved Compatibility Change register on 2026-09-30 after constitution v1.1.0 introduced ACC-001
and v1.2.0 introduced ACC-002, and re-checked on 2026-10-07 after the clarification session added
FR-085 and amended FR-031, FR-040, FR-071, FR-073 and FR-076, and re-checked on 2026-10-09 after the
2026-10-08/09 sessions added FR-086, FR-087, FR-088 and SC-015, SC-016 and amended FR-014, FR-020,
FR-023, FR-025, FR-033, FR-070, FR-083, FR-084 and SC-009, and re-checked on 2026-10-23 after the
receipt-timing clarification added FR-089–FR-092 and SC-017 and amended FR-023, FR-025, and FR-047,
and re-checked on 2026-10-28 after the owner authorized all four slices and `T438`–`T441` were
implemented and verified (all complete 2026-10-28): PASS on the policy, with
the accepted pre-release compatibility change recorded and no constitutional amendment.*

- **I. Specification Before Implementation — PASS**: The finalized specification supplies
  priorities, acceptance scenarios, requirements, success criteria, assumptions, and resolved
  business decisions. This plan resolves architecture, data, workflow, API, migration, security,
  and testing decisions before tasks are generated.
- **II. Preserve Contracts and Existing Behavior — PASS**: The plan retains the application ID,
  namespace, Nextcloud boundary, PHP/Vue split, and existing shared environment. Migrations are
  forward-only, use the app-scoped `pettycash_*` namespace, and explicitly leave prototype tables
  and other applications untouched. The development-only reset discards never-released V1
  development schema and data under explicit approval; it is not a migration, rewrites no
  historical or audit record, and preserves every V1 business invariant, so it does not conflict
  with the prohibition on destructive migrations and history rewriting. The 2026-10-23 receipt
  amendment changes no financial invariant: it enforces FR-023/FR-091 at submission, makes saving
  explicitly receipt-free, and exposes the server-derived `evidenceRequired`/`422` shape already
  recorded in the contracts. The legacy backup remains reference material only, and no
  constitutional amendment is required.
- **III. Nextcloud-Native Architecture — PASS**: Authentication, users, files, technical logging,
  routing, dependency injection, database access, localization, and security remain on supported
  Nextcloud services. **Extended 2026-10-07**: the one unauthenticated surface in V1 — the public
  evidence link route — deliberately delegates brute-force protection to Nextcloud's existing limiter
  and forbids adding a second authentication, rate-limiting, or CAPTCHA mechanism, which is affirmative
  compliance with the principle rather than mere non-breach of it. The PHP floor is **8.2**, recorded as a registered compatibility change by
  **ACC-001**, which is the version this plan is written against; the earlier wording that raising
  the floor "narrows rather than replaces" the PHP 8.1+ declaration is withdrawn as superseded by
  that entry. ACC-001's evidence basis is the pinned platform rather than a project preference:
  `nextcloud/ocp` `dev-stable34` declares `"php": "~8.2 || ~8.3 || ~8.4 || ~8.5"` and Nextcloud 34
  core declares `"php": "8.2"`, so PHP 8.1 was never a satisfiable runtime for this application.
- **IV. Domain Integrity, Security, and Auditability — PASS**: The design centralizes state
  transitions and object authorization, snapshots historical actor context, creates immutable
  revisions and audit records with minimum 7-year retention per FR-057, scopes every query, and
  makes finance settlement atomic and idempotent. **Extended 2026-10-07**: this now also includes
  first-write-wins conflict resolution with a recorded superseded attempt per **FR-085**, which makes
  double-booking structurally impossible rather than merely unlikely, and refusal of finance
  settlement when no active account matches the sheet currency per **FR-040**. Both *add* protection
  rather than relaxing any invariant; neither amends the constitution.
- **V. Verified and Documented Delivery — PASS**: The plan defines unit, integration, contract,
  end-to-end, performance, browser, responsive, and manual acceptance coverage. The quickstart
  provides repeatable validation steps. **Extended 2026-10-07**: `quickstart.md` now carries runnable
  validation for the five newly settled behaviours — superseded-attempt refusal (Scenario E), unsettleable
  settlement (Scenario E), unauthenticated link consumption with byte-identical refusals and the media-type
  policy (Scenario F), keyboard-only journey completion under all three themes (§7), and a distinct error-rate
  procedure with its 1% contamination ceiling (§8.2). Every added criterion is a checkable step with an
  observable outcome, and each criterion deferred to V2 is named as deferred rather than left implied.
- **Architecture constraints — PASS**: One Nextcloud app and one database boundary are retained.
  No microservice, parallel authentication system, independent logger, or speculative distributed
  component is introduced.
- **IX. Pre-Production Database Schema Management — PASS**: PettyCash remains unreleased, so the
  canonical development database baseline is managed directly under Constitution Principle IX: new
  incremental PettyCash migrations are not created merely to preserve compatibility with an
  unpublished development schema, clean installation on an empty database remains mandatory, the
  declared V1 database compatibility targets (ACC-001, ACC-002) are unchanged, direct PettyCash
  development-schema changes require explicit scope, documentation, reproducibility, owner approval,
  and a recoverable backup before destructive operations, and the exception is strictly limited to
  PettyCash-owned structures — it never touches Nextcloud core schema, Nextcloud core migrations,
  or unrelated application data. The pre-production exception expires at the production release gate,
  after which controlled, versioned, forward-safe migrations apply.

### Post-2026-10-07 Decisions (re-check 2026-10-09: PASS, no exception)

- **FR-083 / SC-016**: `Error.code` is a closed, two-way-checked enumeration (T425 done); new codes are
  contract changes. T314 (open) still owns the `/dashboard` and administrator refusal paths.
- **FR-086**: draft-sheet deletion — `DeleteSheet` command, atomic cascade incl. stored files, no audit
  row (T417/T423 done).
- **FR-087 / SC-015**: fault logging through Nextcloud standard logging with five named fields
  (T418/T424 done; known-partial closed by T424).
- **FR-088**: post-save navigation lands on the sheet detail with its Submit control (defect recorded
  on open T171; no other owner).
- **FR-025 concurrency (2026-10-08)**: stale-`lock_version` draft save refused `409`, no
  `SUPERSEDED_ATTEMPT`; traceability via T134, behavior rides the draft-edit path.
- **FR-023 scale guard (2026-10-08)**: `minor_unit` change refused `422` while amounts exist (T419/T422).
- **SC-009 keyboard floor**: primary journeys keyboard-completable with visible focus (T122 open,
  T400 done); screen-reader semantics deferred to V2 per FR-076.
- Delegations (FR-031 links, FR-074 types/scanning) affirmatively comply with Principle III;
  FR-085/FR-040/FR-086/FR-087 add protection under Principle IV.

### BE-CR-001 Immutable Sheet Account (re-check 2026-10-27: policy PASS; replacement path withdrawn)

**Policy.** The owner decided the account rule on 2026-10-27 (Option A) and it is recorded in
`spec.md` (`### Session 2026-10-27`), FR-019 and FR-021, and in 005 `FR-005-019`/`FR-005-050`. A
sheet's source account is selected at creation and is immutable afterwards. The sheet currency is
immutable after creation. While the sheet is `OPEN`, its owner may update the title only; the update
omits `accountId` and preserves the stored account — active or inactive — and currency. Any supplied
`accountId`, including `null`, the current account, an inactive account, or an owned, active,
same-currency account, is refused before persistence with `422 VALIDATION_FAILED` and
`fieldErrors.accountId`. Unknown or corrupted stored references are detected and reported, never
repaired or re-denominated. The account is not a settlement instruction. The prior same-currency
replacement policy and its feasibility conflict are withdrawn; no account-model, schema, constraint,
migration, or fixture change is authorized.

**Normative source.** `spec.md` `FR-019`/`FR-021` own this policy. 005
`FR-005-019`/`FR-005-050`, `D-026`, and the review records reference those requirements; they do
not create a second policy source.

**API compatibility.** `SheetDetail` gains one required response member in its detail-only `allOf`
branch; `SheetSummary` and the `GET /sheets` list response are unchanged. `SheetCreate` is
untouched, and PATCH moves to a dedicated `SheetUpdate` request schema containing only `title` and
`expectedVersion`, with `additionalProperties: false` so `accountId` is schema-invalid as well as
server-refused. `accountId` is not an accepted update property; any supplied value is refused by
the server before persistence. The contract, `src/generated/api.ts`, and `src/types/api.ts` change
together in `T439`, because the create and update responses also return `SheetDetail`. Existing
in-repository consumers and strict response validators are audited and updated in that slice,
including the full-page edit form's read-only display path in `T440`; `accounts[0]` is not an edit
source. The change is response-additive on `SheetDetail` but **not request-shape compatible** with
legacy PATCH bodies: a body that carries `accountId` is now refused. The owner has explicitly
accepted pre-release API and behavioral incompatibilities because the application has not launched.
The compatibility impact and release/versioning treatment are recorded under Constitution v1.4.0:
because the PATCH change is breaking for the published contract, Delivery item 6 requires explicit
approval, a compatibility strategy, release notes, and a **MAJOR version decision for the affected
public contract** at release. That release step is separately authorized; this planning record
performs no MAJOR, minor, patch, app-version, or package-version bump. The contract documents no
external-consumer compatibility guarantee beyond its versioned schema, so the plan MUST NOT claim
that no external consumers exist; a documented strict validator that rejects the added detail
property would be a V.6 breaking-change exception requiring separate approval, not an assumed
failure.

**Corrupted records and list availability.** A corrupt account reference is refused, never
substituted: `T438` makes `mapRow()` throw `UnreadableRecordData` with an **account-reference
discriminator** for a missing or dangling account row, or an account currency that differs from the
sheet's stored `currency_id`; a missing sheet-currency row throws the same type without that
discriminator. Repository reads used by detail and update raise before returning; `T440` preserves
the resulting refusal taxonomy. `save()` refuses an unresolved public account id with the
account-reference type before writing, and the existing `422 DATA_FAULT` mapping logs and withholds
the internal message. Both corruption variants remain `422 DATA_FAULT`; neither is converted to
`fieldErrors.accountId`, because an update never supplies an account. `SheetSummary` does not expose
`accountId`, but `mapRow()` is shared by list and detail and `ExpenseSheet` requires an account id;
skipping account resolution for the list alone would therefore require a list-specific read model
or a nullable domain field. That is a broader change and is not authorized by these slices. The
Sheets List therefore remains all-or-nothing `422` under FR-083 for any unreadable record, with no
silent omission and no partial `200`. An inactive-but-resolvable account is not corruption; it
remains readable, so read-only history is preserved. A pre-existing dangling-account or
cross-currency row is not repaired: it remains refused until an operator corrects the stored
reference out-of-band, and no endpoint, migration, backfill, or new task is authorized to rewrite
stored financial references. Partial-list availability is out of scope and is not adopted.

**Title-only and immutable account.** A title-only update omits `accountId`; the existing account —
active or inactive — and the stored currency are unchanged. Any explicit `accountId` value is an
attempted assignment, even when it equals the current account, and is refused with
`fieldErrors.accountId`; an inactive existing account does not block the title-only update. The edit
form displays that stored account authoritatively and read-only, never guesses it, and never
resubmits it. No account selector or replacement path exists. `T440` MUST NOT add a second active IRR
fixture or any replacement test case.

**Minimum change (Phase 77; `T438`–`T441` delivered and verified 2026-10-28).**

- *Persistence (`T438`, complete 2026-10-28)*: `DbExpenseSheetRepository::mapRow()` resolves the stored `account_id` to the
  account's public UUID and currency and throws `UnreadableRecordData` with an account-reference
  discriminator when the account row is missing or the account/sheet currencies disagree; a missing
  sheet-currency row throws the same type without the discriminator. `save()` refuses an unresolvable
  public account id with the account-reference type before writing instead of writing `account_id = 0`;
  the existing `422 DATA_FAULT` mapping logs and withholds the internal message. No backfill, rewrite,
  default currency, or repair. No schema change or migration: `account_id` and `currency_id` already
  exist.
- *Contract and projection (`T439`, complete 2026-10-28)*: add required `accountId` to `SheetDetail` only; leave
  `SheetSummary` unchanged; add a dedicated `SheetUpdate` request schema for `PATCH /sheets/{id}`
  containing only `title` (required) and `expectedVersion` (required), with
  `additionalProperties: false`, no accepted `accountId` property, and no provisioning semantics,
  instead of reusing the create-specific `SheetCreate`;
  regenerate `src/generated/api.ts` only through `scripts/validate-openapi.sh --write`; add the
  field to hand-written `src/types/api.ts` and the `SheetUpdate` type to the service/store; emit it
  from `SheetPayloadFormatter::detail()` only. Retarget the old detail-absence assertion to the list,
  allow `accountId` only in the detail conformance test, and update the provisioning identity note
  because the detail field makes the linkage observable over HTTP. Delivered and verified 2026-10-28:
  generated types match the contract, the formatter emits the stored public account on detail only, and
  the focused evidence is recorded in `tasks.md` `T439`; enforcement of the title-only body remains `T440`.
- *Application (`T440`, complete 2026-10-28)*: `SheetController::update()` rejects any supplied `accountId` before
  mutation while keeping `expectedVersion`, command-id handling, and error shape.
  `SheetService::updateSheet()` accepts no account parameter; any present key, including `null`,
  returns `422 VALIDATION_FAILED` with `fieldErrors.accountId` before the title, account, currency,
  or lock version changes. A title-only update succeeds even when the stored account is inactive and
  preserves it. A new narrow field-error exception maps to the existing `422 VALIDATION_FAILED`.
  Both corruption variants (`UnreadableRecordData`) remain `422 DATA_FAULT`; neither becomes
  `fieldErrors.accountId`. `ExpenseSheet::$currency` becomes `readonly`. The full-page edit form
  displays the stored account and currency authoritatively and read-only from `SheetDetail`, keeps an
  inactive current account visible, never offers an account selector, and never sends `accountId`;
  `accounts[0]` is not an edit source. Existing owner scoping, `OPEN`-only refusal, and stale-version
  `409` ordering are preserved. No replacement case exists or is tested; no fixture may create a
  second active IRR account. `T440` requires official Google Chrome desktop and 390px Persian-RTL
  screenshots under `artifacts/visual-review/t440/<iteration>/` and MUST stop for explicit owner
  visual approval before `T441` closes the slice. The owner's limited visual approval was recorded
  2026-10-28 (verbatim: “I approve T440 with limited visual acceptance.”).
- *Verification (`T441`, complete 2026-10-28)*: focused contract, integration, repository, formatter,
  domain, and conformance tests, dashboard account-fault coverage, the OpenAPI gate, `npm run
  typecheck`, targeted Vitest/lint for the touched frontend files, and a closure record. Evidence:
  14 focused PHPUnit suites, **236 tests, 1,616 assertions, 1 pre-existing skip**;
  `scripts/validate-openapi.sh` exits 0 (OpenAPI 3.0.3, 33 paths, 43 operations, 46 schemas;
  generated types match); `npm run typecheck` passes; targeted Vitest 8 files/**223 tests**; scoped
  ESLint/Stylelint clean. No account, currency, transaction amount, or settlement routing changed;
  `SheetSummary` is unchanged; `FinanceSettlementTest` is unchanged and green. The closure records
  the accepted pre-release compatibility impact, that Delivery item 6 requires a MAJOR public-contract
  decision plus release notes and a compatibility strategy at the separately authorized release step,
  and the release/versioning decision without performing an automatic bump. `T041` closed as
  `DONE_VERIFIED`. `T039`/`T080` retain the `BLOCKED_BY_BACKEND` label pending separate implementation
  authorization (and `T080`'s own owner visual gate), with the backend dependency now satisfied.

**Constitution mapping.** Principle I is satisfied because the policy is decided before the slices
start and the slices are registered rather than implemented. Principle II is satisfied because the
response change is additive on `SheetDetail`, `SheetSummary` and `SheetCreate` are untouched, PATCH
gains a dedicated request schema rather than a changed create schema, no stored value is rewritten,
and no migration is added; the accepted pre-release refusal of legacy account-bearing PATCH bodies is
recorded as a compatibility change, not hidden. Principle IV is satisfied because corruption is refused rather
than repaired, validation precedes mutation, and settlement remains owned by the transaction owner
and transaction currency. Principle V is satisfied by the named focused suites, the
conformance/provisioning checks, `npm run typecheck`, and the OpenAPI gate; `T441` ran them and
recorded the exact counts/results above. No exception is required.

**Rollback.** Because the change adds one response field, one request schema, validation, and tests
without schema or data change, rollback is a plain revert of the four Phase 77 slices: remove
`accountId` from `SheetDetail`, the generated and hand-written types, and `detail()`; restore the
create-schema reuse on PATCH; restore the prior update account handling; and revert the repository
resolution to its previous mapping. No stored `account_id`/`currency_id` value is modified by the
change, so rollback needs no data repair, no down-migration, and no settlement adjustment. Stored
rows written by the current code remain readable.

### Compatibility Target Register Conformance

The Governance section of the constitution requires every compliance review to confirm that each
compatibility target this plan and its artifacts assert matches a registered `ACC-NNN` entry, and
that no artifact asserts an unregistered change. Delivery rule 9 additionally forbids changing a
compatibility target in a feature plan. This is that confirmation.

| Target asserted by this plan | Registered as | Entry | Status |
|---|---|---|---|
| Nextcloud 34.x | stated directly in the constitution's Architecture constraints | — | Matches |
| PHP 8.2+ (this plan says 8.2–8.5) | **ACC-001** | `ACC-001 — PHP runtime floor 8.1 -> 8.2` | Matches |
| Database backends `mysql`, `pgsql`, `sqlite` | **ACC-002** | `ACC-002 — Database target MariaDB -> mysql / pgsql / sqlite` | Matches |
| Vue 3 | stated directly in the constitution's Architecture constraints | — | Matches |
| TypeScript 5 | stated directly in the constitution's Architecture constraints | — | Matches |

**No unregistered compatibility target is asserted.** The one artifact that previously disagreed was
this plan's own database wording, which named MariaDB alone while `spec.md` FR-077 and
`appinfo/info.xml` declared three backend families. ACC-002 now registers the three-family set, which
is what FR-077, SC-013, `research.md` Decision 16 and `appinfo/info.xml` already stated.

**Two register entries remain unsatisfied, which this plan records rather than hides:**

1. **ACC-002's verification plan is now executed (T239, 2026-10-09).** The four-job ephemeral
   database CI matrix exists — MySQL, MariaDB, PostgreSQL and SQLite, with MySQL and MariaDB as
   separate jobs as ACC-002 requires — and all four were run green, each applying the forward-only
   migrations on a fresh database and then the migration/schema compatibility checks, the persistence
   and repository integration tests, and the representative transaction and workflow queries. The two
   `mysql`-typed jobs resolved to two distinct engines (`MySQL84Platform` and `MariaDb1010Platform`),
   which is the evidence ACC-002's "a MariaDB pass is not evidence for MySQL" asks for. The three
   declared backends are therefore a **verified target rather than a stated intent**. **SC-013 is
   still not claimed** by this: that is the acceptance record's to make, not a CI run's. Per ACC-002's
   own wording none of this makes the targets provisional.
2. **ACC-001's plan-side artifacts are outstanding.** ACC-001 defers the full impact analysis,
   migration path, and compatibility verification plan to `plan.md`. ACC-001's evidence basis and
   verification signals are recorded here and in the constitution; the PHP range in **Technical
   Context** below is the plan-side statement of the floor.

### Post-Design Re-check

Phase 1 artifacts remain compliant. The data model preserves historical records with minimum 7-year
audit retention per FR-057, contracts expose only role-scoped resources with configuration audit
visibility per FR-055/FR-056, evidence uses Nextcloud private storage with 100 MB/file size limit
per FR-074, UI meets measurable Persian RTL criteria (390px viewport, WCAG AA, ≥12pt font),
performance targets include error rate <0.1% and zero data loss, with the p95 bound a design target
whose verification is deferred to post-V1 per SC-008 (a V1 latency run is informational, not
acceptance evidence), and with error rate defined as 5xx over acceptance-suite requests and owned by
T135 per FR-073, browser targets are Chrome 120+,
Edge 120+, Firefox 115+ (ESR) per FR-072, advanced evidence restrictions (classification, redaction,
watermarking, extended logging, time-limited access, type-specific permissions) deferred to V2 per
FR-030, public evidence links have configurable TTL (default 30 days, max 1 year) with per-access
audit logging in configuration audit per FR-031, purchasers with no rial account record get a
default rial account auto-created on first sheet creation (idempotent provisioning per FR-020, with
the exists-but-inactive `422` carve-out per FR-014/FR-020 clarified 2026-10-08), group-export
reporting periods are **Jalali** in-progress periods resolved at query time per FR-068 as designed
in **Complexity Tracking → Jalali Reporting Periods (FR-068)**, sheet summaries show stage-approved
totals as separate columns (Cost Center Approved | Senior Approved | Finance Approved) alongside
latest effective outcome column per FR-062, and the source layout extends the existing skeleton
without replacing its application boundary. No constitutional exception is required.

**Re-checked 2026-10-07 after the clarification session.** The five settled decisions introduce no
constitutional violation and require no exception:

- **Principle III** is satisfied by Decision 18 in a stronger form than before: because public evidence
  links now consume Nextcloud's brute-force limiter rather than a new mechanism, Principle III's
  prohibition on a parallel authentication system is affirmatively complied with, not merely not
  breached. The unauthenticated surface is bounded to one route, is TTL-bounded, is revocable, and is
  fully audited.
- **Principle IV** is satisfied by Decisions 20 and 21, both of which *add* protection: first write
  wins makes double-booking structurally impossible, and refusing settlement when no active account
  matches prevents approved expense from being booked against an unfunded balance. Recording a
  superseded attempt as its own event type protects the decision history rather than polluting it.
- **Principle V** is satisfied by Decisions 17 and 19. Decision 17 makes a criterion that was previously
  unmeasurable into one with a stated exclusion rule and an explicit *not measured* outcome, matching the
  principle SC-008 and SC-010 already use. Decision 19 sets a measurable UI floor and defers three
  named items to V2 rather than leaving them ambiguous.
- **No new compatibility target is asserted.** Decision 17 introduces no new tool; Decision 18 removes a
  dependency rather than adding one; Decision 19 uses only capability present in the supported browsers
  FR-072 already names; Decisions 20 and 21 are pure domain and persistence rules. The register
  conformance table above is unchanged and remains accurate.

**One new dependency is proposed by this revision** (a Jalali conversion library for FR-068, decided
under **Complexity Tracking → Jalali Conversion Strategy**). It is a plain Composer dependency under
MIT licence with no PHP extension requirement, so it does not alter any compatibility target above
and requires no register entry. It is nevertheless a new runtime dependency and is brought under the
existing static dependency-security gate (T125).

**Re-checked 2026-10-27 after the BE-CR-001 clarification and Phase 77 planning, and 2026-10-28 after
`T438` delivery.** The amendment
adds no requirement ID, no success criterion, no schema, no migration, and no dependency. It records
the owner-decided immutable-account policy; `T438`–`T439` are now implemented and verified, and `T440`–`T441`
remain unstarted. `SheetDetail` gains one additive
field, `SheetSummary` is unchanged, PATCH gets a dedicated request schema that does not accept
`accountId` rather than a changed create schema, validation refuses rather than repairs, the sheet
currency becomes `readonly` without any stored value being rewritten, and settlement stays with the
transaction owner and currency. The pre-release refusal of legacy account-bearing PATCH bodies is
accepted and recorded; no version is bumped automatically. Phase 1 artifacts remain compliant, the
compatibility register is untouched, and no constitutional exception is required. `T438` required none
of those gates and its persistence change is delivered; `T439` required none of them either and its
contract/projection change is delivered. `T440` and `T441` required none of those gates; the
immutable-update behavior and its focused closure are delivered and verified (2026-10-28).

## Project Structure

### Documentation (this feature)

```text
specs/001-pettycash-v1-core/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── ocs-api.yaml
│   ├── workflow.md
│   └── exports.md
├── checklists/
│   └── requirements.md
└── tasks.md                  # Created later by /speckit-tasks
```

### Source Code (repository root)

```text
appinfo/
├── info.xml
└── routes.php

lib/
├── AppInfo/Application.php
├── Controller/              # Thin page and OCS transport adapters
├── Application/
│   ├── Command/             # State-changing use cases
│   ├── Port/                # Identity, clock, file, export, transaction ports
│   ├── Account/             # Accounts, charges, and the account payload shapes
│   ├── Audit/               # Audit writing, event types, retention policy
│   ├── Configuration/       # Currencies, cost centers, expense types, assignments
│   ├── DataIntegrity/
│   ├── Evidence/
│   ├── Expense/             # Sheets, transactions, corrections, submission
│   ├── Reporting/           # Role-scoped read use cases, filters, projections
│   ├── Security/            # Authorization policies
│   └── Workflow/            # Management review, finance settlement, commands
├── Domain/
│   ├── Account/
│   ├── Audit/
│   ├── Configuration/
│   ├── Evidence/
│   ├── Expense/
│   ├── Workflow/
│   └── Shared/              # Money, identifiers, domain errors
├── Infrastructure/
│   ├── Nextcloud/           # User, admin, logging, clock, AppData adapters
│   ├── Persistence/         # Database repositories and projections
│   ├── Export/              # CSV, XLSX, PDF, evidence archive adapters
│   └── Http/                # Stream responses and error mapping
└── Migration/               # Forward-only Nextcloud schema migrations

src/
├── main.ts
├── AppRoot.vue
├── router/
├── services/                # Typed OCS client; components never call HTTP directly
├── stores/                  # Session and feature stores; no business-rule authority
├── composables/             # Reusable view logic (useAsyncAction — T121)
├── utils/                   # Currency and presentation formatting (formatMoney)
├── components/
├── views/
└── styles/                  # Logical properties, RTL, responsive, theme variables

templates/main.php           # Nextcloud page mount point only
l10n/                        # Persian source and generated translation artifacts (T119)
js/                          # Generated deployable browser bundles
css/                         # Generated/served application styles

tests/
├── Unit/
│   ├── Domain/
│   ├── Application/
│   ├── Architecture/        # Layer boundaries, route/dispatch completeness
│   ├── Audit/
│   ├── Evidence/
│   ├── Export/
│   ├── Infrastructure/
│   ├── Reporting/
│   ├── Security/
│   └── Workflow/
├── Integration/
│   ├── Account/
│   ├── Audit/
│   ├── Expense/
│   ├── Persistence/
│   ├── Migration/
│   ├── Storage/             # Evidence storage (T091)
│   └── Workflow/
├── Contract/
│   ├── Controller/
│   └── Fixture/
├── Support/                 # Shared helpers
├── TestDoubles/
├── Frontend/
│   └── Component/           # Component, shell, RTL and typography specs
└── E2E/
```

Frontend specs that exercise a whole module rather than one component — `http.spec.ts`,
`routeNameIntegrity.spec.ts`, `typography.spec.ts` — sit directly in `tests/Frontend/`.

**This block is asserted, not just documented.** `tests/Unit/Architecture/PlanStructureTest.php`
(T238) parses it and requires every declared path to exist, so the plan cannot drift from the tree
again. Two declared paths do not exist yet because an open task owns each — `src/composables/`
(T121) and `l10n/` (T119) — and are named as such above; the test keeps that allowlist in step with
the tree as well, so it cannot outlive the work that justified it. A path may only be added to the
allowlist together with the task ID that owns it.

**Structure Decision**: Use one modular Nextcloud application. The current `appinfo/`, `lib/`,
`js/`, and `css/` roots remain. Add the already-documented `src/`, `templates/`, `l10n/`, and
`tests/` roots. PHP follows Domain/Application/Infrastructure separation inside the existing
`OCA\PettyCash` namespace. Vue/TypeScript source lives in `src/`; `js/` and `css/` become generated
or served assets rather than a second frontend project.

## Delivery Strategy

1. **Foundation**: Correct the PHP compatibility declaration, establish locked build/test tools,
   register the page shell and OCS conventions, add shared IDs/money/time types, and prove clean
   installation on an empty database. **Delivered:** the `pc_*` tables were rewritten in place to the
   `pettycash_*` namespace — no rename migration and no mixed namespace — by T260 and T261, the index
   and constraint names were re-checked against the declared backends' identifier limits by T264, and
   the approval-gated development-only reset of the `pettycash` app-ID migration state is prepared by
   T262. The reset affects PettyCash only and MUST NOT delete Docker volumes, the shared Nextcloud
   database, or any unrelated application data. **Remaining:** T263 replaces the legacy-database
   acceptance framing in `quickstart.md`, the migration scenarios and the migration test suite with
   clean-installation and forward-chain acceptance on an empty database.
2. **Configuration and accounts**: Add currencies, cost centers, role assignments, expense types,
   default rial accounts, charges, authorization policies, and configuration audit.
3. **Purchaser vertical slice**: Add sheets, draft transactions, evidence storage, validation,
   submission, purchaser lists/details, and submission audit.
4. **Management vertical slice**: Add cost-center and senior queues, decisions with cost-center decisions visible to senior as advisory (full details, senior decides independently without forced acknowledgment), state transitions, aggregate sheet status, and permission tests including allowed self-review.
5. **Correction vertical slice**: Add returned work, correction drafts, immutable revision
   activation, evidence history, and restart of the full review path.
6. **Finance vertical slice**: Add the shared queue, finance decision restrictions, account
   movements, atomic settlement, idempotency, concurrency protection, and balance reconciliation.
7. **Visibility vertical slice**: Add role dashboard, search/filter projections, latest-effective
    and stage totals, audit timeline/table with 7-year retention policy enforcement and configuration
    audit visibility per role scope (admins see all, finance see charged accounts, managers see
    assigned cost centers), account history, and responsive Persian views.
8. **Reporting and export**: Add role-scoped reports, CSV/XLSX/PDF exports, grouped evidence ZIPs,
   public evidence-link administration, and export-security tests. Resolve FR-068's predefined
   reporting periods at query time as Jalali in-progress periods, adding `morilog/jalali` ^3 behind a
   domain value object so the strategy is swappable in one file (T312, which also owns the
   `composer.json` and licence-notice change), and amending `contracts/ocs-api.yaml` for the `period`
   filter, the `period`-plus-date-range `422`, and the resolved range and time zone in the response
   (T312). The generated TypeScript contract types are regenerated **after** both that amendment and
   T275's FR-060 amendment, never before (T124).
9. **Hardening**: Run migration, failure-injection, concurrency, target-volume, browser, RTL,
   responsive, accessibility, and recovery checks; update operational and release documentation.

**Phase 77 (2026-10-27; `T438`–`T441` delivered and verified 2026-10-28):** `T438`–`T441` refine slice 3
(purchaser vertical slice) in place; they add no delivery phase and change no phase order. `T438` is
independent and first and is complete; `T439` follows it and is complete; `T440` follows `T439`; `T441`
verifies both and is complete. They add no
migration, no schema change, and no settlement change. There is no account-replacement path: the stored
account and currency are immutable, any supplied `accountId` is refused, `T440` implements the
title-only/read-only behavior, and `T441` records the closure evidence and the accepted pre-release
compatibility impact.

**Database Portability (FR-077)**: The supported V1 backends are the Nextcloud database types
`mysql` (MySQL 8.0/8.4, MariaDB 10.6/10.11/11.4/11.8), `pgsql` (PostgreSQL 14–18), and `sqlite`
(SQLite 3.24+, declared for compatibility verification only). This set was verified from the
Nextcloud 34 Administration Manual *System requirements* and *Developer Manual — Database access*,
not inferred, and is recorded with the adopted portable rules in `research.md` Decision 16.
MariaDB 11.4 is the local development backend only; the existing MariaDB development and Docker
infrastructure is not replaced or modified, and any additional databases exist solely as CI-only
ephemeral test services.

Persistence goes through the Nextcloud database abstractions — `OCP\IDBConnection`,
`OCP\DB\QueryBuilder\IQueryBuilder`, `OCP\AppFramework\Db\QBMapper`, `OCP\DB\Types` — plus the
Nextcloud forward-only migration and schema APIs. Raw SQL, `Doctrine\DBAL\Types` constants,
delete-`LIMIT`, non-aggregated `GROUP BY` projections, and any other vendor-specific construct are
prohibited in application code and migrations.

`appinfo/info.xml` declares the supported set explicitly in its `<dependencies>` block so it is
never left implied:

```xml
<dependencies>
    <nextcloud min-version="34"/>
    <database>mysql</database>
    <database>pgsql</database>
    <database>sqlite</database>
</dependencies>
```

Verification runs as a four-job CI matrix of ephemeral database services — **MySQL**, **MariaDB**,
**PostgreSQL**, and **SQLite** — because the `mysql` type covers two distinct concrete engines and
a MariaDB pass is never treated as evidence for MySQL. Each job runs the forward-only migrations and
schema creation, the persistence/repository integration tests, representative transaction/workflow
queries, and the migration/schema compatibility checks. On top of those per-backend execution
passes, static portability checks run on every build and reject the constructs catalogued in
`research.md` Decision 16 (raw SQL, `Doctrine\DBAL\Types` constants, delete-`LIMIT`, non-aggregated
`GROUP BY` projections, and out-of-budget schema assumptions). A green MariaDB run alone is not
accepted as proof of portability. None of this touches the local development environment: MariaDB
11.4 there remains the only database, and the additional engines exist solely as CI-only ephemeral
test services.

**Deferred architecture constraint — Oracle / Enterprise compatibility**: `oci` is explicitly
outside V1 scope and MUST NOT be declared in `appinfo/info.xml`. Oracle-specific identifier and
schema limits (table names ≤ 27 including the instance prefix, boolean columns never `NOT NULL`, string
columns ≤ 4,000 characters, and the 30-character index/column/sequence limits that Nextcloud applies
when Oracle is supported) are **not** V1 requirements and are **not** adopted as blanket constraints.
No schema is reshaped and no migration is added in anticipation of Oracle support; the
`pettycash_*` namespace already satisfies every limit required by the declared V1 backends. If Oracle
support is proposed later it MUST first re-verify the exact requirements against the targeted
Nextcloud and Oracle versions — the limits above reflect Nextcloud 34 documentation and may change —
and MUST be accompanied by an explicit compatibility and migration plan approved before any schema
change.

### EffectiveDecisions projection (2026-11-27 owner-approved additive contract amendment; `T442`–`T444`)

The 2026-11-27 clarification (FR-094) adds one additive response field: `TransactionDetail.effectiveDecisions`
(`Decision[]`), the owner-approved **Option B** server-computed projection that lets the purchaser
decision summary (005 `FR-005-074`/`T090`) present each stage's effective APPROVE/REJECT decision
without client-side effectiveness rules. The contract amendment itself is already applied to
`contracts/ocs-api.yaml` by that documentation pass; this plan records the delivery approach.

**Approach:**

1. **Reuse the authoritative semantics — no new rule.** The projection reads only decisions joined
   to the transaction's **active revision** (the `SheetSummaryQuery::rowsForSheet()` join pattern:
   `pettycash_transactions.active_revision_id` → revisions → `pettycash_workflow_decisions`, at most
   one row per `(revision_id, stage)` by the existing unique index) and evaluates the existing
   `SheetTotals::effectiveOutcome(finance, senior, costCenter)`. When the effective outcome is
   `null` — the most advanced decision on the active revision is a RETURN — the projection is empty;
   otherwise it emits the recorded per-stage APPROVE/REJECT decisions ordered Cost Center →
   Senior → Finance. No status inference, no chronological segmentation, no fabricated data.
2. **Emission point.** `TransactionPayloadFormatter::detail()` merges the projection into the
   detail payload next to the unchanged `decisions[]`; because `DecisionResult.transaction`
   embeds the detail payload, the projection flows there automatically. `summary()` is unchanged.
3. **Additive compatibility.** No existing field, requirement list, `decisions[]` entry, audit
   payload, or revision field changes. The generated and hand-written types gain the field through
   `scripts/validate-openapi.sh --write` in the implementation slice (the 2026-11-27 documentation
   pass deliberately did not regenerate, so the drift gate reports the amendment until `T442`).
   Strict response-shape contract fixtures that enumerate detail properties gain the new property
   in the same slice.
4. **No access widening.** The projection reuses the `Decision` schema verbatim for callers already
   authorized to read the transaction; it adds no identity field, no new endpoint, no schema or
   migration, and no workflow state-machine, authorization, or financial-rule change.
5. **Deliberate semantic distinction (documented, not a contradiction).** `stageApprovedTotals`
   follows the stage-figures semantics (a cost-center approval still counts after a senior returns
   the transaction), while `effectiveDecisions` follows the headline `effectiveOutcome` semantics
   (a returned revision presents nothing as currently effective). `SheetTotals` documents both
   groupings deliberately; the two aggregates coexist and neither replaces the other.

**Files expected to change (`T442`–`T444`)**: `lib/Infrastructure/Http/TransactionPayloadFormatter.php`
(projection emission; `detail()` only), the effectiveness helper wiring (reusing
`lib/Domain/Expense/SheetTotals.php::effectiveOutcome()` unchanged; a domain/application-level
helper is added only if the formatter cannot reuse it directly without duplication),
`src/generated/api.ts` + `src/types/api.ts` (regenerated through `scripts/validate-openapi.sh
--write`, never hand-edited), targeted tests (formatter unit, contract service/controller, and the
ten-scenario acceptance matrix), and documentation. No migration, schema, workflow state-machine,
authorization, or financial-rule file changes.

## Complexity Tracking

No constitution violations or exceptional architecture components require justification. The
layering is contained within one deployable application and is warranted by the number of workflow,
authorization, audit, persistence, and export invariants that must remain independently testable.

**Audit Retention Policy (FR-057)**: The 7-year minimum retention requirement is implemented as a
configurable policy with a hard-coded floor of 7 years. The policy governs archival (moving to cold
storage) and availability (query scope) but never permits deletion or rewriting of business audit
records. Implementation touches:
- Persistence: the `pettycash_transaction_audit` and `pettycash_configuration_audit` tables retain
  all records indefinitely;
  retention policy metadata stored in configuration
- Domain: `AuditRetentionPolicy` value object with minimum 7-year floor
- Application: `RetentionPolicyService` for policy configuration and compliance verification
- Testing: Integration test verifies records younger than 7 years are never archived/deleted
- Documentation: `docs/audit-retention.md` (T100) documents the policy

**Configuration Audit Visibility (FR-055, FR-056)**: Configuration audit events follow role-based
scope separate from transaction audit. System administrators see all configuration audit events;
finance officers see configuration audit for accounts they charge; cost center and senior managers
see configuration audit for their assigned cost centers. This scope is enforced in
`AuditQueryService` and reflected in exports.

**Evidence Handling (FR-030, FR-074)**: Evidence files are capped at **100 MB per file by a ceiling
PettyCash enforces itself**, refusing anything larger regardless of what the host file service allows
and naming the limit in the refusal. Where the host file service imposes a *lower* limit than 100 MB
the host rejects first, and that rejection is reported as a host-limit failure rather than as the
100 MB refusal, so a test or support report can tell which ceiling stopped the upload
(FR-074, clarified 2026-10-02). Advanced evidence-specific restrictions (document classification levels,
redaction rules, watermarking, access logging beyond audit, time-limited evidence access,
evidence-type-specific permissions) explicitly deferred to V2 per FR-030. V1 permits all authorized
viewers of a transaction to access all its evidence without additional restrictions.

**Public Evidence Links (FR-031)**: Public evidence links are administrator-controlled with
configurable TTL (default 30 days, maximum 1 year) and per-access audit logging recorded in
configuration audit. Links are disabled by default, require explicit activation, and are fully audited
on create/deactivate/access.

**Amended 2026-10-07 — the token is the whole authority (`research.md` Decision 18).** The earlier
"viewer UID" wording is withdrawn for this path, because a link is consumed without authentication and
there is no UID to record. A link is consumed by **anyone who holds the unguessable token**, without
signing in and without any role or responsibility scope. Four consequences bind the implementation:

1. **Abuse control is delegated to Nextcloud's brute-force limiter.** PettyCash MUST NOT add a second
   authentication, rate-limiting, or access-control mechanism for these links — the source requirement
   §11.9 places passwords, login/logout and authentication policy in Nextcloud's hands, and a second
   mechanism is the parallel-authentication system Principle III forbids. A link request is subject to
   the platform limiter exactly as any other unauthenticated request.
2. **Every access is audited with the viewer recorded as `anonymous`** plus timestamp and IP. The field
   is never null or absent: an empty field is indistinguishable from a missing audit record during the
   access investigation the record exists to serve.
3. **The token is stored only as a hash** and disclosed once at creation, so a leaked database cannot be
   replayed into evidence access.
4. **Expired, deactivated and never-existing tokens are refused identically**, so the refusal reveals
   neither that a link ever existed nor when it lapsed. TTL and revocation are, precisely because the
   token is the whole authority, the only remaining controls.

An administrator's own view right is **not** required to create a link, and a link created for evidence
on a transaction the administrator cannot themselves view is permitted and audited as such.

**Contract gap this creates, recorded rather than left implicit:** `contracts/ocs-api.yaml` defines
`POST /evidence/{evidenceId}/links` and `POST /evidence-links/{linkId}/deactivate` but **no route that
consumes a token**. That route is now required rather than optional, it is the only route in V1
reachable without authentication, and it MUST serve evidence under FR-060's media-type policy rather than
as a raw octet-stream, because an unauthenticated inline-rendered response is the one place where a
stored media type becomes an attack surface against whoever holds the link. `tasks.md` T095 and T166
remain open, so this is settled before the work rather than during it.

**Superseded Decision Attempts (FR-085)**: A decision submitted against a transaction state that no
longer accepts it applies **no** business effect, overwrites nothing, is answered `409 Conflict` naming
that a decision is already recorded, and **is still audited as a `SUPERSEDED_ATTEMPT`** — its own event
type, neither an approval nor a rejection — naming the transaction, its active revision, the stage, the
actor, the time, the decision attempted, and the decision already in force. Implementation surfaces:
the `pettycash_transaction_audit` table gains the `SUPERSEDED_ATTEMPT` event type carrying the attempted
decision alongside the in-force one; `data-model.md`'s existing `lock_version` "optimistic checks" note
acquires the specified outcome; and the decision service performs a **server-side** state check inside
the same transaction that would otherwise record the decision. This is distinct from FR-084's command
replay: a replay returns the first outcome for the same command identifier, whereas a superseded
attempt is a *different* command against changed state, which no command identifier can detect. See
`research.md` Decision 20.

**Settlement Account Resolution (FR-040)**: At final finance approval the target account is resolved by
the sheet's currency **at that moment**. Where no active account in that currency exists, the approval is
**refused with `422`** naming the account, the transaction stays at the finance stage, and nothing is
recorded. FR-020's idempotent provisioning is **create-scoped** (first sheet creation attempt) and MUST
NOT be extended to settlement, because provisioning at approval time would book approved expense against
a balance that was never funded or approved. This is a completeness fix rather than new behaviour: the
account lookup already had to happen to satisfy FR-040, and its failure case simply had no specified
outcome. See `research.md` Decision 21.

**V1 Accessibility Floor (FR-071, FR-076)**: Each primary journey — those exercised by User Stories 1–7 —
MUST be completable using the keyboard alone, with a visible focus indicator on every interactive element
reached, across Chrome 120+, Edge 120+ and Firefox 115+ (ESR), at both viewport sizes, and under the
host's default, dark and high-contrast themes. A focus indicator the active theme renders as absent does
not satisfy the criterion, because theme coverage is part of it rather than an enhancement.
**Screen-reader semantics — form control label association, error-message association with the offending
field, and announced status for mutations — are deferred to V2** under FR-076, are struck from
`quickstart.md`, and MUST NOT be reported as met in V1 release readiness. The criterion is deliberately
scoped to the primary journeys rather than to every page so that the frontend work is bounded by the
journeys acceptance actually exercises. See `research.md` Decision 19.

**Default Account Provisioning (FR-014, FR-020)**: Purchasers with no rial account record receive a
default active rial petty-cash account auto-created on first sheet creation attempt. This idempotent
provisioning ensures seamless onboarding. **Carve-out (clarified 2026-10-08):** where a rial account
exists but is inactive, provisioning MUST NOT fire; the attempt is refused with `422` naming the
account, and FR-014's baseline is suspended until an administrator's deliberate, audited act lifts it.

**Jalali Reporting Periods (FR-068)**: Group exports accept a `period` filter alongside an explicit
custom date range. The specification was clarified on 2026-09-30, and this is the resulting design.
No fiscal-calendar configuration exists in V1; a period is derived from the calendar, never configured.

- **Calendar**: periods are **Jalali (Solar Hijri)**. This is not a free choice: every date in the
  interface is already rendered with `toLocaleDateString('fa-IR')` at ten sites across six components,
  so a Gregorian preset would return a range the user cannot map onto what they just read. A period
  therefore spans **Farvardin through Esfand**, and a **quarter begins at Farvardin**, never at a
  Gregorian quarter boundary. A Jalali year is not a Gregorian year and MUST NOT be identified by a
  Gregorian year number anywhere in the request or the response.
- **Anchor**: `month`, `quarter` and `year` each denote the period **in progress at the moment of the
  request** — the current Jalali month, quarter or year — running from its first day through its last.
  Not the previous completed period, and not a trailing window of the same length. A previous or
  trailing span is requested with the explicit custom date range that FR-068 already supports, not
  with a second preset; V1 defines exactly three period names, not six.
- **Time zone**: boundaries are resolved in the **requesting account's own time zone**, taken from that
  user's account settings, falling back to the instance's configured default when the account states
  none. No zone is hardcoded. Because the zone belongs to the caller, the resolved range is
  **user-relative**: two users in different zones asking for the same period name may obtain different
  ranges, and the response discloses the zone so that difference is explainable rather than looking
  like missing records. This is a deliberate consequence of the specification decision, recorded here
  so it is not rediscovered as a defect.
- **Boundaries**: **inclusive at both ends**. Expense dates are whole calendar dates carrying no time
  of day, so no boundary can fall inside a record and there is no half-open interval to reason about.
  A preset and the equivalent explicit date range MUST select exactly the same records. A Jalali year
  is 365 or 366 days and MUST NOT be treated as a fixed length.
- **Stored data**: periods resolve **at query time only**. Stored expense dates remain Gregorian
  calendar dates without a time zone and MUST NOT be altered, re-encoded, re-interpreted or migrated.
  No schema change accompanies this feature.
- **Conflict**: `period` and an explicit custom date range are **mutually exclusive within one
  request**. Supplying both is refused with `422` whose message names the conflict and states which of
  the two to remove. The system MUST NOT resolve the conflict by honouring one and discarding the
  other, nor by intersecting them — the same refuse-don't-ignore rule FR-064 and FR-082 already apply
  to filters.
- **Disclosure**: every response that resolved a `period` MUST state the resolved Gregorian date range
  and the time zone it was resolved in. A period in progress is necessarily incomplete, so this is what
  prevents a partial month being mistaken for a whole one.

**A boundary trap this design must not fall into (verified during planning).** Tehran is UTC+3:30, so
resolving a Jalali period and then formatting the result through UTC shifts the boundary by a full day.
Measured: Jalali 1405/7 (Mehr) begins **2026-09-23** in Tehran and renders as `2026-09-22` when
formatted in UTC; Jalali 1405 begins **2026-03-21** in Tehran and renders as `2026-03-20` in UTC. The
resolved `from`/`to` pair MUST be derived as calendar dates **in the requester's zone** and carried as
dates, never re-derived by formatting an instant through UTC. This is the single most likely
off-by-one in the feature.

**Jalali Conversion Strategy (FR-068)**: V1 requires Jalali→Gregorian conversion for period
boundaries only — no Jalali arithmetic on stored data, and the front end performs no conversion of its
own (it already renders through `Intl` via `fa-IR`). Four approaches were evaluated.

| Approach | Correctness across Jalali leap years | PHP/runtime compatibility | Maintenance | Testability | Dependency/licensing |
|---|---|---|---|---|---|
| **`ext-intl` / ICU `persian` calendar** (chosen as an *oracle*, not as the dependency) | Verified correct in this environment: Mehr = 30 days, Q3 = 93 days, years 1403 and 1408 = 366 days, 1404 and 1405 = 365 | Available here (ICU 76.1) but **not** a Nextcloud 34 requirement — core lists 19 required extensions and `intl` is not among them, and core `lib/` contains zero `IntlDateFormatter`/`Locale::` users | None | Excellent as an oracle | No dependency, but adds a hard platform requirement Nextcloud itself does not impose |
| **`morilog/jalali` v3 (chosen)** | Borkowski algorithm, same lineage as ICU's `persian` calendar, so it agrees with the `fa-IR` rendering already shipped | Requires PHP >= 7.1, so it sits inside the ACC-001 floor of 8.2–8.5 | External; 921 stars, 67 dependents, release 2025-12-25, last update 2026-07-25 | Ordinary unit tests, plus differential testing against ICU | MIT; pure PHP; **no** `ext-intl` requirement |
| **Internal conversion arithmetic** | Would have to re-derive the 33-year leap cycle by hand — the exact place hand-written calendar code fails | No constraint | High and permanent: this project would own leap-year arithmetic forever | Highest burden of all options, since every boundary becomes our test matrix | No dependency |
| **`condorcet-php/php-calendars` v3** | Mature, a maintained fork of `fisharebest/ext-calendar` | **Requires PHP 8.5+**, which would force the floor above ACC-001's 8.2+ | External | Ordinary | Varies |

**Decision: add `morilog/jalali` ^3 as a Composer dependency, and use `ext-intl`/ICU only as a test
oracle where it is available.** The deciding factor is that `ext-intl` is not a Nextcloud requirement:
depending on it alone would narrow the deployment envelope beyond what the platform guarantees, which
is the same class of mistake ACC-001 corrected. `morilog/jalali` is pure PHP, MIT, compatible with the
ACC-001 floor, and widely adopted. Because it shares the Borkowski algorithm with ICU's `persian`
calendar, the two can be **differentially tested against each other** across a large date range, which
converts the oracle into a genuine correctness gate rather than an assumption. `eram/daynum` was
considered and rejected as `v1.0.0-beta.1` with no dependents — too new to carry a financial
correctness obligation, though it is the obvious candidate to revisit. `hanifhefaz/dcter` and
`jobmetric/multi-calendar` were rejected as Laravel-oriented and multi-calendar beyond need. The
conversion is isolated behind a small value object in the domain layer so that swapping strategy later
touches one file rather than the query path.

**API and contract impact (FR-068)**: implementing this requires changes to the approved contracts,
which are therefore no longer self-consistent until they are made:

1. `period` MUST be added to the accepted report and export filter vocabulary. The vocabulary is a
   closed set established by T309/T310 and asserted as data so drift fails the suite; adding a member
   is a contract change, not an implementation detail.
2. The `422` response for a `period` plus explicit date-range conflict MUST be declared, including the
   requirement that the message name which of the two to remove.
3. The resolved Gregorian date range and the resolving time zone MUST appear in the response schema of
   whichever response carries export/report filtering, so the disclosure is contract-enforced rather
   than incidental.
4. `contracts/ocs-api.yaml` MUST be updated for all three, and the generated TypeScript contract types
   regenerated from it, so the client cannot be built against the old shape.
5. `data-model.md` records that expense dates are Gregorian calendar dates without a time zone; it
   needs no change, but a reader may now ask which calendar a *period* is in, so the Jalali definition
   belongs here in the plan and in `spec.md` FR-068 rather than in the data model.

**Planned verification (FR-068)** — each item is a distinct, independently failing assertion:

- Jalali month boundaries resolve to the correct Gregorian dates, including a 30-day month and a 31-day month.
- Jalali quarter boundaries begin at Farvardin, not at a Gregorian quarter boundary.
- Jalali year length is 365 or 366 as the calendar dictates — 1403 and 1408 as leap controls, 1404 and 1405 as non-leap — and never asserted as a constant.
- Time-zone fallback: an account that states no zone resolves against the instance default.
- Two users in different time zones requesting the same period name each receive their own correct range and the zone is disclosed in both responses.
- Inclusive first-day and last-day semantics: a record dated on the period's first day and one dated on its last day are both included.
- `period` combined with an explicit date range returns `422` naming the conflict, for both orderings and for every affected resource.
- Stored Gregorian expense dates are byte-identical before and after period resolution, and no migration is produced.
- **Differential**: the chosen library's conversion agrees with ICU's `persian` calendar across a large date range wherever ICU is present, skipping rather than failing when it is not.
- **Regression guard for the boundary trap**: a case in a non-UTC zone asserting the resolved `from` is not shifted by UTC formatting.

**Persian PDF Export Font Provenance (FR-066)**: PDF export is **in V1**, and the font it uses is an
**OFL-licensed Persian font vendored into the repository under an application-owned path**, shipped together
with its licence text. This is an already-settled architectural decision, recorded here because the
constitution requires internal architecture to be decided in the feature plan rather than assumed. It was
settled in `spec.md` FR-066 and US7/AC4 on 2026-09-30 against the alternative of generating fonts at install
time, and three reasons decided it: a vendored font renders identically in every deployment and in CI, which
a generated one does not; it keeps PDF export off any host- or container-installed font, so the result cannot
vary with the machine; and it introduces **no PHP extension requirement** — `ext-intl` is present in the
development container (ICU 76.1) but **Nextcloud 34 does not require it** (its `composer.json` lists 19
required extensions and `intl` is absent, and core `lib/` contains no `IntlDateFormatter` or `Locale::` user),
so depending on one would narrow the deployment envelope beyond what the platform guarantees — the same class
of error ACC-001 corrected. Supporting facts already verified: bidirectional shaping is **not** the obstacle,
because `tc-lib-unicode` supplies `Com\Tecnick\Unicode\Bidi` (UAX#9) and `Bidi\Shaping\Arabic` plus
`Tcpdf::setRTL()`, giving the correct reorder-then-shape order. **The concrete directory that holds the font
is an implementation detail of T109 and is deliberately not fixed here** — no font is chosen, named or
downloaded by this plan, and `l10n/` remains scoped to Persian source and generated translation artifacts
only. Note the requirement that the font and its licence text are *vendored* is architectural and settled;
only the path, the specific typeface and the licence file placement remain open, all within T109.

**Stage-Approved Totals Presentation (FR-062)**: Sheet summaries display approved totals as separate
columns — Cost Center Approved, Senior Manager Approved, Finance Approved — alongside the latest
effective outcome column. This applies to dashboards, sheet lists, sheet details, and exports.
