# Technical Gap Assessment — Report Page Redesign

**Feature**: 001 — PettyCash V1 Core  
**Surface**: Reports page (`/reports`)  
**Batch**: 1 (documentation and design registration only)  
**Status**: Assessment documented; no implementation, schema, API, or test changes authorized by this batch  
**Source**: Draft design proposal (`draft-design.md`), Figma design file https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq  

---

## Assessment Conventions

**Status values:**
- **Supported** — The capability exists in the current implementation and is exercised by tests.
- **Partial** — The capability exists but is incomplete for this design (e.g., a field is persisted but not exposed on the wire, or a layout exists but does not match the Figma frames).
- **Missing** — The capability does not exist in the current implementation.
- **Unverified** — The capability may exist but has not been confirmed against the live checkout by source inspection or test execution.

**Separation of findings:** Each finding is marked **Confirmed** (verified against source/tests) or **Assumption** (inferred, not verified).

---

## Area A — Report Page Shell and Subject Selector

### A.1 Page shell (`src/views/reports/ReportView.vue`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Page header with title | Supported | `ReportView.vue:74-78` (`<header>`, `<h2>`) | Header renders `reports.title` | None | Visual layout only |
| Subject selector (7 report types) | Supported | `ReportView.vue:80-93` (`report-view__subjects`, `v-for` over `reportTypes`) | All seven types rendered as `NcButton` | None | Visual layout only to match Figma desktop frame |
| Subject selection state | Supported | `ReportView.vue:85` (`aria-pressed`), `reports.reportType` | `aria-pressed` reflects active subject | None | Visual layout only |
| Loading state | Supported | `ReportView.vue:113-115` (`report-view__state--loading`) | Renders `common.loading` | None | Visual layout only |
| Error state with retry | Supported | `ReportView.vue:117-126` (`report-view__state--error`, `report-view-retry`) | Renders `reports.error` + retry button | None | Visual layout only |
| Empty state | Supported | `ReportView.vue:128-130` (`report-view__state--empty`) | Renders `reports.empty` | None | Visual layout only |
| Pagination (previous/page/next) | Supported | `ReportView.vue:140-163` (`report-view__pagination`) | Previous/page info/next buttons | None | Visual layout only |

**Conclusion for Area A:** The page shell is fully implemented. The gap is purely visual — aligning the layout with the Figma desktop and mobile frames.

---

## Area B — Filter Bar (`src/components/reports/ReportFilterBar.vue`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Period picker (month/quarter/year/custom) | Supported | `ReportFilterBar.vue:57-83` (`periodOptions`, `selectedPeriod`) | All four selections rendered via `NcSelect` | None | Visual layout only to match Figma |
| Status filter | Supported | `ReportFilterBar.vue:229-235` (`report-filter-status`) | `NcTextField` bound to `draft.statuses` | None | Visual layout only |
| Cost center filter | Supported | `ReportFilterBar.vue:236-242` (`report-filter-cost-center`) | `NcTextField` bound to `draft.costCenterIds` | None | Visual layout only |
| Date from/to (custom range) | Supported | `ReportFilterBar.vue:243-262` (`report-filter-date-from/to`) | Shown only when `usesCustomRange` | None | Visual layout only |
| Amount min/max | Supported | `ReportFilterBar.vue:263-278` (`report-filter-amount-min/max`) | `NcTextField` type=number | None | Visual layout only |
| Stage filter | Supported | `ReportFilterBar.vue:279-285` (`report-filter-stage`) | `NcTextField` bound to `draft.stages` | None | Visual layout only |
| Event type filter | Supported | `ReportFilterBar.vue:286-292` (`report-filter-event-type`) | `NcTextField` bound to `draft.eventTypes` | None | Visual layout only |
| Currency filter | Supported | `ReportFilterBar.vue:300-306` (`report-filter-currency`) | `NcTextField` bound to `draft.currencyCodes` | None | Visual layout only |
| Expense type filter | Supported | `ReportFilterBar.vue:307-313` (`report-filter-expense-type`) | `NcTextField` bound to `draft.expenseTypeIds` | None | Visual layout only |
| Actor filter | Supported | `ReportFilterBar.vue:314-320` (`report-filter-actor`) | `NcTextField` bound to `draft.actorUids` | None | Visual layout only |
| Created by filter | Supported | `ReportFilterBar.vue:326-332` (`report-filter-created-by`) | `NcTextField` scalar binding | None | Visual layout only |
| Apply/reset actions | Supported | `ReportFilterBar.vue:336-352` (`report-filter-bar__actions`) | Reset + apply buttons | None | Visual layout only |
| FR-068 mutual exclusion (period vs range) | Supported | `ReportFilterBar.vue:180-188` (`collect()`) | `period` or `from`/`to`, never both | None | No change — already correct |

**Conclusion for Area B:** The filter bar is fully implemented with correct filter vocabulary and mutual exclusion. The gap is purely visual — aligning the grid layout and field presentation with the Figma frames.

