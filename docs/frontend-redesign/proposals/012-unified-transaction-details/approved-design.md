# Approved Design Baseline — Unified Transaction Details Modal

**Feature**: 012 — Returned Transaction Management  
**Batch**: 1 (documentation and technical gap assessment only)  
**Status**: Design baseline approved by product owner; implementation not authorized by this batch  
**Source**: Mission Section 4 (Approved Design Baseline)

---

## 1. Product Owner Design Approval

The unified transaction details modal described in this document is the **product owner-approved design baseline** for Feature 012. It replaces the previous separation of transaction information, evidence, workflow history, and revision comparison with a consistent two-tab modal across all authorized entry points.

This approval is **design acceptance only**. It does not constitute implementation acceptance, visual acceptance, or authorization to modify application source, database schemas, API contracts, or canonical Spec Kit artifacts. Final production acceptance of each implemented surface remains a separate owner gate.

No approval date is recorded here because the actual approval date is unavailable from the live checkout. The design baseline is preserved as stated in the mission regardless of date.

---

## 2. Approval Scope

**In scope:**
- A single shared transaction details modal with two tabs (Tab 1: Transaction Information; Tab 2: Previous Versions)
- Consistent header across all authorized roles (purchaser, Cost Center Manager, Senior Manager, Finance Manager)
- Shared data model and presentation semantics across purchaser expense sheets, Cost Center Manager review, Senior Manager review, and Finance Manager review
- Historical identity preservation for decision-maker snapshots
- Historical evidence handling with deactivation (not physical deletion)
- Responsive layout (desktop and 390px mobile), English and Persian localization, LTR and RTL

**Out of scope (this batch):**
- Implementation of frontend components
- Modification of application source code
- Modification of database schemas or migrations
- Modification of API contracts
- Modification of financial calculations or workflow transitions
- Modification of authorization rules
- Updates to canonical Spec Kit requirements or task ledger

---

## 3. Two-Tab Layout

The modal replaces the previous separation of transaction information, evidence, workflow history, and revision comparison with exactly two tabs.

### Tab 1 — Transaction Information

Displays the complete authorized information of the **active revision**, including:

- Purchaser
- Cost center
- Expense type
- Expense date
- Description
- Original submission date and time
- Active revision submission date and time

Displays **effective managerial decisions** for the active revision. Each displayed decision must include:

- Decision-maker display name at decision time
- Stable decision-maker identifier
- Organizational role at decision time
- Decision outcome
- Decision date and time
- Decision comment, where present
- Associated revision

**Decision-maker cost center (D1):** The decision-maker's cost center at decision time is **not independently persisted** and is not introduced as a new schema or API field. The historical transaction cost center is displayed using the corresponding historical transaction revision. The transaction cost center is **not** presented as proof of the decision-maker's historical organizational assignment. Historical manager assignments are not derived from current organizational configuration.

**Constraints:**
- Historical decision-maker information must remain unchanged after manager reassignment, role changes, display name changes, cost center reassignment, and account deletion or deactivation
- Do not duplicate the active evidence list in this tab (active evidence remains accessible through the existing transaction table evidence functionality)
- Do not derive effective decisions from historical decisions in the client

### Tab 2 — Previous Versions

Displays all authorized **previous revisions** in reverse chronological order using a vertical timeline.

Each historical revision must provide a complete, independently understandable record containing:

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

**Change summary:** Must identify previous and subsequent values for modified fields, including amount changes.

**Correction cycles:** Support any number of correction cycles. Do not assume a maximum of two or three revisions.

**Historical decisions:** Must remain visible after final approval but must never contribute to active revision approval eligibility.

---

## 4. Shared Modal Header

Displays, consistently across all authorized roles:

- Transaction identifier
- Transaction title
- Associated expense sheet
- Current transaction status
- Current amount and currency
- Active revision number
- Number of completed return events

**Submission timestamps (D3):** Original submission date/time and active revision submission date/time are sourced from an authoritative persisted submission event or another verified authoritative timestamp — not from `createdAt`, `activatedAt`, or generic update timestamps without confirming their semantics. Revision creation time can precede actual submission. Historical records without a recoverable authoritative submission timestamp display a localized unavailable state.

