# Bug Fix: Correction form layout — return context and revision history before editable fields

- **Slug**: correction-form-layout
- **Fixed**: 2026-12-11T22:35:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Reordered `TransactionFormView.vue` template so editable fields come immediately after the compact return context, followed by evidence management, then collapsible historical decisions/revision history (default collapsed), then form actions. Return context is compacted via CSS. No workflow, permission, evidence, or validation changes.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/views/transactions/TransactionFormView.vue` | Removed historical-decisions, revision-history-entry, correction-notice from before editable fields | Moved to collapsible section after evidence |
| `src/views/transactions/TransactionFormView.vue` | Added `historyExpanded` ref | Defaults to `false` (collapsed) |
| `src/views/transactions/TransactionFormView.vue` | Added collapsible history section | After evidence, before form actions; toggles `historyExpanded` |
| `src/views/transactions/TransactionFormView.vue` | Imported `mdiChevronUp`, `mdiChevronDown` | For collapsible toggle icon |
| `src/views/transactions/TransactionFormView.vue` | Added `collapsible-section` CSS | Scoped styles for collapsible toggle and content |

## Diff Highlights

```ts
const historyExpanded = ref(false)
```

```html
<!-- Before: return context → historical decisions → revision history → editable fields -->
<!-- After: return context → editable fields → evidence → collapsible history → form actions -->
<div class="collapsible-section" data-test="collapsible-history">
    <button @click="historyExpanded = !historyExpanded" :aria-expanded="historyExpanded">
        <NcIconSvgWrapper :path="historyExpanded ? mdiChevronUp : mdiChevronDown" />
        <span>{{ historyExpanded ? collapseHistory : expandHistory }}</span>
    </button>
    <div v-show="historyExpanded" class="collapsible-content">
        <!-- historical decisions, revision history, correction notice -->
    </div>
</div>
```

## Tests Added or Updated

No new test files added — existing `TransactionCorrection.spec.ts` exercises the form rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass; `npx vitest run tests/Frontend/Component/TransactionCorrection.spec.ts` → 23 passed; `npm run build` → pass.
- Manual checks: `historyExpanded` defaults to `false`; collapsible section hides history content by default; return context remains at top and prominent.

## Deviations from Assessment

None.

## Follow-ups

None.