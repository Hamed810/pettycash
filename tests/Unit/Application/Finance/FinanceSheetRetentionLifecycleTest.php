<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\Finance;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Domain\Expense\ExpenseSheet;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\Role;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\SheetStatus;
use OCA\PettyCash\Domain\Workflow\TransactionStatus;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Domain\Workflow\WorkflowDecision;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTransactionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository;
use OCA\PettyCash\Application\Workflow\ManagementReviewService;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Application\Command\IdempotencyService;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionManager;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionRevisionRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditWriter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryUserDirectory;
use OCA\PettyCash\Application\Workflow\SupersededDecisionAudit;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCommandResultRepository;
use OCA\PettyCash\Domain\Configuration\RoleAssignment;
use OCA\PettyCash\Application\ResetSeed\SharedAdvisoryLock;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Regression coverage for bug `finance-queue-status-and-sheet-retention` at transaction level.
 *
 * Exercises `ExpenseTransactionRepository::financeSheetListRows()` (the persisted read-model
 * query) against revision-level data, verifying that:
 *
 * - a sheet stays discoverable after any transaction has reached Finance (historical
 *   participation), even once the active revision changes;
 * - historical `Return` flags never misclassify a whole sheet when sibling transactions have
 *   different correction histories;
 * - an unresolved correction cycle on one transaction is visible at sheet level even when a
 *   sibling already carries a final Finance decision.
 *
 * The workflow state machine is not altered; only the retention/read-model classification is
 * pinned.
 */
final class FinanceSheetRetentionLifecycleTest extends TestCase
{
    private InMemoryExpenseTransactionRepository $transactions;
    private InMemoryWorkflowDecisionRepository $decisions;
    private InMemoryExpenseSheetRepository $sheets;
    private InMemoryRoleAssignmentRepository $roles;
    private string $lockDir;
    private SharedAdvisoryLock $sharedAdvisoryLock;

    protected function setUp(): void
    {
        $this->transactions = new InMemoryExpenseTransactionRepository();
        $this->decisions = new InMemoryWorkflowDecisionRepository(null, $this->transactions);
        $this->sheets = new InMemoryExpenseSheetRepository();
        $this->transactions->attachProjectionRepositories($this->decisions, $this->sheets);

        $this->roles = new InMemoryRoleAssignmentRepository();
        $this->roles->save(
            RoleAssignment::create('finance-user', Role::Finance, null, $this->now(), null)
        );
        $this->lockDir = sys_get_temp_dir() . '/pettycash-test-lock-' . uniqid('', true);
        @mkdir($this->lockDir, 0777, true);
        $this->sharedAdvisoryLock = new SharedAdvisoryLock($this->lockDir);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-09-20 10:00:00', new DateTimeZone('UTC'));
    }

    private function revision(string $publicId): TransactionRevision
    {
        $revision = TransactionRevision::draft(
            $publicId,
            1,
            $this->now(),
            Money::positive(10000, CurrencyCode::fromString('IRR'))
        );
        $revision->complete('Description', 'CC001', 'CC001', 'Engineering', 1, 'Office Supplies', 1, true);

        return $revision;
    }

    private function sheet(int $sheetDbId): void
    {
        $sheet = ExpenseSheet::open('sheet-' . $sheetDbId, 'owner', 'acc-1', CurrencyCode::fromString('IRR'), 'Sheet ' . $sheetDbId);
        $sheet->status = SheetStatus::Finance;
        $sheet->dbId = $sheetDbId;
        $this->sheets->save($sheet);
    }

    /**
     * Persist one transaction on `$sheetDbId` whose active revision is `$revisionPublicId`.
     */
    private function transaction(
        string $publicId,
        int $dbId,
        int $sheetDbId,
        string $revisionPublicId,
        WorkflowStage $stage,
        TransactionStatus $status
    ): void {
        $tx = new ExpenseTransaction($publicId, 'owner', $this->revision($revisionPublicId), $sheetDbId, dbId: $dbId);
        $tx->stage = $stage;
        $tx->status = $status;
        $this->transactions->save($tx);
    }

