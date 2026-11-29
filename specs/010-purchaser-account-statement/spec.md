# Feature Specification: Purchaser Account Statement Redesign

**Feature Branch**: `010-purchaser-account-statement` (logical feature directory; no branch operation is authorized by this specification)

**Created**: 2026-11-25

**Status**: Draft — requirements specification only, prepared 2026-11-25 from the product owner's approved functional requirements and the owner-approved interactive prototype `pettycash-accounts-proposal.html`. Canonical alignment for Feature 010 is complete: 001 FR-071, FR-076, FR-014, and FR-015 amended; 005 FR-005-005 amended; canonical `ocs-api.yaml` amended (filters, sheet reference, `includeInactive`, `422 FilterRejected`). Q1 (FR-010-049) is resolved as Option A and recorded below; no owner decisions remain open.

**Input**: Product owner's mission "Purchaser Account Statement Redesign" (feature `010-purchaser-account-statement`, work type: requirements specification only): replace the purchaser Accounts page's account dropdown with compact selectable account summary cards, replace its oversized movement cards with a compact read-only six-column statement with full-history filtering and Cost Sheet navigation, and preserve every existing financial and authorization rule.

---

## Source of Truth and Scope

1. `.specify/memory/constitution.md` governs delivery, verification, and visual evidence.
2. `specs/001-pettycash-v1-core/spec.md` and its approved contracts (`contracts/ocs-api.yaml`) govern domain, authorization, financial, currency, and data-fault behavior. This feature does not restate, redefine, or weaken those rules. Feature 010-specific canonical amendments are recorded in 001 FR-071 (localization + narrow-screen exception), FR-076 (multilingual exception), FR-014 (inactive account history read), and FR-015 (account statement read contract); and in 005 FR-005-005 (responsive exception).
3. This specification governs the purchaser Accounts page: its information architecture, interaction, read-only classification, presentation, and acceptance.
4. `specs/005-purchaser-ui-redesign/spec.md` governs the purchaser-wide presentation rules this page must obey — direction and locale (FR-005-001 … FR-005-005), date shape (FR-005-066), loading isolation (FR-005-044), and the frozen Sheets List and sheet-workspace baseline (FR-005-045).
5. `specs/008-finance-manager-account-management/spec.md` is a reference for ledger presentation and movement-to-sheet resolution. It is not modified by this feature.
6. `pettycash-accounts-proposal.html` is the approved visual and interaction reference. Its sample data and simulated financial behavior are not authoritative records: sample amounts, reference codes of the form `PC-####`, currency names, dashed dates, and the refresh toast are not requirements. Where the prototype disagrees with a canonical requirement, the canonical requirement prevails.
7. The feature covers one surface — the purchaser Accounts page — made of account summary cards, a filterable read-only statement, and a link from an expense movement to the existing Cost Sheet detail. It grants no financial write capability.
8. `specs/010-purchaser-account-statement/contracts/proposed-ocs-api-extension.yaml` is a traceable review reference only. Its approved additive changes are incorporated into the canonical contract `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` (GET /accounts `includeInactive`; GET /accounts/{accountId}/movements `from`/`to`/`type`/`search` + `422 FilterRejected`; `Movement.sheet` nullable `FinanceSheetRef`). Do not maintain two conflicting active contracts.

---

## Starting State (verified in the live checkout, 2026-11-25)

The facts below are evidence for planning. They describe the working tree on 2026-11-25 and were established by contract and source inspection only; no runtime check was performed. None of them authorizes a change.

| Area | Current behavior | Evidence |
|---|---|---|
| Route and page | Purchaser Accounts page at `/accounts` (route name `accounts`) | `src/router/index.ts`; `src/views/accounts/AccountView.vue` |
| Account selection | A dropdown, shown only when the caller holds more than one account; a single account is shown directly | `AccountView.vue` |
| Balance | Current balance of the selected account, with a note when it is negative | `AccountView.vue` |
| Movements | One card per movement: type label, signed amount, description, balance after, and a "Settled revision" caption when a source revision exists. No timestamp and no revision identifier value are displayed | `AccountView.vue` |
| Pagination | 25 rows per page; previous/next with `page / pages`; shown only when there is more than one page | `AccountView.vue`; `src/stores/accounts.ts` |
| Errors | Separate account and statement error states, each with a manual Retry | `AccountView.vue`; `src/stores/accounts.ts` |
| Movement read | `GET /accounts/{accountId}/movements` accepts only the account id, `page`, and `pageSize`. A movement carries `id`, `type` (`CHARGE` or `CONSUMPTION`), `amount`, `balanceAfter`, `occurredAt`, and optionally `description` and `sourceRevisionId`. It carries no Cost Sheet reference or title and accepts no filter | `contracts/ocs-api.yaml`; `src/services/accountsApi.ts`; `AccountController::movements()` |
| Ownership | An account the caller does not own is refused exactly like one that does not exist | `AccountService::listMovements()`; `AccountControllerTest::testAnotherUsersAccountIsRefusedLikeOneThatDoesNotExist` |
| Ordering | Newest first by timestamp only; movements sharing a timestamp have no defined order | `DbAccountMovementRepository::findByAccountId()` |
| Account list | Returns only the caller's **active** accounts | `AccountService::listForUser()`; `AccountServiceTest::testOnlyActiveAccountsAreOfferedForSelection` |
| Cost Sheet resolution | The Finance Manager ledger resolves a consumption through source revision → transaction → Cost Sheet in one batched read and reports an unresolvable chain as a data fault. Its order is timestamp descending, then identifier descending | `FinanceLedgerService`; `FinanceRead::ledgerContextFor()`; contract for `GET /finance/accounts/{accountId}/ledger` |
| Consumption description | Every expense movement's stored description is the fixed literal `Expense consumption` | `lib/Domain/Account/PettyCashAccount.php` |
| Cost Sheet detail | Route `sheet-detail` renders the Sheets List with the sheet workspace over it; return tracking exists only for the Sheets List | `src/router/index.ts`; `src/utils/sheetListSession.ts` |
| Existing tests | `tests/Contract/Controller/AccountControllerTest.php`; `tests/Integration/Account/AccountServiceTest.php`; Accounts page cases in `tests/Frontend/Component/FinanceReview.spec.ts`; Finance ledger cases in `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`; sheet-creation account choice in `tests/Frontend/Component/PurchaserFlow.spec.ts` | As listed |

Gaps between the approved requirements and the live checkout. G1–G4 are contract gaps resolved by the canonical `ocs-api.yaml` amendment (Feature 010 contract alignment); G5 is a frontend display gap requiring separately authorized implementation work. None is authorized for implementation by this specification.

| Gap | What is missing today | Requirements that need it | Resolution |
|---|---|---|---|
| G1 | The movement read exposes no Cost Sheet reference or title | FR-010-026, FR-010-027, FR-010-029, FR-010-030, FR-010-033, FR-010-034 | Resolved: `Movement.sheet` (nullable `FinanceSheetRef`) added to canonical `ocs-api.yaml` (Feature 010 C3). |
| G2 | The movement read has no filters, so filtering over the complete history before pagination is unavailable | FR-010-036 … FR-010-046 | Resolved: `from`, `to`, `type`, `search` added to `GET /accounts/{accountId}/movements` in canonical `ocs-api.yaml` (Feature 010 C2). |
| G3 | Ordering is not deterministic for same-timestamp movements | FR-010-019 | Resolved: deterministic ordering `occurredAt DESC, id DESC` documented in canonical `ocs-api.yaml` and 001 FR-015 (Feature 010 C2/C4). |
| G4 | Inactive accounts are not returned to the purchaser, so their status and history cannot be shown | FR-010-013 | Resolved: `includeInactive` added to `GET /accounts` in canonical `ocs-api.yaml`; 001 FR-014 amended (Feature 010 C1/A3). |
| G5 | The current page does not display the movement timestamp | FR-010-018 | Frontend display gap; requires separately authorized implementation. |

---

## User Scenarios & Testing *(mandatory)*

### User Story 1 — Choose an account from compact summary cards (Priority: P1)

A purchaser opens Accounts and sees one compact card per account, each showing the account's currency and its current authoritative balance. One card is selected. Activating another card makes the page show that account instead. A purchaser with a single account sees one selected card and no selection step.

