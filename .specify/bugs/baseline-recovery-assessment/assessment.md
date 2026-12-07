# Bug Assessment: Baseline recovery — portability, frontend, and PHPUnit scope failures blocking T001

- **Slug**: `baseline-recovery-assessment`
- **Created**: 2026-12-07T19:09:54Z
- **Source**: pasted text (mission brief — Baseline Recovery Assessment, Feature 012 Returned Transaction Management)
- **Verdict**: valid
- **Severity**: high

## Report (verbatim / summarized)

The mission brief (pasted text) reports baseline results for Feature 012 (Returned Transaction Management), blocked task T001, completed task T002:

- `scripts/dev/phpunit`: exit 0, fixture-related coverage reported.
- `npm run check:openapi`: PASS.
- `npm run typecheck`: PASS.
- `npm run lint`: PASS, 1033 warnings.
- `npm run stylelint`: PASS.
- `npm run build`: PASS.
- `npm run check:portability`: FAIL, 18 raw-SQL violations.
- `npm run test`: FAIL, 4 failed tests and 1 error across 3 files (actual observation: 5 failed tests across 4 files, plus 1 unhandled error).
- `check:error-rate`: not executed.
- `check:notices`: not executed.

No Feature 012 production implementation has occurred. T001 remains partial because its green-baseline acceptance criterion is not satisfied.

## Symptom

The Feature 012 baseline is not green. Three distinct failure categories block T001:

1. **Portability**: `npm run check:portability` fails with 18 `raw-sql` violations in two integration test scripts.
2. **Frontend tests**: `npm run test` fails — 5 failed tests + 1 unhandled error across 4 test files (fr071NarrowViewport, typography [2 tests], Dashboard, PurchaserFlow), covering FR-071 narrow-viewport, FR-071 typography floor, Dashboard currency formatting, and a PurchaserFlow save-in-flight timeout.
3. **PHPUnit scope**: `scripts/dev/phpunit` exits 0 but executes only `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` — the script calls `exit()` at line 236, terminating phpunit before the unit/integration/contract testsuites run. Fixture-only coverage is not a complete backend regression suite.

## Reproduction

1. `npm run check:portability` → prints 18 `raw-sql` violations, exits 1.
2. `npm run test` → 5 failed tests + 1 unhandled error, exits non-zero.
3. `scripts/dev/phpunit` → exits 0, output shows only FinanceFixtureIntegrityTest.php cases A–F; no other test files execute.

## Suspected Code Paths

### Scope A — Portability

- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` — 17 `raw-sql` violations (lines 45, 63, 64, 103, 130, 135, 139, 168, 171, 173, 185, 188, 191, 201, 206, 214, 219): raw SQL literals passed to `$db->executeQuery()`.
- `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php` — 1 `raw-sql` violation (line 88): `SELECT DATABASE()` via `$db->executeQuery()`.
- `scripts/portability-check.js:145` — the `raw-sql` rule matches `(?:executeQuery|executeStatement|executeUpdate)\s*\(\s*['"`]/`.
- Existing portable pattern used in the same test file: `$db->getQueryBuilder()` with `createNamedParameter()` (e.g. FinanceLedgerBalanceReproductionTest.php lines 141–149, 197–200).

### Scope B — Frontend test failures

- `tests/Frontend/fr071NarrowViewport.spec.ts:61–76` — asserts no `.vue` file under `src/` declares `overflow-x: auto`/`overflow-x: scroll` in a `<style>` block.
- `src/views/accounts/AccountView.vue:532` and `:689` — `overflow-x: auto;` (2 offenders, confirmed by grep).
- `tests/Frontend/typography.spec.ts:137–141` — asserts every `font-size`/`font` declaration resolves through tokens and no `var(` references remain unresolved; asserts no declaration resolves below 16px.
- `src/components/common/CalendarDatePicker.vue:220` and `:261` — `font-size: var(--default-font-size);` (unresolved token); line 240 — `font-size: 13px;` (below 16px floor).
- `src/components/finance/AccountLedgerTable.vue:395` — `font: inherit;` (unresolvable unit).
- `src/components/finance/BalanceAmount.vue:61` — `font-size: 0.75em;` (relative unit, unresolvable).
- `src/components/finance/HolderAccountList.vue:491,495,512,523,528,543,555,570` — `font-size: 12px/11px/10px/14px` (several below 16px floor).
- `tests/Frontend/Component/Dashboard.spec.ts:186–193` — expects `۱٬۲۳۴٫۵۶ USD` (Arabic-Indic decimal comma `٫`) but receives `۱٬۲۳۴.۵۶ USD` (ASCII period `.`).
- `tests/Frontend/Component/PurchaserFlow.spec.ts:2314` — "disables the single save action while a save is in flight" times out at 5000ms.
- `src/components/finance/BalanceAmount.vue:21` — `const negative = computed(() => props.balance.amountMinor < 0)` — unhandled rejection: `Cannot read properties of null (reading 'amountMinor')`, originating from RechargeDialog.spec.ts.

### Scope C — Generated artifacts

- `js/` — 342 tracked files (Vite build chunks: `.chunk.mjs` + `.chunk.mjs.license`).
- `css/` — 47 tracked files (Vite build chunks: `.chunk.css`).
- Both `js/**` and `css/**` are tracked in Git and constitution-excluded from OCI semantic indexing (Constitution §VIII).
- `git status --short` is clean — no uncommitted changes in `js/` or `css/`.

### Scope D — PHPUnit execution boundaries

- `phpunit.xml` declares three testsuites: `unit` (tests/Unit), `integration` (tests/Integration), `contract` (tests/Contract).
- `scripts/dev/phpunit` forwards all args to `php vendor/bin/phpunit --do-not-cache-result` inside the container.
- `FinanceFixtureIntegrityTest.php` is a standalone script (not a PHPUnit TestCase) that calls `exit(count($failures) > 0 ? 1 : 0)` at line 236. When phpunit executes it, the `exit()` terminates the entire phpunit process before any other test file runs.
- `FinanceLedgerBalanceReproductionTest.php` is also a standalone script with `exit()` at line 533, but it never runs because FinanceFixtureIntegrityTest.php exits first.
- Result: only the fixture integrity test executes; 100+ other test files (unit, integration, contract) never run under `scripts/dev/phpunit` with no arguments.

## Root Cause Hypothesis (per bug)

### BUG-1: Portability raw-SQL violations — legitimate defects

**Confidence: high.**

The portability checker's `raw-sql` rule (FR-077 / Decision 16) flags raw SQL literals passed to `executeQuery()`/`executeStatement()`/`executeUpdate()`. All 18 matches are genuine raw SQL in test scripts. The lib/ codebase already satisfies the portability rule by construction; the violations are confined to two integration test scripts that bypass `OCP\IDBConnection` abstractions and Nextcloud QueryBuilder. These are legitimate portability defects, not incorrect checker findings. The same test file (FinanceLedgerBalanceReproductionTest.php) already demonstrates the portable alternative (`$db->getQueryBuilder()` + `createNamedParameter()`).

### BUG-2: FR-071 narrow-viewport — `overflow-x: auto` in AccountView.vue

**Confidence: high.**

`src/views/accounts/AccountView.vue` declares `overflow-x: auto;` at lines 532 and 689. The fr071NarrowViewport test (FR-071) requires visibility without horizontal scroll at 390px and explicitly rules out `overflow-x: auto` because it produces the scrollbar the requirement forbids. This is a production code compliance failure, not a test defect.

### BUG-3: FR-071 typography floor — sub-16px font sizes and unresolved tokens

**Confidence: high.**

Multiple production Vue components declare font sizes below the 16px FR-071 floor (CalendarDatePicker.vue 13px, HolderAccountList.vue 10px–14px) or use unresolvable relative units (`0.75em`, `inherit`, `var(--default-font-size)`). The typography gate requires all user-facing text to resolve to ≥16px absolute lengths. Production code violates the floor.

### BUG-4: Dashboard currency formatting — wrong Persian decimal separator

**Confidence: high.**

`tests/Frontend/Component/Dashboard.spec.ts:192` expects `۱٬۲۳۴٫۵۶ USD` (Arabic-Indic decimal comma `٫`, U+066B) but receives `۱٬۲۳۴.۵۶ USD` (ASCII period `.`). The metric derivation formats the decimal fraction with the wrong separator for Persian locale. Production code defect in currency/amount formatting.

### BUG-5: PurchaserFlow save-in-flight — test timeout

**Confidence: low (unverified).**

`tests/Frontend/Component/PurchaserFlow.spec.ts:2314` times out at 5000ms on "disables the single save action while a save is in flight." Could be a slow test (environment/dependency), a flaky timing assertion, or a genuine production deadlock. Requires reproduction before classification.

### BUG-6: BalanceAmount.vue null balance — unhandled rejection

**Confidence: medium.**

`src/components/finance/BalanceAmount.vue:21` accesses `props.balance.amountMinor` in a computed property without a null guard. When `props.balance` is null (as occurs in RechargeDialog.spec.ts), Vue throws `TypeError: Cannot read properties of null (reading 'amountMinor')`. Production code lacks null-safety for the `balance` prop.

### BUG-7: PHPUnit scope — fixture-only coverage, full suite never executes

**Confidence: high.**

`scripts/dev/phpunit` exits 0 after running only `FinanceFixtureIntegrityTest.php` because that standalone script calls `exit()` at line 236, killing the phpunit process before the unit/integration/contract testsuites execute. T001's acceptance criterion ("`scripts/dev/phpunit` baseline passes") is satisfied trivially but provides false confidence — the full backend regression suite never runs.

## Proposed Remediation

### BUG-1 — Portability raw-SQL (preferred)

Replace raw `executeQuery()` SQL literals in the two test scripts with Nextcloud QueryBuilder (`$db->getQueryBuilder()`) or repository methods, matching the pattern already used in `FinanceLedgerBalanceReproductionTest.php` (lines 141–149). Preserve every financial and fixture-integrity assertion unchanged. Do not disable or weaken `scripts/portability-check.js`.

**Files likely to change:**
- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` (17 sites)
- `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php` (1 site)

**Tests to add or update:** No new tests needed — existing assertions must be preserved verbatim after the rewrite.

### BUG-2 — Narrow-viewport overflow (preferred)

Remove `overflow-x: auto;` from `src/views/accounts/AccountView.vue` lines 532 and 689, replacing with a FR-071-compliant narrow-viewport answer (e.g. responsive stacking via `@media`, or delegation to `ResponsiveTable` as used by `SheetListView`/`TransactionListView`).

**Files likely to change:**
- `src/views/accounts/AccountView.vue`

**Tests to add or update:** None — `fr071NarrowViewport.spec.ts` is the regression test and already fails on this offender.

### BUG-3 — Typography floor (preferred)

Raise all sub-16px `font-size` declarations to the floor or convert to absolute `px` tokens defined in `src/styles/app.scss`; resolve `var(--default-font-size)` references in CalendarDatePicker.vue lines 220 and 261 to a declared token; replace `font: inherit` (AccountLedgerTable.vue:395) and `0.75em` (BalanceAmount.vue:61) with resolvable absolute values.

**Files likely to change:**
- `src/components/common/CalendarDatePicker.vue`
- `src/components/finance/AccountLedgerTable.vue`
- `src/components/finance/BalanceAmount.vue`
- `src/components/finance/HolderAccountList.vue`

**Tests to add or update:** None — `typography.spec.ts` is the regression test and already fails on these declarations.

### BUG-4 — Dashboard decimal separator (preferred)

Fix the amount/metric formatting in the Dashboard metric derivation to emit the Arabic-Indic decimal comma `٫` (U+066B) for Persian locale instead of ASCII `.`.

**Files likely to change:**
- The metric formatting source referenced by `dashboardMetrics()` (to be located; likely `src/` formatting utility)

**Tests to add or update:** None — `Dashboard.spec.ts:192` is the regression test and already fails on this.

### BUG-5 — PurchaserFlow timeout

Reproduce the timeout to classify: if environmental/flaky, adjust test timeout or stabilize the async settlement; if a production deadlock, fix the save-in-flight guard.

**Files likely to change:**
- `tests/Frontend/Component/PurchaserFlow.spec.ts` (if timeout-only)
- `src/views/transactions/TransactionFormView.vue` or related save logic (if production deadlock)

**Tests to add or update:** Stabilize or lengthen the timeout if environmental.

### BUG-6 — BalanceAmount null balance (preferred)

Add a null guard for `props.balance` in `src/components/finance/BalanceAmount.vue:21` so the computed property does not throw when `balance` is null.

**Files likely to change:**
- `src/components/finance/BalanceAmount.vue`

**Tests to add or update:** Regression test rendering `BalanceAmount` with a null balance (or ensure the caller always passes a non-null balance).

### BUG-7 — PHPUnit scope (observation, no code fix in this batch)

No production code change. The structural issue is that `scripts/dev/phpunit` executes standalone scripts that call `exit()`, terminating the suite. Recommended bounded execution approach for T001 verification: run targeted suites explicitly:

```
scripts/dev/phpunit tests/Unit
scripts/dev/phpunit tests/Integration
scripts/dev/phpunit tests/Contract
```

or select specific test files rather than relying on a no-argument full-suite run. Do not modify `scripts/dev/phpunit` or `phpunit.xml`.

**Files likely to change:** none (assessment only).
**Tests to add or update:** none required — existing test files already exist; they simply aren't reached by the no-argument invocation.

## Alternatives (per bug)

### BUG-1 alternatives
- **Suppress via approved exception:** Add an `isApprovedException`-style allowlist for the two test files. Trade-off: weakens the portability gate; prohibited by mission ("Do not disable or weaken the portability checker"). Not recommended.
- **Leave as-is:** Test-only raw SQL does not affect production portability of `lib/`. Trade-off: `npm run check:portability` stays red, T001 baseline remains blocked. Not acceptable for T001 completion.

### BUG-2 alternatives
- **Replace `overflow-x: auto` with `overflow-x: hidden`:** Trade-off: clips content instead of scrolling — still violates FR-071's "without horizontal scroll" intent and may hide data. Not recommended.
- **Hand rows to `ResponsiveTable`:** Trade-off: larger refactor, matches the pattern used by `SheetListView`/`TransactionListView`. Recommended if removal alone is insufficient.

### BUG-3 alternatives
- **Lower the typography floor:** Trade-off: changes FR-071 requirement; not authorized. Not acceptable.
- **Declare `--default-font-size` as a CSS custom property:** Trade-off: the typography gate explicitly flags `var(` references as violations. Not acceptable without gate change (prohibited).

### BUG-4 alternatives
- **Format on the backend and send pre-formatted strings:** Trade-off: moves localization to the backend, breaks the currency-scale test expectation. Not recommended.
- **Use `Intl.NumberFormat` with `fa-IR` locale:** Trade-off: correct platform approach; matches the expected `٫` separator.

### BUG-6 alternatives
- **Default `balance` to `{ amountMinor: 0 }` prop default:** Trade-off: hides the null case rather than handling it; may mask caller bugs. Less preferred than an explicit null guard.

## Files likely to change (aggregate)

- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php`
- `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php`
- `src/views/accounts/AccountView.vue`
- `src/components/common/CalendarDatePicker.vue`
- `src/components/finance/AccountLedgerTable.vue`
- `src/components/finance/BalanceAmount.vue`
- `src/components/finance/HolderAccountList.vue`
- Dashboard metric formatting source (to be located)

## Tests to add or update (regression coverage)

- BUG-1: Existing fixture-integrity assertions must pass after raw-SQL→QueryBuilder rewrite (no assertion weakening).
- BUG-2: `fr071NarrowViewport.spec.ts` already covers this; must pass after fix.
- BUG-3: `typography.spec.ts` already covers this; must pass after fix.
- BUG-4: `Dashboard.spec.ts:192` already covers this; must pass after fix.
- BUG-5: Stabilize PurchaserFlow timeout test or add explicit async-settlement wait.
- BUG-6: Add `BalanceAmount` null-balance regression test.
- BUG-7: No new tests; use targeted `scripts/dev/phpunit tests/<suite>` invocations for bounded verification.

## Risks & Considerations

- **Financial data safety:** BUG-1 remediation touches test scripts that write to `nextcloud_iso_test` only (isolated test DB). No production financial records are affected. BUG-1 must not disable/weaken the portability checker.
- **No historical rewrite:** Per Constitution Principle II and the finance-ledger-balance-discrepancy assessment (BUG-7 precedent), no historical `balance_after_minor` or `balance_minor` rows may be rewritten.
- **BUG-5 classification uncertain:** timeout may be environmental; do not change production code until reproduced.
- **PHPUnit false green:** T001's acceptance criterion must be re-interpreted — a no-argument `scripts/dev/phpunit` exit 0 is not evidence of a green full backend suite.
- **Generated artifacts:** `js/` (342 files) and `css/` (47 files) are tracked Vite build outputs; `git status` is clean. Do not delete, restore, stage, or regenerate them.

## Open Questions

- [NEEDS CLARIFICATION: Is `scripts/dev/phpunit` expected to run the full suite, or is fixture-only coverage the accepted baseline for T001?]
- [NEEDS CLARIFICATION: The Dashboard metric formatting source file — which `src/` module implements `dashboardMetrics()` currency formatting?]
- [NEEDS CLARIFICATION: PurchaserFlow timeout — reproduce to determine environment vs production deadlock.]
- [NEEDS CLARIFICATION: Should the raw-SQL→QueryBuilder rewrite in test scripts preserve the exact SQL semantics, or is a behavioral equivalence acceptable?]

## Scope-Specific Findings

### Scope A — Portability

- **Exact locations of all 18 violations:** listed above under "Suspected Code Paths" (17 in FinanceFixtureIntegrityTest.php, 1 in FinanceLedgerBalanceReproductionTest.php).
- **Applicable rules:** `raw-sql` rule from `scripts/portability-check.js:145` (FR-077 / Decision 16), part of `npm run check:portability`.
- **Legitimate vs incorrect findings:** All 18 are legitimate portability defects — raw SQL literals bypass `OCP\DB`/`OCP\IDBConnection` abstractions. Not incorrect checker findings.
- **Existing portable patterns to reuse:** `$db->getQueryBuilder()` with `createNamedParameter()` (already used in FinanceLedgerBalanceReproductionTest.php), repository layer methods.
- **Smallest safe remediation:** rewrite each `executeQuery('...SQL...')` call to use QueryBuilder, preserving assertions.
- **Required regression tests:** none new — existing fixture-integrity assertions must pass unchanged after rewrite.

### Scope B — Frontend test failures

| # | Test | Failure | Root cause class |
|---|------|---------|------------------|
| B-2 | fr071NarrowViewport.spec.ts | `overflow-x: auto` in AccountView.vue | Production regression |
| B-3 | typography.spec.ts (2 tests) | sub-16px fonts, unresolved `var()` tokens | Production regression |
| B-4 | Dashboard.spec.ts | Persian decimal comma `٫` vs `.` | Production regression |
| B-5 | PurchaserFlow.spec.ts | 5000ms timeout | Environment/dependency (unverified) |
| — | Unhandled error in BalanceAmount.vue | `null.amountMinor` TypeError | Production regression |

Grouped as separate bugs because root causes differ (CSS overflow, typography tokens/floor, number formatting, test timeout, null-safety).

### Scope C — Generated artifacts

- **Affected paths:** `js/` (342 tracked chunk files), `css/` (47 tracked chunk files).
- **Tracked?** Yes — both `js/` and `css/` are tracked in Git.
- **Recommended handling:** Leave as-is. Do not delete, restore, stage, or regenerate. `git status` is clean; no user-owned changes detected.
- **Uncertainty:** None — working tree is clean; all js/css are committed build outputs.

### Scope D — Verification and execution boundaries

- **Actual PHPUnit scope:** `scripts/dev/phpunit` with no arguments executes only `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` (standalone script with `exit()` at line 236). The `unit`, `integration`, and `contract` testsuites declared in `phpunit.xml` do not run.
- **Fixture-only coverage vs full suite:** 20 fixture assertions pass; 100+ other test files are never reached. Not a complete backend regression suite.
- **Supported bounded execution method:** `scripts/dev/phpunit tests/Unit`, `scripts/dev/phpunit tests/Integration`, `scripts/dev/phpunit tests/Contract`, or `scripts/dev/phpunit tests/<path>/<TestFile.php>` for targeted runs. Do not modify `scripts/dev/phpunit` or `phpunit.xml`.
- **Implementation command vs workflow wrapper:** `scripts/dev/phpunit` is the implementation command; there is no separate full-cycle workflow wrapper for PHPUnit.

## Git Status

`git status --short` returned empty — the working tree is clean. No uncommitted changes, including in `js/` and `css/`.

## Outstanding Blockers

1. T001 acceptance criterion (`npm run check` passes, `scripts/dev/phpunit` baseline passes) is not satisfied: `check:portability` FAIL (18 violations), `npm run test` FAIL (5 failed + 1 error), and PHPUnit provides fixture-only coverage.
2. BUG-5 (PurchaserFlow timeout) root cause not yet classified — may block `npm run test` independently.
3. T003–T056 remain unauthorized; T001 must remain incomplete until its acceptance criteria are actually satisfied.

## Code Intelligence Path

Source-verified via direct file reads and command execution:
- `scripts/portability-check.js` (raw-sql rule at line 145)
- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` (17 raw-sql sites)
- `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php` (1 raw-sql site, QueryBuilder alternative pattern)
- `src/views/accounts/AccountView.vue:532,689` (overflow-x: auto)
- `src/components/common/CalendarDatePicker.vue:220,240,261` (typography violations)
- `src/components/finance/AccountLedgerTable.vue:395`, `BalanceAmount.vue:21,61`, `HolderAccountList.vue:491–570` (typography violations)
- `tests/Frontend/fr071NarrowViewport.spec.ts`, `tests/Frontend/typography.spec.ts`, `tests/Frontend/Component/Dashboard.spec.ts:186–193`, `tests/Frontend/Component/PurchaserFlow.spec.ts:2314`
- `phpunit.xml` (three testsuites), `scripts/dev/phpunit` (exit() termination at FinanceFixtureIntegrityTest.php:236)
- Constitution §VIII (js/** and css/** exclusions)

Code intelligence: CGC=<not needed>; Serena=<not needed>; Context7=<not needed>; source=<verified paths above>; tests=<executed: npm run check:portability (FAIL 18), npm run test (FAIL 5+1), scripts/dev/phpunit (exit 0, fixture-only)>.
