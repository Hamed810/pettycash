# Figma Visual Reference — Report Page Redesign

**Figma design file**: https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq  
**Feature**: 001 — PettyCash V1 Core  
**Surface**: Reports page (`/reports`)  
**Status**: Approved Design Baseline V2 — product owner-approved visual reference (2026-12-27); implementation authorized per Phase 79 task ledger  

---

## Desktop Frames

The following desktop frames from the Figma file map to report page components:

| Figma frame | Repository component | Mapping notes |
|-------------|---------------------|---------------|
| Reports page shell (desktop) | `src/views/reports/ReportView.vue` | Header, subject selector row, filter bar, export controls, table, pagination |
| Subject selector (desktop) | `src/views/reports/ReportView.vue` | Horizontal row of tertiary buttons, seven report types |
| Filter bar (desktop) | `src/components/reports/ReportFilterBar.vue` | Responsive grid, period picker, all FR-064 filter fields, apply/reset |
| Report table (desktop) | `src/components/reports/ReportTable.vue` | Fixed-layout table, summary totals, period disclosure above totals |
| Export controls (desktop) | `src/components/reports/ExportControls.vue` | Format selector, export button, error/field-error display, period disclosure |
| Period disclosure (desktop) | `src/components/reports/PeriodDisclosure.vue` | Period name, resolved range, resolved time zone, incomplete state |

## Mobile Frames (390px viewport)

The following mobile frames from the Figma file map to report page components:

| Figma frame | Repository component | Mapping notes |
|-------------|---------------------|---------------|
| Reports page shell (mobile) | `src/views/reports/ReportView.vue` | Stacked layout, subject selector, filter bar, export controls, cards, pagination |
| Filter bar (mobile) | `src/components/reports/ReportFilterBar.vue` | Vertical stack of fields, period picker, apply/reset |
| Report cards (mobile) | `src/components/reports/ReportTable.vue` | One card per row, field label/value pairs, no horizontal scroll at 390px |
| Export controls (mobile) | `src/components/reports/ExportControls.vue` | Stacked format selector, export button, error display |
| Period disclosure (mobile) | `src/components/reports/PeriodDisclosure.vue` | Period name, resolved range, resolved time zone |

## Visual Reference Status

- **Figma file**: https://www.figma.com/design/M0IbOvC0LcEG9cBUNWaQVq — authoritative visual reference; not downloaded into the repository (binary Figma assets are not stored in Git).
- **Desktop screenshots**: Not yet captured; to be added by the owner during visual review under `visual-reference/`.
- **Mobile screenshots**: Not yet captured; to be added by the owner during visual review under `visual-reference/`.

## Approval Gate

Owner visual approval was granted on 2026-12-27. The Figma file and these frame
mappings constitute the approved visual reference. Screenshots must be captured
and reviewed against the implemented surface at implementation acceptance time
under `artifacts/visual-review/T450/01/`.
