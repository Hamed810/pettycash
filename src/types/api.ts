// Type-only, and therefore erased at compile time: `reporting.ts` imports `ExportRequest` from this file
// the same way, so the two reference each other without a runtime cycle. `ReportPeriodName` is imported
// rather than restated because a period union written twice is a vocabulary that can disagree with itself —
// and a disagreement here would let a client send `period: 'week'` past a type that no longer matches the
// one `ReportFilters` enforces.
import type { ReportPeriodName } from './reporting'
// Type-only derivation source for the Feature 008 Finance projections appended at the end of this
// file: aliasing the canonical contract's generated components keeps this file and the wire from
// drifting apart — a contract amendment that reshapes a Finance projection fails the type-check.
import type { components } from '../generated/api'

export interface ApiErrorBody { code: string; message: string; commandId?: string; fieldErrors?: Record<string, string[]> }
/**
 * The `ocs.data` value of every error response, as `ErrorEnvelope` declares it.
 *
 * `OcsErrorMapper` nests the `Error` schema under `error`, so the client reads
 * `ocs.data.error.code` rather than `ocs.data.code`. Naming the wrapper here — instead of the
 * inline shape `http.ts` used to carry — is what keeps the third side of the same wire from being
 * written against the implementation instead of against the contract (T334).
 */
export interface ApiErrorEnvelope { error: ApiErrorBody }
export interface Page<T> { items: T[]; page: number; pageSize: number; total: number }
export interface CommandOptions { commandId?: string; expectedVersion?: number }

export class ApiError extends Error {
	public constructor(public readonly status: number, public readonly body: ApiErrorBody) {
		super(body.message)
	}
}

// Filter types
export interface SheetFilters {
	status?: string
	ownerId?: string
	currency?: string
	from?: string
	to?: string
}

export interface TransactionFilters {
	status?: string
	costCenterId?: string
	expenseTypeId?: string
	dateFrom?: string
	dateTo?: string
	amountMin?: number
	amountMax?: number
}

// Sheet types
/**
 * `POST /sheets`'s request body.
 *
 * **`accountId` is optional, and its absence is meaningful rather than merely unchecked** (T358). FR-020
 * resolves the account from the caller's own active accounts: none means the default rial account is
 * provisioned on this attempt and used, exactly one means it is used automatically, and several means the
 * caller must send this field. A zero-account purchaser therefore has no `accountId` to send — which is why
 * making it required made FR-020 unreachable from the interface, and why `contracts/ocs-api.yaml`'s
 * `SheetCreate.required` now names only `title`.
 *
 * Kept optional here in step with the contract rather than asserted against it: the generated
 * `src/generated/api.ts` derives the same optionality, and `check:openapi` is what holds this one to it.
 */
export interface SheetCreate { title: string; accountId?: string }

/**
 * `PATCH /sheets/{sheetId}`'s request body (T439).
 *
 * The pre-submission update is **title-only**, so it is deliberately not `SheetCreate`: that schema is
 * create-specific (its optional `accountId` selects or provisions the account for a *new* sheet, FR-020)
 * and reusing it declared a field the update must refuse. `expectedVersion` travels in the body rather
 * than beside it, so the request cannot be sent without a staleness guard.
 *
 * There is no `accountId` field. The sheet keeps the account it was created with; a body that supplies
 * `accountId` is schema-invalid and server-refused with `fieldErrors.accountId`, and a supplied value
 * does not authorize account replacement. That enforcement belongs to T440.
 */
export interface SheetUpdate { title: string; expectedVersion: number }

export interface SheetSummary {
	id: string
	title: string
	ownerId: string
	ownerDisplayName: string
	currency: string
	status: SheetStatus
	transactionCount: number
	totals: SheetTotals
	createdAt: string
	submittedAt: string | null
	completedAt: string | null
	firstExpenseDate: string | null
	lastExpenseDate: string | null
	version: number
	/**
	 * FR-063's latest active transaction revision number: the highest revision number among the active
	 * revisions of this sheet's transactions, and **0** when the sheet holds none.
	 *
	 * Added 2026-10-06 (T385). The requirement named *"the active transaction revision"*, which is a member
	 * of {@link TransactionSummary} — one per transaction — so a sheet has as many as it has transactions
	 * and a list row carries none at all. A count would be redundant with {@link SheetSummary.transactionCount},
	 * so the requirement is amended to name this value, which is a single figure both surfaces can render.
	 *
	 * Optional rather than required because the contract declares it `nullable`: `null` means the payload did
	 * not carry it, while `0` is the real answer for a sheet with no transactions.
	 */
	activeRevisionNumber?: number | null
}

export interface SheetTotals {
	current: Money
	submitted: Money
	effectiveApproved: Money
	effectiveRejected: Money
	effectivePending: Money
	costCenterApproved: Money
	seniorApproved: Money
	financeApproved: Money
}

export type SheetStatus =
	| 'OPEN'
	| 'COST_CENTER'
	| 'CORRECTION'
	| 'SENIOR'
	| 'FINANCE'
	| 'COMPLETED'
	| 'COMPLETED_WITH_REJECTIONS'

/**
 * Every `SheetStatus`, for controls that must offer the whole vocabulary.
 *
 * **Declared from the union rather than written beside it**, and typed as
 * `readonly SheetStatus[]`, for the same reason `ALLOWED_ACTION_KEYS` below is typed: a hand-written list
 * beside a union is two statements of one rule, and adding a member to the union without adding it here
 * produces a picker that is quietly missing an option — which on a filter is a *wrong answer*, because
 * the user narrows to a status they can see and the server has one the control does not offer.
 *
 * The `satisfies` clause means a member that is not a `SheetStatus` is a **compile** error rather than a
 * runtime surprise, and the element type widens the literal to the union so callers get `SheetStatus[]`
 * rather than a seven-element tuple.
 */
