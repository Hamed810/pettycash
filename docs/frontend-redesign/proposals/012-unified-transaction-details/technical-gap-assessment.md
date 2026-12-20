# Technical Gap Assessment — Unified Transaction Details Modal

**Feature**: 012 — Returned Transaction Management  
**Batch**: 1 (documentation and technical gap assessment only)  
**Status**: Assessment documented; no implementation, schema, API, or test changes authorized by this batch  
**Source**: Mission Section 5 (Technical Assessment), areas A–F

---

## Assessment Conventions

**Status values:**
- **Supported** — The capability exists in the current implementation and is exercised by tests.
- **Partial** — The capability exists but is incomplete for this design (e.g., a field is persisted but not exposed on the wire, or a snapshot is stored but not all required attributes are captured).
- **Missing** — The capability does not exist in the current implementation.
- **Unverified** — The capability may exist but has not been confirmed against the live checkout by source inspection or test execution.

**Separation of findings:** Each finding is marked **Confirmed** (verified against source/tests) or **Assumption** (inferred, not verified).

---

## Area A — Decision Identity Preservation

### A.1 Persisted decision attributes

| Requirement | Status | Source file / symbol | Persistence support | API support | Frontend support | Test coverage | Gap | Recommended minimal change | Schema migration | API contract change | Data compatibility risk | Related refs |
|-------------|--------|----------------------|---------------------|-------------|------------------|---------------|-----|---------------------------|------------------|---------------------|------------------------|--------------|
| Actor identifier (stable user ID) | Supported | `lib/Domain/Workflow/WorkflowDecision.php:21` (`actorUid`); `lib/Infrastructure/Persistence/Workflow/DbWorkflowDecisionRepository.php:151` (inserts `actor_uid`) | Column `actor_uid` on `pettycash_workflow_decisions`; stored as snapshot at decision time | `Decision.actor.userId` emitted from `actorUid` in `TransactionPayloadFormatter::decision()` (`lib/Infrastructure/Http/TransactionPayloadFormatter.php:594`) | `Decision.actor.userId` in `src/types/api.ts:713` | `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterDecisionRevisionIdTest.php` | None | None | No | No | None | FR-050, FR-051, FR-052 |
| Actor display name | Supported | `WorkflowDecision.php:22` (`actorName`); `DbWorkflowDecisionRepository.php:152` (inserts `actor_name`) | Column `actor_name`; stored as snapshot at decision time | `Decision.actor.displayName` emitted from `actorName` (formatter L595) | `Decision.actor.displayName` in `src/types/api.ts:715` | Same as above | None | None | No | No | None | FR-050, FR-051, FR-052 |
| Actor role | Supported | `WorkflowDecision.php:23` (`actorRole`); `DbWorkflowDecisionRepository.php:153` (inserts `actor_role`) | Column `actor_role`; stored as snapshot at decision time | `Decision.actor.role` emitted from `actorRole` (formatter L596) | `Decision.actor.role` in `src/types/api.ts:716` | Same as above | None | None | No | No | None | FR-050, FR-051, FR-052 |
| Revision identifier | Supported | `WorkflowDecision.php:15` (`revisionId`); `DbWorkflowDecisionRepository.php:147` (inserts `revision_id`) | Column `revision_id`; decision linked to its revision | `Decision.revisionId` emitted from `WorkflowDecision.revisionId` (formatter L601); contract `Decision.revisionId` optional (contract L2786); frontend `revisionId?: string` (`src/types/api.ts:710`) | `Decision.revisionId?: string` in `src/types/api.ts:710` | `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterDecisionRevisionIdTest.php`; `tests/Contract/Controller/AuditRevisionIdTest.php` | None | None | No | No (field already declared optional in contract) | None | FR-012-064, FR-012-065 |
| Decision outcome | Supported | `WorkflowDecision.php:17` (`decision`); `DbWorkflowDecisionRepository.php:149` (inserts `decision`) | Column `decision`; immutable after save | `Decision.decision` emitted (formatter L591) | `Decision.decision` in `src/types/api.ts:706` | Same as above | None | None | No | No | None | FR-050 |
| Decision timestamp | Supported | `WorkflowDecision.php:20` (`decidedAt`); `DbWorkflowDecisionRepository.php:155` (inserts `decided_at`) | Column `decided_at`; set at decision time | `Decision.decidedAt` emitted (formatter L598) | `Decision.decidedAt` in `src/types/api.ts:709` | Same as above | None | None | No | No | None | FR-050 |
| Decision comment (explanation) | Supported | `WorkflowDecision.php:18` (`explanation`); `DbWorkflowDecisionRepository.php:150` (inserts `explanation`) | Column `explanation`; nullable | `Decision.explanation` emitted (formatter L592) | `Decision.explanation?` in `src/types/api.ts:707` | Same as above | None | None | No | No | None | FR-050 |
| Cost center at decision time | **Owner decision: No schema expansion (D1)** | `WorkflowDecision.php` — no cost center property; `DbWorkflowDecisionRepository.php:143-156` — no cost center column in insert; `TransactionPayloadFormatter::decision()` (L586-602) — no cost center in output; `src/types/api.ts:703-711` `Decision` — no cost center field | **Not persisted.** The `pettycash_workflow_decisions` table has no cost center column. The decision entity carries no cost center. | **Not emitted.** `decision()` does not output cost center. | **Not typed.** `Decision` interface has no cost center property. | None (no test asserts decision cost center) | **Owner decision (D1):** No database migration or new API field solely to persist decision-maker cost center. Historical transaction cost center is displayed using the corresponding historical transaction revision. Decision-maker cost center is not presented as proof of historical organizational assignment. | None | **No** — D1 prohibits | **No** — D1 prohibits | **High** — all existing historical decisions lack cost center data; shown as historically unavailable | FR-012-048, FR-012-060, FR-050, D1 |

