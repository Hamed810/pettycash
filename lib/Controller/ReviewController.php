<?php

declare(strict_types=1);

namespace OCA\PettyCash\Controller;

use OCA\PettyCash\Infrastructure\Http\CommandId;
use InvalidArgumentException;
use LogicException;
use OCA\PettyCash\Application\Account\AccountPayloadFormatter;
use OCA\PettyCash\Application\DataIntegrity\UnreadableRecordData;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Application\Workflow\DecisionOutcome;
use OCA\PettyCash\Application\Workflow\FinanceQueue;
use OCA\PettyCash\Application\Workflow\FinanceSettlementService;
use OCA\PettyCash\Application\Workflow\ManagementReviewService;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\Repository\WorkflowDecisionRepository;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Http\OcsErrorMapper;
use OCA\PettyCash\Infrastructure\Http\SheetPayloadFormatter;
use OCA\PettyCash\Infrastructure\Http\TransactionPayloadFormatter;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;

class ReviewController extends OCSController
{
    /**
     * Set by {@see refuseBulkDecision()} when the request body names more than one transaction.
     *
     * A field rather than a returned response, because the check has to run **before** the command-id and
     * validation guards to be able to answer with its own reason: a caller who sent both a bulk field and no
     * command id should be told about the bulk field, since that is the one that cannot be satisfied by any
     * correction to the rest of the request.
     */
    private ?string $bulkRefusal = null;

    public function __construct(
        \OCP\IRequest $request,
        private ManagementReviewService $managementReviewService,
        private FinanceQueue $financeQueue,
        private FinanceSettlementService $financeSettlementService,
        private CurrentUser $currentUser,
        private OcsErrorMapper $ocsErrorMapper,
        private TransactionPayloadFormatter $payloadFormatter,
        private SheetPayloadFormatter $sheetPayloadFormatter,
        private AccountPayloadFormatter $accountFormatter,
        private WorkflowDecisionRepository $decisionRepository
    ) {
        parent::__construct('pettycash', $request);
    }

