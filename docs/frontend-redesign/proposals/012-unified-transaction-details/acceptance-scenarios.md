# Acceptance Scenarios — Unified Transaction Details Modal

**Feature**: 012 — Returned Transaction Management  
**Batch**: 1 (documentation and technical gap assessment only)  
**Status**: Scenarios documented against the approved design baseline; execution not authorized by this batch

---

## Scenario 1 — Transaction approved without correction

**Given** a transaction submitted at Cost Center, approved at Cost Center, approved at Senior, approved at Finance  
**When** an authorized purchaser or reviewer opens the transaction details modal  
**Then** Tab 1 shows the active revision's transaction information (purchaser, cost center, expense type, expense date, description, submission datetimes) and the effective decisions (Cost Center Approve, Senior Approve, Finance Approve) with decision-maker identity, role, timestamp, and comment  
**And** Tab 2 shows no previous revisions (only one revision exists)  
**And** No return events are shown (return count is 0)

---

## Scenario 2 — Return by Cost Center Manager followed by evidence additions

**Given** a transaction submitted, returned by Cost Center Manager with a return reason, correction draft created, evidence added during correction, resubmitted  
**When** an authorized purchaser opens the transaction details modal  
**Then** Tab 1 shows the active revision (revision 2) information and effective decisions  
**And** Tab 2 shows Revision 1 with its transaction values, the Cost Center Manager's RETURN decision with return reason, actor identity, role, timestamp, and the evidence that belonged to Revision 1  
**And** The change summary between Revision 1 and Revision 2 identifies added evidence and any changed fields  
**And** Evidence belonging to Revision 1 is marked with its revision membership; evidence active/inactive status is shown independently

---

## Scenario 3 — Return by Finance Manager after previous managerial approvals

**Given** a transaction approved at Cost Center, approved at Senior, returned by Finance Manager with return reason  
**When** an authorized reviewer opens the transaction details modal  
**Then** Tab 1 shows the active revision information and effective decisions (Cost Center Approve, Senior Approve; no effective Finance decision because the transaction was returned)  
**And** Tab 2 shows the revision with Cost Center and Senior decisions as history, and the Finance RETURN decision associated with that revision  
**And** The Finance RETURN decision is presented as history and never as the effective current decision  
**And** Cross-stage return detail (returning stage, returning reviewer identity, return reason, return timestamp) is shown to the extent authorized, independently of which role returned the transaction

---

## Scenario 4 — Amount correction and evidence deactivation

