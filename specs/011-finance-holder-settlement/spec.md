# Feature Specification: Finance Holder Account Settlement

**Feature Branch**: `011-finance-holder-settlement`

**Created**: 2026-11-29

**Status**: Finalized for specification review — documentation only; no plan, tasks, or implementation authorized in this batch.

**Input**: Owner-approved design reference `docs/UI/pettycash-finance-holder-prototype-v3.html` (v3); `OPENCODE_FINANCE_HOLDER_HANDOFF.md`; explicit product-owner decisions D1–D4. Follow-on to Feature 008, reusing lessons from Feature 010.

---

## 1. Approved design reference

| Item | Value |
|------|-------|
| Repository-relative path | `docs/UI/pettycash-finance-holder-prototype-v3.html` |
| SHA-256 | `ebf71e1c6e0385981f688268f42161bb2dd143b3eb4c0c457bcbef5a137438b5` |
| Hash verification | `sha256sum` byte match confirmed (source hash equals working-tree hash); prototype unchanged |
| Git tracking state | `docs/UI/` is untracked (`?? docs/UI/`); no `git add`/commit performed |
| Nature of artifact | Independent interactive demo with fictional data and simulated browser-only recharge; not production code |

**Reference conformance checks performed (read-only):**
- Ledger table presents exactly six columns in order: Date (`تاریخ ثبت مالی`), Description (`شرح`), Approved (`تأییدشده`), Recharge (`شارژ`), Expense (`هزینه`), Balance (`مانده`) — `docs/UI/pettycash-finance-holder-prototype-v3.html:243`.
- No "Completed Sheets" tab or section exists anywhere in the account modal or directory.
- Sheet-level aggregate settlement rule is stated in the demo note: a sheet enters account circulation only after final determination of every transaction, and the sum of approved amounts is recorded as one aggregate financial posting; rejected amounts do not contribute; if all transactions are rejected, no financial posting is created — `docs/UI/pettycash-finance-holder-prototype-v3.html:249,264`.
- Settled-sheet detail shows ALL transactions including approved and rejected items, with Cost Center / Senior / Finance decisions — `docs/UI/pettycash-finance-holder-prototype-v3.html:259-262`.

Approval of this reference is not acceptance of production implementation and does not close any Feature 008 or Feature 010 visual gate.

---

## 2. Owner-approved requirements (FR-011-*)

### 2.1 Holder directory

- **FR-011-001**: The Finance Manager page MUST keep the searchable, paginated holder directory as its main view. The balance column MUST show only the actual IRR account balance. A holder with no IRR account MUST be distinguished from a genuine zero balance ("حساب ریالی ندارد" / no IRR account). No currency conversion and no cross-currency aggregation. Existing account-status information and Finance Manager role scope MUST be preserved. (Source: handoff requirement 1; D1.)

### 2.2 Account-details modal

- **FR-011-002**: Clicking the holder name or row MUST open a large account-details modal following v3 layout/interaction: compact selectable currency account cards, account-specific ledger, filters, and the existing authorized recharge action. Closing the modal MUST restore the directory context. The UI MUST support Persian RTL and English LTR and be responsive. No separate Completed Sheets tab or section MUST be added to this modal. Existing independent completed-sheet history functionality MUST be preserved. (Source: handoff requirement 2.) These surfaces follow Feature 001 FR-071 and FR-076 (Persian RTL, English LTR, responsive desktop/mobile, keyboard floor, visible focus); responsive exceptions are limited to the approved Finance holder and account-management surfaces and contained scroll regions, with no application-wide exceptions.

### 2.3 Unified account ledger

- **FR-011-003**: The ledger MUST preserve the six Finance columns (Date, Description, Approved, Recharge, Expense, Balance), authoritative timestamps, signed/owed-to-holder balance semantics per existing Finance rules, actual historical balances, and stable ordering. Server-side filtering (date range, movement type, description/sheet search) MUST happen before pagination. Balances MUST NOT be computed from a filtered page. (Source: handoff requirement 3; aligns with FR-008-013 to FR-008-024.)

### 2.4 Sheet-level aggregate financial settlement (D1)