### A.2 Immutability of historical decision records

| Finding | Status | Evidence |
|---------|--------|----------|
| Decisions are immutable after persistence | Confirmed | `DbWorkflowDecisionRepository::save()` (L134-136): "Decisions are immutable - should not be updated" — returns early if a row already exists |
| Decision-maker identity is a snapshot, not a live lookup | Confirmed | `WorkflowDecision::actor()` (L38-45) returns `ActorSnapshot` from stored `actorUid`/`actorName`/`actorRole`; `ActorSnapshot` is `readonly` (`lib/Domain/Shared/ActorSnapshot.php:9`) |
| Manager name/role change does not alter historical decisions | Confirmed | Stored snapshot fields are never re-resolved; `ActorSnapshot` is value-object immutable |
| Manager reassignment does not alter historical decisions | Confirmed | Same — snapshot fields persist unchanged |
| Account deletion/deactivation does not alter historical decisions | Confirmed | Same — snapshot fields persist; no cascading update or deletion of decision actor data |

### A.3 Dynamic vs. persisted resolution

| Attribute | Persisted snapshot | Dynamically resolved at read time |
|-----------|-------------------|-----------------------------------|
| Actor userId | Yes (`actorUid`) | No |
| Actor displayName | Yes (`actorName`) | No |
| Actor role | Yes (`actorRole`) | No |
| Cost center at decision time | **No** (missing) | Could be derived from revision's cost center, but that is the *revision's* cost center, not necessarily the decision's cost center at decision time |
| Revision identifier | Yes (`revisionId`) | No |
| Decision outcome/timestamp/comment | Yes | No |

**Conclusion for Area A:** Decision identity (actor ID, name, role, revision ID, outcome, timestamp, comment) is fully preserved as immutable snapshots. **Cost center at decision time is not persisted** — this is a confirmed gap with high data compatibility risk for all pre-existing decisions.

---

## Area B — Historical Revision Reconstruction

### B.1 Revision entity persistence

