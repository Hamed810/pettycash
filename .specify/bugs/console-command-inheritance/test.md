# Bug Verification: Console-command inheritance — all three reset-and-seed commands extend Symfony Console Command

- **Slug**: console-command-inheritance
- **Tested**: 2026-12-14
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: verified

## Summary

The inheritance defect is verified fixed. All three commands (`pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) instantiate successfully, are recognized as Symfony Console `Command` instances, and their names, options, exit codes, and environment-gate behavior are contract-compliant. Zero class-not-found errors remain.

## CLI Contract Comparison (`specs/013-dev-reset-seed/contracts/cli-commands.md`)

- Command names: `pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed` — match `#[AsCommand(name: ...)]` on each class.
- Options: `--dry-run`/`-n` and `--confirm`/`-y` (reset and reset-seed); `--dry-run`/`-n` only (seed) — match `configure()` on each class.
- Exit codes: `Command::SUCCESS` (0) / `Command::FAILURE` (1) — returned from each `execute()`.
- Environment gate: debug mode + `PETTYCASH_DEV_RESET_ALLOWED=1` checked first; `--confirm` never authorizes production execution — enforced in `execute()` catch of `EnvironmentGateException`.
- Dry-run output: contract mandates "Print combined report" for `pettycash:reset-seed --dry-run`; no exact dry-run wording is mandated. The implementation prints `Combined reset-and-seed dry run completed.` which is contract-compliant.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Integration suite | `scripts/dev/phpunit tests/Integration/ResetSeed/` | pass | 18 tests, 54 assertions, OK |
| Unit suite | `scripts/dev/phpunit tests/Unit/Application/ResetSeed/` | pass | 84 tests, 260 assertions, OK; 1 pre-existing deprecation, not a failure |
| Class instantiation | `new ResetCommand(...)`, `new SeedCommand(...)`, `new ResetSeedCommand(...)` in integration tests | pass | Covered by `CommandTester` in each command's integration test |
| PHP syntax | `scripts/dev/in-container php -l tests/Integration/ResetSeed/ResetSeedCommandIntegrationTest.php` | pass | No syntax errors |
| Whitespace | `git diff --check` | pass | OK |

## Stale Test Assertion Corrected

`tests/Integration/ResetSeed/ResetSeedCommandIntegrationTest.php::testDryRunReportsCountsWithoutChanges` asserted case-sensitive `'Dry run completed'` against the contract-compliant output `'Combined reset-and-seed dry run completed.'` (lowercase `d`), causing the single integration failure. Corrected to:

```php
$this->assertStringContainsString('Combined reset-and-seed dry run completed.', $tester->getDisplay());
```

All dry-run count and no-mutation assertions preserved; no assertions weakened. Exit code 0 assertion retained.

## Changed Files

- `tests/Integration/ResetSeed/ResetSeedCommandIntegrationTest.php` — corrected stale dry-run assertion string only.

All other working-tree modifications and untracked artifacts are pre-existing and were preserved; nothing was staged, committed, pushed, reset, or cleaned.

## Remaining Independent Blockers

- The separate `OCC Application::add()` incompatibility (noted in the mission baseline) remains unresolved and is out of scope for this bug-test. No convergence or OCC investigation was performed per the STOP condition.

## Conclusion

Inheritance defect classified **VERIFIED**: 18/18 integration tests passing, 84/84 unit tests passing, zero class-not-found errors, all three commands covered, no weakened assertions.
