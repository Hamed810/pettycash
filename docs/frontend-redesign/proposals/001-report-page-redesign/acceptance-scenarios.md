# Acceptance Scenarios — Report Page Redesign

**Feature**: 001 — PettyCash V1 Core  
**Surface**: Reports page (`/reports`)  
**Status**: Draft — scenarios documented against the draft design; execution not authorized by this batch  
**Source**: Figma design file https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq  

---

## Scenario 1 — Desktop report page loads and shows all seven subjects

**Given** an authorized user opens the reports page  
**When** the page loads  
**Then** the subject selector shows all seven report types (`sheets`, `transactions`, `cost-centers`, `accounts`, `process`, `evidence`, `audit`)  
**And** `sheets` is the initially selected subject  
**And** the filter bar, export controls, report table, summary, and pagination are all visible  
**And** no element requires horizontal scroll at the desktop viewport

---

## Scenario 2 — Switching report subject reloads the report

**Given** the reports page shows the `sheets` report  
**When** the user selects the `transactions` subject  
**Then** the page reloads with `transactions` as the selected subject  
**And** the filter bar discards the `sheets` subject's filters  
**And** the export formats shown are those supported by `transactions`  
**And** the subject selector reflects `transactions` as pressed

---

## Scenario 3 — Applying a filter narrows the report

**Given** the reports page shows a report subject  
**When** the user fills in a supported filter (e.g., status, date range, or period) and applies it  
**Then** the request carries only the filters the user filled in, under the server-accepted names  
**And** the table re-renders with the filtered rows  
**And** an unrecognised filter is refused with a 422 naming the accepted filters (never silently ignored)

---

## Scenario 4 — Period and explicit date range are mutually exclusive

**Given** the reports page shows a report subject  
**When** the user selects a predefined period (`month`, `quarter`, or `year`)  
**Then** the explicit date fields are not available  
**And** the request carries `period` without `from`/`to`  
**And** supplying both `period` and an explicit date range is refused with a 422 naming the conflict

---

## Scenario 5 — Export produces the selected format with period disclosure

**Given** a report subject with supported export formats  
**When** the user selects a format (`csv`, `xlsx`, `pdf`, or `zip` where available) and exports  
**Then** the artifact is produced in the requested format  
**And** the filename names what the file covers (period boundaries or today's date)  
**And** the period disclosure (resolved range and zone) is shown beside the download  
**And** a format the subject does not support is not offered

---

## Scenario 6 — Mobile (390px) report page: no horizontal scroll

**Given** an authorized user opens the reports page at a 390px viewport  
**When** the page renders  
**Then** all listed elements (subject selector, filter bar, table rows/cards, summary, export controls, pagination) are visible without horizontal scroll  
**And** report rows render as cards, one per row  
**And** Persian RTL text direction is applied when Persian is active  
**And** text is ≥12pt Persian font  
**And** status color/icon meets WCAG AA contrast

---

## Scenario 7 — Persian RTL and English LTR rendering

**Given** the active language is Persian  
**When** the reports page renders  
**Then** text direction is right-to-left  
**And** layout uses CSS logical properties  
**When** the active language is English  
**Then** text direction is left-to-right  
**And** no direction is hardcoded

---

## Scenario 8 — Keyboard operability and visible focus

**Given** the reports page  
**When** a user navigates using the keyboard alone  
**Then** every interactive element (subject buttons, filter fields, apply/reset, export format, export button, pagination) is reachable  
**And** every focused element shows a visible focus indicator  
**And** no interactive element is keyboard-trapped

---

## Scenario 9 — Error and empty states

**Given** a report request fails  
**Then** an error state is shown with the server's message and a retry action  
**And** stale rows are not presented as current  
**Given** a report subject returns zero rows  
**Then** an empty state is shown, not an error

---

## Scenario 10 — No new report type or filter beyond the contract

**Given** the reports page  
**Then** exactly the seven contract report types are offered  
**And** exactly the FR-064 filter vocabulary is accepted  
**And** no free-text search is provided  
**And** no eighth report type is available
