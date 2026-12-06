# UX-012-04 — Revision History and Comparison — Design Notes

**Feature:** 012-returned-transaction-management
**Design package:** UX-012-04 (US4 only)
**Work type:** Standalone read-only UX prototype (design activity, not implementation)
**Artifact:** `docs/UI/012-returned-transaction-management/04-revision-comparison.html`
**Owner visual approval status:** **PENDING**
**Owner decision gate:** **OPEN** — decision-to-revision association requires an additive contract field (see §5).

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

## 5. Contract gap requiring owner decision (OPEN)

FR-012-064 and SC-012-006 require each historical return reason and decision to be **clearly
associated with the revision it belongs to**. The verified contract cannot support this:

1. No association is fabricated in the design; the prototype shows `revision association
   unavailable` for decisions.
2. The API contract is **not** modified by this batch.
3. No new endpoint is added.
4. Missing field, with source evidence: public `Decision` lacks `revisionId`
   (`api.ts:683-690`, `ocs-api.yaml:2770-2779`); public `AuditEvent` lacks `revisionId`
   (`api.ts:668-678`, `ocs-api.yaml:2828-2862`); `TransactionPayloadFormatter::decision()` drops the
   internal `WorkflowDecision.revisionId` (`:518-531`).
5. Smallest backward-compatible additive option (proposal only): add an **optional**
   `revisionId: uuid` to the `Decision` schema and to the `AuditEvent` schema. Optional = additive
   and backward-compatible; existing consumers are unaffected.
6. **Stop and request owner approval** before technical planning assumes this additional field. The
   B01 approval covers only `correctedAwaitingDecisionCount` and is **not** blanket authorization for
   this field.

Until the owner approves the additive `revisionId`, US4's decision-to-revision association
(FR-012-064, SC-012-006) is only partially satisfiable and MUST be planned with the honest
unavailable state, not with a fabricated association.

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