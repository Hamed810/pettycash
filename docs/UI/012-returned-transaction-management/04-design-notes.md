# UX-012-04 — Revision History and Comparison — Design Notes

**Feature:** 012-returned-transaction-management
**Design package:** UX-012-04 (US4 only)
**Work type:** Standalone read-only UX prototype (design activity, not implementation)
**Artifact:** `docs/UI/012-returned-transaction-management/04-revision-comparison.html`
**Owner visual approval status:** **APPROVED (2026-12-07)** — see the canonical record in `specs/012-returned-transaction-management/plan.md` (Constitution VII) and §12 below. Earlier "PENDING" lines in this file are historical per-round records, preserved as evidence and superseded by this approval.
**Owner decision gate:** **RESOLVED (Option A, 2026-12-06)** — optional additive `revisionId` on `Decision` and `AuditEvent` is **approved**; production contract implementation is **pending** (see §5).

---

## 1. Purpose and scope

A read-only **revision history and comparison** experience (US4) for an authorized purchaser or
reviewer. It identifies the active and historical revisions, shows a before/after field comparison
with changed fields called out in text, shows evidence differences, and lists historical return
reasons and decisions chronologically — with an honest unavailable state where the current contract
cannot associate a decision with its revision.

Out of scope (explicitly not started): `speckit.plan`, `speckit.tasks`, implementation, and any
API/schema/permission/workflow change.

## 2. Entry points and reuse (no new architecture)

The comparison is reached from the **existing** entry points and adds **no** new Sheet Details Modal
tab and **no** replacement manager page:

- Purchaser: the authorized revision history reachable from the correction experience (FR-012-028).
- Reviewer: the authorized revision comparison reachable from the transaction card / inline
  expansion (FR-012-044).

Reused read-only: `TransactionDetailView.vue`, `TransactionInlineDetail.vue`, the revision and
evidence repositories, and the existing revision-history presentation. Historical data is never
mutated.

## 3. Required behavior → design element

| Requirement | Design element |
|---|---|
| FR-012-061 identify active + historical revisions | Chronological timeline; active revision badged `Active`, prior revisions `Superseded`. |
| FR-012-062 before/after field comparison, changed fields highlighted (not color-only) | Two-column compare table; changed rows carry a `● changed` text tag plus a tinted row. |
| FR-012-063 evidence added/removed/replaced, to the extent authorized | Evidence-difference list with `added` / `removed` / `replaced` badges; restricted → `Unavailable`. |
| FR-012-064 historical return reasons and decisions associated with their revision | Return/decision cards listed chronologically; **association shown as `unavailable`** where the contract cannot supply it (see §5). |
| FR-012-065 multiple correction cycles | Timeline and compare handle rev 1→2→3 (multi-cycle) and rev 1→2 (single). |
| FR-012-066 honest unavailable, no fabrication | Restricted/absent fields render `Unavailable`; no value is invented. |
| FR-012-067 read-only | No edit/mutation controls; read-only banner. |
| FR-012-068 no unauthorized purchaser draft | No draft is rendered anywhere. |

## 4. Data availability (verified against the live checkout, 2026-12-06)

Verified in `src/types/api.ts`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, and
`lib/Infrastructure/Http/TransactionPayloadFormatter.php`:

| Entity | Fields available | Revision association |
|---|---|---|
| `Revision` (api.ts:617; contract:2743) | `id`, `number`, `expenseDate`, `amount`, `description?`, `costCenter`, `expenseType`, `createdBy`, `createdAt`, `active` | **Reliable** — immutable `id` + `number` + `active`. |
| `Evidence` (api.ts:704; contract:2794) | `id`, `transactionId`, `revisionId`, `name`, `mediaType`, `sizeBytes`, `active`, `uploadedBy`, `uploadedAt`, `deactivatedAt?` | **Reliable** — carries `revisionId`. |
| `Decision` (api.ts:683; contract:2770) | `id`, `stage`, `decision`, `explanation?`, `actor`, `decidedAt` | **NOT available** — no `revisionId`. |
| `AuditEvent` (api.ts:668; contract:2828) | `id`, `eventType`, `stage`, `decision`, `explanation?`, `actor`, `before?`, `after?`, `occurredAt` | **NOT available** — no `revisionId`. |