- **FR-011-004**: No expense posting and no account-balance deduction for a sheet until EVERY transaction belonging to the sheet has reached a terminal final approval or rejection. Return for Correction and pending are non-terminal. **This clause governs sheets in aggregate settlement mode (newly created sheets, and in-progress sheets without a previous financial expense posting per FR-011-007); legacy in-progress sheets that already have a recorded financial expense posting settle per-transaction under Feature 001 FR-040 / Feature 008 FR-008-026 and are not subject to this aggregate rule.** Once all transactions have terminal outcomes, exactly one authoritative aggregate expense movement for the sheet MUST be created, equal to the sum of approved transaction amounts, in the sheet's applicable account/currency. Rejected transaction amounts MUST NOT contribute to the posted sum and MUST NOT affect the balance. This MUST NOT be implemented as a visual grouping of previously posted transaction movements or by merely hiding partial postings. A fully rejected sheet produces no zero-amount expense movement and no balance effect. Opening a settled sheet from the financial ledger MUST display ALL its transactions, including approved and rejected transactions. (Source: handoff requirement 4; D1.)

### 2.5 Settled-sheet read-only detail

- **FR-011-005**: Clicking a settled sheet's ledger row MUST open read-only details of ALL its transactions, including approved and rejected items, with existing authorized decisions/evidence. Existing completed-sheet scope and details services/components MUST be reused where suitable. No new broader read permission is approved. (Source: handoff requirement 5; aligns with FR-009-039.)

### 2.6 Fully rejected sheet and recharge

- **FR-011-006**: A fully rejected sheet MUST remain accessible through the existing completed-sheet history, with no zero-amount expense movement and no effect on balance. No separate history tab MUST be created inside the account modal. Recharge semantics MUST remain unchanged. (Source: handoff requirement 6.)

### 2.7 Cutover and legacy settlement mode (D2)

- **FR-011-007**: Settlement mode is determined per sheet at cutover:
  - Previously completed sheets: all existing financial records are preserved unchanged; no settlement mode change.
  - In-progress sheets with any previously recorded financial expense posting: settlement continues and completes using the legacy per-transaction mechanism.
  - In-progress sheets without any previous financial expense posting: the new aggregate settlement mechanism applies.
  - Newly created sheets: the new aggregate settlement mechanism applies.
  Duplicate deductions, mixed settlement behavior within a single sheet, and historical balance corruption MUST be prevented. Historical financial movements MUST NOT be rewritten, consolidated, deleted, or retroactively replaced. The technical mechanism for identifying and preserving settlement mode is deferred to the planning phase. (D2.)

### 2.8 Inactive or missing account at completion (D3)

- **FR-011-008**: This clause governs sheets in aggregate settlement mode; legacy-mode account validation remains unchanged per Feature 001 FR-040. At sheet completion, the currency account's active state governs settlement:
  - Active account with a positive approved total: perform aggregate settlement.
  - Inactive account with a positive approved total: the final decision — whether approval or rejection — MUST NOT complete until the account issue is resolved; no inconsistent partially completed state results.
  - Inactive account with all transactions rejected: sheet completion is allowed without any financial posting.
  - Missing account where financial settlement is required: completion and settlement are prevented without automatically creating an account.
  The final decision, sheet completion, and required financial posting MUST NOT produce an inconsistent partially completed state. (D3.)

### 2.9 Financial integrity invariants (D4)

- **FR-011-009**: The terminal decision, sheet completion, and required aggregate posting MUST complete atomically, or the prior valid state is left intact. Idempotency and duplicate-posting prevention MUST hold, including for concurrent requests and retries. (D4; preserves FR-042.)
- **FR-011-010**: An aggregate movement MUST be traceable to its source sheet and to the approved transaction decisions that produced it, preserving server-side transaction-level audit traceability. (D4.)
- **FR-011-011**: Historical financial movements and historical balances MUST be preserved; no double deduction, no consolidation of existing records, no retroactive replacement. (D4; preserves FR-008-021 and FR-008-029.)
- **FR-011-012**: Exact currency precision and account-level currency isolation MUST be maintained; no cross-currency aggregation. (D4.)
- **FR-011-013**: Independent purchaser and Finance Manager authorization boundaries MUST be enforced independently; no permission is widened by this feature. (D4.)
- **FR-011-014**: Authoritative financial movements MUST be presented consistently in both purchaser and Finance Manager account statements, within their respective permissions. (D4.)