    private function financeDecision(string $decisionId, string $transactionPublicId, string $revisionPublicId, Decision $decision): void
    {
        $this->decisions->save(
            WorkflowDecision::create($decisionId, $transactionPublicId, $revisionPublicId, WorkflowStage::Finance, $decision, 'explanation', 'cmd')
        );
    }

    /** @return array{awaitingFinance: int, decidedByFinance: int, returnedForCorrection: int, hasHistoricalFinanceDecision: bool, hasHistoricalFinanceReturn: bool, hasUnresolvedFinanceReturn: bool} */
    private function rowForSheet(int $sheetDbId): array
    {
        $rows = $this->transactions->financeSheetListRows();
        self::assertArrayHasKey($sheetDbId, $rows, 'sheet ' . $sheetDbId . ' must be retained by the finance read model');

        return $rows[$sheetDbId];
    }

    // ------------------------------------------------------------------
    // Scenarios 1-8: a single transaction moves through the correction lifecycle
    // ------------------------------------------------------------------

    public function testReturnedRevision1KeepsSheetAwaitingCorrection(): void
    {
        $this->sheet(1);
        // 1: Finance returns revision 1 (active revision decided, cycle open).
        $this->transaction('tx-1', 1, 1, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-1', 'rev-1', Decision::Return);

        $row = $this->rowForSheet(1);
        self::assertSame(0, $row['awaitingFinance']);
        self::assertSame(1, $row['decidedByFinance']);
        self::assertSame(1, $row['returnedForCorrection']);
        self::assertTrue($row['hasHistoricalFinanceReturn']);
        self::assertFalse($row['hasUnresolvedFinanceReturn'], 'active revision is decided: cycle not unresolved');

        // 2-4: purchaser creates revision 2, which has not reached Finance.
        $this->transaction('tx-1', 1, 1, 'rev-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);

        $row = $this->rowForSheet(1);
        self::assertSame(0, $row['awaitingFinance']);
        self::assertSame(0, $row['decidedByFinance']);
        self::assertSame(0, $row['returnedForCorrection']);
        self::assertTrue($row['hasHistoricalFinanceDecision']);
        self::assertTrue($row['hasHistoricalFinanceReturn']);
        self::assertTrue($row['hasUnresolvedFinanceReturn'], 'revision 2 is not decided: correction cycle remains open');
    }

    public function testRevision2ReachingFinanceBecomesAwaitingDecision(): void
    {
        $this->sheet(2);
        $this->transaction('tx-2', 2, 2, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-2', 'rev-1', Decision::Return);
        $this->transaction('tx-2', 2, 2, 'rev-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);

        // 5: revision 2 reaches Finance.
        $this->transaction('tx-2', 2, 2, 'rev-2', WorkflowStage::Finance, TransactionStatus::SeniorApproved);

        $row = $this->rowForSheet(2);
        self::assertSame(1, $row['awaitingFinance']);
        self::assertSame(0, $row['decidedByFinance']);
        self::assertTrue($row['hasHistoricalFinanceReturn']);
        self::assertFalse($row['hasUnresolvedFinanceReturn'], 'active revision awaits decision: counted as awaiting, not unresolved');
    }

    public function testFinalFinanceDecisionCompletesSingleTransactionSheet(): void
    {
        $this->sheet(3);
        $this->transaction('tx-3', 3, 3, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-3', 'rev-1', Decision::Return);
        $this->transaction('tx-3', 3, 3, 'rev-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);
        $this->transaction('tx-3', 3, 3, 'rev-2', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        // 7: revision 2 receives a final Finance decision.
        $this->financeDecision('d-2', 'tx-3', 'rev-2', Decision::Approve);

        $row = $this->rowForSheet(3);
        self::assertSame(0, $row['awaitingFinance']);
        self::assertSame(1, $row['decidedByFinance']);
        self::assertSame(0, $row['returnedForCorrection']);
        self::assertTrue($row['hasHistoricalFinanceReturn'], 'historical return is preserved');
        self::assertFalse($row['hasUnresolvedFinanceReturn'], 'active revision decided: correction cycle closed');
    }

    // ------------------------------------------------------------------
    // Scenarios 9-10: sibling transactions with different correction histories
    // ------------------------------------------------------------------

    public function testSiblingFinalDecisionDoesNotHideOpenCorrectionCycle(): void
    {
        $this->sheet(4);
        // Transaction A: revision 2 receives a final Finance decision.
        $this->transaction('tx-a', 4, 4, 'rev-a-2', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->financeDecision('d-a', 'tx-a', 'rev-a-2', Decision::Approve);
        // Transaction B: revision 1 returned from Finance, revision 2 created but not yet at Finance.
        $this->transaction('tx-b', 5, 4, 'rev-b-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-b-1', 'tx-b', 'rev-b-1', Decision::Return);
        $this->transaction('tx-b', 5, 4, 'rev-b-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);

        $row = $this->rowForSheet(4);
        self::assertSame(0, $row['awaitingFinance']);
        self::assertSame(1, $row['decidedByFinance'], 'transaction A carries a final Finance decision');
        self::assertSame(0, $row['returnedForCorrection']);
        self::assertTrue($row['hasHistoricalFinanceReturn'], 'transaction B was returned historically');
        self::assertTrue($row['hasUnresolvedFinanceReturn'], 'transaction B\'s correction cycle is still open');

        // 10: the final decision on transaction A must not hide transaction B's open cycle.
        self::assertTrue($row['hasUnresolvedFinanceReturn'], 'unresolved cycle on one transaction is visible at sheet level');
    }

    private function service(): ManagementReviewService
    {
        return new ManagementReviewService(
            new InMemoryTransactionManager(),
            $this->sheets,
            $this->transactions,
            new InMemoryTransactionRevisionRepository(),
            new InMemoryCostCenterRepository(),
            $this->roles,
            $this->decisions,
            new InMemoryAuditWriter(),
            new IdempotencyService(new InMemoryCommandResultRepository()),
            new InMemoryCurrentUser('finance-user'),
            new InMemoryUserDirectory(),
            new AuthorizationService(),
            new SupersededDecisionAudit(
                new InMemoryAuditWriter(),
                $this->transactions,
                new InMemoryTransactionManager(),
                new NullLogger()
            ),
            $this->sharedAdvisoryLock
        );
    }

    /** @return array{sheetDbId: int, financeStatus: string} */
    private function financeSheetStatus(int $sheetDbId): array
    {
        $result = $this->service()->getFinanceSheets(1, 25);
        foreach ($result['items'] as $item) {
            if ($item['sheet']->dbId === $sheetDbId) {
                return ['sheetDbId' => $sheetDbId, 'financeStatus' => $item['financeStatus']];
            }
        }
        self::fail('sheet ' . $sheetDbId . ' not returned by getFinanceSheets');
        return ['sheetDbId' => $sheetDbId, 'financeStatus' => ''];
    }

    public function testSiblingFinalDecisionDoesNotHideOpenCorrectionCycleEndToEnd(): void
    {
        $this->sheet(4);
        $this->transaction('tx-a', 4, 4, 'rev-a-2', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->financeDecision('d-a', 'tx-a', 'rev-a-2', Decision::Approve);
        $this->transaction('tx-b', 5, 4, 'rev-b-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-b-1', 'tx-b', 'rev-b-1', Decision::Return);
        $this->transaction('tx-b', 5, 4, 'rev-b-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);

        self::assertSame(
            'AWAITING_CORRECTION',
            $this->financeSheetStatus(4)['financeStatus'],
            'a final decision on one transaction must not hide the open correction cycle on a sibling'
        );
    }

    public function testSingleTransactionFinalDecisionBecomesReviewCompletedEndToEnd(): void
    {
        $this->sheet(3);
        $this->transaction('tx-3', 3, 3, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-3', 'rev-1', Decision::Return);
        $this->transaction('tx-3', 3, 3, 'rev-2', WorkflowStage::Correction, TransactionStatus::AwaitingPurchaserCorrection);
        $this->transaction('tx-3', 3, 3, 'rev-2', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->financeDecision('d-2', 'tx-3', 'rev-2', Decision::Approve);

        self::assertSame(
            'REVIEW_COMPLETED',
            $this->financeSheetStatus(3)['financeStatus'],
            'a closed correction cycle with no remaining work completes the sheet'
        );
    }

    // ------------------------------------------------------------------
    // Pagination: verify with a dataset larger than one page
    // ------------------------------------------------------------------

    /** @return array{items: list<array{sheetDbId: int, financeStatus: string}>, total: int} */
    private function financeSheetsPage(int $page, int $pageSize): array
    {
        $result = $this->service()->getFinanceSheets($page, $pageSize);

        return [
            'items' => array_values(array_map(
                fn($item) => ['sheetDbId' => $item['sheet']->dbId, 'financeStatus' => $item['financeStatus']],
                $result['items']
            )),
            'total' => (int) $result['total'],
        ];
    }

    /**
     * One retained sheet per dbId: a transaction at the Finance stage that is senior-approved
     * (currently finance-eligible, undecided) qualifies the sheet via Query A.
     */
    private function financeReadySheet(int $sheetDbId): void
    {
        $this->sheet($sheetDbId);
        $this->transaction(
            'tx-' . $sheetDbId,
            $sheetDbId,
            $sheetDbId,
            'rev-' . $sheetDbId,
            WorkflowStage::Finance,
            TransactionStatus::SeniorApproved
        );
    }

    public function testPaginationNarrowsThePageAndTotalCountsTheSheets(): void
    {
        foreach (range(1, 7) as $sheetDbId) {
            $this->financeReadySheet($sheetDbId);
        }

        $first = $this->financeSheetsPage(1, 3);
        $second = $this->financeSheetsPage(2, 3);
        $third = $this->financeSheetsPage(3, 3);

        self::assertSame(7, $first['total'], 'total retained-sheet count is independent of the page');
        self::assertSame(7, $second['total']);
        self::assertSame(7, $third['total']);

        self::assertCount(3, $first['items']);
        self::assertCount(3, $second['items']);
        self::assertCount(1, $third['items']);

        $allIds = [...$first['items'], ...$second['items'], ...$third['items']];
        $ids = array_column($allIds, 'sheetDbId');
        self::assertCount(7, array_unique($ids), 'no duplicate sheets across pages');
        sort($ids);
        self::assertSame([1, 2, 3, 4, 5, 6, 7], $ids, 'no missing sheets across pages');
    }

    public function testPaginationOrderingIsDeterministic(): void
    {
        foreach (range(1, 5) as $sheetDbId) {
            $this->financeReadySheet($sheetDbId);
        }

        $first = $this->financeSheetsPage(1, 100);
        $again = $this->financeSheetsPage(1, 100);

        self::assertSame(5, $first['total']);
        self::assertSame($first['items'], $again['items'], 'ordering is deterministic across requests');
        self::assertSame([5, 4, 3, 2, 1], array_column($first['items'], 'sheetDbId'), 'latest-activity desc with sheet-id tiebreak');
    }

    // ------------------------------------------------------------------
    // Scenarios 11-14: per-sheet Finance detail read retains decided/returned transactions
    // ------------------------------------------------------------------

    /** @return list<ExpenseTransaction> */
    private function sheetTransactions(int $sheetDbId): array
    {
        $review = $this->service()->getFinanceSheet('sheet-' . $sheetDbId);
        self::assertNotNull($review, 'sheet ' . $sheetDbId . ' must be readable as Finance detail');
        self::assertArrayHasKey('transactions', $review);
        self::assertArrayHasKey('progress', $review);
        self::assertArrayHasKey('financeStatus', $review);

        return $review['transactions'];
    }

    public function testDecidedTransactionIsRetainedOnItsSheet(): void
    {
        $this->sheet(1);
        $this->transaction('tx-1', 1, 1, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-1', 'rev-1', Decision::Approve);

        $txs = $this->sheetTransactions(1);
        self::assertCount(1, $txs, 'the decided transaction remains on its retained sheet');
        self::assertSame('tx-1', $txs[0]->publicId);
        self::assertCount(1, $this->decisions->findByTransactionId(1), 'the finance decision is recorded');
    }

    public function testReturnedTransactionIsRetainedOnItsSheet(): void
    {
        $this->sheet(2);
        $this->transaction('tx-2', 2, 2, 'rev-1', WorkflowStage::Finance, TransactionStatus::SeniorRejected);
        $this->financeDecision('d-1', 'tx-2', 'rev-1', Decision::Return);

        $txs = $this->sheetTransactions(2);
        self::assertCount(1, $txs, 'the returned transaction remains on its retained sheet');
        self::assertSame('tx-2', $txs[0]->publicId);
        self::assertCount(1, $this->decisions->findByTransactionId(2), 'the finance decision is recorded');
    }

    public function testMultiTransactionSheetKeepsAllTransactionsAfterOneDecision(): void
    {
        $this->sheet(3);
        $this->transaction('tx-a', 4, 3, 'rev-a', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->transaction('tx-b', 5, 3, 'rev-b', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->transaction('tx-c', 6, 3, 'rev-c', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->financeDecision('d-a', 'tx-a', 'rev-a', Decision::Approve);

        $txs = $this->sheetTransactions(3);
        self::assertCount(3, $txs, 'all three transactions remain after one is decided');
        $ids = array_map(fn($tx) => $tx->publicId, $txs);
        self::assertSame(['tx-a', 'tx-b', 'tx-c'], $ids);

        // Only tx-a carries a finance decision; tx-b and tx-c remain finance-actionable.
        self::assertCount(1, $this->decisions->findByTransactionId(4), 'tx-a is decided');
        self::assertCount(0, $this->decisions->findByTransactionId(5), 'tx-b is not decided');
        self::assertCount(0, $this->decisions->findByTransactionId(6), 'tx-c is not decided');
    }

    public function testSheetWithoutFinanceHistoryIsNotReadable(): void
    {
        $this->sheet(5);
        self::assertNull($this->service()->getFinanceSheet('sheet-5'), 'a sheet without Finance history is not readable');
    }

    public function testNonFinanceUserCannotReadFinanceSheet(): void
    {
        $this->roles->save(
            RoleAssignment::create('purchaser-user', Role::Purchaser, null, $this->now(), null)
        );
        $service = new ManagementReviewService(
            new InMemoryTransactionManager(),
            $this->sheets,
            $this->transactions,
            new InMemoryTransactionRevisionRepository(),
            new InMemoryCostCenterRepository(),
            new InMemoryRoleAssignmentRepository(), // empty: purchaser has no Finance role
            $this->decisions,
            new InMemoryAuditWriter(),
            new IdempotencyService(new InMemoryCommandResultRepository()),
            new InMemoryCurrentUser('purchaser-user'),
            new InMemoryUserDirectory(),
            new AuthorizationService(),
            new SupersededDecisionAudit(
                new InMemoryAuditWriter(),
                $this->transactions,
                new InMemoryTransactionManager(),
                new NullLogger()
            ),
            $this->sharedAdvisoryLock
        );

        $this->sheet(6);
        $this->transaction('tx-6', 7, 6, 'rev-6', WorkflowStage::Finance, TransactionStatus::SeniorApproved);
        $this->financeDecision('d-6', 'tx-6', 'rev-6', Decision::Approve);

        self::assertNull($service->getFinanceSheet('sheet-6'), 'a non-Finance user cannot read a Finance sheet');
    }
}
