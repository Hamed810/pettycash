# UX-012-02 — Purchaser Correction Experience — Design Notes

**Feature:** 012-returned-transaction-management
**Design package:** UX-012-02 (US2 only)
**Work type:** Standalone interactive UX prototype (design activity, not implementation)
**Artifact:** `docs/UI/012-returned-transaction-management/02-purchaser-correction.html`
**Owner visual approval status:** **APPROVED (2026-12-05)** — see the canonical record in `specs/012-returned-transaction-management/plan.md` (Constitution VII) and §14 below.

---

## 1. Purpose and scope

High-fidelity, self-contained HTML prototype of the returned-transaction correction
experience, modelled as an enhancement of the canonical purchaser transaction form
(`src/views/transactions/TransactionFormView.vue`). Design only — not application
implementation, not technical planning, and not a change to any specification,
contract, schema, permission, or workflow rule.

In scope: US2 correction (D1–D10). Out of scope: reviewer re-review (US3), revision
comparison (US4, UX-012-04), `speckit.plan`, `speckit.tasks`, implementation.

Visual baseline: the approved UX-012-01 Revision 3 prototype (final owner approval
2026-12-04). No parallel correction route, new workflow status, or separate
production form is introduced.

---

## 2. Requirement-to-design traceability

| Requirement | Design element |
|---|---|
| FR-012-020 (return reason, reviewer identity, stage, timestamp prominent; historical decisions read-only) | Amber return panel above fields (`returnPanelHtml`); read-only expandable decisions (`decisionsHtml`). |
| FR-012-021 (edit permitted fields; identity + prior revisions/decisions preserved) | Canonical fields editable; tx id / sheet id / currency read-only; prior revisions/decisions retained in fixtures. |
| FR-012-022 (inspect, inline-safe preview, download non-inline, add/remove when authorized, no rewrite) | Evidence list: active/inactive, inline preview, download-only (zip), upload, deactivate; history preserved. |
| FR-012-023 (persist draft without resubmit; labelled working correction, not official) | `saveDraft()` → persisted chip; distinct from official submitted revision. |
| FR-012-024 (conditional receipt at resubmit; name offenders; exempt not refused) | Server-derived `receiptRequired`; refusal toast + receipt note; exempt type resubmits. |
| FR-012-025 (guard cancel/Escape/nav/back/tab-close; pristine no prompt; Escape=Stay; no merge on 409) | Unsaved dialog (Stay/Discard/Save); Escape→Stay; pristine exit no prompt; conflict refetch without merge. |
| FR-012-026 (409 refetch, explain, retry fresh version) | Conflict banner with refetched values + retry. |
| FR-012-027 (success feedback; restart at Cost Center; retain revisions/decisions) | Success toast + resubmit note. |
| FR-012-028 (reach authorized revision history) | Decisions list shows revision linkage; revision entry point. |
| FR-012-029 (single canonical workflow; preserve identity/revisions/decisions/auth) | Same form; no parallel path. |
| FR-012-030 (unsubmitted draft not shown to unauthorized reviewer) | Not-authorized state discloses no data (prototype scope). |
| FR-012-080–083 (preserve rules; localizable; no API/DB/permission change) | Local-only, existing visual language, no endpoint/schema/permission change. |
| SC-012-002 (resubmit restarts at CC, retains revision/decisions) | Represented in success feedback + preserved fixtures. |
| SC-012-003 (receipt rule enforced; 0 false refusals) | Conditional receipt demo. |
| SC-012-007 (concurrent update refetch + fresh retry, 0 merge) | Conflict demo. |
| SC-012-008 (guard on all leaving events; pristine no prompt) | Guard demos. |
| SC-012-009 (fa RTL / en LTR, 390px no scroll, keyboard) | Verified in browser. |
| SC-012-010 (honest unavailable; 0 fabricated) | Not-authorized / load-failure states. |

Preserved: FR-047–051, FR-091–092, FR-005-022/024–026/036/041/047/074 (canonical
save/resubmit, receipt, evidence, effective-decision semantics).

---

## 3. Existing components and behavior to reuse

- `TransactionFormView.vue` — canonical form, `persist()`, `collectValidationErrors()`,
  `collectDraftErrors()`, `handleSaveDraft()`, `handleResubmit()`, `reloadAfterConflict()`,
  `refreshTransactionEvidence()`; read-only inherited currency; correction notice.
- `CalendarDatePicker.vue` — Persian/Gregorian date conventions (visual reference;
  reuse suitability deferred to planning).
- `EvidenceList.vue` / `EvidenceUploader.vue` / `EvidencePreview.vue` — active/inactive
  badges, inline-safe preview, download-only, upload progress/failure.
- `UnsavedChangesDialog.vue` + `useUnsavedChangesGuard.ts` — Stay/Discard/Save, Escape=Stay.
- `RevisionHistory.vue` — revision selection entry point.