---

## 3. Cross-spec requirements reconciliation

The owner-approved aggregate settlement rule (FR-011-004) reconciles with existing per-transaction settlement clauses as follows. Dispositions are definitive per decisions D1–D4; no conflicting clause is left silently unresolved.

| Existing clause | Existing wording (summary) | Disposition per D1–D4 | Amendment made |
|-----------------|----------------------------|-----------------------|----------------|
| 001 FR-040 | Final finance approval records one consumption movement per transaction and decreases the account balance by the approved amount. | **Superseded for NEW sheet settlement** by FR-011-004 (deferred, per-sheet aggregate posting). Remains in force for non-sheet paths and for LEGACY in-progress sheets with existing postings (D2 legacy exception). | Amended: legacy-settlement carve-out added (see §3.1). |
| 008 FR-008-026 | A final Finance approval of an eligible transaction MAY create its financial consumption posting immediately. | **Superseded for new sheets** (settlement deferred until all transactions terminal). Remains for legacy in-progress sheets with existing postings (D2). | Amended: legacy exception noted (see §3.2). |
| 008 FR-008-028 | Transactions of one Cost Sheet MAY be financially posted at different times, with unrelated movements between them. | **Superseded for new sheets** (all transactions terminal before any sheet posting). Remains for legacy in-progress sheets (D2). | Amended: legacy exception noted (see §3.2). |
| 008 FR-008-030 | MUST NOT require or introduce deferred settlement, batch settlement, retroactive settlement, or artificial consolidation of movements. | **Amended**: carved out to permit the owner-authorized deferred, per-sheet aggregate settlement for new sheets, while PRESERVING the prohibition against artificial consolidation of EXISTING/historical financial records. | Amended: carve-out added (see §3.2). |
| 010 FR-010-029 | Movement-to-sheet association comes from the movement's authoritative recorded provenance (transaction revision it settled, and that transaction's Cost Sheet), resolved server-side. | **Amended**: the aggregate movement records its sheet linkage PLUS traceability to the source transaction decisions/revisions; server-side provenance is preserved and extended, not replaced. | Amended: aggregate provenance clause added (see §3.3). |
| 010 FR-010-030 | Movements of the same Cost Sheet MUST each keep their own row and their own link to that sheet. | **Preserved**: the aggregate movement is one row linked to its sheet; legacy per-transaction movements each keep their own row and link; no existing movements are merged or consolidated. | No change (restated in reconciliation). |
| 008 FR-008-021 | Every authoritative movement preserved with its own timestamp and resulting balance; no collapse destroying balance accuracy. | **Preserved invariant**. | No change. |
| 008 FR-008-029 | Every authoritative movement and its resulting historical balance MUST be preserved. | **Preserved invariant**. | No change. |
| 001 FR-041 | Pending or finance-rejected transactions MUST NOT affect the actual petty-cash balance. | **Preserved invariant**. | No change. |
| 001 FR-042 | Recording a decision, workflow change, revision, and final consumption complete atomically or leave prior state intact; idempotent on command id. | **Preserved invariant**; applies to the single aggregate posting. | No change. |
| 009 FR-009-039 | Completed sheets with terminal transaction lifecycles remain accessible read-only; Finance MUST NOT re-settle or modify final outcomes. | **Preserved invariant**. | No change. |

### 3.1 Amendment to 001 FR-040 (legacy settlement carve-out)

Appended to FR-040: For sheets governed by Feature 011 aggregate settlement (newly created sheets, and in-progress sheets without any previous financial expense posting), the consumption movement is created once per sheet as an aggregate movement equal to the sum of approved amounts after every transaction reaches a terminal outcome, rather than per-transaction at each final approval. In-progress sheets that already have a recorded financial expense posting continue settlement under the legacy per-transaction mechanism of this clause (Feature 011 D2). No historical financial movement is rewritten, consolidated, deleted, or retroactively replaced.

### 3.2 Amendment to 008 FR-008-026, FR-008-028, FR-008-030 (legacy exception and carve-out)

