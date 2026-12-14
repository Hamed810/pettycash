# Bug Assessment: Revision comparison control available with single revision

- **Slug**: revision-compare-single-revision
- **Created**: 2026-12-11T21:55:00Z
- **Source**: pasted text (product owner live inspection)
- **Verdict**: valid
- **Severity**: medium

## Report (verbatim)

Compare revisions is visible when only one official revision exists. Verify whether the comparison control can initiate an invalid comparison. Ensure comparison is only available when sufficient authorized official revisions exist.

## Symptom

`RevisionHistory.vue:253-263` renders the compare button (`revision-compare-toggle`) unconditionally, even when `revisions.length < 2`. Clicking "Compare" with only one revision sets `compareRevisionId` to the same revision as `selectedRevisionId`, producing a self-comparison with no meaningful before/after difference.

## Reproduction

1. Open RevisionHistory for a transaction with only one official revision.
2. Observe the "Compare" button is visible and clickable.
3. Click "Compare" — the comparison section shows the same revision on both sides with no differences.

## Suspected Code Paths

- `src/components/audit/RevisionHistory.vue:253-263` — `revision-compare-toggle` div has no `v-if` gating on revision count.
- `src/components/audit/RevisionHistory.vue:209-211` — `setCompareRevision(id)` sets `compareRevisionId = id` without checking if a second revision exists.
- `src/components/audit/RevisionHistory.vue:38` — `compareRevision` computed finds revision by `compareRevisionId`; if same as `selectedRevision`, `fieldComparison(before, after)` compares identical revisions.

## Root Cause Hypothesis

Confidence: high. The compare toggle has no visibility gate on `revisions.length >= 2`. With only one revision, comparison is semantically invalid (nothing to compare against). The fix is to hide the compare button when fewer than 2 revisions exist.

## Proposed Remediation

**Preferred**:
1. Add `v-if="revisions.length >= 2"` to the `revision-compare-toggle` div at `RevisionHistory.vue:253`.
2. No changes to `setCompareRevision` — with the button hidden, it cannot be invoked with a single revision.
3. Preserve the verified decision-revision-predicate fix — no changes to `priorDecisions` or decision classification.

**Files likely to change**:
- `src/components/audit/RevisionHistory.vue`

**Tests to add or update**:
- Vitest component test asserting the compare button is hidden when `revisions.length < 2` and visible when `revisions.length >= 2`.

## Risks & Considerations

- `revisions` is a computed that includes both `props.revisions` and `fetchedRevisions.value` — the gate uses the same reactive source.
- When `revisions` is empty (loading state), `revisions.length >= 2` is false, so the button is correctly hidden during loading.
- No API, database, authorization, or financial-rule changes.

## Open Questions

- None.