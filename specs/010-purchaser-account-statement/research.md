# Research: Purchaser Account Statement Redesign

**Feature**: 010-purchaser-account-statement  
**Created**: 2026-11-25  
**Scope**: Technical planning research only. No implementation.

## 1. Current Checkout State (verified 2026-11-25)

### Frontend

| File | Role | Relevance |
|------|------|-----------|
| `src/views/accounts/AccountView.vue` | Purchaser Accounts page (route `/accounts`, name `accounts`) | To be replaced: account dropdown + oversized movement cards |
| `src/stores/accounts.ts` | Pinia store: account list, movements, selection, pagination | To be extended: filters, sheet ref/title, inactive accounts |
| `src/services/accountsApi.ts` | HTTP wrappers: `listAccounts`, `listMovements`, writes | To be extended: filter params on `listMovements` |
| `src/router/index.ts` | Route definitions incl. `accounts` and `sheet-detail` | Navigation target preserved |
| `src/views/sheets/SheetDetailView.vue` | Frozen sheet-detail workspace (005 FR-005-045) | Navigation destination, not modified |
| `src/utils/sheetListSession.ts` | Return tracking for Sheets List | Reference for return-state restoration pattern |

### Backend

| File | Symbol | Role |
|------|--------|------|
| `lib/Controller/AccountController.php` | `AccountController::index`, `AccountController::movements` | OCS controllers for accounts |
| `lib/Application/Account/AccountService.php` | `AccountService::listForUser`, `AccountService::listMovements` | Application use cases |
| `lib/Application/Finance/FinanceLedgerService.php` | `FinanceLedgerService` | Ledger resolution: source revision → transaction → sheet |
| `lib/Domain/Account/PettyCashAccount.php` | — | Domain entity, fixed `Expense consumption` description |

### Contracts

| File | Endpoint | Schema |
|------|----------|--------|
| `contracts/ocs-api.yaml` | `GET /accounts` | `AccountPage` (items: `Account`) |
| `contracts/ocs-api.yaml` | `GET /accounts/{accountId}/movements` | `MovementPage` (items: `Movement`) |
| `contracts/ocs-api.yaml` | `GET /finance/accounts/{accountId}/ledger` | `FinanceLedgerPage` (items: `FinanceLedgerRow`) |

## 2. Existing Contract Structures (reference)

### `GET /accounts/{accountId}/movements` (current)

Parameters: `accountId` (path, uuid), `page`, `pageSize` (default 25).  
Response: `MovementPage` → `PageMeta` + `items: Movement[]`.

`Movement` (current): `id`, `type` (CHARGE/CONSUMPTION), `amount` (Money), `balanceAfter` (Money), `description` (string), `sourceRevisionId` (uuid, nullable), `occurredAt` (date-time).  
No `sheet` ref/title. No filter parameters. Ordering not specified in contract.

### `GET /accounts` (current)

Parameters: `page`, `pageSize`.  
Response: `AccountPage` → `PageMeta` + `items: Account[]`.  
`Account`: `id`, `userId`, `balance` (Money), `active` (boolean), `version`.  
Returns only active accounts (G4 gap).

### `GET /finance/accounts/{accountId}/ledger` (Feature 008 reference)

Order: `occurredAt DESC, id DESC`.  
`FinanceLedgerRow`: `id`, `type`, `occurredAt`, `description`, `sheet` (FinanceSheetRef, nullable), `approved` (ApprovalCounts, nullable), `recharge` (Money, nullable), `expense` (Money, nullable), `balanceAfter` (Money), `sourceRevisionId` (uuid, nullable).  
Unresolvable chain → `DATA_FAULT` (not a null row).

### `FinanceSheetRef` (Feature 008)

`id` (uuid), `reference` (uuid), `title` (string).

## 3. Gaps Requiring Contract/Server Work (not authorized by this plan)

| Gap | Missing | Affected FRs |
|-----|---------|--------------|
| G1 | Movement read exposes no Cost Sheet reference or title | FR-010-026 … FR-010-034 |
| G2 | Movement read has no filters (from/to/type/search) | FR-010-036 … FR-010-046 |
| G3 | Ordering not deterministic for same-timestamp movements | FR-010-019 |
| G4 | Account list returns only active accounts | FR-010-013 |

## 4. Reusable Implementation Patterns

### Movement-to-sheet resolution

Mirror `FinanceLedgerService` / `FinanceRead::ledgerContextFor()`: batched resolution of source revision → transaction → Cost Sheet in one read; unresolvable chain reported as data fault (`DATA_FAULT`); no N+1 queries; ownership enforced server-side.

### Return-state restoration

Mirror `sheetListSession.ts` pattern: preserve selected account, filters, and page across the sheet-detail round trip; refetch on return; reset to defaults on fresh entry.

### Error separation

Keep account-list errors and statement errors as separate states (existing `AccountView.vue` pattern): manual retry only, no auto-retry, no stale rows beside errors.

### Localization

Follow `005 FR-005-001 … FR-005-005`: direction from shell, shared date/number/money helpers, Persian RTL + English LTR, no hardcoded strings, currency-specific precision.

### Responsive exception (FR-010-049, Option A)

Card strip and statement table may scroll horizontally within self-contained containers below 700px; page itself never scrolls horizontally; all other controls remain in viewport.

## 5. Relevant Tests (regression anchors)

- `tests/Contract/Controller/AccountControllerTest.php` — ownership refusal (`testAnotherUsersAccountIsRefusedLikeOneThatDoesNotExist`)
- `tests/Integration/Account/AccountServiceTest.php` — active accounts only (`testOnlyActiveAccountsAreOfferedForSelection`)
- `tests/Frontend/Component/FinanceReview.spec.ts` — existing purchaser Accounts component tests (reference pattern)
- `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts` — Finance ledger table (ordering pattern)
- `tests/Frontend/Component/PurchaserFlow.spec.ts` — sheet-creation account choice

## 6. Cross-Feature References

- `specs/001-pettycash-v1-core/spec.md` — FR-071 (Persian RTL, 390px floor, keyboard, visible focus), FR-076 (multilingual UI outside V1), FR-083 (data fault handling), FR-075 (manual retry)
- `specs/005-purchaser-ui-redesign/spec.md` — FR-005-001 … FR-005-005 (direction, locale, formatting), FR-005-045 (frozen sheet workspace)
- `specs/008-finance-manager-account-management/spec.md` — ledger resolution pattern (reference only, not modified)