Appended to FR-008-026 and FR-008-028: these per-transaction/immediate-posting permissions remain in force for LEGACY in-progress sheets that already have a recorded financial expense posting (Feature 011 D2). For new sheets and in-progress sheets without any previous posting, settlement follows Feature 011 aggregate settlement (FR-011-004).

Appended to FR-008-030: the prohibition on deferred/batch/retroactive settlement and artificial consolidation does not apply to the owner-authorized per-sheet aggregate settlement for new sheets under Feature 011. The prohibition on artificial consolidation of EXISTING/historical financial records remains in force unchanged.

### 3.3 Amendment to 010 FR-010-029 (aggregate sheet-level provenance)

Amended: an expense movement created under Feature 011 aggregate settlement records (a) its source Cost Sheet linkage and (b) traceability to the approved transaction decisions/revisions that produced it, resolved server-side. Transaction-level audit traceability is preserved; the association is not inferred on the client and is not derived from a sheet's descriptive account reference.

### 3.4 Legacy ledger rows and completed-sheet access

All authoritative legacy financial movements are preserved, including movements belonging to sheets that have not yet reached terminal completion; they remain visible in the account ledger and are not consolidated or hidden.

Finance completed-sheet authorization is not extended by Feature 011. Proposed safe behavior: an incomplete legacy sheet's movement remains visible in its account ledger, but completed-sheet detail navigation is unavailable until the sheet satisfies the existing completed-history scope (every transaction terminal under Feature 008 FR-008-027 / FR-008-032). This uses the existing authorization and unavailable-state conventions.

This navigation-availability behavior may require a new product decision and is reported here for owner review rather than assumed.

---

## 4. Dependencies on Features 001, 008, 009, 010

- **Feature 001 (`specs/001-pettycash-v1-core`)**: FR-040 (consumption movement; amended per §3.1), FR-041 (pending/rejected do not affect balance; preserved), FR-042 (atomicity + idempotency; preserved); applicable account-activation, audit, ownership, and settlement clarifications; canonical contract `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`.
- **Feature 008 (`specs/008-finance-manager-account-management`)**: FR-008-013–031 (holder directory, six-column ledger, completed Cost Sheet lifecycle), FR-008-026/028/030 (amended per §3.2), FR-008-032–037 (completed-sheet history/detail/evidence), FR-008-046 (recharge does not redefine financial write semantics). Current Finance read routes: `GET /finance/holders`, `GET /finance/holders/{holderUid}/accounts`, `GET /finance/accounts/{accountId}/ledger`, plus existing completed-sheet detail route. Existing recharge path: `POST /accounts/{accountId}/charges`.
- **Feature 009 (`specs/009-finance-manager-expense-review`)**: FR-009-039 (completed-sheet read-only review; Finance MAY read authorized transaction info/evidence/decision history, MUST NOT re-settle or modify final outcomes; preserved). Reused by FR-011-005.
- **Feature 010 (`specs/010-purchaser-account-statement`)**: FR-010-003, FR-010-016, FR-010-019, FR-010-023, FR-010-029/030 (amended per §3.3, preserved per matrix), FR-010-031–035 (presentation, filtering, purchaser statements). Existing 010 tasks or owner acceptance gates are not assumed complete.

### 4.1 Audit and reporting planning dependencies (FR-055, FR-065)

Feature 001 FR-055 (audit visibility and export) and FR-065 (reports) create a planning dependency for Feature 011. Aggregate settlement must preserve transaction-level decision attribution, authoritative financial posting attribution, configuration audit integrity, and existing reporting authorization semantics. The plan must assess multi-reviewer sheets and downstream audit and reporting consumers. No new audit attribution policy is selected and no report visibility is changed in this documentation batch. Any material product-policy choice arising from this dependency is flagged for owner review.

**Authorization note**: Finance and purchaser authorization remain independently enforced. No new permissions, no schema choice, no migration, no historical rewriting, and no cross-feature scope expansion are authorized in this batch.

---

## 5. User scenarios & testing (acceptance scenarios)

### User Story 1 - View the Finance Manager holder directory (Priority: P1)

**Why this priority**: The holder directory is the primary Finance Manager surface; the IRR-only balance column and the no-IRR-account vs zero-balance distinction are visible approved behaviors.