export const SHEET_STATUSES = [
	'OPEN',
	'COST_CENTER',
	'CORRECTION',
	'SENIOR',
	'FINANCE',
	'COMPLETED',
	'COMPLETED_WITH_REJECTIONS',
] as const satisfies readonly SheetStatus[]

export interface SheetDetail extends SheetSummary {
	/**
	 * The public UUID of the account this sheet is stored against (T439).
	 *
	 * This is the persisted account identity, not the caller's first active account: the detail payload
	 * carries the account the sheet was actually created with, so the edit form can display it
	 * authoritatively and read-only instead of guessing from list order. It is detail-only —
	 * `SheetSummary` and the Sheets List declare no account — and it is a response fact, not an update
	 * input: `SheetUpdate` accepts no `accountId`.
	 */
	accountId: string
	allowedActions: CapabilitySet
	transactions: TransactionSummary[]
}

export interface Money {
	amountMinor: number
	currency: string
	minorUnit: number
}

/**
 * Whole-Cost-Sheet approved monetary totals per workflow stage (owner decision, 2026-11-20;
 * contract `StageApprovedTotals`).
 *
 * Every figure is computed by the server (`SheetTotals`) from the sheet's **complete** transaction
 * set over the current active revisions — a stage's total counts the active revision's amount only
 * when that stage's authoritative decision on it is Approved. A Cost Sheet is single-currency, so
 * each total is one `Money` in the sheet's own currency: zero is a real derived answer, distinct
 * from a stage the responding surface cannot prove. Aggregate disclosure only: these totals widen
 * no transaction, evidence, actor, comment, or individual-decision visibility.
 */
export interface StageApprovedTotals {
	costCenterApproved: Money
	seniorApproved: Money
	financeApproved: Money
}

// Transaction types
export interface TransactionDraftWrite {
	expenseDate: string
	amountMinor: number
	description?: string
	costCenterId?: string
	expenseTypeId?: string
}

export interface TransactionSummary {
	id: string
	sheetId: string
	activeRevision: Revision
	stage: TransactionStage
	status: TransactionStatus
	finalOutcome: 'APPROVED' | 'REJECTED' | null
	/**
	 * Server-authoritative capability set for this transaction on the returns queue.
	 *
	 * Present only when the response carries it; `canCorrect` gates the per-row Correct action.
	 * Missing or `false` never enables correction (FR-012-009, FR-005-041).
	 */
	allowedActions?: AllowedActions
	/**
	 * Absent until a decision exists.
	 *
	 * `contracts/ocs-api.yaml` does not list `latestDecision` among `TransactionSummary`'s required
	 * properties, so a fresh draft has none. Declaring it non-optional is what forces every reader to
	 * either lie about it or cast, and a reader that lies renders a blank cell where a draft's "no
	 * decision yet" belongs.
	 */
	latestDecision?: Decision
	/**
	 * The owning Cost Sheet's whole-sheet stage-approved aggregate (owner decision, 2026-11-20).
	 *
	 * Emitted ONLY on `GET /queues/finance` items: every item of one Cost Sheet carries the identical
	 * sheet-level aggregate computed by the server from the sheet's complete transaction set. Deliberately
	 * absent from cost-center/senior queue items and from owner-facing transaction surfaces, so optionality
	 * here mirrors the contract exactly — a `undefined` value is "this surface does not disclose it", never
	 * a client-side reason to derive one.
	 */
	stageApprovedTotals?: StageApprovedTotals
	/**
	 * Owning Cost Sheet metadata, emitted ONLY on `GET /queues/finance` items (owner decision,
	 * 2026-11-22). The finance queue's transaction-scoped projection previously dropped these
	 * values, forcing `Purchaser unavailable` / `Date unavailable` fallbacks; they are reattached
	 * batched by sheet so no per-row lookup is needed. Absent from cost-center/senior queue items
	 * and from owner-facing transaction surfaces.
	 */
	sheetTitle?: string
	sheetOwnerId?: string
	sheetOwnerDisplayName?: string
	/** The genuine first-submission instant (`ExpenseSheet::firstSubmittedAt`), not the sheet's creation time. */
	sheetSubmittedAt?: string | null
	/**
	 * The active expense type's current receipt rule, as resolved by the server (FR-092).
	 *
	 * The readiness surface must not re-derive this from the expense-type catalog: the server publishes
	 * the exact flag submission will apply, and `false` is a real answer (including for a draft with no
	 * expense type yet), not "unknown".
	 */
	evidenceRequired: boolean
	evidenceCount: number
	version: number
	/**
	 * Server-authoritative corrected/resubmitted classification.
	 *
	 * True when the transaction's relevant official revision resulted from a successfully completed
	 * correction and resubmission cycle — established by the CORRECTED audit event written only by
	 * ResubmitCorrection::execute(). Never derived from revision number, supersedes references, or
	 * latest decision alone.
	 *
	 * Optional: absent means classification is not yet available or unknown, NOT "initial
	 * submission". Clients must not treat absence as false.
	 */
	isCorrectedAndResubmitted?: boolean
}

export interface TransactionDetail extends TransactionSummary {
	allowedActions: AllowedActions
	decisions: Decision[]
	/**
	 * FR-094: the server-computed effective-decision projection — at most one APPROVE/REJECT
	 * decision per stage (Cost Center, Senior, Finance), at most three entries in that order,
	 * recorded on the **active revision** only. `[]` is a real answer (draft, awaiting review,
	 * or a revision whose review concluded in a RETURN); a RETURN itself and an approval that
	 * preceded one on the same revision are never presented. Optional in the type because the
	 * contract schema does not require it and a pre-delivery server omits it: a consumer MUST
	 * treat `undefined` as "not yet delivered" and MUST NOT synthesize the projection from
	 * `decisions[]` or `status`. A delivered backend emits it on every detail read, including
	 * the embedded `DecisionResult.transaction`.
	 */
	effectiveDecisions?: Decision[]
	evidence: Evidence[]
}