---

## 4. Proposed visual and interaction choices

- Amber return panel above fields; return reason wraps and is fully readable (fa/en/mobile).
- Four draft-state chips (returned / unsaved / persisted / submitted) + official revision chip.
- Resubmit is the visually primary (large, primary) action; Cancel and Save Draft secondary.
- Evidence rows: icon, name, meta, active/inactive badge, preview/download/remove.
- Expandable read-only decisions with effective vs historical tags.
- Conflict banner replaces fields with refetched values; no merge.
- Meaning via text + glyph, not color alone; visible `:focus-visible`.

---

## 5. Demonstration scenarios (16, selectable)

Returned before correction; persisted draft; unsaved changes; return by CC / Senior /
Finance; multiple cycles; required receipt missing; receipt-exempt; evidence upload
failure; successful draft save; successful resubmission; failed resubmission;
concurrent conflict; not authorized; loading + load failure. All local fictional data.

---

## 6. Data and authorization limitations

Fixtures only; the prototype does not assume the correction/queue response already
exposes reviewer identity/role-at-return, return reason, draft flag, per-row
capability, or return timestamp. No API/schema/permission expansion is implied.

---

## 7. Canonical save/resubmit consistency observations (for Spec Kit planning)

- The canonical form treats **Save** (PATCH) and **Resubmit** (POST /resubmit) as
  distinct side effects; resubmit uses the full validation set incl. the server's
  `evidenceRequired`. The prototype mirrors this (draft save never requires a receipt;
  resubmit does when receipt-required).
- **Unsaved form edits/evidence changes are not automatically persisted by
  resubmission** in the canonical flow; the prototype keeps Save Draft explicit and
  does not imply resubmit persists un-saved edits. Any UX expectation that resubmit
  should auto-save edits is a mismatch to resolve in planning, not silently changed here.
- `409` refetches and replaces the form (no merge); mirrored.
- Production `CalendarDatePicker.vue` reuse and the responsive-toolbar 1201px issue are
  UX-012-01 planning obligations, not decided here.

---

## 8. Production planning obligations

- Provide Persian-calendar date selection in production (reuse existing component if
  suitable; verify in planning); English Gregorian; equivalent dates → equivalent results.
- Responsive filter-toolbar layout by content width (incl. 1201px observation) — UX-012-01.
- Confirm API data-availability for the fields shown from fixtures.
- Reuse the single canonical correction workflow; do not create a parallel path.

---

## 9. Verification summary

54/54 targeted Playwright checks passed in Google Chrome (channel `chrome`): D1–D10,
390px no overflow (fa/en), RTL/LTR, keyboard focus, toast lifecycle, zero console
errors. 12 screenshots in `screenshots/ux-012-02/`. This model does not support image
input; no pixel-level visual inspection is claimed. Owner visual approval **PENDING**.

---

## 10. Revision 2 — bounded correction and refinement (R01–R10)

Owner approved this refinement scope; final visual acceptance remains **PENDING**. The
overall visual design is preserved; the prototype was not recreated.

### 10.1 Corrected prototype defects (implemented behavior)
- **R01 Money input:** amount stored as integer minor units; input rendered in major
  units (`minorToMajor`), parsed deterministically (`majorToMinor`, string-based, rejects
  excess precision and non-numeric input, converts Persian/Arabic digits). Currency kept
  read-only and grouped with amount.
- **R02 Real state model:** `model = { official, draft|null, form, evidence, phase,
  notAuth, canCorrect, conflict, authoritative, demo }`. Rendering reads `form`; dirty =
  `form` vs (`draft`||`official`). Save persists `draft`; language switch never rewrites
  `form`/selection ids or user descriptions.
- **R03 Evidence:** visible Add Evidence + local file selection, simulated progress,
  success adds a real item, failure adds none, retry adds only on success, authorized
  deactivation (history kept), inactive history section, safe preview (images via Blob
  URL), real local download via Blob. Receipt qualification = active + receipt-type.
- **R04 Revision semantics:** official revision separate from working draft; save never
  advances it; success advances by 1, preserves history, resets effective decisions
  (effective = decision.revision === official.revision), restarts at Cost Center; failure
  does not advance; demo switch fully resets fixtures.
- **R05 Guard/navigation:** Stay/Discard/Save operational; Escape=Stay; pristine exit
  silent; save failure keeps dialog + values; sidebar/breadcrumb use the guard; simulated
  list destination + reopen restores persisted values.
- **R06 Conflict:** distinct local vs authoritative snapshots shown in a diff table; stale
  save refused (no persist, no success); explicit recovery loads authoritative (no merge).
- **R07 Authorization:** no-view hides identity/sheet/revision/amount/description/evidence/
  decisions and clears hidden content + stale toast; view-only keeps read-only info and
  disables mutations; loading/error show no authoritative data.
