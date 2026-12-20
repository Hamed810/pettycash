# Implementation Plan: Returned Transaction Management and Re-review

**Branch**: `main` (feature spec branch label `012-returned-transaction-management`) | **Date**: 2026-12-06 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/012-returned-transaction-management/spec.md`

**Note**: This plan is produced by `/speckit.plan`. It resolves architecture, data-model, API, and testing decisions and stops before task generation (`/speckit.tasks`) and implementation, which require separate owner authorization.

## Summary

Feature 012 delivers four owner-approved user journeys on top of the existing Pettycash correction, revision, decision, evidence, and review architecture (Features 001–011), following the product owner's scope change (2026-12-08) that removed the standalone purchaser Returns Queue from scope:

- **US1 — Purchaser Sheets returned-transaction identification:** the existing purchaser Sheets list clearly identifies sheets containing transactions currently awaiting purchaser correction via a returned-transaction indicator on the sheet row; sheets without such transactions show no misleading indicator. Existing correction/resubmission entry points, filtering, authorization, RTL/LTR, responsive layout, and accessibility are preserved. No new API property is introduced merely to display the indicator; a compact count is included only if existing authorized server data provides one.
- **US2 — Purchaser correction:** the existing canonical correction path (`TransactionFormView.vue` + `POST /transactions/{id}/correction`, `PATCH /transactions/{id}`, `POST /transactions/{id}/resubmit`) with prominent return context, read-only historical decisions, evidence lifecycle, draft persistence, unsaved-change protection, `409` recovery, and the conditional receipt rule. Unchanged.
- **US3 — Reviewer re-review:** a minimal, additive returned-transaction section inside the existing Cost Center, Senior Manager, and Finance Manager review interfaces (queue secondary count via `correctedAwaitingDecisionCount`, per-card corrected/resubmitted indicator + revision chip, inline return-information section, effective-vs-historical decisions, three transaction filters). No manager-page redesign. Unchanged.
- **US4 — Revision history and comparison:** a read-only revision timeline and before/after field + evidence comparison reached from existing entry points, with each historical decision/audit event associated to its revision via the approved `Decision.revisionId` / `AuditEvent.revisionId` (honest unavailable until delivered). Unchanged.
- **US5 — Shared Transaction Details Modal:** a single two-tab transaction details modal presented consistently across all authorized purchaser and management entry points. Tab 1 (Transaction Information) shows active revision fields and effective decisions. Tab 2 (Previous Versions) shows all previous revisions in reverse chronological order with complete per-revision records including historical evidence membership, decisions, return reasons, and change summaries. The modal replaces the separate presentation used by each existing entry point and is the shared surface for all authorized transaction detail views.

**Technical approach:** reuse the established domain-driven PHP backend (`OCA\PettyCash`), the canonical OCS contract (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`), and the existing Vue 3 + TypeScript + `@nextcloud/vue` 9.x frontend. The only additive API surface is the owner-approved `correctedAwaitingDecisionCount` (already delivered by B01), the two optional `Decision.revisionId` / `AuditEvent.revisionId` properties (approved Option A, production implementation pending), and the optional `sheetTitle` property on the existing `GET /returns` response (approved Option A, 2026-12-07 — D5, production implementation pending; see §Data and API boundaries and `research.md` D5).

The standalone Returns Queue page (`ReturnsQueueView.vue`), its four summary cards (`ReturnsSummaryCards.vue`), its dedicated navigation entry, its router route, its queue-specific store/API surface, its localization keys, and its tests are removed from scope. The `GET /returns` backend endpoint and shared review API functionality are retained unless a separately approved contract change authorizes removal.