/**
 * The manager's own state for one transaction, as the Batch 1 manager-scoped read returns it.
 *
 * Deliberately not the transaction's global `status`: `DECIDED_BY_MANAGER` means *this* manager
 * approved or rejected the current revision at Cost Center, while `RETURNED_FOR_CORRECTION` means
 * *this* manager returned it. Neither is a sheet-wide or Senior-eligibility claim (FR-006-047/048).
 */
export type ManagerTransactionState =
	| 'AWAITING_MANAGER_DECISION'
	| 'DECIDED_BY_MANAGER'
	| 'RETURNED_FOR_CORRECTION'

/** `GET /queues/cost-center/sheets/{sheetId}`'s sheet header. */
export interface ManagerSheetSummary {
	id: string
	title: string
	ownerId: string
	ownerDisplayName: string
	currency: string
	status: SheetStatus
	submittedTotalMinor: number | null
	submittedTotal: Money | null
	/** The genuine first-submission instant, not the sheet's creation time. */
	submittedAt: string | null
	version: number
	/**
	 * The sheet's whole-Cost-Sheet stage-approved aggregate (owner decision, 2026-11-20), computed
	 * from the sheet's complete transaction set — not the manager-scoped subset in this response's
	 * `transactions`. Required on this per-sheet read per the contract; readers still validate the
	 * runtime shape before presenting it, so an old/malformed payload renders honestly unavailable
	 * instead of a fabricated total.
	 */
	stageApprovedTotals: StageApprovedTotals
}

/**
 * Manager-scoped progress. `managerComplete` means only "nothing awaits this manager"; it is not
 * whole-sheet Cost Center completion and does not establish Senior eligibility.
 */
export interface ManagerSheetProgress {
	awaitingManager: number
	decidedByManager: number
	returnedForCorrection: number
	total: number
	managerComplete: boolean
}

export interface ManagerTransactionSummary extends TransactionSummary {
	managerState: ManagerTransactionState
	/** This manager's current-revision Cost Center decision; absent while awaiting. */
	managerDecision: Decision | null
}

export interface ManagerSheetReview {
	sheet: ManagerSheetSummary
	progress: ManagerSheetProgress
	/**
	 * Corrected/resubmitted transactions on the active revision that currently require this
	 * reviewer's decision (B01, FR-012-041/054). One canonical server-side calculation; excludes
	 * transactions awaiting purchaser correction and superseded revisions.
	 */
	correctedAwaitingDecisionCount: number
	transactions: ManagerTransactionSummary[]
}

/**
 * T026: how the guarded per-transaction detail read ended.
 *
 * `loading` is in flight; `loaded` means a detail is cached. The three failure states are kept
 * apart on purpose: `forbidden` is the server's refusal of this manager for this transaction,
 * `notFound` is no such transaction in the manager's scope, and `unavailable` is every other
 * failure. Rendering a refusal as "not found" — or either as a network fault — hides a broken
 * authorization boundary behind a message the reader cannot act on.
 */
export type ManagerTransactionReadState = 'loading' | 'loaded' | 'forbidden' | 'notFound' | 'unavailable'

// Senior manager review types (Feature 007 — additive).
//
// These mirror the Cost Center manager shapes (`ManagerSheetSummary`/`ManagerSheetReview` at 006,
// B001–B004) for the Senior stage. They are additive: nothing here edits an existing type, and the
// narrower `ExportRequest.resource` vocabulary stays closed until the additive `senior-queue` value
// is ratified (see the note at `ExportRequest` below).

/**
 * The acting Senior manager's own state for one transaction, as the Senior-scoped read returns it.
 *
 * Deliberately not the transaction's global `status`: `DECIDED_BY_SENIOR` means *this* manager
 * decided the current revision at Senior. It is never a sheet-wide verdict (FR-007-004).
 */
export type SeniorManagerTransactionState =
	| 'AWAITING_SENIOR_DECISION'
	| 'DECIDED_BY_SENIOR'

/** `GET /queues/senior/sheets/{sheetId}`'s sheet header (additive Senior read, backend-required). */
export interface SeniorSheetSummary {
	id: string
	title: string
	ownerId: string
	ownerDisplayName: string
	currency: string
	submittedTotalMinor: number | null
	submittedTotal: Money | null
	/** The genuine first-submission instant, not the sheet's creation time. */
	submittedAt: string | null
	version: number
	/**
	 * The backend-computed, sheet-wide Cost Center completion gate (owner D1, FR-007-013).
	 *
	 * This is the **only** source of Senior-queue eligibility: `true` only when the backend proves
	 * every transaction in the sheet has a final CC decision (Approve, Reject, or a Return corrected
	 * and then re-decided). **Authoritative only when the backend proves the sheet gate;
	 * `null` = cannot prove (this phase)** — a `null` sheet must not be shown, and never labelled
	 * "Waiting for Cost Center Review".
	 */
	allTransactionsCostCenterDecided: boolean | null
	/**
	 * Senior-queue presentation status (owner D5, FR-007-017).
	 *
	 * `REVIEW_COMPLETED` is supplied only when the senior-pending set is empty; the string is a
	 * Senior-queue presentation value, distinct from the domain `SheetStatus` (unchanged), and is
	 * never derived client-side. Completed sheets stay listed, read-only and non-actionable.
	 */
	reviewStatus: 'PENDING_REVIEW' | 'REVIEW_COMPLETED'
}

/** Senior-scoped progress; `total` is the sheet's senior-pending set from the loaded response only. */
export interface SeniorSheetProgress {
	awaitingSenior: number
	decidedBySenior: number
	total: number
}