Internal domain objects **do** carry the association (`WorkflowDecision.revisionId`,
`lib/Domain/Workflow/WorkflowDecision.php:15`; `AuditEvent.revisionId`,
`lib/Domain/Audit/AuditEvent.php:15`), but `TransactionPayloadFormatter::decision()`
(`lib/Infrastructure/Http/TransactionPayloadFormatter.php:518`) does not emit it, and the public
`AuditEvent` shape omits it. The association is therefore **not reconstructable** from existing
authorized responses without a heuristic (e.g. timestamp matching), which would be fabrication and
is prohibited.

## 5. Contract status — approved, implementation pending (Option A, 2026-12-06)

FR-012-064 and SC-012-006 require each historical return reason and decision to be **associated
with the revision it belongs to**. Status:

1. The product owner **approved Option A** (2026-12-06, spec 012 Clarifications): an **optional**
   `revisionId: uuid` on the `Decision` schema and on the `AuditEvent` schema is authorized as an
   additive, backward-compatible property.
2. **Production contract implementation is pending.** The live responses do **not** yet deliver
   `revisionId`: public `Decision` lacks it (`api.ts:683-690`, `ocs-api.yaml:2770-2779`); public
   `AuditEvent` lacks it (`api.ts:668-678`, `ocs-api.yaml:2828-2862`); `TransactionPayloadFormatter::decision()`
   drops the internal `WorkflowDecision.revisionId` (`:518-531`).
3. The prototype therefore demonstrates **both** states: (1) revision association **available** when
   an explicit `revisionId` is delivered, and (2) revision association **unavailable** (honest state)
   when it is not.
4. Association is **never** inferred from chronological ordering or timestamps, and **never**
   fabricated.
5. The API contract is **not** modified by this batch and no new endpoint is added.

Until the additive `revisionId` is implemented and delivered, US4's decision-to-revision association
(FR-012-064, SC-012-006) is shown with the honest unavailable state where the identifier is absent.

## 6. Authorization and unavailable states

- Server-authoritative visibility is unchanged; restricted evidence/decision info renders
  `Unavailable`.
- No unsubmitted purchaser correction draft is rendered to a reviewer.
- Historical revisions and decisions are read-only.
- No permission is expanded.

## 7. Localization, responsive, accessibility

- Persian RTL (`fa`, Persian digits, Jalali dates) and English LTR (`en`, Gregorian dates).
- Desktop and 390px with no horizontal overflow (the compare table scrolls within its panel at
  narrow widths rather than the page).
- Keyboard-operable with visible `:focus-visible`; meaning carried by text and badges, not color
  alone.

## 8. Verification

Targeted Playwright checks in official Google Chrome (`channel: 'chrome'`), value-level assertions,
`lang`/`dir` asserted before screenshots, evidence under `artifacts/visual-review/ux012-04/round-1/`.
Owner visual approval remains **PENDING**; the §5 contract decision remains **OPEN**.

## 9. Boundary and preservation

No production source, API, schema, permission, workflow, or settlement change. No change to
UX-012-01/02. No new manager page or modal tab. No Git writes.
---

## §10 — Round 2: Design corrections (owner-authorized)

**Owner visual approval status:** Round 1 is **approved** for architecture; this round corrects the
prototype per the owner's review and the Option A contract status. **Design-only** — it does not
authorize application or contract implementation. Round 1 evidence
(`artifacts/visual-review/ux012-04/round-1/`) is preserved unchanged; this round creates a separate
`artifacts/visual-review/ux012-04/round-2/` evidence set. No new manager page, no new modal tab, no
editing of historical data.

### 10.1 Corrections applied