**Why this priority**: A statement is meaningless without knowing which account it describes, and choosing the account is the entry point to every other journey on this page.

**Independent Test**: With one purchaser holding a single account, another holding several accounts in different currencies, and another holding a deactivated account, open Accounts and confirm the cards, the single selection, the switch, and the absence of any combined total.

**Acceptance Scenarios**:

1. **Given** a purchaser with exactly one account, **When** Accounts opens, **Then** exactly one card is shown, already selected, with its currency and current balance, and no dropdown or empty selection prompt appears. (FR-010-009)
2. **Given** a purchaser with several accounts, **When** Accounts opens, **Then** one card is shown per account, exactly one is selected, and the selected card is distinguishable without relying on color. (FR-010-006, FR-010-008, FR-010-011)
3. **Given** several accounts, **When** another card is activated, **Then** that account becomes selected and the statement shows only that account's movements, with filters cleared and page 1 displayed. (FR-010-010)
4. **Given** accounts in different currencies, **When** the page is inspected, **Then** each card shows its own currency and balance and no total across accounts or currencies appears anywhere. (FR-010-007)
5. **Given** an account an administrator deactivated, **When** Accounts opens, **Then** its card shows an inactive status and its current balance, and neither is presented as an error or as zero. (FR-010-013)
6. **Given** a purchaser with no account at all, **When** Accounts opens, **Then** the existing "no accounts" empty state is shown and nothing is fabricated. (FR-010-014)
7. **Given** the page is displayed, **When** every control is inspected, **Then** none creates, recharges, activates, deactivates, edits, or deletes an account, movement, or historical record. (FR-010-002, FR-010-025)

---

### User Story 2 — Read the account statement (Priority: P1)

The selected account's history is presented as a compact statement with six columns, newest first, 25 rows per page. Every row is one financial movement with its authoritative timestamp, its amount on the correct side, and the authoritative balance that resulted from it.

**Why this priority**: The statement is the accounting record that explains how the current balance came to be. Its correctness is the purpose of the page.

**Independent Test**: With an account holding recharges, expense consumptions (several from one Cost Sheet), a negative resulting balance, and more than 25 movements, read every page and verify columns, sides, timestamps, balances, order, and the range text against the authoritative records.

**Acceptance Scenarios**:

1. **Given** an account with movements, **When** the statement is displayed, **Then** it presents exactly six columns in this order: Operation date, Operation, Description / Sheet, Credit, Debit, Balance after. (FR-010-016)
2. **Given** an account recharge, **When** its row is displayed, **Then** Operation reads "Account recharge", its amount appears in Credit only, Debit shows the not-applicable marker, and the row has no Cost Sheet link. (FR-010-020, FR-010-021, FR-010-035)
3. **Given** an expense consumption, **When** its row is displayed, **Then** Operation reads "Expense consumption", its amount appears in Debit only, and Credit shows the not-applicable marker. (FR-010-020, FR-010-021)
4. **Given** any movement, **When** its Operation date is displayed, **Then** it is the movement's authoritative recorded timestamp, showing both date and time, and it renders identically to the same stored value on any other purchaser surface. (FR-010-018)
5. **Given** any movement, **When** its Balance after is displayed, **Then** it equals the authoritative recorded balance for that movement, including rows on later pages, and it does not change when another page loads. (FR-010-022)
6. **Given** an account with movements on different dates, **When** the statement is read from page 1 to the last page, **Then** movements run from newest to oldest, and reloading or paging back reproduces the same order. (FR-010-019)
7. **Given** two movements with the same timestamp, **When** the statement is loaded repeatedly, **Then** they appear in one fixed order that matches the order the Finance Manager ledger shows for the same account. (FR-010-019)
8. **Given** an account with 60 movements and no filter, **When** the statement is displayed, **Then** page 1 shows 25 rows with the range `1–25 of 60 movements`, there are 3 pages, and page 3 shows 10 rows with the range `51–60 of 60 movements`. (FR-010-024)
9. **Given** three expense movements that belong to the same Cost Sheet, **When** the statement is displayed, **Then** it shows three rows, each with its own amount and its own balance after. (FR-010-017, FR-010-030)
10. **Given** a negative current balance or a negative historical balance, **When** it is displayed, **Then** it is shown as an ordinary signed value, with the existing explanation on the current balance, and never as an error, zero, or blank. (FR-010-023)
11. **Given** accounts in currencies with different configured precision, **When** amounts are displayed, **Then** each uses its own currency's precision and the active locale's digits and grouping. (FR-010-015)
12. **Given** an account that has never been used, **When** its statement is displayed, **Then** an explicit empty state is shown, not an error. (FR-010-057)

---

### User Story 3 — Find specific movements with filters (Priority: P2)

A purchaser narrows the selected account's statement by a From date, a To date, a movement type, or a search on a Cost Sheet title or a movement description, and clears the filters again. The filters search the account's whole history, not just the rows on screen.

**Why this priority**: An account accumulates far more than one page of history; without full-history filtering the statement cannot answer "when was I last funded" or "what did this Cost Sheet cost me".

**Independent Test**: With an account of more than 25 movements, apply each filter alone and in combination, including one that matches only movements beyond page 1, and verify the complete matching set, the counts, the unchanged balances, and Clear.

**Acceptance Scenarios**:

1. **Given** an account with 60 movements, **When** a filter is applied that matches movements which are not on the unfiltered first page, **Then** every matching movement is found, the range describes the complete matching set, and the first filtered page is displayed. (FR-010-038, FR-010-043)
2. **Given** a From date only, **When** the filter is applied, **Then** only movements whose operation date falls on or after that date are shown, including movements on that date. (FR-010-040)
3. **Given** a To date only, **When** the filter is applied, **Then** only movements whose operation date falls on or before that date are shown, including movements on that date. (FR-010-040)
4. **Given** the movement type filter set to account recharge, **When** it is applied, **Then** only recharge rows are shown; **Given** it is set to expense consumption, only expense rows are shown. (FR-010-036)
5. **Given** expense movements of a Cost Sheet, **When** part of that Cost Sheet's title is entered in Search, **Then** those movements are shown regardless of letter case or surrounding whitespace. (FR-010-041)
6. **Given** a recharge with a recorded description, **When** part of that description is entered in Search, **Then** that recharge is shown. (FR-010-041)
7. **Given** a date range and a movement type, **When** both are active, **Then** only movements satisfying both are shown. (FR-010-042)
8. **Given** any filter, **When** a matching row is displayed, **Then** its Balance after and Operation date equal its unfiltered values. (FR-010-039)
9. **Given** filters that match no movement, **When** they are applied, **Then** the filtered empty state is shown with Clear available, and no error is shown. (FR-010-045, FR-010-057)
10. **Given** active filters, **When** Clear is activated, **Then** all filters are removed and page 1 of the unfiltered statement is displayed. (FR-010-044)
11. **Given** the statement is on page 3, **When** a filter is applied that leaves only one page of results, **Then** page 1 of the filtered results is displayed. (FR-010-043)
12. **Given** any filter, **When** it is applied, **Then** no stored record changes and nothing the caller could not already see becomes visible. (FR-010-037)

---

### User Story 4 — Open the Cost Sheet behind an expense and return (Priority: P2)

A purchaser reading an expense row sees the title of the Cost Sheet it belongs to and follows it into the existing sheet detail, inspects the sheet, and comes back to the statement exactly where they left it.

**Why this priority**: An expense amount is only half of the explanation; the sheet holds the transactions and evidence behind it. This depends on the statement (User Story 2) existing first.

**Independent Test**: With expense movements from two different Cost Sheets, including several from one sheet, follow each link, confirm the destination, return, and confirm that the account, filters, and page were preserved and the data refreshed.

**Acceptance Scenarios**:

1. **Given** an expense movement associated with a Cost Sheet, **When** its row is displayed, **Then** Description / Sheet shows that Cost Sheet's authoritative title as a single link. (FR-010-026, FR-010-027)
2. **Given** that link, **When** it is activated, **Then** the existing purchaser sheet detail opens for exactly that Cost Sheet, the same destination as opening it from the Sheets List, with its transactions, amounts, statuses, and permitted evidence. (FR-010-027, FR-010-028)
3. **Given** several movements of one Cost Sheet, **When** the statement is displayed, **Then** each keeps its own row and its own link to that sheet. (FR-010-030)
4. **Given** the statement filtered to page 2 of the selected account, **When** a Cost Sheet link is followed and the purchaser returns to the statement, **Then** the same account is selected, the same filters are active, page 2 is displayed, and the data has been requested again. (FR-010-032)
5. **Given** the purchaser returns to Accounts from the application navigation or by address, **When** the page opens, **Then** the defaults apply: first account, no filters, page 1. (FR-010-011, FR-010-032)
6. **Given** a Cost Sheet whose title was changed after its expense was posted, **When** the statement is displayed, **Then** the row shows the Cost Sheet's current authoritative title. (FR-010-026)
7. **Given** an expense movement whose Cost Sheet cannot be resolved, **When** the statement is requested, **Then** no title, identifier, or destination is invented, the movement is not shown as an unlinked healthy row, and a data fault is reported with manual retry. (FR-010-033)
8. **Given** an expense movement whose Cost Sheet the caller is not permitted to view, **When** the statement is requested, **Then** its title, identifier, and destination are never disclosed. (FR-010-034)

---

### User Story 5 — Use the statement in Persian or English, on desktop or mobile, with the keyboard (Priority: P2)

A purchaser uses the page in Persian, right-to-left, or in English, left-to-right, on a desktop or a mobile-sized screen, with the keyboard alone, in light or dark theme, and always meets explicit loading, empty, and error states.

**Why this priority**: These qualities decide whether the statement is usable by the approved user population at all, but each one is a constraint on the four journeys above rather than a journey of its own.

**Independent Test**: Render the page in both languages, at a desktop viewport and at 390px, in both themes, and traverse it by keyboard; force a loading state, each empty state, and each error state.

**Acceptance Scenarios**:

1. **Given** the user's language is English, **When** the page is displayed, **Then** every user-facing string is English and the layout is left-to-right. (FR-010-050, FR-010-051)
2. **Given** the user's language is Persian, **When** the page is displayed, **Then** every user-facing string is Persian, the layout is right-to-left with column order and control placement following the direction, and amounts use Persian digits without losing exactness. (FR-010-050, FR-010-051, FR-010-052)
3. **Given** a desktop viewport, **When** the statement is displayed, **Then** single-line rows are approximately 44px high and all six columns are visible without scrolling. (FR-010-048)
4. **Given** a 390px viewport, **When** the page is displayed, **Then** the page itself does not scroll horizontally, the filters, Clear, range, pagination, Refresh, and Retry are fully visible and usable without horizontal scrolling, and the account-card strip and the statement table each scroll horizontally only within their own self-contained container. (FR-010-049)
5. **Given** light or dark theme, **When** the statement is displayed, **Then** status and meaning remain readable and contrast meets WCAG AA, and no financial meaning depends on color alone. (FR-010-047, FR-010-053)
6. **Given** a keyboard, **When** the page is traversed, **Then** every account card, filter, Clear, Cost Sheet link, pagination control, Refresh, and Retry can be reached and operated, each shows a visible focus indicator, and the selected account and disabled controls are conveyed programmatically. (FR-010-054)
7. **Given** a statement request in flight, a failed statement request, and a failed account request, **When** each state is displayed in either language, **Then** each is explicit, no blank surface or placeholder data appears, and each error offers manual retry only. (FR-010-056, FR-010-058)

---

### Edge Cases

- The caller holds no account at all: the existing "no accounts" empty state is shown; no card, balance, or statement is invented and the first-sheet account provisioning (001 FR-020) is neither triggered nor changed. (FR-010-014)
- Every account the caller holds is inactive: each is shown with inactive status and its history; the page offers no way to use an inactive account. (FR-010-013, FR-010-005)
- An account is deactivated while the page is open or between visits: the next load or refresh shows the inactive status; nothing is hidden retroactively. (FR-010-013, FR-010-059)
- An account has no recorded movement: the "no movements" empty state is shown, distinct from the filtered empty state and from an error. (FR-010-057)
- Filters match nothing, including a From date later than the To date: the filtered empty state is shown with Clear available; it is not an error. (FR-010-045)
- A filter or a refreshed result leaves fewer pages than the current page: the statement lands on a valid page. (FR-010-043)
- A requested page lies beyond the last page: it is an empty success, as today, and the page controls bring the purchaser back. (FR-010-024)
- Two or more movements share a timestamp: they keep one fixed order on every request and page. (FR-010-019)
- A resulting balance or a current balance is negative: it is shown as a signed value with the existing explanation, never as an error, zero, or blank. (FR-010-023)
- A balance is genuinely zero: it is shown as zero and is distinguishable from a missing value. (FR-010-023, FR-010-052)
- Several expense movements belong to one Cost Sheet, or were posted at different times with unrelated movements between them: each keeps its own row, amount, timestamp, and balance. (FR-010-017, FR-010-030)
- An expense movement's Cost Sheet cannot be resolved, or is one the caller may not view: a data fault is reported; nothing is fabricated, omitted silently, or shown as an unlinked healthy row. (FR-010-033, FR-010-034)
- A Cost Sheet title changes after posting: the row shows the current authoritative title. (FR-010-026)
- A recharge has no recorded description: the explicit missing marker is shown; no caption is invented. (FR-010-052)
- A Cost Sheet title or a recharge description is too long for its column: it wraps or truncates with the full value still available; it never widens the page or hides another column. (FR-010-048, FR-010-049)
- Amounts are very large on a narrow screen: they wrap or shrink without losing digits or exactness and without forcing page-level horizontal scrolling. (FR-010-049, FR-010-015)
- The caller requests an account they do not own: it is refused exactly like a nonexistent one and no movement or balance is disclosed. (FR-010-012)
- The account list fails but the statement could load, or the statement fails while account balances are known: each failure is shown as its own clearly worded error with manual retry; a failed statement is never shown as "no movements" or as a zero balance. (FR-010-058)
- The purchaser switches accounts, changes filters, or turns pages faster than responses arrive: only the response for the current request updates the statement. (FR-010-060)
- Refresh fails: the existing error behavior applies and no stale statement rows are shown beside the error. (FR-010-059, FR-010-058)
- A communication failure occurs during any load: a clear error and manual retry are shown; nothing resumes automatically. (FR-010-058)
- The interface language and the calendar preference differ (for example Persian language with a Gregorian calendar): dates follow the shared presentation rules exactly as other purchaser surfaces do. (FR-010-018, FR-010-052)
- The user has reduced motion enabled: the page honors it. (FR-010-055)

---

## Requirements *(mandatory)*

### Functional Requirements

#### Scope, authority, and read-only classification

- **FR-010-001**: The purchaser Accounts page MUST present (a) compact, selectable account summary cards and (b) a compact, read-only account statement. The existing account dropdown and the oversized movement cards MUST be replaced by these two elements.
- **FR-010-002**: The feature MUST be read-only. It MUST NOT create, recharge, activate, deactivate, edit, or delete any account or movement, and MUST NOT offer any transaction, sheet, or review decision action.
- **FR-010-003**: The feature MUST NOT change financial posting rules, settlement behavior, balance calculations, currency rules, account ownership, account activation policies, transaction approval workflows, the database schema, stored historical financial records, or any Finance Manager functionality (001 FR-040, FR-041, FR-042; Feature 008). This binds the purchaser Accounts page (Feature 010 surface) and does not weaken its read-only classification; the separately authorized Feature 011 aggregate-settlement change applies only to sheets in Feature 011 aggregate settlement mode and does not alter Feature 010's read-only classification or the purchaser statement's movement presentation.
- **FR-010-004**: This specification MUST NOT restate or redefine the domain rules it depends on. They remain owned by 001: purchaser ownership scope (FR-003), consistent authorization (FR-009), currency-specific accounts (FR-014), authoritative movement recording (FR-015), valid negative balances (FR-027), error handling and manual retry (FR-075), unreadable-record handling (FR-083), and the immutable sheet source account (FR-019, FR-021). Where a requirement here needs such a rule, it cites the 001 requirement.
- **FR-010-005**: The feature MUST NOT alter any existing consumer of account data: the account choice offered when creating a sheet remains limited to the purchaser's active accounts (001 FR-020), and the edit-sheet account display, the administration funding surfaces, the Finance Manager surfaces, and the `accounts` report (001 FR-065) behave exactly as before.

#### Account selection

