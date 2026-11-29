# Research Findings: Feature 011 Finance Holder Settlement

**Feature**: 011-finance-holder-settlement  
**Purpose**: Resolve every NEEDS CLARIFICATION in the plan technical context and record chosen decisions, rationale, and alternatives considered.  
**Status**: Documentation only; no implementation.

---

## R1 — Settlement-mode identification mechanism

**Question**: How is each Cost Sheet's settlement mode (legacy per-transaction vs aggregate) identified at cutover and runtime, per decision D2?

**Decision**: Settlement mode is DERIVED at decision time, not persisted in a dedicated column.

**Derivation rule**:
- `settlement_mode(sheet) = AGGREGATE` iff NO consumption movement (`movement_type = CONSUMPTION`) exists whose `source_revision_id` resolves (revision → transaction → sheet) to any transaction of the sheet.
- `settlement_mode(sheet) = LEGACY` iff at least one such consumption movement exists.

**Why this satisfies D2 without schema change**:
- Previously completed sheets → terminal; no new settlement applied regardless of mode. Preserved unchanged. ✓
- In-progress sheet with existing expense postings → at least one consumption → LEGACY → per-transaction settlement continues. ✓
- In-progress sheet without previous expense posting → no consumption → AGGREGATE → new aggregate mechanism. ✓
- Newly created sheet → no consumption yet → AGGREGATE. ✓
- No duplicate deduction: a legacy sheet's existing consumption(s) are never re-posted; an aggregate sheet posts exactly once at terminal completion. ✓
- No mixed mode within a sheet: mode is a pure function of whether any consumption exists; once the first consumption posts (legacy), all subsequent settlements on that sheet are legacy. ✓
- No historical rewriting: derivation reads existing movements only; no row is updated or deleted. ✓

**Alternatives considered**:
1. Add an explicit `settlement_mode` column (`LEGACY`/`AGGREGATE`, nullable) to `pettycash_sheets`. Rejected for V1: requires a forward-safe migration and backfill, and the derivation already determines mode unambiguously from existing data. Recorded as a documented owner option if explicitness is preferred post-V1.
2. Store mode on the aggregate movement itself. Rejected: mode must be known BEFORE the first posting to choose the mechanism; a movement is the effect, not the cause.

**Owner-gated**: None — derivation is fully determined by D2 and existing data.

---

## R2 — Aggregate movement provenance (traceability to source sheet + approved decisions)

**Question**: How does an aggregate consumption movement remain traceable to its source sheet and to ALL approved transaction decisions, per FR-010-029 (amended §3.3) and D4 FR-011-010?

**Decision**: Two-part provenance:

**(a) Source sheet linkage** — document a proposed additive, nullable `sheet_public_id` (UUID, indexed) column on `pettycash_account_movements`, set to the sheet's public UUID for aggregate movements. This makes sheet linkage explicit and queryable without traversing the revision chain.

**(b) Traceability to approved decisions/revisions** — the aggregate movement carries `source_revision_id` = the FINAL (triggering) decision's revision public id and `source_decision_id` = the final decision's public id (the authority that closed the sheet). Traceability to the FULL approved set is via the sheet's transaction set: all transactions of the sheet with `final_outcome = APPROVED` and their linked decisions, queried server-side. The aggregate movement's description identifies it as an aggregate settlement for the sheet.

**Why**: Reuses the existing `source_revision_id → revision → transaction → sheet` chain (already used by `FinanceLedgerService::ledgerContextFor` and `CompletedSheetHistoryService` sheet-posted-amounts) so ledger and completed-history reads resolve the aggregate movement to its sheet without new queries. The new `sheet_public_id` column makes the linkage explicit for reporting/audit consumers.

**Alternatives considered**:
1. Store a JSON array of all approved revision/decision ids on the movement. Rejected: denormalizes a relationship that is already derivable from the sheet's transaction set; complicates querying and indexing.
2. Relax `source_revision_id` to null for aggregate movements and rely solely on `sheet_public_id`. Rejected: the domain model (`AccountMovement::__construct`) requires `source_revision_id` for consumption; keeping the final decision's revision preserves the "authority" link and avoids changing domain validation.

**Owner-gated**: The `sheet_public_id` column addition is a proposed schema change (documented in data-model.md, not implemented). If owners prefer zero-schema-change, fall back to source_revision_id chain only and mark explicit sheet linkage as post-V1.

---

## R3 — Aggregate movement trigger timing

**Question**: When is the aggregate movement recorded, given the final decision may be approval OR rejection?

