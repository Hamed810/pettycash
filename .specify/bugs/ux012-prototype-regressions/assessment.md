# Bug Assessment: UX-012-02 prototype regressions (Rev3)

- **Slug**: ux012-prototype-regressions
- **Created**: 2026-12-04
- **Source**: pasted text (independent review of Rev3 artifact)
- **Verdict**: valid
- **Severity**: high

## Report (summarized)

Eight defects in `docs/UI/012-returned-transaction-management/02-purchaser-correction.html`
(Rev3). Prototype-only; not a production Feature 012 defect.

## Symptom

Various state-synchronization, validation, injection, upload-lifecycle, revision-history
and localization defects in the standalone correction prototype.

## Reproduction

1. B01: conflict 8.20→11.19 recover, save → stale 8.20 returns.
2. B02: edit 1.20→12.35, discard → input still 12.35.
3. B03: enter 1.234 (2-dp), resubmit → succeeds despite visible precision error.
4. B04: filename with `onerror` payload executes.
5. B05: start upload, resubmit before completion → upload continues.
6. B06: cancel file picker → upload state stuck active.
7. B07: revision list fabricates snapshots/timestamps.
8. B08: conflict table shows raw field keys.

## Suspected Code Paths

- `retryConflict()` / `renderFields()` / `persistDraft()` — rawAmount not synced (B01).
- `guardDiscard()` / `baseline()` — rawAmount not restored (B02).
- `isDirty()` / `onFieldEdit()` / `resubmit()` / `renderActions()` — invalid raw excluded (B03).
- `evItemHtml()` / `renderEvidence()` / `renderConflict()` — unescaped interpolation (B04).
- `resubmit()` / `simulateUpload()` / `onFileChosen()` / `retryUpload()` — timer not cancelled (B05/B06).
- `openRevisionHistory()` / `model.history` — fabricated rows (B07).
- `renderConflict()` — raw field keys (B08).

## Root Cause Hypothesis

State representations (`form`, `rawAmount`, `official`, `history`) are not kept in lockstep;
user-controlled strings are interpolated into HTML without escaping; the upload timer is not
owned/cancelled atomically; revision history is synthesized from numbers rather than snapshots.
Confidence: high.

## Proposed Remediation

**Preferred**: synchronize `rawAmount` in `retryConflict`/`guardDiscard`; make `isDirty` and
`resubmit` validate the raw amount; add a verified `esc()` helper and apply to all user-controlled
interpolations; cancel/reset the upload timer atomically on submit and handle the no-file picker
path; build revision history from actual snapshots with honest unavailable metadata; localize
conflict field labels via `field.*` keys.

**Files likely to change**:
- `docs/UI/012-returned-transaction-management/02-purchaser-correction.html`
- `docs/UI/012-returned-transaction-management/02-design-notes.md`

**Tests to add or update**:
- One local Chrome-channel Playwright regression script (temp, not committed) covering B01–B08.

## Risks & Considerations

- Minimal, localized edits only; no framework refactor; no new dependencies.
- Preserve all Rev3-approved behavior and visual design.

## Open Questions

- None blocking. `AGENT_WORKFLOW.md` referenced by the mission is not present in the checkout.