- **FR-010-006**: The page MUST show one compact summary card for every account the caller is permitted to view, and for no other account. Each card MUST show the account's configured currency and its authoritative current balance; no other balance figure may appear on a card.
- **FR-010-007**: Balances MUST NOT be aggregated, summed, converted, or compared across accounts or currencies anywhere on the page. Each account and currency is financially independent (001 FR-014).
- **FR-010-008**: Exactly one account MUST be selected at any time. The selected card MUST be distinguishable by more than color, and its selected state MUST be conveyed programmatically.
- **FR-010-009**: A purchaser with a single account MUST see one card that is already selected. No selection step may stand between the purchaser and the statement.
- **FR-010-010**: Activating an unselected card MUST select that account and display that account's statement. It MUST clear the filters and display page 1, and it MUST NOT display any movement of the previously selected account.
- **FR-010-011**: On a fresh entry the first account in the server-provided order MUST be selected, unless a previous selection is being restored under FR-010-032.
- **FR-010-012**: Account visibility MUST follow existing permissions unchanged: the caller's own accounts only (001 FR-003), enforced by the server regardless of client behavior (001 FR-009). An account the caller does not own MUST be answered exactly as a nonexistent one is today. The feature MUST NOT add cross-user visibility and MUST NOT change report visibility (001 FR-065).
- **FR-010-013**: An account that an administrator has deactivated MUST be shown on a card with an explicit inactive status, conveyed by more than color, and with its authoritative current balance. Its movement history MUST remain viewable to its owner wherever existing authorization permits. Inactive status MUST NOT be presented as an error, and its balance MUST NOT be presented as zero or blank. The consequences of deactivation are unchanged (001 FR-014, FR-020). Inactive account read permission is established by 001 FR-014 (Feature 010 A3); visibility grants read access only and confers no mutation right.
- **FR-010-014**: A purchaser with no account MUST see the existing explicit "no accounts" empty state. No card, balance, or statement may be fabricated, and the automatic account provisioning on first sheet creation (001 FR-020) MUST NOT be triggered or changed by this page.
- **FR-010-015**: Every card balance and every statement amount MUST be formatted at its account currency's configured minor-unit precision with the active locale's digits and grouping (005 FR-005-003). No floating-point arithmetic, invented currency symbol, or currency conversion is permitted.

#### Account statement

- **FR-010-016**: The statement MUST be a compact table with exactly six user-visible primary columns, in this order: **Operation date**, **Operation**, **Description / Sheet**, **Credit**, **Debit**, **Balance after**. No other primary column may be added — in particular no identifier, revision, approved-count, rejected-count, or action column.
- **FR-010-017**: Each row MUST represent exactly one recorded financial movement. Every movement MUST remain an independent row with its own timestamp, amount, and resulting balance. Movements MUST NOT be merged, consolidated, split, or synthesized, including movements that belong to the same Cost Sheet.
- **FR-010-018**: **Operation date** MUST be the movement's authoritative recorded timestamp. A Cost Sheet creation date, a transaction expense date, or the date the page was loaded MUST NOT be substituted for it. It MUST be presented with both date and time through the shared date presentation rules (005 FR-005-002, FR-005-004, FR-005-066): the date portion uses the fixed `YYYY/MM/DD` field order in the user's chosen calendar, time information is preserved, and the same stored value renders identically on every purchaser surface.
- **FR-010-019**: Rows MUST be displayed newest first. The order MUST be deterministic and stable — identical on every page, request, reload, and device — and MUST be the same order the Finance Manager ledger shows for the same account. Movements sharing a timestamp MUST keep one fixed order, using the same tie rule the Finance Manager ledger uses (timestamp descending, then movement identifier descending). Deterministic ordering is documented in 001 FR-015 (Feature 010 A4/C4) and in the canonical `ocs-api.yaml` for `GET /accounts/{accountId}/movements` (`occurredAt DESC, id DESC`).
- **FR-010-020**: **Operation** MUST show a localized operation label: "Account recharge" for a recharge and "Expense consumption" for an expense consumption. Internal identifiers and stored literals MUST NOT be used as the label.
- **FR-010-021**: **Credit** MUST show a monetary value only for an account recharge, and **Debit** MUST show a monetary value only for an expense consumption. The non-applicable cell MUST show an explicit not-applicable marker — never `0`, a signed variant of the amount, or a blank that could be read as a value. Exactly one of the two cells carries an amount in each row, and that amount MUST be shown as a positive magnitude: the direction of the movement is conveyed by the column and the operation label.
- **FR-010-022**: **Balance after** MUST be the authoritative recorded balance that resulted from that movement, supplied by the server. The client MUST NOT calculate, reconstruct, accumulate, or adjust it from visible rows, from any page, or from a filtered subset. Loading another page or changing a filter MUST NOT change a row's displayed balance.
- **FR-010-023**: A negative balance, current or historical, is a valid state (001 FR-027) and MUST be displayed as an ordinary signed value, with the existing localized explanation on the selected account's current balance. It MUST NOT be shown as an error, as zero, as blank, or hidden. A genuine zero MUST be displayed as zero and MUST be distinguishable from a missing value.
- **FR-010-024**: Pagination MUST retain 25 rows per page, and page 1 MUST contain the newest rows. The statement MUST carry a header that identifies the selected account's currency and states that movements are listed newest first. It MUST show the position range (for example `1–25 of 60 movements`), the current page, and the total number of pages, with previous and next controls that are disabled, not hidden, at the first and last page. The range and page count MUST describe the complete result set for the selected account and active filters, not only the loaded page.
- **FR-010-025**: The statement MUST NOT offer any action that mutates a movement, decision, transaction, sheet, account, or historical record. Its only row-level interaction is the Cost Sheet link of FR-010-027.

#### Cost Sheet navigation

- **FR-010-026**: For an expense movement associated with a Cost Sheet, **Description / Sheet** MUST display that Cost Sheet's authoritative title.
- **FR-010-027**: That title MUST be a single clickable link whose accessible name contains the Cost Sheet title. Activating it MUST open the existing purchaser sheet-detail experience for exactly that Cost Sheet, identified by its authoritative public identifier. The feature MUST NOT create a second sheet-detail view, route, or experience, and MUST NOT alter the existing one (005 FR-005-045).
- **FR-010-028**: Through that link the purchaser MUST be able to inspect the Cost Sheet's existing transactions, amounts, statuses, and permitted evidence exactly as the existing sheet-detail experience provides them under existing authorization. Nothing is added to or removed from that experience.
- **FR-010-029**: The association between an expense movement and its Cost Sheet MUST come from the movement's authoritative recorded provenance — the transaction revision it settled, and that transaction's Cost Sheet — resolved on the server the way the existing Finance Manager ledger resolves it (Feature 008; `FinanceLedgerService`, `FinanceRead::ledgerContextFor()`). It MUST NOT be inferred on the client and MUST NOT be derived from a sheet's descriptive account reference (001 FR-019, FR-021). **Feature 011 aggregate-provision extension**: an expense movement created under Feature 011 aggregate settlement records (a) its source Cost Sheet linkage and (b) traceability to the approved transaction decisions/revisions that produced it, resolved server-side. Transaction-level audit traceability is preserved; the association is not inferred on the client and is not derived from a sheet's descriptive account reference.
- **FR-010-030**: Movements that belong to the same Cost Sheet MUST each keep their own row and their own link to that sheet.
- **FR-010-031**: Only the Cost Sheet's authoritative title and public identifier may be displayed. The identifier MAY accompany the title, in the same form the existing purchaser sheet list shows it. The prototype's sample reference codes and sample titles are not identifiers and MUST NOT be reproduced as data.
- **FR-010-032**: Returning to the statement from the Cost Sheet MUST restore the previously selected account, the active filters, and the current page, and MUST then re-request authoritative balances and movements rather than reuse remembered rows. A fresh entry — from the application navigation or by address — MUST reset to the defaults of FR-010-011 with no filters and page 1 (mirrors 005 FR-005-010).
- **FR-010-033**: An expense movement whose Cost Sheet cannot be resolved, or whose Cost Sheet the caller is not permitted to view, is rendered honestly without exposing the distinction between the two cases to the purchaser. The movement row remains visible with its authoritative timestamp, its original amount, its original balanceAfter, and its credit/debit classification unchanged; its `sheet` is `null`. The row shows a localized, non-clickable unavailable-sheet indicator (English: "Sheet unavailable"; Persian: the localized equivalent) and has no navigation target. Other valid movements continue to display normally. The statement does not fabricate or guess a title, identifier, or destination, does not silently omit the movement, does not substitute a placeholder, and does not present the movement as an unlinked, healthy expense row. Genuine relationship or data-integrity faults are recorded through the existing server-side diagnostic mechanisms. Authorization denial is treated as an authorization outcome, not automatically as a data-integrity fault; only genuine unresolved-chain data faults are reported as data faults. (001 FR-003, FR-008, FR-009, FR-083; Feature 010 FR-010-026 … FR-010-034)
- **FR-010-034**: The statement MUST NOT disclose the title, identifier, reference, or destination of any Cost Sheet the caller is not authorized to view under 001 FR-003 and FR-009. This MUST be enforced on the server regardless of client behavior; hiding a link in the interface MUST NOT be the only restriction. Unauthorized sheet titles and identifiers MUST NOT participate in purchaser-visible sheet searching, and Search MUST NOT disclose unauthorized sheet information through result counts, errors, or other response details. The distinction between an unresolved sheet relationship and an unauthorized sheet relationship is not exposed to the purchaser; both resolve to `sheet: null` with the same localized unavailable-sheet indicator. (001 FR-003, FR-009; Feature 010 FR-010-026 … FR-010-033)
- **FR-010-035**: A recharge row MUST NOT display a Cost Sheet link.

