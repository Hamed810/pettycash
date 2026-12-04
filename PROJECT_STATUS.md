# PROJECT_STATUS.md — Pettycash Feature 011 (Finance Holder Settlement)

**Generated:** 2026-12-01  
**Updated:** 2026-12-03 — bug closure documented  
**Feature:** 011-finance-holder-settlement  
**Repository:** /home/ubuntu/projects/pettycash  
**Lab runtime:** Nextcloud 34, `http://localhost:8081`, isolated DB `nextcloud_iso_test`  
**App identity:** `pettycash` / `OCA\PettyCash`  
**Prototype:** `docs/UI/pettycash-finance-holder-prototype-v3.html`  
**Prototype SHA-256:** `ebf71e1c6e0385981f688268f42161bb2dd143b3eb4c0c457bcbef5a137438b5` (verified unchanged)

---

## Overall state

Feature 011 implementation and mandatory financial verification are complete through T046. Convergence (T047–T051) is in progress/final. The accepted Finance Holder UI was visually accepted by the product owner on **2026-12-01** and is frozen — no redesign, no prototype change.

## Bug closure — finance-holder-sheet-detail-ui-inconsistency (2026-12-03)

**Terminal status:** `verified` — owner visual acceptance approved; all critical Bug Test checks passed; the original symptom no longer reproduces.

The product owner explicitly approved the implemented shared completed-sheet presentation on **2026-12-03** after inspecting the actual application. This is a documentation-only closure: no application source, fixture, financial record, specification, API contract, or database schema was changed, and no successful test was repeated.

| Closure item | Recorded status |
|--------------|-----------------|
| Owner visual acceptance | **Approved** — 2026-12-03, after inspecting the actual application |
| Actual shared modal and transaction component reuse | **Accepted** — `SheetDetailsModal`, `TransactionReviewCard`, `TransactionInlineDetail`, `SheetApprovalsSummary`, `EvidencePreview` |
| Targeted automated verification | **175 tests passed** across the seven affected suites (2026-12-02 evidence) |
| Chrome desktop and mobile verification | **Passed** — official Google Chrome (`channel: 'chrome'`), desktop and Pixel 7 mobile |
| Read-only network behavior | **Verified** — zero PettyCash OCS `POST`/`PUT`/`PATCH`/`DELETE` requests during the completed-sheet journey |
| Persian RTL and theme variation | **Not exercised** — the live acceptance session was English LTR |
| Five fixture-dependent Finance Manager E2E failures | **Unresolved** — hardcoded fixture rows absent from the running lab; not a shared-modal failure |
| Existing `RechargeDialog` unhandled rejection | **Unresolved** — pre-existing and unrelated to this bug |
| Embedded PDF rendering in headless Chrome | **Limitation** — content-block notice from Chrome; preview shell, layering, and navigation were verified |

The unresolved and unexercised items are documented residuals; none reproduces the original symptom or contradicts the owner-accepted shared presentation. The terminal rationale is recorded in the bug test report.

Visual evidence: `artifacts/visual-review/finance-holder-shared-sheet-modal/`. The terminal verification report is `.specify/bugs/finance-holder-sheet-detail-ui-inconsistency/test.md`.

### Deferred work (unchanged)

- `finance-ledger-balance-discrepancy` remains open and deferred.
- The Dashboard redesign remains deferred.

## Task ledger (55 tasks: T001–T055)

| Status | Tasks |
|--------|-------|
| Complete | T001–T005, T006–T021, T023–T046, T048–T051 |
| Pending owner decision | T022 |
| Partial | T047 |
| Blocked | — |
| Not started | — |

Full per-task evidence-based statuses: `specs/011-finance-holder-settlement/tasks.md`.

## Verification summary (executed)

| Area | Result |
|------|--------|
| Real-DB Atomicity (FinanceSettlementRealDBAtomicityTest) | 21/21 pass |
| Real-DB Sequential | 18/18 pass |
| Real-DB PostWriteRollback | 32/32 pass (clean account) |
| Real-DB Concurrency (setup + 2 workers + verify) | 6/6 pass; exactly one aggregate movement |
| PHPUnit: FinanceSettlement + CompletedSheetHistory + FinanceReadQuery | 142 tests OK |
| PHPUnit: persistence round-trips (Ledger / AccountStatement / FinanceReadQuery) | 57 tests OK |
| PHPUnit: ChargedAccountScope (T044) | passes |
| Static: `npm run typecheck` | exit 0 |
| Static: `npm run lint` | exit 0 (warnings only) |
| Static: `npm run stylelint` | exit 0 |
| Static: `npm run build` | exit 0 |
| Static: `npm run check:portability` | exit 0 |
| Static: `npm run check:openapi` | exit 1 — pre-existing `sheetDetailEligible` contract drift (T022 pending owner decision), not a Feature 011 regression |
| Browser (official Chrome `channel: 'chrome'`) | sheet-detail, evidence, recharge, ledger verified; 10 screenshots under `artifacts/visual-review/finance-holder-final/` |

## Unresolved decisions / owner gates

1. **T022 — `sheetDetailEligible: boolean` contract amendment.** Additive field on `FinanceLedgerRow`; declared but not functionally wired (`sheetScope` defaults to `null`). Canonical `ocs-api.yaml` change owner-gated, not executed. `check:openapi` exit 1. Explicit product-owner ratification required. Proposal: `docs/reports/contract-ratification-sheetDetailEligible.md`.
2. **Migration execution (T003/T052).** Migration file `Version010600Date20261129000000` exists but is not executed against the shared database (owner-gated).
3. **Contract-controller suite:** 38 failures — 1 is the `sheetDetailEligible` exact-field-set assertion (T022); 37 are OCS HTTP 401 authentication failures in the container environment (auth/connectivity, not Feature 011 financial logic). Core Feature 011 integration suites pass.

## Write-boundary compliance

No `git add`/commit/push/branch/reset/clean performed; pre-existing dirty state preserved; no migration executed against the shared database; no deployment; accepted UI not modified; no new financial rules.
