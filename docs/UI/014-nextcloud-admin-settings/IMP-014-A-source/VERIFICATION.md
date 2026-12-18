# Verification — actual authoring checks

Source baseline: uploaded archive `pettycash-main (6).zip`; SHA-256 `96b9ceb49d7baf8cda77add15c1278a4d88093072d715901b88a89f72ffcf243`. The archive contains the full Feature 014 task ledger, specification/planning files, and approved design. No live Git access. No task checkboxes modified.

| Check | Actual result |
|---|---|
| Compare exact paths to original archive | 32 files changed (17 new, 15 modified); no deleted files |
| PHP syntax, PHP 8.4.24 | All 8 changed PHP files passed `php -l` |
| XML and SVG parsing | Passed; one direct-child settings registration with one admin form and section; version 1.3.2. XML well-formedness, not a local Nextcloud XSD validation. |
| TypeScript syntax / transpilation, Node 22 | 18 changed TS modules and Vue SFC script blocks passed TypeScript transpilation; not full Vue template compilation/typechecking |
| English/Persian catalogs | JS/JSON parity in both languages and same 24 new nonempty keys |
| Pure navigation helper | Local URL validation and six role/destination branches passed with document/window doubles |
| PHP boundary smoke | Five actor cases with minimal OCP interface doubles passed: authorization, form status, denied mount/assets, main-page URL hint, section id/icon. Not PHPUnit or live Nextcloud. |
| Patch applicability | `git apply --check` passed against pristine copies of the touched original files. No live Git writes. |
| Scope check | Specs, tasks, approved design, financial services, API contract, OCS routes and migrations byte-identical to snapshot. |

## Not executed here
`npm ci --offline --ignore-scripts --no-audit --no-fund` failed because the zwitch dependency was not cached (ENOTCACHED); registry DNS resolution was unavailable. The uploaded archive does not contain `node_modules` or PHP Composer vendor dependencies. Full Vue compilation/typecheck, Vitest, lint/stylelint, Vite build, PHPUnit, native host registration/runtime, official Chrome E2E, actual role sessions, theme/RTL/mobile screenshots and visual acceptance have not been verified. Tests are supplied for execution in the live isolated worktree/lab using `INTEGRATION.md`. Do not describe the candidate as verified, deployed or ready for release before those gates.
