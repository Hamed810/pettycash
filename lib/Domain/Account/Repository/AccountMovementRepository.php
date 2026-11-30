<?php

declare(strict_types=1);

namespace OCA\PettyCash\Domain\Account\Repository;

use DateTimeImmutable;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;

/** @extends \IteratorAggregate<int, AccountMovement> */
interface AccountMovementRepository
{
    public function findById(int $id): ?AccountMovement;
    public function findByCommandId(string $commandId): ?AccountMovement;

    /**
     * The one consumption recorded against a revision, if there is one.
     *
     * Declared `int|string` because the two forms are both genuinely in use and the previous
     * signature pretended otherwise. The table's `source_revision_id` is a surrogate key and the
     * MariaDB adapter queries it as one; the aggregate carries the revision's **public** UUID, and
     * so does `contracts/ocs-api.yaml`, which declares `sourceRevisionId` as `format: uuid`. A
     * signature that admitted only the surrogate form therefore could not be called correctly
     * with the value the domain holds.
     *
     * This lookup is what FR-040's uniqueness rests on, together with the unique index on
     * `source_revision_id`, so an implementation that cannot match what it is given reports
     * "no consumption" for a consumption that exists — the one answer that hides a double charge.
     */
    public function findBySourceRevisionId(int|string $sourceRevisionId): ?AccountMovement;

    /** @return list<AccountMovement> */
    public function findByAccountId(int $accountId, ?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array;

    /**
     * One deterministic page of an account's ledger.
     *
     * Ordered `occurred_at DESC, id DESC`. The second key is not decoration: two movements may share an
     * instant (a settlement and a handover entered from the same note), and an ordering that stopped at
     * the timestamp would let the database return them in different orders on different executions —
     * which makes a page boundary able to show the same row twice or skip one.
     *
     * @return list<AccountMovement>
     */
    public function findByAccountIdPaged(int $accountId, int $offset, int $limit): array;

    /**
     * How many movements the account holds — the whole population, never the loaded page.
     *
     * The ledger's `total` is an independent count for the same reason the page is bounded: deriving it
     * from the page length would report `pageSize` for every account with more movements than one page.
     *
     * @param int $accountId surrogate `pettycash_accounts.id`
     */
    public function countByAccountId(int $accountId): int;

    /**
     * One deterministic filtered page of an account's ledger.
     *
     * Ordered `occurred_at DESC, id DESC`. Filter predicates are applied before pagination, so the
     * returned page is already the filtered slice and no whole-history load is required.
     *
     * @param array{from?: DateTimeImmutable, to?: DateTimeImmutable, type?: MovementType, search?: string|null} $filters
     * @return list<AccountMovement>
     */
    public function findByAccountIdPagedFiltered(
        int $accountId,
        int $offset,
        int $limit,
        array $filters
    ): array;

    /**
     * The filtered movement population, counted independently of any page.
     *
     * Uses the same filter predicates as `findByAccountIdPagedFiltered` so `total` and the page
     * always describe the same population.
     *
     * @param array{from?: DateTimeImmutable, to?: DateTimeImmutable, type?: MovementType, search?: string|null} $filters
     * @param int $accountId surrogate `pettycash_accounts.id`
     */
    public function countByAccountIdFiltered(int $accountId, array $filters): int;

    /**
     * The aggregate sheet-level movement for this sheet, if one has already been recorded.
     *
     * Only aggregate `CONSUMPTION` movements populate `sheet_public_id`; legacy per-transaction
     * movements and recharge rows keep it null. A unique index on this column enforces "exactly
     * one aggregate movement per sheet", so this lookup returns at most one row.
     *
     * Added for Feature 011 (T006, A01): settlement-mode discrimination needs to tell whether a
     * sheet has already settled in aggregate mode before deciding whether to post another movement.
     *
     * @param string $sheetPublicId the Cost Sheet's public UUID
     * @return AccountMovement|null
     */
    public function findAggregateMovementBySheetPublicId(string $sheetPublicId): ?AccountMovement;

    /**
     * Legacy per-transaction consumption movements belonging to this sheet's transactions.
     *
     * Resolves the `source_revision_id` → revision → transaction → sheet chain, so a movement
     * counts as belonging to this sheet when its revision belongs to one of this sheet's
     * transactions. Legacy movements carry `sheet_public_id = NULL`; this query is how the
     * settlement engine recognises a sheet that settled under the per-transaction rule and must
     * continue under it (Feature 011, D2).
     *
     * Added for Feature 011 (T006, A01).
     *
     * @param int $sheetDbId surrogate `pettycash_sheets.id`
     * @return list<AccountMovement>
     */
    public function findLegacyConsumptionMovementsForSheetId(int $sheetDbId): array;

    /**
     * All aggregate sheet-level consumption movements.
     *
     * Only aggregate `CONSUMPTION` movements populate `sheet_public_id`; legacy per-transaction
     * movements and recharge rows keep it null. Used by `ChargedAccountScope` to derive
     * charged-account eligibility from the movement's provenance: the sheet's transactions
     * whose effective final outcome is APPROVED, their finance approval decisions, and the
     * actual approving actors.
     *
     * Added for Feature 011 (T019, A04): charged-account reporting eligibility is per-officer
     * and derives from effective approval contributions to posted aggregate movements, not
     * from synthetic per-officer charge events.
     *
     * @return list<AccountMovement>
     */
    public function findAggregateMovements(): array;

    /**
     * Public UUIDs of every aggregate (sheet-level) consumption movement.
     *
     * Used by `ChargedAccountScope` to distinguish aggregate-origin charge events from legacy
     * per-transaction charge events when deriving charged-account eligibility: an `ACCOUNT_CHARGED`
     * event whose `after_json.movement_id` references one of these IDs comes from aggregate
     * settlement and must not independently grant eligibility to its trigger actor.
     *
     * @return list<string>
     */
    public function findAggregateMovementIds(): array;

    public function save(AccountMovement $movement): void;
}