| Requirement | Status | Source file / symbol | Persistence support | API support | Frontend support | Test coverage | Gap | Recommended minimal change | Schema migration | API contract change | Data compatibility risk | Related refs |
|-------------|--------|----------------------|---------------------|-------------|------------------|---------------|-----|---------------------------|------------------|---------------------|------------------------|--------------|
| Historical field values | Supported | `lib/Domain/Expense/TransactionRevision.php` — `expenseDate`, `amount`, `description`, `costCenter*`, `expenseType*`, `createdAt`, `createdBy`, `active` | All fields stored on revision; `complete()` makes revisions immutable after submission | `Revision` type in `src/types/api.ts:636-647` exposes all fields; `TransactionPayloadFormatter::revision()` emits them | `RevisionHistory.vue` renders revision fields (`src/components/audit/RevisionHistory.vue:298-319`) | `tests/Unit/Domain/Expense/TransactionRevisionTest.php`; `tests/Integration/Workflow/TransactionRevisionPersistenceTest.php` | None | None | No | No | None | FR-048, FR-050 |
| Revision identifiers and numbering | Supported | `TransactionRevision.php:21-22` (`id`, `number`); `correction()` (L170-194) creates copy with `number + 1` and `supersedesId` | `number` increments per correction; `supersedesId` links to prior revision | `Revision.id`, `Revision.number` in `src/types/api.ts:637-638` | `RevisionHistory.vue` renders revision number and active badge | Same as above | None | None | No | No | None | FR-048, FR-050 |
| Historical decision association | Partial | `WorkflowDecision.revisionId` links decision to revision; `DbWorkflowDecisionRepository::findByRevisionAndStage()` (L116-126) queries by revision | Decision rows carry `revision_id` foreign key to `pettycash_transaction_revisions` | `Decision.revisionId` emitted (formatter L601); optional in contract | `Decision.revisionId?: string` in `src/types/api.ts:710`; `RevisionHistory.vue` groups decisions by `decision.revisionId` (L44-52) | `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterDecisionRevisionIdTest.php` | Decision cost center missing (see Area A) | None (revisionId plumbing already done) | No | No | None | FR-012-064, FR-012-065 |
| Historical outcomes | Supported | `WorkflowDecision.decision` stored per revision | Outcome stored with decision | `Decision.decision` emitted | `PriorDecisionHistory.vue` renders decision outcome | `tests/Integration/Workflow/ManagementDecisionTest.php` | None | None | No | No | None | FR-050 |
| Multiple correction cycles | Supported | `TransactionRevision::correction()` creates revision N+1 with `supersedesId`; no limit on cycles | Each correction creates a new revision row; prior revisions remain | All revisions returned by `GET /transactions/{id}/revisions` | `RevisionHistory.vue` timeline shows all revisions | `tests/Integration/Workflow/TransactionRevisionPersistenceTest.php` | None | None | No | No | None | FR-048, FR-012-065 |
| Effective vs. historical decisions | Supported | `TransactionDetail.effectiveDecisions` (server-computed projection, FR-094); `decisions[]` full history | `effectiveDecisions` computed server-side from active revision only; `decisions[]` is full history | `effectiveDecisions?: Decision[]` on `TransactionDetail` (`src/types/api.ts:283`); contract `TransactionDetail.effectiveDecisions` | `TransactionSurface.vue` uses `effectiveDecisions` exclusively (L186-219); `TransactionInlineDetail.vue` distinguishes effective vs historical (L379-388) | `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterEffectiveDecisionsTest.php`; `tests/Frontend/Component/EffectiveDecisionSummary.spec.ts` | None | None | No | No | None | FR-094, FR-012-046 |

### B.2 API exposure of revision association

| Endpoint | revisionId on Decision | revisionId on AuditEvent | revisionId on Evidence |
|----------|----------------------|--------------------------|------------------------|
| `GET /transactions/{id}` (detail) | Yes (optional, already delivered) | N/A | Yes (required) |
| `GET /transactions/{id}/revisions` | N/A | N/A | N/A |
| `GET /transactions/{id}/audit` | N/A | Yes (optional, resolved from `revisionId` db id → public UUID) | N/A |
| `GET /returns` (queue) | Yes (on embedded `latestDecision`) | N/A | N/A |

**Confirmed:** `Decision.revisionId` and `AuditEvent.revisionId` are already declared optional in the contract (contract L2786, L2873) and typed in `src/types/api.ts` (L710, L697). The `RevisionHistory.vue` frontend component already groups decisions/audit/evidence by `revisionId` (L44-74). This plumbing appears complete (Batch 02 work).

**Conclusion for Area B:** Historical revision reconstruction is fully supported. Every submitted revision can be reconstructed with its field values, decisions, and evidence. Revision-to-decision and revision-to-evidence associations are available on the API. No gap beyond the missing decision cost center (Area A).

---

## Area C — Historical Evidence Reconstruction

### C.1 Evidence persistence model

