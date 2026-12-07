# UX-012-03 — Reviewer Re-review Experience — Design Notes

**Feature:** 012-returned-transaction-management
**Design package:** UX-012-03 (US3 only, all three reviewer roles)
**Work type:** Standalone interactive UX prototype (design activity, not implementation)
**Artifact:** `docs/UI/012-returned-transaction-management/03-reviewer-re-review-minimal.html`
**Owner visual approval status:** **APPROVED (2026-12-07)** — see the canonical record in `specs/012-returned-transaction-management/plan.md` (Constitution VII) and §18 below. Earlier "PENDING" lines in this file are historical per-round records, preserved as evidence and superseded by this approval.

---

## 1. Purpose and scope

High-fidelity, self-contained HTML prototype of the **reviewer re-review experience**
(US3) for the Cost Center Manager, Senior Manager, and Finance Manager surfaces. It is a
design artifact only — not application implementation, not technical planning, and not a
change to any specification, contract, schema, permission, or workflow rule.

In scope: the shared corrected/resubmitted transaction presentation across the three
existing reviewer contexts (D1–D10), the three transaction filters, cross-stage return
detail, effective vs historical decisions, stage eligibility, Finance retention, the
authorized revision-comparison **preview**, evidence preview, restricted/loading/error/
empty states, fa/en RTL/LTR, and 390px responsive behavior.

Out of scope (explicitly not started): the dedicated revision timeline and full comparison
experience (US4, **UX-012-04**), `speckit.plan`, `speckit.tasks`, implementation, and any
API/schema/permission/workflow change.

Visual baseline: the approved UX-012-01 Revision 3 and UX-012-02 Revision 4 prototypes
(final owner approvals 2026-12-04). The same token palette, shell, card, badge, panel,
modal, toast, and responsive conventions are reused. No parallel review workflow, new
primary workflow status, or separate production surface is introduced.

---

## 2. Starting-context verification (performed before first write)

- `git status --short` (branch `main`): only untracked directories
  `.specify/bugs/ux012-prototype-regressions/`,
  `docs/UI/012-returned-transaction-management/`,
  `specs/012-returned-transaction-management/`. No staged or modified tracked files.
- Feature 012 specification present: `specs/012-returned-transaction-management/spec.md`
  (US3 §4.3, FR-012-040–054, SC-012-004/005/009/010/012).
- Approved UX-012-01/02 HTML and notes present; `03-*` did not exist. Chrome
  (`/usr/bin/google-chrome`) and Playwright (`playwright-core`) available.

### Material discrepancies reported (not assumed current)

1. **`AGENT_WORKFLOW.md` is absent** from the checkout (mission §2 lists it as an
   owner-supplied reference). No file by that name exists anywhere in the repository.
2. **`M-004` and `M-017` do not exist** in any file in the checkout (mission §2 and §5
   cite them, and the DECISION_REGISTER.md "especially M-004 and M-017"). The repository's
   `DECISION_REGISTER.md` is **Feature 011-scoped** (decisions D1–D5, pending P1–P6) and
   contains no `M-*` identifiers. The "Feature 006 sheet-first review pattern recorded in
   M-004 and M-017" could not be cited by ID; the design instead preserves the sheet-first
   pattern as it is actually implemented in the approved UX-012-01/02 prototypes and the
   live reviewer components (see §3). This is recorded as a documentation gap for the owner,
   not resolved by inventing decision IDs.

No source drift was found in the reviewer component paths listed in the mission technical
map; all exist at the stated paths.

---

## 3. Requirement-to-design traceability (US3)

