# Bug Fix: UX-012-02 prototype regressions (Rev3)

- **Slug**: ux012-prototype-regressions
- **Fixed**: 2026-12-04
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Applied eight localized fixes to the standalone correction prototype, keeping all
Rev3-approved behavior and visual design. No production source, specs, contracts, or
dependencies were touched.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `docs/UI/012-returned-transaction-management/02-purchaser-correction.html` | modified | B01–B08 fixes (see below) |
| `docs/UI/012-returned-transaction-management/02-design-notes.md` | modified | Revision 4 section |

### Per-bug changes
- **B01** `retryConflict()` — set `model.rawAmount` from the authoritative amount so input/form/hint agree; later `persistDraft()` cannot restore stale value.
- **B02** `guardDiscard()` — reset `model.rawAmount` from the restored baseline.
- **B03** `isDirty()`/`resubmit()` — added `amountValid()`; dirty state includes invalid raw; `resubmit()` independently validates raw and refuses without changing revision/workflow.
- **B04** added verified `esc()`; applied in `evItemHtml()`, `renderConflict()`, `previewEvidence()` for all user-controlled values (filenames, descriptions, media types, ids).
- **B05** `resubmit()` success — atomically clears `uploadTimer`, `pendingFile`, `upload`, `uploadPct`; `simulateUpload()` also aborts on submitted.
- **B06** `onFileChosen()` — explicit no-file path resets the input, preserves any in-flight upload, leaves idle as idle, no orphan timer.
- **B07** `openRevisionHistory()` — builds rows from actual snapshots (`model.history` + current), uses real decision metadata, shows honest `Unavailable` when absent, flags decision-only history; no fabricated snapshots.
- **B08** `renderConflict()` — field labels via `t('field.'+f)` (fa/en).

## Tests Added or Updated

- One local Chrome-channel Playwright regression harness (temporary, not committed) covering B01–B08 with value-level assertions.

## Local Verification

- Commands run: `node /tmp/kilo/verify-ux012-bugs.js` → 8/8 bug scenarios + regression, pass.
- Manual checks: none (all automated in Chrome).

## Deviations from Assessment

- None.

## Follow-ups

- Owner visual review of rev4 evidence; production Persian-calendar/save-first/conflict-merge remain planning obligations.