**Given** a transaction with Revision 1 (amount $50.00, evidence file A active), corrected to Revision 2 (amount $75.00, evidence file A deactivated)  
**When** an authorized reviewer opens Tab 2  
**Then** Revision 2 shows amount $75.00 and evidence file A as deactivated (with deactivation actor and timestamp)  
**And** The change summary from Revision 1 to Revision 2 shows: Amount changed from $50.00 to $75.00; Evidence A deactivated  
**And** Revision 1 continues to show amount $50.00 and evidence file A as it existed at Revision 1 submission (later deactivation does not alter Revision 1's historical representation)

---

## Scenario 5 — Evidence replacement with historical file preservation

**Given** a transaction with Revision 1 (evidence file A uploaded), corrected to Revision 2 (evidence file A deactivated, evidence file B uploaded)  
**When** an authorized reviewer opens Tab 2 and views Revision 2  
**Then** Evidence file B is shown as added to Revision 2 (active)  
**And** Evidence file A is shown as belonging to Revision 1 (its original revision membership)  
**And** Evidence file A is shown as deactivated (with deactivation actor and timestamp)  
**And** The change summary shows added evidence (file B) and deactivated evidence (file A)  
**And** Replacement is only claimed as "replaced" when replacement association is supported by authoritative data (not inferred from filenames or simultaneous addition/deactivation)  
**And** Both files remain physically stored (deactivation does not delete); authorized historical preview and download are available for both

---

## Scenario 6 — Manager reassignment between revisions

**Given** Manager M1 approves Revision 1 at Cost Center; M1 is later reassigned to a different cost center; Revision 2 is created and approved at Cost Center by Manager M2  
**When** an authorized reviewer opens Tab 2 and views Revision 1  
**Then** Revision 1's Cost Center decision still shows Manager M1's identity, role, and timestamp as they were at decision time  
**And** The decision is not updated to reflect M1's reassignment or M2's current assignment  
**And** Revision 2's Cost Center decision shows Manager M2's identity, role, and timestamp

---

## Scenario 7 — Decision-maker name or role change after a decision

**Given** Reviewer R1 makes a decision with display name "Alice" and role "Cost Center Manager"; R1's display name is later changed to "Alicia Smith" and role changed to "Senior Manager"  
**When** an authorized reviewer views the historical decision made by R1  
**Then** The decision continues to show "Alice" and "Cost Center Manager" as they were at decision time  
**And** The decision is not updated to reflect the current directory state  
**And** This demonstrates that decision-maker identity is a persisted snapshot, not a live user directory lookup

---

## Scenario 8 — Multiple correction cycles

**Given** a transaction through three or more correction cycles (Revision 1 submitted, returned; Revision 2 submitted, returned; Revision 3 submitted, approved)  
**When** an authorized reviewer opens Tab 2  
**Then** All three revisions are shown in reverse chronological order (Revision 3, Revision 2, Revision 1)  
**And** Each revision shows its own transaction field values, evidence, decisions, return reasons, and timestamps  
**And** Each change summary identifies the changes between adjacent revisions  
**And** No assumption of a maximum of two or three revisions is made  
**And** Historical decisions on superseded revisions remain visible but do not contribute to active revision approval eligibility

---

## Scenario 9 — Final approval with complete historical visibility

**Given** a transaction through multiple correction cycles, finally approved at Finance  
**When** an authorized purchaser or reviewer opens the transaction details modal after final approval  
**Then** Tab 1 shows the active revision (final) information and effective decisions  
**And** Tab 2 shows all previous revisions with their complete records (fields, evidence, decisions, return reasons, timestamps, change summaries)  
**And** Historical decisions remain visible after final approval  
**And** Historical decisions never contribute to active revision approval eligibility  
**And** All information is read-only; no mutation is possible

---

## Scenario 10 — Missing historical metadata

**Given** a historical transaction for which some metadata was never persisted (e.g., decision cost center was not stored at decision time)  
**When** an authorized reviewer opens Tab 2 and views that historical revision's decisions  
**Then** The missing field is shown as honestly unavailable (not fabricated)  
**And** No value is inferred from other fields  
**And** The authorization boundary is preserved; no permission is expanded to compensate for missing data

---

## Scenario 11 — Unauthorized historical evidence access

**Given** a transaction with historical evidence that the current caller is not authorized to access  
**When** an unauthorized reviewer opens Tab 2  
**Then** The unauthorized evidence is not exposed  
**And** An honest unavailable state is shown for restricted fields  
**And** No unauthorized purchaser correction draft is exposed  
**And** Existing server-side authorization remains the sole authority

---

## Scenario 12 — Equivalent authorized presentation across all roles

**Given** the same transaction opened by a purchaser, Cost Center Manager, Senior Manager, and Finance Manager  
**When** each opens the transaction details modal  
**Then** The modal structure (header + two tabs) is identical across roles  
**And** Each role sees the same tab layout and data semantics  
**And** Each role sees only the data it is authorized to access (server-side authorization governs visibility)  
**And** No role sees unauthorized historical revisions, evidence, draft corrections, or managerial information  
**And** Existing authorized transaction actions are preserved without new workflow behavior

---

## Notes

- All scenarios are documented against **Approved Design Baseline V2** (`approved-design.md`; interactive reference and screenshots under `visual-reference/`), as refined by the four approved technical decisions (D1–D4).
- Scenario execution is not authorized by Batch 1; these scenarios are the acceptance criteria reference for Batch 2.
- **D1:** Decision-maker cost center is not shown (not persisted); historical transaction cost center shown from corresponding historical revision. Scenarios 6–7 confirm decision-maker identity/role/timestamp are preserved as immutable snapshots.
- **D2:** Evidence replacement is never claimed without authoritative association. Scenario 5 shows added/deactivated only.
- **D3:** Submission timestamps come from an authoritative persisted event; missing historical timestamps show unavailable state. Scenario 10 confirms honest unavailable for missing metadata.
- **D4:** Evidence membership reconstructable per revision; evidence carried forward remains associated. Scenario 2 shows evidence belonging to revision membership.
- Historical identity and evidence limitations (missing decision cost center, missing timestamps) are explicitly identified where applicable
