<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Fixture;

use OCA\PettyCash\Domain\Shared\Uuid;

/**
 * Gives the live-HTTP OCS contract tests the identifiers of the fixtures they
 * assert against.
 *
 * The suites talk to a running Nextcloud over HTTP, so they cannot build domain
 * aggregates in-process. Seeding therefore happens in a separate process (see
 * `seed-contract-fixtures.php`, which bootstraps the server) and this helper
 * caches the resulting manifest for the duration of the run.
 *
 * Seeding is idempotent, so the cost is one subprocess launch per test process.
 */
final class ContractFixtures
{
    /** @var array<string, mixed>|null */
    private static ?array $manifest = null;

    /**
     * Put the fixtures back into a known state and cache the resulting manifest.
     *
     * The contract suites mutate the same sheet and transaction, so every test
     * that asserts on a mutated record calls this first with the state that test
     * needs. Without it the suites assert against whatever the previously executed
     * test happened to leave behind, which is order-dependent and hides real
     * behaviour.
     *
     * @param 'draft'|'submitted'|'correction'|'usd'|'scope'|'finance'|'deactivated-rial' $state
     */
    public static function prepare(string $state = 'draft'): void
    {
        if (!in_array($state, ['draft', 'submitted', 'correction', 'usd', 'scope', 'finance', 'deactivated-rial'], true)) {
            throw new \RuntimeException("Unknown contract fixture state '{$state}'.");
        }

        self::$manifest = self::seed($state);
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return self::$manifest ??= self::seed('draft');
    }

    /**
     * @return array<string, mixed>
     */
    private static function seed(string $state): array
    {
        $user = getenv('PETTYCASH_TEST_USER');
        if ($user === false || trim($user) === '') {
            throw new \RuntimeException(
                'The OCS contract tests require PETTYCASH_TEST_USER. '
                . 'Run them through scripts/dev/phpunit, which loads .env.testing.'
            );
        }

        $seeder = dirname(__DIR__) . '/Fixture/seed-contract-fixtures.php';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($seeder) . ' '
            . escapeshellarg($user) . ' ' . escapeshellarg($state) . ' 2>&1';

        $output = shell_exec($command);
        if ($output === null || trim($output) === '') {
            // Fallback: the seeder may write the manifest to a file when stdout
            // capture is unreliable (e.g. under certain database configurations).
            $manifestFile = '/tmp/pettycash_fixture_manifest_' . $user . '.json';
            if (is_file($manifestFile)) {
                $output = file_get_contents($manifestFile);
            } else {
                throw new \RuntimeException('Contract fixture seeding produced no output.');
            }
        }

        $decoded = json_decode($output, true);
        if (!is_array($decoded) || !isset($decoded['accountId'])) {
            throw new \RuntimeException(
                "Contract fixture seeding did not return a manifest:\n" . $output
            );
        }

        return $decoded;
    }

    /**
     * Read one fixture identifier, failing loudly rather than silently asserting
     * against a placeholder UUID that matches no record.
     */
    public static function id(string $key): string
    {
        $manifest = self::all();
        if (!isset($manifest[$key]) || !is_string($manifest[$key])) {
            throw new \RuntimeException("Unknown contract fixture '{$key}'.");
        }

        return $manifest[$key];
    }

    public static function accountId(): string
    {
        return self::id('accountId');
    }

    public static function secondAccountId(): string
    {
        return self::id('secondAccountId');
    }

    public static function foreignAccountId(): string
    {
        return self::id('foreignAccountId');
    }

    public static function chargeMovementId(): string
    {
        return self::id('chargeMovementId');
    }

    public static function consumptionMovementId(): string
    {
        return self::id('consumptionMovementId');
    }

    public static function sheetId(): string
    {
        return self::id('sheetId');
    }

    public static function transactionId(): string
    {
        return self::id('transactionId');
    }

    public static function revisionId(): string
    {
        return self::id('revisionId');
    }

    /**
     * The revision the seeded ledger consumption settled.
     *
     * Not the working revision: `pettycash_account_movements_consumption_uniq` is unique on
     * `source_revision_id`, so a revision that the ledger already claims can never be settled —
     * and the finance suite needs a revision it can settle.
     */
    public static function ledgerRevisionId(): string
    {
        return self::id('ledgerRevisionId');
    }

    /**
     * The evidence row seeded by the `correction` state, and `null` in every other state.
     *
     * Needed by the correction suite to exercise the evidence half of `workflow.md`'s Correction
     * Contract clause 4 — a resubmission must be refused once the transaction's evidence has been
     * deactivated, which is only reachable through a state that has some.
     */
    public static function evidenceId(): ?string
    {
        $id = self::all()['evidenceId'] ?? null;

        return is_string($id) ? $id : null;
    }

    public static function costCenterId(): string
    {
        return self::id('costCenterId');
    }

    public static function expenseTypeId(): string
    {
        return self::id('expenseTypeId');
    }

    /** An active expense type whose `evidence_required` is true. */
    public static function requiredExpenseTypeId(): string
    {
        return self::id('requiredExpenseTypeId');
    }

    /**
     * The USD sheet, which the currency read-back assertions need because FR-021
     * makes the sheet the authority for its transactions' currency and the rial
     * default would hide a hardcoded currency.
     */
    public static function usdSheetId(): string
    {
        return self::id('usdSheetId');
    }

    public static function usdTransactionId(): string
    {
        return self::id('usdTransactionId');
    }