- **R08 Decisions/revisions:** effective vs historical tags from real revision semantics;
  expand/collapse indicator; View Revision History entry (limited fictional summary).
- **R09 Visual/l10n:** amount+currency grouping, visible Add Evidence, inactive history
  toggle, de-duplicated draft indicators, readable decisions, revision entry; demo labels
  rebuilt on language switch with selection preserved; Persian technical wording replaced;
  invalid/missing timestamps show an honest "Unavailable"; `lab` cost center added so all
  ids resolve; 390px accessible.
- **R10 Verification:** replaced label/flag checks with value-level scenarios A–J.

### 10.2 Scenario results (rev2)
**80/80 assertions passed across 10 scenarios (A–J)** in Google Chrome: A draft
persistence (values + unchanged official revision + discard→latest persisted); B language
switch (values/ids/dirty preserved); C evidence correction (refusal → add qualifying →
success); D multiple cycles (no premature increment, +1 on success, history preserved, no
stale after reset); E guard (Stay/Escape/Discard/Save-leave/pristine/save-failure/reopen);
F conflict (no overwrite, explicit recovery, fresh retry); G authorization (no-view/view-
only); H failed resubmission (revision/decisions/evidence/draft/values preserved); I money
precision (1.20/1235/5/8500000, precision rejection, leading/trailing zeros, persistence);
J localization/responsive (fa RTL/en LTR, 390px no overflow, keyboard focus, demo relabel).
15 screenshots in `screenshots/ux-012-02/rev2/`. Original `screenshots/ux-012-02/` kept.

### 10.3 Remaining prototype limitations
- Fictional content only; no external uploads; production Persian-calendar interaction is
  a planning obligation (native date input + localized hint in the prototype).
- Browser back/undo and tab-close/reload cannot be fully simulated in a standalone page;
  the guard covers cancel/Escape/in-app nav. Documented honestly.
- Data-availability/authorization boundaries in §6 unchanged.

### 10.4 Canonical save/resubmit planning obligations (proposed production behavior)
- The prototype models a **save-first** requirement before resubmit (canonical resubmit
  uses the stored version and does not auto-persist unsaved edits). A possible production
  UX improvement (auto-save-then-resubmit, or explicit save-first) is a planning
  obligation, not an approved production change.
- Conflict recovery discards local edits and loads authoritative values (canonical
  reload-without-merge); any friendlier merge UX is a planning obligation.
- Reuse production `CalendarDatePicker.vue`, `EvidenceList/Uploader/Preview`,
  `UnsavedChangesDialog`, `RevisionHistory` during implementation.

### 10.5 Owner visual approval status
**PENDING.** Implemented prototype behavior is distinguished from proposed production
behavior above; no production semantics were redefined.

---

## 11. Revision 3 — targeted acceptance corrections

Owner-approved targeted corrections; final visual acceptance remains **PENDING**. The
overall design is preserved; the Rev2 mission was not repeated.

### 11.1 Corrections (implemented prototype behavior)
1. **Review workflow & historical integrity:** `baseOfficial()` records the historical
   return decision at its **actual** returning stage (not hardcoded COST_CENTER);
   `resubmit()` no longer fabricates a return decision — the new official revision
   preserves prior decisions unchanged and starts with **zero** decisions; prior official
   snapshots are pushed to `model.history`; the amber return panel is hidden once submitted.
2. **Post-submission immutability:** after `phase==='submitted'` the Add Evidence control is
   disabled, deactivate controls are omitted, `onFileChosen`/`retryUpload`/`deactivateEvidence`
   guard on submitted, and an outstanding `simulateUpload` aborts without adding — read-only
   preview/download remain.
3. **Shared persistence & conflict protection:** `persistDraft()` is the single validated
   operation used by both `saveDraft()` and `guardSave()`; a stale save fails in both paths,
   values are preserved, and navigation completes only after success.
4. **Real simulated navigation:** `doNav()` swaps the correction card for a destination view
   (`#destView`); the returns-list destination offers Reopen, which restores the persisted
   draft (`reopenDraft()`), verified by value assertions.
5. **Valid fictional evidence:** `blobFor()` returns a valid 1×1 PNG, a `%PDF` document, an
   empty ZIP, or valid SVG by declared type; image preview decodes (naturalWidth 1), PDF uses a
   safe iframe, downloads match their declared type; unsupported types stay download-only.
6. **State preservation & cleanup:** no-view/loading/error clear field inputs, hints, identity,
   evidence, decisions, return panel and hidden details; the raw amount literal (including
   invalid input) is preserved across language switching and never coerced to 0; conflict field
   labels are localized; currency precision/validation unchanged.
7. **Minor visual:** `.amount-group` restored to a 3-column grid (removed `display:contents`);
   redundant draft-state strip removed (header chip is authoritative); inactive evidence
   collapsed initially; amber return panel and primary actions preserved.