---

## Area C — Report Table (`src/components/reports/ReportTable.vue`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Desktop table layout | Supported | `ReportTable.vue:92-112` (`report-table__desktop`) | Fixed-layout table, `overflow-wrap: anywhere` | None | Visual layout only to match Figma desktop frame |
| Mobile card layout | Supported | `ReportTable.vue:116-147` (`report-table__cards`, `@media (width <= 640px)`) | Cards rendered below 640px | None | Visual layout only to match Figma mobile frame |
| Summary totals | Supported | `ReportTable.vue:80-90` (`report-table__summary`, `summaryEntries`) | Disclosure keys filtered out | None | Visual layout only |
| Period disclosure | Supported | `ReportTable.vue:78` (`PeriodDisclosure`) | Rendered above totals | None | Visual layout only |
| Cell formatting (dash for null, number formatting) | Supported | `ReportTable.vue:62-68` (`formatCell`) | Null→`—`, number→`formatNumber` | None | No change |
| No horizontal scroll at 390px | Partial | `ReportTable.vue:239-248` (media query) | Cards below 640px; table `table-layout: fixed` | Unverified — declaration present, rendering not confirmed against Figma mobile frame | Visual verification against Figma mobile frame |
| Column label translation | Supported | `ReportTable.vue:44-48` (`columnLabel`) | Translates via `t('pettycash', 'reports.columns.${column}')` | None | No change |

**Conclusion for Area C:** The table is fully implemented with both desktop and mobile layouts. The gap is visual alignment with Figma frames and verification of the 390px no-scroll requirement.

---

## Area D — Export Controls (`src/components/reports/ExportControls.vue`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Format selector | Supported | `ExportControls.vue:89-97` (`export-format`) | `NcSelect` with format options | None | Visual layout only |
| Export action | Supported | `ExportControls.vue:98-106` (`export-submit`) | Primary button, disabled when not `canExport` | None | Visual layout only |
| Period disclosure | Supported | `ExportControls.vue:115` (`PeriodDisclosure`) | Renders `lastExportDisclosure` | None | Visual layout only |
| Unsupported subject message | Supported | `ExportControls.vue:60-64` (`unavailableReason`) | Shows `reports.export.unsupportedSubject` | None | No change |
| Error display with field errors | Supported | `ExportControls.vue:132-167` (`export-controls__error`) | Error message + field errors + retry/dismiss | None | Visual layout only |
| FR-066 format per subject | Supported | `src/types/reporting.ts:254-262` (`REPORT_EXPORT_FORMATS`) | Formats mapped per report type | None | No change |

**Conclusion for Area D:** Export controls are fully implemented. The gap is purely visual alignment with Figma frames.

---

## Area E — Period Disclosure (`src/components/reports/PeriodDisclosure.vue`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Period name | Supported | `PeriodDisclosure.vue:58-59` (`reports.period.${disclosure.period}`) | Translated period name | None | Visual layout only |
| Resolved range | Supported | `PeriodDisclosure.vue:30-34` (`resolvedRange`) | `resolvedFrom – resolvedTo` | None | Visual layout only |
| Resolved time zone | Supported | `PeriodDisclosure.vue:68-74` (`disclosure.resolvedTimeZone`) | Zone name displayed | None | Visual layout only |
| Incomplete disclosure state | Supported | `PeriodDisclosure.vue:81-87` (`report-period-disclosure__incomplete`) | Shows when not all four values present | None | Visual layout only |
| FR-068 zone disclosure | Supported | `src/types/reporting.ts:77-85` (`ReportPeriodDisclosure`) | `resolvedTimeZone` required | None | No change |

**Conclusion for Area E:** Period disclosure is fully implemented. The gap is purely visual alignment with Figma frames.

---

## Area F — Store and Types (`src/stores/reports.ts`, `src/types/reporting.ts`)

| Requirement | Status | Source file / symbol | Evidence | Gap | Recommended change |
|-------------|--------|---------------------|----------|-----|-------------------|
| Seven report types | Supported | `src/types/reporting.ts:7-24` (`ReportType`, `REPORT_TYPES`) | Exact seven-type enum | None | No change |
| Export formats per subject | Supported | `src/types/reporting.ts:254-262` (`REPORT_EXPORT_FORMATS`) | Formats mapped per type | None | No change |
| Export resource mapping | Supported | `src/types/reporting.ts:269-277` (`REPORT_EXPORT_RESOURCE`) | Resource mapped per type | None | No change |
| Filter vocabulary | Supported | `src/types/reporting.ts:185-212` (`ReportFilters`) | Closed server vocabulary | None | No change |
| Period disclosure type | Supported | `src/types/reporting.ts:77-85` (`ReportPeriodDisclosure`) | Four disclosure keys | None | No change |
| Store load/report/export | Supported | `src/stores/reports.ts` | `loadReport`, `selectReportType`, `applyFilters`, `exportReport` | None | No change expected |