**Independent Test**: Load the Finance Manager holder page; search and page through holders; confirm the balance column shows only the IRR account balance and that holders without an IRR account are labelled distinctly from zero-balance holders.

**Acceptance Scenarios**:

1. **Given** a holder with an active IRR account, **When** the directory is rendered, **Then** the balance column shows that holder's actual IRR balance and no converted or aggregated value.
2. **Given** a holder with no IRR account, **When** the directory is rendered, **Then** the balance column distinguishes "no IRR account" from a zero balance.
3. **Given** search text and a page boundary, **When** the directory is requested, **Then** results are filtered and paginated server-side and only IRR balances are shown.

### User Story 2 - Open holder account details and inspect the ledger (Priority: P1)

**Why this priority**: The account-details modal and six-column ledger are the core Finance workflow carried forward from Feature 008.

**Independent Test**: Open a holder's modal, select each currency card, and confirm the ledger shows Date/Description/Approved/Recharge/Expense/Balance with authoritative balances and server-side filters before pagination.

**Acceptance Scenarios**:

1. **Given** a holder with multiple currency accounts, **When** the modal opens, **Then** compact selectable currency cards are shown and selecting one loads that account's ledger.
2. **Given** a selected account with historical movements, **When** the ledger renders, **Then** exactly six columns appear in order and balances are authoritative historical values, not recomputed from the visible page.
3. **Given** date-range, movement-type, and description/sheet filters, **When** filters are applied, **Then** filtering occurs server-side before pagination and the Approved column shows `approved of total` for sheet movements and N/A for recharges.
4. **Given** an open account-details modal, **When** the modal is closed, **Then** the directory context is restored (search term, page, and holder list state). (FR-011-002.)
5. **Given** multiple selectable currency account cards, **When** a different account card is selected, **Then** that account's ledger loads and replaces the previously selected account's ledger. (FR-011-002.)
6. **Given** the account-details modal, **Then** it contains no separate Completed Sheets tab or section; completed-sheet history remains available only through the existing completed-sheet history functionality outside the modal. (FR-011-002.)

### User Story 3 - Sheet-level aggregate settlement (Priority: P1)

**Why this priority**: This is the owner-approved change to financial settlement; it must be testable as terminal-outcome-gated, single aggregate posting, rejected-amounts-excluded, with no duplicate posting under concurrency.

**Independent Test**: Drive sheets through terminal decisions for every transaction and confirm exactly one aggregate expense movement equal to the sum of approved amounts posts; confirm a partially-decided sheet posts nothing; confirm a fully rejected sheet posts nothing and changes no balance; confirm concurrent/repeated completion requests produce no duplicate posting.

**Acceptance Scenarios**:

1. **Given** an aggregate-mode sheet whose transactions all have terminal approve/reject outcomes with a positive approved total, **When** the last transaction reaches a terminal outcome, **Then** exactly one aggregate expense movement is created for the sheet equal to the sum of approved amounts, in the sheet's account/currency, and the account balance decreases by that amount only. The all-rejected case produces no movement (scenario 3). (Required scenario 2.)
2. **Given** a sheet with at least one pending or Return-for-Correction transaction, **When** settlement is evaluated, **Then** no expense posting and no balance deduction occur for the sheet. (Required scenario 1.)
3. **Given** a sheet whose every transaction is rejected, **When** settlement is evaluated, **Then** no zero-amount expense movement is created and the account balance is unchanged; the sheet remains available through completed-sheet history. (Required scenario 4.)
4. **Given** approved and rejected transactions on an aggregate-mode sheet, **When** the aggregate movement is created, **Then** exactly one movement is created containing only approved amounts; rejected amounts do not contribute to the posted sum. (Required scenario 3.)
5. **Given** concurrent or repeated completion requests for the same terminal sheet, **When** settlement is evaluated, **Then** exactly one aggregate expense movement is created; no duplicate posting results. (Required scenario 5.)

### User Story 4 - Settled-sheet read-only detail and rejected-sheet history (Priority: P2)

**Why this priority**: Completes the closed loop between the ledger, sheet detail, and completed-sheet history without adding new permissions.