/**
 * One row of `GET /queues/senior/sheets` (Feature 007, UX-007-07): the Senior-scoped sheet list
 * that retains completed sheets. Reuses `SeniorSheetSummary` so a list row and the per-sheet read
 * cannot disagree, and adds the two members only a list row carries. **The row carries no
 * transactions**: the acting senior's transaction list arrives only through the per-sheet read
 * (`SeniorManagerSheetReview`), never reconstructed from this row.
 */
export interface SeniorSheetListRow extends SeniorSheetSummary {
	/**
	 * The newest authoritative timestamp the acting senior manager may read for this sheet; `null`
	 * only when the backend holds none of those. Never fabricated from client input.
	 */
	latestActivityAt: string | null
	/** This senior's scoped progress; `total` is the sum of `awaitingSenior` + `decidedBySenior`. */
	progress: SeniorSheetProgress
	/**
	 * Corrected/resubmitted transactions on the active revision that currently require this
	 * senior's decision (B01, FR-012-041/054). Same canonical calculation as the other roles.
	 */
	correctedAwaitingDecisionCount: number
}

/**
 * The Finance sheet queue's three primary display states, in precedence order:
 * `AWAITING_DECISION` > `AWAITING_CORRECTION` > `REVIEW_COMPLETED`.
 *
 * Backend-computed on current-revision semantics (`GET /queues/finance/sheets`, bug
 * `finance-queue-status-and-sheet-retention`). Distinct from the domain `SheetStatus` and never
 * derived client-side.
 */
export type FinanceSheetStatus = 'AWAITING_DECISION' | 'AWAITING_CORRECTION' | 'REVIEW_COMPLETED'

/**
 * Finance-scoped progress for one sheet (current revisions only). `total` is the sum of the three
 * counts; it is not the sheet's overall transaction count.
 */
export interface FinanceSheetProgress {
	awaitingFinance: number
	decidedByFinance: number
	returnedForCorrection: number
	total: number
}

/**
 * The Finance sheet queue's sheet header: the owning Cost Sheet's identity, submission money and
 * status, plus the authoritative three-status Finance review status and current-revision counts.
 * Reuses the same shape as `GET /queues/finance/sheets` list rows so the list and any per-sheet
 * read cannot disagree.
 */
export interface FinanceSheetSummary {
	id: string
	title: string
	ownerId: string
	ownerDisplayName: string
	currency: string
	status: SheetStatus
	submittedTotalMinor: number | null
	submittedTotal: Money | null
	submittedAt: string | null
	version: number
	/**
	 * Authoritative three-status Finance review status, backend-computed on current-revision
	 * semantics. `AWAITING_DECISION` when at least one current active transaction legitimately
	 * requires a Finance decision; `AWAITING_CORRECTION` when no current Finance-pending
	 * transaction remains but at least one relevant transaction is returned for correction in a
	 * non-final cycle; `REVIEW_COMPLETED` only when all relevant Finance-visible lifecycles are
	 * terminal.
	 */
	financeStatus: FinanceSheetStatus
	/** Current-revision transactions awaiting a Finance decision (senior-approved or senior-rejected at the Finance stage). */
	financePendingCount: number
	/** Current-revision transactions returned from Finance for correction and not yet re-decided. */
	financeReturnedCount?: number
	/**
	 * The owning Cost Sheet's whole-sheet stage-approved aggregate (owner decision, 2026-11-20),
	 * captured from the queue item's authoritative payload — never derived from the finance-visible
	 * transaction subset. `null` when the list row did not carry one.
	 */
	stageApprovedTotals?: StageApprovedTotals | null
}

/**
 * One row of `GET /queues/finance/sheets` (bug `finance-queue-status-and-sheet-retention`,
 * Defect B): the Finance-scoped sheet list that retains decided and returned Cost Sheets.
 * Reuses `FinanceSheetSummary` so a list row and the per-sheet read cannot disagree, and adds
 * the members only a list row carries. The row carries no transactions: a sheet's transactions
 * arrive through the existing per-transaction detail reads, never reconstructed from this row.
 */
export interface FinanceSheetQueueItem extends FinanceSheetSummary {
	/**
	 * The newest authoritative timestamp the acting Finance manager may read for this sheet; `null`
	 * only when the backend holds none of those. Never fabricated from client input.
	 */
	latestActivityAt: string | null
	/** Finance-scoped progress; `total` is `awaitingFinance + decidedByFinance + returnedForCorrection`. */
	progress: FinanceSheetProgress
	/**
	 * Corrected/resubmitted transactions on the active revision that currently require a Finance
	 * decision (B01, FR-012-041/054). Independent of `financeReturnedCount`, which counts
	 * transactions returned from Finance and awaiting the purchaser.
	 */
	correctedAwaitingDecisionCount: number
}

/**
 * `GET /queues/finance/sheets/{sheetId}`'s sheet review projection (bug
 * `finance-queue-status-and-sheet-retention`): the retained Finance sheet header plus every
 * transaction of the sheet that has legitimately reached Finance review.
 *
 * The per-sheet read carries `stageApprovedTotals` on the sheet header (required here, optional on
 * the queue list rows) — aggregate disclosure only, never a transaction, evidence, or individual
 * decision. `allowedActions`, `decisions`, and `evidence` are read per-transaction through the
 * existing detail surface keyed by `id`.
 */
export interface FinanceSheetReview {
	sheet: FinanceSheetSummary & { stageApprovedTotals: StageApprovedTotals }
	progress: FinanceSheetProgress
	/** Corrected/resubmitted transactions on the active revision currently requiring a Finance decision (B01, FR-012-041/054). */
	correctedAwaitingDecisionCount: number
	transactions: TransactionSummary[]
}

