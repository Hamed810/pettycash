# Feature Specification: Returned Transaction Management and Re-review

**Feature Branch**: `012-returned-transaction-management`

**Created**: 2026-12-04

**Status**: Specification clarified; design completion complete — owner visual approval recorded for all four UX packages (UX-012-01 2026-12-04, UX-012-02 2026-12-05, UX-012-03 2026-12-07, UX-012-04 2026-12-07) in the canonical record in `plan.md` (Constitution VII). No plan, tasks, or implementation is authorized by this batch. The B01/B02/B03 bug fixes are verified baseline (see §7.4, §9.1) and MUST NOT be recreated.

**Scope change (owner decision, 2026-12-08)**: The standalone purchaser Returns Queue (US1 as originally specified, FR-012-001–FR-012-019) is removed from the approved product scope. Returned-transaction management is consolidated into the existing purchaser Sheets experience. US1 is replaced with a minimal Sheets-based returned-transaction identification experience. US2, US3, and US4 are unchanged. This decision supersedes the previous UX-012-01 standalone queue design. See §6.1 for the revised US1 requirements and §6.2 for superseded requirements.

**Input**: Owner-approved product scope for a cross-role returned-transaction and re-review capability (US1–US4). Reuses the existing correction workflow, transaction revisions, review decisions, evidence lifecycle, and transaction history established by Features 001–011. This specification improves the existing purchaser correction experience and the subsequent re-review experience across the Cost Center Manager, Senior Manager, and Finance Manager roles; it does not create a parallel correction workflow.

---

## 1. Scope, authority, and reuse baseline

### 1.1 What this feature is

This feature specifies a redesigned **purchaser returned-transactions workspace**, an improved **purchaser correction experience**, a consistent **reviewer re-review experience** across all three review roles, and an authorized **revision history and comparison** experience. It is a requirements and UX specification only.

### 1.2 What this feature is not

- It is **not** a new correction workflow. The canonical correction path already defined by Feature 001 (FR-047–FR-051) and Feature 005 (FR-005-026) is reused unchanged.
- It is **not** an API expansion, database change, migration, or permission change, with only narrow owner-approved additive exceptions: the `correctedAwaitingDecisionCount` field delivered by B01, the two optional `Decision.revisionId` / `AuditEvent.revisionId` properties (Option A), and the optional `sheetTitle` property on the existing `GET /returns` response (Option A, 2026-12-07) (FR-012-083, Clarifications 2026-12-06 and 2026-12-07). The existing authoritative contract (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`) and existing role-based visibility are otherwise reused as-is.
- It is **not** a visual design or visual approval. No final layout, pixel target, or screenshot approval is granted here.
- It is **not** a bug fix. The suspected defects in §9 are recorded as candidates for the installed Spec Kit bug workflow and are not verified, weakened, or fixed here.
- It does **not** reopen settled requirements in Features 001, 005, 006, 007, 009, or 011 except where an actual conflict is identified in §7.

### 1.3 Authority order

Intended behavior is governed by `.specify/memory/constitution.md`, the existing feature specifications listed in §2, and the owner-approved scope in this document. Implemented behavior is the current source. Observed behavior is produced only by correctly executed checks. Where these disagree, the conflict is reported (§7) and not silently resolved. No business or financial rule is invented in this specification; product choices are recorded in the Clarifications section (§8) or as non-blocking assumptions (§6).

---

## Clarifications

### Session 2026-12-04

- Q: US1 summary-statistics set — what exact summary statistics must the returned-transactions workspace present? → A: Exactly four primary summary cards: (1) Total Returned Transactions, (2) Returned by Cost Center Manager, (3) Returned by Senior Manager, (4) Returned by Finance Manager; count distinct transactions currently requiring correction by the authenticated purchaser, classified by each transaction's latest applicable return decision and counted exactly once; the three stage-specific counts sum to the total; counts are independent of table search/filter/sort/pagination; see FR-012-002 and FR-012-014–FR-012-019 and US1 scenarios 8–14.
- Q: US3 cross-stage return detail — may a reviewer see return reason and returning-reviewer identity for returns raised at a stage other than their own? → A: Yes, role-independently. For transactions already within the reviewer's authorized visibility scope, present the corrected/resubmitted indicator, active revision number, returning stage, returning reviewer identity, return reason, return timestamp, authorized historical decisions, and authorized revision comparison; the returning reviewer's role alone does not gate presentation; existing server-authoritative authorization is preserved; see FR-012-044 and FR-012-052–FR-012-054 and US3 scenarios 10–13.

### Session 2026-12-06

- Q: Does the completed B01 bug work authorize an API change, given §1.2/§6/§9 previously prohibited API expansion? → A: Only the single additive field. The owner approved Option B for bug `manager-returned-count-scope` (B01, verified): one canonical, server-side, current-revision, returner-independent `correctedAwaitingDecisionCount` is projected additively on the existing authorized Cost Center, Senior Manager, and Finance Manager queue/sheet responses (FR-012-041/054, FR-012-083). It counts corrected/resubmitted transactions on the active revision that currently require a decision from the reviewer the queue represents; it excludes transactions awaiting purchaser correction, transactions not yet eligible for that reviewer, and superseded revisions (FR-012-050). `financeReturnedCount` is preserved unchanged (its `AWAITING_CORRECTION` meaning). No new endpoint, no schema change, no permission change. This is not blanket authorization for any other API field.
- Q: How must an undelivered effective-decision projection be presented? → A: The follow-up bug `manager-effective-decision-unknown-indicator` (verified) established three distinct states, now binding on FR-012-046: `effectiveDecisions = undefined` → "Decision status unavailable" (never inferred from `decisions[]`); `effectiveDecisions = []` → a delivered "No decision yet"; delivered APPROVE/REJECT → the corresponding effective decision. Historical `decisions[]` remain available read-only as history and are never presented as effective (B02, `manager-historical-decision-projection`, verified; B03, `finance-revision-decision-gating`, verified).
- Q: Should the existing public API response objects receive two optional additive fields — `Decision.revisionId: uuid` and `AuditEvent.revisionId: uuid` — so historical decisions and audit events can be reliably associated with immutable transaction revisions (US4 FR-012-064/FR-012-065; FR-012-044)? → A: Yes — **Option A approved by the product owner 2026-12-06.** Both fields are authorized as optional, additive, backward-compatible properties on the existing authorized responses (not added to any `required` list; clients unaware of the fields are unaffected). A client can associate each historical decision and audit event with its immutable transaction revision without inference. The contract change (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`: `Decision`, `AuditEvent`), backend population, and contract/tests remain **future planned work** and are NOT authorized by this specification batch. Honest unavailable-state behavior (FR-012-066) is preserved when revision association is genuinely unavailable; no association is ever fabricated.

### Session 2026-12-07

