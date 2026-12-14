# Bug Assessment: "Version" label misleading on concurrency version counter

- **Slug**: transaction-version-misleading-label
- **Created**: 2026-12-11T21:50:00Z
- **Source**: pasted text (product owner live inspection)
- **Verdict**: valid
- **Severity**: low

## Report (verbatim)

Transaction detail displays "Version 3" while revision history displays "Revision 1 — Active". Determine whether Version 3 represents the concurrency version rather than the official revision number.

## Symptom

`TransactionSurface.vue:495` renders `{{ t('pettycash', 'transactions.version') }} {{ transaction.version }}` — "Version 3" where `transaction.version` is the optimistic-lock concurrency counter. `RevisionHistory.vue` renders `formatRevisionLabel(revision)` — "Revision 1" where `revision.number` is the official revision number. The similar labels ("Version N" vs "Revision N") present different concepts as if they were the same, causing user confusion.

## Reproduction

1. Open a transaction detail/surface view.
2. Observe "Version 3" (concurrency counter) displayed alongside revision information.
3. Open revision history — observe "Revision 1 — Active" (official revision number).
4. The two labels are visually similar but refer to different counters.

## Suspected Code Paths

- `src/components/transactions/TransactionSurface.vue:494-496` — `{{ t('pettycash', 'transactions.version') }} {{ transaction.version }}` labels concurrency version as "Version".
- `src/components/audit/RevisionHistory.vue:96` — `formatRevisionLabel` labels `revision.number` as "Revision N".
- `l10n/en.json:782` — `"transactions.version": "Version"`.
- `l10n/fa.json:796` — `"transactions.version": "نسخه"`.

## Root Cause Hypothesis

Confidence: high. `transaction.version` is the optimistic-lock concurrency counter (increments on every write), while `revision.number` is the official immutable revision number. Both are labeled with near-identical terms ("Version" vs "Revision"), making them appear interchangeable when they are not. The fix is to rename the concurrency-version label to clearly distinguish it from the revision number.

## Proposed Remediation

**Preferred**:
1. Change `l10n/en.json:782` from `"Version"` to `"Edit version"`.
2. Change `l10n/fa.json:796` from `"نسخه"` to `"نسخه ویرایش"`.
3. No code changes to `TransactionSurface.vue` — only the label key value changes.
4. Do not change concurrency handling — `transaction.version` continues to be used for optimistic locking as before.

**Files likely to change**:
- `l10n/en.json`
- `l10n/fa.json`

**Tests to add or Update**:
- None required — label change only, no behavior change.

## Risks & Considerations

- `transactions.version` is a static l10n key, not in `DYNAMIC_KEY_FAMILIES` — no catalog-completeness gate impact.
- Persian translation "نسخه ویرایش" is approximate; owner visual review should confirm.
- No API, database, authorization, or financial-rule changes.

## Open Questions

- Whether "Edit version" is the clearest alternative — owner visual acceptance should confirm.