---

## 5. Historical Evidence Handling

Preserves the existing evidence deletion policy.

**After initial submission, evidence deactivation must not physically delete the historical file.**

For historical evidence, distinguish:

- Whether the evidence belonged to the submitted historical revision
- Whether the evidence is currently active or inactive

**Evidence membership reconstruction (D4):** `Evidence.originRevisionId` alone is not sufficient proof of historical membership. Evidence carried forward from earlier revisions remains associated with later submitted revisions where it was available. Subsequent evidence deactivation does not alter the historical representation of earlier submitted revisions.

Where applicable, display:

- Evidence filename
- Revision membership
- Addition information
- Deactivation information
- Deactivation actor
- Deactivation timestamp
- Authorized historical preview and download

**Subsequent revision change summary must distinguish:**
- Added evidence
- Deactivated evidence
- Unchanged evidence
- Replaced evidence, only when replacement association is supported by authoritative data

**Evidence replacement (D2):** No database field, migration, API field, or new workflow is introduced to associate a deactivated evidence item with a newly uploaded evidence item. Replacement relationships must not be inferred from filenames, identifiers, upload order, or simultaneous addition and deactivation. No replacement field exists in the current data model, so "replaced" is not claimed for existing data.

A later deactivation must not alter the historical representation of evidence available to a reviewer when the original decision was made.

---

## 6. Textual Layout Diagrams

### Shared Modal Header (both tabs)

```
┌─────────────────────────────────────────────────────────────┐
│ [Icon]  TXN-####   ·   Status chip   ·   [Close button]     │
│ Transaction title                                           │
│ Sheet: <sheet title>   |   Rev: <N>   |   Returns: <N>      │
│ Amount: <money> <currency>                                  │
└─────────────────────────────────────────────────────────────┘
```

### Tab 1 — Transaction Information

```
┌─────────────────────────────────────────────────────────────┐
│ [Tab 1: Transaction Information]   [Tab 2: Previous Versions]│
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  Purchaser:        <name> (<role>)                          │
│  Cost center:      <name>                                   │
│  Expense type:     <name>                                   │
│  Expense date:     <date>                                   │
│  Description:      <text>                                   │
│  Submitted:        <datetime>                               │
│  Rev <N> submitted: <datetime>                              │
│                                                             │
│  ── Effective Decisions (active revision) ──────────────────│
│                                                             │
│  Stage: Cost Center   Outcome: Approve                      │
│  Actor: <name> (<role>)                                     │
│  Decided: <datetime>      Comment: "<text>"                 │
│  Revision: <N>                                       │
│                                                             │
│  Stage: Senior         Outcome: Approve                     │
│  Actor: <name> (<role>)                                     │
│  Decided: <datetime>      Comment: "<text>"                 │
│  Revision: <N>                                       │
│                                                             │
│  [No active evidence list rendered here — see table]       │
│                                                             │
│  Decision-maker cost center is not shown per D1 (not persisted); historical transaction cost center shown from corresponding historical revision. │
│                                                             │
└─────────────────────────────────────────────────────────────┘
```

### Tab 2 — Previous Versions

```
┌─────────────────────────────────────────────────────────────┐
│ [Tab 1: Transaction Information]   [Tab 2: Previous Versions]│
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  Previous Versions (reverse chronological)                  │
│                                                             │
│  ┌─ Revision 2 — Approved  ─────────────────────────────┐  │
│  │ Amount: $50.00 USD → $75.00 USD (changed)            │  │
│  │ Expense date: <date>                                 │  │
│  │ Purchaser: <name>   Cost center: <name>              │  │
│  │ Expense type: <name>   Expense date: <date>          │  │
│  │ Description: <text>                                  │  │
│  │ Revision created: <datetime>                         │  │
│  │ Submitted/resubmitted: <datetime>                    │  │
│  │                                                      │  │
│  │ Evidence:                                            │  │
│  │   • receipt.pdf  (added, active)                     │  │
│  │   • invoice.pdf  (deactivated by <actor>, <date>)    │  │
│  │                                                      │  │
│  │ Decisions:                                           │  │
│  │   • Cost Center: Approve — <actor> (<role>)          │  │
│  │     Decided: <datetime>   Comment: "<text>"          │  │
│  │   • Senior: Reject — <actor> (<role>)                │  │
│  │     Decided: <datetime>   Comment: "<text>"          │  │
│  │     Return reason: "<text>"                          │  │
│  │                                                      │  │
│  │ Changes from Revision 1:                             │  │
│  │   • Amount: $50.00 → $75.00                          │  │
│  │   • Evidence: + receipt.pdf, − invoice.pdf           │  │
│  │                                                      │  │
│  │ Decision-maker cost center not shown per D1 (not persisted); historical revision cost center shown from corresponding revision. │  │
│  └─────────────────────────────────────────────────────┘  │
│                                                             │
│  ┌─ Revision 1 — Submitted ────────────────────────────┐  │
│  │   (older revision, same structure as above)         │  │
│  └─────────────────────────────────────────────────────┘  │
│                                                             │
└─────────────────────────────────────────────────────────────┘
```