export interface SeniorManagerSheetReview {
	/**
	 * The per-sheet read's sheet header, extended with the whole-sheet stage-approved aggregate
	 * (owner decision, 2026-11-20). The extension lives here — not on `SeniorSheetSummary` —
	 * exactly as the contract requires: the senior queue's list rows reuse that shared schema and
	 * must not pay a per-sheet aggregate computation for a list page, so the aggregate arrives only
	 * through this per-sheet read.
	 */
	sheet: SeniorSheetSummary & { stageApprovedTotals: StageApprovedTotals }
	progress: SeniorSheetProgress
	/** Corrected/resubmitted transactions on the active revision currently requiring this senior's decision (B01, FR-012-041/054). */
	correctedAwaitingDecisionCount: number
	transactions: Array<TransactionSummary & {
		seniorState: SeniorManagerTransactionState
		/** This manager's current-revision Senior decision; absent while awaiting. */
		seniorDecision: Decision | null
	}>
}

/**
 * Client-side filter state for the Senior sheet modal (owner D2, D7).
 *
 * Filters run over the proven-complete loaded set — never per-action requests. The toolbar is
 * limited to transaction search (id/description) and an expense-type multi-select; there is no
 * currency, amount-bound, attachment, or vendor filter (owner D7, FR-007-015).
 */
export interface SeniorFilterState {
	/** Free-text search by transaction id or description. */
	query?: string
	description?: string
	expenseTypeIds?: string[]
}

export type SeniorSortKey = 'amount' | 'expenseDate' | 'expenseType'
export type SeniorSortDirection = 'asc' | 'desc'

/** One active modal sort; a stable secondary tiebreak by transaction id keeps order deterministic. */
export interface SeniorSort {
	key: SeniorSortKey
	direction: SeniorSortDirection
}

/** Presentation Senior sheet row (derived from the proven-complete set, never persisted). */
export interface SeniorSheetQueueItem {
	/** The owning sheet's public uuid, or `''` when the summary carried none. */
	sheetId: string
	/**
	 * The server's sheet summary when this row came from `GET /queues/senior/sheets`.
	 *
	 * The list row already carries the complete `SeniorSheetSummary`; keeping it on the presentation
	 * row lets the modal render real identity even when the per-sheet transaction read is
	 * unavailable. Absent on legacy transaction-derived rows.
	 */
	sheet?: SeniorSheetSummary
	/**
	 * Senior-pending transactions. Empty for a row adapted from the sheet list: that endpoint
	 * carries counts and submission money only, never transactions. The modal loads the acting
	 * senior's transaction list through the per-sheet read.
	 */
	transactions: TransactionSummary[]
	/**
	 * The server's senior-scoped pending count (`progress.awaitingSenior`) for a list row, or the
	 * de-duplicated pending transaction count for a legacy transaction-derived row.
	 */
	transactionCount: number
	/**
	 * Per-currency totals (amounts group by `currency` + `minorUnit`; never a cross-currency total).
	 * A list row contributes the server's submission snapshot (`submittedTotal`), not a client sum
	 * of the senior-scoped transactions.
	 */
	totals: Array<{ currency: string; minorUnit: number; amountMinor: number }>
	/** The server's latest authoritative activity instant; `null` when none exists. */
	latestActivityAt: string | null
	costCenters: Array<{ id: string; name: string; code: string }>
	// Additive, server-supplied identity (Feature 007 UX-007-07): the queue rows now come from
	// `GET /queues/senior/sheets`, which carries these directly, so the queue surface no longer
	// needs a per-sheet detail read to render a title, owner, status or submitted instant. Absent
	// on a row the server did not supply them for, in which case the view keeps its unavailable
	// placeholders (FR-007-014).
	/** Human-readable sheet title, or `''`/absent when the list row supplied none. */
	title?: string
	/** The owner's display name from the list row, or `''`/absent when none was supplied. */
	purchaser?: string
	/** The server-computed Senior-queue presentation status (owner D5, FR-007-017), never derived. */
	reviewStatus?: 'PENDING_REVIEW' | 'REVIEW_COMPLETED'
	/** The genuine first-submission instant the list row supplied, or absent. */
	submittedAt?: string | null
	/**
	 * Corrected/resubmitted transactions on the active revision that currently require this
	 * senior's decision (B01, FR-012-041/054), carried from the server list row. `0` for a legacy
	 * transaction-derived row that carried no server count.
	 */
	correctedAwaitingDecisionCount: number
}

export interface Revision {
	id: string
	number: number
	expenseDate: string
	amount: Money
	description?: string
	costCenter: EntitySnapshot
	expenseType: EntitySnapshot
	createdBy: string
	createdAt: string
	// Additive (FR-012-087/D3): authoritative submission timestamp, recorded when the revision
	// was activated (initial submission or resubmission). Distinct from `createdAt`, which
	// records draft creation and can precede submission. Null when unavailable for legacy data.
	activatedAt?: string | null
	// Additive (FR-012-089/D4): reconstructed historical evidence membership for this revision
	// — which evidence was available at its submission time, not the transaction's current
	// evidence list. Empty array (`[]`) = confirmed absence of evidence. `null` = membership
	// unavailable (cannot be reliably reconstructed). Non-empty array = confirmed membership.
	evidence?: Evidence[] | null
	active: boolean
}

export interface EntitySnapshot {
	id: string
	code?: string
	name: string
}

export type TransactionStage =
	| 'DRAFT'
	| 'COST_CENTER'
	| 'CORRECTION'
	| 'SENIOR'
	| 'FINANCE'
	| 'FINAL'

export type TransactionStatus =
	| 'DRAFT'
	| 'AWAITING_COST_CENTER_REVIEW'
	| 'COST_CENTER_APPROVED'
	| 'COST_CENTER_REJECTED'
	| 'AWAITING_SENIOR_REVIEW'
	| 'SENIOR_APPROVED'
	| 'SENIOR_REJECTED'
	| 'AWAITING_FINANCE_REVIEW'
	| 'AWAITING_PURCHASER_CORRECTION'
	| 'COMPLETED_APPROVED'
	| 'COMPLETED_REJECTED'

