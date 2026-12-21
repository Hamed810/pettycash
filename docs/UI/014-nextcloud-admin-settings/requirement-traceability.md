# UX-014-A requirement traceability

| Requirement | Prototype reference | Production status |
|---|---|---|
| FR-014-001–004 | Host settings simulation and seven destinations | Native integration pending |
| FR-014-005–006, 012, 200–205 | Forbidden preview; role separation documented | Authorization and legacy routes pending; not simulated as real enforcement |
| FR-014-007–011 | Preview states, responsive, language, theme, focus, dirty form | Real data/error integration and full accessibility verification pending |
| FR-014-020–022 | Directory, filters, sorted columns, fixture counts, page controls, validity status | Server data and authoritative status pending |
| FR-014-023–028 | Create/edit form, two user selectors, active flag, prefilled sample data | Real Nextcloud lookup, lifecycle and optimistic concurrency pending |
| FR-014-029–030 | Details tabs, required reason, demo history | Authoritative audit integration pending |
| FR-014-031–033 | No deletion; purchaser exclusion notice; current/historical distinction | Existing purchaser and historical data protection must be verified in live app |
| D-014-01/02/03/05/07 | Native settings destination design; shared selector pattern, no deletion, history, forbidden preview | Decisions preserved; not proof of implementation |

Remaining sections outside UX-014-A, UX-014-B and UX-014-C are reserved for later design packages. No API paths or new persisted states are prescribed by this prototype.

# UX-014-B requirement traceability

| Requirement | Prototype reference | Production status |
|---|---|---|
| FR-014-040–041 | Searchable roster, page controls, active/inactive/expired/future counts and rows | Authoritative roster and pagination pending |
| FR-014-042–045 | Assign/edit/revoke/reappoint dialogs, reason, before/after sample history | Resolve revocation/reappointment discrepancy and future row mutation semantics before planning |
| FR-014-046–048 | Shared queue explanation, no scope/limits/custom roles | Existing queue and authorization must be verified |
| FR-014-049 / D-014-02 | Searchable sample host user picker | Real authorized host lookup and validation pending |
| FR-014-007–011 | Shared state previews, theme, RTL/LTR, responsive layout, dirty form | Full accessibility and server error testing pending |

All rows and recorded changes are local fixtures. No historical audit reason is fabricated for seed rows. Overview, Accounts and Configuration Audit remain pending.


# UX-014-C requirement traceability

| Requirement | Prototype reference | Production status |
|---|---|---|
| FR-014-050–052 | Expense directory, status/evidence filters, stored title/description | Complete authorized data and filtering pending |
| FR-014-053–056 | Create, supported edit, activate/deactivate, reasons, before/after history | GAP-03 stable targeting and inactive update contract pending |
| FR-014-057–060 | Immutable existing title, no deletion, purchaser exclusion notice | Historical receipt/revision rules and selector regressions pending |
| FR-014-061–066 | Currency directory, code/name/scale, lifecycle operations, history, lock explanations | GAP-04 all-state listing and authoritative lock metadata pending |
| FR-014-067–070 | Read-only existing code, IRR zero scale, account-linked precision lock; no conversion | Confirm actual default rial and precision behavior on server |
| FR-014-071–072, D-014-08, SC-014-021–022 | Required trimmed reason, local audit event, simulated failed audit with no mutation; missing history not fabricated | GAP-09 contract/service changes and real atomicity tests pending |
| FR-014-007–011 | Shared preview states, RTL/LTR, theme, dirty forms, mobile | Real error handling and full accessibility verification pending |

Local history entries are recorded only for sample mutations. Seed records have no fabricated history. No server contract or permission changes are included.

# UX-014-D requirement traceability

| Requirement | Prototype reference | Production status |
|---|---|---|
| FR-014-080–081 | Holder directory, filters, cards and ledger with currency-specific balance and history | Admin-scoped complete read contract, authoritative pagination and field permissions pending |
| FR-014-082–085, 096 | Searchable sample host user picker, zero-balance creation, duplicate prevention, status confirmation and reason | Host validation, lifecycle restrictions, concurrency and audit integration pending |
| FR-014-086–087, 205 | Funding handoff notice, disabled for inactive account; separate from settings; reuse ledger presentation | Actual authorized main-app route and existing Finance access pending |
| FR-014-088–095 | Identity retained, no balance editing, movement deletion or cross-currency totals; balance independent of filtered ledger | Real authorization, posting, provisioning, precision, settlement and stale-version regression tests pending |
| D-014-07, GAP-05 | Authorized directory design, forbidden preview; no personal endpoint widening | Server authorization must be verified; preview does not implement security |

Overview and Configuration Audit remain pending.

# UX-014-E requirement traceability

| Requirement | Prototype reference | Production status |
|---|---|---|
| FR-014-100–105 | Read-only central directory, combined filters, pagination, entity-specific filter, shared A–D history | GAP-06 authorized configuration audit read contract and stable event/entity identity pending |
| FR-014-106–110 | Recorded values only, explicit missing values, no audit changes/export or transaction audit | Real authorization, retention and field allowlist pending |
| FR-014-111, 113 | Seven complete-fixture counts and direct filtered navigation, recent local audit entries | GAP-10 authoritative server aggregation and full-data reconciliation pending |
| FR-014-112, 114–115 | Informational 30-day expiry preview, snapshot version; no financial or workflow analytics/actions | Threshold is a proposed preview choice; actual version source and optional warnings pending |
| FR-014-007–010 | Shared loading/empty/error/forbidden states, RTL/LTR, theme, responsive layout | Real access and accessibility tests pending |

Revision 5 completes all seven sections for visual review. Earlier 'pending' descriptions above describe the corresponding historical revision. No production implementation is included.
