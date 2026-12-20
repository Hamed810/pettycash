<?php

declare(strict_types=1);

namespace OCA\PettyCash\Domain\Audit\Repository;

use DateTimeImmutable;
use OCA\PettyCash\Domain\Audit\AuditEvent;

/** @extends \IteratorAggregate<int, AuditEvent> */
interface AuditEventRepository
{
    public function findById(int $id): ?AuditEvent;
    public function findByPublicId(string $publicId): ?AuditEvent;
    /** @return list<AuditEvent> */
    public function findByTransactionId(int $transactionId, int $offset = 0, int $limit = 100): array;
    /**
     * How many events exist for this transaction, ignoring any window.
     *
     * Added for T319. `contracts/ocs-api.yaml:581` declares
     * `GET /transactions/{transactionId}/audit` as returning `AuditPage`, whose `PageMeta` requires
     * `total`, and no read produced one: `findByTransactionId()` bounds its result, so a count taken
     * from its return value describes the **page**, not the set.
     *
     * That distinction is the whole reason this method exists. A client that reads `total` as the
     * length of one page concludes the history ends there and stops paging, having silently missed
     * every later event on a record whose purpose is to be complete — US6/AC1 requires every
     * official event to be reachable, and `AccountControllerTest` already pins the same rule for the
     * account page ("total counts the ledger, not the page").
     *
     * Zero, not an exception, when nothing matches: every freshly created draft reaches this with no
     * recorded history yet.
     */
    public function countByTransactionId(int $transactionId): int;
    /** @return list<AuditEvent> */
    public function findBySheetId(int $sheetId, int $offset = 0, int $limit = 100): array;
    /** @return list<AuditEvent> */
    public function findByActorUid(string $actorUid, int $offset = 0, int $limit = 100): array;
    /** @return list<AuditEvent> */
    public function findByDateRange(DateTimeImmutable $from, DateTimeImmutable $to, int $offset = 0, int $limit = 100): array;
    /**
     * The distinct subjects an event type has been recorded against, as their `entity_id` values.
     *
     * FR-016 makes a charge an instance-wide fact — every finance officer shares one queue — so
     * "which accounts have been charged" is a question about the whole stream rather than about
     * one actor. No existing read answers it: the actor reads are scoped to a single uid, and the
     * date range returns events rather than subjects.
     *
     * Only the configuration stream defines `entity_id`; on the transaction stream this is
     * undefined rather than empty, and an implementation must refuse it instead of returning
     * nothing, because "no entity ids" and "wrong table" lead to opposite conclusions.
     *
     * @return list<string>
     */
    public function findEntityIdsByEventType(string $eventType, int $offset = 0, int $limit = 1000): array;

    /**
     * The distinct subjects one actor has been recorded against for an event type, as `entity_id`
     * values.
     *
     * A04: charged-account reporting eligibility is per-officer. An officer's charged accounts are
     * the subjects of that officer's own funding/charging events — not every event in the stream.
     * A rejecting trigger actor who wrote no charge appears nowhere here.
     *
     * Only the configuration stream defines `entity_id`; on the transaction stream this refuses.
     *
     * @return list<string>
     */
    public function findEntityIdsByEventTypeForActor(string $eventType, string $actorUid, int $offset = 0, int $limit = 1000): array;

    /**
     * Entity IDs an officer has personally funded or charged, as their `entity_id` values.
     *
     * Returns `ACCOUNT_FUNDED` and `ACCOUNT_CHARGED` events where `actor_uid` matches, but
     * excludes `ACCOUNT_CHARGED` events whose `after_json.movement_id` references an aggregate
     * (sheet-level) movement. Aggregate-settlement charges are recorded truthfully for audit
     * purposes — attributed to the trigger actor — but must not independently grant charged-account
     * eligibility to that actor. Eligibility from aggregate settlement comes only through source
     * #3 (effective approval contribution), not from the trigger's own charge event.
     *
     * An actor who wrote a legacy charge on an account that was later also charged by an aggregate
     * movement keeps eligibility from the legacy charge only if the legacy charge's movement_id is
     * not itself an aggregate movement — legacy movements carry `sheet_public_id = NULL`.
     *
     * Only the configuration stream defines `entity_id`; on the transaction stream this refuses.
     *
     * @param list<string> $aggregateMovementIds public UUIDs of aggregate movements
     * @return list<string>
     */
    public function findChargeEntityIdsForActor(string $actorUid, array $aggregateMovementIds): array;

    /**
     * The transaction IDs from the given set that have at least one event of the given type.
     *
     * Used to establish authoritative classification: a transaction is corrected/resubmitted
     * iff it has a `CORRECTED` audit event, written only by `ResubmitCorrection::execute()` on
     * successful resubmission. Revision number and supersedes references are insufficient —
     * legacy draft edits created numbered revisions (and supersedes links) without any genuine
     * correction cycle.
     *
     * @param list<int> $transactionIds transaction surrogate IDs
     * @return list<int> the subset of `$transactionIds` that have an event of type `$eventType`
     */
    public function findTransactionIdsWithEventType(string $eventType, array $transactionIds): array;

    /**
     * The revision IDs, among the given transactions, that have at least one event of the given type.
     *
     * This is the revision-specific form of `findTransactionIdsWithEventType()`: it associates
     * each CORRECTED event with both the transaction identity and the relevant official revision
     * identity (`revision_id`), so a transaction's `isCorrectedAndResubmitted` is true only when
     * its current active revision carries a CORRECTED event. A legacy revision that was never
     * resubmitted carries no such event, even if an earlier revision of the same transaction was
     * corrected.
     *
     * @param list<int> $transactionIds transaction surrogate IDs
     * @return list<int> revision IDs (surrogate keys) that have an event of type `$eventType`,
     *         scoped to the given transactions
     */
    public function findRevisionIdsWithEventType(string $eventType, array $transactionIds): array;

    public function save(AuditEvent $event): void;
}