    /** The USD transaction's current optimistic-lock value. */
    public static function usdTransactionVersion(): int
    {
        $version = self::all()['usdTransactionVersion'] ?? null;
        if (!is_int($version)) {
            throw new \RuntimeException(
                'The USD fixture is only seeded in the `usd` state; call ContractFixtures::prepare(\'usd\') first.'
            );
        }

        return $version;
    }

    /**
     * A transaction inside a cost center the acting user holds no assignment for,
     * used to prove the decision path refuses an out-of-scope decision server-side.
     */
    public static function outOfScopeTransactionId(): string
    {
        return self::id('otherTransactionId');
    }

    /**
     * The sheet the out-of-scope transaction belongs to — seeded only in the `scope` state.
     *
     * Needed to prove the manager-scoped read answers one indistinguishable `404` for a sheet the
     * caller does not manage, rather than exposing its title or submission metadata.
     */
    public static function outOfScopeSheetId(): string
    {
        return self::id('otherSheetId');
    }

    /** The out-of-scope transaction's current optimistic-lock value. */
    public static function outOfScopeTransactionVersion(): int
    {
        $version = self::all()['otherTransactionVersion'] ?? null;
        if (!is_int($version)) {
            throw new \RuntimeException(
                'The unmanaged cost center is only seeded in the `scope` state; call ContractFixtures::prepare(\'scope\') first.'
            );
        }

        return $version;
    }

    /**
     * A transaction awaiting finance review inside the cost center the acting user
     * holds no assignment for.
     *
     * FR-034 makes the finance queue shared rather than scoped to the caller's own
     * cost centers, and the acting user manages CC-100, so this is the only row in
     * the fixture that can tell a shared queue from a scoped one.
     */
    public static function unmanagedFinanceTransactionId(): string
    {
        return self::id('financeSharedTransactionId');
    }

    public static function unmanagedFinanceTransactionVersion(): int
    {
        $version = self::all()['financeSharedTransactionVersion'] ?? null;
        if (!is_int($version)) {
            throw new \RuntimeException(
                'The finance review fixture is only seeded in the `finance` state; call ContractFixtures::prepare(\'finance\') first.'
            );
        }

        return $version;
    }

    /**
     * A transaction awaiting finance review that the senior manager rejected.
     *
     * FR-039 draws the finance decision matrix from the senior outcome: this one may be
     * rejected or returned by finance but must not be approved. A fixture where the
     * senior always agreed cannot tell a policy that reads the outcome from one that
     * assumes approval.
     */
    public static function seniorRejectedFinanceTransactionId(): string
    {
        return self::id('financeRejectedTransactionId');
    }

    public static function seniorRejectedFinanceTransactionVersion(): int
    {
        $version = self::all()['financeRejectedTransactionVersion'] ?? null;
        if (!is_int($version)) {
            throw new \RuntimeException(
                'The finance review fixture is only seeded in the `finance` state; call ContractFixtures::prepare(\'finance\') first.'
            );
        }

        return $version;
    }

    /**
     * The sheet holding the unmanaged-cost-centre finance fixture: approving its transaction
     * completes it.
     *
     * Each finance fixture owns its own sheet, and that is what makes each completed state
     * reachable from a single decision. Approving this transaction settles the only transaction on
     * this sheet, so `ExpenseSheet::recomputeStatus()` finds every transaction completed with no
     * rejection among them and settles on `COMPLETED`.
     *
     * Exposed so T370's lock assertions address the sheet the completion actually produced rather
     * than a status written into a fixture row — the completion rule is then exercised rather than
     * assumed, which is the difference between a lock test and a status echo.
     */
    public static function financeSharedSheetId(): string
    {
        return self::financeSheetId('financeSharedSheetId');
    }

    /**
     * The sheet holding the senior-rejected finance fixture: rejecting its transaction completes it
     * as `COMPLETED_WITH_REJECTIONS`.
     *
     * The complementary case to {@see self::financeSharedSheetId()}. Same single-transaction
     * shape, reached through the other terminal outcome, so the lock covers both of the completed
     * states `SheetStatus` offers instead of only the approved one — a sheet rejected by every
     * reviewer is locked exactly as hard as an approved one.
     */
    public static function financeRejectedSheetId(): string
    {
        return self::financeSheetId('financeRejectedSheetId');
    }

    /**
     * @param 'financeSharedSheetId'|'financeRejectedSheetId' $key
     */
    private static function financeSheetId(string $key): string
    {
        $id = self::all()[$key] ?? null;
        if (!is_string($id)) {
            throw new \RuntimeException(
                'The completed-sheet fixtures are only seeded in the `finance` state; '
                . 'call ContractFixtures::prepare(\'finance\') first.'
            );
        }

        return $id;
    }

    /**
     * The sheet's current optimistic-lock value, which a mutable-resource command
     * must echo back as `expectedVersion` to avoid a stale-version rejection.
     */
    public static function sheetVersion(): int
    {
        return (int) (self::all()['sheetVersion'] ?? -1);
    }

    /** The transaction's current optimistic-lock value. */
    public static function transactionVersion(): int
    {
        return (int) (self::all()['transactionVersion'] ?? -1);
    }

    /**
     * A fresh idempotency key for a single request.
     *
     * The suites deliberately do not reuse fixed command IDs: a command result is
     * immutable, so a hardcoded ID would make the second run of a test replay the
     * first run's stored response instead of exercising the endpoint again.
     */
    public static function commandId(): string
    {
        return (string) Uuid::random();
    }

    /**
     * A UUID that is well formed but matches no stored record, for the
     * not-found assertions.
     */
    public static function unknownId(): string
    {
        return '00000000-0000-4000-8000-000000000000';
    }
}
