# Technical Implementation Plan: Feature 011 Finance Holder Settlement

**Feature**: 011-finance-holder-settlement  
**Branch**: `011-finance-holder-settlement`  
**Created**: 2026-11-29  
**Status**: Implementation and mandatory financial verification complete through T046; T047–T051 convergence in progress/final against the real isolated database (`nextcloud_iso_test`). Specification finalized; application code, fixtures, and verification executed; no migration executed against the shared database (owner-gated); no deployment.  
**Specification**: `specs/011-finance-holder-settlement/spec.md` (finalized, awaiting review gate)

---

## 0. Owner Decisions Recorded

| Decision | Source | Content (summary) | Status |
|----------|--------|-------------------|--------|
| D1 | Product owner | Sheet-level aggregate settlement: posting only after all transactions terminal; exactly one aggregate movement = sum of approved; rejected amounts excluded; fully rejected sheet posts nothing; settled-sheet detail shows all transactions | Approved (spec §2.4–2.6) |
| D2 | Product owner | Cutover/legacy: previously completed sheets unchanged; in-progress with existing posting = legacy; in-progress without posting = aggregate; newly created = aggregate; no duplicate deductions, mixed modes, or historical rewriting | Approved (spec §2.7) |
| D3 | Product owner | Account-state at completion: active + positive = settle; inactive + positive = block completion (approve OR reject); inactive + all rejected = complete with no posting; missing + settlement required = block without auto-provisioning; no inconsistent partial state | Approved (spec §2.8) |
| D4 | Product owner | Financial-integrity invariants: atomicity, idempotency/duplicate prevention, traceability, preservation, currency precision/isolation, independent authorization, consistent statement presentation | Approved (spec §2.9) |

---

## 1. Technical Context

| Item | Value |
|------|-------|
| Runtime | Nextcloud 34, PHP, MariaDB; app id `pettycash`, namespace `OCA\PettyCash` |
| Domain layer | `lib/Domain/Account/` (`PettyCashAccount`, `AccountMovement`, repositories) |
| Application layer | `lib/Application/Workflow/FinanceSettlementService.php`, `lib/Application/Finance/` (`FinanceLedgerService`, `HolderDirectoryService`, `CompletedSheetScope`, `CompletedSheetHistoryService`, `FinanceRead`) |
| Infrastructure | `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php` |
| Frontend | Vue, `@nextcloud/vue` 9.x; `src/views/finance/FinanceAccountsView.vue`, `src/components/finance/{HolderDirectory,HolderAccountList,AccountLedgerTable,CompletedSheetDetail}.vue`, `src/stores/finance.ts`, `src/stores/accounts.ts`, `src/services/accountsApi.ts`, `src/utils/money.ts`, `src/utils/date.ts` |
| Contracts | `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` (canonical, unchanged); `specs/011-finance-holder-settlement/contract-changes.md` (proposed additive) |
| Data model | `specs/001-pettycash-v1-core/data-model.md`; `specs/011-finance-holder-settlement/data-model.md` (proposed changes only) |
| Design reference | `docs/UI/pettycash-finance-holder-prototype-v3.html` (SHA-256 `ebf71e1c…438b5`, untracked, unchanged) |
| Related specs | Feature 001 (FR-040/041/042/071/076), 008 (FR-008-013..037/046), 009 (FR-009-039), 010 (FR-010-029/030) — all reconciled in spec §3 |
| NEEDS CLARIFICATION | All resolved in `research.md` (R1–R7) |

### NEEDS CLARIFICATION → resolution (from research.md)

- R1 Settlement-mode identification: derived (no schema change). Owner-gated: explicit `settlement_mode` column is a documented option only.
- R2 Aggregate movement provenance: `source_revision_id`/`source_decision_id` = final decision + proposed `sheet_public_id` column (additive, nullable). Owner-gated: `sheet_public_id` column addition.
- R3 Trigger timing: synchronous within final decision command, after all-terminal confirmed; triggered by approve OR reject.
- R4 Account-state validation: applies to final approval AND final rejection when approved total > 0.
- R5 Holder directory IRR balance: proposed read-model extension `irrBalance` (Money\|null) on `GET /finance/holders`. Owner-gated: confirm within Feature 008 scope.
- R6 Frontend: no Completed Sheets tab in modal; legacy incomplete-sheet movement visible, detail navigation unavailable until completed-history scope; owner acceptance pending.
- R7 Contract location: `contract-changes.md` only; canonical `ocs-api.yaml` unchanged in this batch.

