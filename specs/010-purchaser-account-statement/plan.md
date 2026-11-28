# Technical Implementation Plan: Purchaser Account Statement Redesign

**Feature**: 010-purchaser-account-statement  
**Created**: 2026-11-25  
**Status**: Technical planning and documentation only. Task generation is complete (58 tasks, T001-T058, recorded in `specs/010-purchaser-account-statement/tasks.md`); no task has been executed. No application code modified.

---

## 0. Owner Decisions Recorded

| Decision | Source | Status |
|----------|--------|--------|
| Q1 — narrow-screen presentation | Option A: card strip and statement table each scroll horizontally within self-contained containers below 700px; page never scrolls horizontally; all other controls in viewport | Recorded in FR-010-049 |
| Bilingual support | Persian RTL + English LTR; localized labels/dates/numbers; currency-specific precision; no hardcoded strings | Recorded below (§7) |
| G-SHEET | Sheet remains visible when its Cost Sheet cannot be resolved or disclosed; `sheet: null` with localized unavailable-sheet indicator; authorization denial is an authorization outcome, not automatically a data fault | Owner decision approved (spec Recorded Owner Decisions) |
| G-PERF | Canonical Feature 001 performance policy (FR-073, SC-008) retained; p95 under 3 seconds deferred to post-V1; V1 query-efficiency verification mandatory | Owner decision approved (spec Recorded Owner Decisions) |

---

## 1. Account Selection

### Design

Replace the account dropdown with compact selectable account summary cards:
- One card per account the caller is permitted to view (active and inactive once G4 is resolved).
- Each card shows: currency code, current authoritative balance, status (active/inactive).
- Exactly one account selected at all times; selected state distinguishable by more than color and conveyed programmatically.
- Single account: one card, already selected, no selection step.
- Activating a card selects that account, clears filters, shows page 1; no movements from the previous account are displayed.

### Contract gap resolution (G4)

**Problem**: `GET /accounts` returns only active accounts; a test pins that behavior (`AccountServiceTest::testOnlyActiveAccountsAreOfferedForSelection`).

**Proposed smallest compatible read-contract extension**:
- Add an optional query parameter `includeInactive` (boolean, default `false`) to `GET /accounts`.
- When `false` (default): behavior unchanged — active accounts only. Existing consumers unaffected.
- When `true`: include inactive accounts with `active: false` and their authoritative current balance.
- Purchaser Accounts page calls with `includeInactive=true`; sheet-creation account choice continues to use the default (active only), preserving 001 FR-020.

**Account activation policies**: unchanged. Deactivation/consequences remain owned by 001.

### Authorization

Account visibility follows existing permissions unchanged (001 FR-003, FR-009): caller's own accounts only, enforced server-side regardless of client behavior. An account the caller does not own is answered exactly as a nonexistent one.

---

## 2. Statement Presentation

### Design

Compact six-column table, newest first, 25 rows per page:

| Column | Content |
|--------|---------|
| Operation date | Movement `occurredAt` (date + time, shared presentation rules) |
| Operation | Localized label: "Account recharge" / "Expense consumption" |
| Description / Sheet | Description (recharge) or Cost Sheet title link (consumption) |
| Credit | Amount for recharges only; not-applicable marker otherwise |
| Debit | Amount for consumptions only; not-applicable marker otherwise |
| Balance after | Server-supplied `balanceAfter` |

### Preserved invariants

- One row per authoritative financial movement; no merging, consolidation, splitting, or synthesis.
- Existing recorded monetary values; currency-specific precision (minor units); active locale digits/grouping.
- Negative balances shown as ordinary signed values; zero shown as zero.
- 25-row pagination; page 1 = newest rows; range text `1–25 of 60 movements`; previous/next disabled (not hidden) at boundaries.
- Header identifies selected account's currency and states movements are listed newest first.

### Ordering (deterministic)

Primary: `occurredAt DESC`. Tie-break: `id DESC` (movement identifier descending), mirroring the Finance Manager ledger (FR-010-019). Fixed order on every page, request, reload, and device.

### No client-side balance calculation

`balanceAfter` is server-supplied only. The client never calculates, reconstructs, accumulates, or adjusts it. Filtering preserves original `balanceAfter` values (FR-010-039).

---

## 3. Movement-to-Sheet Resolution

### Design

Reuse the Feature 008 ledger resolution approach:

```
Movement.sourceRevisionId → Transaction → Cost Sheet
```