#### Filtering

- **FR-010-036**: The page MUST provide four filters — **From date**, **To date**, **Movement type** with exactly the options All operations, Account recharge, and Expense consumption, and **Search** by Cost Sheet title or movement description — together with a **Clear** control.
- **FR-010-037**: Filters MUST apply only to the selected account's movements and MUST be display-only. They MUST NOT create, change, or remove any stored record, and they MUST NOT widen what the caller is authorized to see.
- **FR-010-038**: Filtering MUST operate over the selected account's complete authorized movement history, not only the currently loaded page, and MUST occur before pagination. The rows, range, and page count shown MUST be those of the complete filtered result set.
- **FR-010-039**: Filtering MUST preserve each displayed movement's original recorded **Balance after** (FR-010-022) and timestamp. A filtered row MUST NOT be recomputed against the filtered subset.
- **FR-010-040**: **From date** and **To date** are each optional and inclusive by whole calendar day of the movement's operation date: a movement matches when its operation date is on or after the From date, if set, and on or before the To date, if set. Day boundaries MUST be resolved consistently with the existing purchaser sheet-list date filtering. Date entry MUST follow the same convention as the existing purchaser sheet-list date filters and the shared date presentation rules (005 FR-005-004, FR-005-066).
- **FR-010-041**: **Search** MUST match, case-insensitively and ignoring leading and trailing whitespace, the text the statement can display for a row: the resolved Cost Sheet title of an expense movement and the recorded description of a recharge. An empty search MUST impose no restriction. No wildcard or pattern syntax is promised.
- **FR-010-042**: Active filters MUST combine narrowly: a movement is shown only if it satisfies every active filter.
- **FR-010-043**: Any filter change MUST return the statement to page 1. When a change leaves the current page beyond the last page, the statement MUST land on a valid page.
- **FR-010-044**: **Clear** MUST reset all four filters and display page 1 of the unfiltered statement. It MUST be available whenever any filter is active, including when the filters match nothing.
- **FR-010-045**: A filter combination that matches no movement MUST display the filtered empty state of FR-010-057, not an error, and MUST leave **Clear** available. This includes a From date later than the To date.
- **FR-010-046**: Filtering and counting MUST be applied before any rows are chosen for a page, so that the browser is never required to receive the account's complete history in order to filter or count it. Filtered and unfiltered statement loads MUST stay within the existing routine-view expectation (001 FR-073) at the documented V1 scale.

#### Presentation, localization, and accessibility

- **FR-010-047**: The page MUST follow the approved prototype's visual hierarchy, layout, and interaction model, rendered inside the existing Nextcloud application shell with its theme and design tokens, and MUST remain readable in light and dark themes. Existing Nextcloud navigation to and from the page MUST be preserved (004 FR-001). Where the prototype's sample presentation conflicts with a canonical requirement, the canonical requirement prevails.
- **FR-010-048**: On desktop, single-line statement rows MUST be compact — approximately 44px high at the default font size, acceptable range 40–48px — and all six columns MUST be visible without scrolling. Long titles, descriptions, and amounts MUST wrap or truncate within their own column — with the full value still available — and MUST NOT widen the page or displace another column.
- **FR-010-049**: The page MUST adapt to desktop and mobile-sized screens. At a 390px viewport the page itself MUST NOT scroll horizontally, and the filters, Clear, range, pagination, Refresh, and Retry MUST be fully visible and usable without horizontal scrolling (001 FR-071; 005 FR-005-005). The narrow-screen presentation of the account-card strip and of the six-column statement table is resolved as follows (Q1 — owner decision, Option A): both containers MAY scroll horizontally within their own self-contained container at narrow widths, matching the approved prototype's narrow-screen rendering below 700px. These two scroll regions are independent of each other and of the page scroll. The page itself MUST NOT introduce horizontal scrolling at any width, and all page elements outside these two containers — including search controls, filters, buttons, headers, and navigation — MUST remain within the viewport without horizontal scrolling. This is an explicit surface-scoped exception to the 390px no-horizontal-scroll floor (001 FR-071 as amended by Feature 010 A2; 005 FR-005-005 as amended by Feature 010 B), limited to the account-card strip and the statement table only; no other page or application requirement is modified.
- **FR-010-050**: Text direction MUST derive from the active language at the application shell; the page MUST NOT hardcode a direction (005 FR-005-001). Persian MUST render right-to-left and English left-to-right, with column order, numeric alignment, and control placement following the direction. Persian right-to-left behavior MUST NOT be weakened by English support (005 FR-005-005). Bilingual support on the Accounts page is established by the narrowly scoped exception in 001 FR-071 and FR-076 (Feature 010 A1); all other V1 surfaces remain Persian-only.
- **FR-010-051**: Every user-facing string MUST be localized in Persian and English with identical key sets in both catalogs: page title and subtitle, card labels, status labels including inactive, statement header, column headings, operation labels, filter labels and placeholder, range text, pagination and button labels, loading text, empty states, error text, and retry hint. No hardcoded or untranslated text may appear. Localized interface labels are permitted by the 001 FR-071/FR-076 exception (Feature 010 A1).
- **FR-010-052**: Dates, numbers, and money MUST render through the shared presentation helpers (005 FR-005-002, FR-005-003, FR-005-004, FR-005-066), so this page agrees with other purchaser surfaces for the same stored value. A missing or empty value MUST render the explicit missing marker, never a default-looking value. The not-applicable marker of FR-010-021 MUST be a distinct, localized value that cannot be read as zero or as an amount. Localized dates and financial formatting are permitted by the 001 FR-071/FR-076 exception (Feature 010 A1).
- **FR-010-053**: Financial meaning MUST NOT be conveyed by color alone. Credit and debit MUST be distinguished by separate columns and by the operation label; the selected account by a non-color indicator; a negative balance by its sign and explanation; inactive status by text; and non-applicable cells by an explicit marker. Status color and icon contrast MUST meet WCAG AA (001 FR-071). Repeatable contrast verification is required, with recorded evidence rather than subjective claims, for normal text, large text, financial amounts, status indicators, the selected account state, interactive controls, and relevant focus indicators, in both light and dark themes. The applicable WCAG AA contrast ratio is applied to each category.
- **FR-010-054**: Every interactive element — account cards, filter inputs, Clear, Cost Sheet links, pagination controls, Refresh, and Retry — MUST be operable with the keyboard alone, in a logical order, with a visible focus indicator in light and dark themes (001 FR-071; 005 FR-005-005, FR-005-028). Each MUST have an accessible name; an account card's accessible name MUST identify the account's currency; the selected-account and disabled states MUST be conveyed programmatically; and the statement's currency caption and newest-first order (FR-010-024) MUST be associated with the statement so they are available to assistive technology.
- **FR-010-055**: The page MUST honor the existing motion-reduction support (005 FR-005-028) and MUST NOT regress the existing announcement of account and statement errors.