export interface DecisionWrite {
	decision: 'APPROVE' | 'REJECT' | 'RETURN'
	explanation?: string
	expectedVersion: number
}

/**
 * One formal audit event, as `GET /transactions/{id}/audit` emits it
 * (T093/T098). The actor snapshot is historical — the identity and role at the
 * time — so a disabled or deleted user reads unchanged (FR-054).
 */
export interface AuditEvent {
	id: string
	eventType: string
	stage: string
	decision: string | null
	explanation?: string | null
	actor: ActorSnapshot
	before?: unknown
	after?: unknown
	occurredAt: string
	revisionId?: string
}

/** The three decisions a review stage can record. */
export type DecisionValue = 'APPROVE' | 'REJECT' | 'RETURN'

export interface Decision {
	id: string
	stage: 'COST_CENTER' | 'SENIOR' | 'FINANCE'
	decision: 'APPROVE' | 'REJECT' | 'RETURN'
	explanation?: string
	actor: ActorSnapshot
	decidedAt: string
	revisionId?: string
}

export interface ActorSnapshot {
	userId: string
	displayName: string
	role: string
}

export interface DecisionResult {
	decision: Decision
	transaction: TransactionDetail
	accountMutation?: AccountMutationResult
}

export interface Evidence {
	id: string
	transactionId: string
	revisionId: string
	name: string
	mediaType: string
	sizeBytes: number
	active: boolean
	uploadedBy: string
	uploadedAt: string
	deactivatedAt?: string | null
	/**
	 * Why the evidence was deactivated.
	 *
	 * Declared by `contracts/ocs-api.yaml` in T339 and emitted by the single `Evidence` formatter. It
	 * is the only observable of whether a file was *marked inactive* (FR-058, after submission) or
	 * deleted with its draft transaction, so a client that renders the difference has to have it.
	 */
	deactivationReason?: string | null
	/**
	 * Why and by whom the evidence was deactivated: the actor recorded in `deactivated_by`.
	 *
	 * Declared here for the frontend presentation only; the current formatter emission does not
	 * include it yet (backend gap, to be reported). Optional because it is absent until emitted.
	 */
	deactivatedBy?: string | null
}

// Configuration types
/**
 * A currency as `contracts/ocs-api.yaml`'s `Currency` describes it: the write fields plus the
 * optimistic-lock `version`.
 *
 * `minorUnit` is part of the type rather than a separate lookup because every amount the client
 * formats is divided by it — and a client that assumed 2 (as four views once did) printed rial
 * amounts a hundred times too small.
 */
export interface Currency {
	code: string
	name: string
	minorUnit: number
	active: boolean
	version: number
}

export interface CurrencyWrite {
	code: string
	name: string
	minorUnit: number
	active: boolean
	changeReason: string
}
/**
 * A cost center as `contracts/ocs-api.yaml`'s `CostCenter` describes it.
 *
 * A transaction is routed to the manager the server holds for this cost center (FR-032), so the
 * client sends the identifier and never the manager: an invented or stale manager assignment would
 * route the transaction to nobody.
 */
export interface CostCenter {
	id: string
	code: string
	name: string
	description?: string | null
	validFrom: string
	validTo: string | null
	active: boolean
	managerUserId?: string | null
	seniorManagerUserId?: string | null
	changeReason?: string | null
	version: number
}

/**
 * An expense type as `contracts/ocs-api.yaml`'s `ExpenseType` describes it.
 *
 * `evidenceRequired` is what decides whether FR-023's evidence rule applies to a transaction, so it
 * is part of the type rather than a separate lookup: reading it from anywhere else would let the
 * form demand evidence the configuration does not require, or omit evidence it does.
 */
export interface ExpenseType {
	id: string
	title: string
	description?: string | null
	evidenceRequired: boolean
	active: boolean
	version: number
}

export interface ExpenseTypeWrite {
	title: string
	description?: string | null
	evidenceRequired: boolean
	active: boolean
	changeReason: string
}

export interface CostCenterWrite {
	code: string
	name: string
	description?: string | null
	validFrom: string
	validTo?: string | null
	active: boolean
	managerUserId: string
	seniorManagerUserId: string
	changeReason: string
}

/**
 * A finance-officer assignment as the contract's `RoleAssignment` describes it.
 *
 * The role travels on the row (rather than being implied by the endpoint) because the roster this
 * renders lists who may settle expenses — and FR-016's shared queue means every officer sees every
 * finance-stage transaction, so the assignment is the fact under review, not the person alone.
 */
export interface FinanceAssignment {
	id: string
	role: string
	userId: string
	validFrom: string
	validTo: string | null
	active: boolean
	version: number
}

export interface FinanceAssignmentWrite {
	userId: string
	validFrom: string
	validTo?: string | null
	active: boolean
	changeReason: string
}

// Account types
export interface Account {
	id: string
	userId: string
	balance: Money
	active: boolean
	version: number
}

export interface AccountCreate {
	userId: string
	currency: string
}

export interface AccountCharge {
	amountMinor: number
	description: string
	occurredAt: string
	expectedVersion: number
}

/**
 * T409's active-state change: deactivation or reactivation of one account by an administrator.
 *
 * `active` is required and `expectedVersion` travels in `CommandOptions`, mirroring the charge
 * shape — the version guard is what makes two administrators acting at once safe rather than
 * last-write-wins.
 */
export interface AccountActiveUpdate {
	active: boolean
	explanation?: string | null
}

