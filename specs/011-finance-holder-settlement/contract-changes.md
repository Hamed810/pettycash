# Contract Changes (Proposed): Feature 011 Finance Holder Settlement

**Feature**: 011-finance-holder-settlement  
**Status**: Planning documentation only. No contract file is modified in this batch.  
**Convention**: Follows the Feature 008 precedent — proposed additive changes live here in `specs/011-finance-holder-settlement/contract-changes.md`; the canonical `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` is NOT modified. Merging into the canonical contract requires a separately authorized contract change before implementation.

No existing route, schema, or authorization rule is narrowed or removed. Additions are strictly additive.

---

## P1 — Holder directory: IRR balance (proposed read-model extension)

**Endpoint**: `GET /api/v1/finance/holders` (Feature 008 additive read)  
**Requirement**: FR-011-001 / handoff requirement 1 — the directory balance column shows only the actual IRR account balance; "no IRR account" is distinguishable from a genuine zero balance.

**Proposed response addition**: each holder item gains an `irrBalance` field:

```json
{
  "userId": "alice",
  "displayName": "Alice Example",
  "accountCount": 2,
  "activeAccountCount": 1,
  "status": "MIXED",
  "irrBalance": { "amountMinor": 150000, "currency": "IRR", "minorUnit": 0 }
}
```

| Field | Type | Meaning |
|-------|------|---------|
| `irrBalance` | Money object \| `null` | Authoritative current balance of the holder's IRR account. `null` = holder has no IRR account (distinct from zero). `0` = IRR account exists with zero balance. |

**Computation** (server-side): read `pettycash_accounts` where `user_uid = holder` AND `currency = IRR`; use `balance_minor` reconciled against the latest movement's `balance_after_minor`; no currency conversion, no cross-currency aggregation. If no IRR account row exists → `null`.

**Authorization**: unchanged — effective FINANCE role; actor uid from session; no new permission.

**Owner-gated**: This extends a Feature 008 endpoint. Confirm it is within Feature 008's accepted scope before implementation; otherwise treat as a separate contract change.

---

## P2 — Finance ledger: `sheetDetailEligible` on `FinanceLedgerRow` (ratified)

**Endpoint**: `GET /api/v1/finance/accounts/{accountId}/ledger` (Finance)

**Amendment (owner-approved 2026-12-01)**: each `FinanceLedgerRow` carries a non-nullable `sheetDetailEligible: boolean` field.

```yaml
sheetDetailEligible:
  type: boolean
  description: Whether the current caller is eligible to open the completed sheet detail associated with this ledger row.
```

**Semantics**: always present, always a boolean, never null, defaults to `false` when eligibility cannot be established, `true` only for an authorized, eligible completed-sheet detail. `false` for recharge rows and for consumption rows whose sheet has not reached the completed-history scope (incomplete legacy sheets). The flag is a UI navigation hint, never a replacement for independent server-side authorization on the detail endpoint.

**Required**: added to `FinanceLedgerRow.required`.

**Invariants preserved**: exactly one of `recharge`/`expense` non-null; `balanceAfter` is the persisted value; `approved` renders `approvedCount of totalCount`; no consolidated sheet row (FR-008-021 preserved). Purchaser movement schemas and unrelated endpoints are unchanged. No existing field is removed or repurposed.

**Status**: ratified by the product owner on December 1, 2026; the conflicting P2 "no schema change required" statement is superseded.

---

## P3 — Completed-sheet history: no schema change required

**Endpoint**: `GET /api/v1/finance/completed-sheets` and `GET /api/v1/finance/completed-sheets/{sheetId}`

**Assessment**: `CompletedSheetHistoryService` sums consumption movements linked to the sheet via `sheetPostedAmounts->postingsForSheet()`. An aggregate sheet's single movement (amount = approved total) is counted once → `postedAmount` = approved total, `postingCount` = 1. Fully rejected sheet → no movement → `postedAmount` = 0, `postingCount` = 0. No response-schema change required.

---

## P4 — Settlement trigger: no new endpoint

**Endpoint**: existing `POST /api/v1/transactions/{transactionId}/decisions`

**Assessment**: Aggregate settlement is a server-side side-effect of the final decision command, not a new client action. No new route, request, or response shape. The existing decision response (200/409/422) is unchanged; a prevented completion due to inactive/missing account returns the existing `422` naming the account.

---

## P5 — Unchanged contracts (explicitly listed)

- `POST /api/v1/accounts/{accountId}/charges` (recharge) — unchanged (FR-011-006, D1).
- `GET /api/v1/finance/holders/{holderUid}/accounts` — unchanged (returns per-account balances; the modal shows per-account cards).
- `GET /api/v1/finance/completed-sheets*` — unchanged response shape.
- All purchaser-owned reads (`GET /accounts`, `GET /accounts/{accountId}/movements`) — unchanged; no widening of authorization (D4 FR-011-013).

---

## Migration / contract deployment note

All proposed changes are additive and backward-compatible. `irrBalance` (P1) is a new optional field; existing consumers ignore it. No existing field is removed or repurposed. A separately authorized contract batch must add these to `ocs-api.yaml` before implementation claims canonical coverage.