**Technical approach:** reuse the established domain-driven PHP backend (`OCA\PettyCash`), the canonical OCS contract (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`), and the existing Vue 3 + TypeScript + `@nextcloud/vue` 9.x frontend. The only additive API surface is the owner-approved `correctedAwaitingDecisionCount` (already delivered by B01), the two optional `Decision.revisionId` / `AuditEvent.revisionId` properties (approved Option A, production implementation pending), and the optional `sheetTitle` property on the existing `GET /returns` response (approved Option A, 2026-12-07 — D5, production implementation pending; see §Data and API boundaries and `research.md` D5). The shared Transaction Details Modal (US5) introduces no new endpoints; it consumes existing `GET /transactions/{id}`, `GET /transactions/{id}/revisions`, `GET /transactions/{id}/audit`, and evidence endpoints. No new endpoint, schema, or permission is introduced for US5 beyond the approved additive exceptions (FR-012-083). Authoritative submission timestamps (D3) may require persistence or API projection changes — these are documented in §Data and API Boundaries as minimum changes, not implemented in this plan-only batch.

## Technical Context

**Language/Version**: PHP 8.2+ (ACC-001), TypeScript 5, Vue 3, Nextcloud 34.x.

**Primary Dependencies**: `@nextcloud/vue` 9.x (approved UI library; Vuetify is not approved and MUST NOT be introduced), `@nextcloud/l10n`, `@mdi/js`, `vue-router`, Pinia stores; backend `nextcloud/ocp` `dev-stable34`, `phpoffice/phpspreadsheet` `^8.2`, `tecnickcom/tc-lib-pdf` `^2`.

**Storage**: Nextcloud-supported database backends `mysql`, `pgsql`, `sqlite` (ACC-002) via Nextcloud `IDBConnection` and forward-only migrations in `lib/Migration/`. MariaDB 11.4 is local development only. No schema change is introduced by this feature.

**Testing**: PHPUnit via `scripts/dev/phpunit` (backend); Vitest + `vue-tsc` + ESLint + Stylelint (frontend); Playwright in official Google Chrome `channel: 'chrome'` (browser acceptance and visual evidence). `npm run check` covers frontend gates only.

**Target Platform**: Nextcloud 34 application (`pettycash`, namespace `OCA\PettyCash`), served at `/var/www/html/custom_apps/pettycash` in the `pettycash-lab-*` lab; browser targets desktop and 390px mobile, Persian RTL and English LTR, light and dark themes.

**Project Type**: Web application (Nextcloud backend + Vue SPA frontend).

**Performance Goals**: V1 scale of fewer than 100 active users and fewer than 10,000 expense transactions per year; no speculative distributed systems. Queue/list reads are page-bounded; summary counts are computed server-side over the authoritative set, not by scanning a visible page.

**Constraints**: Preserve existing behavior, contracts, revision/audit integrity, server-side authorization, and settlement boundaries (FR-011-004/007). No new endpoint, schema, or permission beyond the approved additive exceptions (FR-012-083). No horizontal scroll at 390px; meaning conveyed by text/indicators, not color alone; keyboard-operable with visible focus.

**Scale/Scope**: Four user journeys, three reviewer roles, one purchaser workspace, one correction experience, one comparison experience. Reuses existing components; no parallel correction or review workflow.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle / Constraint | Assessment | Evidence |
|---|---|---|
| I. Specification before implementation | PASS | `spec.md` (clarified, checklist PASS) precedes this plan; this batch is plan-only and stops before tasks/implementation. |
| II. Preserve contracts and existing behavior | PASS | Canonical contract reused unchanged; only owner-approved additive fields (`correctedAwaitingDecisionCount` delivered; `Decision.revisionId`/`AuditEvent.revisionId` approved, pending; optional `sheetTitle` on `GET /returns` approved 2026-12-07, pending). No field is added silently; the `sheetTitle` addition is owner-approved and optional. App identity `pettycash`, namespace `OCA\PettyCash`, Nextcloud boundary unchanged. |
| III. Nextcloud-native, boundary-conscious architecture | PASS | Stays within `OCA\PettyCash` PSR-4, `appinfo/`+`lib/`+`js/`+`css/` skeleton; Vue 3 + TS; Persian RTL preserved; DB portability via Nextcloud APIs; Nextcloud auth/file/logging remain authoritative. Compatibility targets match ACC-001 (PHP 8.2+) and ACC-002 (`mysql`/`pgsql`/`sqlite`); no unregistered target change is asserted. |
| IV. Domain integrity, security, auditability | PASS | Corrections create new revisions; prior revisions/decisions intact; audit append-only; server-side authorization and financial effects unchanged; document/export access follows existing visibility. No business rule is redefined. |
| V. Verified and documented delivery | PASS | Test strategy defined (PHPUnit, Vitest, Playwright `chrome` channel); visual evidence under `artifacts/visual-review/`; risk-based focused checks named. Manual steps are identified where automation is not yet feasible. |
| VI. Small, independently reviewable task slices | PASS (deferred to tasks) | This plan defines bounded implementation units per journey; task slicing is the next authorized stage. No slice will split a mandatory safety test from its change. |
| VII. Early owner approval and explicit stop gates | PASS | Per-design owner visual approval is recorded in the canonical table below (UX-012-01 2026-12-04; UX-012-02 2026-12-05; UX-012-03 2026-12-07; UX-012-04 2026-12-07). This plan stops at the plan gate; implementation requires separate `/speckit.tasks` + `/speckit.implement` authorization. A green test is not approval. |
| VIII. Project-local visual evidence | PASS | Screenshots stored under `artifacts/visual-review/<task-id>/<iteration>/`, Git-ignored, cited by repository-relative path; no `/tmp` canonical evidence. |
| Architecture: skeleton layers | PASS | No new top-level layer; reuse `lib/` (Domain/Application/Infrastructure), `js/` (Vue), `css/`. |
| Architecture: compatibility targets | PASS | Nextcloud 34.x, PHP 8.2+ (ACC-001), TS 5, Vue 3, `mysql`/`pgsql`/`sqlite` (ACC-002). No change asserted. |
| Architecture: server-side enforcement | PASS | Capabilities (`allowedActions`), receipt rule (FR-091), and revision/decision effectiveness remain server-authoritative. |
| Architecture: revision/audit integrity | PASS | Read-only history; additive `revisionId` is non-destructive; no history rewrite. |
| Architecture: RTL + localization | PASS | `fa`/`en`, RTL/LTR, no translatable text in domain/persistence. |
| Architecture: scale | PASS | <100 users, <10k transactions/year; no speculative distribution. |
| Architecture: Chrome channel + evidence exclusions | PASS | Playwright `chrome` channel; `artifacts/visual-review/` Git- and OCI-excluded; no forced reindex. |

**Gate result:** PASS. No violations require Complexity Tracking. The owner-approved optional `sheetTitle` on `GET /returns` (D5) is an approved additive field handled per §Data and API boundaries, not a constitution violation.

### Canonical owner visual-approval record (Constitution VII)

This table is the canonical record of owner visual approval for the four UX design packages. Existing design notes mirror this status and reference this record; historical round records and approval evidence are preserved unchanged.

| Design | Scope | Approval status | Approval date | Evidence |
|---|---|---|---|---|
| UX-012-01 | US1 purchaser returned-transactions workspace (Revision 3) | Approved | 2026-12-04 | `docs/UI/012-returned-transaction-management/01-design-notes.md` §11; `01-purchaser-returns.html`; `screenshots/rev3/` |
| UX-012-02 | US2 purchaser correction | Approved | 2026-12-05 | `docs/UI/012-returned-transaction-management/02-design-notes.md` §14; `02-purchaser-correction.html`; `artifacts/visual-review/ux012-prototype-regressions/rev4/` |
| UX-012-03 | US3 reviewer re-review (minimal-additive, all three roles) | Approved | 2026-12-07 | `docs/UI/012-returned-transaction-management/03-reviewer-re-review-minimal.html`; `artifacts/visual-review/ux012-03/round-5/` |
| UX-012-04 | US4 revision history and comparison | Approved | 2026-12-07 | `docs/UI/012-returned-transaction-management/04-revision-comparison.html`; `artifacts/visual-review/ux012-04/round-4/` |

Per-design approval is design acceptance only. Final production acceptance of each implemented surface remains a separate owner gate (Constitution VII); a green test is not approval.

## Project Structure

### Documentation (this feature)

```text
specs/012-returned-transaction-management/
├── plan.md              # This file (/speckit.plan output)
├── research.md          # Phase 0 output (/speckit.plan output)
├── data-model.md        # Phase 1 output (/speckit.plan output)
├── quickstart.md        # Phase 1 output (/speckit.plan output)
├── contracts/
│   └── feature-012-contract-delta.md   # Phase 1 output — planning delta, NOT a replacement
├── spec.md              # Approved specification (unchanged by this batch)
└── checklists/
    └── requirements.md  # Specification-quality checklist (unchanged by this batch)
```

### Source Code (repository root)

```text
appinfo/                          # Nextcloud app metadata, routes (unchanged)
lib/                              # PHP backend (OCA\PettyCash)
├── Domain/                       # Entities, value objects, invariants (no NC deps)
│   ├── Workflow/                 # WorkflowDecision (carries revisionId), TransactionStatus
│   ├── Audit/                    # AuditEvent (carries revisionId)
│   └── Expense/                  # ExpenseTransaction, ExpenseSheet, TransactionRevision
├── Application/                  # Use cases / orchestration
│   ├── Workflow/                 # ManagementReviewService (getReturnsQueue, get*Queue, get*Sheet)
│   ├── Expense/                  # TransactionService, SheetService
│   └── Audit/                    # DecisionEventType
├── Infrastructure/
│   ├── Http/                     # TransactionPayloadFormatter (summary/detail/decision/evidence)
│   │                             # FinancePayloadFormatter, SheetPayloadFormatter
│   └── Persistence/              # Repositories (decisionRepository, evidenceRepository, ...)
├── Controller/                   # ReviewController (returns/decide/queues), TransactionController
└── Migration/                    # Forward-only migrations (unchanged)
js/                               # Vue 3 + TS frontend (source root `src/`)
├── src/
│   ├── views/
│   │   ├── reviews/              # ReturnsQueueView.vue (US1 standalone queue — REMOVED from scope), CostCenter/Senior/FinanceQueueView (US3)
│   │   ├── transactions/         # TransactionFormView.vue (US2), TransactionDetailView, TransactionListView
│   │   └── sheets/               # SheetListView.vue (US1 sheet-level returned indicator), SheetDetailView, SheetFormView
│   ├── components/
│   │   ├── review/               # SheetDetailsModal, TransactionReviewCard, TransactionInlineDetail,
│   │   │                         # ReviewStageMarkers, ReviewDecideActions, PriorDecisionHistory,
│   │   │                         # RevisionInfo, StatusBadge, queueColumns.ts (shared; returned queue-specific columns superseded)
│   │   ├── evidence/             # EvidenceList, EvidenceUploader, EvidencePreview
│   │   ├── audit/                # RevisionHistory.vue (US4 entry)
│   │   ├── transactions/         # TransactionSurface.vue (purchaser sheet workspace dialog), TransactionDetailsModal.vue (US5 shared modal),
│   │   │                         # TransactionInformationTab.vue (US5 Tab 1), TransactionRevisionHistoryTab.vue (US5 Tab 2)
│   │   ├── common/               # CalendarDatePicker.vue (Jalali/Gregorian reuse)
│   │   └── shared/               # ResponsiveTable, StatusBadge, UnsavedChangesDialog
│   ├── composables/              # useUnsavedChangesGuard.ts
│   ├── stores/                   # reviews.ts (returnsQueue, fetchReturnsQueue — queue-specific surface superseded by US1 Sheets consolidation)
│   ├── services/                 # reviewsApi.ts (fetchReturnsQueue, ... — shared GET /returns client retained; queue-specific consumers superseded)
│   ├── types/                    # api.ts (TransactionSummary, TransactionDetail, Decision, AuditEvent, ...)
│   └── l10n.ts + ../l10n/fa.json # Localization
└── tests/                        # Vitest unit/component; tests/E2E Playwright (chrome channel)
css/                              # Styles (unchanged)
docs/UI/012-returned-transaction-management/  # Approved UX prototypes + design notes (unchanged)
artifacts/visual-review/          # Generated visual evidence (Git-ignored)
```

**Structure Decision:** Single Nextcloud application with the established DDD backend (`lib/`) and Vue SPA (`src/`). No new top-level layer. US1 extends `ReturnsQueueView.vue`; US2 reuses `TransactionFormView.vue`; US3 adds minimal additive elements to the three existing queue views and their sheet-details modal/card/inline-detail components; US4 adds a read-only comparison reached from existing entry points and reuses `components/audit/RevisionHistory.vue`; US5 introduces `src/components/transactions/TransactionDetailsModal.vue`, `TransactionInformationTab.vue`, and `TransactionRevisionHistoryTab.vue`, integrated with `TransactionSurface.vue`, `TransactionDetailView.vue`, `TransactionReviewDetailView.vue`, `FinanceReviewView.vue`, and `TransactionInlineDetail.vue`.

## Implementation Strategy

Implementation is grouped into bounded, independently reviewable units per journey. Each unit names its reusable components, its API boundary, and its focused checks. Task generation and sequencing belong to `/speckit.tasks` (not authorized here).

### Completed baseline (do NOT recreate)

The following are verified, shipped baseline and MUST NOT be re-implemented:

- **B01 `manager-returned-count-scope`** — additive server-side `correctedAwaitingDecisionCount` on Cost Center, Senior, and Finance queue/sheet responses; consumed by the three queue views; `financeReturnedCount` unchanged. (FR-012-040/041/054, FR-012-083; SC-012-004.)
- **B02 `manager-historical-decision-projection`** — effective current-revision decisions sourced from `effectiveDecisions`; historical `decisions[]` remain read-only history. (FR-012-046; SC-012-005.)
- **B03 `finance-revision-decision-gating`** — Finance decision gating uses effective current-revision decisions. (FR-012-046/047; SC-012-005.)
- **Follow-up `manager-effective-decision-unknown-indicator`** — `effectiveDecisions` `undefined` → unavailable, `[]` → no decision yet, delivered APPROVE/REJECT → effective; all three roles. (FR-012-046.)

### Future implementation units (planned, not authorized)

**US1 — Purchaser Sheets returned-transaction identification** (`src/views/sheets/SheetListView.vue`, `src/components/shared/StatusBadge.vue`). Minimal, not authorized for implementation in this batch.
- Add a returned-transaction indicator to each sheet row in the Sheets list, clearly identifying sheets that contain one or more transactions currently awaiting purchaser correction (FR-012-100).
- Do not show a returned-transaction indicator on sheets without such transactions (FR-012-101).
- Include a compact returned-transaction count only if existing authorized server data for the sheet provides an accurate count (FR-012-102); otherwise show the indicator without a count.
- Do not introduce a new API property merely to display the indicator (FR-012-103); derive from existing authorized sheet/transaction data only.
- **Confirmed data source (T068 resolved):** `SheetSummary` carries no per-sheet returned-transaction count. The indicator is derived from `fetchAllReturnsQueue()` (`src/services/reviewsApi.ts:233`, existing `GET /returns` client): all `TransactionSummary` items with `status === 'AWAITING_PURCHASER_CORRECTION'` are grouped by `sheetId` into the set of sheet IDs that contain returned transactions; each `SheetSummary` row checks membership. No new API property, endpoint, or database query per sheet. If the fetch fails, no indicator is shown — failed/incomplete data is never interpreted as confirmation that a sheet has no returned transactions.
- Indicators refresh on mount and after successful resubmission (when the list remounts on return from the sheet detail surface, `onMounted` re-fetches the sheets list and the returns set alongside it).
- Preserve existing returned-transaction filtering, correction/resubmission entry points, and authorization (FR-012-104, FR-012-105, FR-012-106).
- Indicators update after successful resubmission or refresh (FR-012-107).
- Preserve Persian RTL, English LTR, responsive layout, and accessibility (FR-012-108).
- The standalone `ReturnsQueueView.vue`, `ReturnsSummaryCards.vue`, queue-specific store/API surface, router route, navigation entry, localization keys, and tests are removed from scope; `GET /returns` backend endpoint and shared review API functionality are retained unless separately approved for removal.

**US2 — Purchaser correction** (reuse `TransactionFormView.vue`, `CalendarDatePicker.vue`, `EvidenceList/Uploader/Preview.vue`, `UnsavedChangesDialog.vue`, `useUnsavedChangesGuard.ts`; `components/audit/RevisionHistory.vue` entry).
- Prominent return panel (reason, reviewer, stage, timestamp) + read-only authorized historical decisions.
- Draft save without resubmit (labelled working correction, not an official revision); conditional receipt rule at resubmit (FR-091/FR-012-024); unsaved-change guard (cancel/Escape/nav/back/tab-close; pristine no prompt; Escape=Stay; no merge on `409`); `409` refetch + fresh-version retry; success restarts at Cost Center and retains prior revisions/decisions.
- No parallel correction path (FR-012-029); unsubmitted draft never shown to unauthorized reviewers (FR-012-030).

**US3 — Reviewer re-review (minimal-additive)** (`CostCenterQueueView.vue`, `SeniorQueueView.vue`, `FinanceQueueView.vue`, `SheetDetailsModal.vue`, `TransactionReviewCard.vue`, `TransactionInlineDetail.vue`, `ReviewStageMarkers.vue`, `PriorDecisionHistory.vue`, `RevisionInfo.vue`).
- Additive only: (A) corrected/resubmitted badge + `rev N` chip on the card (derived from `activeRevision.number`); (B) inline return-information section (returning stage, reviewer identity/role, reason, timestamp, returned revision) with honest `Unavailable`; (C) effective-vs-historical decisions already shipped (B02/B03) incl. undelivered/empty/delivered tri-state; (D) sheet-level secondary count consuming `correctedAwaitingDecisionCount` (B01); (E) three filters (All = union; Initial and Corrected mutually exclusive) inside the modal.
- Preserve manager architecture, eligibility, Finance retention (FR-009-038/040), settlement (FR-011-004/007); no new primary status (FR-012-081).

**US4 — Revision history and comparison** (reuse `components/audit/RevisionHistory.vue`, `TransactionDetailView.vue`, `TransactionInlineDetail.vue`; revision/evidence repositories).
- Read-only timeline (active + superseded), before/after field diff with changed-field text tags, evidence added/removed/replaced, historical return reasons and decisions associated to revisions via `Decision.revisionId` / `AuditEvent.revisionId` (honest unavailable until delivered), multiple cycles, no unauthorized draft (FR-012-060–068).

**US5 — Shared Transaction Details Modal** (new components `TransactionDetailsModal.vue`, `TransactionInformationTab.vue`, `TransactionRevisionHistoryTab.vue`; integrated with `TransactionSurface.vue`, `TransactionDetailView.vue`, `TransactionReviewDetailView.vue`, `FinanceReviewView.vue`, `TransactionInlineDetail.vue`).
- Single two-tab modal: Tab 1 (Transaction Information) displays active revision fields and effective decisions from `effectiveDecisions`; Tab 2 (Previous Versions) displays all previous revisions in reverse chronological vertical timeline with complete per-revision records (fields, evidence, decisions, return reasons, timestamps, change summaries).
- Shared modal header: transaction identifier, title, associated expense sheet, status, amount and currency, active revision number, number of completed return events — consistent across purchaser and all management roles.
- Tab 1 shows original submission timestamp and active revision submission timestamp from authoritative persisted submission event (D3); no duplicated active evidence list; effective decisions never client-derived (FR-012-086–087).
- Tab 2 supports any number of correction cycles; historical decisions remain visible after final approval but never satisfy active revision approval eligibility; evidence changes classified as added/deactivated/unchanged only, no fabricated replacement (D2/D4, FR-012-089–090).
- Decision-maker cost center not introduced (D1); historical cost center displayed from corresponding historical revision (FR-012-091).
- Missing historical information explicitly distinguished (no decision / no previous revision / no evidence / information unavailable / information inaccessible) with no fabricated metadata (FR-012-092).
- Compatibility preserved: financial calculations, approval eligibility, return/resubmission behavior, historical decision isolation, evidence lifecycle, access-control boundaries, en/fa localization, LTR/RTL, responsive 390px mobile (FR-012-093).
- No new workflow behavior; existing authorized transaction actions preserved (FR-012-094).
- Integration: existing entry points (`TransactionSurface.vue`, `TransactionDetailView.vue`, `TransactionReviewDetailView.vue`, `FinanceReviewView.vue`, `TransactionInlineDetail.vue`) launch the shared modal; each role sees only authorized data; server-side authorization remains authoritative.
- No new endpoint/schema/permission for US5 beyond approved additive exceptions (FR-012-083). Authoritative submission timestamp projection (D3) may require persistence/API changes — documented as minimum changes in §Data and API Boundaries, not implemented here.

### Contract delta (planned production work, approved Option A)

- Add optional `revisionId: uuid` to `Decision` and `AuditEvent` in the canonical contract (not in any `required` list), populate in `TransactionPayloadFormatter::decision()` and the audit formatter from the existing internal `WorkflowDecision.revisionId` / `AuditEvent.revisionId`, add frontend `revisionId?: string` to `Decision`/`AuditEvent`, and add contract/integration tests. The canonical contract file itself is edited only in the authorized implementation stage; this plan records the delta in `contracts/feature-012-contract-delta.md`.

### Requirement coverage map (all specification requirements represented)

| Requirement group | Story | Plan section |
|---|---|---|
| FR-012-100–108 (Sheets list returned-transaction identification) | US1 | Implementation Strategy → US1; Data and API Boundaries; Testing Strategy |
| FR-012-020–030 (correction, evidence, draft, receipt rule, unsaved guard, 409, resubmit, single path) | US2 | Implementation Strategy → US2; research D9 |
| FR-012-040–054 (re-review, secondary count, indicator, filters, effective-vs-historical, eligibility, retention, settlement) | US3 | Implementation Strategy → US3; research D1–D3 |
| FR-012-060–068 (revision comparison, field/evidence diff, revision association, honest unavailable, read-only) | US4 | Implementation Strategy → US4; research D4; contracts delta |
| FR-012-080–083 (cross-cutting preservation, supplementary indicator, localizable, no API/DB/permission expansion) | All | Data and API Boundaries; Constitution Check; contracts delta |
| FR-012-084–095 (shared transaction details modal) | US5 | Implementation Strategy → US5; Data and API Boundaries; Testing Strategy |

> **Superseded:** FR-012-001–019 (standalone Returns Queue workspace: four summary cards, independent search/filter/sort/pagination, dedicated navigation) are superseded by the owner decision (2026-12-08) and removed from the coverage map. They are preserved as historical evidence in `spec.md` (§4.1, marked superseded).

| Success criterion | Plan coverage |
|---|---|
| SC-012-001 | US1 (sheet-level returned-transaction indicator on Sheets list) |
| SC-012-002 | US2 (resubmit restarts at Cost Center, retains revision/decisions) |
| SC-012-003 | US2 (conditional receipt rule) |
| SC-012-004 | US3 + B01 baseline (consistent indicator + count) |
| SC-012-005 | US3 + B02/B03 baseline (effective vs historical) |
| SC-012-006 | US4 (before/after + revision association) |
| SC-012-007 | US2 (409 refetch + fresh retry, no merge) |
| SC-012-008 | US2 (unsaved guard, pristine no prompt) |
| SC-012-009 | US1/US3 (fa RTL desktop+390px, en LTR, keyboard, no h-scroll) |
| SC-012-010 | US3/US4 (honest unavailable, no fabrication) |
| SC-012-011 | US5 (shared modal identical structure across roles; effective decisions server-sourced; no duplicated active evidence) |
| SC-012-012 | US5 (reverse chronological timeline; complete per-revision records; multiple correction cycles) |
| SC-012-013 | US5 (evidence membership reconstructable; added/deactivated/unchanged only; no replacement claims) |
| SC-012-014 | US5 (submission timestamps from authoritative source; missing timestamp → unavailable state) |

> **Superseded:** SC-012-011 (four summary cards, sum invariant, stable counts, card filter) and SC-012-012's workspace-quantity claims are superseded by the owner decision (2026-12-08). SC-012-012's cross-stage return-detail authorization requirement is preserved under US3.

## Data and API Boundaries

**Authoritative contract:** `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` (unchanged by this plan).

**Reused surfaces (no expansion):** `GET /returns`, `GET`/`PATCH /transactions/{transactionId}`, `POST /transactions/{transactionId}/correction`, `POST /transactions/{transactionId}/resubmit`, `GET /transactions/{transactionId}/revisions`, `GET /transactions/{transactionId}/audit`, `/transactions/{transactionId}/evidence`, `/evidence/{evidenceId}`, `/queues/{stage}`, `/queues/cost-center/sheets/{sheetId}`, `/queues/senior/sheets`, `/queues/finance/sheets`.

**Approved additive exceptions (FR-012-083):**
1. `correctedAwaitingDecisionCount` — delivered by B01 (baseline).
2. `Decision.revisionId: uuid` — approved Option A (2026-12-06), implemented and verified in Batch 02.
3. `AuditEvent.revisionId: uuid` — approved Option A (2026-12-06), implemented and verified in Batch 02.
4. `sheetTitle: string` on the existing `GET /returns` response object — approved Option A (2026-12-07, D5), implemented and verified in Batch 02; optional, populated from the authoritative cost-sheet title, no new endpoint.

**Verified data availability (no new field needed):**
- Returning stage / reviewer identity / reviewer role / return reason / return timestamp: present on the RETURN `Decision` delivered as `latestDecision` (list/returns), `managerDecision` (Cost Center per-sheet), `seniorDecision` (Senior per-sheet), and the return `Decision` in `decisions[]` (detail). The `Decision` schema already carries `stage`, `actor{displayName,role}`, `explanation`, `decidedAt`.
- Corrected/resubmitted indicator and revision number: derived from authoritative `activeRevision.number` (`> 1` ⇒ corrected at least once; display `number`).
- Per-row reviewer eligibility: existing `managerState` / `seniorState` / `financeStatus` + `allowedActions`.

**Authoritative submission timestamps (D3):**
- `TransactionRevision.activatedAt` records the instant a revision is activated via `activate()`, which is called both for initial submission (`SubmitSheet::execute()` → `$sheet->submit()` → `$transaction->activate()`) and for resubmission (`ResubmitCorrection::execute()` → `$transaction->resubmitCorrection()` → `$this->activate()`). `activatedAt` is persisted in `pettycash_transaction_revisions.activated_at` but is NOT exposed in the frontend `Revision` type (`src/types/api.ts`) — the type exposes `createdAt` only.
- `createdAt` records revision construction time (at draft creation) and CAN precede actual submission; it is NOT the submission timestamp.
- `TransactionRevision.createdAt` and `activatedAt` are distinct fields; `activatedAt` is overwritten on every activation (both initial submission and resubmission set it), so a superseded revision's `activatedAt` remains but does not reflect the current submission.
- No per-transaction `SUBMITTED` audit event exists — the `SUBMITTED` event is sheet-level (`transaction_id => null`). The per-transaction `ROUTED` event is about routing, not submission.
- **Minimum change (not implemented in this batch):** expose `activatedAt` on the API `Revision` type and in `TransactionPayloadFormatter::revision()`, or add a dedicated submission timestamp projection. If implemented, verify compatibility with existing consumers and document data limitations for historical records without recoverable submission timestamps.
- For historical records without a recoverable authoritative submission timestamp, display a localized unavailable state; do not fabricate.

**Historical evidence membership (D4):**
- `Evidence.originRevisionId` links evidence to the revision it was uploaded against; persisted in `pettycash_evidence.origin_revision_id`.
- Evidence is NOT carried forward to new revisions — `TransactionRevision::correction()` does not copy evidence, and each evidence item retains a fixed `originRevisionId`. Revision 2 does not automatically contain Revision 1's evidence.
- `DbTransactionRevisionRepository::hasActiveEvidence()` scopes to transaction level (`WHERE transaction_id = ? AND active = true`), not revision level.
- **Minimum change (not implemented in this batch):** reconstruct per-revision evidence membership by considering which evidence was active at each revision's submission time, rather than relying on `originRevisionId` alone. If implemented, preserve deactivation metadata (`deactivatedBy`, `deactivatedAt`, `deactivationReason`) and authorized preview/download.
- Evidence deactivation sets `active = false` without physical deletion; historical representation of earlier revisions is preserved.

**Approved field — owning sheet title on `GET /returns` (D5, Option A 2026-12-07):**
- `GET /returns` emits `TransactionSummary` with `sheetId` and the optional `sheetTitle` populated from the authoritative `ExpenseSheet::title` (implemented and verified in Batch 02). The contract attaches `sheetTitle`/`sheetOwner*` on `GET /queues/finance` items (`ReviewController::financeQueueItems`) and the returns projection reuses the same authoritative source. With the standalone Returns Queue removed from scope (owner decision 2026-12-08), FR-012-004 is superseded; `sheetTitle` remains available on `GET /returns` as shared backend functionality but is not consumed by a standalone queue page. `GET /returns` itself and its shared review functionality are retained unless a separately approved contract change authorizes removal.

## Testing Strategy

**Backend (PHPUnit via `scripts/dev/phpunit`):**
- Projection tests: `TransactionPayloadFormatter::summary/detail/decision` emit return context from the RETURN decision; `decision()` emits `revisionId` when present (once implemented); audit formatter emits `revisionId`.
- Queue tests: `getReturnsQueue` returns awaiting-correction transactions with `latestDecision`; `correctedAwaitingDecisionCount` semantics (B01) remain green.
- Authorization tests: restricted fields yield honest unavailable; no unauthorized draft or reviewer identity disclosed; no permission expansion.
- Revision/decision tests: effective-vs-historical (B02/B03) and revision association remain correct; `undefined`/`[]`/delivered tri-state.

**Frontend (Vitest + `vue-tsc`):**
- US1: sheet-level returned-transaction indicator on `SheetListView` rows identifies sheets with transactions currently awaiting purchaser correction; sheets without such transactions show no indicator; indicator updates after successful resubmission or refresh; `fa` RTL / `en` LTR at desktop and 390px; keyboard visible focus; no horizontal scroll at 390px; meaning not color-only. Standalone queue tests (ReturnsQueueView, ReturnsSummaryCards, toolbar, four summary cards) are removed from scope.
- US2: return panel prominence; draft save vs resubmit; conditional receipt refusal naming offenders; unsaved guard (cancel/Escape/nav/back/tab-close; pristine no prompt; Escape=Stay; no merge on `409`); resubmit restarts at Cost Center and retains revisions/decisions.
- US3: secondary count = corrected transactions currently requiring the reviewer's decision, independent of returning role; indicator + revision chip; three-filter partition (All = Initial ∪ Corrected, no overlap); effective-vs-historical; ineligible not counted/no action; Finance `Awaiting correction` retention.
- US4: active + historical identification; changed-field text tags; evidence diff; decision/audit revision association or honest unavailable; read-only; no unauthorized draft.
- US5 (shared modal): identical header + two-tab structure across purchaser and all management roles; Tab 1 active revision fields + effective decisions from `effectiveDecisions`; Tab 2 reverse chronological timeline with complete per-revision records; submission timestamps from authoritative source; missing timestamp → unavailable state; evidence changes as added/deactivated/unchanged only; decision-maker cost center absent (historical revision cost center shown instead); honest unavailable for missing historical information; no fabricated metadata; en/fa localization, LTR/RTL, responsive 390px; keyboard visible focus; server-side authorization governs all visibility.

**Browser acceptance (Playwright, official Google Chrome `channel: 'chrome'`):**
- Required evidence only in Chrome; desktop + 390px; `fa` RTL and `en` LTR; keyboard visible focus; no horizontal scroll at 390px; meaning not color-only; dark theme; zero console errors.
- Screenshots under `artifacts/visual-review/<task-id>/<iteration>/`, cited by repository-relative path. If Chrome is unavailable, stop and report the blocker.

**Sequencing:** focused checks per implementation unit; broader `npm run check` + `scripts/dev/phpunit` at phase/milestone boundaries. Do not rerun unchanged broad suites after each small unit. Record checks actually executed vs deferred.

## Dependencies and Risks

- **D5 sheetTitle (implemented in Batch 02):** the owner-approved optional `sheetTitle` on `GET /returns` (Option A, 2026-12-07) was implemented and verified in Batch 02. With the standalone queue removed from scope, FR-012-004 is superseded; `sheetTitle` remains available on `GET /returns` as shared backend functionality but is not consumed by a standalone queue page.
- **D4 revisionId (implemented in Batch 02):** `Decision.revisionId` / `AuditEvent.revisionId` were implemented and verified in Batch 02; US4 association uses the delivered `revisionId` when present, honest unavailable state (FR-012-066) when absent; no fabrication.
- **D6 Jalali/Gregorian date selection:** no longer required for US1 (standalone queue toolbar date filtering removed). Reuse `CalendarDatePicker.vue` elsewhere if suitable; otherwise record the gap (no new dependency without approval).
- **D7 responsive toolbar 1201px:** no longer required for US1 (standalone queue toolbar removed). The existing Sheets list toolbar already satisfies FR-071 responsive requirements.
- **Dark theme:** production obligation; use Nextcloud theme tokens (approved prototypes are light).
- **Save-first resubmit semantics:** canonical resubmit uses the stored version and does not auto-persist unsaved edits; any auto-save-then-resubmit UX is a planning obligation, not an approved change.
- **No scope creep:** no new endpoint/schema/permission beyond approved exceptions; no manager-page redesign; no parallel correction/review workflow; no standalone Returns Queue.

## Complexity Tracking

> No constitution violations; no entries required. The owner-approved optional `sheetTitle` on `GET /returns` (D5) is an approved additive field (see §Data and API boundaries), not a complexity exception.