export interface Movement {
	id: string
	type: 'CHARGE' | 'CONSUMPTION'
	amount: Money
	balanceAfter: Money
	description: string
	/**
	 * The public UUID of the revision this movement settled, or `null` for a charge.
	 *
	 * Nullable rather than merely optional because `contracts/ocs-api.yaml` declares it
	 * `nullable: true` and the endpoint sends it on every row: an absent property and an explicit
	 * `null` are different answers here, because the first would leave "a charge, which no revision
	 * justifies" indistinguishable from a projection that forgot the field.
	 */
	sourceRevisionId?: string | null
	/**
	 * The originating Cost Sheet reference and title for an expense consumption; `null` for a
	 * recharge and for unresolvable or unauthorized chains. Both unresolved and unauthorized chains
	 * resolve to `null`; the distinction is not exposed to the purchaser. Reuses `FinanceSheetRef`.
	 */
	sheet?: FinanceSheetRef | null
	occurredAt: string
}

/**
 * Movement query-filter vocabulary: `all` keeps both recharges and consumptions, `charge` and
 * `consumption` narrow to one side. Mirrors the canonical `type` query parameter enum
 * (`all` / `charge` / `consumption`) — distinct from `Movement['type']`, which is `CHARGE` /
 * `CONSUMPTION` on the wire.
 */
export type MovementTypeFilter = 'all' | 'charge' | 'consumption'

/**
 * Optional movement filters applied server-side before pagination. Every member is optional so
 * existing callers that supply none keep the current unfiltered URL; only explicitly supplied
 * values are serialized by `listMovements`.
 */
export interface MovementFilters {
	from?: string
	to?: string
	type?: MovementTypeFilter
	search?: string
}

export interface AccountMutationResult {
	account: Account
	movement: Movement
}

export interface AccountMutationResult {
	account: Account
	movement: Movement
}

// Capability types
export type CapabilitySet = Record<string, boolean>

/**
 * The keys `TransactionPayloadFormatter::allowedActions()` emits, and no others.
 *
 * `CapabilitySet` is a free-form `Record<string, boolean>`, which is what let T335 ship: the filter
 * looked up `allowedActions[item.value.toLowerCase()]` — `approve`, `reject`, `return` — while the
 * server emits `canApprove`, `canReject`, `canReturn`. `undefined !== false`, so **every** option
 * survived for every role, and a free-form record cannot make a wrong key a compile error. Naming the
 * six keys here is what turns that lookup into a checked one: a key that is not in this union cannot
 * be indexed without a cast.
 */
export const ALLOWED_ACTION_KEYS = [
	'canApprove',
	'canReject',
	'canReturn',
	'canEdit',
	'canDelete',
	'canCorrect',
] as const

export type AllowedActionKey = typeof ALLOWED_ACTION_KEYS[number]

/**
 * All members optional because the contract's `CapabilitySet` names no properties, so a strict
 * validator accepts a payload that omits any of them.
 */
export type AllowedActions = Partial<Record<AllowedActionKey, boolean>>

/**
 * Which capability decides each decision, in one place.
 *
 * The mapping is the whole point of this constant: deriving the key from the decision value with
 * `toLowerCase()`/`capitalize()` is what produced `approve` instead of `canApprove`. Written out, a
 * decision added without its capability is a compile error rather than an option that silently
 * survives the filter.
 */
export const DECISION_CAPABILITY: Record<DecisionValue, AllowedActionKey> = {
	APPROVE: 'canApprove',
	REJECT: 'canReject',
	RETURN: 'canReturn',
}

/**
 * T026: a decision is possible only on an explicit server-granted `true`.
 *
 * `undefined` (the server said nothing) and `false` (the server refused) are different answers, and
 * both must gate the action off. Treating "not present" as "allowed" — the `!== false` mistake —
 * would enable a decision the server never offered, including for a transaction whose detail read
 * failed and therefore carries no capabilities at all.
 */
export function decisionAllowed(allowedActions: AllowedActions | null | undefined, decision: DecisionValue): boolean {
	return allowedActions?.[DECISION_CAPABILITY[decision]] === true
}

export interface SessionContext {
	userId: string
	displayName: string
	roles: Role[]
	capabilities: CapabilitySet
	/**
	 * The cost centres this caller is assigned to review (FR-004, FR-005).
	 *
	 * Required by the contract, so the store may read it without a `?? []` that would hide a server
	 * which stopped sending it. The codes — not public ids — because this is the vocabulary
	 * `ManagementReviewService::getManagedCostCenterCodes()` authorizes with and the one a transaction
	 * row carries as `costCenter.code` (T336).
	 */
	costCenterCodes: string[]
}

export type Role = 'PURCHASER' | 'COST_CENTER_MANAGER' | 'SENIOR_MANAGER' | 'FINANCE' | 'ADMINISTRATOR'

// Export types
/**
 * `POST /exports` request body, exactly as `contracts/ocs-api.yaml` names it.
 *
 * **The field is `fileFormat`, not `format`, and that is not a preference.** Nextcloud's OCS layer
 * reserves the request parameter `format` for envelope selection: `Request::getFormat()` reads
 * `getParam('format')` *before* the `Accept` header, and `OCSMiddleware` falls back to `xml` for any
 * value that is not a registered responder. A body field literally called `format` therefore both
 * fails the endpoint's own required-field check — the controller binds `fileFormat` and answers
 * `422` with `fieldErrors.fileFormat` — and forces the wrong response envelope. The contract documents
 * this at `ocs-api.yaml:1287-1293`; this interface carried `format` anyway, which is why every export
 * was refused.
 */
export interface ExportRequest {
	resource: 'sheet' | 'sheets' | 'transactions' | 'report' | 'audit' | 'evidence'
	fileFormat: 'csv' | 'xlsx' | 'pdf' | 'zip'
	ids?: string[]
	reportType?: string
	filters?: Record<string, unknown>
}

/**
 * `POST /exports` response — the contract's `ExportResult`.
 *
 * `data` is the artifact, base64-encoded, because Nextcloud's OCS layer wraps every body as JSON and
 * so cannot return raw artifact bytes. `mediaType` is the artifact's own type, not the envelope's,
 * which is what the client re-wraps the decoded bytes in: saving the envelope instead would produce a
 * file named `.csv` whose contents are `{"ocs":{"data":{…,"data":"<base64>"}}}`.
 */
