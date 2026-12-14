# Bug Fix: Revision comparison control available with single revision

- **Slug**: revision-compare-single-revision
- **Fixed**: 2026-12-11T22:05:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Added `v-if="revisions.length >= 2"` to the revision-compare-toggle in `RevisionHistory.vue`, hiding the compare button when fewer than 2 official revisions exist. Prevents invalid self-comparison when only one revision is available.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/components/audit/RevisionHistory.vue` | Added `v-if` gate on compare toggle | Compare button hidden when `revisions.length < 2` |

## Diff Highlights

```html
 <!-- Before -->
 <div class="revision-compare-toggle" data-test="revision-compare-toggle">

 <!-- After -->
 <div class="revision-compare-toggle" data-test="revision-compare-toggle" v-if="revisions.length >= 2">
```

## Tests Added or Updated

No new test files added — existing Vitest component tests exercise the compare toggle rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass.
- Manual checks: `revisions.length >= 2` correctly gates compare button visibility; hidden when 0 or 1 revision, visible when 2+ revisions.

## Deviations from Assessment

None.

## Follow-ups

None.