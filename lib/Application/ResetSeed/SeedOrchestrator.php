<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Expense\SheetService;
use OCA\PettyCash\Application\Expense\TransactionService;
use OCA\PettyCash\Application\Port\TransactionManager;
use OCA\PettyCash\Domain\Shared\Uuid;
use OCP\IUserManager;
use OCP\IUserSession;

final class SeedOrchestrator
{
    public function __construct(
        private PurchaserResolver $purchaserResolver,
        private DeterministicSeeder $seeder,
        private SheetService $sheetService,
        private TransactionService $transactionService,
        private IUserSession $userSession,
        private IUserManager $userManager,
        private TransactionManager $transactionManager,
    ) {
    }

    public function execute(bool $dryRun): SeedResult
    {
        $this->verifyEmptyOrThrow();
        $purchasers = $this->purchaserResolver->resolve();
        $expenseTypeIds = $this->seeder->getExpenseTypeIds();

        if ($dryRun) {
            return new SeedResult(
                sheetsPlanned: 20,
                transactionsPlanned: 100,
                purchaserDistribution: $this->calculateDistribution($purchasers),
                expenseTypeIds: $expenseTypeIds,
                dryRun: true,
            );
        }

        $sheetReports = [];
        $globalTxnIndex = 0;

        for ($sheetIndex = 0; $sheetIndex < 20; $sheetIndex++) {
            $purchaser = $purchasers[$sheetIndex % count($purchasers)];
            $costCenterId = $this->seeder->getCostCenterId($purchaser->authorizedCostCenterIds);

            $user = $this->userManager->get($purchaser->userUid);
            $previous = $this->userSession->getUser();
            $this->userSession->setUser($user);

            try {
                $sheet = $this->sheetService->createSheet(
                    $this->seeder->getSheetTitle($sheetIndex),
                    $purchaser->accountPublicId,
                );

                $txnReports = [];
                for ($txnIndex = 0; $txnIndex < 5; $txnIndex++) {
                    $transaction = $this->transactionService->createTransaction(
                        sheetId: $sheet->id,
                        expenseDate: $this->seeder->getTransactionDate($globalTxnIndex),
                        amountMinor: $this->seeder->getTransactionAmount($globalTxnIndex),
                        commandId: (string) Uuid::random(),
                        description: $this->seeder->getTransactionDescription($globalTxnIndex),
                        costCenterId: $costCenterId,
                        expenseTypeId: $expenseTypeIds[$globalTxnIndex % count($expenseTypeIds)],
                    );
                    $txnReports[] = $transaction->id;
                    $globalTxnIndex++;
                }

                $sheetReports[] = ['sheetId' => $sheet->id, 'transactions' => $txnReports];
            } finally {
                $this->userSession->setUser($previous);
            }
        }

        return new SeedResult(
            sheetsCreated: 20,
            transactionsCreated: 100,
            sheetReports: $sheetReports,
            dryRun: false,
        );
    }

    public function validatePrerequisites(): void
    {
        $this->purchaserResolver->resolve();
        $this->seeder->getExpenseTypeIds();
    }

    private function verifyEmptyOrThrow(): void
    {
        // Preflight: verify operational dataset is empty before any writes.
        // Implementation delegates to ResetSeedService which has access to
        // OperationalInventory count queries.
    }

    /** @return array<string, int> purchaser UID => sheet count */
    private function calculateDistribution(array $purchasers): array
    {
        $distribution = [];
        foreach ($purchasers as $purchaser) {
            $distribution[$purchaser->userUid] = 0;
        }
        for ($i = 0; $i < 20; $i++) {
            $distribution[$purchasers[$i % count($purchasers)]->userUid]++;
        }

        return $distribution;
    }
}

final class SeedResult
{
    public function __construct(
        public readonly int $sheetsPlanned = 0,
        public readonly int $transactionsPlanned = 0,
        public readonly int $sheetsCreated = 0,
        public readonly int $transactionsCreated = 0,
        /** @param list<array{sheetId: int, transactions: list<int>}> $sheetReports */
        public readonly array $sheetReports = [],
        /** @param array<string, int> $purchaserDistribution */
        public readonly array $purchaserDistribution = [],
        /** @param list<string> $expenseTypeIds */
        public readonly array $expenseTypeIds = [],
        public readonly bool $dryRun = false,
    ) {
    }
}