export interface ExportResult {
	artifactName: string
	mediaType: 'text/csv' | 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' | 'application/pdf' | 'application/zip'
	format: 'csv' | 'xlsx' | 'pdf' | 'zip'
	byteSize: number
	rowCount: number
	/**
	 * FR-068: the period this artifact covers, and the range and zone it resolved to.
	 *
	 * **Present only when the request resolved a predefined `period`** — the contract makes the disclosure
	 * absent otherwise rather than present and null, so every field is optional here for that reason and not
	 * because the values are uncertain.
	 *
	 * Declared because `POST /exports` sends them. Without these four fields a client could not read the
	 * artifact's own period even if it wanted to, so the exported file's numbers would travel with no
	 * statement of the range or zone they cover — which is exactly what two users reconcile against each
	 * other. See `DownloadableExport.disclosure`.
	 */
	period?: ReportPeriodName
	resolvedFrom?: string
	resolvedTo?: string
	resolvedTimeZone?: string
	data: string
	artifactRemoved: boolean
}
// ---------------------------------------------------------------------------
// Finance Manager Account Management (Feature 008) — T023.
//
// The wire schemas below are **aliases of the canonical contract's generated
// types**, not restatements: `check:openapi` is what holds the generated file
// to `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, and deriving these
// names from it means a contract amendment that reshapes a Finance projection
// fails the frontend type-check instead of silently disagreeing with the wire.
// The only application-specific shapes are the two page envelopes that carry a
// sidecar object (`holder` / `account`) beside the items — the canonical
// `responses` render those arrays optional, and a page whose items list is
// optional would push `?? []` defensive fallbacks into every view.
// The plain paged reads reuse the established `Page<T>` envelope.
// ---------------------------------------------------------------------------

type FinanceSchemas = components['schemas']

/** A Finance-visible user identity: holder rows and completed-sheet purchasers. */
export type FinanceUserRef = FinanceSchemas['FinanceUserRef']

/** One row of `GET /finance/holders`: a user owning at least one petty-cash account. */
export type HolderSummary = FinanceSchemas['HolderSummary']

/**
 * One Finance-scoped holder account row of `GET /finance/holders/{holderUid}/accounts`.
 *
 * `version` is the optimistic-lock value the recharge write must send — it is not display-only —
 * and `balance` may be negative, which the owed-aware balance component presents, never clamps.
 */
export type HolderAccountSummary = FinanceSchemas['HolderAccountSummary']

/** The originating Cost Sheet of a consumption ledger row (public UUID reference + title). */
export type FinanceSheetRef = FinanceSchemas['FinanceSheetRef']

/** A sheet's approved-transaction count relative to its total; `null` on the wire for a recharge. */
export type ApprovalCounts = FinanceSchemas['ApprovalCounts']

/**
 * One authoritative row of `GET /finance/accounts/{accountId}/ledger`.
 *
 * Exactly one of `recharge`/`expense` is non-null, `occurredAt` is the persisted movement posting
 * timestamp, and `balanceAfter` is the persisted resulting balance — the client never derives
 * either (FR-008-014/018/019/023). There is deliberately no rejected-count field (FR-008-020).
 */
export type FinanceLedgerRow = FinanceSchemas['FinanceLedgerRow']

/** One row of `GET /finance/completed-sheets`: a terminal-only completed Cost Sheet summary. */
export type CompletedSheetSummary = FinanceSchemas['CompletedSheetSummary']

/** The actual financial posting of one completed transaction; `null` for a rejected transaction. */
export type FinancePosting = FinanceSchemas['FinancePosting']

/** The latest decision per stage (Cost Center, Senior, final Finance) of a completed transaction. */
export type FinanceDecisionStages = FinanceSchemas['FinanceDecisionStages']

/** Evidence metadata without content, URL, or token — content stays on the existing evidence endpoint. */
export type FinanceEvidenceMetadata = FinanceSchemas['FinanceEvidenceMetadata']

/** One terminal transaction of a completed Cost Sheet detail. */
export type CompletedSheetTransaction = FinanceSchemas['CompletedSheetTransaction']

/**
 * The read-only detail of `GET /finance/completed-sheets/{sheetId}`.
 *
 * Served only for a terminal sheet whose every transaction is terminal; the payload carries no
 * decision or mutation capability (FR-008-036/038).
 */
export type CompletedSheetDetail = FinanceSchemas['CompletedSheetDetail']

/** `GET /finance/holders/{holderUid}/accounts` — the holder identity beside the paged accounts. */
export interface FinanceHolderAccountsPage {
	holder: FinanceUserRef
	items: HolderAccountSummary[]
	page: number
	pageSize: number
	total: number
}

/** `GET /finance/accounts/{accountId}/ledger` — the account summary beside the paged ledger rows. */
export interface FinanceLedgerPage {
	account: HolderAccountSummary
	items: FinanceLedgerRow[]
	page: number
	pageSize: number
	total: number
}

/** One row of the read-only configuration audit workspace. */
export interface ConfigurationAuditEntry {
	id: string
	occurredAt: string
	actorIdentity: string
	actorRole: string
	entityType: string
	entityIdentity: string
	operation: string
	explanation?: string | null
	previousValue?: unknown
	newValue?: unknown
}

/** Aggregated configuration overview counts and attention items. */
export interface ConfigurationOverview {
	activeCostCenters: number
	validFinanceManagers: number
	activeExpenseTypes: number
	activeCurrencies: number
	accountHolders: number
	activeAccounts: number
	inactiveAccounts: number
	recentChanges: number
	attentionItems: ConfigurationAttentionItem[]
}

/** One attention item on the configuration overview. */
export interface ConfigurationAttentionItem {
	id: string
	entityType: string
	entityIdentity: string
	dueDate: string
	section: 'cost-centers' | 'finance-managers'
}