Batched in one server-side read; no N+1 queries.

### Requirements met

- **Ownership-safe sheet references**: sheet visibility enforced by existing authorization (001 FR-003, FR-009); caller may not view a sheet → title/identifier/destination never disclosed (FR-010-034).
- **Authoritative sheet titles**: current authoritative title, not a snapshot at posting time (FR-010-026).
- **Honest unresolved-reference handling**: unresolvable chain → data fault (`DATA_FAULT`), manual retry, no fabricated title/identifier/destination, movement not shown as unlinked healthy row (FR-010-033).
- **No Finance Manager privilege dependency**: purchaser read reuses the resolution pattern but does not require FINANCE role (FR-010-034).
- **No duplicate sheet-detail**: reuses existing `sheet-detail` route and `SheetDetailView.vue` (FR-010-027, FR-010-028).
- **Recharge rows**: no Cost Sheet link (FR-010-035).

---

## 4. Statement Filters

### Design

Server-side, database-level filtering applied before pagination. The query architecture is:

1. **Verify account ownership** — the caller's own accounts only (001 FR-003, FR-009); an account the caller does not own is answered like a nonexistent one.
2. **Apply authorized filters at database level** — `from`, `to`, `type`, `search` are pushed into the data access layer as equivalent filter predicates on the movement read path (`DbAccountMovementRepository::findByAccountIdPaged()` or its established implementation pattern). For `search`, authorized sheet matching (title resolution under purchaser-scoped authorization) is incorporated before counting and pagination.
3. **Calculate the filtered total count** — `total` is the complete filtered count, not the page length, computed with the same filter predicates as the result query.
4. **Apply deterministic ordering** — `occurredAt DESC, id DESC` (mirrors the Finance Manager ledger, FR-010-019). Fixed order on every page, request, reload, and device.
5. **Apply database-level pagination** — 25 rows per page, page 1 = newest rows; `LIMIT`/`OFFSET` applied at the database layer only.
6. **Resolve required sheet context in batches** — movement-to-sheet resolution (source revision → transaction → Cost Sheet) is batched in one server-side read; no N+1 queries.
7. **Return the authorized read projection** — `Movement` with nullable `sheet` (`FinanceSheetRef`: `id`, `reference`, `title`); unauthorized sheet references disclose nothing.

### Requirements met

- Account ownership enforced before data disclosure (server-side).
- Filtering before pagination; `total` = complete filtered count.
- Stable ordering across pages (same tie rule).
- Original `balanceAfter` values preserved under filtering.
- Explicit timezone and date-boundary semantics: inclusive by whole calendar day, day boundaries consistent with existing purchaser sheet-list date filtering (FR-010-040).
- Validated query parameters; unknown/invalid filter → `422 FilterRejected` (existing canonical contract pattern).
- Existing localization and date controls reused; no new calendar subsystem (FR-010-040, C7).

### Filter-before-pagination semantics

Filters and counting applied before rows are chosen for a page (FR-010-046). Browser never receives complete history to filter/count it.

### Design constraints (documented, not implemented)

- No N+1 query pattern.
- No fetching the entire movement history per request.
- No unauthorized information leakage through search — including through filtered result counts.
- No duplicate movement rows caused by relationship joins.
- Count and result queries use equivalent filter predicates.
- No schema changes or migrations.
- No new indexes requiring migrations without owner approval.

If efficient and correct filtering cannot be achieved within the approved schema constraints, report the concrete blocker rather than implementing an unsafe workaround.

---

## 5. Navigation State

### Design

Preserve across the sheet-detail round trip:
- Selected account
- Active filters
- Current page

### Mechanism

Prefer existing router and session-state patterns:
- Mirror `sheetListSession.ts` return-tracking pattern for the Accounts page.
- On return from sheet-detail: restore account, filters, page; re-request authoritative balances and movements (FR-010-032).
- Fresh entry (navigation or address): defaults — first account, no filters, page 1.

### Frozen workspace

Do not modify the frozen sheet-detail workspace (005 FR-005-045). A "Back to account statement" affordance inside the sheet detail would require a separately authorized freeze exception (C5); not assumed in this plan.

---

## 6. API Contract Changes (canonical contract amended)

**Boundary**: The approved additive extension from
`specs/010-purchaser-account-statement/contracts/proposed-ocs-api-extension.yaml`
has been incorporated into the canonical contract
`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`. The proposed contract artifact is retained
as a traceable review reference and is identified as **incorporated** into the canonical contract.
Do not maintain two conflicting active contracts.