#### States and data freshness

- **FR-010-056**: Loading MUST be explicit and isolated per request. Loading or reloading the statement — on an account switch, filter change, page change, refresh, or return — MUST NOT blank the account cards or the filter controls, and MUST NOT show a blank surface or placeholder data (005 FR-005-044).
- **FR-010-057**: Three empty states MUST be distinct and explicit: (a) the caller has no account at all; (b) the selected account has no recorded movement; (c) the active filters match no movement. None may be shown as an error, as a blank area, or as a zero balance.
- **FR-010-058**: A failure to load the account list and a failure to load the statement MUST remain separate, clearly worded error states. Each MUST show a clear error, state that a manual retry is required, and offer a manual Retry control. There MUST be no automatic retry, resumption, or background recovery (001 FR-075). A failed statement load MUST NOT be presented as "no movements" or as a zero balance, and stale statement rows MUST NOT be displayed beside the error.
- **FR-010-059**: A Refresh control MUST re-request the authoritative account balances and the statement for the currently selected account, preserving the active filters and current page, and MUST display the result only once it has arrived. A successful response replaces the corresponding balances and movement state. Failed statement retrieval does not present stale rows as current successful data. The independent account-list and statement error states are preserved; manual retry remains available; no unauthorized automatic retry occurs. Stale responses are ignored after the account or filters change. If the refresh fails, the error behavior of FR-010-058 applies.
- **FR-010-060**: When requests overlap — rapid account, filter, or page changes — only the response for the current request may update the statement. A late response for a superseded request MUST NOT overwrite newer data or clear another request's loading state (005 FR-005-044).

#### Browser state matrix (SC-010-013)

Browser acceptance evidence enumerates every specified state, in both Persian RTL and English LTR, across desktop and narrow-screen viewports and light and dark themes:

| State category | Required states | Evidence requirement |
|---|---|---|
| Empty states | (a) no account at all; (b) selected account has no recorded movement; (c) active filters match no movement | Each shown explicitly, distinct from error and from zero balance |
| Error states | Account list failure; statement failure; each shown with manual Retry and no automatic retry | Separate, clearly worded error states in both languages |
| Manual retry journeys | Retry after account-list failure; retry after statement failure; refresh failure | Manual retry offered and exercised; no automatic retry |
| Loading states | Statement load, account-switch load, filter change, page change, refresh | Explicit isolated loading; no blank surface or placeholder data |
| Viewports/themes | Desktop and narrow-screen (390px); light and dark themes; Persian RTL and English LTR | Direction, containment, and contrast verified per theme and direction |

Desktop, narrow-screen, light-theme, and dark-theme evidence requirements are preserved; no new product states are invented.

### Key Entities

- **Petty-Cash Account**: one of the purchaser's own accounts, for a single currency, with an active or inactive status, an authoritative current balance, and a movement history (001 FR-014).
- **Account Movement**: one recorded financial movement — a recharge or an expense consumption — with an authoritative recorded timestamp, an amount, the recorded balance that resulted from it, a recorded description, and, for an expense, the provenance that links it to a Cost Sheet (001 FR-015, FR-040).
- **Account Summary Card**: the selectable representation of one account, showing its currency, its status, and its current balance.
- **Account Statement**: the read-only, newest-first, paginated presentation of one account's movements in the six approved columns.
- **Statement Filter**: a display-only restriction — From date, To date, movement type, or search text — applied to the selected account's complete history before pagination.
- **Cost Sheet Link**: the single navigation affordance of an expense row, opening the existing sheet-detail experience of the movement's Cost Sheet.

---

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-010-001**: A purchaser with any number of accounts can identify each account's currency and current balance and open any account's statement with at most one activation from the Accounts page, and 0 aggregated, summed, or converted totals are displayed.
- **SC-010-002**: The statement presents exactly the six approved columns in the approved order on every viewport and in both languages, with 0 additional primary columns and 0 controls that mutate any record.
- **SC-010-003**: 100% of statement rows display the server-supplied recorded balance and recorded timestamp, 0 balances are derived on the client, and on a multi-page account every row's displayed balance is identical on first load, after page turns, after filter changes, and after refresh.
- **SC-010-004**: 100% of recharges show an amount in Credit only and 100% of expense consumptions show an amount in Debit only; 0 rows show an amount in both columns or a zero placeholder in the non-applicable column.
- **SC-010-005**: For every currency in use, 100% of displayed amounts use that currency's configured precision and the active locale's digits and grouping.
- **SC-010-006**: 100% of displays of a negative current or historical balance show a signed value with the localized explanation, and 0 displays show it as an error, zero, or blank.
- **SC-010-007**: For an account with movements sharing a timestamp, 100% of loads — pages, reloads, and filter changes — return the same order, and that order matches the Finance Manager ledger's order for the same account.
- **SC-010-008**: On an account with more than 25 movements, every filter and filter combination returns the complete matching set across all pages with counts equal to an independent count over the complete history, and a matching movement that is not on the unfiltered first page is found.
- **SC-010-009**: 100% of expense movements linked to a Cost Sheet expose a link that opens the existing sheet detail of exactly that Cost Sheet, movements of one Cost Sheet keep separate rows and links, and 0 second sheet-detail experiences exist.
- **SC-010-010**: In 100% of round trips from the statement to a Cost Sheet and back, the selected account, filters, and page are restored and the data is re-requested; in 100% of fresh entries the defaults apply.
- **SC-010-011**: In 100% of attempts, another user's account, movements, or Cost Sheet title, identifier, or destination is not disclosed, and an unresolvable Cost Sheet reference produces a reported data fault with 0 fabricated titles, identifiers, or destinations.
- **SC-010-012**: 100% of user-facing strings resolve in both the Persian and the English catalog with identical key sets, and the page renders correctly right-to-left and left-to-right.
- **SC-010-013**: 100% of interactive elements are reachable and operable by keyboard with a visible focus indicator; each loading state, each of the three empty states, and each error state with manual retry is demonstrated in both languages; and 0 automatic retries occur.
- **SC-010-014**: Desktop single-line rows measure 40–48px at the default font size with all six columns visible without scrolling. Filtered and unfiltered statement loads for an account at the documented V1 scale are verified for query efficiency only: server-side filtering, database-level filtering, filtered total count, database-level pagination, deterministic ordering `occurredAt DESC, id DESC`, batched sheet-context resolution, no N+1 queries, no full-history movement loading per normal request, equivalent count and page filter predicates, and no duplicate financial movement rows (001 FR-073; Feature 010 G-PERF). The p95-under-3-seconds latency objective remains a performance objective; formal measurement and acceptance are deferred until post-V1 and MUST NOT be reported as achieved during V1 without separately authorized formal measurement.
- **SC-010-015**: The existing consumers of account data are verified unchanged by focused regression: the active-accounts choice offered at sheet creation (001 FR-020), the edit-sheet account display, the administration funding surfaces, the Finance Manager account and ledger surfaces, and the `accounts` report (001 FR-065) all behave exactly as before (FR-010-005). Regression evidence uses the verified existing test paths `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Account/AccountServiceTest.php`, `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`, and `tests/Frontend/Component/PurchaserFlow.spec.ts`; any genuinely missing regression test is added to the appropriate implementation task without modifying the protected surfaces.

---

## Assumptions

Reasonable defaults chosen where the approved requirements and the prototype leave a detail open. Each is subject to owner correction; none is a product decision inferred from the implementation.