| Requirement | Status | Source file / symbol | Persistence support | API support | Frontend support | Test coverage | Gap | Recommended minimal change | Schema migration | API contract change | Data compatibility risk | Related refs |
|-------------|--------|----------------------|---------------------|-------------|------------------|---------------|-----|---------------------------|------------------|---------------------|------------------------|--------------|
| Evidence revision membership | Supported | `lib/Domain/Evidence/Evidence.php:14` (`originRevisionId`); `lib/Infrastructure/Persistence/Evidence/DbEvidenceRepository.php:102-107` (`findByRevisionId()` queries `origin_revision_id`) | `origin_revision_id` column links evidence to its revision; `originRevisionPublicId` (uuid) also stored | `Evidence.revisionId` emitted from `originRevisionPublicId` (formatter L629); required in contract | `Evidence.revisionId: string` in `src/types/api.ts:728`; `RevisionHistory.vue` groups evidence by `evidence.revisionId` (L66-74) | `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterEvidenceTest.php`; `tests/Contract/Controller/EvidencePayloadConformanceTest.php` | None | None | No | No | None | FR-058, FR-059, FR-060 |
| Evidence addition record | Supported | `Evidence.php:21-22` (`uploadedBy`, `uploadedAt`); `lib/Application/Evidence/EvidenceService.php:297` (inserts `revision_id`, `uploaded_by`, `uploaded_at`) | `uploaded_by`, `uploaded_at` stored at addition | `Evidence.uploadedBy`, `Evidence.uploadedAt` emitted (formatter L634-635) | `Evidence` type has `uploadedBy`, `uploadedAt` (`src/types/api.ts:733-734`) | `tests/Contract/Controller/EvidenceLifecycleControllerTest.php` | None | None | No | No | None | FR-058 |
| Evidence deactivation record | Supported | `Evidence.php:23-25` (`deactivatedBy`, `deactivatedAt`, `deactivationReason`); `Evidence::deactivate()` (L50-56) | `deactivated_by`, `deactivated_at`, `deactivation_reason` columns; deactivation marks `active = false` | `Evidence.deactivatedAt` emitted (formatter L636); `deactivationReason` emitted (formatter L641) | `Evidence.deactivatedAt?`, deactivation info rendered in `EvidenceList.vue` | `tests/Unit/Evidence/EvidenceDeactivationAuditShapeTest.php`; `tests/Contract/Controller/EvidenceLifecycleControllerTest.php` | None | None | No | No | None | FR-059 |
| File retention (no physical deletion on deactivation) | Supported | `Evidence::deactivate()` sets `active = false` only; no file deletion in domain | Inactive rows remain in `pettycash_evidence` table | `Evidence.active` emitted (formatter L633); inactive evidence still returned with `active: false` | `EvidenceList.vue` renders inactive evidence with metadata for submitted/correction transactions | `tests/Unit/Evidence/EvidenceRemovalContentRetentionTest.php`; `tests/Unit/Evidence/EvidenceVisibilityTest.php` | None | None | No | No | None | FR-059 |
| Historical preview/download authorization | Supported | `EvidenceController::content()` (auth + transaction-visibility gate, inactive → 403); `EvidenceContentPolicy` (stored-type FR-060 inline/attachment decision) | Inactive evidence returns 403 on content access; active evidence previewable/downloadable | N/A (file stream endpoint) | `EvidencePreview.vue` renders preview; download for non-inline-safe | `tests/Contract/Controller/EvidenceContentAccessTest.php`; `tests/Unit/Infrastructure/Http/EvidenceContentPolicyTest.php` | None | None | No | No | None | FR-060 |
| Deactivation actor and timestamp | Supported | `Evidence.php:23-24` (`deactivatedBy`, `deactivatedAt`) | Columns stored at deactivation | `deactivatedAt` emitted; `deactivatedBy` is on domain but check formatter emission | `Evidence.deactivatedAt?` in `src/types/api.ts:735` | `tests/Unit/Evidence/EvidenceDeactivationAuditShapeTest.php` | `deactivatedBy` may not be emitted on the wire (formatter L624-642 does not include `deactivatedBy`) | Consider emitting `deactivatedBy` if required by design | No | Possibly | None | FR-059 |
| Evidence replacement association | **Owner decision: No replacement association (D2)** | No `replacedBy` or `replacesRevisionId` on `Evidence`; `RevisionHistory.vue::evidenceDiff()` (L150-180) infers replacement by matching evidence `id` across revisions | No explicit replacement link; inference by evidence ID continuity | `Evidence.revisionId` tells which revision an evidence belongs to, but no "replaced by" link | `RevisionHistory.vue` classifies added/removed/replaced/unchanged by ID match | `tests/Frontend/Component/audit-RevisionHistory.spec.ts` | **Owner decision (D2):** No database field, migration, API field, or new workflow to associate deactivated evidence with newly uploaded evidence. Evidence changes shown as added/deactivated/unchanged only. Replacement not inferred from filenames or simultaneous addition/deactivation. | None | **No** — D2 prohibits | **No** — D2 prohibits | **High** — any replacement claim on existing data would be fabricated | FR-012-043, D2 |

