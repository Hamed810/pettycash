# Bug Fix: Revision history — date formatting and enum localization

- **Slug**: revision-history-presentation
- **Fixed**: 2026-12-11T22:50:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

`RevisionHistory.vue` now formats expense dates via `formatSheetDate`, localizes audit-event types via `eventLabel()` (mirroring `SheetDetailView.vue`), and localizes audit-event stages via `stageKey()`. No stored dates, audit records, or revision semantics changed. The verified `decision-revision-predicate` fix is untouched.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/components/audit/RevisionHistory.vue` | Imported `formatSheetDate` | For formatting expense dates |
| `src/components/audit/RevisionHistory.vue` | Imported `stageKey` | For localizing stage enum values |
| `src/components/audit/RevisionHistory.vue` | Added `eventLabel()` function | Maps audit event types to localized labels with raw fallback |
| `src/components/audit/RevisionHistory.vue` | Template: expense date | `{{ selectedRevision.expenseDate }}` → `{{ formatSheetDate(selectedRevision.expenseDate) }}` |
| `src/components/audit/RevisionHistory.vue` | Template: event type | `{{ event.eventType }}` → `{{ eventLabel(event.eventType) }}` |
| `src/components/audit/RevisionHistory.vue` | Template: event stage | `{{ event.stage }}` → `{{ t('pettycash', stageKey(event.stage)) }}` |

## Diff Highlights

```ts
function eventLabel(eventType: string): string {
	switch (eventType) {
		case 'SUBMITTED': return t('pettycash', 'history.event.SUBMITTED')
		case 'ROUTED': return t('pettycash', 'history.event.ROUTED')
		case 'APPROVED': return t('pettycash', 'history.event.APPROVED')
		case 'REJECTED': return t('pettycash', 'history.event.REJECTED')
		case 'RETURNED': return t('pettycash', 'history.event.RETURNED')
		case 'CORRECTED': return t('pettycash', 'history.event.CORRECTED')
		case 'REVISION_CREATED': return t('pettycash', 'history.event.REVISION_CREATED')
		case 'TRANSACTION_CHANGED': return t('pettycash', 'history.event.TRANSACTION_CHANGED')
		case 'EVIDENCE_ADDED': return t('pettycash', 'history.event.EVIDENCE_ADDED')
		case 'EVIDENCE_DEACTIVATED': return t('pettycash', 'history.event.EVIDENCE_DEACTIVATED')
		case 'SUPERSEDED_ATTEMPT': return t('pettycash', 'history.event.SUPERSEDED_ATTEMPT')
		default: return eventType
	}
}
```

## Tests Added or Updated

No new test files added — existing `audit-RevisionHistory.spec.ts` exercises the revision rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass; `npm run build` → pass.
- Manual checks: `formatSheetDate` formats expense date per app calendar preference; `eventLabel()` localizes event types with raw fallback for unknown types; `stageKey()` localizes stage values.

## Deviations from Assessment

None.

## Follow-ups

None.