| ID | Correction | Before → After |
|----|-----------|----------------|
| A | Contract approval status | "OWNER DECISION REQUIRED / OPEN" removed. Now: optional `Decision.revisionId` and `AuditEvent.revisionId` are **approved** (Option A, 2026-12-06); production implementation **pending**; association without a delivered `revisionId` is **unavailable**. A demo control shows **both** available and unavailable association; association is never inferred from ordering/timestamps. |
| B | Historical decision presentation | Single hard-coded RETURN card → multiple correction cycles with multiple historical decisions (APPROVE / REJECT / RETURN), returning stage, reviewer identity + role, timestamp, return reason, and revision association when an explicit `revisionId` exists. Decisions and audit events are distinguishable (decision vs audit-event tags). Unavailable association shown honestly. |
| C | Evidence comparison | `replaced` was always empty. Now an **explicit** replacement relationship in the fixture (`r1 → r3`) plus added, removed, and unchanged evidence; two unrelated files are never treated as a replacement by inference. |
| D | Revision comparison | Unchanged — the approved adjacent-pair before/after model is preserved (US4 FR-012-061/062); no new selection interaction introduced. |
| E | Persian localization | `تفاضت مدرک‌ها` → `تغییرات مدارک`; remaining fa labels reviewed for consistency. |
| F | Architecture preserved | No new manager page, modal tab, or historical-data editing; no production/contract assumptions beyond the approved spec. |

### 10.2 Verification (Round 2)

Official Google Chrome (`channel: 'chrome'`), value-level assertions, `lang`/`dir` asserted before
each screenshot, no page-level horizontal overflow, 0 console/page errors. Screenshots under
`artifacts/visual-review/ux012-04/round-2/` (12 files). Owner visual approval remains **PENDING**;
production contract implementation of the approved `revisionId` fields remains future planned work.

---

## §11 — Round 3: Design corrections (owner-authorized)

**Owner visual approval status:** Round 2 direction **approved**; this round applies the owner's limited
corrections. **Design-only** — no application or contract implementation. Round 1–2 evidence is
preserved; this round creates `artifacts/visual-review/ux012-04/round-3/`. No new manager page, modal
tab, or historical-data editing.

### 11.1 Corrections applied

| ID | Correction | Before → After |
|----|-----------|----------------|
| C | Revision association fixtures (UUID model) | Integer `rev` used as the association. Now each revision fixture carries a valid UUID `id`; decision and audit-event fixtures carry an **optional `revisionId` UUID**; the displayed revision number is resolved by matching that UUID against the revision fixtures. Available scenario uses explicit UUID references; unavailable scenario omits the association; an unmatched/unknown UUID yields an honest unavailable state. No inference from order, timestamps, or array position (FR-012-064/065/066). |
| D | Date consistency | Persian/English pairs corrected to the same calendar date: `2026-09-20`=`۱۴۰۵/۰۶/۲۹`, `2026-09-21`=`۱۴۰۵/۰۶/۳۰`, `2026-09-22`=`۱۴۰۵/۰۶/۳۱`; contract-status note date `2026-12-06`=`۱۴۰۵/۰۹/۱۵`. Verified with `Intl.DateTimeFormat('fa-IR-u-ca-persian')`. |
| E | Persian localization | Untranslated expense type `Travel` → `سفر` (new `travel` i18n key); nearby labels reviewed, no other untranslated values found. |

### 11.2 Verification (Round 3)

Official Google Chrome (`channel: 'chrome'`), value-level assertions, `lang`/`dir` asserted before
each screenshot, no page-level horizontal overflow, 0 console/page errors. Evidence under
`artifacts/visual-review/ux012-04/round-3/`; production
implementation of the approved `revisionId` fields remains future planned work.

---

## §12 — Round 4: Final corrections and approval

**Owner visual approval status:** Round 3 direction **approved**; this round applies the owner's final
limited corrections. **Design-only** — no application or contract implementation. Round 1–3 evidence
is preserved; this round creates `artifacts/visual-review/ux012-04/round-4/`. No new manager page,
modal tab, or historical-data editing.

### 12.1 Approval record

- **Status:** UX-012-04 (US4 revision history and comparison, read-only) — **owner visual approval granted** on the Round 4 design (`04-revision-comparison.html`).
- **Approval date:** 2026-12-07.
- **Canonical record:** `specs/012-returned-transaction-management/plan.md` (Constitution VII per-design approval table).
- **Evidence:** `artifacts/visual-review/ux012-04/round-4/`.
- **Prototype approval is not production acceptance.** Production contract implementation of the approved `revisionId` fields remains future planned work; final production acceptance remains a separate owner gate.