### 11.2 Regression results (rev3)
**51/51 targeted regression assertions passed** in Google Chrome across the 8 mandatory
scenarios: (1) Finance→save→resubmit→rev+1, zero effective decisions, historical FINANCE stage,
snapshot preserved, panel hidden; (2) no evidence mutation after submit; (3) conflict→Cancel→
Save&Leave refused, values preserved, nav blocked; (4) save→leave→visible destination→reopen→
exact persisted values (input `12.35`); (5) image naturalWidth 1, PDF `%PDF`, PNG signature;
(6) no-view clears inputs/identity/evidence/decisions/return; (7) `1.234` retained across
fa→en with precision validation and amountMinor not zeroed; (8) 390px no overflow (fa/en),
visible focus, 3-col desktop amount grid, zero console errors. 15 screenshots in
`screenshots/ux-012-02/rev3/`; rev2 and original evidence preserved.

### 11.3 Remaining limitations / planning obligations
Unchanged from §10.3–10.4: fictional local content only; browser back/tab-close not fully
simulable; production Persian-calendar, save-first UX, conflict-merge UX, responsive-toolbar
1201px, and API data-availability remain planning obligations. Owner visual approval **PENDING**.

---

## 12. Revision 4 — bug-workflow corrections (`ux012-prototype-regressions`)

Bug workflow (`/speckit.bug.assess` → `/speckit.bug.fix` → `/speckit.bug.test`) applied to
the standalone prototype only. Owner visual approval remains **PENDING**; a passing technical
test is not owner visual approval.

| ID | Fix | Verified |
|----|-----|----------|
| B01 | `retryConflict()` syncs `model.rawAmount` to the authoritative amount (input/form/hint 11.19; persisted 1119). | pass |
| B02 | `guardDiscard()` restores `rawAmount` from baseline (input 1.20, internal 120). | pass |
| B03 | `isDirty()` includes invalid raw via `amountValid()`; `resubmit()` independently validates raw and refuses without revision/workflow change. | pass |
| B04 | Verified `esc()` applied to all user-controlled interpolations (evidence, conflict table, preview); malicious filename rendered literally, no script. | pass |
| B05 | `resubmit()` atomically clears upload timer/pending/progress; no late evidence mutation. | pass |
| B06 | `onFileChosen()` no-file path preserves in-flight upload, leaves idle idle, no orphan timer. | pass |
| B07 | `openRevisionHistory()` builds from actual snapshots (`history` + current) with honest `Unavailable`; no fabricated revisions. | pass |
| B08 | Conflict field labels localized via `field.*` (en/fa). | pass |

**Verification:** 29/29 assertions, 3× stable, Google Chrome channel `chrome`, 0 console
errors, 390px no overflow (fa/en), Rev3 preview/download preserved. Artifacts:
`.specify/bugs/ux012-prototype-regressions/{assessment,fix,test}.md`; rev4 evidence under
`artifacts/visual-review/ux012-prototype-regressions/rev4/`. No production source/spec/contract/
schema/permission/workflow/settlement/test changes; no dependencies; no UX-012-01 changes.

---

## 13. Final visual polish (R4-V01, R4-V02)

- **R4-V01 (Persian localization):** the conflict-recovery message now reads
  «…برای جلوگیری از بازنویسی، مقادیر مرجع از سرور بازخوانی شد…» (was «مقادیر authoritative
  بازخوانی شد»); the authoritative-description fixture value was likewise localized to
  «مقدار مرجع تازه در سرور». No English technical term remains in the Persian UI; English
  message unchanged; RTL preserved.
- **R4-V02 (XSS visual evidence):** new element screenshot of the evidence list shows the
  harmless payload filename `x<img src=x onerror="window.__xss=1">.png` rendered as literal
  text, no injected `<img>` element, no script execution, and functional preview/download.

**Verification:** 13/13 final-polish assertions passed in Google Chrome (`chrome`), 0 console
errors. New evidence: `artifacts/visual-review/ux012-prototype-regressions/rev4/04-fa-conflict-localized-final.png`,
`…/05-xss-filename-literal-visible.png` (prior rev4 screenshots preserved). Final-polish verification complete in Google Chrome (`chrome`).

---

## 14. UX-012-02 approval record

- **Status:** UX-012-02 (US2 purchaser correction, `02-purchaser-correction.html`) — **final owner visual approval granted** following the final visual-polish report (§13).
- **Approval date:** 2026-12-05.
- **Canonical record:** `specs/012-returned-transaction-management/plan.md` (Constitution VII per-design approval table).
- **Evidence:** `02-purchaser-correction.html`; `artifacts/visual-review/ux012-prototype-regressions/rev4/`.
- **Prototype approval is not production acceptance.** Final production acceptance remains a separate owner gate.