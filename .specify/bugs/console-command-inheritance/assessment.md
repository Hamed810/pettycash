# Bug Assessment: Console-command inheritance — OCC commands not recognized as Symfony commands

- **Slug**: console-command-inheritance
- **Created**: 2026-12-14
- **Source**: `/speckit.bug-test` mission; Feature `013-dev-reset-seed` (T021, T022, T029, T030, T032, T033)
- **Verdict**: valid
- **Severity**: high

## Report (summarized)

The three development/test reset-and-seed OCC commands — `pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed` — were not recognized as valid Symfony Console commands. Running them through `occ` produced class-not-found errors (13 distinct class-not-found errors across the command set) because the command classes did not extend `Symfony\Component\Console\Command\Command`, so Nextcloud's `Application::add()` could not register them as commands.

## Symptom

Invoking `occ pettycash:reset`, `occ pettycash:seed`, or `occ pettycash:reset-seed` failed before any business logic ran, with class-not-found errors rather than the environment gate or command output. No reset/seed execution was possible.

## Suspected Code Paths

- `lib/Command/ResetCommand.php` — class declaration
- `lib/Command/SeedCommand.php` — class declaration
- `lib/Command/ResetSeedCommand.php` — class declaration

## Root Cause Hypothesis

**Confirmed. Confidence: high.** Each command class extended a base type that was not `Symfony\Component\Console\Command\Command`, so the instances were not `Command` instances and could not be added to the Console application. The fix aligns all three declarations to `extends Command` with `parent::__construct()`.

## Contract Alignment

- **Feature 013, `specs/013-dev-reset-seed/contracts/cli-commands.md`**: commands are registered OCC commands (`pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) requiring Symfony Console `Command` inheritance for `Application::add()` registration.
- **AGENTS.md §8.1**: Preserve the Nextcloud application boundary and OCC command infrastructure; commands are presentation-layer Symfony Console commands.

## Proposed Remediation

Change each command class declaration to `extends Symfony\Component\Console\Command\Command` and call `parent::__construct()` in the constructor. Already applied in the current checkout.

## Open Questions

None. The separate `OCC Application::add()` incompatibility noted in the mission baseline is out of scope for this bug-test and remains an independent blocker.