---

## 7. Responsive and Localization Expectations

- **Languages:** English (LTR) and Persian (RTL)
- **Responsive:** Desktop and 390px mobile widths, no horizontal scroll at 390px
- **Themes:** Light and dark
- **Accessibility:** Keyboard-operable with visible focus; meaning conveyed through text and indicators, not color alone
- **CSS:** Use Nextcloud theme tokens and CSS logical properties for RTL/LTR compatibility
- **Approved UI library:** `@nextcloud/vue` 9.x. Vuetify is not approved and must not be introduced.

---

## 8. Authorization and Presentation

- The modal structure and data semantics must be consistent across roles
- Existing server-side authorization remains authoritative
- Do not expose unauthorized historical revisions, evidence, draft corrections, or managerial information
- Preserve existing authorized transaction actions without introducing new workflow behavior

---

## 9. Approved Technical Decisions (D1–D4)

The following product owner-approved technical decisions refine the design baseline:

**D1 — No decision cost center schema expansion:** No database migration or new API field is introduced solely to persist the decision-maker's cost center. The existing immutable decision actor snapshot (actor identifier, display name, role, decision outcome, decision timestamp, decision explanation, associated revision) is preserved and displayed. The historical transaction cost center is displayed using the corresponding historical transaction revision. The transaction cost center is not presented as proof of the decision-maker's historical organizational assignment. Historical manager assignments are not derived from current organizational configuration.

**D2 — No evidence replacement association expansion:** No database field, migration, API field, or new workflow is introduced to associate a deactivated evidence item with a newly uploaded evidence item. Evidence changes are represented independently as added, deactivated, or unchanged. Replacement relationships are not inferred from filenames, identifiers, upload order, or simultaneous addition and deactivation.

**D3 — Authoritative submission timestamps:** Actual initial submission and resubmission timestamps are mandatory transaction detail requirements. Revision creation time, revision activation time, actual submission time, return decision time, evidence activity time, and managerial decision time are distinguished. `createdAt`, `activatedAt`, or generic update timestamps are not assumed to represent submission without confirming their semantics. Historical records without a recoverable authoritative submission timestamp display a localized unavailable state. New submissions guarantee accurate timestamp recording and retrieval.

**D4 — Verified historical evidence membership:** The exact evidence membership of every submitted revision must be reconstructable. `Evidence.originRevisionId` alone is not sufficient proof of historical membership. Evidence carried forward from earlier revisions remains associated with later submitted revisions where it was available. Subsequent evidence deactivation does not alter the historical representation of earlier submitted revisions.

---

## 10. Design Approval vs. Implementation Acceptance

| Aspect | Design Approval (this document) | Implementation Acceptance (separate gate) |
|--------|----------------------------------|--------------------------------------------|
| Layout structure | Approved | Not yet reviewed |
| Visual appearance | Not approved (no pixel targets) | Pending owner visual approval |
| Two-tab design | Approved | Pending implementation |
| Data semantics | Approved | Pending backend/API verification |
| Localization/RTL | Approved as requirement | Pending implementation verification |
| Accessibility | Approved as requirement | Pending implementation verification |

A green test or passing implementation is **not** approval. Final acceptance requires explicit product owner review.