- Sample content in the prototype is not a requirement: amounts, `PC-####` reference codes, currency names, dashed dates, the fixed recharge caption, the refresh toast, and the illustrated sheet-detail section.
- The Cost Sheet title shown on a row is the sheet's current authoritative title, not a snapshot frozen at posting time. A completed sheet is locked (001 FR-044), so only an open sheet's title can change.
- A recharge row shows the description Finance recorded with that recharge (001 FR-015). An absent description renders the explicit missing marker; no generic caption is invented.
- Activating another account clears the filters and returns to page 1, as the prototype does.
- Refresh keeps the selected account, the active filters, and the current page.
- Date filters are inclusive by whole calendar day, and their day boundaries follow the existing purchaser sheet-list date filtering. Their date-entry control follows the same convention as the sheet-list date filters; extending the calendar-aware picker of 005 FR-005-056 … FR-005-065 beyond its approved scope is not assumed.
- Search is a case-insensitive literal match on the displayed text, with no wildcard syntax. Searching by Cost Sheet identifier is not included.
- A From date later than the To date yields the filtered empty state.
- On a fresh entry the first account in the server-provided order is selected, which is the existing behavior.
- Same-timestamp movements use the Finance Manager ledger's tie rule (timestamp descending, then identifier descending). Whether an insertion-order tie rule would be more faithful to the balance sequence is a question for planning, not a requirement here.
- A card shows the account's configured currency code. The prototype's long currency names have no authoritative purchaser-accessible source and are not required.
- The existing purchaser explanation for a negative balance is retained. Feature 008's "amount owed to the petty-cash holder" wording is Finance-specific and is not adopted for the purchaser without a product decision.
- The existing "Settled revision" caption, which displays no identifier, has no column in the approved six-column structure and is therefore not displayed. The source revision identifier is not shown; exposing it would be an addition to the approved column set.
- A Cost Sheet's public identifier may accompany its title, in the form the existing purchaser sheet list already shows.
- The accessibility floor is the existing one: 001 FR-071 and 005 FR-005-005 and FR-005-028. This specification requires keyboard operability, visible focus, accessible names and states, and non-color cues; it does not claim conformance beyond that floor and does not change the deferrals recorded in 001 FR-076.
- The page stays at its existing route and keeps its existing navigation entry (004 FR-001).
- Desktop and mobile are both in scope; there is no tablet-specific design. Desktop is the reference for row density.
- The approved frontend stack constraint continues to apply: no new UI framework, component library, or dependency (005 FR-005-029).
- The prototype's Persian and English labels are the reference wording; final catalog wording is confirmed at owner review.

---

## Recorded Owner Decisions

- **Q1 (blocking, FR-010-049) — resolved as Option A.** The account-card strip and the statement table each scroll horizontally within their own self-contained container at narrow widths (below 700px), matching the approved prototype's narrow-screen rendering. These two scroll regions are independent of each other and of the page scroll. The page itself never introduces horizontal scrolling at any width, and all controls outside these two containers (search, filters, buttons, headers, navigation) remain within the viewport. This is an explicit surface-scoped exception to the 390px no-horizontal-scroll floor (001 FR-071; 005 FR-005-005), limited to the account-card strip and the statement table only; no other page or application requirement is modified.

- **Bilingual support (Persian RTL + English LTR).** The product owner has approved bilingual support for Feature 010. Requirements: Persian right-to-left; English left-to-right; localized labels, dates, and number formatting; correct currency-specific precision; consistent directionality for financial values (no hardcoded direction); no hardcoded user-facing strings. This applies to the purchaser Accounts page only, following 005 FR-005-001 … FR-005-005. The 001-level inconsistency (FR-071 states "V1 interface MUST be Persian and right-to-left" while FR-076 defers "active multilingual UI") remains a Feature 001 owner concern; Feature 010 documents its own scope decision and identifies the exact FR-071/FR-076 amendments needed without rewriting unrelated application-wide language requirements (see Compatibility item C2).

- **G-SHEET (I-01) — owner decision approved.** An authoritative financial movement MUST remain visible when its associated Cost Sheet cannot be resolved or cannot be disclosed to the purchaser. The movement row, its authoritative timestamp, its original amount, its original balanceAfter, and its credit/debit classification are preserved; `sheet` is `null` for unresolved and for unauthorized chains alike; a localized, non-clickable unavailable-sheet indicator is shown for the affected expense movement with no navigation target; other valid movements continue to display. Unauthorized sheet titles, identifiers, references, and navigation targets are never disclosed and do not participate in purchaser-visible sheet searching. Authorization denial is an authorization outcome, not automatically a data-integrity fault; genuine relationship/data-integrity faults are recorded through existing server-side diagnostic mechanisms. The distinction between unauthorized and unresolved relationships is not exposed to the purchaser. Localized wording: English "Sheet unavailable"; Persian localized equivalent. The existing nullable `Movement.sheet` contract is preserved. T002 and T035-T038 remain unexecuted; their documentary acceptance criteria still apply.

- **G-PERF (I-02) — owner decision approved.** The canonical Feature 001 performance policy (FR-073, SC-008) is retained. The p95 latency target below three seconds remains a performance objective; formal measurement and acceptance are deferred until post-V1 and MUST NOT be reported as achieved during V1 without separately authorized formal measurement. Mandatory V1 query-efficiency verification (server-side filtering, database-level filtering, filtered total count, database-level pagination, deterministic ordering `occurredAt DESC, id DESC`, batched sheet-context resolution, no N+1 queries, equivalent count/page predicates, no duplicate rows) remains required and is separated from the deferred post-V1 formal latency acceptance. T003 and T054 remain unexecuted; their execution criteria still apply.

## Dependencies

- **Server reads that do not exist yet (gaps G1–G4).** Delivering the statement requires a purchaser movement read that resolves each expense movement's Cost Sheet, accepts the four filters over the complete history before pagination, and orders deterministically; and a purchaser account read that includes the caller's inactive accounts. Each is a server and contract change to 001's `contracts/ocs-api.yaml`. The canonical contract has been amended (Feature 010 C1–C4); server implementation remains pending separate authorization.
- **Movement-to-sheet resolution reference.** `FinanceLedgerService` and `FinanceRead::ledgerContextFor()` resolve source revision → transaction → Cost Sheet in one batched read and report an unresolvable chain as a data fault. The purchaser read should mirror this behavior; Feature 008's own ledger must remain unchanged.
- **Existing purchaser sheet-detail experience.** Route `sheet-detail` (`src/router/index.ts`) with the sheet workspace (`src/views/sheets/SheetDetailView.vue`), which is the frozen baseline under 005 FR-005-045. Return tracking and scroll restoration exist today only for the Sheets List (`src/utils/sheetListSession.ts`). Providing the return journey to the statement without altering the frozen workspace is a planning decision.
- **Shared presentation utilities and catalogs** for direction, dates, numbers, and money, and the Persian and English string catalogs (005 FR-005-001 … FR-005-004).
- **Existing authorization** for account ownership and sheet visibility (001 FR-003, FR-009), enforced on the server.
- **Existing in-app navigation** to the Accounts page (004 FR-001).
- **Regression boundaries.** `tests/Contract/Controller/AccountControllerTest.php`, `tests/Integration/Account/AccountServiceTest.php`, the Accounts page cases in `tests/Frontend/Component/FinanceReview.spec.ts`, `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`, and the sheet-creation account-choice cases in `tests/Frontend/Component/PurchaserFlow.spec.ts`.
- **The approved prototype.** `pettycash-accounts-proposal.html` is an untracked file in the working tree as of 2026-11-25 and is not part of any committed artifact. If it is lost, the requirements in this specification remain the authority.

## Out of Scope

- Any financial write: account creation, recharge, activation, deactivation, editing, or deletion; any transaction, sheet, or review decision.
- Changes to financial posting rules, settlement behavior, balance calculations, currency rules, account ownership, account activation policies, transaction approval workflows, the database schema, or historical financial records.
- Server implementation of the amended contract; frontend implementation of the Accounts page; generated artifacts (TypeScript types, PHP schema classes); tests.
- Any change to Finance Manager functionality (Features 008 and 009), including its ledger columns and its negative-balance wording.
- The `accounts` report and any export or print of the statement (001 FR-065, FR-066).
- Any redesign of the existing sheet-detail experience (005 FR-005-045), the Sheets List, administration surfaces, or the application navigation.
- Searching transaction-level descriptions or evidence, and any new sheet or transaction view.
- Investigating or repairing the current-balance observation recorded below.

## Compatibility and Cross-Feature Review

Items the owner should review. This specification amends no other feature; each row names the artifact that would have to change if the owner agrees.

