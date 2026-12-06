# Bug Verification: UX-012-02 prototype regressions (Rev3)

- **Slug**: ux012-prototype-regressions
- **Tested**: 2026-12-04
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

All eight findings (B01–B08) are fixed and verified through real Chrome browser
interactions with value-level assertions. No script execution, no stale-value
restoration, invalid amounts refused, uploads cancelled atomically, revision history
from real snapshots, and localized conflict labels. Rev3 behavior preserved; zero
console errors.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| B01 conflict amount sync | Chrome harness | pass | rawAmount/input/hint 11.19; persisted 1119 |
| B02 discard sync | Chrome harness | pass | input 1.20, internal 120 |
| B03 invalid resubmit | Chrome harness | pass | refused, revision 2 unchanged, validation visible |
| B04 filename XSS | Chrome harness | pass | no `window.__xss`, literal `<img…>` text, no injected img, interactions work |
| B05 upload cancel on submit | Chrome harness | pass | upload idle, no late evidence, submitted |
| B06 picker cancel | Chrome harness | pass | idle restored, no pending |
| B07 revision history | Chrome harness | pass | rows == snapshots (2), no fabricated rev1–3, current marked |
| B08 conflict localization | Chrome harness | pass | en Amount/Expense date; fa مبلغ/تاریخ هزینه |
| Rev3 preview/download | Chrome harness | pass | naturalWidth>0, PDF `%PDF` |
| Rev3 responsive/focus | Chrome harness | pass | 390px no overflow fa/en, 3px focus |
| Console errors | Chrome harness | pass | 0 |
| Stability | 3× runs | pass | 29/29 each |

## Output Excerpts

```
==== 29/29 bug-regression assertions passed ====
B04 no script executed | undefined
B07 rows == actual snapshots (history+current) | rows=2 snaps=2
B08 en labels localized | Amount,Expense date,Description,Cost Center,Expense type
```

## Residual Risks

- Prototype-only; production Persian-calendar, save-first UX, conflict-merge UX remain
  planning obligations. Browser back/tab-close not fully simulable.

## Recommendation

Close the bug — verified end-to-end in Google Chrome (channel `chrome`). Owner visual
approval for UX-012-02 remains a separate pending gate.