| Requirement | Design element in the prototype |
|---|---|
| **FR-012-040** (sheet secondary `N returned transactions`, hidden at 0, never a third primary status) | `#sheetCorrectedCount` renders a secondary pill beside `#sheetPrimaryStatus`; hidden when count is 0; primary status is never replaced. |
| **FR-012-041 / FR-012-054** (count = corrected transactions currently requiring this reviewer's decision, independent of returning role) | `correctedCount(sheet, role)` counts distinct current-revision corrected transactions whose `eligibility === role`; the returning role is never consulted. |
| **FR-012-042** (supplementary corrected indicator + revision number, not a workflow status) | `.indicator--corrected` chip + `.rev-chip` on each card; the workflow status is a separate `.tx-status` chip. |
| **FR-012-043 / FR-012-052** (identification independent of returning role) | Corrected indicator is driven by `tx.isCorrected`, never by `returnContext.stage`; verified across all nine role/return combinations. |
| **FR-012-044** (present indicator, active revision, returning stage, reviewer identity, reason, timestamp, authorized historical decisions, authorized comparison, to the extent authorized) | Return panel (7 fields) + effective/historical decision sections + comparison entry, all gated by authorization (see D10). |
| **FR-012-045** (three filters: All = union; Initial and Corrected mutually exclusive and covering) | `setFilter('all'\|'initial'\|'corrected')`; `visibleTransactions()` partitions by `isCorrected`; All shows the union. |
| **FR-012-046** (historical vs effective distinguished; superseded approval never effective) | Separate `.decisions--effective` (green) and `.decisions--historical` (gray) sections with explicit Effective/Historical tags; effective list is the fixture's `effectiveDecisions` (active revision only). |
| **FR-012-047** (stage eligibility preserved; superseded decision does not satisfy current; actions only when active revision eligible) | `renderEligibility()` + `renderActions()` gate on `tx.eligibility === role` and `allowedActions`; historical decisions never enable actions. |
| **FR-012-048** (superseded revisions never counted/listed separately) | Fixtures carry one current-revision row per transaction; the filter partition test asserts no duplicate rows. |
| **FR-012-049** (visibility, primary-status precedence, Finance retention FR-009-038/040, settlement FR-011-004/007 preserved) | Finance `AWAITING_CORRECTION` primary status; no settlement UI introduced; no workflow redefined. |
| **FR-012-050** (ineligible corrected transaction not counted, no action, shown honestly) | `eligibility--awaiting` "Awaiting {stage}" state; `actions` shows "No decision action is available"; excluded from the count. |
| **FR-012-051** (fa/en, RTL/LTR, desktop + 390px no h-scroll, keyboard, visible focus, not color-only) | Language toggle, `dir`/`lang`, 390px reflow, `:focus-visible`, text+glyph indicators; verified in browser. |
| **FR-012-053** (preserve server-authoritative authorization; no expansion; honest unavailable; historical read-only; no unauthorized draft) | Restricted fixtures show "Unavailable"; no draft is rendered; historical decisions are read-only; no permission is expanded. |
| **SC-012-004** (consistent indicator + count across roles; count = corrected requiring decision; 0 superseded double-count) | Verified per role (CC=2, Senior=1, Finance=1 on S-1001) and zero-count hidden on S-1003. |
| **SC-012-005** (effective vs historical; 0 superseded approvals shown as effective) | Verified on TX-1002 (historical CC approve rev2, active rev3 no effective) and TX-1004 (multi-cycle). |
| **SC-012-009** (fa RTL / en LTR, 390px no scroll, keyboard) | Verified in browser. |
| **SC-012-010** (inaccessible historical/draft honestly unavailable, 0 fabricated, 0 unauthorized disclosure) | Restricted fixture TX-1007; no draft rendered. |
| **SC-012-012** (cross-stage return detail independent of returning role, 0 unauthorized disclosure, 0 permission expansion) | Nine role/return combinations verified; restricted combination shows unavailable. |

Preserved (not redefined): 001 FR-047–051/050/062/094; 005 FR-005-074/076; 006 FR-006-057;
007 FR-007-064; 009 FR-009-034/038/040/043/044; 011 FR-011-004.

---

## 4. Existing components and behavior reused (read-only inspection)

- `src/views/reviews/CostCenterQueueView.vue` — sheet status label (`sheetStatusLabel`),
  manager-state–driven panel, `sheetReturnedCount` secondary indicator shape.
- `src/views/reviews/FinanceQueueView.vue` — `financeStatus` three-state badge
  (`AWAITING_DECISION` / `AWAITING_CORRECTION` / `REVIEW_COMPLETED`) and
  `spanReturnedIndicator` secondary count (hidden at 0).
- `src/views/reviews/SeniorQueueView.vue` — `reviewStatus` presentation, sheet-first modal.
- `src/components/review/PriorDecisionHistory.vue` — decision row vocabulary (stage, type,
  actor + role, explanation, time), compact variant.
- `src/components/review/RevisionInfo.vue` — revision number / amount / description grid.
- `src/components/review/ReviewStageMarkers.vue` — three-stage marker order and
  approve/reject/return/none glyph semantics (meaning not color-only).
- `src/components/review/ReviewDecideActions.vue` — Approve primary, Return warning outline,
  Reject error outline; enabled only on server `allowedActions` via `decisionAllowed()`.
- `src/components/shared/StatusBadge.vue` — quiet tinted status pill palette and the
  review-purple `CORRECTION`/`AWAITING_PURCHASER_CORRECTION` treatment.
- `src/types/api.ts` — `SheetStatus`, `TransactionStatus`, `TransactionStage`, `Decision`,
  `Revision`, `AllowedActions`/`decisionAllowed`, `ManagerTransactionState`,
  `SeniorManagerTransactionState`, `FinanceSheetStatus`, `effectiveDecisions` (FR-094).

The prototype mirrors these vocabularies and the sheet-first review pattern; it does not
invent a new workflow.

---

## 5. Demonstration controls (clearly labelled non-product)

A dashed "Demonstration controls (not part of the product)" bar provides:

- **Demonstration state** — 17 selectable scenarios (see §6).
- **Current reviewer** — Cost Center / Senior / Finance (independent axis).
- **Returning stage (demo)** — Cost Center / Senior / Finance (independent axis).

The current-reviewer and returning-stage selectors are independent, so all **nine**
current-reviewer × returning-stage combinations are reachable. Changing the returning-stage
selector focuses a corrected transaction returned by that stage (when present in the sheet).
All controls are local; no requests are sent.

---

## 6. Demonstration scenarios (17, selectable)

1. Mixed sheet (initial + corrected) in Cost Center review.
2. Corrected transaction returned by Finance, now eligible for Cost Center.
3. Corrected transaction awaiting Cost Center when viewed by Senior.
4. Corrected transaction awaiting Cost Center when viewed by Finance.
5. Corrected transaction eligible for Senior after Cost Center approval.
6. Corrected transaction eligible for Finance after preceding approvals.
7. Finance sheet retained with `Awaiting correction` status.
8. Historical approval on Revision 2 and active Revision 3 with no effective current decision.
9. Multiple correction cycles with distinct revision-associated decisions.
10. Zero corrected transactions requiring a decision (secondary badge hidden).
11. Cross-stage return information (via returning-stage selector).
12. Restricted historical information with honest unavailable states.
13. Loading state.
14. Error state with retry.
15. Empty state.
16. No-results state.
17. Permission-restricted state (no data disclosed).

All fixtures are local and fictional.

---

## 7. Data-availability findings (read-only inspection of the data contract)

The prototype uses **fictional fixtures**. The following distinguishes what the current
contract is verified to expose from what is fixture-only. **No API/schema/permission change
is requested or implied.**

### 7.1 Existing verified production data fields (in `src/types/api.ts`)

- Sheet identity, owner, currency, `status` (`SheetStatus`), `submittedTotal`,
  `submittedAt`, `version` — `SheetSummary`/`ManagerSheetSummary`/`SeniorSheetSummary`/
  `FinanceSheetSummary`.
- Per-transaction: `id`, `sheetId`, `activeRevision` (`Revision` with `number`,
  `amount`, `description`, `costCenter`, `expenseType`, `createdBy`, `createdAt`,
  `active`), `stage` (`TransactionStage`), `status` (`TransactionStatus`),
  `finalOutcome`, `latestDecision?`, `evidenceRequired`, `evidenceCount`, `version`.
- `TransactionDetail`: `allowedActions` (`AllowedActions`), `decisions` (`Decision[]`),
  `effectiveDecisions?` (**FR-094** server-computed, active-revision only, optional),
  `evidence` (`Evidence[]`).
- `Decision`: `id`, `stage`, `decision`, `explanation?`, `actor` (`ActorSnapshot`:
  `userId`, `displayName`, `role`), `decidedAt`. The actor snapshot is historical
  (identity/role at the time).
- Manager/Senior/Finance-scoped state and progress counts
  (`ManagerSheetProgress`, `SeniorSheetProgress`, `FinanceSheetProgress`,
  `FinanceSheetStatus` = `AWAITING_DECISION`/`AWAITING_CORRECTION`/`REVIEW_COMPLETED`,
  `financeReturnedCount?`).
- `allowedActions` keys `canApprove`/`canReject`/`canReturn`/`canEdit`/`canDelete`/
  `canCorrect`; `decisionAllowed()` gates a decision on an explicit `true`.

### 7.2 Fixture-only fields (NOT assumed present in current responses)

- **Returning reviewer display name and role-at-return** per corrected transaction. The
  queue summaries do not carry a per-transaction returning-reviewer identity; the
  `Decision.actor` snapshot exists on the detail read but is not projected as a
  "returning reviewer" field on the queue row. Fixtures supply it; flagged as a
  data-availability dependency.
- **Return reason text** per corrected transaction as a first-class field. It may require
  the return `Decision.explanation` on the detail read, not the queue summary.
- **Return timestamp** as a distinct field (may be the return `Decision.decidedAt`).
- **Returned revision number** (which revision was returned) — derivable from the return
  decision's revision association, but not a queue-row field.
- **Per-transaction corrected/resubmitted boolean** (`isCorrected`) — must be derived from
  revision history / return decisions; not a queue-row flag.
- **Per-transaction decision eligibility for the current reviewer** as a single field —
  currently expressed via `managerState`/`seniorState`/`financeStatus` + `allowedActions`,
  not one uniform "eligibleForCurrentReviewer" boolean.
- **Revision-comparison data** (before/after field diffs) — belongs to US4/UX-012-04; the
  prototype's comparison is a bounded fictional preview.
- **Sheet-level "N returned transactions" secondary count** — the Finance queue already
  computes `financeReturnedCount`; the Cost Center view computes a returned count from
  detail reads. A uniform, role-independent secondary count across all three surfaces is a
  planning obligation (see §9).

### 7.3 Fields that may be unavailable in current responses

Returning reviewer identity/role, return reason, return timestamp, returned revision
number, per-row corrected flag, and per-row current-reviewer eligibility are the fields
most likely to be absent or only partially present depending on the surface. The prototype
shows them from fixtures and models honest unavailable states where authorization restricts
them.

### 7.4 Honest unavailable-state behavior

When a field is restricted (fixture `restricted: true`) or absent, the prototype renders
`غیرقابل دسترس` / `Unavailable` in place of the value, never a fabricated value, and never
discloses an unauthorized purchaser draft. Restricted historical decisions render a single
honest unavailable note rather than any decision content.

### 7.5 Existing authorization boundaries (preserved, not expanded)

- Server-authoritative `allowedActions` govern whether a decision button is enabled; the
  prototype enables a button only on an explicit `true`.
- Historical decisions are read-only and never interpreted as effective for the active
  revision.
- Reviewer identity/role visibility is unchanged; restricted fixtures show unavailable.
- No unsubmitted purchaser correction draft is rendered in any reviewer view.
- Existing review eligibility (Cost Center → Senior → Finance) and Finance retention are
  preserved.

---

## 8. Authorization-restricted states (D10) — verified

- Unauthorized historical information is not displayed (restricted fixture shows a single
  honest unavailable note; no decision content).
- Unauthorized reviewer identity is not exposed (`return-reviewer` = Unavailable).
- Unsubmitted purchaser correction drafts are not displayed (no draft rendered anywhere).
- Historical decisions remain read-only (no mutation controls).
- Decision actions are unavailable when the server does not grant them (ineligible
  transactions show "No decision action is available" and no buttons in the DOM).

No permission expansion is performed.

---

## 9. Boundary with UX-012-04 (revision comparison)

FR-012-044 requires access to **authorized revision-comparison information**. This package
provides a **bounded, read-only comparison preview** (an entry point per corrected
transaction that opens a concise before/after field table with changed rows highlighted and
an explicit boundary note). The **complete revision timeline and the dedicated comparison
experience belong to UX-012-04** and are intentionally not built here. The preview states
this boundary in-product and in these notes. No redesign of UX-012-04 is implied.

---

## 10. Visual and accessibility choices

- Reused token palette, shell, top bar, sidebar, cards, badges, panels, modals, toast, and
  responsive breakpoints from the approved UX-012-01/02 prototypes.
- Meaning is carried by text and glyphs (↺ corrected, • initial, ✓/✕/↩/• stage markers,
  Effective/Historical tags, "Selected"/"Unavailable"), never color alone.
- Visible `:focus-visible` outline; cards are keyboard-operable (Enter/Space) with
  `aria-expanded`; Escape closes modals.
- Persian RTL with Persian digits and Jalali dates via `Intl.DateTimeFormat('fa-IR')`;
  English LTR with Gregorian dates via `Intl.DateTimeFormat('en-US')`.
- 390px reflow with no horizontal scroll (verified fa + en); desktop two-column return grid.
- Light theme only in the prototype (the approved prototypes are light); dark-theme tokens
  are a production obligation, not restyled here.

---

## 11. Verification summary

Targeted Playwright verification in **official Google Chrome** (`channel: 'chrome'`),
value-level assertions (not screenshot presence alone):

- **119/119 assertions passed**, 0 failures.
- **0 browser console errors** (no `console.error`, no `pageerror`).
- Coverage: D1 count semantics (per role + zero hidden); D2 indicator/revision/status/
  identity; D3 three-filter partition (All = Initial + Corrected, no duplicates); D4 all
  nine current-reviewer × returning-stage combinations; D5 historical vs effective
  (incl. multi-cycle); D6 eligibility + no actions when ineligible + capability-gated
  actions; D7 Finance `Awaiting correction`; D8 comparison preview + UX-012-04 boundary;
  D9 evidence preview + restricted evidence; D10 restricted states + no draft; 13+
  demonstration states; fa RTL / en LTR; 390px no overflow (fa + en); keyboard visible
  focus.
- Screenshots captured **only after asserting** `documentElement.lang`/`dir`.
- Browser engine: Google Chrome (system), channel `chrome`. Bundled Chromium/Firefox/
  WebKit/Edge were not used.

Evidence: `artifacts/visual-review/ux012-03/round-1/` (11 screenshots):
`01-cc-review-fa-rtl.png`, `02-senior-review-fa-rtl.png`, `03-finance-review-fa-rtl.png`,
`04-cross-stage-return-fa-rtl.png`, `05-historical-vs-effective-fa-rtl.png`,
`06-finance-awaiting-correction-fa-rtl.png`, `07-restricted-info-fa-rtl.png`,
`08-cc-review-en-ltr.png`, `09-finance-awaiting-correction-en-ltr.png`,
`10-mobile-390-fa-rtl.png`, `11-mobile-390-en-ltr.png`.

This model does not support image input; no pixel-level visual inspection is claimed.
Owner visual approval remains **PENDING**.

---

## 12. Production planning obligations (handoff, not decided here)

- Confirm and, if needed, project the returning-reviewer identity/role, return reason,
  return timestamp, returned revision, per-row corrected flag, and per-row current-reviewer
  eligibility through the authorized read models — without expanding authorization.
- Provide a uniform, role-independent sheet-level secondary corrected count across all
  three reviewer surfaces (the Finance queue already has `financeReturnedCount`; the Cost
  Center/Senior surfaces need an equivalent), counting only corrected transactions that
  currently require that reviewer's decision.
- Deliver the full revision timeline and dedicated comparison experience in UX-012-04.
- Provide dark-theme tokens and production Persian-calendar date handling consistent with
  existing conventions.
- Reuse the single canonical review workflow; do not create a parallel path.

These are recorded as limitations/planning obligations, not resolved by expanding the API.

---

## 13. Approval record

- **Status:** UX-012-03 — prototype created and technically verified; **owner visual
  approval PENDING**.
- A technically passing prototype is **not** owner visual approval.
- Prohibited operations were not performed: no production source, API, schema, permission,
  workflow, or settlement changes; no changes to the Feature 012 specification, plans, or
  task ledgers; no modifications to UX-012-01/02; no UX-012-04 creation; no dependency
  installs; no Nextcloud runtime mutations; no Git staging/commit/push/branch/reset/clean.

---

## 14. Round 2 — Design redesign (owner-authorized)

**Owner visual approval status:** Round 1 was **rejected** (structural design conflicts with
the approved application model). The owner explicitly authorized this redesign. This is a
**design-only** activity; it does not authorize application implementation. Round 1 history
and its `artifacts/visual-review/ux012-03/round-1/` screenshots are preserved unchanged; this
round creates a separate `round-2/` evidence set.

### 14.1 Binding decisions applied

- **DECISION M-014** — Main queue filtering operates on **Cost Sheets**; transaction search,
  filtering, and sorting operate **inside the sheet-details modal**. Cost Sheet remains the
  primary review context.
- **DECISION M-017** — Preserve Cost-Sheet-first modal UX, transaction cards, evidence
  previews, independent transaction decisions, and Persian RTL / English LTR behavior.

No parallel review architecture is introduced.

### 14.2 Material reference discrepancy (reported, not resolved by invention)

The mission lists `docs/frontend-redesign/proposals/006-management-review-quick-review/` as the
primary structural reference. **That directory does not exist in the checkout** (the only 006
artifacts are `docs/reports/006-management-review-phase-1.md` and
`docs/decisions/ADR-006-no-foreign-keys-or-check-constraints.md`). The redesign therefore uses
the **live reviewer components** as the structural authority — `SheetDetailsModal.vue`,
`TransactionReviewCard.vue`, `TransactionInlineDetail.vue`, and the three queue views — which
are the implemented form of the approved Feature 006/007/009 reviewer experience. This is a
documentation gap for the owner, not resolved by fabricating a proposal.

### 14.3 Structural corrections (Round 1 → Round 2)

| ID | Correction | Round 1 → Round 2 |
|----|-----------|-------------------|
| D1 | Page shell | Standalone sheet-card on the page → **role-specific queue page** (breadcrumb, queue header eyebrow/title + refresh, stat summary, search + status tabs + cost-center filter, sheet table with mobile card reflow). |
| D2 | Review unit | Transactions listed directly on the page → **Cost Sheet is the row**; opening a sheet launches the **Sheet Details Modal**. |
| D3 | Modal | No sheet modal → fixed-frame modal (stable `min(1180px,100vw-140px)` × `min(860px,100vh-76px)`, 390px `100vw-32px`), header identity + per-currency metrics + progress, four tabs (Transactions/Approvals/Overview/History), single scroll container. |
| D4 | Transaction presentation | Custom card → established card anatomy: icon, title (disclosure), expense date, meta (id · cost center · expense type), amount, status badge, three stage markers, evidence tiles + “+N more”, decide bar; inline expansion for detail. |
| D5 | Filtering location | Page-level filter bar → **inside the modal** (All / Initial / Corrected + result count). |
| D6 | Corrected info | Standalone return panel above list → folded into the card (supplementary `↺ Corrected` indicator + revision chip, never a status) and the inline expansion’s return panel. |
| D7 | Role switching look | Role selector on the page → clearly-labelled non-product demo bar; the queue itself always looks like the role’s real queue (nav active state, breadcrumb, title, status vocabulary). |

### 14.4 Requirement-to-design traceability (unchanged intent, new structure)

All Round 1 traceability (§3) is preserved. The same fixtures and semantics now render inside
the queue + modal structure: secondary returned count on the sheet row and modal header
(FR-012-040/041/054); per-card corrected indicator + revision (FR-012-042/043); modal filter
partition (FR-012-045); effective vs historical decisions in the expansion (FR-012-046);
eligibility + capability-gated actions (FR-012-047/050); Finance `Awaiting correction`
(FR-012-049); comparison preview + UX-012-04 boundary (FR-012-044); evidence preview +
restricted evidence (FR-012-022/053); honest unavailable/loading/error/empty/permission
states (FR-012-010/053); fa/en RTL/LTR + 390px (FR-012-051).

### 14.5 Data-availability limitations

Unchanged from §7: returning reviewer identity/role, return reason, return timestamp, returned
revision, per-row corrected flag, per-row current-reviewer eligibility, and revision-comparison
diffs are **fictional fixtures**, not verified production queue-row fields. No API/schema/
permission change is requested or implied.

### 14.6 Round 2 verification

To be recorded in the completion report: targeted Playwright checks in official Google Chrome
(`channel: 'chrome'`), value-level assertions, `lang`/`dir` asserted before screenshots, new
evidence under `artifacts/visual-review/ux012-03/round-2/`. Owner visual approval remains
**PENDING**.

---

## §15 — Round 2 Evidence Inventory and Acceptance Limitations

**Work type:** Documentation and visual-evidence inventory only. The Round 2 prototype redesign
is complete and is **not** reopened by this section. No browser tests were re-run and no
screenshot was regenerated, moved, or deleted. Owner visual approval remains **PENDING**.

### 15.1 Actual screenshot inventory

The Round 2 directory `artifacts/visual-review/ux012-03/round-2/` contains **20** PNG files.
The earlier report's "01–12" numbering is reconciled below: the mobile shots `11` and `12` each
exist as **two** language variants (`fa` and `en`), and shots `13`–`18` complete the matrix,
giving 12 desktop + 8 mobile = 20 files.

| # | Filename | Role | Language | Direction | Viewport | Class |
|---|----------|------|----------|-----------|----------|-------|
| 01 | `01-cc-queue-fa-rtl.png` | Cost Center | fa | RTL | 1440×900 | Desktop |
| 02 | `02-cc-modal-transactions-fa-rtl.png` | Cost Center | fa | RTL | 1440×900 | Desktop |
| 03 | `03-cc-modal-expanded-return-fa-rtl.png` | Cost Center | fa | RTL | 1440×900 | Desktop |
| 04 | `04-cc-modal-overview-fa-rtl.png` | Cost Center | fa | RTL | 1440×900 | Desktop |
| 05 | `05-senior-modal-fa-rtl.png` | Senior | fa | RTL | 1440×900 | Desktop |
| 06 | `06-finance-queue-awaiting-correction-fa-rtl.png` | Finance | fa | RTL | 1440×900 | Desktop |
| 07 | `07-finance-modal-fa-rtl.png` | Finance | fa | RTL | 1440×900 | Desktop |
| 08 | `08-restricted-info-fa-rtl.png` | Cost Center | fa | RTL | 1440×900 | Desktop |
| 09 | `09-cc-queue-en-ltr.png` | Cost Center | en | LTR | 1440×900 | Desktop |
| 10 | `10-cc-modal-en-ltr.png` | Cost Center | en | LTR | 1440×900 | Desktop |
| 11a | `11-mobile-390-fa-queue.png` | Cost Center | fa | RTL | 390×844 | Mobile |
| 11b | `11-mobile-390-en-queue.png` | Cost Center | en | LTR | 390×844 | Mobile |
| 12a | `12-mobile-390-fa-modal.png` | Cost Center | fa | RTL | 390×844 | Mobile |
| 12b | `12-mobile-390-en-modal.png` | Cost Center | en | LTR | 390×844 | Mobile |
| 13 | `13-senior-review-en-desktop.png` | Senior | en | LTR | 1440×900 | Desktop |
| 14 | `14-senior-review-fa-mobile-390.png` | Senior | fa | RTL | 390×844 | Mobile |
| 15 | `15-senior-review-en-mobile-390.png` | Senior | en | LTR | 390×844 | Mobile |
| 16 | `16-finance-review-en-desktop.png` | Finance | en | LTR | 1440×900 | Desktop |
| 17 | `17-finance-review-fa-mobile-390.png` | Finance | fa | RTL | 390×844 | Mobile |
| 18 | `18-finance-review-en-mobile-390.png` | Finance | en | LTR | 390×844 | Mobile |

Role, language, direction, and viewport are taken from the verification/capture scripts'
deterministic steps (default state is Cost Center / fa; mobile `en` variants toggle language
only, so mobile Cost Center role is unchanged). Dimensions are the actual PNG pixel sizes.

### 15.2 Coverage matrix (Role × Language × Viewport)

● = represented by at least one actual file. All **12** combinations are now covered.

| Role | Lang | Desktop | Mobile |
|------|------|---------|--------|
| Cost Center | fa | ● (01–04, 08) | ● (11a, 12a) |
| Cost Center | en | ● (09, 10) | ● (11b, 12b) |
| Senior | fa | ● (05) | ● (14) |
| Senior | en | ● (13) | ● (15) |
| Finance | fa | ● (06, 07) | ● (17) |
| Finance | en | ● (16) | ● (18) |

**Missing combinations: none.** All 12 role × language × viewport combinations (3 roles × 2
languages × 2 viewports) are represented by actual files. The earlier "seven missing" count was
an arithmetic error; the correct pre-completion gap was six, now closed.

### 15.3 Fixture-data disclosure

The prototype uses **fictional local fixtures**. The following are **illustrative fixture
fields, not verified production API fields**:

- Returning reviewer identity and role.
- Return reason.
- Return timestamp.
- Returned revision.
- Per-row corrected flag.
- Per-row eligibility.
- Comparison differences.

The prototype does **not** establish backend support, API contracts, authorization rules, or
production data availability for these fields. No API, schema, permission, workflow, or
financial-rule change is requested or implied.

### 15.4 Design-reference limitation

The exact path `docs/frontend-redesign/proposals/006-management-review-quick-review/` was
checked and is **absent** in this checkout. Consequently:

- The implementation used existing reviewer components (`SheetDetailsModal.vue`,
  `TransactionReviewCard.vue`, `TransactionInlineDetail.vue`, and the queue views) as structural
  references.
- The missing proposal prevents confirmation of direct visual correspondence with that reference.
- This limitation does **not** invalidate the completed browser assertions (45/45, 0 console
  errors).
- Owner visual approval remains **PENDING**.

### 15.5 Preservation

Round 1 evidence (`artifacts/visual-review/ux012-03/round-1/`, 11 files) is untouched. The HTML
prototype was not modified by this documentation pass.

### 15.6 Evidence completion pass (shots 13–18)

Six previously missing role × language × viewport combinations were captured with the installed
Playwright and official Google Chrome (`{ browserName: 'chromium', channel: 'chrome' }`):

| # | Filename | Role | Language | Direction | Viewport |
|---|----------|------|----------|-----------|----------|
| 13 | `13-senior-review-en-desktop.png` | Senior | en | LTR | 1440×900 |
| 14 | `14-senior-review-fa-mobile-390.png` | Senior | fa | RTL | 390×844 |
| 15 | `15-senior-review-en-mobile-390.png` | Senior | en | LTR | 390×844 |
| 16 | `16-finance-review-en-desktop.png` | Finance | en | LTR | 1440×900 |
| 17 | `17-finance-review-fa-mobile-390.png` | Finance | fa | RTL | 390×844 |
| 18 | `18-finance-review-en-mobile-390.png` | Finance | en | LTR | 390×844 |

For each shot the reviewer context was set via the existing demonstration control, the language
was selected, the actual `html[lang]`/`dir` was asserted (`fa`/`rtl`, `en`/`ltr`), the viewport
was set, rendering was allowed to stabilize, and the screenshot was captured. No console errors
occurred. The prototype HTML was not modified. Round 2 totals are now **20** PNGs (12 desktop
1440×900, 8 mobile 390×844); all 12 coverage combinations are represented. Owner visual approval
remains **PENDING**.

---

## §16 — Round 3: Minimal-additive revision (owner-authorized)

**Owner visual approval status:** Round 2 was **rejected** by the owner as *excessive redesign*.
The owner stated the existing manager pages are complete and that only a **small returned-transaction
section** should be added. This round is a **design-only, minimal-additive** revision. It does not
authorize application implementation. Round 1 and Round 2 artifacts and their evidence
(`artifacts/visual-review/ux012-03/round-1/`, `round-2/`) are preserved unchanged; this round creates
a separate `round-3-minimal/` evidence set.

### 16.1 Non-negotiable boundary (what is reused, unchanged)

The existing manager interfaces are treated as **approved and complete**. This revision reuses their
actual implementation and does **not** redesign: queue page shell, header/navigation, sheet table,
Sheet Details Modal geometry, the four modal tabs, search/filter toolbar placement, transaction card
architecture, decision bar, evidence-preview architecture, or role-specific page layouts. No parallel
manager-review interface is introduced.

Reused as the structural authority (read-only): `CostCenterQueueView.vue`, `SeniorQueueView.vue`,
`FinanceQueueView.vue`, `SheetDetailsModal.vue`, `TransactionReviewCard.vue`,
`TransactionInlineDetail.vue`, `ReviewStageMarkers.vue`.

### 16.2 Only these additive elements are shown

- **A. Corrected/resubmitted indicator (card).** A compact supplementary `↺ Corrected / resubmitted`
  badge plus the active revision number (`activeRevision.number`, shown as `rev 2`). The existing
  status badge and three stage markers are preserved; no new workflow status is introduced.
- **B. Compact return-information section (inline expansion).** Inside the existing inline expansion:
  returning stage, returning reviewer identity, returning reviewer role, return reason, return
  timestamp, and returned revision — each with an honest `Unavailable` state when restricted. No
  fixture value is presented as production data.
- **C. Effective vs historical decisions.** The existing `effectiveDecisions` (effective) and
  `decisions[]` (historical) presentation is shown as already-shipped context (B02/B03), including
  the undelivered (`unavailable`) vs empty (`no decision yet`) distinction.
- **D. Sheet-level returned count.** The existing secondary sheet-row indicator is shown consuming
  `correctedAwaitingDecisionCount` (B01). No new summary card, primary status, or queue redesign.
- **E. Existing filters.** All transactions / Initial submissions / Corrected and resubmitted are
  shown inside the modal (FR-012-045 target; not yet in production — see §12/§16.5).

### 16.3 Role coverage

A clearly-labelled non-product demonstration control switches the current reviewer (Cost Center /
Senior / Finance) and the demonstration state (mixed, cross-stage return, superseded approval,
restricted info, zero count). The card/expansion is identical across roles; only eligibility labels
and the returning-stage axis change. Role-specific eligibility and authorization are unchanged.

### 16.4 Data-availability limitations (unchanged from §7/§15.3)

Returning reviewer identity/role, return reason, return timestamp, returned revision, per-row
corrected flag, per-row eligibility, and comparison diffs remain **fictional fixtures**, not verified
production queue-row fields. The prototype does not establish backend support and requests no
API/schema/permission change. The single authorized additive field is `correctedAwaitingDecisionCount`
(B01, FR-012-083); the corrected/resubmitted badge, revision chip and return-information section are
design targets whose production data projection is a planning obligation (§12), not implemented here.

### 16.5 Verification

Targeted Playwright checks in official Google Chrome (`channel: 'chrome'`), value-level assertions,
`lang`/`dir` asserted before screenshots, new evidence under
`artifacts/visual-review/ux012-03/round-3-minimal/`. Owner visual approval remains **PENDING**.
---

## §17 — Round 4: Design corrections (owner-authorized)

**Owner visual approval status:** Round 3 (minimal-additive) direction is **approved**; this round
corrects the prototype per the owner's review. **Design-only** — it does not authorize application
implementation. Round 1–3 artifacts and evidence are preserved unchanged; this round creates a
separate `artifacts/visual-review/ux012-03/round-4/` evidence set. No manager page architecture is
changed: queue shell, sheet table, modal geometry, four tabs, card anatomy, decision bar, evidence
preview, and role layouts are reused unchanged. Only the two approved additive elements remain
(corrected/resubmitted badge + revision chip on the card; return-information section in the inline
expansion).

### 17.1 Corrections applied

| ID | Correction | Before → After |
|----|-----------|----------------|
| A | Effective-decision rendering | Empty array was treated as approval (`m.effective ? 'approve'`) and a delivered decision was never rendered. Now a true tri-state: `undefined` → "decision status unavailable"; `[]` → "no decision yet"; `[delivered]` → the actual APPROVE/REJECT rendered. Stage markers derive only from a delivered decision; an empty array is never approval. B02/B03 behavior preserved. |
| B | Returning reviewer consistency | Reviewer identity/role were hard-coded to Cost Center regardless of returning stage. Now returning stage, reviewer identity, and reviewer role always agree (cross-stage cc→Finance shows the Finance reviewer + Finance role). Restricted info stays honestly unavailable. |
| C | Mixed transaction state | "Mixed" showed two corrected cards and no initial. Now it contains one initial + one corrected, each correctly classified; the three filters (All / Initial / Corrected) are data-driven and the visible count updates dynamically. |
| D | Returned-count terminology | Ambiguous "N returned transactions" replaced with "corrected transaction(s) awaiting your decision" / «تراکنش‌های اصلاح‌شده در انتظار تصمیم شما». `correctedAwaitingDecisionCount` and `financeReturnedCount` remain distinct; no backend semantics changed. |
| E | Layout preserved | No new cards, tabs, pages, or navigation introduced. |

### 17.2 Verification (Round 4)

Official Google Chrome (`channel: 'chrome'`), value-level assertions, `lang`/`dir` asserted before
each screenshot, no page-level horizontal overflow, 0 console/page errors. **83/83 assertions
passed, 0 failures.** 20 screenshots under `artifacts/visual-review/ux012-03/round-4/`. Owner
visual approval remains **PENDING**.

---

## §18 — Round 5: Design corrections (owner-authorized)

**Owner visual approval status:** Round 4 direction **approved**; this round applies the owner's limited
corrections. **Design-only** — no application implementation. Round 1–4 evidence is preserved; this
round creates `artifacts/visual-review/ux012-03/round-5/`. Manager page architecture, tabs, card
anatomy, decision bar, evidence preview, and role layouts are unchanged.

### 18.1 Corrections applied

| ID | Correction | Before → After |
|----|-----------|----------------|
| A | Effective-decision three-state indicators | `undefined` and `[]` both rendered as "none" (•). Now `undefined` → all three stage indicators use a distinct **unknown** state (`?`, amber, `role="img"` + `aria-label`); `[]` → "no decision yet" (•); delivered → the actual decision. An unavailable projection is never shown as empty or as approval. Historical/effective distinction preserved (FR-012-046). |
| B | Restricted return information | See §18.2 — requirement ambiguity reported; current behavior preserved (returning stage remains visible; identity/role/reason/time/revision show `Unavailable`). No new privacy rule invented. |
| C | Date consistency | Persian/English pairs corrected to the same calendar date: `2026-09-20`=`۱۴۰۵/۰۶/۲۹`, `2026-09-22`=`۱۴۰۵/۰۶/۳۱` (expense date and return date). Verified with `Intl.DateTimeFormat('fa-IR-u-ca-persian')`. |
| D | Version label | Internal comment refreshed from "Round 3" to "Round 5" to match the actual (newest) working-tree content; no older copy was restored. |

### 18.2 Restricted return information — requirement ambiguity (reported, not decided)

FR-012-066 requires an honest unavailable state for information the caller is not authorized to access
and prohibits fabricating values. FR-012-044/052/053 present cross-stage return detail "to the extent
authorized" and require honest unavailable states for restricted information. **None of these
requirements explicitly resolves whether the returning *stage* alone may remain visible when the
returning reviewer identity, role, reason, timestamp, or revision are restricted.** The prototype
therefore **preserves the current behavior** (returning stage visible; the other fields `Unavailable`)
and **does not** invent a new privacy rule. This visibility question is reported to the product owner
as an open ambiguity; if the owner requires stage to be withheld under restriction, that is a
Spec Kit clarification, not a design change made here.

### 18.3 Verification (Round 5)

Official Google Chrome (`channel: 'chrome'`), value-level assertions, `lang`/`dir` asserted before
each screenshot, no page-level horizontal overflow, 0 console/page errors. Evidence under
`artifacts/visual-review/ux012-03/round-5/`.

### 18.4 Approval record

- **Status:** UX-012-03 (US3 reviewer re-review, minimal-additive, all three roles) — **owner visual approval granted** on the Round 5 design (`03-reviewer-re-review-minimal.html`).
- **Approval date:** 2026-12-07.
- **Canonical record:** `specs/012-returned-transaction-management/plan.md` (Constitution VII per-design approval table).
- **Evidence:** `artifacts/visual-review/ux012-03/round-5/`.
- **Prototype approval is not production acceptance.** Final production acceptance remains a separate owner gate.