| # | Item | Artifacts | Disposition |
|---|---|---|---|
| C1 | The 390px no-horizontal-scroll floor versus the prototype's mobile layout, which scrolls the card strip and the table inside their own containers | 001 FR-071; 005 FR-005-005; FR-010-049 | **Resolved: Option A.** 001 FR-071 and 005 FR-005-005 amended with the Feature 010 surface-scoped exception (Feature 010 A2/B). Both containers may scroll horizontally within their own self-contained container at narrow widths; the page itself never scrolls horizontally and no other page or application requirement is modified. Blocks no longer. |
| C2 | 001 still states that the V1 interface is Persian and right-to-left and that an active multilingual UI is outside V1, while 005 and 008 already approve English-LTR support | 001 FR-071, FR-076; 005 FR-005-001, FR-005-005; 008 FR-008-047, FR-008-048 | **Resolved: canonical amendment.** 001 FR-071 and FR-076 amended with the narrowly scoped bilingual exception (Feature 010 A1): Persian RTL and English LTR, localized labels/dates/financial formatting, on the purchaser Accounts page only. All other V1 surfaces remain Persian-only; no application-wide multilingual UI is introduced. |
| C3 | The purchaser account read returns only active accounts, and a test pins that behavior | 001 `contracts/ocs-api.yaml` (`GET /accounts`); `AccountServiceTest::testOnlyActiveAccountsAreOfferedForSelection`; FR-010-013 | **Resolved: canonical amendment.** `includeInactive` added to `GET /accounts` (default `false`, active-only unchanged); 001 FR-014 amended (Feature 010 C1/A3). 001 FR-020 unaffected. |
| C4 | The purchaser movement read has no filters, no Cost Sheet reference or title, and no deterministic order for same-timestamp movements | 001 `contracts/ocs-api.yaml` (`GET /accounts/{accountId}/movements`); FR-010-019, FR-010-026 … FR-010-046 | **Resolved: canonical amendment.** `from`, `to`, `type`, `search` filters + `422 FilterRejected` added; `Movement.sheet` (nullable `FinanceSheetRef`) added; deterministic ordering `occurredAt DESC, id DESC` documented (Feature 010 C2/C3/C4). 001 FR-015 amended (Feature 010 A4). |
| C5 | The frozen sheet workspace: a "Back to account statement" affordance placed inside it would be a change to the frozen baseline | 005 FR-005-045; FR-010-027, FR-010-032 | Only reachable if planning concludes the return journey needs it; would require a separately authorized freeze exception |
| C6 | The purchaser's six columns differ from the Finance Manager ledger's six columns, and the purchaser's negative-balance wording differs from Finance's | 008 FR-008-013, FR-008-022; FR-010-016, FR-010-023 | Intentional. No change to either feature |
| C7 | The calendar-aware date picker is approved only for the transaction expense-date input; the statement's date filters follow the sheet-list convention | 005 FR-005-004, FR-005-056 … FR-005-065; FR-010-040 | Extending the picker to date filters would be a separate decision |

## Constitution Compliance Review

This review is planned compliance, recorded here as a requirement anchor; it is not evidence of verified runtime compliance. Verified compliance is established only by executed tests and recorded owner approval.

| Constitution principle | Requirement | Planned compliance in this spec | Verification status |
|---|---|---|---|
| Compatibility register | No compatibility target is changed by editing this spec or plan alone. Approved changes are ACC-001 (PHP 8.2+) and ACC-002 (mysql/pgsql/sqlite), recorded in `.specify/memory/constitution.md`. Feature 010 asserts neither a new target nor a change to an existing one; the surface-scoped exceptions to 001 FR-071 and 005 FR-005-005 are recorded as owner decisions Q1 and bilingual scope, not as compatibility-register amendments. | This spec and plan cite ACC-001/ACC-002 and make no unregistered compatibility change. | Planned; not verified by execution |
| Bounded implementation slices | Tasks are narrow, independently reviewable slices (Constitution VI); execution stops at the authorized slice or review boundary; no automatic backlog execution. | Phase/batch organization in plan.md and tasks.md; owner gates G-SHEET, G-PERF, G-VISUAL-01, G-VISUAL-02 are recorded stop points. | Planned; not verified by execution |
| Protected financial and authorization boundaries | Read-only classification (FR-010-002/FR-010-003); ownership and sheet visibility server-enforced (001 FR-003, FR-009); no financial write; historical records preserved (FR-010-003, FR-010-034). | Scope, read-only rules, Out of Scope, and server-side authorization sections. | Planned; not verified by execution |
| Owner-controlled acceptance gates | Explicit owner approval before comprehensive verification; gates recorded with identifier, date, and authorized scope (Constitution VII). | G-SHEET (T002), G-PERF (T003), G-VISUAL-01 (T052), G-VISUAL-02 (T058) recorded in tasks.md; T002/T003 execution criteria left pending despite owner decisions. | Planned; not verified by execution |
| Official Chrome browser evidence | Playwright evidence used as required evidence runs on official Google Chrome via the `chrome` channel; no bundled Chromium, Firefox, WebKit, Edge, or silent fallback (Constitution V). | Browser commands name `chrome-desktop` and `chrome-mobile`; plan.md/quickstart.md/tasks.md use the live project names. | Planned; not verified by execution |
| Required visual-evidence locations | Generated review screenshots stored under `artifacts/visual-review/<task-id>/<iteration>/`, Git- and OCI-excluded, cited by repository-relative path (Constitution VIII). | Visual-evidence path recorded in spec Traceability and plan; T051/T053 produce evidence under `artifacts/visual-review/`. | Planned; not verified by execution |


Recorded, not investigated, and outside this feature.

- **Current balance versus displayed historical balances.** A screenshot supplied with the mission suggests a possible discrepancy between an account's current balance and the historical balances displayed for it. This is unverified: it was not reproduced, investigated, or repaired within this feature and should be tracked separately.
- **Hardcoded direction.** `AccountView.vue` sets a fixed right-to-left direction in its own styles in addition to the shell-derived direction, which does not match 005 FR-005-001. The view this feature replaces must follow FR-010-050.
- **Whole-ledger read.** The existing movement read loads an account's complete ledger on every request and slices it in memory. This is acceptable at the documented V1 scale; with full-history filtering, the plan should confirm the read stays bounded (FR-010-046).
- **Test location.** The mission's reference list places the Accounts page component tests in `tests/Frontend/Component/PurchaserFlow.spec.ts`. In the live checkout they are in `tests/Frontend/Component/FinanceReview.spec.ts`.

## Open Decisions

- **N1 (non-blocking).** Is a dedicated "Back to account statement" affordance wanted inside the sheet detail? If yes, it is a freeze exception under 005 FR-005-045 (C5). Until then the default is: the return journey relies on existing navigation and the statement restores its own state (FR-010-032).
- **N2 (non-blocking).** Should same-timestamp movements use an insertion-order tie rule rather than the Finance ledger's identifier rule? Default: the Finance ledger's rule (FR-010-019).
- **N3 (non-blocking).** Should the date filters use the calendar-aware picker when the Persian calendar is selected? Default: the sheet-list convention (FR-010-040, C7).
- **N4 (non-blocking).** Should the purchaser's negative-balance wording be aligned with Finance's? Default: keep the existing purchaser wording (FR-010-023).

## Traceability

| Approved requirement area | Requirements | User story | Success criteria |
|---|---|---|---|
| 1. Account selection | FR-010-005 … FR-010-015 | 1 | SC-010-001, SC-010-005 |
| 2. Account statement | FR-010-016 … FR-010-025 | 2 | SC-010-002 … SC-010-007 |
| 3. Cost Sheet navigation | FR-010-026 … FR-010-035 | 4 | SC-010-009, SC-010-010, SC-010-011 |
| 4. Filtering | FR-010-036 … FR-010-046 | 3 | SC-010-008, SC-010-011 |
| 5. Presentation and accessibility | FR-010-047 … FR-010-055 | 5 | SC-010-012, SC-010-013, SC-010-014 |
| States and manual retry | FR-010-056 … FR-010-060 | 2, 5 | SC-010-003, SC-010-013 |
| Financial and security invariants | FR-010-002 … FR-010-005, FR-010-007, FR-010-012, FR-010-034, FR-010-037 | 1, 3, 4 | SC-010-001, SC-010-011 |

Acceptance of the implemented surface follows the constitution's delivery sequence: focused checks with each slice, minimal visual evidence in official Google Chrome at desktop and 390px in Persian right-to-left and English left-to-right stored under `artifacts/visual-review/<task-id>/<iteration>/`, explicit owner approval before comprehensive verification, and no completion claim without that approval (Principles V, VII, VIII).

## Versioning

- Version 1 — requirements specification, 2026-11-25. Later changes require explicit authorization and must preserve the feature boundary and the existing financial and authorization rules.
