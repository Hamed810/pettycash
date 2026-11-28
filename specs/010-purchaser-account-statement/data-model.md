# Data Model: Purchaser Account Statement Redesign

**Feature**: 010-purchaser-account-statement  
**Created**: 2026-11-25  
**Scope**: Existing entities and proposed read projections only. No database migrations.

## 1. Existing Entities (read-only reference)

### Petty-Cash Account (001 FR-014)

| Field | Type | Notes |
|-------|------|-------|
| `id` | UUID | Authoritative public identifier |
| `userId` | string | Owner (caller-scoped) |
| `balance` | Money | Authoritative current balance (minor units + currency) |
| `active` | boolean | Active / deactivated |
| `version` | integer | Optimistic concurrency |

Contract schema: `Account` (ocs-api.yaml:1717).  
Read endpoint: `GET /accounts` — returns caller's active accounts only (G4 gap).

### Account Movement (001 FR-015)

| Field | Type | Notes |
|-------|------|-------|
| `id` | UUID | Authoritative public identifier |
| `type` | CHARGE/CONSUMPTION | Movement semantics |
| `amount` | Money | Positive magnitude; direction by column |
| `balanceAfter` | Money | Authoritative persisted resulting balance |
| `occurredAt` | datetime | Authoritative recorded timestamp |
| `description` | string | `Expense consumption` for consumptions; recharge description from Finance |
| `sourceRevisionId` | UUID, nullable | Consumption revision link; null for charge |

Contract schema: `Movement` (ocs-api.yaml:1740).  
Read endpoint: `GET /accounts/{accountId}/movements` — page + pageSize only (G2 gap).

### Cost Sheet (reference)

| Field | Type | Notes |
|-------|------|-------|
| `id` | UUID | Authoritative public identifier |
| `reference` | UUID | Public sheet UUID |
| `title` | string | Authoritative current title |

Contract schema: `FinanceSheetRef` (ocs-api.yaml:1804).  
Resolution: source revision → transaction → sheet (batched, Feature 008 `FinanceLedgerService`).

## 2. Proposed Read Projections (no schema changes)

### AccountListItem (proposed)

Extends `Account` for card display. No new fields beyond existing `Account`: `id`, `balance`, `active`, `currency` (from `balance.currency`). Inactive accounts included when contract gap G4 is resolved.

| Field | Source | Notes |
|-------|--------|-------|
| `id` | `Account.id` | Card identity |
| `currency` | `Account.balance.currency` | Card currency label |
| `balance` | `Account.balance` | Authoritative current balance |
| `active` | `Account.active` | Inactive status text |

### MovementRow (proposed)

Projection for the six-column statement. Adds sheet reference/title to existing `Movement` fields.

| Field | Source | Notes |
|-------|--------|-------|
| `id` | `Movement.id` | Row identity |
| `occurredAt` | `Movement.occurredAt` | Operation date (date + time) |
| `type` | `Movement.type` | Operation label |
| `description` | `Movement.description` or sheet title | Description / Sheet cell |
| `sheet` | resolved `FinanceSheetRef` | Link target for consumptions; null for recharges |
| `recharge` | `Movement.amount` (charge only) | Credit cell |
| `expense` | `Movement.amount` (consumption only) | Debit cell |
| `balanceAfter` | `Movement.balanceAfter` | Balance after cell |
| `sourceRevisionId` | `Movement.sourceRevisionId` | Resolution provenance (not displayed) |

Ordering: `occurredAt DESC, id DESC` (mirrors Finance ledger, FR-010-019).  
Filters: from, to, type, search (applied before pagination).  
Pagination: 25 rows per page, `total` = complete filtered count.

### SheetNavigation (proposed)

Minimal projection for the Cost Sheet link.

| Field | Source | Notes |
|-------|--------|-------|
| `sheetId` | resolved sheet `id` | Route param for `sheet-detail` |
| `sheetReference` | resolved sheet `reference` | Public identifier (may accompany title) |
| `sheetTitle` | resolved sheet `title` | Authoritative current title |

## 3. What Is NOT Changed

- No database schema changes.
- No new tables or columns.
- No changes to `Account`, `Movement`, or `FinanceSheetRef` storage.
- No changes to Finance Manager ledger (`FinanceLedgerRow`).
- No migrations. Read projections are server-side only.

## 4. Entity Relationships (read path)

```
Account (caller-owned, active or inactive)
  └─ movements (filtered, ordered, paginated)
       ├─ recharge → amount in Credit, no sheet link
       └─ consumption → amount in Debit, sheet link
            └─ sourceRevisionId → transaction → Cost Sheet (batched resolution)
```

## 5. Contract Gap Mapping

| Gap | Entity | Projection field | FRs |
|-----|--------|------------------|-----|
| G1 | Movement | `sheet` (ref + title) | FR-010-026 … FR-010-034 |
| G2 | Movement | filter params (from/to/type/search) | FR-010-036 … FR-010-046 |
| G3 | Movement | ordering `occurredAt DESC, id DESC` | FR-010-019 |
| G4 | Account | `active` included in response | FR-010-013 |
