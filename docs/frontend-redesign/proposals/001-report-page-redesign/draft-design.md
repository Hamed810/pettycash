# Approved Design — Report Page Redesign

**Feature**: 001 — PettyCash V1 Core  
**Surface**: Reports page (`/reports`, `ReportView.vue` and child components)  
**Status**: Approved Design Baseline V2 — product owner-approved visual and interaction reference (2026-12-27); implementation authorized per Phase 79 task ledger  
**Source**: Figma design file https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq  
**Visual reference**: desktop and mobile frames registered under `visual-reference/`  
**Approval date**: 2026-12-27  

---

## 1. Design Registration

This draft registers the owner-reviewed report page design into the repository as a proposal. The design transfers the Figma desktop and mobile frames for the reports page into the live repo's frontend-redesign proposal structure.

The design preserves all current report-page behavior:

- The seven report types from FR-065 (`sheets`, `transactions`, `cost-centers`, `accounts`, `process`, `evidence`, `audit`) — no eighth type added.
- The FR-064 filter vocabulary (`period`, `from`, `to`, `statuses`, `currencyCodes`, `costCenterIds`, `expenseTypeIds`, `actorUids`, `eventTypes`, `createdBy`, `stages`, `amountMinMinor`, `amountMaxMinor`) — no new facet, no free-text search.
- The FR-066 export formats (`csv`, `xlsx`, `pdf`, `zip` per subject) — no format added or removed.
- The FR-068 period behavior (Jalali in-progress periods, mutual exclusion with explicit date range, resolved range/time-zone disclosure) — unchanged.
- Role-scoped access and authorization — unchanged, server-side remains authoritative.
- The reporting store, API services, OCS endpoints, and contract — unchanged.

The design introduces only visual and layout changes to the existing report page surfaces:

- `src/views/reports/ReportView.vue` — page shell, subject selector, filter bar, export controls, table, empty/loading/error states, pagination.
- `src/components/reports/ReportFilterBar.vue` — filter field grid, period picker, apply/reset actions.
- `src/components/reports/ReportTable.vue` — desktop table layout and mobile card layout, summary totals, period disclosure placement.
- `src/components/reports/ExportControls.vue` — format selector, export action, error/field-error display, disclosure.
- `src/components/reports/PeriodDisclosure.vue` — resolved period range and zone display.

No backend code, API, database schema, migration, authorization rule, financial rule, report data scope, or export behavior is changed by this design.

---

## 2. Approval Scope

**In scope (this batch):**
- Visual and responsive layout of the reports page on desktop and 390px mobile viewports.
- Persian RTL and English LTR rendering per FR-071.
- WCAG AA contrast, text ≥12pt Persian font, no horizontal scroll at 390px per FR-071.
- Keyboard operability and visible focus for primary journeys per FR-071 (clarified 2026-10-07).
- Registration of the Figma file and desktop/mobile frames as the visual reference.

**Out of scope (this batch):**
- Backend code, API, database schema, migration, authorization rule, financial rule, report data scope, or export behavior.
- Addition of an eighth report type or any filter outside FR-064.
- Free-text search.
- Updates to canonical Spec Kit requirements (`spec.md`) — no FR wording change is required; the design is within existing FR-064–FR-071.

---

## 3. Layout and Responsive Behavior

**Desktop:** Subject selector as a horizontal row of tertiary buttons; filter bar as a responsive grid above the table; export controls above the period disclosure; report table with fixed-layout columns wrapping via `overflow-wrap: anywhere`; pagination below the table.

**Mobile (390px):** Same subject selector, filter bar stacked vertically, export controls stacked, report rows rendered as one card per row (the existing card layout is preserved and extended to match the Figma mobile frames), pagination below. No horizontal scroll at 390px viewport.

**Direction:** Persian RTL via `dir` attribute and Nextcloud theme tokens with CSS logical properties; English LTR as the fallback. Text direction derives from the active language at the application shell; no hardcoded direction.

---

## 4. Visual Reference

The Figma design file is the authoritative visual reference:

| Artifact | Location | Role |
|----------|----------|------|
| Figma design file | https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq | Primary visual and interaction reference |
| Desktop frame reference | `visual-reference/figma-reference.md` | Documents desktop frames and their mapping to components |
| Mobile frame reference | `visual-reference/figma-reference.md` | Documents 390px mobile frames and their mapping to components |

Sample values in the design are illustrative, not financial records. The prototype contains illustrative data and simulated interactions; it is not production source code, an API contract, or evidence of authorization correctness.

---

## 5. Requirement Wording Assessment

**No requirement wording change is required.** The design is a visual-only redesign within the existing contract and requirements:

| Requirement | Design position | Wording change needed? |
|-------------|----------------|------------------------|
| FR-064 filter vocabulary | Preserved exactly; no new facet, no free-text search | No |
| FR-065 seven report types | Preserved exactly; no eighth type | No |
| FR-066 export formats | Preserved exactly per subject | No |
| FR-068 period behavior | Preserved exactly; mutual exclusion, disclosure | No |
| FR-071 Persian RTL, 390px, contrast, font | Preserved as design target | No |
| FR-070 out-of-scope items | Not introduced | No |

Any conflict between the Figma design and the current spec would be recorded in Section 7 below. None identified at draft registration.

---

## 6. Component Mapping

| Figma surface | Repository component | Change type |
|---------------|---------------------|-------------|
| Reports page shell | `src/views/reports/ReportView.vue` | Visual layout |
| Subject selector | `src/views/reports/ReportView.vue` | Visual layout |
| Filter bar | `src/components/reports/ReportFilterBar.vue` | Visual layout |
| Period picker | `src/components/reports/ReportFilterBar.vue` | Visual layout |
| Report table (desktop) | `src/components/reports/ReportTable.vue` | Visual layout |
| Report cards (mobile) | `src/components/reports/ReportTable.vue` | Visual layout |
| Summary totals | `src/components/reports/ReportTable.vue` | Visual layout |
| Period disclosure | `src/components/reports/PeriodDisclosure.vue` (also in `ExportControls.vue`) | Visual layout |
| Export format selector | `src/components/reports/ExportControls.vue` | Visual layout |
| Export error/field errors | `src/components/reports/ExportControls.vue` | Visual layout |
| Reports store | `src/stores/reports.ts` | No change expected |
| Reporting types | `src/types/reporting.ts` | No change expected |

---

## 7. Conflicts with Current Spec

**None identified at draft registration.** The design preserves the seven report types, the supported filter vocabulary, the export formats, the period behavior, role-scoped access, and all API/access-scope/filter/period/export behavior. If owner review of the Figma frames identifies a conflict with FR-064 through FR-071 or `contracts/ocs-api.yaml`, it must be recorded here and resolved through a specification amendment before implementation.

---

## 8. Design Approval vs. Implementation Acceptance

| Aspect | Owner visual approval | Implementation acceptance |
|--------|----------------------|--------------------------|
| Layout structure | Approved (2026-12-27) | Pending implementation |
| Visual appearance | Approved (Figma reference, 2026-12-27) | Pending implementation verification |
| Data semantics | Unchanged | N/A — no API or contract change |
| Localization/RTL | Approved as requirement | Pending implementation verification |
| Accessibility | Approved as requirement (FR-071 floor) | Pending implementation verification |

Owner visual approval was granted on 2026-12-27 against the Figma reference at
https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq. Implementation acceptance
remains a separate gate and requires the implemented surface to be reviewed
against `visual-reference/`.

A green test or passing implementation is **not** approval. Final acceptance
requires explicit product owner review of the visual reference against the
implemented surface.

---

## 9. Related Artifacts

- Spec: `specs/001-pettycash-v1-core/spec.md` (FR-064, FR-065, FR-066, FR-068, FR-071)
- Contract: `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` (`/reports/{reportType}`, `/exports`)
- Task ledger: `specs/001-pettycash-v1-core/tasks.md` (Phase 9 US7 reporting tasks T102–T141 complete; redesign tasks appended as Phase 79)
- Existing bug record: `.specify/bugs/reports-page-load-error/` (Sheets report residual defect and account data-integrity issue remain open; this visual work does not resolve them)