**Independent Test**: Open a settled sheet's ledger row detail and confirm all transactions (approved + rejected) are shown read-only; confirm a fully rejected sheet appears in completed-sheet history with no balance effect.

**Acceptance Scenarios**:

1. **Given** a settled sheet, **When** its ledger row is clicked, **Then** read-only details of ALL transactions including approved and rejected items are shown with existing decisions/evidence.
2. **Given** a fully rejected sheet, **When** completed-sheet history is consulted, **Then** the sheet is listed with no posted amount and no balance effect.

### User Story 5 - Recharge unchanged (Priority: P3)

**Why this priority**: Confirms the approved requirement that recharge semantics are untouched.

**Independent Test**: Recharge an active account and confirm the existing flow, idempotency, and balance update behavior are unchanged.

**Acceptance Scenarios**:

1. **Given** an active holder account, **When** a recharge is submitted through the existing flow, **Then** it follows the existing authorized recharge path and behaves as under Feature 008 (FR-008-039 to FR-008-046).

### User Story 6 - Cutover and legacy settlement compatibility (Priority: P1)

**Why this priority**: D2 explicitly approves the transition policy; legacy and new settlement must coexist without duplicate deductions or historical corruption.

**Independent Test**: Exercise each cutover class (previously completed sheet, in-progress sheet with existing posting, in-progress sheet without posting, newly created sheet) and confirm the correct settlement mechanism applies with no duplicate deductions and unchanged historical records.

**Acceptance Scenarios**:

1. **Given** a previously completed sheet, **When** settlement is evaluated, **Then** all existing financial records are preserved unchanged and no new settlement is applied. (Required scenario 8.)
2. **Given** an in-progress sheet that already has a recorded financial expense posting, **When** its remaining transactions reach terminal outcomes, **Then** settlement completes using the legacy per-transaction mechanism with no duplicate deductions. (Required scenario 7.)
3. **Given** an in-progress sheet without any previous financial expense posting, **When** all its transactions reach terminal outcomes, **Then** the new aggregate settlement mechanism applies. (Required scenario 7.)
4. **Given** a newly created sheet, **When** all its transactions reach terminal outcomes, **Then** the new aggregate settlement mechanism applies. (Required scenario 2.)
5. **Given** any sheet under settlement, **When** settlement completes, **Then** no historical financial movement is rewritten, consolidated, deleted, or retroactively replaced, and no mixed settlement behavior occurs within a single sheet.

### User Story 7 - Inactive or missing account at completion (Priority: P1)

**Why this priority**: D3 explicitly approves the account-state policy; completion and posting must not produce an inconsistent partially completed state.

**Independent Test**: Drive sheets to completion with active/inactive/missing currency accounts and confirm each D3 outcome.

**Acceptance Scenarios**:

1. **Given** an active account with a positive approved total, **When** all transactions reach terminal outcomes, **Then** aggregate settlement is performed. (Required scenario 6.)
2. **Given** an inactive account with a positive approved total, **When** the final decision is attempted, **Then** completion is prevented until the account issue is resolved; no inconsistent partially completed state results. (Required scenario 6.)
3. **Given** an inactive account with all transactions rejected, **When** sheet completion is attempted, **Then** completion is allowed without any financial posting. (Required scenario 6.)
4. **Given** previously approved transactions produce a positive aggregate total, the final transaction is rejected, and the required currency account is inactive, **When** the final rejection is attempted, **Then** completion is prevented with an actionable `422` naming the inactive account, no financial posting occurs, and no inconsistent partially completed state results. (Required scenario 6.)
5. **Given** a missing account where financial settlement is required, **When** completion is attempted, **Then** completion and settlement are prevented without automatically creating an account. (Required scenario 6.)

### User Story 8 - Statement consistency and authorization boundaries (Priority: P2)

**Why this priority**: D4 requires consistent authoritative presentation across purchaser and Finance Manager statements within independent authorization boundaries.

**Independent Test**: Confirm the same aggregate movement is represented consistently in purchaser and Finance Manager statements within each role's permissions, and that no cross-currency aggregation occurs.

**Acceptance Scenarios**:

1. **Given** a settled sheet with an aggregate expense movement, **When** the purchaser statement and the Finance Manager ledger are each viewed within their respective permissions, **Then** the movement is presented consistently as the same authoritative financial movement. (Required scenario 9.)
2. **Given** movements in different currencies, **When** statements are rendered, **Then** no cross-currency aggregation is performed and each movement retains its account-level currency. (Required scenario 9.)
3. **Given** a sheet the caller is not authorized to view, **When** the statement is rendered, **Then** the purchaser/Finance authorization boundary is enforced and no unauthorized sheet information is disclosed.

### User Story 9 - Financial integrity invariants (Priority: P1)

**Why this priority**: D4's invariants (atomicity, idempotency, traceability, preservation, precision/isolation) are mandatory for financial integrity.

**Independent Test**: Verify atomic completion, idempotent retries, traceability from aggregate movement to source sheet/decisions, and preservation of historical movements/balances.

**Acceptance Scenarios**:

1. **Given** a terminal sheet, **When** the terminal decision, sheet completion, and aggregate posting are attempted, **Then** they complete atomically or leave the prior valid state intact. (Required scenario 5, 9 partial.)
2. **Given** a retry of a completion request with the same command id, **When** settlement is re-evaluated, **Then** the original result is returned and no duplicate expense posting occurs. (Required scenario 5.)
3. **Given** an aggregate expense movement, **When** its provenance is inspected, **Then** it is traceable to its source sheet and to the approved transaction decisions that produced it. (Required scenario 9 partial.)
4. **Given** historical financial movements and balances, **When** settlement completes, **Then** they are preserved unchanged with no double deduction and no consolidation. (Required scenario 8 partial.)

---

## 6. Key entities (include if feature involves data)

- **Petty-Cash Holder**: a user who owns at least one petty-cash account; appears in the Finance Manager holder directory.
- **Holder Account**: currency-specific petty-cash account (IRR/USD/EUR) with a balance, active/inactive status, and movement history.
- **Sheet / Cost Sheet**: a group of transactions with Cost Center, Senior Manager, and Finance Manager decisions; reaches a completed lifecycle state only when every transaction has a terminal Finance outcome.
- **Aggregate Expense Movement**: the single authoritative per-sheet posting created once all transactions are terminal, equal to the sum of approved amounts, in the sheet's account/currency; traceable to its source sheet and approved transaction decisions.

---

## 7. Success criteria (measurable outcomes)

- **SC-001**: Holder directory balance column shows only the actual IRR balance; holders without an IRR account are distinguishable from zero-balance holders.
- **SC-002**: Ledger presents exactly six columns in order; server-side filtering precedes pagination; balances are authoritative and not recomputed from the visible page.
- **SC-003**: No expense posting or balance deduction occurs for a sheet until every transaction is terminal; exactly one aggregate movement (sum of approved amounts) posts per settled aggregate-mode sheet; rejected amounts contribute zero. Legacy per-transaction sheets settle per-transaction under Feature 001 FR-040 / Feature 008 FR-008-026.
- **SC-004**: A fully rejected sheet produces no movement and no balance change; settled-sheet detail shows all transactions read-only; no Completed Sheets tab added to the account modal.
- **SC-005**: Recharge behavior unchanged (existing FR-008-039 to FR-008-046).
- **SC-006**: Legacy and new settlement modes coexist per D2 with no duplicate deductions and unchanged historical records.
- **SC-007**: D3 account-state outcomes hold (active/inactive/missing account at completion) with no inconsistent partially completed state.
- **SC-008**: D4 financial-integrity invariants hold (atomicity, idempotency, traceability, preservation, currency isolation, independent authorization, consistent statement presentation).

---

## 8. Assumptions

- The approved design reference `docs/UI/pettycash-finance-holder-prototype-v3.html` is the final, unchanged design baseline; no alternative design or UI redesign is in scope.
- Feature ID 011 is the next available ID in the live checkout (specs 001–010 exist; no 011 directory).
- Existing services/components referenced by the handoff (HolderDirectory, HolderAccountList, AccountLedgerTable, CompletedSheetDetail, finance store, FinanceLedgerService, CompletedSheetScope/HistoryService, ocs-api.yaml) exist as documented; only concrete discrepancies in the live checkout are to be verified, not assumed.
- Technical implementation choices (settlement-mode identification mechanism, aggregate movement storage, command-id handling for the aggregate posting) remain deferred to the planning phase; no irreversible technical solution is selected here.
- No implementation, plan, or tasks are produced in this batch; this specification stops at the documentation/specification review gate.