### Canonical endpoint changes

#### `GET /accounts` — added `includeInactive` parameter

| Parameter | In | Schema | Default | Notes |
|-----------|----|--------|---------|-------|
| `includeInactive` | query | boolean | `false` | `false` = active only (unchanged); `true` = include inactive |

Response schema unchanged (`AccountPage` → `Account[]`). Inactive accounts carry `active: false` and authoritative balance.
Existing consumers remain active-only by default. Sheet-creation account choice (001 FR-020) unaffected.

#### `GET /accounts/{accountId}/movements` — added filter parameters + sheet projection

| Parameter | In | Schema | Default | Notes |
|-----------|----|--------|---------|-------|
| `from` | query | string (date) | — | Optional, inclusive by whole calendar day |
| `to` | query | string (date) | — | Optional, inclusive by whole calendar day |
| `type` | query | string (enum) | `all` | `all` / `charge` / `consumption` |
| `search` | query | string | — | Optional, case-insensitive literal |

Response: `MovementPage` with `items: Movement[]`. `Movement` gains nullable `sheet` (`FinanceSheetRef`: `id`, `reference`, `title`) — null for recharges and unresolved/unauthorized chains.
Ordering documented: `occurredAt DESC, id DESC`.
Invalid/unknown filter → `422 FilterRejected` (existing canonical contract convention, also used by `GET /reports` and `POST /exports`).

### Authorization behavior

- 404 for account not owned or nonexistent (unchanged).
- 422 `FilterRejected` for unknown/invalid filter keys (existing pattern).
- Sheet visibility enforced server-side; unauthorized sheet → title/identifier/destination withheld (FR-010-034).

### Existing consumer compatibility

- `includeInactive=false` preserves current active-only behavior; sheet-creation account choice (001 FR-020) unaffected.
- `Movement` additions are additive and nullable; existing consumers ignore new fields.
- Backward compatible: no removed fields, no changed types.

### Required generated artifacts

- PHP: `Movement` schema regeneration (if auto-generated from OpenAPI).
- TypeScript: `Movement` type update in `src/types/api.ts` (or `src/generated/api.ts` via `scripts/validate-openapi.sh --write`).
- Tests: contract test additions for filters, inactive accounts, sheet ref/title, 422 validation.

### Contract regression coverage

- `tests/Contract/Controller/AccountControllerTest.php` — extended for new parameters.
- New contract test: filter-before-pagination, ordering, sheet resolution, data fault.

---

## 7. Responsive and Localized Presentation

### Bilingual support (owner decision)

The product owner has approved bilingual Persian and English support for Feature 010:
- Persian RTL and English LTR.
- Localized labels, dates, and number formatting.
- Correct currency-specific precision (minor units per currency).
- Consistent directionality for financial values (no hardcoded direction).
- No hardcoded user-facing strings.

This is a Feature 010 scope decision: bilingual support applies to the purchaser Accounts page only, following `005 FR-005-001 … FR-005-005`. The 001-level inconsistency (C2: FR-071 states "V1 interface MUST be Persian and right-to-left" while FR-076 defers "active multilingual UI") remains a Feature 001 owner concern; Feature 010 documents its own scope decision without rewriting unrelated 001 requirements.

### Responsive (FR-010-049, Option A)

- Card strip may scroll horizontally within its own container below 700px.
- Statement table may scroll horizontally within its own container below 700px.
- The page itself never scrolls horizontally at any width.
- All controls outside the two containers (filters, buttons, headers, navigation) remain within the viewport.

### Coverage

- Persian RTL + English LTR (direction from shell, per `005 FR-005-001`).
- 390px narrow viewport + desktop presentation.
- Prototype breakpoint behavior below 700px.
- Keyboard accessibility (operable, visible focus, accessible names/states).
- Loading, empty (3 states), error, and retry states (FR-010-056 … FR-010-060).
- Currency-specific precision via shared money helpers (`005 FR-005-003`).

---

## 8. Verification Strategy

### Backend (PHPUnit via `scripts/dev/phpunit`)

