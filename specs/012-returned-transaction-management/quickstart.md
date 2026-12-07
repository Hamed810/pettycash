# Phase 1 Quickstart: Returned Transaction Management and Re-review

**Feature:** 012-returned-transaction-management | **Date:** 2026-12-06
**Plan:** [plan.md](./plan.md) | **Research:** [research.md](./research.md) | **Data model:** [data-model.md](./data-model.md) | **Contract delta:** [contracts/feature-012-contract-delta.md](./contracts/feature-012-contract-delta.md)

This is a **validation/run guide** for proving the feature works end to end. It contains no implementation code, model/service/controller bodies, migrations, or full test suites — those belong to `tasks.md` and the implementation phase. It references the data model and contract delta instead of duplicating them.

## 1. Prerequisites

- Nextcloud 34 lab running: `pettycash-lab-nextcloud-1`, `pettycash-lab-db-1`; lab URL `http://localhost:8081`; lab command `/home/ubuntu/projects/nextcloud-lab/bin/lab pettycash <command>`.
- Host tooling: Node/npm, `npm run check`, Vitest, `vue-tsc`, ESLint, Stylelint, Playwright.
- Official Google Chrome installed (`channel: 'chrome'`); a missing Chrome is a blocker — do not substitute another engine.
- PHP/Composer/PHPUnit/OCC run **only** via wrappers: `scripts/dev/phpunit`, `scripts/dev/occ`, `scripts/dev/composer`, `scripts/dev/in-container`, `scripts/dev/opcache-settle`, `scripts/dev/route-settle`, `scripts/dev/route-cache-clear`.

## 2. Seed data (fixtures for validation)

Create a fictional dataset covering:
- Returned transactions from all three review stages (Cost Center, Senior, Finance), from different reviewers, with distinct return reasons/timestamps.
- A transaction with an unsubmitted correction draft; a transaction without correction permission; a purchaser with no returned transactions.
- A sheet mixing initial submissions and corrected/resubmitted transactions (incl. a transaction returned by a different role, a superseded-revision historical approval, and a corrected transaction not yet eligible for a given reviewer).
- A transaction with multiple correction cycles (≥ 3 revisions) with decisions/audit events per revision.
- A sheet in `CORRECTION` (not `OPEN`); a receipt-required and a receipt-exempt expense type.
- Restricted/limited-authorization fixtures for honest-unavailable checks.

## 3. Run / load

- Open the app in the lab; sign in as each role (purchaser, Cost Center Manager, Senior Manager, Finance Manager).
- US1: open the returns workspace. US2: open a returned transaction's correction. US3: open each reviewer queue and a sheet's details modal. US4: open revision history/comparison from the correction experience (purchaser) and from the transaction card/inline expansion (reviewer).

## 4. Validation scenarios (expected outcomes)

### US1 — Purchaser returns workspace
- [ ] Each returned transaction appears once with transaction id, owning sheet id and title (owner-approved optional `sheetTitle` on `GET /returns`, D5), description, amount+currency, cost center, returning stage, returning reviewer (when authorized), return reason, return timestamp.
- [ ] Exactly four summary cards; the three stage counts sum to Total; each transaction counted once under its latest return stage; a zero-count stage shows 0.
- [ ] Counts unchanged by search/filter/sort/pagination; result count reflects the filtered set.
- [ ] Selecting a stage card applies its return-stage filter (unrelated filters preserved, pagination reset); selecting Total clears it (unrelated filters remain).
- [ ] `Correct` shown only when `allowedActions.canCorrect === true` and status is awaiting-correction (not conditioned on sheet `OPEN`); otherwise `View` only.
- [ ] Loading / empty / error+retry / permission-restricted (no data) states render honestly; `fa` RTL and `en` LTR at desktop and 390px; no horizontal scroll at 390px; keyboard visible focus; meaning not color-only.
- [ ] `409`/`422`/`404` from an action triggers refetch; stale action disappears.

### US2 — Purchaser correction
- [ ] Return reason, reviewer, stage, timestamp prominent; authorized historical decisions read-only.
- [ ] Edit permitted fields; save draft without resubmit (labelled working correction, not an official revision); identity + prior revisions/decisions preserved.
- [ ] Evidence: inline-safe preview, download non-safe, add/remove when authorized, no rewrite of stored evidence.
- [ ] Resubmit receipt-required type with no active receipt → refused, `422` names every offending transaction; receipt-exempt type without receipt → not refused for that reason.
- [ ] Unsaved guard on cancel/Escape/nav/back/tab-close; pristine form no prompt; Escape = Stay; no field merge on `409`.
- [ ] `409` refetches stored values, explains conflict, retry with fresh version succeeds.
- [ ] Successful resubmit: success feedback, restarts at Cost Center, prior revision viewable, historical decisions linked to original revisions; authorized revision history reachable.

### US3 — Reviewer re-review (each of the three roles)
- [ ] Sheet secondary count `1 returned transaction` / `N returned transactions` shown when > 0, hidden at 0, never replaces primary status.
- [ ] Corrected/resubmitted indicator + `rev N` on the card; not a new workflow status.
- [ ] Identification independent of returning role (all nine current-reviewer × returning-stage combinations).
- [ ] Return reason, reviewer, stage, timestamp, returned revision, authorized historical decisions, authorized comparison shown to the extent authorized; honest `Unavailable` otherwise.
- [ ] Three filters: All = Initial ∪ Corrected (no overlap, no duplicates); Initial and Corrected mutually exclusive.
- [ ] Effective vs historical distinguished; superseded approval never shown as effective; undelivered/empty/delivered tri-state correct.
- [ ] Ineligible corrected transaction not counted, no action, shown honestly; Finance `Awaiting correction` retention after reload; no unauthorized purchaser draft.
- [ ] `fa` RTL / `en` LTR at desktop and 390px; keyboard visible focus; no 390px h-scroll; dark theme; not color-only.

### US4 — Revision history and comparison
- [ ] Active + each historical revision identified; before/after field comparison with changed fields called out in text (not color-only).
- [ ] Evidence added/removed/replaced shown to the extent authorized.
- [ ] Each historical return reason and decision associated with its revision via `Decision.revisionId` / `AuditEvent.revisionId` when delivered; honest unavailable otherwise; never inferred.
- [ ] Multiple cycles presented chronologically and distinctly; read-only; no unauthorized purchaser draft; existing role-based visibility unchanged.

## 5. Automated checks (run in implementation phase)

- Backend: `scripts/dev/phpunit <test>` for projection, queue, authorization, revision/decision tests.
- Frontend units: targeted Vitest; `npm run typecheck`; scoped lint.
- Milestone gates: `npm run check`; `scripts/dev/phpunit`.
- Browser: Playwright `{ browserName: 'chromium', channel: 'chrome' }`, desktop + 390px, `fa`/`en`; screenshots under `artifacts/visual-review/<task-id>/<iteration>/`, cited by repository-relative path.

## 6. Stop condition

This quickstart is a guide only. Task generation (`/speckit.tasks`) and implementation (`/speckit.implement`) require separate owner authorization. Do not run the full matrix as blanket execution; run focused checks per authorized slice.