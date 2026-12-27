# Approved Design Baseline V2 — Unified Transaction Details Modal

**Feature**: 012 — Returned Transaction Management  
**Batch**: 1 (documentation and design registration only)
**Status**: Approved Design Baseline V2 — product owner-approved visual and interaction reference; implementation not authorized by this batch
**Source**: Mission Section 4 (Register the Visual Reference)

---

## 1. Product Owner Design Approval

The unified transaction details modal described in this document is the **product owner-approved design baseline V2** for Feature 012. It replaces the previous separation of transaction information, evidence, workflow history, and revision comparison with a consistent two-tab modal across all authorized entry points.

**Approval:** Product owner explicitly approved the new interactive visual reference (`visual-reference/012-transaction-details-reference.html` and supporting screenshots) as the replacement for the previous transaction details modal design.

**Approval date:** 2026-12-27

**Supersession:** This baseline V2 supersedes the previous visual design, including all textual layout diagrams in Section 6 and any prior interactive prototype. The previous interactive prototype is unavailable and is not reinstated. The reference files are preserved without modification under `visual-reference/`.

This approval is **design acceptance only**. It does not constitute implementation acceptance, visual acceptance, or authorization to modify application source, database schemas, API contracts, or canonical Spec Kit artifacts. Final production acceptance of each implemented surface remains a separate owner gate.

The reference package contains the following preserved artifacts:

| Artifact | Path | Role |
|----------|------|------|
| Interactive HTML reference | `visual-reference/012-transaction-details-reference.html` | Primary visual and interaction reference |
| Information screenshot | `visual-reference/012-reference-information.png` | Supporting visual acceptance reference (desktop information tab) |
| History screenshot | `visual-reference/012-reference-history.png` | Supporting visual acceptance reference (desktop history tab) |
| History changes screenshot | `visual-reference/012-reference-history-changes.png` | Supporting visual acceptance reference (desktop revision change summary) |
| Mobile info FA screenshot | `visual-reference/012-reference-mobile-info-fa.png` | Supporting visual acceptance reference (390px mobile, Persian RTL, information tab) |
| Mobile FA screenshot | `visual-reference/012-reference-mobile-fa.png` | Supporting visual acceptance reference (390px mobile, Persian RTL) |

The prototype contains illustrative data and simulated interactions. It is not production source code, an API contract, or evidence of authorization correctness.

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

## 6. Textual Layout Diagrams (SUPERSEDED)

**This section is superseded by Approved Design Baseline V2.** The textual layout diagrams below were part of the previous visual design and are retained only as historical execution evidence. They **must not** be used as a competing visual reference. The authoritative visual reference is the interactive HTML file and supporting screenshots under `visual-reference/`.

The previous textual diagrams described a generic header layout and per-tab field lists without pixel targets, responsive breakpoints, or theme tokens. They do not capture the approved V2 layout, including:

- Maximum desktop modal width 1040px
- Target desktop modal height 790px, constrained by available viewport space
- Stable modal dimensions when switching tabs
- Fixed header and tab navigation
- Independently scrollable content
- Compact header with prominent transaction title and amount
- Three-column information grid on desktop
- Two-column information grid at 390px mobile width, with full-width fields where required for readability
- No overlapping labels, clipped values, or horizontal scrolling
- Reverse-chronological historical revision timeline
- Historical evidence tables and revision change summaries
- English and Persian localization, LTR and RTL layouts, light and dark themes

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
| Layout structure | Approved (V2 baseline) | Not yet reviewed |
| Visual appearance | Approved (Visual Design Baseline V2; interactive HTML reference and screenshots under `visual-reference/`) | Pending owner visual acceptance against `visual-reference/` |
| Two-tab design | Approved (V2 baseline) | Pending implementation |
| Data semantics | Approved | Pending backend/API verification |
| Localization/RTL | Approved as requirement | Pending implementation verification |
| Accessibility | Approved as requirement | Pending implementation verification |

A green test or passing implementation is **not** approval. Final acceptance requires explicit product owner review.