| Area | Checks |
|------|--------|
| Account ownership/isolation | 404 for non-owned account; no cross-user disclosure |
| Unauthorized sheet access | Sheet title/identifier/destination withheld |
| Inactive account history | `includeInactive=true` returns inactive accounts with balances |
| Movement-to-sheet resolution | Batched; no N+1; unresolvable → `DATA_FAULT` |
| Missing/inconsistent source references | Data fault, no fabricated title |
| Filter correctness | from/to/type/search semantics, inclusive day boundaries |
| Filter-before-pagination | `total` = complete filtered count; page 1 after filter change |
| Stable ordering | `occurredAt DESC, id DESC`; same order across reloads |
| Query efficiency | Bounded reads; no whole-history load for filtering |
| Financial invariants | Credit/debit separation; balanceAfter server-supplied; negative balances |

### Frontend (Vitest)

| Area | Checks |
|------|--------|
| Single-account presentation | One selected card, no dropdown |
| Multiple accounts/currencies | One card per account, independent balances, no aggregation |
| Account switching | Clears filters, page 1, no previous-account movements |
| Credit/debit presentation | Recharge → Credit only; consumption → Debit only; not-applicable marker |
| Negative balances | Signed value, not error/zero/blank |
| Date display | Authoritative timestamp, date + time |
| Filtering and pagination | All four filters, Clear, range text, prev/next |
| Sheet navigation | Link opens `sheet-detail`; return restores state |
| Return-state restoration | Account, filters, page restored; data re-requested |
| Loading/error/retry | Explicit states, manual retry only, no auto-retry |
| Persian/English localization | Both catalogs, identical key sets, RTL/LTR |
| Responsive layout | 390px + desktop; card strip/table container scroll; page no horizontal scroll |

### Browser acceptance (Playwright, Chrome channel only)

| Scenario | Language | Direction | Viewport |
|----------|----------|-----------|----------|
| Desktop English | en | LTR | desktop |
| Desktop Persian | fa | RTL | desktop |
| Narrow-screen English | en | LTR | 390px |
| Narrow-screen Persian | fa | RTL | 390px |
| Multi-account navigation | en/fa | LTR/RTL | desktop |
| Sheet-detail round trip | en/fa | LTR/RTL | desktop |

### Exact commands

```bash
# Frontend gates
npm run check

# Targeted PHP tests
scripts/dev/phpunit tests/Contract/Controller/AccountControllerTest.php
scripts/dev/phpunit tests/Integration/Account/AccountServiceTest.php

# Targeted frontend tests
npx vitest run tests/Frontend/Component/FinanceReview.spec.ts
npx vitest run tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts

# Browser acceptance (Chrome only)
npx playwright test --project=chrome-desktop --grep "@accounts"
npx playwright test --project=chrome-mobile --grep "@accounts"
```

No test execution is required during documentation-only planning.

---

## 9. Financial and Security Invariants (unchanged)

No changes to:
- Financial posting rules, settlement logic, balance calculation logic.
- Currency policies, database schema, historical financial records.
- Account ownership, account activation policies, approval workflows.
- Finance Manager functionality (Features 008/009).

The reported balance-versus-history discrepancy remains a separate unverified observation; not investigated or repaired in this feature.

---

## 10. Reusable Components and Services

| Existing | Role | Reused by Feature 010 |
|----------|------|----------------------|
| `AccountView.vue` | Accounts page | Replaced (pattern reference only) |
| `accounts.ts` store | Account/movement state | Extended: filters, sheet ref/title |
| `accountsApi.ts` | HTTP wrappers | Extended: filter params on `listMovements` |
| `SheetDetailView.vue` | Frozen sheet-detail | Navigation destination (not modified) |
| `sheetListSession.ts` | Return tracking | Pattern reference for state restoration |
| `FinanceLedgerService.php` | Ledger resolution | Pattern reference for movement-to-sheet |
| `AccountController::movements` | Movements endpoint | Extended with filter params |
| `AccountService::listMovements` | Movements use case | Extended with filters + sheet resolution |

---

## 11. Authorization and Financial Safeguards

- Server enforces account ownership for all reads (001 FR-003, FR-009).
- Sheet visibility enforced server-side; no unauthorized disclosure (FR-010-034).
- Read-only: no writes, no mutations (FR-010-002, FR-010-025).
- Manual retry only; no auto-retry (FR-010-058).
- Separate error states for account list vs statement (FR-010-058).
- No client-side balance derivation (FR-010-022).
- No cross-account/cross-currency aggregation (FR-010-007).

---

## 12. Performance Risks and Mitigation