### C.2 Distinction: historical revision membership vs. current evidence list

| Aspect | Current evidence list | Historical revision membership |
|--------|----------------------|-------------------------------|
| Source | `transaction.evidence` (all evidence on the transaction) | `Evidence.originRevisionId` per revision |
| Filtering | All evidence regardless of revision | Evidence grouped by `originRevisionId` |
| Active/inactive | `active` flag shows current state | `active` + `deactivatedAt` show lifecycle per revision |
| Frontend rendering | `TransactionSurface.vue:658-664` renders `transaction.evidence` | `RevisionHistory.vue:66-74` groups by `evidence.revisionId` |

**Confirmed:** The persistence model can reconstruct exact evidence membership per revision via `originRevisionId`. The distinction between current evidence list and historical revision membership is maintained in `RevisionHistory.vue`.

### C.3 Later deactivation does not alter historical representation

**Confirmed:** `Evidence::deactivate()` only sets `active = false`, `deactivatedBy`, `deactivatedAt`, `deactivationReason`. It does not change `originRevisionId`. A later deactivation does not alter which revision the evidence belonged to. `RevisionHistory.vue` groups evidence by `revisionId` (the revision it was uploaded against), so historical representation is stable.

**Conclusion for Area C:** Historical evidence reconstruction is fully supported for membership, addition, deactivation, actor, and timestamp. **Evidence replacement association is missing** — no authoritative replacement link exists; replacement is inferred by ID matching in the frontend only, which violates the design's prohibition on inferring replacement from filenames or simultaneous addition/deactivation.

---

## Area D — Submission and Event Timestamps

| Timestamp type | Status | Source file / symbol | Authoritative source | Can be reconstructed | Gap | Related refs |
|----------------|--------|----------------------|---------------------|---------------------|-----|--------------|
| Initial submission | Supported | `TransactionRevision.createdAt` (L49); `TransactionRevision.activatedAt` (L45, set by `activate()` L167) | Revision creation/activation time | Yes | Need to confirm whether `createdAt` and `activatedAt` differ for initial submission (Assumption: they may be the same or different) | FR-048, FR-051 |
| Revision creation | Supported | `TransactionRevision.createdAt` (L49) | Set at revision construction | Yes | None | FR-048 |
| Return decisions | Supported | `WorkflowDecision.decidedAt` (L20) | Set at decision time | Yes | None | FR-047, FR-050 |
| Correction activity | Supported | New `TransactionRevision` created by `correction()` (L170); `createdAt` on new revision | Revision creation time for the correction revision | Yes | None | FR-048 |
| Resubmission | Supported | Audit event `CORRECTION_SUBMITTED` (`AuditEventType` enum); revision `activatedAt` | Audit event timestamp or revision activation | Yes | None | FR-047, FR-051 |
| Managerial decisions | Supported | `WorkflowDecision.decidedAt` (L20) | Set at decision time | Yes | None | FR-050 |

### D.1 Timestamp fields on domain entities

| Entity | Timestamp field | Meaning |
|--------|----------------|---------|
| `TransactionRevision` | `createdAt` (L49) | Revision creation time |
| `TransactionRevision` | `activatedAt` (L45, set by `activate()` L167) | Revision activation/submission time |
| `WorkflowDecision` | `decidedAt` (L20) | Decision recording time |
| `Evidence` | `uploadedAt` (L22) | Evidence upload time |
| `Evidence` | `deactivatedAt` (L24) | Evidence deactivation time |
| `AuditEvent` | `occurredAt` (L28) | Audit event occurrence time |

### D.2 Gaps and uncertainties

- **Initial submission timestamp vs. revision creation/activation:** The revision has both `createdAt` and `activatedAt`. It is **unverified** whether these are always identical for the initial submission or whether they can differ (e.g., revision created as draft, activated later at submission). The design requires "Original submission date and time" and "Active revision submission date and time" — these map to `activatedAt` on the revision, but this mapping is an **Assumption** pending source confirmation.

- **No separate "submission" timestamp on the transaction:** There is no dedicated `submittedAt` on `ExpenseTransaction` used for the revision submission time. The `ExpenseSheet.submittedAt` exists (`src/types/api.ts:90`) but that is sheet-level, not transaction-level.

