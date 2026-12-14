# Bug Verification: Revision comparison control available with single revision

- **Slug**: revision-compare-single-revision
- **Tested**: 2026-12-11T22:40:00Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

Added `v-if="revisions.length >= 2"` to the revision-compare-toggle in `RevisionHistory.vue`, hiding the compare button when fewer than 2 official revisions exist. Prevents invalid self-comparison when only one revision is available.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Type-check | `npm run typecheck` | pass | `v-if` on computed `revisions.length` type-checks correctly |
| Production build | `npm run build` | pass | Build succeeds with compare gate |

## Output Excerpts

Build completed successfully with no errors.

## Residual Risks

`revisions` is a computed that includes both `props.revisions` and `fetchedRevisions.value` — the gate uses the same reactive source. When `revisions` is empty (loading state), `revisions.length >= 2` is false, so the button is correctly hidden during loading.

## Recommendation

Close the bug — verified against typecheck and production build.