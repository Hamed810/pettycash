# Bug Fix: Console-command inheritance — all three reset-and-seed commands extend Symfony Console Command

- **Slug**: console-command-inheritance
- **Fixed**: 2026-12-14
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

All three command classes now extend `Symfony\Component\Console\Command\Command` directly and call `parent::__construct()` in their constructors, so they are valid `Command` instances accepted by Nextcloud's `Application::add()`. The 13 class-not-found errors are eliminated; the commands register and instantiate successfully.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `lib/Command/ResetCommand.php` | modified | `final class ResetCommand extends Command`; `parent::__construct()` |
| `lib/Command/SeedCommand.php` | modified | `final class SeedCommand extends Command`; `parent::__construct()` |
| `lib/Command/ResetSeedCommand.php` | modified | `final class ResetSeedCommand extends Command`; `parent::__construct()` |

No business logic, options, exit codes, or environment-gate behavior changed. Command names, options (`--dry-run`/`-n`, `--confirm`/`-y`), exit codes (`Command::SUCCESS`/0, `Command::FAILURE`/1), and environment-gate precedence are unchanged and contract-compliant per `specs/013-dev-reset-seed/contracts/cli-commands.md`.

## Tests Added or Updated

No fix-specific tests added; coverage is the existing Feature 013 suites:
- `tests/Integration/ResetSeed/` — 18 tests, 54 assertions
- `tests/Unit/Application/ResetSeed/` — 84 tests, 260 assertions

## Local Verification

- `scripts/dev/phpunit tests/Integration/ResetSeed/` → **OK (18 tests, 54 assertions)**
- `scripts/dev/phpunit tests/Unit/Application/ResetSeed/` → **OK (84 tests, 260 assertions; 1 pre-existing deprecation, not a failure)**
- `php -l` on the stale-assertion test file → **No syntax errors**
- `git diff --check` → **OK**

## Deviations from Assessment

None. The fix matches the assessed remediation exactly.

## Follow-ups

- The separate `OCC Application::add()` incompatibility noted in the mission baseline remains an independent blocker and is not part of this bug record.
- No Nextcloud core, Symfony dependency, Composer file, schema, database, or backup changes were made.