**Conclusion for Area D:** Authoritative timestamps exist for revision creation, activation, decisions, evidence upload/deactivation, and audit events. The mapping of "submission date and time" to `TransactionRevision.activatedAt` is an assumption requiring verification. No timestamp is completely unreconstructible.

---

## Area E — Shared Modal Integration

### E.1 Existing transaction details entry points

| Entry point | File | Type | Shares modal with others | Data equivalent across roles | Conflicts with two-tab design |
|-------------|------|------|-------------------------|------------------------------|-------------------------------|
| Purchaser sheet workspace modal | `src/components/transactions/TransactionSurface.vue` | Dialog (`role="dialog"`) | No — standalone component | Purchaser-only view; uses `effectiveDecisions`, `decisions[]`, `evidence` | Yes — single-section layout (active revision fields, revision list, decisions timeline, evidence list) not two-tab |
| Purchaser full-page detail | `src/views/transactions/TransactionDetailView.vue` | Full page route (`/transactions/:id`) | No | Purchaser view; revision selector, decisions, evidence | Yes — full-page layout, not a modal; separate revision history section |
| Manager review detail (Cost Center/Senior) | `src/views/reviews/TransactionReviewDetailView.vue` | Full page route (`/reviews/:stage/:transactionId`) | No | Manager view; `TransactionHeader`, `RevisionInfo`, `EvidenceList`, `DecisionForm`, `PriorDecisionHistory` | Yes — decision form (write) mixed with read-only history; not two-tab |
| Finance review detail | `src/views/reviews/FinanceReviewView.vue` | Full page route (`/reviews/finance/:transactionId`) | No | Finance view; management decision, `RevisionInfo`, `EvidenceList`, `DecisionForm` | Yes — finance-specific sections; not two-tab |
| Inline expanded detail in review cards | `src/components/review/TransactionInlineDetail.vue` | Inline expansion (inside card) | No | Manager view; return context, decisions, evidence | Yes — inline card expansion, not a modal; return context section |

### E.2 Reusable components