    /**
     * @param string $stage
     * @param int $page
     * @param int $pageSize
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function index(string $stage, int $page = 1, int $pageSize = 25): DataResponse
    {
        // `contracts/ocs-api.yaml` defines the path parameter as the kebab-case
        // slug `[cost-center, senior, finance]`, while the domain enum is backed
        // by SCREAMING_SNAKE_CASE, so the slug has to be translated rather than
        // passed through — otherwise every queue request is a 500.
        $workflowStage = match (strtolower(trim($stage))) {
            'cost-center' => WorkflowStage::CostCenter,
            'senior' => WorkflowStage::Senior,
            'finance' => WorkflowStage::Finance,
            default => null,
        };

        if ($workflowStage === null) {
            return $this->ocsErrorMapper->notFound('No such queue stage');
        }

        try {
            $result = match ($workflowStage) {
                WorkflowStage::CostCenter => $this->managementReviewService->getCostCenterQueue($page, $pageSize),
                WorkflowStage::Senior => $this->managementReviewService->getSeniorQueue($page, $pageSize),
                WorkflowStage::Finance => $this->financeQueue->getQueue($page, $pageSize),
                default => ['items' => [], 'total' => 0],
            };

            // Owner decision (2026-11-20): ONLY the finance queue stamps each item with its owning
            // Cost Sheet's whole-sheet `stageApprovedTotals` aggregate. The cost-center and senior
            // queues keep the plain `TransactionSummary` shape — the field is contract-absent there,
            // and their sheet aggregates belong to the per-sheet review reads.
            $items = $workflowStage === WorkflowStage::Finance
                ? $this->financeQueueItems($result['items'])
                : array_map([$this, 'formatSummary'], $result['items']);

            return new DataResponse([
                'items' => $items,
                'total' => $result['total'],
                'page' => $page,
                'pageSize' => $pageSize,
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e);
        }
    }

    /**
     * B001–B004: one sheet as the acting cost-centre manager may see it.
     *
     * A separate manager-scoped route rather than a widening of `GET /sheets/{sheetId}` or
     * `GET /queues/cost-center`: those surfaces already have owners and contracts, and making the
     * sheet detail role-dependent would change behaviour existing callers rely on. This path is
     * additive and its authorization is the service's active-manager scope.
     *
     * Unknown and out-of-scope sheets answer the same `404`. Distinguishing them would let a caller
     * enumerate sheets outside their cost centres, and FR-004/FR-005 make scope a server-side rule.
     *
     * @param string $sheetId
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function costCenterSheet(string $sheetId): DataResponse
    {
        try {
            $review = $this->managementReviewService->getCostCenterSheetForManager($sheetId);
            if ($review === null) {
                return $this->ocsErrorMapper->notFound('Sheet not found');
            }

            // Owner decision (2026-11-20): the sheet summary carries the whole-Cost-Sheet
            // `stageApprovedTotals` aggregate. It is stamped here rather than inside
            // `managerSummary()` because `seniorQueueSummary()` reuses that builder, and the senior
            // list rows must not carry the aggregate. Aggregate disclosure only: computed from the
            // sheet's complete transaction set, it widens no transaction, evidence, or
            // individual-decision visibility.
            $sheetPayload = $this->sheetPayloadFormatter->managerSummary($review['sheet']);
            $sheetPayload['stageApprovedTotals'] = $this->sheetPayloadFormatter->stageApprovedTotals($review['sheet']);

            $transactionItems = $review['transactions'];
            $summaries = $this->payloadFormatter->summaryBatch(
                array_map(static fn (array $item): ExpenseTransaction => $item['transaction'], $transactionItems)
            );

            return new DataResponse([
                'sheet' => $sheetPayload,
                'progress' => $review['progress'],
                'correctedAwaitingDecisionCount' => $review['correctedAwaitingDecisionCount'],
                'transactions' => array_map(
                    fn (array $item, array $summary): array => array_merge($summary, [
                        'managerState' => $item['state']->value,
                        'managerDecision' => $item['decision'] === null
                            ? null
                            : $this->payloadFormatter->decision($item['decision']),
                    ]),
                    $transactionItems,
                    $summaries
                ),
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, null, ['publicId' => $sheetId]);
        }
    }

    /**
     * Feature 007, T024/T025: one sheet as the acting senior manager may see it.
     *
     * Mirrors `costCenterSheet()` (B001–B004) for the Senior stage: additive, scoped by the
     * service's active-`SENIOR_MANAGER` assignments, and answering the same `404` for an unknown or
     * out-of-scope sheet so the path cannot confirm a sheet exists outside the caller's scope
     * (FR-007-056). The body carries the backend-computed sheet-wide gate
     * (`allTransactionsCostCenterDecided`) and the presentation `reviewStatus`.
     *
     * @param string $sheetId
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function seniorSheet(string $sheetId): DataResponse
    {
        try {
            $review = $this->managementReviewService->getSeniorSheetForManager($sheetId);
            if ($review === null) {
                return $this->ocsErrorMapper->notFound('Sheet not found');
            }

            return new DataResponse([
                // Owner decision (2026-11-20): the per-sheet read's sheet summary carries the
                // whole-Cost-Sheet `stageApprovedTotals` aggregate. Stamped here rather than inside
                // `seniorSummary()` because the senior list rows reuse that builder — the list must
                // not carry the aggregate. Aggregate disclosure only.
                'sheet' => $this->seniorSheetPayload($review),
                'progress' => $review['progress'],
                'correctedAwaitingDecisionCount' => $review['correctedAwaitingDecisionCount'],
                'transactions' => array_map(
                    fn (array $item): array => $this->formatSeniorTransaction($item),
                    $review['transactions']
                ),
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, null, ['publicId' => $sheetId]);
        }
    }

    /**
     * Feature 007 (UX-007-07): the senior-scoped Cost Sheet list, including completed sheets.
     *
     * Additive senior-manager list endpoint. Authorization and the per-sheet projection are the
     * service's (`getSeniorSheetsForManager()`), identical to `seniorSheet()` on membership, so a
     * sheet the acting manager may read in the list is the same sheet the detail read would answer.
     * Completed sheets stay listed, read-only and non-actionable after their final Senior decision
     * advanced the transactions to Finance (FR-007-017). Pagination mirrors the transaction queues
     * (`items`/`total`/`page`/`pageSize`); `total` counts the sheets in scope, not the page.
     *
     * @param int $page
     * @param int $pageSize
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function seniorSheets(int $page = 1, int $pageSize = 25): DataResponse
    {
        try {
            $result = $this->managementReviewService->getSeniorSheetsForManager($page, $pageSize);

            return new DataResponse([
                'items' => array_map(
                    fn (array $item): array => $this->sheetPayloadFormatter->seniorQueueSummary(
                        $item['sheet'],
                        $item['allTransactionsCostCenterDecided'],
                        $item['reviewStatus'],
                        $item['progress'],
                        $item['latestActivityAt'],
                        $item['correctedAwaitingDecisionCount']
                    ),
                    $result['items']
                ),
                'total' => $result['total'],
                'page' => $page,
                'pageSize' => $pageSize,
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e);
        }
    }

    /**
     * bug `finance-queue-status-and-sheet-retention` (Defect B): the additive Finance-scoped sheet
     * list that retains decided and returned Cost Sheets. Read-only; gated by the acting user's
     * active `FINANCE` role inside the service. No cost-center scoping at the Finance stage.
     *
     * @param int $page
     * @param int $pageSize
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function financeSheet(string $sheetId): DataResponse
    {
        try {
            $review = $this->managementReviewService->getFinanceSheet($sheetId);
            if ($review === null) {
                return $this->ocsErrorMapper->notFound('Sheet not found');
            }

            $sheet = $review['sheet'];
            $sheetPayload = $this->sheetPayloadFormatter->summary($sheet);
            $sheetPayload['stageApprovedTotals'] = $this->sheetPayloadFormatter->stageApprovedTotals($sheet);
            $sheetPayload['financeStatus'] = $review['financeStatus'];
            $sheetPayload['financePendingCount'] = (int) ($review['progress']['awaitingFinance'] ?? 0);
            $sheetPayload['financeReturnedCount'] = (int) ($review['progress']['returnedForCorrection'] ?? 0);
            $sheetPayload['progress'] = $review['progress'];
            $sheetPayload['latestActivityAt'] = $review['latestActivityAt'] ?? null;

            return new DataResponse([
                'sheet' => $sheetPayload,
                'progress' => $review['progress'],
                'correctedAwaitingDecisionCount' => $review['correctedAwaitingDecisionCount'],
                'transactions' => $this->payloadFormatter->summaryBatch($review['transactions']),
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, null, ['publicId' => $sheetId]);
        }
    }

    #[NoAdminRequired]
    public function financeSheets(int $page = 1, int $pageSize = 25): DataResponse
    {
        try {
            $result = $this->managementReviewService->getFinanceSheets($page, $pageSize);

            $sheetDbIds = array_map(
                fn (array $item): int => (int) $item['sheet']->dbId,
                $result['items']
            );
            $totalsBySheet = $this->sheetPayloadFormatter->stageApprovedTotalsForSheets($sheetDbIds);

            return new DataResponse([
                'items' => array_map(
                    fn (array $item): array => $this->financeSheetSummary(
                        $item,
                        $totalsBySheet[$item['sheet']->dbId] ?? null
                    ),
                    $result['items']
                ),
                'total' => $result['total'],
                'page' => $page,
                'pageSize' => $pageSize,
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e);
        }
    }

    /**
     * @param int $page
     * @param int $pageSize
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function returns(int $page = 1, int $pageSize = 25): DataResponse
    {
        try {
            $result = $this->managementReviewService->getReturnsQueue($page, $pageSize);
            $transactions = $result['items'];

            // FR-012-004: the owning Cost Sheet's authoritative title, resolved server-side and
            // batched by sheet (same source as the finance queue's sheet metadata) so no per-row
            // lookup is needed. Never inferred from transaction descriptions or unrelated fields.
            $sheetDbIds = array_map(
                static fn (\OCA\PettyCash\Domain\Expense\ExpenseTransaction $t): ?int => $t->sheetId,
                $transactions
            );
            $metadataBySheet = $this->sheetPayloadFormatter->financeSheetMetadataBySheets($sheetDbIds);

            return new DataResponse([
                'items' => array_map(
                    function (\OCA\PettyCash\Domain\Expense\ExpenseTransaction $transaction) use ($metadataBySheet): array {
                        $summary = $this->formatSummary($transaction);
                        $sheetDbId = $transaction->sheetId;
                        if ($sheetDbId !== null && isset($metadataBySheet[$sheetDbId])) {
                            $summary['sheetTitle'] = $metadataBySheet[$sheetDbId]['title'];
                        }

                        return $summary;
                    },
                    $transactions
                ),
                'total' => $result['total'],
                'page' => $page,
                'pageSize' => $pageSize,
            ]);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e);
        }
    }

    /**
     * @param string $transactionId
     * @param string $decision
     * @param string|null $explanation
     * @param int $expectedVersion
     * @return DataResponse
     */
    #[NoAdminRequired]
    public function decide(
        string $transactionId,
        string $decision,
        ?string $explanation,
        int $expectedVersion
    ): DataResponse {
        // T426 / FR-033: V1 has **no** bulk decision, so a request naming more than one transaction MUST be
        // refused rather than narrowed to the one in the path. Nextcloud binds only the declared arguments, so
        // an extra `transactionIds` never reaches this method and one decision would be applied to the path's
        // transaction while returning success -- a client asking to approve four told it approved one. The check
        // therefore reads the **raw request body**, which is the only place the extra field is visible, and it
        // runs first so a caller who sent both a bulk field and no command id is told about the bulk field.
        $this->refuseBulkDecision();
        if ($this->bulkRefusal !== null) {
            // `400`, and **not** a `SUPERSEDED_ATTEMPT`. Nothing was attempted against any particular
            // transaction's state, so FR-085's audit rule must not claim otherwise — the audit would record a
            // race that never happened. It is also not a `422`: no field the contract declares is invalid, the
            // request carries a field the contract does not define at all.
            return $this->ocsErrorMapper->badRequest(
                'A decision applies to exactly one transaction',
                null,
                ['bulk' => [$this->bulkRefusal]]
            );
        }

        // The caller's command id is the idempotency key. Minting a fresh UUID here
        // would make every retry look like a new command, so a replayed decision
        // would be recorded a second time with a second immutable WorkflowDecision and
        // a second business audit event — and on the finance path this endpoint is the
        // entry point to settlement.
        $commandId = $this->request->getHeader('X-PettyCash-Command-ID');
        if ($commandId === null || trim($commandId) === '') {
            return $this->ocsErrorMapper->badRequest(
                'Required fields are missing',
                null,
                ['commandId' => ['commandId is required']]
            );
        }

        // T415: present but unstoreable. `pettycash_command_results.command_id` is
        // `string(36)` and the contract declares `format: uuid`, so an over-long
        // value reaches MySQL and answers 500. A malformed request is not a server
        // fault. **400, matching this method's own absent case** rather than 422:
        // both are the same class of fault, a request the caller must change.
        try {
            $commandId = CommandId::fromString((string) $commandId)->__toString();
        } catch (\InvalidArgumentException $malformed) {
            return $this->ocsErrorMapper->badRequest(
                'Malformed command ID',
                null,
                ['commandId' => [$malformed->getMessage()]]
            );
        }

        $fieldErrors = [];
        if ($decision === null || trim($decision) === '') {
            $fieldErrors['decision'] = ['decision is required'];
        }
        if ($fieldErrors !== []) {
            return $this->ocsErrorMapper->validation(
                'Required fields are missing',
                $commandId,
                $fieldErrors
            );
        }

        try {
            // `Decision::from()` is a backed-enum lookup that raises \ValueError for an
            // unknown value, and \ValueError extends \Error rather than \Exception, so
            // it has to be turned into a validation failure explicitly.
            $workflowDecision = Decision::from($decision);
        } catch (\ValueError) {
            return $this->ocsErrorMapper->validation(
                'The decision value is not valid',
                $commandId,
                ['decision' => ['decision must be APPROVE, REJECT, or RETURN']]
            );
        }

        try {
            // Determine which service to use based on transaction stage
            $transaction = $this->managementReviewService->getTransactionForDecision($transactionId);
            if ($transaction === null) {
                return $this->ocsErrorMapper->notFound('Transaction not found', $commandId);
            }

            $stage = $transaction->stage;

            // Route on the stage the **command** was issued against, not the transaction's current
            // one.
            //
            // A replay arrives after the first attempt has already decided, so the transaction has
            // moved on: a settled transaction reports `FINAL`, and a management decision leaves the
            // transaction at the next stage. Routing on the current stage therefore sent a replayed
            // *finance* decision to `ManagementReviewService`, which is not merely untidy — the
            // account effect its first attempt caused was then reconstructed by a service that has no
            // account in it, so the reply for the same command described two different things.
            $recorded = $this->decisionRepository->findByCommandId($commandId);
            if ($recorded !== null) {
                $stage = $recorded->stage;
            }

            if ($stage === WorkflowStage::Finance) {
                $outcome = $this->financeSettlementService->recordDecision(
                    $transactionId,
                    $workflowDecision,
                    $explanation ?? '',
                    $commandId,
                    $expectedVersion
                );
            } else {
                $outcome = $this->managementReviewService->recordDecision(
                    $transactionId,
                    $stage,
                    $workflowDecision,
                    $explanation ?? '',
                    $commandId,
                    $expectedVersion
                );
            }

            return new DataResponse($this->formatDecisionResult($outcome), 201);
        } catch (InvalidArgumentException $e) {
            // A missing explanation on REJECT/RETURN, a stale version, and an
            // out-of-state decision are all caller-correctable validation failures,
            // so they answer 422 with a stable code and field errors rather than a
            // bare 400 body.
            return $this->ocsErrorMapper->validation($e->getMessage(), $commandId, $this->fieldErrorsFor($e));
        } catch (UnreadableRecordData $e) {
            // A stored row that cannot be hydrated (e.g. a transaction whose
            // revision never persisted) is a data fault, not an authorisation
            // refusal: without this arm the `LogicException` arm below would
            // answer it 403 forbidden (T029's defect class), because this type
            // extends it. Unreachable in healthy operation; reachable the
            // moment a creation is interrupted between its two inserts.
            return $this->ocsErrorMapper->map($e, $commandId, ['publicId' => $transactionId]);
        } catch (LogicException $e) {
            return $this->ocsErrorMapper->forbidden($e->getMessage(), $commandId);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, $commandId, ['publicId' => $transactionId]);
        }
    }

    /**
     * Attach the offending field where the message identifies one, so the caller can
     * highlight it instead of only reading a sentence.
     *
     * The match is case-insensitive. Every message these services throw starts with a capital
     * letter — "Explanation required for reject or return" — and `str_contains` is case-sensitive,
     * so the `explanation` branch never fired for the one message it exists to catch: a missing
     * explanation came back as a bare 422 with a sentence and no field to highlight.
     *
     * @return array<string, list<string>>
     */
    /**
     * T426 / FR-033: refuse a request whose body names more than one transaction.
     *
     * **Reads the raw request body, not the bound arguments** — that is the whole point: Nextcloud binds only the
     * declared parameters, so an extra `transactionIds` never appears in `$transactionId` and the only place it
     * can be seen is the request itself. Without this check the field is silently dropped and the caller is told
     * its decision was recorded when only one transaction was decided.
     *
     * **Deliberately narrow.** It looks only for keys that *name a transaction collection* — `transactionIds`,
     * `transactions`, `ids` — plus a body `transactionId` that **disagrees** with the path. Refusing unknown
     * fields generally would reject forward-compatible additions the contract does not mention, which is a worse
     * failure than ignoring one. A body `transactionId` that agrees with the path is redundant but harmless, so
     * it is allowed.
     *
     * The disagreement case is caught because it is easy to miss and would decide a *different* record than the
     * caller addressed — subtler than a bulk list, and invisible to a status assertion.
     */
    private function refuseBulkDecision(): void
    {
        $this->bulkRefusal = null;
        $params = $this->request->getParams();
        if (!is_array($params)) {
            return;
        }

        foreach (['transactionIds', 'transactions', 'ids'] as $key) {
            if (array_key_exists($key, $params)) {
                $this->bulkRefusal = sprintf(
                    "'%s' names more than one transaction, and V1 decides exactly one transaction per request",
                    $key
                );

                return;
            }
        }

        $body = $params['transactionId'] ?? null;
        if (is_string($body) && $body !== '' && $body !== $this->routedTransactionId()) {
            $this->bulkRefusal = "'transactionId' in the request body must not conflict with the one in the path";
        }
    }

    /**
     * The transaction id as it appears in the **URL**, not as it was bound.
     *
     * This distinction is the whole reason the guard exists. Nextcloud binds a body parameter with the same
     * name *over* the path segment, so `$transactionId` in `decide()` already carries the **body's** value when
     * the body supplies one. Comparing the body against that bound value therefore always finds them equal, and
     * the guard passes — while the request is aimed at a different record than the caller addressed.
     *
     * Found by running: the conflicting-body case answered `404` (not-found for the *body's* id) rather than the
     * expected `400`, which is exactly the symptom of the body having won.
     *
     * Read from the path rather than from a route-parameter lookup because this controller is reached by
     * Nextcloud's OCS dispatcher, where the routed parameter is not guaranteed to be retrievable, and the path is
     * always the last segment for this operation.
     */
    private function routedTransactionId(): string
    {
        $path = (string) $this->request->getPathInfo();
        $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => $s !== ''));

        // This operation is `POST /transactions/{id}/decisions`, so the identifier is the segment **before** the
        // trailing `decisions` — not the last segment, which is the literal operation name. Found by running:
        // reading the last segment made every well-formed decision answer `400`.
        //
        // `getParams()` cannot be used instead, because it merges the request's **routed** parameters, so
        // `transactionId` is always present in it — and a body value overwrites the routed one, which is the very
        // override this guard exists to catch. Comparing a body value against `getParams()` would find them
        // always equal and pass.
        $count = count($segments);
        if ($count < 2) {
            return '';
        }
        $candidate = $segments[$count - 2];

        return $candidate === 'decisions' ? '' : $candidate;
    }

    private function fieldErrorsFor(\Throwable $e): array
    {
        $message = $e->getMessage();

        return match (true) {
            stripos($message, 'explanation') !== false => ['explanation' => ['explanation is required for reject or return']],
            stripos($message, 'version') !== false => ['expectedVersion' => ['the transaction has changed, reload and retry']],
            stripos($message, 'stage') !== false => ['stage' => ['the transaction is not at this review stage']],
            default => [],
        };
    }

    /** The contract's `TransactionSummary`; the queues carry no decisions or evidence. */
    private function formatSummary(\OCA\PettyCash\Domain\Expense\ExpenseTransaction $transaction): array
    {
        $summary = $this->payloadFormatter->summary($transaction);
        // Owner-approved additive exception to FR-012-083 (2026-12-29): emit the server-computed
        // `allowedActions` capability set on `GET /returns` items only, so the frontend can gate
        // the Correct action on `allowedActions.canCorrect`. All other `TransactionSummary`
        // outputs (cost-center/senior/finance queues, sheet reads) intentionally carry none.
        $summary['allowedActions'] = $this->payloadFormatter->allowedActions($transaction);
        return $summary;
    }

    /**
     * The Senior per-sheet read's sheet payload: the shared `seniorSummary()` header plus the
     * whole-Cost-Sheet `stageApprovedTotals` aggregate (owner decision, 2026-11-20).
     *
     * A private builder rather than an argument on `seniorSummary()` keeps the aggregate off the
     * senior LIST rows, which reuse that same header through `seniorQueueSummary()`.
     *
     * @param array{sheet: \OCA\PettyCash\Domain\Expense\ExpenseSheet, allTransactionsCostCenterDecided: bool, reviewStatus: string, progress: array{awaitingSenior: int, decidedBySenior: int, total: int}, transactions: list<array<string, mixed>>} $review
     * @return array<string, mixed>
     */
    private function seniorSheetPayload(array $review): array
    {
        $sheetPayload = $this->sheetPayloadFormatter->seniorSummary(
            $review['sheet'],
            $review['allTransactionsCostCenterDecided'],
            $review['reviewStatus']
        );
        $sheetPayload['stageApprovedTotals'] = $this->sheetPayloadFormatter->stageApprovedTotals($review['sheet']);

        return $sheetPayload;
    }

    /**
     * The Finance queue's item projection (owner decision, 2026-11-20): the contract's
     * `TransactionSummary` plus the owning Cost Sheet's whole-sheet `stageApprovedTotals`.
     *
     * The aggregates are computed once per queue page over the page's **distinct** sheet db ids —
     * never one query per item — so every item of one Cost Sheet carries the identical value.
     * Aggregate disclosure only: no transaction, evidence, actor, comment, or individual-decision
     * visibility is widened, and the queue's eligibility and authorization are untouched.
     *
     * @param list<\OCA\PettyCash\Domain\Expense\ExpenseTransaction> $transactions
     * @return list<array<string, mixed>>
     */
    private function financeQueueItems(array $transactions): array
    {
        $sheetDbIds = array_map(
            static fn (\OCA\PettyCash\Domain\Expense\ExpenseTransaction $t): ?int => $t->sheetId,
            $transactions
        );
        $totalsBySheet = $this->sheetPayloadFormatter->stageApprovedTotalsForSheets($sheetDbIds);
        $metadataBySheet = $this->sheetPayloadFormatter->financeSheetMetadataBySheets($sheetDbIds);

        return array_map(
            function (\OCA\PettyCash\Domain\Expense\ExpenseTransaction $transaction) use ($totalsBySheet, $metadataBySheet): array {
                $summary = $this->payloadFormatter->summary($transaction);
                $sheetDbId = $transaction->sheetId;
                if ($sheetDbId !== null && isset($metadataBySheet[$sheetDbId])) {
                    $metadata = $metadataBySheet[$sheetDbId];
                    $summary['sheetTitle'] = $metadata['title'];
                    $summary['sheetOwnerId'] = $metadata['ownerId'];
                    $summary['sheetOwnerDisplayName'] = $metadata['ownerDisplayName'];
                    $summary['sheetSubmittedAt'] = $metadata['submittedAt'];
                }
                if ($sheetDbId !== null && isset($totalsBySheet[$sheetDbId])) {
                    $summary['stageApprovedTotals'] = $totalsBySheet[$sheetDbId];
                }

                return $summary;
            },
            $transactions
        );
    }

    /**
     * The Finance sheet list row's sheet header: the shared `summary()` sheet shape plus the
     * authoritative three-status Finance review status and current-revision finance-pending count.
     *
     * @param array{
     *   sheet: \OCA\PettyCash\Domain\Expense\ExpenseSheet,
     *   progress: array{array-key: mixed},
     *   financeStatus: string,
     *   latestActivityAt: ?string
     * } $item
     * @return array<string, mixed>
     */
    private function financeSheetSummary(array $item, ?array $stageApprovedTotals = null): array
    {
        $sheet = $item['sheet'];
        $sheetPayload = $this->sheetPayloadFormatter->summary($sheet);

        return array_merge($sheetPayload, [
            'stageApprovedTotals' => $stageApprovedTotals,
            'financeStatus' => $item['financeStatus'],
            'financePendingCount' => (int) ($item['progress']['awaitingFinance'] ?? 0),
            'financeReturnedCount' => (int) ($item['progress']['returnedForCorrection'] ?? 0),
            'progress' => $item['progress'],
            'latestActivityAt' => $item['latestActivityAt'] ?? null,
            'correctedAwaitingDecisionCount' => (int) ($item['correctedAwaitingDecisionCount'] ?? 0),
        ]);
    }

    /**
     * `ManagerTransactionSummary`: the existing transaction summary plus this manager's own state.
     *
     * `managerDecision` is emitted only for a state that has one. It is the manager's current-revision
     * cost-centre decision, not `latestDecision` (which may belong to a later stage), so a card can
     * distinguish "I approved this" from "I returned this" without inferring it from a stage name.
     *
     * @param array{
     *   transaction: \OCA\PettyCash\Domain\Expense\ExpenseTransaction,
     *   state: \OCA\PettyCash\Domain\Workflow\ManagerTransactionState,
     *   decision: ?\OCA\PettyCash\Domain\Workflow\WorkflowDecision
     * } $item
     * @return array<string, mixed>
     */
    private function formatManagerTransaction(array $item): array
    {
        $summary = $this->payloadFormatter->summary($item['transaction']);
        $summary['managerState'] = $item['state']->value;
        $summary['managerDecision'] = $item['decision'] === null
            ? null
            : $this->payloadFormatter->decision($item['decision']);

        return $summary;
    }

    /**
     * Feature 007 senior variant of the manager-scoped transaction row.
     *
     * `SeniorTransactionSummary` is the existing `TransactionSummary` plus this senior's own state
     * (`seniorState`) and current-revision Senior decision (`seniorDecision`). The Cost Center
     * decision stays visible through the shared `summary()`/decisions surface and is never rolled up
     * or overwritten by this read (FR-007-051).
     *
     * The two-state `SeniorManagerTransactionState` has no "returned" token (`SeniorManagerTransactionState`
     * in `src/types/api.ts`): a return recorded by this senior moves the transaction to correction, and its
     * current revision still carries that senior decision, so it is reported as `DECIDED_BY_SENIOR`.
     *
     * @param array{
     *   transaction: \OCA\PettyCash\Domain\Expense\ExpenseTransaction,
     *   state: string,
     *   decision: ?\OCA\PettyCash\Domain\Workflow\WorkflowDecision
     * } $item
     * @return array<string, mixed>
     */
    private function formatSeniorTransaction(array $item): array
    {
        $summary = $this->payloadFormatter->summary($item['transaction']);
        $summary['seniorState'] = $item['state'];
        $summary['seniorDecision'] = $item['decision'] === null
            ? null
            : $this->payloadFormatter->decision($item['decision']);

        return $summary;
    }

    /**
     * The contract's `DecisionResult`: the decision that was recorded, the transaction it was
     * recorded on, and — only where money actually moved — the account mutation.
     *
     * This answered with a bare `TransactionDetail` before, so the decision just taken against
     * an immutable history was absent from the response and the account effect was absent too.
     * `src/stores/reviews.ts` reads `result.transaction`, so the finance review view replaced the
     * transaction it was showing with `undefined` after every decision.
     *
     * `accountMutation` is omitted rather than emitted empty for a reject, a return, and every
     * non-finance stage: FR-040 records a consumption only for a final finance approval, so an
     * empty mutation would be a claim that money moved when none did.
     *
     * @return array<string, mixed>
     */
    private function formatDecisionResult(DecisionOutcome $outcome): array
    {
        $result = [
            'decision' => $this->payloadFormatter->decision($outcome->decision),
            'transaction' => $this->payloadFormatter->detail($outcome->transaction),
        ];

        if ($outcome->hasAccountMutation()) {
            $result['accountMutation'] = $this->accountFormatter->mutation(
                $outcome->account,
                $outcome->movement
            );
        }

        return $result;
    }

    /** The contract's `TransactionDetail`, which the review views and decision form consume. */
    private function formatTransaction(\OCA\PettyCash\Domain\Expense\ExpenseTransaction $transaction): array
    {
        return $this->payloadFormatter->detail($transaction);
    }

}