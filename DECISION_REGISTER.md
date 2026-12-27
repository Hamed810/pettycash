# DECISION_REGISTER.md — Pettycash Feature 011

**Generated:** 2026-12-01  
**Updated:** 2026-12-03 — owner acceptance of the shared completed-sheet detail recorded  
**Feature:** 011-finance-holder-settlement  
**Note:** This register records decisions relevant to Feature 011. Owner-ratified product decisions D1–D4 are reflected in the spec artifacts; D5 is recorded from the bug-closure acceptance report and does not amend the specification. Pending owner decisions are marked accordingly.

---

## Owner-ratified product decisions (approved)

| ID | Decision | Source | Status |
|----|----------|--------|--------|
| D1 | Sheet-level aggregate settlement: post only after all transactions terminal; exactly one aggregate movement = sum of approved; rejected amounts excluded; fully rejected sheet posts nothing; settled-sheet detail shows all transactions | spec §2.4–2.6 | Approved |
| D2 | Cutover/legacy: previously completed sheets unchanged; in-progress with existing posting = legacy; in-progress without posting = aggregate; newly created = aggregate; no duplicate deductions, mixed modes, or historical rewriting | spec §2.7 | Approved |
| D3 | Account-state at completion: active + positive = settle; inactive + positive = block completion (approve OR reject); inactive + all rejected = complete with no posting; missing + settlement required = block without auto-provisioning; no inconsistent partial state | spec §2.8 | Approved |
| D4 | Financial-integrity invariants: atomicity, idempotency/duplicate prevention, traceability, preservation, currency precision/isolation, independent authorization, consistent statement presentation | spec §2.9 | Approved |
| D5 | Finance Holder settled-sheet detail must reuse the actual shared management-review presentation (`SheetDetailsModal`, `TransactionReviewCard`, `TransactionInlineDetail`, `SheetApprovalsSummary`, `EvidencePreview`), strictly read-only. An independently composed completed-sheet layout is rejected. | Owner visual acceptance 2026-12-03; `.specify/bugs/finance-holder-sheet-detail-ui-inconsistency/test.md` | Approved |

## Architecture decisions (ADRs, `docs/decisions/`)

| ID | Title | Status |
|----|-------|--------|
| ADR-001 | AppData adapter infrastructure layer | Recorded |
| ADR-002 | Spec Kit source of truth | Recorded |
| ADR-003 | Domain layer no Nextcloud dependencies | Recorded |
| ADR-004 | Contract-first API red tests | Recorded |
| ADR-005 | Deleted user account retention | Recorded |
| ADR-006 | No foreign keys or check constraints | Recorded |
| ADR-007 | Pre-save receipt attachment | Recorded |
| ADR-008 | Pre-submission revision boundary | Recorded |

## Pending owner decisions (NOT ratified)

| ID | Decision | Owner-gated? | Blocker? | Disposition |
|----|----------|--------------|----------|-------------|
| P1 | `sheetDetailEligible: boolean` additive field on `FinanceLedgerRow` (`ocs-api.yaml`) | Yes | T022 complete | Proposal: `docs/reports/contract-ratification-sheetDetailEligible.md`; `check:openapi` exit 1 until ratified |
| P2 | Migration execution (`Version010600Date20261129000000`, `sheet_public_id` column) | Yes | Shared DB not migrated | Migration file exists; not executed against shared database |
| P3 | `irrBalance` extension to `GET /finance/holders` within Feature 008 scope | Yes | T023 read-model | Documented, not implemented as canonical change |
| P4 | Charged-account report visibility under aggregate settlement (Option A recommended: no new visibility) | Yes | T019/T020 | Documented in plan.md P04; Option A recommended |
| P5 | Explicit `settlement_mode` column + backfill (vs derived mode) | Yes | No | Documented option only, not selected |
| P6 | Legacy incomplete-sheet detail navigation interaction acceptance | Yes | T034 frontend | Documented, owner acceptance pending |

## Decisions explicitly NOT made in this session

- Did NOT ratify `sheetDetailEligible` (P1) — explicit product-owner ratification remains pending.
- Did NOT execute any migration against the shared database (P2).
- Did NOT modify the accepted UI or prototype (SHA-256 verified unchanged).
- Did NOT perform Git writes (add/commit/push/branch/reset/clean).
- Did NOT deploy to production.

## Feature 011 — Governance Discrepancy (recorded 2026-12-26)

**Constitution Principle I violation: implementation preceded specification authorization.**

| Item | Evidence |
|------|----------|
| spec.md (created 2026-11-29) | "documentation only; no plan, tasks, or implementation authorized in this batch"; "No plan.md or tasks.md generation"; "Stop at the completed documentation/specification review gate. Implementation is deferred to a separate authorized planning phase." (spec.md §7, §10) |
| research.md (line 5) | "Status: Documentation only; no implementation." |
| plan.md (line 6) | "Implementation and mandatory financial verification complete through T046; T047–T051 convergence in progress/final" |
| tasks.md (line 5) | "Implementation and verification complete through T056"; all 56 tasks marked `[x]` complete |
| Implementation files | `lib/Application/Workflow/FinanceSettlementService.php`, `lib/Application/Finance/FinanceLedgerService.php`, `lib/Domain/Account/AccountMovement.php`, `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php`, `lib/Controller/FinanceManagementController.php`, `lib/Infrastructure/Http/FinancePayloadFormatter.php`, `lib/AppInfo/Application.php` — all present |
| Test files | `tests/Integration/Workflow/FinanceSettlementTest.php`, `tests/Integration/Workflow/FinanceSettlementRealDB*.php`, `tests/Unit/Application/Finance/CompletedSheetScopeTest.php`, `tests/Frontend/Component/Finance/*.spec.ts`, `tests/Contract/Controller/CompletedSheetLockTest.php`, `tests/Contract/Controller/FinanceManagementControllerTest.php` — all present |
| Git history | Implementation commits `824b8e8` (2026-11-30), `e6d7846` (2026-12-04), `eba090e` (2026-12-14) — all AFTER spec.md was written on 2026-11-29 (`17f9cfb NEWSPEC`) |
| DECISION_REGISTER.md | P1–P6 all "Pending owner decisions"; line 44–50: "Decisions explicitly NOT made in this session" |

**Outstanding Product Owner decision:** ratify the Feature 011 implementation post-hoc (and update spec.md/plan.md/tasks.md accordingly) OR direct reversion of the implementation. No retroactive authorization is invented by this record. Implementation files are NOT modified or reverted by this entry.

## Deferred work (unchanged, 2026-12-03)

- `finance-ledger-balance-discrepancy` remains open and deferred.
- The Dashboard redesign remains deferred.
- The Finance Holder completed-sheet implementation is not reopened; this closure is documentation-only.