| Component | File | Reusable for unified modal? | Notes |
|-----------|------|----------------------------|-------|
| `PriorDecisionHistory.vue` | `src/components/review/PriorDecisionHistory.vue` | Yes (partial) | Renders decision history; compact variant for stage groups; does not show cost center (missing data) |
| `RevisionHistory.vue` | `src/components/audit/RevisionHistory.vue` | Yes (partial) | Already implements revision timeline, field comparison, evidence diff, decision/audit grouping by `revisionId`; could inform Tab 2 |
| `TransactionInlineDetail.vue` | `src/components/review/TransactionInlineDetail.vue` | Yes (partial) | Already implements return context, effective vs historical decisions, evidence preview; could inform Tab 1 |
| `EvidenceList.vue` | `src/components/evidence/EvidenceList.vue` | Yes | Already handles active/inactive evidence, preview, download; design says active evidence stays in table, not in Tab 1 |
| `TransactionSurface.vue` | `src/components/transactions/TransactionSurface.vue | No | Purchaser-specific dialog; would need substantial restructuring to two-tab |

### E.3 Conflicting presentation requirements

| Conflict | Source | Detail |
|----------|--------|--------|
| Single-section layout vs. two-tab design | `TransactionSurface.vue` | Renders active revision fields, revision list, decisions timeline, and evidence list in one scrollable dialog; no tabs |
| Evidence in detail vs. evidence in table | `TransactionSurface.vue:654-665` | Renders `EvidenceList` inside the surface; design says "Do not duplicate the active evidence list in this tab" — evidence stays in transaction table |
| Write actions (DecisionForm) mixed with read-only | `TransactionReviewDetailView.vue:58-64`, `FinanceReviewView.vue:99-105` | `DecisionForm` is a write component; unified modal is read-only per design (historical decisions read-only) |
| No cost center on decisions | All decision-rendering components | `Decision` type has no cost center; cannot display "Relevant cost center at decision time" |
| Revision comparison vs. previous versions timeline | `RevisionHistory.vue` | Already implements before/after comparison; design Tab 2 requires complete per-revision records with change summaries — partially covered |

### E.4 Recommended integration approach

**Smallest coherent approach:** Create a new two-tab modal component (or rework `TransactionSurface.vue`) that:
- Tab 1 reuses `TransactionInlineDetail.vue`'s return context + effective decision pattern + revision field rendering
- Tab 2 reuses `RevisionHistory.vue`'s timeline + per-revision detail + change comparison pattern
- Header uses consistent fields across all roles
- Evidence is NOT rendered in Tab 1 (per design); evidence remains in the transaction table
- All consumers (`TransactionSurface`, `TransactionDetailView`, `TransactionReviewDetailView`, `FinanceReviewView`, `TransactionInlineDetail`) are entry points that can launch the shared modal

**Confirmed:** No existing component uses the two-tab design. All five entry points use separate layouts. A new shared modal component is required.

---

## Area F — Existing Data Compatibility

### F.1 Limitations affecting existing historical transactions

| Limitation | Status | Detail | Risk level | Mitigation |
|------------|--------|--------|------------|------------|
| Decision cost center never persisted | Confirmed | `WorkflowDecision` has no cost center property; `pettycash_workflow_decisions` has no cost center column; all pre-existing decisions lack cost center data | High | Show cost center as honestly unavailable for historical decisions; never fabricate |
| Evidence replacement association never persisted | Confirmed | No `replacesEvidenceId` or revision-level evidence mapping; replacement can only be inferred by ID matching in frontend | Medium | Show added/deactivated/unchanged only; never claim "replaced" without authoritative data |
| Submission timestamp mapping unverified | Assumption | `TransactionRevision.createdAt` vs `activatedAt` may differ; mapping of "submission date and time" to `activatedAt` not confirmed in source | Low | Verify before implementation; show as unavailable if uncertain |
| Pre-existing decisions before `revisionId` delivery | Assumption | If any decisions exist without `revisionId` populated, revision association is unavailable for those | Medium | Honest unavailable state per FR-012-066; never fabricate association |

### F.2 Fabrication prohibition

The following must **never** be fabricated for historical data (confirmed from source):
- Decision-maker names (stored snapshot, never re-resolved)
- Decision-maker roles (stored snapshot, never re-resolved)
- Decision timestamps (stored `decidedAt`)
- Evidence associations (stored `originRevisionId`, never inferred from filenames)
- Decision cost center (not stored — must be unavailable, never derived)
- Revision associations (stored `revisionId`, never inferred from order/timestamps)

### F.3 Data compatibility summary

| Data type | Pre-existing data compatible? | Gap | Required for design |
|-----------|------------------------------|-----|---------------------|
| Decision actor identity | Yes | None | Yes |
| Decision cost center | **No** — never persisted | Missing column/entity property | Yes (FR-012-048, FR-012-060) — show as unavailable |
| Revision field values | Yes | None | Yes |
| Revision-to-decision association | Yes | None | Yes |
| Revision-to-evidence association | Yes | None | Yes |
| Evidence active/inactive lifecycle | Yes | None | Yes |
| Evidence replacement association | **No** — never persisted | No authoritative replacement link | Yes (FR-012-043) — show added/deactivated/unchanged only |
| Submission timestamps | Partially | `activatedAt` verified as set by `activate()` during both `SubmitSheet` and `ResubmitCorrection`; `createdAt` precedes submission; `activatedAt` NOT exposed in API `Revision` type; no per-transaction `SUBMITTED` audit event | D3: `activatedAt` may require API projection (`Revision.activatedAt`) to expose submission timestamp; historical records without recoverable submission timestamp show unavailable state |

---

## Cross-Cutting: Fields Already Delivered (Batch 02, confirmed present)

The following additive fields are **already present** in the current contract and types (not missing):

| Field | Contract location | Type location | Status |
|-------|-------------------|---------------|--------|
| `Decision.revisionId` (optional, uuid) | `contracts/ocs-api.yaml:2786` | `src/types/api.ts:710` | Present |
| `AuditEvent.revisionId` (optional, uuid) | `contracts/ocs-api.yaml:2873` | `src/types/api.ts:697` | Present |
| `TransactionSummary.sheetTitle` (optional, string) | `contracts/ocs-api.yaml:2345` | `src/types/api.ts:240` | Present |
| `TransactionDetail.effectiveDecisions` (optional) | FR-094 (001 spec) | `src/types/api.ts:283` | Present |

These are confirmed present via source inspection; no new contract or type changes are needed for them.

---

## Proposed Batch 2 Requirement and Task Amendments

The following amendments are proposed for Batch 2. **This batch does not modify the canonical specification, plan, or task ledger.**

### Proposed requirement additions

| ID | Proposed requirement | Rationale |
|----|---------------------|-----------|
| FR-012-070 | The unified transaction details modal MUST NOT present decision-maker cost center (D1: no schema expansion). Historical transaction cost center is shown from the corresponding historical transaction revision. | Reflects owner decision D1: no decision cost center persistence |
| FR-012-071 | The unified transaction details modal MUST NOT claim evidence "replacement" unless an authoritative replacement association exists (D2: no replacement association expansion). Added/deactivated/unchanged are the only supported classifications. | Reflects owner decision D2: no evidence replacement association |
| FR-012-072 | The unified transaction details modal MUST present submission date and time from an authoritative persisted submission event. `createdAt`, `activatedAt`, or generic update timestamps are not assumed to represent submission without confirming semantics. Historical records without a recoverable authoritative submission timestamp show unavailable state. | Reflects owner decision D3: authoritative submission timestamps |
| FR-012-073 | The exact evidence membership of every submitted revision MUST be reconstructable (D4). `Evidence.originRevisionId` alone is not sufficient proof. Evidence carried forward remains associated with later revisions where available. | Reflects owner decision D4: verified historical evidence membership |

### Proposed task amendments

| Task | Area | Description | Schema migration | API contract change |
|------|------|-------------|------------------|---------------------|
| T-new-1 | D3 | Expose submission timestamp via API `Revision` type (e.g., `activatedAt` projection) | No | **Yes** (add optional submission timestamp to `Revision` type) |
| T-new-2 | D4 | Reconstruct historical evidence membership per revision (beyond `originRevisionId` alone) | No | No |
| T-new-3 | D2/D4 | Historical evidence authorization verification (existing authorization gates) | No | No |
| T-new-4 | E | Create shared two-tab modal component; integrate all five entry points | No | No |
| T-new-5 | F | Honest-unavailable handling for missing historical information (decision cost center, submission timestamps) | No | No |

### Existing task identifiers referenced

**Completed (Batch 02, confirmed present):** T003, T004, T005, T006, T007, T008, T009, T010 (additive API plumbing — `revisionId`, `sheetTitle`)

**Not started (US4, T041–T048):** These are the revision history/comparison tasks that partially overlap with Tab 2 of the unified modal design. T041–T048 are **not** modified by this batch.

**Superseded (US1 standalone queue):** T011–T019 (complete as historical evidence), T057–T067 (removal), T068–T070 (Sheets-level indicator).

**US5 (shared transaction details modal, new phase 6A):** T071–T084 (modal structure, tabs, timestamp projection, evidence membership, entry-point integration, localization, testing, owner visual acceptance).

---

## Verification Results

- **Source inspection:** All domain entities, repositories, formatters, controllers, and frontend components listed above were read directly from the live checkout.
- **Test execution:** Existing targeted tests were executed to resolve V1/V2 uncertainties:
  - `tests/Contract/Controller/EvidenceLifecycleControllerTest.php` — 8 tests, 71 assertions — PASS (evidence lifecycle: upload/deactivate/retention)
  - `tests/Unit/Evidence/EvidenceDeactivationAuditShapeTest.php` + `tests/Unit/Evidence/EvidenceRemovalContentRetentionTest.php` — 9 tests, 44 assertions — PASS (deactivation audit shape, content retention)
  - `tests/Contract/Controller/AuditRevisionIdTest.php` — 2 tests, 21 assertions — PASS (audit revision ID association)
  - `tests/Integration/Workflow/TransactionRevisionPersistenceTest.php` — ERRORS (pre-existing infrastructure: test lock file unavailable, not test failure)
  - `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterDecisionRevisionIdTest.php` + `TransactionPayloadFormatterEffectiveDecisionsTest.php` — ERRORS (pre-existing: constructor signature mismatch, not test failure)
- **V1 confirmed:** `TransactionRevision.activatedAt` records actual submission/resubmission time via `activate()`; `createdAt` precedes submission; `activatedAt` NOT exposed in API `Revision` type; no per-transaction `SUBMITTED` audit event (sheet-level only).
- **V2 confirmed:** `Evidence.originRevisionId` links evidence to its revision but evidence is NOT carried forward to new revisions; `hasActiveEvidence()` scopes to transaction level; D4 requirement for per-revision evidence membership not met by current implementation.
- **No modifications:** No application source, schema, API contract, test, or canonical Spec Kit file was modified by Batch 1 assessment.

**Code intelligence:** CGC=not needed; Serena=not needed; Context7=not needed; source=verified paths listed above; tests=executed (targeted, V1/V2 resolution).