| Risk | Mitigation |
|------|------------|
| Full-history read for filtering | Filter applied server-side before pagination (FR-010-046); bounded reads |
| N+1 sheet resolution | Batched source revision → transaction → sheet in one read (mirror `FinanceLedgerService`) |
| p95 latency <3s (001 FR-073) | Query design target; verification deferred post-V1 per SC-008 |
| Large movements list | 25-row pagination; `total` = filtered count, not page length |

---

## 13. Remaining Blocks and Owner Decisions

| Item | Type | Disposition |
|------|------|-------------|
| C1 — narrow-screen compatibility | Cross-feature | Resolved: 001 FR-071 and 005 FR-005-005 amended with the Feature 010 surface-scoped exception (FR-010-049, Option A). |
| C2 — 001 multilingual inconsistency | Cross-feature | Resolved: 001 FR-071 and FR-076 amended with the narrowly scoped bilingual exception (Persian RTL + English LTR on the Accounts page only). |
| C3 — inactive account visibility | Cross-feature | Resolved: 001 FR-014 amended to permit purchaser read of own inactive accounts and movement histories (read-only, no mutation rights). |
| C4 — movement contract extension | Cross-feature | Resolved: canonical `ocs-api.yaml` amended (filters, sheet ref, `includeInactive`, `422 FilterRejected`). |
| C5 — frozen sheet-detail workspace | Freeze exception | Not assumed; would require separately authorized owner decision (005 FR-005-045 preserved). |
| C7 — calendar picker scope | Open decision | No new calendar subsystem; existing date controls reused (FR-010-040). |
| G1–G4 contract gaps | Server/contract | Resolved: canonical `ocs-api.yaml` amended; G1 (sheet ref), G2 (filters), G3 (deterministic ordering), G4 (inactive accounts) all closed by the contract extension. |
| N1–N4 non-blocking decisions | Open decisions | Defaults recorded; do not block planning. |

## Constitution Compliance Review

This review is planned compliance, recorded here as a requirement anchor; it is not evidence of verified runtime compliance. Verified compliance is established only by executed tests and recorded owner approval.

| Constitution principle | Requirement | Planned compliance in this plan | Verification status |
|---|---|---|---|
| Compatibility register | No compatibility target is changed by editing this plan alone. Approved changes are ACC-001 (PHP 8.2+) and ACC-002 (mysql/pgsql/sqlite), recorded in `.specify/memory/constitution.md`. Feature 010 asserts neither a new target nor a change to an existing one; the surface-scoped exceptions to 001 FR-071 and 005 FR-005-005 are owner decisions Q1 and bilingual scope, not compatibility-register amendments. | This plan cites ACC-001/ACC-002 and makes no unregistered compatibility change. | Planned; not verified by execution |
| Bounded implementation slices | Tasks are narrow, independently reviewable slices (Constitution VI); execution stops at the authorized slice or review boundary; no automatic backlog execution. | Phase/batch organization; owner gates G-SHEET (T002), G-PERF (T003), G-VISUAL-01 (T052), G-VISUAL-02 (T058) are recorded stop points; T002/T003 execution criteria remain pending. | Planned; not verified by execution |
| Protected financial and authorization boundaries | Read-only classification (FR-010-002/FR-010-003); ownership and sheet visibility server-enforced (001 FR-003, FR-009); no financial write; historical records preserved. | §9 Financial and Security Invariants; protected regression surfaces named for C-02. | Planned; not verified by execution |
| Owner-controlled acceptance gates | Explicit owner approval before comprehensive verification; gates recorded with identifier, date, and authorized scope (Constitution VII). | Owner-controlled gates table in tasks.md; G-SHEET/G-PERF owner decisions recorded as approved but not executed. | Planned; not verified by execution |
| Official Chrome browser evidence | Playwright evidence used as required evidence runs on official Google Chrome via the `chrome` channel; no bundled Chromium, Firefox, WebKit, Edge, or silent fallback (Constitution V). | §8 Exact commands name `chrome-desktop` and `chrome-mobile`; live project names confirmed. | Planned; not verified by execution |
| Required visual-evidence locations | Generated review screenshots stored under `artifacts/visual-review/<task-id>/<iteration>/`, Git- and OCI-excluded, cited by repository-relative path (Constitution VIII). | §8 Browser acceptance matrix; T051/T053 evidence paths under `artifacts/visual-review/`. | Planned; not verified by execution |