---

## 9. Proposed management document entries (for the separate management workspace)

The following updates are proposed for the management workspace's `PROJECT_STATUS.md` and `DECISION_REGISTER.md`. These are reported here, not authored, because those documents live outside this repository's authorized write boundary for this batch.

**PROJECT_STATUS.md (proposed):**
- New entry: Feature 011 — Finance Holder Account Settlement (design-reference transfer + requirements documentation only). Status: specification finalized, awaiting specification review gate. Design reference: `docs/UI/pettycash-finance-holder-prototype-v3.html` (SHA-256 `ebf71e1c…438b5`, untracked). Owner decisions D1–D4 recorded. No implementation tasks authorized yet.

**DECISION_REGISTER.md (proposed):**
- Record D1: sheet-level aggregate settlement (terminal-outcome-gated, one aggregate movement = sum of approved amounts, rejected amounts excluded, fully rejected sheet posts nothing).
- Record D2: cutover and legacy settlement mode policy (previously completed preserved; in-progress with existing posting = legacy; in-progress without posting = new aggregate; newly created = new aggregate; no historical rewriting).
- Record D3: inactive or missing account at completion policy.
- Record D4: financial-integrity invariants (atomicity, idempotency/duplicate prevention, traceability, preservation, currency precision/isolation, independent authorization, consistent statement presentation).
- Record superseded clauses: 001 FR-040, 008 FR-008-026, 008 FR-008-028 (for new sheet settlement; legacy exception per D2).
- Record amended clauses: 008 FR-008-030 (carve-out for authorized aggregate settlement; prohibition on consolidation of existing records preserved), 010 FR-010-029 (aggregate provenance extended with transaction-level traceability).
- Record preserved clauses: 008 FR-008-021, 008 FR-008-029, 001 FR-041, 001 FR-042, 009 FR-009-039, 010 FR-010-030.

---

## 10. Boundary and gate

**Authorized writes for this batch (documentation only):**
- Finalized feature specification: `specs/011-finance-holder-settlement/spec.md` (this file).
- Narrowly scoped requirement amendments to affected existing specifications:
  - `specs/001-pettycash-v1-core/spec.md` (FR-040 legacy-settlement carve-out, §3.1)
  - `specs/008-finance-manager-account-management/spec.md` (FR-008-026, FR-008-028, FR-008-030, §3.2)
  - `specs/010-purchaser-account-statement/spec.md` (FR-010-029, §3.3)
- Design reference already present at `docs/UI/pettycash-finance-holder-prototype-v3.html` (SHA-verified, untracked; not touched further).

**Not authorized / not performed:**
- No application source changes, no test changes, no API/runtime/generated code, no migrations, no DB changes, no dependency/build changes, no lab mutations.
- No plan.md or tasks.md generation.
- No Git operations: no `git add`, commit, push, reset, clean, branch create/switch, or overwrite of pre-existing uncommitted work. `docs/UI/` remains untracked.
- No alternative designs, no prototype modification, no component redesign, no new visual proposals.

**Gate:** Stop at the completed documentation/specification review gate. Implementation is deferred to a separate authorized planning phase.

---

## 11. Repository status (at completion of this batch)

- Design reference present: `docs/UI/pettycash-finance-holder-prototype-v3.html` — SHA-256 matches handoff source hash `ebf71e1c6e0385981f688268f42161bb2dd143b3eb4c0c457bcbef5a137438b5`; `docs/UI/` is untracked in git (no Git write performed).
- Specification finalized: `specs/011-finance-holder-settlement/spec.md`.
- Existing-spec amendments applied: `specs/001-pettycash-v1-core/spec.md`, `specs/008-finance-manager-account-management/spec.md`, `specs/010-purchaser-account-statement/spec.md`.
- Pre-existing dirty/untracked state: `docs/UI/` (design reference + `OPENCODE_FINANCE_HOLDER_HANDOFF.md`); preserved, not modified or staged.
- No branch created or switched; feature ID 011 confirmed available (no `specs/011` directory previously).