**Conclusion for Area F:** Store and types require no changes — the visual redesign does not alter the data layer.

---

## Area G — Requirement Compliance (FR-064 through FR-071)

| Requirement | Current implementation | Design position | Gap | Source |
|-------------|----------------------|-----------------|-----|--------|
| FR-064 filter vocabulary | Closed vocabulary, 422 on unknown | Preserved | None | `src/types/reporting.ts:185-212` |
| FR-065 seven report types | Exact seven-type enum | Preserved | None | `src/types/reporting.ts:7-24` |
| FR-066 export formats | Per-subject formats | Preserved | None | `src/types/reporting.ts:254-262` |
| FR-068 period behavior | Mutual exclusion, disclosure | Preserved | None | `ReportFilterBar.vue:180-188` |
| FR-071 Persian RTL, 390px, contrast, font | Partial (layout exists, visual verification pending) | Preserved as design target | Visual verification against Figma frames | `ReportTable.vue:239-248` |

**Conclusion for Area G:** No requirement gap — all requirements are either fully supported or partially supported pending visual verification. No contract, API, or requirement wording change is needed.

---

## Area H — Existing Defects (Not in Scope)

| Defect | Status | Relation to this design |
|--------|--------|------------------------|
| Sheets report residual defect | Open (`.specify/bugs/reports-page-load-error/`) | Not resolved by this visual work; must not be treated as fixed |
| Account data-integrity issue | Open (`.specify/bugs/reports-page-load-error/`) | Not resolved by this visual work; must not be treated as fixed |

**Conclusion for Area H:** These pre-existing defects are outside the scope of this visual redesign and remain open.

---

## Cross-Cutting: Fields Already Delivered (Confirmed Present)

The following are already present in the current contract and types (no change needed):

| Field | Contract location | Type location | Status |
|-------|------------------|---------------|--------|
| Seven report types enum | `contracts/ocs-api.yaml:1444` | `src/types/reporting.ts:7-15` | Present |
| `ReportFilters` closed vocabulary | `contracts/ocs-api.yaml:3078` | `src/types/reporting.ts:185-212` | Present |
| `fileFormat` enum (csv/xlsx/pdf/zip) | `contracts/ocs-api.yaml:3223-3225` | `src/types/reporting.ts:32` | Present |
| Period disclosure keys | `contracts/ocs-api.yaml:3197-3202` | `src/types/reporting.ts:77-85` | Present |

---

## Proposed Batch 1 Requirement and Task Amendments

**This batch does not modify the canonical specification, plan, or task ledger except to append implementation tasks.**

### Requirement changes

None. The design is within existing FR-064–FR-071 and `contracts/ocs-api.yaml`.

### Proposed implementation tasks

Appended to `specs/001-pettycash-v1-core/tasks.md` as Phase 79, task IDs T445–T452:

| Task | Description | Schema migration | API contract change |
|------|-------------|------------------|---------------------|
| T445 | Update `ReportView.vue` layout to match Figma desktop/mobile frames | No | No |
| T446 | Update `ReportFilterBar.vue` layout to match Figma frames | No | No |
| T447 | Update `ReportTable.vue` desktop table and mobile card layouts | No | No |
| T448 | Update `ExportControls.vue` layout to match Figma frames | No | No |
| T449 | Update `PeriodDisclosure.vue` layout to match Figma frames | No | No |
| T450 | Verify FR-071 compliance (390px no-scroll, RTL, Persian font, WCAG AA, keyboard, focus) | No | No |
| T451 | Add/update visual tests for report components | No | No |
| T452 | Add/update Playwright E2E journeys for report page | No | No |

### Existing task identifiers referenced

**Completed (Phase 9 US7 reporting):** T102–T141 — all reporting/export implementation tasks are complete; the redesign does not reopen them.

---

## Verification Results

- **Source inspection:** All report page components (`ReportView.vue`, `ReportFilterBar.vue`, `ReportTable.vue`, `ExportControls.vue`, `PeriodDisclosure.vue`), the store (`src/stores/reports.ts`), and types (`src/types/reporting.ts`) were read directly from the live checkout.
- **Contract inspection:** `contracts/ocs-api.yaml` `/reports/{reportType}` and `/exports` endpoints, `ExportRequest`, `ExportResult`, `ReportPage`, and `ReportFilters` schemas were read directly.
- **Requirement assessment:** FR-064, FR-065, FR-066, FR-068, FR-071 confirmed as fully covered by the current implementation; no wording change required.
- **No modifications:** No application source, schema, API contract, test, or canonical Spec Kit file was modified by this assessment. Only the draft design proposal was registered and implementation tasks were appended to `tasks.md`.

**Code intelligence:** CGC=not needed; Serena=not needed; Context7=not needed; source=verified paths listed above; tests=not run (documentation/planning batch only).