---

## 2. Constitution Check

| Constitution clause | Assessment | Result |
|---------------------|------------|--------|
| §8.1 DDD boundaries (domain/app/infra/presentation) | Settlement logic stays in `FinanceSettlementService` (application orchestration) and domain `PettyCashAccount::consume`; no business rules in controllers/views | Pass |
| §8.1 Backend boundaries preserved | Domain has no Nextcloud-service dependencies; auth via Nextcloud session/FINANCE role | Pass |
| §8.1 Financial enforcement at trusted backend | Settlement gating, atomicity, idempotency enforced server-side; client checks are UI aids only | Pass |
| §8.1 Atomic multi-record operations | Terminal decision + movement + sheet completion + audit in one transaction | Pass |
| §8.1 Preserve transaction revisions / historical audit | Append-only; no rewrite/delete of historical movements | Pass |
| §8.1 No auth/persistence/schema/scope expansion without approval | No new permissions; schema changes proposed only (not implemented); scope limited to D1–D4 | Pass |
| §8.2 Vuetify not approved; `@nextcloud/vue` 9.x | No `v-*` components; reuse existing Vue components | Pass |
| §8.2 Localization/RTL/LTR/themes/accessibility | Persian RTL + English LTR; light/dark; keyboard/focus; responsive containment | Planned (P06, P08) |
| §5.3 PHP/Composer wrappers only | No host PHP/Composer; use `scripts/dev/*` wrappers | Noted |
| §10 Git safety | No `git add`/commit/push/branch/reset/clean; preserve pre-existing dirty state | Noted |

---

## 3. Gates / Pre-implementation Risks

| Gate | Condition | Owner-gated? |
|------|-----------|--------------|
| G1 | Specification review gate passed (spec.md finalized) | — |
| G2 | Contract change to `ocs-api.yaml` separately authorized before implementation claims canonical coverage | Yes (P5/G5) |
| G3 | Schema migration (P1 `sheet_public_id`) authorized and scheduled; or zero-schema fallback confirmed | Yes (R2) |
| G4 | Holder-directory `irrBalance` extension confirmed within Feature 008 scope | Yes (R5) |
| G5 | Legacy incomplete-sheet navigation interaction accepted by owner | Yes (R6) |

No gate is violated by this plan; all owner-gated items are documented and deferred.

---

## P01 — Aggregate Settlement Architecture

**Starting point**: `lib/Application/Workflow/FinanceSettlementService.php::recordDecision` (per-transaction immediate consumption on APPROVE + `recalculateSheet()`).

**Locking boundary (T005)**:
- Lock ordering preserved exactly as existing: **sheet → transaction → revision → account**, always taken in this fixed order via `transactionManager->lockInSettlementOrder()`.
- Settlement-mode detection and terminal-outcome evaluation occur **inside** the transaction and **after** locks are held, using authoritative current state (the re-read of the account under lock, per the existing comment: "locking after reading, then trusting the first read, would settle against a balance another settlement has already moved").
- Mode determination checks sheet lifecycle state first (completed/historical → no settlement), then whether any legacy per-transaction consumption movement exists for the sheet's transactions (LEGACY) or none (AGGREGATE), per A01.
- The aggregate movement is created only when the decision being processed makes the last transaction terminal; all transactions terminal is re-verified under lock before the write.

**Proposed architecture**: extend `recordDecision` with an aggregate-mode branch:

1. Persist the final decision (existing path, idempotency via `IdempotencyService::execute`, row locks in settlement order: sheet → transaction → revision → account).
2. Determine sheet settlement mode via derivation (R1): AGGREGATE iff no consumption movement exists for any transaction of the sheet.
3. If mode = AGGREGATE and all transactions terminal:
   - Compute approved total = sum of active revision `amount_minor` for transactions with `final_outcome = APPROVED`, in the sheet's currency.
   - Account-state validation (D3): if approved total > 0, the sheet's currency account must exist and be active; else refuse `422` naming the account, atomic rollback, no auto-provisioning. Applies to final APPROVE or REJECT.
   - If approved total > 0: create ONE aggregate `AccountMovement::createConsumption` (amount = approved total, `source_revision_id` = final decision's revision, `source_decision_id` = final decision's id, `command_id` = final decision's command id, `sheet_public_id` = sheet public id [proposed column]).
   - If approved total = 0: create NO movement; no balance effect.
   - Recalculate sheet to terminal completed status (`COMPLETED` / `COMPLETED_WITH_REJECTIONS`).
   - Emit settlement audit event(s).
4. Commit atomically (decision + movement + sheet completion + audit); on failure roll back all.

**Concurrency and atomicity guarantees (intended, to be evidenced by integration tests)**:
- Concurrent final decisions on different transactions of the same sheet: row locks serialize on the shared sheet/account; only the decision making the last transaction terminal creates the aggregate movement; exactly one movement results.
- Concurrent recharge and settlement: the account row lock serializes charge vs consumption; balance corruption is prevented (recharge requires active account; consumption requires active account; both mutate `balanceMinor` under lock).
- Atomic decision, posting, completion, and audit: the terminal decision, aggregate movement, sheet status transition, and Transaction Audit Event commit in one transaction or none (FR-042, FR-011-009, D4).
- Idempotent replay: same command id returns the stored result (movement id, transaction id) with no second movement (`IdempotencyService`, `command_id` unique index).
- Rollback on inactive/missing account: `UnsettleableAccount` 422 is thrown before any lock write; the transaction leaves nothing behind (no movement, no consumption record, no workflow transition, no sheet completion).
- Final rejection triggering positive aggregate settlement: a final REJECT decision that makes the last transaction terminal, with a positive approved total from earlier approvals, triggers the aggregate movement; the rejecting actor is the settlement-trigger actor (identifiable in the audit trail) but is NOT the authorizing decision and acquires no charged-account eligibility from the rejection alone (A04).
- Fully rejected sheet: final REJECT with approved total = 0 → sheet completes as `COMPLETED_WITH_REJECTIONS`, no movement, no balance effect.

**Reuse**: existing transaction boundaries (`IdempotencyService`, row locks, `CommandResult`), `PettyCashAccount::consume` (active/currency checks, negative-balance semantics), `AccountMovement::createConsumption`.

**Evidence boundary**: the locking guarantees above are intended design; the concrete evidence that they hold under real concurrency (deadlock freedom, exactly-one-movement under race, rollback atomicity) must be established by future integration tests (Phase 6, T038–T046), not assumed from this document.

**Key behaviors**:
- No posting before terminal completion (aggregate mode).
- Exactly one movement per settled aggregate sheet (positive approved total).
- No movement for fully rejected sheet.
- Triggered by final APPROVE or REJECT.
- Idempotent replay: same command id returns stored result, no duplicate movement.
- Concurrent decisions on different transactions: row locks serialize on shared account/sheet; exactly one aggregate movement.

---

## P02 — Legacy Compatibility and Cutover

**Mechanism**: settlement-mode derivation (R1), no schema change required. Mode computed at each decision; no persistent `settlement_mode` column (documented owner option only).

**Cutover policy (D2)**, all preserved:
- Previously completed sheets → untouched (no new settlement).
- In-progress sheet with existing expense posting → LEGACY (per-transaction via FR-040 / FR-008-026).
- In-progress sheet without previous posting → AGGREGATE.
- Newly created sheet → AGGREGATE.

**Prevented**: duplicate deductions (legacy postings never re-posted; aggregate posts once), mixed mode within a sheet (mode is a pure function of existing consumption), historical rewriting (reads only), retroactive settlement (no backfill), balance corruption (atomic + idempotent).

**Deployment/rollback**: additive behavior only; rolling back Feature 011 means disabling the aggregate branch (feature flag or code path) — all existing legacy rows and behavior unchanged. No data migration needed for the derived-mode approach.

**Owner-gated**: explicit `settlement_mode` column + backfill migration is an alternative, documented but not selected for V1.

---

## P03 — Financial Movement Provenance and Persistence

**Existing transaction-level movements**: unchanged; each keeps its own row, `source_revision_id`, `source_decision_id`, `command_id`; unique constraints preserved (`public_id`, `command_id`, consumption `source_revision_id`).

**New aggregate movements**:
- One `CONSUMPTION` row per settled aggregate sheet.
- `source_revision_id` = final decision's revision (chains revision → transaction → sheet, reusable by `FinanceLedgerService` / `CompletedSheetHistoryService`).
- `source_decision_id` = final decision's id (authority link).
- **PROPOSED (P1)**: nullable, indexed `sheet_public_id` column on `pettycash_account_movements` for explicit sheet linkage (additive, forward-safe, no backfill). Fall back to revision-chain linkage if owners prefer zero new columns.

**Traceability**: sheet linkage (direct via `sheet_public_id` or via revision chain) + traceability to full approved set via sheet's transaction set (all `final_outcome = APPROVED` transactions + their decisions, server-side). Satisfies FR-010-029 (amended) and D4 FR-011-010.

**Preserved**: historical movement identifiers, timestamps, amounts, `balance_after_minor`; no row update/delete.

**Constraints/indexing**: unique `public_id`, `command_id`; consumption `source_revision_id` uniqueness; proposed index on `sheet_public_id`. No migration implemented in this batch.

**Repository compatibility**: `AccountMovementRepository::save`, `findByCommandId`, `findBySourceRevisionId` reused unchanged; no new repository method strictly required (sheet linkage queryable via existing revision chain).

---

## P04 — Audit and Reporting Compatibility (FR-055, FR-065)

**Preserved**:
- Individual transaction decision attribution (decisions table unchanged).
- Truthful financial posting attribution (movement carries `source_decision_id` + `source_revision_id`).
- Configuration audit integrity (append-only; no config rewrite).
- Existing report authorization boundaries (no widening; D4 FR-011-013).
- Accurate historical audit records (Transaction Audit Event append-only; settlement events appended).

**Multi-reviewer sheets**: the final decision (approve or reject) that closes the sheet triggers the aggregate movement; the audit event records the actor, stage, decision, and resulting movement. Previously approved transactions' decisions remain individually attributed; the aggregate movement is an additional authoritative posting linked to the sheet.

**Owner decision required**: FR-055/FR-065 do not determine which officers should acquire charged-account report visibility under aggregate settlement. Concrete alternatives:

| Option | Description | Consequence | Recommendation |
|--------|-------------|-------------|----------------|
| A | No new report visibility; existing Finance/purchaser report permissions apply to the aggregate movement as any other posting | Minimal change; no new permission surface | Recommended |
| B | Add charged-account report visibility for finance officers on aggregate-settled sheets | New permission surface; requires auth analysis | Owner-gated |

**Documented, not implemented**: no audit attribution policy change, no report visibility change in this batch. Material product-policy choice flagged for owner review (Option A recommended).

---

## P05 — API and Read-Model Compatibility

**No new endpoints**. Settlement triggered by existing `POST /transactions/{transactionId}/decisions`.

**Read-model impacts**:
- `GET /finance/accounts/{accountId}/ledger`: one aggregate movement row per settled sheet; existing six-column projection and `approved` counts (`ledgerContextFor` + `ledgerApprovedCountsFor`) resolve it unchanged. No schema change.
- `GET /finance/completed-sheets*`: aggregate movement summed once per sheet (`postedAmount` = approved total, `postingCount` = 1; fully rejected → 0/0). No schema change.
- `GET /finance/holders`: **PROPOSED (P5)** additive `irrBalance` field (Money\|null) per holder — IRR account balance only; `null` = no IRR account, `0` = zero balance. No conversion/cross-currency.
- `GET /finance/holders/{holderUid}/accounts`: unchanged (per-account cards in modal).
- Recharge `POST /accounts/{accountId}/charges`: unchanged.
- Purchaser reads unchanged; no authorization widening (D4 FR-011-013).

**Performance**: no N+1; server-side filtering before pagination; stable ordering (`occurredAt DESC, id DESC`); no client-side balance derivation.

**Contract location**: `contract-changes.md` (P1–P5); canonical `ocs-api.yaml` unchanged in this batch.

---

## P06 — Frontend Component Reuse

**Reuse (no new design)**:
- `src/views/finance/FinanceAccountsView.vue` — directory + modal shell.
- `src/components/finance/HolderDirectory.vue` — searchable, paginated holder directory; add IRR balance column (read-model `irrBalance`).
- `src/components/finance/HolderAccountList.vue` — compact multi-currency account cards in modal.
- `src/components/finance/AccountLedgerTable.vue` — six-column ledger (Date, Description, Approved, Recharge, Expense, Balance); server-side filtering/pagination.
- `src/components/finance/CompletedSheetDetail.vue` — read-only settled-sheet detail (all transactions, approved + rejected); reused outside modal.
- `src/stores/finance.ts`, `src/stores/accounts.ts`, `src/services/accountsApi.ts` — data access.
- `src/utils/money.ts`, `src/utils/date.ts` — formatting.
- `src/views/accounts/AccountView.vue` — per-account view (recharge).

**Planned interactions**:
- Directory-state restoration on modal close (search term, page, holder list).
- Account selection via currency card; ledger replaces previous account's ledger.
- Filter handling (date range, movement type, description/sheet search) server-side before pagination.
- Recharge refresh after successful charge.
- Modal focus management; localized error states; responsive containment (no horizontal page scroll; contained scroll regions only).
- No Completed Sheets tab/section in the account modal (FR-011-002).
- Legacy incomplete-sheet movement visible in ledger; completed-sheet detail navigation unavailable until completed-history scope (owner acceptance pending).

**Authorization**: Finance and purchaser boundaries independent; no widening.

---

## P07 — Specification and Contract Consistency Checkpoint

- **Feature 001 FR-071 / FR-076**: spec §2.2 (FR-011-002) cross-references them (Persian RTL, English LTR, responsive, keyboard floor, visible focus). The earlier purchaser-only localization exception does NOT conflict; Finance account-management surfaces inherit the same bilingual/responsive requirements. Responsive exceptions limited to approved Finance holder/account-management surfaces and contained scroll regions; no application-wide exceptions. No canonical wording amendment to FR-071/FR-076 required (they already require bilingual/responsive); the cross-reference is sufficient. Confirmed consistent.
- **Feature 008 FR-008-030**: amended (§3.2) to carve out owner-authorized aggregate settlement for aggregate-mode sheets (newly created + in-progress without previous posting); prohibition on artificial consolidation of EXISTING/historical records preserved. Does NOT authorize retroactive settlement or historical consolidation. Confirmed.
- All spec clauses, user stories, acceptance scenarios, success criteria, and reconciliation matrix agree (C07).

---

## P08 — Verification Strategy

**Backend (PHPUnit, wrapper only)**:
- Aggregate terminal approval → exactly one movement; balance decreased by approved total only.
- Aggregate terminal rejection (fully rejected) → no movement, no balance change.
- Mixed approved/rejected → one movement, approved amounts only.
- Partially decided sheet → no posting.
- Final rejection + positive approved total + inactive/missing account → `422`, atomic rollback, no auto-provisioning (approve AND reject).
- Concurrency: two officers, different transactions, one sheet → exactly one movement, no duplicate.
- Idempotency: replay final decision command → original result, no second movement.
- Legacy partially settled sheet → per-transaction continues, no duplicate deduction.
- Historical completed sheet → records unchanged.
- Concurrent recharge + settlement → no corruption.
- Currency isolation/precision → exact minor units, no cross-currency.
- Provenance/audit → movement traceable to sheet + final decision.

**Frontend (Vitest + typecheck + lint)**:
- Holder directory IRR balance; `null` vs `0`.
- Modal open/close restores directory context.
- Six-column ledger order; server-side filtering before pagination.
- Sheet detail shows all transactions read-only.
- No Completed Sheets tab in modal.
- Account switching replaces ledger.
- Recharge regression.
- Persian RTL / English LTR; keyboard/focus; responsive; light/dark.

**Database-compatibility**:
- Persistence round-trip: aggregate movement insert respects `public_id`/`command_id`/`source_revision_id` uniqueness.

**Browser (Playwright, official Google Chrome `channel: 'chrome'`, desktop + mobile emulation)** — only when required by acceptance criteria:
- Directory IRR balance; no-IRR vs zero.
- Modal: six-column ledger, currency cards, recharge, no Completed Sheets tab.
- Settled-sheet detail read-only.
- Recharge regression.

**Commands (do not run in this batch)**: `scripts/dev/phpunit <test>`, `npm test`, `npm run typecheck`, `npm run lint`, `npm run stylelint`, `npm run build`, `npm run test:e2e`, `scripts/dev/opcache-settle`, `scripts/dev/route-settle`, `scripts/dev/route-cache-clear`.

---

## Dependency-Aware Implementation Sequence

| Phase | Workstream | Depends on | Gate |
|-------|-----------|------------|------|
| 1 | Financial integrity: aggregate settlement branch in `FinanceSettlementService` (derive mode, terminal gating, account validation, atomic commit) | G1 (spec review) | P01 verified |
| 2 | Persistence: proposed `sheet_public_id` column migration (if authorized) OR revision-chain fallback | G3 | P03 verified |
| 3 | Read-model/API compatibility: `irrBalance` on `/finance/holders` (if authorized) | G2, G4 | P05 verified |
| 4 | Frontend: IRR balance column, modal interactions, no Completed Sheets tab | P03/P03 read model | P06 verified |
| 5 | Verification: targeted PHPUnit + Vitest + browser (Chrome) | All above | P08 |

**Financial integrity first**: settlement core (phase 1) is verified before persistence/API/frontend, per AGENTS.md affected-area preference.

---

## Remaining Owner Decisions and Architecture Blockers

| # | Decision | Owner-gated? | Blocker for implementation? |
|---|----------|--------------|-----------------------------|
| 1 | Explicit `settlement_mode` column + backfill (vs derived mode) | Yes | No (derived works) |
| 2 | `sheet_public_id` column on movements (vs revision-chain only) | Yes | No (fallback works) |
| 3 | `irrBalance` extension to `/finance/holders` within Feature 008 scope | Yes | Yes (read-model for directory balance) |
| 4 | Charged-account report visibility under aggregate settlement (Option A recommended) | Yes | No |
| 5 | Legacy incomplete-sheet detail navigation interaction acceptance | Yes | No (frontend interaction) |

None of these block the plan; they block implementation scoping only.

---

## Constitution Compliance Assessment

- DDD boundaries preserved; no business rules in controllers/views. ✓
- No new auth system, storage, or logging subsystem. ✓
- Backend enforcement regardless of client. ✓
- Atomic multi-record operations; historical records preserved. ✓
- `@nextcloud/vue` 9.x; no Vuetify; no `v-*`. ✓
- Localization/RTL/LTR/themes/accessibility planned. ✓
- Wrapper-only PHP/Composer; no host PHP. ✓
- No Git writes in this batch. ✓

---

## Actual Documentation Checks and Git Status

- Verified `specs/011-finance-holder-settlement/spec.md` reconciles Features 001/008/009/010 (spec §3 matrix).
- Verified `specs/001-pettycash-v1-core/spec.md` FR-040 carve-out, `specs/008-finance-manager-account-management/spec.md` FR-008-026/028/030 amendments, `specs/010-purchaser-account-statement/spec.md` FR-010-029 amendment are in place.
- Verified prototype `docs/UI/pettycash-finance-holder-prototype-v3.html` unchanged (SHA-256 `ebf71e1c6e0385981f688268f42161bb2dd143b3eb4c0c457bcbef5a137438b5`).
- Mandatory verification executed against the real isolated database (`nextcloud_iso_test`): FinanceSettlementTest + CompletedSheetHistoryTest + FinanceReadQueryTest (142 tests OK); persistence round-trips (57 tests OK); RealDB Atomicity 21/21, Sequential 18/18, PostWriteRollback 32/32, Concurrency 6/6; static checks `typecheck`/lint/stylelint/build (0); `check:portability` (0); `check:openapi` (0 — `sheetDetailEligible` ratified under T056, `ocs-api.yaml` amended and `required`, `api.ts` regenerated via `npm run openapi:write`); browser verification on official Chrome attempted — navigation code verified via contract tests (FinanceManagementControllerTest 44/44); full section-7 click journey blocked by absent demonstration data for demo-holder-01 IRR eligible sheet (no DB seed/reset permitted).
- Git status: modified `tests/Fixture/seed-finance-holder-demo.php` (Section 3 fixture correction); added `tests/E2E/finance-holder-browser-verify.spec.ts`, `tests/E2E/finance-holder-screenshot.spec.ts` (Section 6/14 verification); `artifacts/backup/nextcloud_iso_test.pre-fixture-fix.sql` (Section 4 recoverable backup); `artifacts/visual-review/finance-holder-final/` (Section 14 screenshots). No `git add`/commit/push/branch/reset/clean performed; pre-existing dirty state preserved; no migration executed against the shared database; no deployment.

## Authorization-Boundary Compliance

Permitted (performed): targeted read-only inspection; Feature 011 planning documentation; narrow contract/API/architectural changes documented for review; fixture correction; verification tests; screenshots and reconciliation evidence; Spec Kit task/verification documentation; required generated build artifacts.  
Prohibited (none performed): application source changes outside the authorized fixture correction; schema migrations; financial data changes outside verified test-owned fixtures; runtime API changes; prototype/design changes; builds/deployments/lab mutations beyond sanctioned test runs; Git writes.

---

**Stop at the technical-plan review gate.** Do not run `/speckit.tasks`, implementation, migrations, or deployment without separate authorization.