- Q: Under restricted information access, may the returning review stage remain visible when the other return-information fields (returning reviewer identity, reviewer role, return reason, return timestamp, returned revision) are restricted? → A: Yes — **Option A approved by the product owner 2026-12-07.** The returning stage MAY remain visible even when the other return-information fields are restricted. The returning reviewer identity, reviewer role, return reason, return timestamp, and returned revision MUST each independently remain unavailable when authorization does not permit their disclosure. No information may be inferred or fabricated from other fields. This is binding on FR-012-066 and consistent with FR-012-044/FR-012-052/FR-012-053; honest unavailable behavior is preserved for every restricted field other than the explicitly permitted returning-stage display.
- Q: The `GET /returns` response carries only `sheetId`, not the owning sheet title that FR-012-004 requires (D5). How may the owning sheet title be delivered? → A: **Option A approved by the product owner 2026-12-07.** Add an optional, additive, backward-compatible `sheetTitle: string` property to the existing returned-transaction queue response object on the existing `GET /returns` endpoint. It MUST remain optional (not added to any schema's required list), MUST be populated from the authoritative cost-sheet title, MUST NOT be inferred from transaction descriptions or unrelated fields, MUST preserve existing authorization behavior, and MUST NOT introduce a new endpoint. The contract change (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`), backend population, and contract/tests remain **future planned work** and are not authorized by this specification batch. This is not blanket authorization for any other API field (FR-012-004, FR-012-083).

---

## 2. Authoritative references and preserved requirements

This specification preserves and explicitly references the following established requirements. It does not redefine them; it builds on them and cites them for traceability.

### 2.1 Feature 001 — Pettycash V1 core (`specs/001-pettycash-v1-core`)

- **FR-047**: Any review stage may return a transaction to the purchaser for correction with a required explanation; resubmission applies FR-091's conditional receipt rule.
- **FR-048**: Correcting a submitted transaction creates a new revision; the prior revision remains unchanged and viewable.
- **FR-049**: A corrected transaction restarts review at its cost center manager and follows the full management and finance path again.
- **FR-050**: The active revision determines current transaction information and status, while all prior decisions remain linked to their original revision.
- **FR-051**: Formal transaction audit begins with sheet submission and records submissions, routing, approvals, rejections, returns, corrections, revision creation, transaction changes, evidence additions, and evidence deactivations.
- **FR-061**: Role-aware dashboards show each user's relevant open sheets, returned transactions, review queues, decision counts, finance work, balances, movements, and administrative summaries.
- **FR-091**: Sheet submission and correction resubmission enforce the per-transaction receipt requirement from the active expense type's current configuration; a refusal identifies every offending transaction in the `422`.
- **FR-092**: The transaction payload exposes a server-derived `evidenceRequired` boolean and the active `evidenceCount`; the client does not infer the requirement locally.
- Supporting: **FR-052** (revision/audit history), **FR-062** (sheet summary approved/rejected/pending by latest effective outcome and per-stage approved totals), and the effective-decision semantics referenced by Feature 005 FR-005-074/FR-005-076 and delivered as 001 **FR-094** (`TransactionDetail.effectiveDecisions`).

### 2.2 Feature 005 — Purchaser UI redesign (`specs/005-purchaser-ui-redesign`)

- **FR-005-022**: Create route allows pre-save receipt selection; saving never requires a receipt; staged receipts upload after the transaction exists; an upload failure leaves the transaction saved and allows retry; the edit route keeps the uploader for DRAFT/awaiting-correction transactions.
- **FR-005-024**: The editable purchaser forms guard unsaved changes on cancel, Escape, in-app navigation, browser back, and tab close/reload with the approved save/discard/stay dialog; a pristine form does not prompt; Escape maps to Stay; no field merge on `409`.
- **FR-005-025**: `409` recovery refetches the record, shows stored values, explains the conflict, and allows retry with the fresh version.
- **FR-005-026**: Returned transactions use exactly one canonical correction path (the existing PATCH flow); the client sends a non-zero `expectedVersion`; the prior revision remains.
- **FR-005-036**: The correction form applies the same conditional receipt rule as submission (FR-091).
- **FR-005-041**: An action is offered only when the server capability is exactly `true` in `allowedActions` and the owning sheet's current server state permits it; `Correct` requires `canCorrect` and `AWAITING_PURCHASER_CORRECTION` and is not conditioned on `OPEN`; a `409`/`422`/`404` triggers a transaction and sheet refetch before another action.
- **FR-005-047**: Evidence-status presentation for a never-submitted transaction on an `OPEN` sheet omits lifecycle badges; for correction workflows and every submitted transaction the existing inactive-evidence semantics are preserved; presentation-only, no stored evidence change.
- **FR-005-074**: The purchaser transaction detail workspace presents a vertical decision timeline showing, per stage, only the latest authoritative effective APPROVE or REJECT decision with reviewer identity, role at decision, stage, timestamp, and explanation when authorized; RETURN decisions and superseded decisions are excluded; effectiveness respects authoritative revision/decision semantics.
- Supporting: **FR-005-043** (never-submitted draft shows one working state, no official revision/audit), **FR-005-076** (the authorized payload and the server-computed `effectiveDecisions` projection that makes effective-decision selection possible without a client-invented rule).

### 2.3 Feature 006 — Management review (`specs/006-management-review`)

- **FR-006-057** (UXC-V2-FU-07 — returned-transaction secondary context): When one or more returned-for-correction transactions are currently back at this reviewer and require a decision, display secondary context `1 returned transaction` / `N returned transactions` alongside the primary status; hide when the count is 0; never replaces the primary status and is never a third primary sheet status; EN and FA localization.

### 2.4 Feature 007 — Senior manager cost-sheet review (`specs/007-senior-manager-cost-sheet-review`)

- **FR-007-064** (UXC-V2-FU-07 — returned-transaction secondary context): Same secondary-context rule as FR-006-057, applied to the Senior Manager surface; EN and FA localization.

### 2.5 Feature 009 — Finance manager expense review (`specs/009-finance-manager-expense-review`)

- **FR-009-034** (UXC-V2-FU-07 — returned-transaction secondary context): Same secondary-context rule as FR-006-057, applied to the Finance Manager surface; EN and FA localization.
- **FR-009-038** (Durable Finance sheet retention): A sheet that has legitimately entered Finance review remains discoverable in the Finance workspace after Finance decisions and after return for correction, subject to current authorization and permitted disclosure; retention survives refresh, reload, logout/login, restart, completion of Finance decisions, return for purchaser correction, and subsequent stage changes; provided by the authoritative backend read model, never by frontend caching or fabricated rows.
- **FR-009-040** (Returned-sheet visibility): A sheet with no current Finance-pending transaction but at least one relevant transaction returned for correction and remaining in a non-final correction/re-review cycle remains discoverable in All sheets, labelled `Awaiting correction`; it does not appear in Awaiting your decision or Review completed; Finance may read only Finance-visible information permitted by existing authorization and revision policies, must not expose unauthorized current purchaser drafts, and must not enable Finance decision actions until the active revision legitimately becomes Finance-eligible again.
- **FR-009-043** (Current-revision awareness): Classification, pending counts, and decision eligibility are based on the current active transaction revision; a Finance decision on a superseded revision does not satisfy the current revision's requirement, does not suppress `Awaiting your decision` for a Finance-eligible current revision, and does not mark a sheet `Review completed` while its current revision lacks a Finance decision.
- **FR-009-044** (Pending statistics): `Sheets needing attention` counts distinct sheets with at least one current Finance-actionable transaction; `Transactions to review` counts current Finance-actionable transaction revisions; neither counts completed, returned-unavailable, superseded, historical-decision, unauthorized, or non-Finance-eligible transactions; statistics, badges, sorting, and tab membership derive from consistent classification semantics.

### 2.6 Feature 011 — Finance holder settlement (`specs/011-finance-holder-settlement`)

- **FR-011-004** (aggregate settlement mode) and **FR-011-007** (cutover / legacy settlement mode): In aggregate settlement mode, no expense posting and no account-balance deduction for a sheet until every transaction has reached a terminal final approval or rejection — Return for Correction and pending are non-terminal, so a returned transaction prevents aggregate sheet settlement and premature expense posting. In legacy settlement mode, eligible legacy in-progress sheets that already have a recorded financial expense posting continue to settle per-transaction under the established behavior. This feature does not change settlement behavior; it preserves both boundaries.
- Existing aggregate and legacy settlement boundaries (Feature 011 §3, FR-011-007 cutover) are preserved unchanged.

### 2.7 Canonical contract

The existing OCS contract (`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`) is the authoritative transport. Relevant existing surfaces reused without expansion include the purchaser correction queue (`GET /returns`), transaction detail/update (`GET`/`PATCH /transactions/{transactionId}`), correction draft creation (`POST /transactions/{transactionId}/correction`), resubmission (`POST /transactions/{transactionId}/resubmit`), authorized revisions (`GET /transactions/{transactionId}/revisions`), transaction audit (`GET /transactions/{transactionId}/audit`), evidence (`/transactions/{transactionId}/evidence`, `/evidence/{evidenceId}`), and the reviewer queues (`/queues/{stage}`, `/queues/cost-center/sheets/{sheetId}`, `/queues/senior/sheets`, `/queues/finance/sheets`). No new endpoint, field, or permission is introduced by this specification.

---

## 3. User Scenarios & Testing *(mandatory)*

### User Story 1 - Purchaser Sheets returned-transaction identification (Priority: P1)

A purchaser views their existing Sheets list and can clearly identify which sheets contain transactions currently awaiting purchaser correction. Sheets that have such transactions display a returned-transaction indicator; sheets without them do not display a misleading indicator. The purchaser opens a sheet to correct returned transactions through the existing correction experience. Existing returned-transaction filtering remains functional, existing correction and resubmission entry points remain functional, and existing authorization is unchanged. Returned-transaction indicators update after successful resubmission or refresh. The experience preserves Persian RTL, English LTR, responsive layout, and accessibility.

**Why this priority**: Returned transactions are relatively infrequent. Consolidating their identification into the existing Sheets experience avoids a separate workspace that duplicates existing functionality and creates unnecessary interface and maintenance complexity. It is independently valuable and testable on its own.

**Independent Test**: With a fixture containing sheets with and without returned transactions, verify sheets containing transactions currently awaiting purchaser correction display a returned-transaction indicator, sheets without returned transactions do not, the existing returned-transaction filter remains functional, and existing correction/resubmission entry points remain functional; render honestly in `fa` RTL and `en` LTR at desktop and 390px.

**Acceptance Scenarios**:

1. **Given** a sheet containing one or more transactions currently awaiting purchaser correction, **When** the Sheets list renders, **Then** that sheet displays a returned-transaction indicator clearly identifying it.
2. **Given** a sheet with no transactions awaiting purchaser correction, **When** the Sheets list renders, **Then** that sheet does not display a returned-transaction indicator.
3. **Given** the existing returned-transaction filter, **When** the purchaser applies it, **Then** the filter remains functional and returns the expected sheets.
4. **Given** a returned transaction the purchaser is authorized to correct, **When** the purchaser opens its sheet and the transaction, **Then** the existing correction and resubmission entry points remain functional.
5. **Given** a successful resubmission of a returned transaction, **When** the Sheets list refreshes, **Then** the returned-transaction indicator updates to reflect the resubmission.
6. **Given** `fa` RTL at desktop and 390px and `en` LTR, **When** the Sheets list is operated by keyboard, **Then** it is fully usable, has no horizontal scroll at 390px, keeps a visible focus, and conveys meaning through text and indicators rather than color alone.

---

### User Story 2 - Purchaser correction experience (Priority: P1)

A purchaser opens a returned transaction to correct it. The return reason and returning reviewer are prominent, authorized historical decisions are available, the purchaser edits the fields the server permits, inspects and (when authorized) changes evidence, saves a correction draft without resubmitting, is protected from losing unsaved work, recovers safely from a concurrent update, resubmits through the one canonical path with the conditional receipt rule enforced, receives clear success feedback, and can reach the revision history. Resubmission restarts the established review workflow at Cost Center and preserves transaction identity, prior revisions, and historical decisions.

**Why this priority**: This is the core value of the feature and the action the returned-transactions workspace exists to enable. It is independently testable end to end with a single returned transaction.

**Independent Test**: Start a correction on a returned transaction, confirm the return context is prominent, edit permitted fields, save a draft without resubmitting, attempt to leave with unsaved changes, simulate a `409`, attach/remove authorized evidence, resubmit a receipt-exempt type without a receipt (succeeds) and a receipt-required type without an active receipt (refused with every offending transaction named), confirm the prior revision and historical decisions remain, and confirm review restarts at Cost Center.

**Acceptance Scenarios**:

1. **Given** a returned transaction, **When** the correction opens, **Then** the return reason, returning reviewer identity, returning stage, and return timestamp are presented prominently, and authorized historical decisions are available read-only.
2. **Given** the purchaser edits fields the server permits on the active returned revision, **When** the draft is saved, **Then** the transaction identity and all prior revisions and historical decisions are preserved, and no new official revision is created until resubmission.
3. **Given** the purchaser saves a correction draft without resubmitting, **When** the draft is persisted, **Then** it is labelled as the working correction and is not presented as a prior official revision.
4. **Given** the purchaser inspects evidence, **When** the evidence is inline-safe and authorized, **Then** it can be previewed, and authorized additions/removals follow the existing evidence lifecycle without deleting or rewriting stored evidence.
5. **Given** the active expense type requires a receipt and none is active, **When** the purchaser resubmits, **Then** the resubmission is refused and the `422` names every offending transaction; **Given** the active expense type does not require a receipt, **Then** resubmission without a receipt is not refused for that reason.
6. **Given** unsaved changes, **When** the purchaser cancels, presses Escape, navigates in-app, uses browser back, or closes/reloads the tab, **Then** the approved save/discard/stay guard runs; a pristine form does not prompt; Escape maps to Stay; no field merge occurs on `409`.
7. **Given** a stale version, **When** a save or resubmit returns `409`, **Then** the stored values are refetched, the conflict is explained, and a retry with the fresh version succeeds.
8. **Given** a successful resubmission, **When** it completes, **Then** clear success feedback is shown, the transaction restarts review at Cost Center, the prior revision remains viewable, and historical decisions remain linked to their original revisions.
9. **Given** a submitted or corrected transaction, **When** the purchaser opens revision history, **Then** the authorized revision history is reachable from the correction experience.

---

### User Story 3 - Reviewer re-review experience (Priority: P1)

A Cost Center Manager, Senior Manager, or Finance Manager re-reviews a sheet that contains corrected and resubmitted transactions. The reviewer sees a sheet-level corrected-transaction count, per-transaction corrected/resubmitted indicators and revision numbers, the authorized return reason, returning reviewer, stage, and timestamp, and can filter transactions to All, Initial submissions, or Corrected and resubmitted. Historical decisions are clearly distinguished from effective current-revision decisions, and existing stage-specific decision eligibility is preserved. The corrected/resubmitted indicator is supplementary information, never a new workflow status, and superseded revisions are never counted as separate transactions.

**Why this priority**: It closes the correction loop and is the shared, cross-role half of the feature title. It must behave identically across all three roles and is independently testable per role with a mixed sheet of initial and corrected transactions.

**Independent Test**: For each of the three roles, present a sheet mixing initial submissions and corrected/resubmitted transactions (including a transaction returned by a different role, a transaction with a historical approval on a superseded revision, and a corrected transaction not yet eligible for that reviewer). Verify the sheet-level secondary count includes only corrected transactions currently requiring that reviewer's decision, the per-transaction indicator and revision number are correct regardless of returning role, the three filter options behave correctly (All as the union of Initial and Corrected; Initial and Corrected mutually exclusive), effective vs historical decisions are distinguished, superseded revisions are not double-counted, and stage-specific eligibility and Finance retention are unchanged.

**Acceptance Scenarios**:

1. **Given** a sheet with corrected/resubmitted transactions currently requiring this reviewer's decision, **When** the sheet renders, **Then** a secondary count of `1 returned transaction` / `N returned transactions` is shown alongside the primary status and hidden when the count is 0; it never replaces the primary status and is never a third primary status.
2. **Given** a corrected/resubmitted transaction, **When** its row renders, **Then** a supplementary corrected/resubmitted indicator and its revision number are shown; the indicator is not a new workflow status.
3. **Given** a transaction returned by a different role than the current reviewer, **When** the re-review surface renders, **Then** the corrected/resubmitted identification is shown independently of which role returned it.
4. **Given** authorized return context, **When** the transaction is shown, **Then** the return reason, returning reviewer identity, returning stage, and return timestamp are presented to the extent authorized.
5. **Given** the transaction filters, **When** the reviewer selects All transactions, **Then** the list shows every current-revision transaction (the union of the two categories); **When** the reviewer selects Initial submissions or Corrected and resubmitted, **Then** the list shows exactly that mutually exclusive category, and the two categories together cover all current-revision transactions without overlap.
6. **Given** a transaction with a historical approval on a superseded revision and no effective current-revision decision, **When** the reviewer views it, **Then** the historical approval is presented as history and not as the effective current decision, and the transaction's eligibility reflects the current active revision.
7. **Given** a corrected transaction that is not yet eligible for this reviewer, **When** the sheet renders, **Then** it is not counted as requiring this reviewer's decision and no decision action is offered for it; it is shown honestly (for example as awaiting another stage).
8. **Given** a sheet that has entered Finance review and later had a transaction returned for correction, **When** the Finance workspace is refreshed or reloaded, **Then** the sheet remains discoverable per FR-009-038/FR-009-040, labelled `Awaiting correction`, not in Awaiting your decision or Review completed, with no unauthorized purchaser draft exposed.
9. **Given** any of the three roles, **When** the surface renders in `fa` RTL and `en` LTR at desktop and 390px, **Then** it is usable by keyboard with visible focus, no horizontal scroll at 390px, and meaning conveyed by text and indicators, not color alone.
10. **Given** a transaction returned by each of the three reviewer roles in turn, **When** each of the other two roles re-reviews the transaction within its authorized scope, **Then** the corrected/resubmitted identification and the authorized return detail are shown independently of which role returned it.
11. **Given** a corrected/resubmitted transaction within the reviewer's authorized scope, **When** the reviewer inspects it, **Then** the corrected/resubmitted indicator, active revision number, returning stage, returning reviewer identity, return reason, return timestamp, authorized historical decisions, and authorized revision comparison are all presented to the extent authorized.
12. **Given** a historical field the current reviewer is not authorized to access, **When** the re-review surface renders, **Then** an honest unavailable state is shown, no permission is expanded, and no unauthorized purchaser correction draft is exposed.
13. **Given** a transaction with multiple correction cycles, **When** the reviewer views it, **Then** each cycle's return reason and decision is associated with its revision, a historical approval on a superseded revision is shown as history and not as the effective current decision, and a corrected transaction not yet eligible for this reviewer is neither counted as requiring its decision nor offered a decision action.

---

### User Story 4 - Revision history and comparison (Priority: P2)

An authorized purchaser or reviewer compares transaction revisions to understand what changed across one or more correction cycles. The experience identifies the active and historical revisions, shows a before-and-after field comparison with changed fields highlighted, compares evidence and attachments, and lists historical return reasons and review decisions with each decision clearly associated with its revision. Information that is not accessible is shown honestly as unavailable, historical information is read-only, and the experience never expands existing role-based visibility or shows an unsubmitted purchaser correction draft to a reviewer who is not authorized to access it.

**Why this priority**: It provides the depth that makes corrections auditable and reviewable, but it is supplementary to the core find-correct-rereview loop and can be delivered after US1–US3. It is independently testable with a transaction that has multiple revisions and decisions.

**Independent Test**: For a transaction with multiple correction cycles, compare each pair of adjacent revisions and confirm changed fields are highlighted, evidence/attachment differences are shown, each historical return reason and decision is linked to its revision, inaccessible information is shown as unavailable, and an unauthorized reviewer is never shown an unsubmitted purchaser draft.

**Acceptance Scenarios**:

1. **Given** a transaction with an active revision and one or more historical revisions, **When** the comparison opens, **Then** the active and each historical revision are identified and the before-and-after field comparison highlights changed fields without relying on color alone.
2. **Given** revisions with different evidence or attachments, **When** the comparison renders, **Then** added, removed, or replaced evidence is shown to the extent authorized.
3. **Given** multiple correction cycles, **When** the history renders, **Then** each historical return reason and review decision is presented chronologically and clearly associated with the revision it belongs to.
4. **Given** information the caller is not authorized to access, **When** the comparison renders, **Then** an honest unavailable state is shown and no value is fabricated.
5. **Given** an unsubmitted purchaser correction draft and a reviewer not authorized to access it, **When** the reviewer views the transaction, **Then** the draft is not presented.
6. **Given** any historical revision or decision, **When** it is viewed, **Then** it is read-only and the caller's existing role-based visibility is unchanged.

---

### Edge Cases

- A transaction returned by each of the three reviewer roles (Cost Center, Senior, Finance) is corrected and resubmitted, and the full review path (Cost Center → Senior → Finance) runs again.
- A sheet mixes initial submissions and corrected/resubmitted transactions; counts, filters, and indicators must remain correct for both.
- A transaction goes through multiple correction cycles (more than one return and resubmission); all revisions and their decisions remain distinct and correctly associated.
- A superseded revision carries a historical approval while the active revision has none; the approval must not be presented as the current effective decision.
- The corrected transaction changes field values and evidence between revisions; the comparison highlights the changes and the evidence differences.
- A caller attempts to view historical or draft information outside their authorization; the surface shows an honest unavailable state and discloses nothing.
- Resubmission is attempted for a receipt-required expense type with no active receipt, and for a receipt-exempt type without a receipt; the first is refused naming every offending transaction, the second is not refused for that reason.
- Two updates race (a stale `expectedVersion`); the second is answered with `409`, values are refetched, and a fresh-version retry succeeds with no field merge.
- A corrected transaction is not yet eligible for a given reviewer (still awaiting an earlier stage); it is not counted as needing that reviewer's decision and offers no decision action.
- A sheet in aggregate settlement mode contains a returned (non-terminal) transaction; aggregate settlement and expense posting are withheld per FR-011-004, and no partial posting occurs. A legacy-mode sheet with an existing posting preserves its established per-transaction settlement behavior per FR-011-007.
- The purchaser has no returned transactions, or the session lacks permission; the workspace shows the correct empty or permission-restricted state without leaking data.
- A load fails or a response is malformed; an error state with retry is shown and the workspace stays intact.
- A returned transaction's owning sheet is in `CORRECTION` (not `OPEN`); correction is still offered when the server authorizes it, and edit/delete are not offered.
- Evidence is inline-safe versus non-inline-safe; preview is offered only for inline-safe authorized types, and non-safe types are download-only.
- A historical decision's reviewer account is later disabled or removed; the historical actor identity and role-at-event remain shown.
- A returned-transactions stage card has zero matching transactions; the card shows a zero count, and selecting it yields an empty filtered list while the other cards keep their counts.
- The purchaser selects a stage-specific summary card and then the Total card; the return-stage filter is applied then cleared, unrelated active filters persist, and pagination resets as appropriate.
- A resubmission fails (for example a missing required receipt); the transaction stays counted, and only a later successful resubmission removes it from the counts.
- A reviewer views a cross-stage return whose return reason or returning-reviewer identity is outside the reviewer's authorization; an honest unavailable state is shown and no access is expanded.

---

## 4. Requirements *(mandatory)*

Functional requirements are user- and outcome-facing (WHAT), are individually testable, and preserve existing behavior. Implementation specifics (components, classes, endpoints as code, schemas) are intentionally excluded and deferred to planning. Requirements are grouped by story; identifiers are stable.

### 4.1 Purchaser Sheets returned-transaction identification (US1, revised)

- **FR-012-100**: The existing purchaser Sheets list MUST clearly identify each sheet that contains one or more transactions currently awaiting purchaser correction, using a returned-transaction indicator on the sheet's list row.
- **FR-012-101**: A sheet with no transactions currently awaiting purchaser correction MUST NOT display a returned-transaction indicator; no misleading indicator is shown.
- **FR-012-102**: A compact returned-transaction count MAY be included on the indicator only when the existing authorized server data for the sheet provides an accurate count; otherwise the indicator is shown without a count.
- **FR-012-103**: No new API property is introduced merely to display the returned-transaction indicator; the indicator is derived from existing authorized sheet/transaction data only.
- **FR-012-104**: Existing returned-transaction filtering remains functional on the Sheets experience.
- **FR-012-105**: Existing correction and resubmission entry points remain functional for returned transactions accessed through the Sheets experience; correction is offered only when the server authorizes it and the transaction is awaiting purchaser correction.
- **FR-012-106**: Existing authorization is unchanged; returned-transaction identification does not expand role-based visibility or permissions.
- **FR-012-107**: Returned-transaction indicators update after a successful resubmission or a refresh of the Sheets list.
- **FR-012-108**: The Sheets list and its returned-transaction indicator MUST be fully usable in Persian RTL and English LTR, responsive to desktop and 390px mobile widths with no horizontal scroll at 390px, keyboard-operable with visible focus, and MUST convey meaning through text and indicators rather than color alone.

> **Superseded (standalone Returns Queue removed):** FR-012-001 through FR-012-019 defined the standalone purchaser returned-transactions workspace with four summary cards, independent search/filter/sort/pagination, and a dedicated navigation entry. Those requirements are superseded by the owner decision above and replaced by FR-012-100 through FR-012-108. US2 (FR-012-020–FR-012-030), US3 (FR-012-040–FR-012-054), and US4 (FR-012-060–FR-012-068) are unchanged.

### 4.2 Purchaser correction experience (US2)

- **FR-012-020**: The correction experience MUST present the return reason, returning reviewer identity, returning stage, and return timestamp prominently, and MUST make authorized historical decisions available read-only.
- **FR-012-021**: The purchaser MUST be able to edit the transaction fields the server permits on the active returned revision; the transaction identity and all prior revisions and historical decisions MUST be preserved.
- **FR-012-022**: The purchaser MUST be able to inspect evidence, preview only authorized inline-safe evidence, download non-inline-safe evidence, and add or remove evidence when authorized, following the existing evidence lifecycle without deleting or rewriting stored evidence.
- **FR-012-023**: The purchaser MUST be able to persist a correction draft without resubmitting; a persisted-but-unsubmitted correction MUST be labelled as the working correction and MUST NOT be presented as a prior official revision.
- **FR-012-024**: Resubmission MUST enforce the conditional receipt rule per FR-091: a receipt-required active expense type MUST be refused without at least one active receipt and the refusal MUST name every offending transaction; a receipt-exempt type MUST NOT be refused for that reason.
- **FR-012-025**: The correction experience MUST guard unsaved changes on cancel, Escape, in-app navigation, browser back, and tab close/reload using the approved save/discard/stay dialog; a pristine form MUST NOT prompt; Escape MUST map to Stay; no field merge may occur on `409`.
- **FR-012-026**: A stale-version `409` MUST refetch the stored record, explain the conflict, and allow a retry with the fresh version.
- **FR-012-027**: A successful resubmission MUST show clear success feedback, MUST restart the established review workflow at Cost Center per FR-049, MUST retain the prior revision per FR-048, and MUST keep historical decisions linked to their original revisions per FR-050.
- **FR-012-028**: The purchaser MUST be able to reach the authorized revision history from the correction experience.
- **FR-012-029**: The correction experience MUST reuse the single canonical correction workflow; it MUST NOT create a parallel correction path, and MUST preserve transaction identity, previous revisions, historical decisions, and existing authorization.
- **FR-012-030**: An unsubmitted purchaser correction draft MUST NOT be presented to a reviewer who is not authorized to access it.

### 4.3 Reviewer re-review experience (US3, all three roles)

- **FR-012-040**: For each of the Cost Center Manager, Senior Manager, and Finance Manager surfaces, when one or more corrected/resubmitted transactions are currently back at that reviewer and require a decision, the sheet MUST display secondary context `1 returned transaction` / `N returned transactions` alongside the primary status, MUST hide it when the count is 0, and it MUST NOT replace the primary status or act as a third primary sheet status.
- **FR-012-041**: The sheet-level secondary count MUST include only corrected/resubmitted transactions that currently require a decision from the relevant reviewer, consistent with existing requirements (FR-006-057, FR-007-064, FR-009-034) and current-revision semantics; it MUST NOT depend on the role that returned the transaction.
- **FR-012-042**: Each corrected/resubmitted transaction MUST show a supplementary corrected/resubmitted indicator and its revision number; the indicator MUST be supplementary information and MUST NOT be a new workflow status.
- **FR-012-043**: Corrected/resubmitted identification MUST be shown independently of which role returned the transaction.
- **FR-012-044**: For a corrected/resubmitted transaction already within the reviewer's authorized visibility scope, the re-review surface MUST present, to the extent authorized, the corrected/resubmitted indicator, the active revision number, the returning review stage, the returning reviewer identity, the return reason, the return timestamp, authorized historical review decisions, and authorized revision comparison; the returning reviewer's role alone MUST NOT determine whether this information is presented (see FR-012-052–FR-012-054).
- **FR-012-045**: Each reviewer surface MUST provide three transaction filter options — All transactions, Initial submissions, and Corrected and resubmitted transactions. Initial submissions and Corrected and resubmitted transactions are mutually exclusive categories that together cover all of the sheet's current-revision transactions; All transactions is their union and MUST show every current-revision transaction, not a third mutually exclusive category. All three filter options MUST be preserved.
- **FR-012-046**: The re-review surface MUST clearly distinguish three cases and MUST NOT conflate them: (a) **effective current-revision decisions** — the server-computed `effectiveDecisions` projection (active revision only; APPROVE/REJECT); (b) **historical decisions** — the full `decisions[]` history, including superseded-revision and RETURN decisions, presented read-only as history; and (c) an **undelivered effective-decision projection** (`effectiveDecisions = undefined`), which MUST be shown as an honest "decision status unavailable" state, MUST NOT be inferred from `decisions[]`, and MUST NOT be treated as an empty delivered result (`effectiveDecisions = []` is a delivered "no effective decision" answer, distinct from undelivered). A historical decision on a superseded revision MUST be presented as history and MUST NOT be presented as the effective current decision.
- **FR-012-047**: Existing stage-specific decision eligibility MUST be preserved; a decision belonging to a superseded revision MUST NOT satisfy the current revision's decision requirement, and decision actions MUST be offered only when the current active revision is eligible for that reviewer (FR-009-043).
- **FR-012-048**: Superseded revisions MUST NOT be counted as separate transactions in any count, statistic, filter, or list; all counts and lists are over current active revisions.
- **FR-012-049**: Existing sheet visibility, primary status precedence, review eligibility, durable Finance retention (FR-009-038), returned-sheet visibility (FR-009-040), and settlement boundaries (FR-011-004, FR-011-007) MUST be preserved. In aggregate settlement mode, a non-terminal returned transaction MUST prevent aggregate sheet settlement and premature expense posting. In legacy settlement mode, the established per-transaction settlement behavior for eligible legacy sheets with existing postings MUST be preserved. This feature does not redefine settlement rules.
- **FR-012-050**: A corrected transaction that is not yet eligible for a given reviewer MUST NOT be counted as requiring that reviewer's decision, MUST NOT offer a decision action, and MUST be shown honestly (for example as awaiting another stage).
- **FR-012-051**: All three reviewer re-review surfaces MUST be localized for English and Persian, support RTL and LTR, be responsive to desktop and 390px with no horizontal scroll at 390px, be keyboard-operable with visible focus, and convey meaning through text and indicators rather than color alone.
- **FR-012-052**: Corrected/resubmitted identification and cross-stage return detail MUST be presented independently of which reviewer role returned the transaction; the returning reviewer's role alone MUST NOT gate presentation of any approved field.
- **FR-012-053**: Cross-stage return-detail presentation MUST preserve existing server-authoritative authorization: it MUST NOT expand transaction, revision, evidence, decision, or reviewer-identity visibility, MUST NOT introduce new access permissions, MUST NOT expose historical information the current reviewer is not authorized to access, MUST NOT expose unauthorized purchaser correction drafts, MUST present honest unavailable states for restricted or unavailable information, MUST keep historical decisions read-only and not interpret them as effective decisions for the active revision, and MUST leave existing review eligibility and action permissions unchanged. If existing authorization prevents presentation of any approved field, the authorization boundary MUST be preserved and the limitation reported rather than resolved by expanding permissions.
- **FR-012-054**: The sheet-level corrected-transaction counters MUST continue to follow FR-012-041 — counting only corrected transactions currently requiring a decision from the relevant reviewer, independently of which reviewer returned them.

### 4.4 Revision history and comparison (US4)

- **FR-012-060**: An authorized purchaser or reviewer MUST be able to compare transaction revisions read-only; the experience MUST NOT expand existing role-based visibility.
- **FR-012-061**: The comparison MUST identify the active revision and each historical revision.
- **FR-012-062**: The comparison MUST show a before-and-after transaction field comparison and highlight changed fields without relying on color alone.
- **FR-012-063**: The comparison MUST show evidence and attachment differences (added, removed, or replaced) to the extent authorized.
- **FR-012-064**: The comparison MUST present historical return reasons and review decisions, each reliably associated with the immutable transaction revision it belongs to (via the authorized `Decision.revisionId` where delivered); when revision association is genuinely unavailable, the comparison MUST show an honest unavailable state and MUST NOT fabricate the association (FR-012-066).
- **FR-012-065**: The comparison MUST support multiple correction cycles, presenting revisions and their decisions chronologically and distinctly, with each historical decision and audit event reliably associated with its immutable transaction revision (via the authorized `Decision.revisionId` / `AuditEvent.revisionId` where delivered); genuinely unavailable associations MUST be shown honestly and MUST NOT be fabricated (FR-012-066).
- **FR-012-066**: The comparison MUST show an honest unavailable state for information the caller is not authorized to access and MUST NOT fabricate values. For return information presented in the re-review or comparison surfaces, the returning review stage MAY remain visible even when the returning reviewer identity, reviewer role, return reason, return timestamp, or returned revision is restricted; each of those fields MUST independently remain unavailable when authorization does not permit its disclosure, and no information may be inferred or fabricated from other fields (Clarifications 2026-12-07).
- **FR-012-067**: All historical revisions and decisions MUST be read-only; viewing them MUST NOT change stored data or the caller's authorization.
- **FR-012-068**: An unsubmitted purchaser correction draft MUST NOT be presented to a reviewer who is not authorized to access it.

### 4.5 Cross-cutting preservation

- **FR-012-080**: The feature MUST preserve existing review-stage sequencing, financial rules, current-revision decision semantics, cost-sheet aggregation rules, settlement behavior (including FR-011-004 and FR-011-007), server-authoritative action permissions, the evidence lifecycle, and audit integrity.
- **FR-012-081**: The corrected/resubmitted indicator and counts MUST be supplementary information only; no new workflow status is introduced.
- **FR-012-082**: All new and changed surfaces MUST be localizable for English and Persian, support RTL and LTR, be responsive, and be accessible, consistent with the approved UI library and existing approved layouts outside this scope.
- **FR-012-083**: This specification MUST NOT be implemented by adding API endpoints, changing the database schema, or expanding permissions; the existing authoritative contract and role-based visibility are reused. **Narrow B01 exception (owner-approved 2026-12-06):** the single additive, backward-compatible `correctedAwaitingDecisionCount` field is permitted on the existing authorized Cost Center Manager, Senior Manager, and Finance Manager queue/sheet responses, as recorded in the Clarifications (Session 2026-12-06) and delivered by the verified bug `manager-returned-count-scope` (B01). `financeReturnedCount` retains its existing meaning (transactions returned by Finance awaiting purchaser correction) and is not renamed, repurposed, or derived from the new field. **Additional owner-approved additive exception (2026-12-06, Option A):** two optional, additive, backward-compatible response properties — `Decision.revisionId: uuid` and `AuditEvent.revisionId: uuid` — are permitted on the existing authorized responses so historical decisions and audit events can be reliably associated with their immutable transaction revisions (FR-012-064/FR-012-065). They MUST remain optional (not added to any `required` list) so existing clients stay compatible; the contract change, backend population, and tests remain future planned work and are not authorized by this specification. **Additional owner-approved additive exception (2026-12-07, Option A — D5):** one optional, additive, backward-compatible `sheetTitle: string` property is permitted on the existing returned-transaction queue response object served by the existing `GET /returns` endpoint, so each returned-transaction entry can show its owning sheet title (FR-012-004). It MUST remain optional (not added to any `required` list), MUST be populated from the authoritative cost-sheet title, MUST NOT be inferred from transaction descriptions or unrelated fields, MUST preserve existing authorization behavior, and MUST NOT introduce a new endpoint; the contract change, backend population, and tests remain future planned work and are not authorized by this specification. **Additional owner-approved additive exception (2026-12-29):** one optional, additive, backward-compatible `allowedActions: CapabilitySet` property is permitted on the existing `TransactionSummary` response object served by the existing `GET /returns` endpoint, so each returned-transaction entry can carry the server-computed capability set for gating the Correct action (FR-005-041 / FR-012-083). It MUST remain optional (not added to any `required` list), MUST be populated from the existing server-side `allowedActions()` calculation, MUST NOT introduce new database lookups, endpoints, permissions, or roles, and MUST preserve existing authorization behavior; the frontend's existing defensive gate (`allowedActions.canCorrect === true` and `AWAITING_PURCHASER_CORRECTION`) is unchanged. Any API expansion beyond the B01 field, the two `revisionId` properties, the `sheetTitle` property, and the `allowedActions` property requires separate owner approval; none of these approvals is blanket authorization for unrelated API changes.

### 4.6 Shared Transaction Details Modal *(approved design baseline V2)*

**Visual baseline:** Visual composition, layout, information hierarchy, responsive behavior, and modal interactions are governed by **Approved Design Baseline V2** (`docs/frontend-redesign/proposals/012-unified-transaction-details/visual-reference/`), approved by the product owner on 2026-12-27. The interactive HTML reference is the primary visual and interaction reference; the screenshots are supporting visual acceptance references. Existing specifications control data semantics, authorization, financial integrity, and workflow behavior.

#### FR-012-084 — Shared modal presentation
A single transaction details modal MUST provide a consistent presentation and data model across all authorized entry points, including purchaser expense sheets, Cost Center Manager review, Senior Manager review, Finance Manager review, and other existing authorized transaction detail entry points. Both purchasers and managers MUST use the same transaction details presentation.

#### FR-012-085 — Shared modal header
The modal header MUST display, consistently across all authorized roles:
1. Transaction identifier
2. Transaction title
3. Associated expense sheet
4. Current transaction status
5. Current amount and currency
6. Active revision number
7. Number of completed return events

#### FR-012-086 — Tab 1: Transaction Information
Tab 1 MUST display the complete authorized information of the active revision, including:
1. Purchaser
2. Cost center
3. Expense type
4. Expense date
5. Description
6. Original submission date and time
7. Active revision submission date and time

Tab 1 MUST display effective managerial decisions for the active revision, supplied by the server. Each displayed decision MUST include:
1. Decision-maker display name at decision time
2. Stable decision-maker identifier
3. Organizational role at decision time
4. Relevant cost center at decision time, where applicable
5. Decision outcome
6. Decision date and time
7. Decision comment, where present
8. Associated revision

Historical decision-maker information MUST remain unchanged after manager reassignment, role changes, display name changes, cost center reassignment, and account deletion or deactivation.

Tab 1 MUST NOT duplicate the active evidence list. Active evidence remains accessible through the existing transaction table evidence functionality.

Effective decisions MUST NOT be derived from historical decisions in the client; they MUST be sourced exclusively from the server-computed `effectiveDecisions` projection.

#### FR-012-087 — Submission and resubmission timestamps
The modal MUST display the original submission date and time and the active revision submission date and time. These MUST be sourced from an authoritative persisted submission event or another verified authoritative timestamp — not from `createdAt`, `activatedAt`, or generic update timestamps without confirming their semantics.

Revision creation time CAN precede actual submission; the two are distinct. Revision activation time records when a revision was activated (initial submission or resubmission), but is not itself the submission timestamp unless confirmed as such.

For historical records without a recoverable authoritative submission timestamp, the modal MUST display a localized unavailable state.

#### FR-012-088 — Tab 2: Previous Versions
Tab 2 MUST display all authorized previous revisions in reverse chronological order using a vertical timeline. Each historical revision MUST provide a complete, independently understandable record containing:
1. Revision number and historical outcome
2. Historical transaction field values
3. Historical amount and currency
4. Purchaser and cost center
5. Expense type, expense date, and description
6. Revision creation date and time
7. Actual submission or resubmission date and time
8. Evidence belonging to that revision
9. All managerial decisions associated with that revision
10. Decision-maker identity and role at decision time
11. Decision timestamps and comments
12. Return reason, where applicable
13. Changes introduced in the subsequent revision

The change summary MUST identify previous and subsequent values for modified fields, including amount changes.

Tab 2 MUST support any number of correction cycles. It MUST NOT assume a maximum of two or three revisions.

Historical decisions MUST remain visible after final approval but MUST never contribute to active revision approval eligibility.

#### FR-012-089 — Historical evidence membership (D4)
The exact evidence membership of every submitted revision MUST be reconstructable. `Evidence.originRevisionId` alone is NOT sufficient proof of historical membership. Evidence carried forward from earlier revisions MUST remain associated with later submitted revisions where it was available. Subsequent evidence deactivation MUST NOT alter the historical representation of earlier submitted revisions.

Evidence changes between revisions MUST be presented independently as added, deactivated, or unchanged. Replacement relationships MUST NOT be inferred from filenames, identifiers, upload order, or simultaneous addition and deactivation.

#### FR-012-090 — Historical evidence file preservation (D2)
After initial submission, evidence deactivation MUST NOT physically delete the historical file. For historical evidence, the modal MUST distinguish whether the evidence belonged to the submitted historical revision and whether the evidence is currently active or inactive.

Where applicable, the modal MUST display: evidence filename, revision membership, addition information, deactivation information, deactivation actor, deactivation timestamp, and authorized historical preview and download.

#### FR-012-091 — Decision-maker cost center (D1)
The modal MUST NOT introduce a database migration or new API field solely to persist the decision-maker's cost center. The modal MUST preserve and display the existing immutable decision actor snapshot (actor identifier, display name, role, decision outcome, decision timestamp, decision explanation, associated revision).

The modal MUST display the historical transaction cost center using the corresponding historical transaction revision. The transaction cost center MUST NOT be presented as proof of the decision-maker's historical organizational assignment. Historical manager assignments MUST NOT be derived from current organizational configuration.

Where historical manager assignment information is unavailable, it MUST be omitted or explicitly represented as unavailable.

#### FR-012-092 — Missing historical information states
The modal MUST explicitly distinguish the following states and MUST NOT fabricate historical metadata:
1. No decision (a stage with no recorded decision)
2. No previous revision (a transaction with only one revision)
3. No evidence (a revision with no evidence items)
4. Information unavailable (historical metadata was never persisted or cannot be recovered)
5. Information inaccessible under existing authorization (the caller is not authorized to access specific historical data)

#### FR-012-093 — Compatibility
The shared transaction details modal MUST preserve:
1. Existing financial calculations
2. Approval eligibility
3. Return and resubmission behavior
4. Historical decision isolation (historical decisions never satisfy active revision requirements)
5. Existing evidence lifecycle policy
6. Existing access-control boundaries
7. English and Persian localization
8. LTR and RTL layouts
9. Responsive behavior, including the existing 390px mobile acceptance baseline

#### FR-012-094 — No new workflow behavior
The modal MUST preserve existing authorized transaction actions without introducing new workflow behavior. It MUST NOT expand business logic, API, persistence, schema, or authorization scope without explicit approval.

#### FR-012-095 — Authoritative timestamp guarantee
For new submissions and resubmissions, the implementation plan MUST guarantee accurate submission timestamp recording and retrieval. If persistence or API changes are necessary to support this, the minimum required change and its compatibility implications MUST be documented in the implementation plan.

### 4.7 Key Entities *(include if feature involves data)*

- **Returned Transaction**: a transaction in the awaiting-purchaser-correction state that has been returned by a review stage; the unit corrected and resubmitted through the existing correction experience, identified at sheet level in the purchaser Sheets list.
- **Owning Sheet (Cost Sheet)**: the sheet that groups the transaction, provides its identity and title, and whose status and settlement are derived from its transactions.
- **Correction Draft (working revision)**: the purchaser's persisted but unsubmitted correction; labelled as the working correction and not an official revision until resubmitted.
- **Transaction Revision**: an immutable version of a transaction; exactly one is active and determines current information and status, while prior revisions remain viewable; superseded revisions are not counted as separate transactions.
- **Review Decision**: an APPROVE, REJECT, or RETURN recorded at a stage and linked to a revision; a decision is *effective* only for the active revision and stage, and a historical decision on a superseded revision is history, not the current decision.
- **Return Event**: the act of returning a transaction, carrying the return reason, returning reviewer identity, returning stage, and timestamp.
- **Review Stage**: Cost Center, Senior, or Finance; determines sequence, eligibility, and the reviewer role that acts.
- **Evidence / Attachment**: a receipt or supporting file attached to a revision, with an active/inactive lifecycle, inline-safe preview eligibility, and audit history.

---

## 5. Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-012-001**: A purchaser can identify any sheet containing a transaction currently awaiting purchaser correction from the existing Sheets list; 100% of such sheets display a returned-transaction indicator and 0 sheets without returned transactions display a misleading indicator.
- **SC-012-002**: 100% of correction resubmissions restart review at Cost Center, retain the prior revision, and keep historical decisions linked to their original revisions; no resubmission creates a parallel workflow.
- **SC-012-003**: The conditional receipt rule is enforced at resubmission with 100% of receipt-required types refused when no active receipt exists and 0 false refusals for receipt-exempt types, with every offending transaction named.
- **SC-012-004**: All three reviewer roles show a consistent corrected/resubmitted indicator and sheet-level secondary count; the count equals the corrected transactions currently requiring that reviewer's decision, and 0 superseded revisions are double-counted.
- **SC-012-005**: Effective current-revision decisions are distinguished from historical decisions with 0 cases of a superseded approval presented as the current effective decision.
- **SC-012-006**: The revision comparison shows before-and-after fields with changed fields highlighted and each decision linked to its revision, with 100% of shown information authorized and 0 unauthorized disclosures.
- **SC-012-007**: A concurrent update is handled by refetch and fresh-version retry with 0 silent field merges and 0 lost updates.
- **SC-012-008**: Unsaved-change protection triggers on every specified leaving event and never prompts on a pristine form.
- **SC-012-009**: All new and changed surfaces are usable in Persian RTL at desktop and 390px and in English LTR, keyboard-operable with visible focus, with no horizontal scroll at 390px.
- **SC-012-010**: Inaccessible historical or draft information is shown as honestly unavailable with 0 fabricated values and 0 unauthorized disclosures.

> **Superseded (standalone Returns Queue removed):** SC-012-011 (four summary cards whose stage counts sum to the total) and SC-012-012's workspace-quantity claims are superseded by the owner decision above. SC-012-012's cross-stage return-detail authorization requirement is preserved under US3 (FR-012-052–FR-012-054).

- **SC-012-012**: For transactions within a reviewer's authorized scope, cross-stage return detail (indicator, active revision number, returning stage, returning reviewer identity, return reason, return timestamp, authorized historical decisions, authorized revision comparison) is presented independently of the returning reviewer's role, with 0 unauthorized disclosures and 0 permission expansions.

- **SC-012-013**: The shared transaction details modal presents identical structure (header + two tabs) across purchaser and all three management roles; 0 role-specific layout deviations.
- **SC-012-014**: Tab 1 displays active revision fields and effective decisions sourced from `effectiveDecisions`; 0 cases of client-derived effectiveness or duplicated active evidence list.
- **SC-012-015**: Tab 2 displays all previous revisions in reverse chronological order with complete per-revision records; 0 missing revisions across multiple correction cycles.
- **SC-012-016**: Historical evidence membership is reconstructable per revision; evidence changes classified as added/deactivated/unchanged only; 0 fabricated replacement claims.

---

## 6. Assumptions

- The product owner has approved the US1–US4 scope; this batch produces the specification and its quality checklist only and stops at the specification-quality review gate.
- Feature ID 012 is the next available sequential identifier (specs 001–011 exist; no `012` directory existed before this batch), confirmed with the installed Spec Kit numbering rules.
- The existing correction workflow, transaction revisions, review decisions, evidence lifecycle, transaction history, role-based visibility, and the authoritative OCS contract are reused. Except for the owner-approved additive API properties — the `correctedAwaitingDecisionCount` field (B01) and the two optional `Decision.revisionId` / `AuditEvent.revisionId` properties (Option A; Clarifications Session 2026-12-06; FR-012-083) and the optional `sheetTitle` property on the existing `GET /returns` response (Option A; Clarifications Session 2026-12-07; FR-012-004/FR-012-083) — no API, database, or permission change is required or authorized; any further API expansion requires separate owner approval. Contract and implementation changes for these properties remain future planned work.
- **D1 — No decision cost center schema expansion:** No database migration or new API field is introduced solely to persist the decision-maker's cost center. The historical transaction cost center is displayed using the corresponding historical transaction revision. Decision-maker cost center is not presented as proof of historical organizational assignment.
- **D2 — No evidence replacement association expansion:** No database field, migration, API field, or new workflow is introduced to associate a deactivated evidence item with a newly uploaded evidence item. Evidence changes are presented as added, deactivated, or unchanged only.
- **D3 — Authoritative submission timestamps:** Actual initial submission and resubmission timestamps are mandatory transaction detail requirements. Revision creation time, revision activation time, actual submission time, return decision time, evidence activity time, and managerial decision time are distinguished. `createdAt`, `activatedAt`, or generic update timestamps are not assumed to represent submission without confirming their semantics. Historical records without a recoverable authoritative submission timestamp display a localized unavailable state.
- **D4 — Verified historical evidence membership:** `Evidence.originRevisionId` alone is not sufficient proof of historical membership. Evidence carried forward from earlier revisions remains associated with later submitted revisions where it was available. Subsequent evidence deactivation does not alter the historical representation of earlier submitted revisions. Targeted automated verification covering multiple correction cycles is required.
- The server-computed effective-decision projection (001 FR-094, delivered) and the existing per-decision revision/effectiveness semantics are the authoritative source for distinguishing effective from historical decisions; no client-invented effectiveness rule is permitted (FR-005-074/FR-005-076).
- The returned-transaction identification surface is the existing purchaser Sheets list (SheetListView), not a standalone workspace. A sheet-level returned-transaction indicator is derived from existing authorized sheet/transaction data only; no new API property is introduced merely to display the indicator (FR-012-103). If the existing server data does not provide an accurate per-sheet returned-transaction count, the indicator is shown without a count (FR-012-102), and sourcing such a count requires a separate owner-approved API change outside this batch.
- "Authorized" in this specification means the existing role- and scope-based visibility enforced server-side; this feature widens no visibility.
- The three suspected defects in §9 are unverified candidates only; if any is later verified, it is handled by the installed Spec Kit bug workflow and does not weaken or supersede any requirement here.
- No application tests, builds, or runtime probes are run in this specification-only batch.

---

## 7. Cross-feature requirement traceability and consistency

### 7.1 Traceability matrix (new → established)

| New requirement group | Story | Established requirements preserved / referenced |
|-----------------------|-------|--------------------------------------------------|
| FR-012-100–108 (Sheets list returned-transaction identification) | US1 | 001 FR-047, FR-061; 005 FR-005-041 (server-authoritative capabilities); existing Sheets list (SheetListView) and StatusBadge surfaces reused unchanged |
| FR-012-020–030 (correction) | US2 | 001 FR-047–FR-051, FR-091, FR-092; 005 FR-005-022, FR-005-024, FR-005-025, FR-005-026, FR-005-036, FR-005-041, FR-005-047, FR-005-074 |
| FR-012-040–054 (re-review, incl. cross-stage return detail per Clarifications 2026-12-04) | US3 | 006 FR-006-057; 007 FR-007-064; 009 FR-009-034, FR-009-038, FR-009-040, FR-009-043, FR-009-044; 001 FR-050, FR-062; 011 FR-011-004 |
| FR-012-060–068 (revision comparison) | US4 | 001 FR-048, FR-050, FR-051, FR-052; 005 FR-005-074, FR-005-076, FR-005-043; 009 FR-009-043 |
| FR-012-080–083 (cross-cutting) | All | Constitution Principles II–V; 001 FR-042/FR-051/FR-091; 011 FR-011-004/FR-011-007 |
| FR-012-084–095 (shared transaction details modal) | All | 001 FR-048/FR-050/FR-051/FR-052; 005 FR-005-074/FR-005-076; 009 FR-009-043 |

### 7.2 Consistency findings

- **No confirmed conflict** with Features 001, 005, 006, 007, 009, or 011 was found. The new requirements are additive and reuse existing behavior; they do not supersede any established requirement.
- **Current-revision decision semantics** (001 FR-050, FR-062; 005 FR-005-074/FR-005-076; 009 FR-009-043) are the basis for US3's effective-vs-historical distinction and US4's decision-to-revision association; they are preserved, not redefined.
- **Secondary-count semantics** (006 FR-006-057, 007 FR-007-064, 009 FR-009-034) are clarified by FR-012-041 to mean corrected transactions currently requiring the relevant reviewer's decision; this is the correct reading and is consistent with 009 FR-009-044. If source is later found to compute the count from the returning reviewer role instead (see §9, candidate 1), that is a defect to be fixed under the bug workflow, not a requirement change here.
- **Settlement boundary** (011 FR-011-004, FR-011-007) is preserved without redefinition: in aggregate settlement mode a returned transaction is non-terminal, so aggregate sheet settlement and expense posting are withheld with no partial posting; in legacy settlement mode the established per-transaction settlement for eligible legacy sheets with existing postings is preserved. This feature changes no settlement behavior.
- **Finance retention and returned-sheet visibility** (009 FR-009-038, FR-009-040) are preserved by FR-012-049 and exercised by US3 scenario 8.
- **D1 — Decision cost center:** Feature 012 does not expand the `WorkflowDecision` entity or `pettycash_workflow_decisions` table to persist decision-maker cost center. This decision is consistent with Features 006, 007, and 009, which rely on the existing immutable actor snapshot and the historical transaction revision's cost center for organizational context.
- **D2 — Evidence replacement:** Feature 012 does not introduce evidence replacement association. This preserves the existing evidence lifecycle policy in Feature 001 (FR-058/FR-059/FR-060) without schema expansion.
- **D3 — Submission timestamps:** Feature 012 distinguishes revision creation time from activation time and actual submission time. This is consistent with Feature 001's revision lifecycle (FR-048) and audit stream (FR-051), which record `activatedAt` on revision activation and `CORRECTED`/`SUBMITTED` events on submission/resubmission.
- **D4 — Evidence membership:** Feature 012 requires reconstructable historical evidence membership per revision. `Evidence.originRevisionId` alone is insufficient; evidence carried forward from earlier revisions must remain associated with later submitted revisions where available.

### 7.3 Required amendments

- None. No existing specification requires amendment to admit this feature. Any future amendment that would change an established requirement must go through the constitution's change process and is out of scope for this batch.

### 7.4 Verified implementation baseline (B01/B02/B03)

The §9 candidates have since been implemented and verified through the Spec Kit bug workflow. They are now the existing baseline; the remaining Feature 012 work builds on them and MUST NOT recreate them.

- **B01 — `manager-returned-count-scope` (verified).** Additive server-side `correctedAwaitingDecisionCount` on the Cost Center, Senior, and Finance queue/sheet responses; the three queue views consume it; `financeReturnedCount` unchanged. Traceability: FR-012-040/041/054, FR-012-083; SC-012-004. Report: `.specify/bugs/manager-returned-count-scope/`.
- **B02 — `manager-historical-decision-projection` (verified).** Effective current-revision decisions use `effectiveDecisions`; historical `decisions[]` remain history and are never presented as effective. Traceability: FR-012-046; SC-012-005. Report: `.specify/bugs/manager-historical-decision-projection/`.
- **B03 — `finance-revision-decision-gating` (verified).** Finance decision gating uses effective current-revision decisions. Traceability: FR-012-046/047; SC-012-005. Report: `.specify/bugs/finance-revision-decision-gating/`.
- **Follow-up — `manager-effective-decision-unknown-indicator` (verified).** `effectiveDecisions` `undefined` → unavailable, `[]` → no decision yet, delivered APPROVE/REJECT → effective; all three roles covered. Traceability: FR-012-046. Report: `.specify/bugs/manager-effective-decision-unknown-indicator/`.

---

## 8. Resolved clarifications (no remaining markers)

Both previously outstanding clarification markers were resolved by explicit product owner decisions on 2026-12-04 and recorded in `## Clarifications` (Session 2026-12-04):

- **US1 summary-statistics set — SUPERSEDED by owner decision (2026-12-08).** The standalone purchaser Returns Queue with four primary summary cards (Total Returned Transactions; Returned by Cost Center Manager; Returned by Senior Manager; Returned by Finance Manager) and the counting/interaction semantics in FR-012-002 and FR-012-014–FR-012-019 is removed from scope. Returned-transaction identification is consolidated into the existing purchaser Sheets list (FR-012-100 through FR-012-108).
- **US3 cross-stage return detail — RESOLVED.** For transactions within a reviewer's authorized visibility scope, cross-stage return detail is presented role-independently (FR-012-044, FR-012-052–FR-012-054; US3 scenarios 10–13), preserving existing server-authoritative authorization with no expansion.
- **US1 Sheets-based identification — RESOLVED by owner decision (2026-12-08).** The purchaser's existing Sheets list identifies sheets containing transactions currently awaiting purchaser correction via a returned-transaction indicator on the sheet row; sheets without such transactions show no misleading indicator; no new API property is introduced merely to display the indicator (FR-012-100–FR-012-108).

**Remaining clarification markers: 0.** The revision-association question (`Decision.revisionId` / `AuditEvent.revisionId`) was resolved by explicit product-owner approval of Option A on 2026-12-06 and recorded in `## Clarifications` (Session 2026-12-06); FR-012-064/FR-012-065 and FR-012-083 are consistent with it. The return-stage visibility question under restricted information access was resolved by explicit product-owner approval of Option A on 2026-12-07 and recorded in `## Clarifications` (Session 2026-12-07); FR-012-066 expresses the approved behavior and FR-012-044/FR-012-052/FR-012-053 are consistent with it (each field remains independently gated by authorization). The owning-sheet-title delivery question (D5) was resolved by explicit product-owner approval of Option A on 2026-12-07 and recorded in `## Clarifications` (Session 2026-12-07): the existing `GET /returns` response carries an optional additive `sheetTitle` property populated from the authoritative cost-sheet title; FR-012-004 and FR-012-083 are consistent with it. Any further unspecified detail is recorded as a non-blocking assumption in §6.

---

## 9. Bug-assessment candidates (separate from this specification)

The following are **suspected defects from prior source inspection, not runtime-verified findings**. They are recorded here only as candidates for the installed Spec Kit bug workflow. They are not fixed, not weakened, and not classified as verified by this specification, and they do not alter any requirement above.

- **Candidate 1 — Returned-transaction counters may depend on the returning reviewer role** rather than the corrected transaction's current review eligibility. If verified, this would contradict FR-012-041 and the secondary-count requirements FR-006-057 / FR-007-064 / FR-009-034, and would be handled by the bug workflow.
- **Candidate 2 — Review cards may consume historical decisions instead of effective decisions** for the active revision. If verified, this would contradict FR-012-046 and the effective-decision semantics of 001 FR-050 / 005 FR-005-074 / 009 FR-009-043, and would be handled by the bug workflow.
- **Candidate 3 — `FinanceQueueView.vue::financeCardDecided()` may treat a historical Finance decision as a current decision.** If verified, this would contradict FR-012-046/FR-012-047 and 009 FR-009-043, and would be handled by the bug workflow.

These candidates are reported for owner triage. This specification does not authorize their investigation, fix, or any source change.

### 9.1 Resolution (recorded 2026-12-06)

All three candidates, plus the unknown-indicator follow-up, have since been verified and fixed through the Spec Kit bug workflow. The historical candidate descriptions above are preserved as evidence; their actual resolution is:

- **Candidate 1 → B01 `manager-returned-count-scope` — verified.** The role-dependent, history-derived returned count was confirmed and replaced by the additive, current-revision, returner-independent `correctedAwaitingDecisionCount` (FR-012-041/054). Report: `.specify/bugs/manager-returned-count-scope/`.
- **Candidate 2 → B02 `manager-historical-decision-projection` — verified.** Confirmed that cards consumed historical decisions; fixed to source the effective indicator from `effectiveDecisions`, keeping history read-only (FR-012-046). Report: `.specify/bugs/manager-historical-decision-projection/`.
- **Candidate 3 → B03 `finance-revision-decision-gating` — verified.** Confirmed `financeCardDecided()` treated a historical Finance decision as current; fixed to gate on effective current-revision decisions (FR-012-046/047). Report: `.specify/bugs/finance-revision-decision-gating/`.
- **Unknown-indicator follow-up → `manager-effective-decision-unknown-indicator` — verified.** Established the `undefined` / `[]` / delivered distinction with three-role regression coverage (FR-012-046). Report: `.specify/bugs/manager-effective-decision-unknown-indicator/`.

---

## 10. Exclusions

- No application source implementation.
- No database migrations.
- No API contract modifications.
- No new or modified test source files.
- No financial rule changes.
- No workflow transition changes.
- No authorization changes.
- No unrelated refactoring.
- No new independent feature creation.
- No staging, committing, pushing, resetting, or cleaning repository files.

Authorized changes for this batch:
- `specs/012-returned-transaction-management/spec.md` (this file).
- `specs/012-returned-transaction-management/plan.md`.
- `specs/012-returned-transaction-management/tasks.md`.
- `docs/frontend-redesign/proposals/012-unified-transaction-details/` (Batch 1 documents).
- Directly conflicting presentation requirements in related feature specifications, only where necessary and explicitly reported.

---

## 11. Boundary and stop condition

**Authorized writes for this batch:**
- `specs/012-returned-transaction-management/spec.md` (this file).
- `specs/012-returned-transaction-management/plan.md`.
- `specs/012-returned-transaction-management/tasks.md`.
- `docs/frontend-redesign/proposals/012-unified-transaction-details/` (Batch 1 documents — updated to reflect D1-D4 decisions).

**Stop condition:** Stop after completing technical verification, specification amendment, planning, task convergence, and documentation consistency analysis. Do not execute implementation tasks. Await product owner review and explicit authorization for the next implementation batch.