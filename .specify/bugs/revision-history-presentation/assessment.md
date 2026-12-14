# Bug Assessment: Revision history — date formatting and enum localization

- **Slug**: revision-history-presentation
- **Created**: 2026-12-11T22:00:00Z
- **Source**: pasted text (product owner second live inspection)
- **Verdict**: valid
- **Severity**: low

## Report (verbatim)

Revision history presentation inconsistencies:
- Expense dates display as raw ISO strings instead of using the application calendar preference and date-formatting utilities.
- Audit-event types, stages, and other internal enum values display as raw identifiers instead of localized labels.

## Symptom

`src/components/audit/RevisionHistory.vue`:
- Line 282: `{{ selectedRevision.expenseDate }}` — raw date string, not formatted via `formatSheetDate`.
- Line 322: `{{ event.eventType }}` — raw event type (e.g. "SUBMITTED", "RETURNED"), not localized.
- Line 323: `{{ event.stage }}` — raw stage value, not localized.

## Reproduction

1. Open RevisionHistory for a transaction with revisions.
2. Observe expense date shows raw format (e.g. "2026-09-20") instead of the app's preferred format.
3. Observe audit-event type shows raw enum (e.g. "RETURNED") instead of localized label.
4. Observe audit-event stage shows raw enum (e.g. "COST_CENTER") instead of localized label.

## Suspected Code Paths

- `src/components/audit/RevisionHistory.vue:282` — `{{ selectedRevision.expenseDate }}` raw date.
- `src/components/audit/RevisionHistory.vue:322` — `{{ event.eventType }}` raw enum.
- `src/components/audit/RevisionHistory.vue:323` — `{{ event.stage }}` raw enum.
- `src/l10n.ts` — `eventLabel()` equivalent not present in this component (exists in `SheetDetailView.vue:594-609`).
- `src/utils/date.ts:159` — `formatSheetDate` available for date formatting.
- `src/utils/date.ts:170` — `formatSheetDateTime` already used for `createdAt` (line 305).

## Root Cause Hypothesis

Confidence: high. `RevisionHistory.vue` uses raw values for dates and enum fields instead of the application's formatting and localization utilities that are already available in the codebase.

## Proposed Remediation

**Preferred**:
1. Line 282: Change `{{ selectedRevision.expenseDate }}` to `{{ formatSheetDate(selectedRevision.expenseDate) }}`.
2. Line 322: Change `{{ event.eventType }}` to localized label via `t('pettycash', 'history.event.' + event.eventType)` with raw fallback (mirrors `SheetDetailView.vue:594-609`).
3. Line 323: Change `{{ event.stage }}` to `{{ t('pettycash', stageKey(event.stage)) }}` with raw fallback.
4. Import `stageKey` from `@/l10n` if not already imported.
5. Preserve explicit revision associations (active vs historical badges already correct).
6. Preserve the verified `decision-revision-predicate` fix — no changes to decision classification logic.

**Files likely to change**:
- `src/components/audit/RevisionHistory.vue`

**Tests to add or update**:
- `tests/Frontend/Component/audit-RevisionHistory.spec.ts`: assert expense date is formatted via `formatSheetDate`, event type and stage are localized.

## Risks & Considerations

- `eventLabel()` in `SheetDetailView.vue` covers SUBMITTED, ROUTED, APPROVED, REJECTED, RETURNED, CORRECTED, REVISION_CREATED, TRANSACTION_CHANGED, EVIDENCE_ADDED, EVIDENCE_DEACTIVATED, SUPERSEDED_ATTEMPT — reuse same mapping.
- Unknown event types fall back to raw value (honest degradation).
- No stored dates, audit records, or revision semantics changed.

## Open Questions

- None.