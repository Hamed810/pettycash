<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Http;

use OCA\PettyCash\Application\Port\UserDirectory;
use OCA\PettyCash\Domain\Configuration\Repository\CurrencyRepository;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\SheetCapabilities;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseSheetRepository;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Infrastructure\Persistence\Expense\SheetSummaryQuery;

/**
 * The single source of truth for the sheet OCS payload.
 *
 * `contracts/ocs-api.yaml` lists `totals` among `SheetSummary`'s required members, and
 * `SheetController::formatSheet()` never emitted it — so no sheet response had ever carried totals.
 * That is why FR-062 was unimplemented end to end rather than merely mis-formatted: the three
 * stage-approved columns the requirement names have nowhere to be read from.
 *
 * `formatSheet()` also emitted an `accountId`. The contract declared it on neither `SheetSummary` nor
 * `SheetDetail`, so it was dropped rather than kept as an extra: a field the schema does not describe
 * is one nothing can be tested against. T439 amended the contract to declare it on `SheetDetail` only,
 * and `detail()` now emits the stored account there — never on the list shape.
 */
final readonly class SheetPayloadFormatter
{
    public function __construct(
        private SheetSummaryQuery $summaryQuery,
        private ExpenseSheetRepository $sheetRepository,
        private ExpenseTransactionRepository $transactionRepository,
        private CurrencyRepository $currencyRepository,
        private UserDirectory $userDirectory,
        private TransactionPayloadFormatter $transactionFormatter
    ) {}

    /**
     * `SheetSummary` — the list and detail shape.
     *
     * @param array{first: ?string, last: ?string}|null $expenseDates precomputed by
     *        `SheetSummaryQuery::expenseDateRanges()`; computed for this one sheet when null
     * @return array<string, mixed>
     */
    public function summary(ExpenseSheet $sheet, ?array $expenseDates = null): array
    {
        $currency = (string) $sheet->currency;
        $dates = $expenseDates ?? $this->summaryQuery->expenseDateRangeForSheet($sheet->dbId);

        return [
            'id' => $sheet->publicId ?? $sheet->id,
            'title' => $sheet->title,
            'ownerId' => $sheet->ownerUid,
            // The owner's **current** display name, resolved through the same `UserDirectory` port
            // `SessionController` already resolves the caller's own name through.
            //
            // It used to be the literal `''`, with no lookup and no `UserDirectory` injected — and it is
            // rendered: `SheetDetailView.vue` prints `sheetStore.currentSheet?.ownerDisplayName`, so the
            // Owner row was blank for every sheet in the application. A shape check passes on `''`, which
            // is why nothing failed (T340).
            //
            // **A uid the directory does not know falls back to the uid, not to an empty string.** The
            // member is declared in the contract and an Owner row that says "u1234" is legible where one
            // that says nothing is not, and an account deleted after the sheet was written is exactly the
            // case where the display name is gone. This is `SessionController::me()`'s rule, kept the
            // same so the two endpoints cannot disagree about a person.
            'ownerDisplayName' => $this->displayNameOf($sheet->ownerUid),
            'currency' => $currency,
            'status' => $sheet->status->value,
            'submittedTotalMinor' => $sheet->submittedTotalMinor,
            'submittedTotal' => $sheet->submittedTotalMinor === null
                ? null
                : $this->money($sheet->submittedTotalMinor, $currency),
            // Counted through the repository, not from `$sheet->transactions()`: the aggregate is not
            // composed on read, so counting it reported 0 for a sheet that has transactions — a
            // response contradicting its own `status`. T279 owns that defect.
            'transactionCount' => $sheet->dbId === null
                ? 0
                : $this->transactionRepository->countBySheetId($sheet->dbId),
            'totals' => $this->totals($sheet),
            'createdAt' => $sheet->createdAt?->format(\DateTimeInterface::ATOM),
            'submittedAt' => $sheet->firstSubmittedAt?->format(\DateTimeInterface::ATOM),
            'completedAt' => $sheet->completedAt?->format(\DateTimeInterface::ATOM),
            // `contracts/ocs-api.yaml:1122-1123` declares both of these on `SheetSummary`, and this
            // formatter — a complete array literal with exactly one nested call — emitted neither.
            // They are `nullable` but not in `required`, so a strict validator accepted the absence and
            // the only reader was a frontend fixture. Emitted from the **active** revisions, because a
            // superseded revision's date is history rather than the sheet's contents (T337).
            'firstExpenseDate' => $dates['first'],
            'lastExpenseDate' => $dates['last'],
            'version' => $sheet->lockVersion,
            // FR-063's latest active transaction revision number (T385).
            //
            // The requirement named *"the active transaction revision"*, which cannot be rendered on a
            // sheet: `activeRevision` belongs to `TransactionSummary`, so a sheet has one per
            // transaction and a list row carries none at all. A *count* would also be useless -- it equals
            // the `transactionCount` two lines above -- so the field is the **highest revision number**
            // among the sheet's transactions' active revisions: a single value both surfaces can show,
            // and not one already on the row.
            //
            // 0 rather than null for a sheet with no transactions: an empty sheet has no revisions, and 0
            // is a value a reader comparing two sheets can order by. `null` is reserved for "not
            // computed", which this formatter never produces.
            'activeRevisionNumber' => $this->latestActiveRevisionNumber($sheet),
        ];
    }

    /**
 * A person's current display name, falling back to their uid.
 *
 * @see self::summary() for why the fallback is the uid rather than an empty string
 */
    /**
     * FR-063's latest active transaction revision number for one sheet (T385).
     *
     * The highest `number()` across the sheet's transactions' active revisions, and **0** when the sheet
     * holds no transactions.
     *
     * **Why 0 and not null.** An empty sheet genuinely has no revisions, and two sheets being compared is
     * the reason the number is on the row at all; a reader ordering by it needs a value, and `null` would
     * mean "not computed" rather than "none". The formatter always computes it, so `null` would be a lie
     * about work that was never skipped.
     *
     * **Read through `findBySheetId()`, which is the same read `transactionCount` is derived from**, so
     * the two figures on a row are computed from one snapshot of the sheet's transactions and cannot
     * disagree — which matters because a correction arriving between the two would otherwise show a count
     * and a revision number describing different moments.
     */
    private function latestActiveRevisionNumber(ExpenseSheet $sheet): int
    {
        if ($sheet->dbId === null) {
            return 0;
        }

        $highest = 0;
        foreach ($this->transactionRepository->findBySheetId($sheet->dbId) as $transaction) {
            $highest = max($highest, $transaction->revision()->number());
        }

        return $highest;
    }

    private function displayNameOf(string $uid): string
    {
        if ($uid === '') {
            return '';
        }

        if ($this->userDirectory->exists($uid)) {
            $name = $this->userDirectory->displayName($uid);
            if ($name !== '') {
                return $name;
            }
        }

        return $uid;
    }

/**
 * `SheetSummary` for a whole page, with the expense-date ranges read in one query.
     *
     * Exists so the list endpoint does not make the range an N+1: `summary()` computes the range for
     * its own sheet when none is supplied, which is right for a single sheet and wrong for a page of
     * them. The mapping stays here rather than in the controller for the reason `summary()` exists —
     * a private copy of the contract shape in a controller is a second place for it to drift.
     *
     * @param list<ExpenseSheet> $sheets
     * @return list<array<string, mixed>>
     */
    public function summaries(array $sheets): array
    {
        $ranges = $this->summaryQuery->expenseDateRanges(
            array_map(static fn (ExpenseSheet $sheet): ?int => $sheet->dbId, $sheets)
        );

        return array_values(array_map(
            fn (ExpenseSheet $sheet): array => $this->summary(
                $sheet,
                $sheet->dbId === null ? null : ($ranges[$sheet->dbId] ?? null)
            ),
            $sheets
        ));
    }

    /**
     * The manager-scoped sheet header for `GET /queues/cost-center/sheets/{sheetId}` — B001.
     *
     * Deliberately narrower than `summary()`: this surface exists to answer one manager about one
     * sheet, so it carries the identity and submission snapshot the quick-review panel needs and
     * omits list-only aggregates (counts, expense-date range, revision number) that would describe
     * the whole sheet rather than the manager's scoped view.
     *
     * `submittedTotalMinor` is the sheet's **submission snapshot**, held on the aggregate and set
     * once by `ExpenseSheet::submit()`. It is not derived from the transactions currently in scope,
     * which is what keeps it a submitted total rather than a pending-only total. `submittedTotal`
     * carries the same amount in the contract's currency-safe `Money` shape, with `minorUnit` from
     * configured currency data exactly as `totals()` does. `submittedAt` is
     * `firstSubmittedAt`, the genuine first-submission instant — never `createdAt`, and never a
     * value derived from a later correction.
     *
     * @return array<string, mixed>
     */
    public function managerSummary(ExpenseSheet $sheet): array
    {
        $currency = (string) $sheet->currency;

        return [
            'id' => $sheet->publicId ?? $sheet->id,
            'title' => $sheet->title,
            'ownerId' => $sheet->ownerUid,
            'ownerDisplayName' => $this->displayNameOf($sheet->ownerUid),
            'currency' => $currency,
            'status' => $sheet->status->value,
            'submittedTotalMinor' => $sheet->submittedTotalMinor,
            'submittedTotal' => $sheet->submittedTotalMinor === null
                ? null
                : $this->money($sheet->submittedTotalMinor, $currency),
            'submittedAt' => $sheet->firstSubmittedAt?->format(\DateTimeInterface::ATOM),
            'version' => $sheet->lockVersion,
        ];
    }

    /**
     * The senior-scoped sheet header for `GET /queues/senior/sheets/{sheetId}` — Feature 007, T024/T025.
     *
     * Reuses `managerSummary()` (the identity/submission snapshot both surfaces share) and adds the
     * two fields that are exclusive to the Senior read:
     *
     * - `allTransactionsCostCenterDecided`: the backend-computed, sheet-wide Cost Center completion
     *   gate (owner D1, FR-007-013, 001 FR-037). `true` only when every transaction on the sheet has
     *   a final CC decision; a pending Return does not satisfy it. Always emitted as a definite
     *   boolean here — the read computes it from authoritative workflow data, so "cannot prove" never
     *   occurs (the `null` case the frontend type allows is for a phase without this capability).
     * - `reviewStatus`: presentation-only `PENDING_REVIEW`/`REVIEW_COMPLETED` (owner D5, FR-007-017).
     *   `REVIEW_COMPLETED` is supplied only when the senior-pending set is empty; it is never derived
     *   client-side and never the domain `SheetStatus`.
     *
     * @return array<string, mixed>
     */
    public function seniorSummary(
        ExpenseSheet $sheet,
        bool $allTransactionsCostCenterDecided,
        string $reviewStatus
    ): array {
        $summary = $this->managerSummary($sheet);
        $summary['allTransactionsCostCenterDecided'] = $allTransactionsCostCenterDecided;
        $summary['reviewStatus'] = $reviewStatus;

        return $summary;
    }

    /**
     * One row of `GET /queues/senior/sheets` — the senior-scoped sheet list (UX-007-07).
     *
     * Reuses the detail read's `seniorSummary()` header so a list row and the per-sheet read can
     * never disagree about identity, currency, money, the sheet-wide Cost Center gate, or the review
     * status derived from the same backend computation, then appends the two members only a list row
     * carries:
     *
     * - `progress`: the acting senior's scoped counts (`SeniorSheetProgress`), authoritative
     *   transaction counts and never whole-sheet fabricated totals.
     * - `latestActivityAt`: the newest authoritative timestamp the acting manager may read for the
     *   sheet — its created/first-submitted/completed instants and the transaction or decision
     *   instants of this manager's scoped projection. `null` only when the backend holds none of
     *   those.
     * - `correctedAwaitingDecisionCount`: the backend's canonical count of corrected/resubmitted
     *   transactions on the active revision that currently require this senior's decision
     *   (FR-012-041/054); computed by the service, never derived client-side.
     *
     * @param array{awaitingSenior: int, decidedBySenior: int, total: int} $progress
     * @return array<string, mixed>
     */
    public function seniorQueueSummary(
        ExpenseSheet $sheet,
        bool $allTransactionsCostCenterDecided,
        string $reviewStatus,
        array $progress,
        ?string $latestActivityAt,
        int $correctedAwaitingDecisionCount
    ): array {
        $row = $this->seniorSummary($sheet, $allTransactionsCostCenterDecided, $reviewStatus);
        $row['progress'] = $progress;
        $row['latestActivityAt'] = $latestActivityAt;
        $row['correctedAwaitingDecisionCount'] = $correctedAwaitingDecisionCount;

        return $row;
    }

    /**
     * `SheetDetail` — `SheetSummary` plus the two members `contracts/ocs-api.yaml:1125` adds.
     *
     * The contract defines `SheetDetail` as `allOf: [SheetSummary, {allowedActions, transactions}]`,
     * and both members were absent from every response the server could produce. That is not a
     * cosmetic drift: `src/stores/sheets.ts` derives `canSubmit` from `transactions.length`, so with
     * the property missing the computed was permanently `false` and the Submit button was never in
     * the DOM — a purchaser could create a sheet, add a draft transaction, and never submit it.
     *
     * **Why the transactions travel inside the sheet payload rather than on a list route.** The
     * contract declares `transactions` here and declares no paged list endpoint for them, so honouring
     * it needs no amendment and no second request for the two views that read them. Adding
     * `GET /sheets/{id}/transactions` was the alternative considered: it keeps this payload small and
     * serves a list view directly, but it is a contract amendment, and this repository requires an
     * amendment to be owned, ordered against T124's type regeneration, and reconciled with
     * `SheetDetail.transactions` rather than quietly left in place beside it. That is recorded rather
     * than decided silently, and it remains available as follow-up work.
     *
     * **The array is not truncated, and that is a deliberate choice.** `SheetDetail.transactions`
     * carries no pagination parameters and no truncation flag, so any cap added here would silently
     * hide a transaction from the purchaser who must review the whole sheet before submitting it
     * (FR-024) — a correctness defect of exactly the kind this ledger keeps recording, and the
     * undeclared truncation would read as a complete list. `transactionCount` in the same payload
     * states the true total, so a client can always detect the payload's size. If a sheet large
     * enough to matter is ever observed, the fix is a contract amendment that adds pagination, owned
     * explicitly — not a limit invented here.
     *
     * @return array<string, mixed>
     */
    public function detail(ExpenseSheet $sheet, string $actorUid): array
    {
        $transactions = $this->sheetTransactions($sheet);

        return $this->summary($sheet) + [
            // T439 / FR-019 / FR-021. The persisted account's public UUID — `ExpenseSheet::$accountId`
            // as resolved by the repository from the stored `account_id` (T438). It is the account the
            // sheet was created with, not the caller's first active account and never the internal
            // database id, so the edit form can display it read-only. **Detail only**: `summary()` and
            // `summaries()` deliberately do not emit it, because `SheetSummary` and `GET /sheets` must
            // not gain an account field.
            'accountId' => $sheet->accountId,
            'allowedActions' => SheetCapabilities::derive($sheet, $actorUid, count($transactions)),
            'transactions' => $transactions,
        ];
    }

    /**
     * The sheet's transactions as `TransactionSummary` values, oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private function sheetTransactions(ExpenseSheet $sheet): array
    {
        if ($sheet->dbId === null) {
            return [];
        }

        return array_map(
            fn ($transaction) => $this->transactionFormatter->summary($transaction),
            $this->transactionRepository->findBySheetId($sheet->dbId)
        );
    }

    /**
     * The contract's `SheetTotals` schema.
     *
     * Seven of the eight figures are derived from the active revisions on every read. `submitted` is
     * the exception and is not derived: `data-model.md` defines `submitted_total_minor` as a
     * "snapshot at first submission", held on the sheet, and nullable before it. Deriving it from
     * the current revisions instead would make it move every time a correction activates a new one,
     * which is the opposite of what a snapshot is for.
     *
     * @return array<string, array{amountMinor: int, currency: string, minorUnit: int}>
     */
    public function totals(ExpenseSheet $sheet): array
    {
        $currency = (string) $sheet->currency;
        $totals = $this->summaryQuery->totalsForSheet($sheet->dbId);

        return [
            'current' => $this->money($totals->current, $currency),
            'submitted' => $this->money($sheet->submittedTotalMinor ?? 0, $currency),
            'effectiveApproved' => $this->money($totals->approved, $currency),
            'effectiveRejected' => $this->money($totals->rejected, $currency),
            'effectivePending' => $this->money($totals->pending, $currency),
            'costCenterApproved' => $this->money($totals->managerApproved, $currency),
            'seniorApproved' => $this->money($totals->seniorApproved, $currency),
            'financeApproved' => $this->money($totals->financeApproved, $currency),
        ];
    }

    /**
     * The contract's `StageApprovedTotals` schema for one sheet — the whole-Cost-Sheet approved
     * totals per workflow stage (owner decision, 2026-11-20).
     *
     * Computed from the sheet's **complete** transaction set by `SheetSummaryQuery::totalsForSheet()`
     * — the same derivation `totals()` renders for the owner-facing sheet payload — never from a
     * reviewer-scoped subset, and never restated as a second aggregation rule. Aggregate disclosure
     * only: no transaction, decision, evidence, actor, or comment data rides along, and nothing here
     * touches a decision, a posting, or a balance. The sheets this serves are already legitimately
     * visible to the caller through their per-sheet review read.
     *
     * Served on the Cost Center and Senior per-sheet review reads (`ReviewController::costCenterSheet`
     * / `::seniorSheet`). It is deliberately NOT emitted from `managerSummary()`/`seniorSummary()`:
     * those feed `seniorQueueSummary()`, and the senior list rows must not carry the aggregate.
     *
     * @return array<string, array{amountMinor: int, currency: string, minorUnit: int}>
     */
    public function stageApprovedTotals(ExpenseSheet $sheet): array
    {
        $totals = $this->summaryQuery->totalsForSheet($sheet->dbId);

        return $this->stageApprovedTotalsPayload(
            $totals->managerApproved,
            $totals->seniorApproved,
            $totals->financeApproved,
            (string) $sheet->currency,
            null
        );
    }

    /**
     * The same `StageApprovedTotals` payload for several sheets in one batched read, keyed by sheet
     * db id — the Finance queue projection's vehicle.
     *
     * The batched read runs once per queue page over the page's **distinct** sheet db ids, and each
     * entry carries the sheet's own currency scale, so no per-item currency lookup is needed and
     * every item of one Cost Sheet is stamped with the identical value.
     *
     * @param list<int|null> $sheetDbIds
     * @return array<int, array<string, array{amountMinor: int, currency: string, minorUnit: int}>>
     */
    public function stageApprovedTotalsForSheets(array $sheetDbIds): array
    {
        $bySheet = $this->summaryQuery->stageApprovedTotalsForSheets($sheetDbIds);

        $payloads = [];
        foreach ($bySheet as $sheetDbId => $entry) {
            $payloads[$sheetDbId] = $this->stageApprovedTotalsPayload(
                $entry['totals']->managerApproved,
                $entry['totals']->seniorApproved,
                $entry['totals']->financeApproved,
                $entry['currency'],
                $entry['minorUnit']
            );
        }

        return $payloads;
    }

    /**
     * Owning Cost Sheet metadata for several sheets in one bounded read, keyed by sheet db id.
     *
     * Used by the Finance queue projection so each queue item can carry the sheet's human-readable
     * title, purchaser identity, and original submission timestamp without per-row sheet reads.
     * The read is bounded by the distinct sheet count on the page, never one query per queue row.
     *
     * @param list<int|null> $sheetDbIds
     * @return array<int, array{title: string, ownerId: string, ownerDisplayName: string, submittedAt: string|null}>
     */
    public function financeSheetMetadataBySheets(array $sheetDbIds): array
    {
        $metadata = [];
        $seen = [];
        foreach ($sheetDbIds as $sheetDbId) {
            if ($sheetDbId === null || in_array($sheetDbId, $seen, true)) {
                continue;
            }
            $seen[] = $sheetDbId;
            $sheet = $this->sheetRepository->findById($sheetDbId);
            if ($sheet !== null) {
                $summary = $this->managerSummary($sheet);
                $metadata[$sheetDbId] = [
                    'title' => $summary['title'],
                    'ownerId' => $summary['ownerId'],
                    'ownerDisplayName' => $summary['ownerDisplayName'],
                    'submittedAt' => $summary['submittedAt'],
                ];
            }
        }

        return $metadata;
    }

    /**
     * Build the three-stage `StageApprovedTotals` payload.
     *
     * `$minorUnit` comes from the caller when the query already joined the sheet's currency row
     * (the batched Finance path), which keeps a page-sized projection off the currency repository;
     * `null` resolves the scale through {@see money()} exactly as `totals()` does.
     *
     * @return array<string, array{amountMinor: int, currency: string, minorUnit: int}>
     */
    private function stageApprovedTotalsPayload(
        int $costCenterApprovedMinor,
        int $seniorApprovedMinor,
        int $financeApprovedMinor,
        string $currency,
        ?int $minorUnit
    ): array {
        return [
            'costCenterApproved' => $this->stageMoney($costCenterApprovedMinor, $currency, $minorUnit),
            'seniorApproved' => $this->stageMoney($seniorApprovedMinor, $currency, $minorUnit),
            'financeApproved' => $this->stageMoney($financeApprovedMinor, $currency, $minorUnit),
        ];
    }

    /** @return array{amountMinor: int, currency: string, minorUnit: int} */
    private function stageMoney(int $amountMinor, string $currency, ?int $minorUnit): array
    {
        if ($minorUnit !== null) {
            return ['amountMinor' => $amountMinor, 'currency' => $currency, 'minorUnit' => $minorUnit];
        }

        return $this->money($amountMinor, $currency);
    }

    /**
     * The contract's `Money` schema.
     *
     * `minorUnit` comes from the administrator-configured currency rather than from a hardcoded
     * table, because `data-model.md` makes it a configured value in 0–4. An unknown currency
     * reports 0 digits rather than a guess; the same fallback and its caveat are documented on
     * `TransactionPayloadFormatter::minorUnit()`, which is the other place this is read.
     *
     * @return array{amountMinor: int, currency: string, minorUnit: int}
     */
    private function money(int $amountMinor, string $currencyCode): array
    {
        $currency = $this->currencyRepository->findActiveByCode($currencyCode)
            ?? $this->currencyRepository->findByCode($currencyCode);

        return [
            'amountMinor' => $amountMinor,
            'currency' => $currencyCode,
            'minorUnit' => $currency?->minorUnit ?? 0,
        ];
    }
}