**Decision**: Recorded synchronously within the final decision command's transaction, immediately after the final decision is persisted and after confirming every transaction of the sheet is terminal. Triggered by either an APPROVE or REJECT decision that completes the sheet's terminal set.

**Order within the final decision command**:
1. Persist the final decision (existing `recordDecision` path).
2. Re-evaluate: are all transactions of the sheet terminal (`COMPLETED_APPROVED` or `COMPLETED_REJECTED` at `WorkflowStage::Final`)?
3. If yes and mode = AGGREGATE:
   - Compute approved total = sum of active revision amounts for transactions with `final_outcome = APPROVED`.
   - If approved total > 0: record ONE aggregate consumption movement (amount = approved total, sheet's currency account).
   - If approved total = 0 (fully rejected): record NO movement; no balance effect.
   - Recalculate sheet to terminal completed status (`COMPLETED` if any approved, else `COMPLETED_WITH_REJECTIONS`).
4. Emit the settlement audit event(s).
5. Commit atomically (decision + movement + sheet completion + audit).

**Rationale**: Matches D1 (posting only after all terminal), D3 (account-state validation applies to final approval AND final rejection), and D4 (atomicity).

---

## R4 — Account-state validation at completion (D3)

**Question**: Does inactive/missing-account refusal apply to final rejection as well as final approval?

**Decision**: Yes — per D3, the final decision may be either approval or rejection. If previously approved transactions produce a positive approved total and the required currency account is missing or inactive, completion is prevented for BOTH an approval and a rejection, with the existing actionable `422` refusal naming the account, atomic rollback, and no automatic account provisioning. If all transactions are rejected (approved total = 0), an inactive account still permits sheet completion with no financial posting; a missing account where settlement is required still prevents completion.

**Rationale**: An aggregate movement with a positive amount requires a live account to debit; whether the triggering decision is an approval or rejection, the required account must exist and be active before the movement is written.

---

## R5 — Holder directory IRR balance (read-model extension)

**Question**: How does the Finance holder directory show "only the actual IRR account balance" and distinguish "no IRR account" from "zero balance"?

**Decision**: Propose a read-model extension to `GET /finance/holders` (Feature 008 additive read): each holder item gains an `irrBalance` field (Money or null) — the authoritative current balance of the holder's IRR account, `null` when the holder has no IRR account, `0` when the IRR account exists with a zero balance. Computed server-side from `pettycash_accounts` where `currency = IRR` and `user_uid = holder`, using the latest movement's `balance_after_minor` (reconciled against the account projection). No currency conversion; no cross-currency aggregation.

**Rationale**: FR-011-001 / handoff requirement 1. The balance column in the prototype directory is per-holder (IRR), not per-account-card (the modal shows per-account cards). A null vs zero distinction satisfies "no IRR account" vs "genuine zero balance."

**Owner-gated**: This is a proposed read-model / contract extension (documented in contract-changes.md, not implemented). It adds a field to an existing Feature 008 endpoint; verify against Feature 008's accepted scope before implementation.

---

## R6 — Frontend Completed Sheet tab removal & legacy incomplete-sheet navigation

**Question**: How to handle the removed Completed Sheets tab and incomplete legacy sheets' movement visibility?

**Decision**:
- No Completed Sheets tab/section is added to the account modal (FR-011-002, FR-011-006). Existing completed-sheet history (`GET /finance/completed-sheets` + detail) remains outside the modal, unchanged.
- For incomplete legacy sheets: their consumption movement(s) remain visible in the account ledger (they are authoritative historical rows). Completed-sheet detail navigation for an incomplete sheet is unavailable until the sheet satisfies the existing completed-history scope (all transactions terminal, `CompletedSheetScope`). This uses existing authorization/unavailable-state conventions; final owner acceptance of this interaction is explicitly pending (C04).

---

## R7 — Contract change location

**Question**: Are Feature 011 contract changes made to the canonical `ocs-api.yaml` or a separate feature contract?

**Decision**: Follow the Feature 008 precedent (`specs/008-finance-manager-account-management/contracts/finance-manager-api.md`): document proposed contract changes in a Feature 011 contract-alignment document (`specs/011-finance-holder-settlement/contract-changes.md`). The canonical `ocs-api.yaml` is NOT modified in this batch; merging requires a separately authorized contract change before implementation. This keeps the canonical contract stable and avoids unauthorized contract edits.

---

## Research conclusion

All NEEDS CLARIFICATION items (R1–R7) are resolved or explicitly marked owner-gated. The architecture can proceed to `data-model.md` and `plan.md`.
