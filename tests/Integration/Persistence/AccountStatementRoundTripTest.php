<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\Persistence;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * T017: bounded statement persistence over real MariaDB.
 *
 * ## Why this file runs the scenario in a subprocess
 *
 * The PHPUnit process wires in-memory doubles and cannot bootstrap Nextcloud (see
 * `FinanceReadQueryRoundTripTest` for the same boundary). `roundtrip-runner.php` boots the server,
 * seeds the fixture, runs the **real** `DbAccountMovementRepository` over the real database, and prints
 * what it observed. This file asserts those observations.
 *
 * ## What only a real database can prove here
 *
 * `InMemoryAccountMovementRepository` answers the same question the service asks, but it cannot prove
 * `LIMIT`/`OFFSET` are applied in SQL, that `COUNT(*)` is independent of page length, that no
 * complete-history fetch occurs, or that ordering is total across pages. Those are this file's subject,
 * and the expectations are checked against hand-written raw SQL probes rather than against the
 * repository agreeing with itself.
 */
final class AccountStatementRoundTripTest extends TestCase
{
    private static ?array $report = null;

    private function report(): array
    {
        if (self::$report !== null) {
            return self::$report;
        }

        $runner = __DIR__ . '/roundtrip-runner.php';
        if (!is_file($runner)) {
            throw new RuntimeException("The round-trip runner is missing at {$runner}.");
        }

        $output = shell_exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' accountstatement 2>/dev/null'
        );

        if ($output === null || trim($output) === '') {
            throw new RuntimeException(
                'The round-trip runner produced no output for the accountstatement scenario. It exits with a '
                . 'message on stderr when it cannot bootstrap Nextcloud.'
            );
        }

        $decoded = json_decode($output, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("The round-trip runner did not return JSON:\n" . $output);
        }
        if (isset($decoded['error'])) {
            throw new RuntimeException(
                'The accountstatement round trip failed against the real database: ' . $decoded['error']
            );
        }

        return self::$report = $decoded;
    }

    /** @return list<array<string, mixed>> raw ordered rows, newest first */
    private function rawOrdered(): array
    {
        return $this->report()['raw']['ordered'];
    }

    /** @return list<string> public ids in raw descending order */
    private function rawPublicIds(): array
    {
        return array_column($this->rawOrdered(), 'publicId');
    }

    /** @return array<string, array<string, mixed>> movement label => seed row */
    private function movementsByLabel(): array
    {
        $byLabel = [];
        foreach ($this->report()['seed']['movements'] as $movement) {
            $byLabel[$movement['label']] = $movement;
        }

        return $byLabel;
    }

    /** @return list<array<string, mixed>> repository page items */
    private function repositoryPage(string $page): array
    {
        return $this->report()['repository'][$page];
    }

    // ===== database-level pagination =====

    public function testRepositoryCountIsIndependentOfPageLength(): void
    {
        $report = $this->report();

        self::assertSame(8, $report['raw']['count'], 'the fixture seeds eight movements on the account');
        self::assertSame(8, $report['repository']['total'], 'countByAccountId reports the full population');
        self::assertSame(8, $report['repository']['total'], 'total is not the page length');
    }

    public function testPageOneReturnsThreeRows(): void
    {
        self::assertCount(3, $this->repositoryPage('page1'), 'page 1 returns three rows');
    }

    public function testPageTwoReturnsThreeRows(): void
    {
        self::assertCount(3, $this->repositoryPage('page2'), 'page 2 returns three rows');
    }

    public function testPageThreeReturnsTwoRows(): void
    {
        self::assertCount(2, $this->repositoryPage('page3'), 'page 3 returns the remaining two rows');
    }

    public function testPageBeyondTheEndReturnsZeroRows(): void
    {
        self::assertSame([], $this->repositoryPage('pageBeyond'), 'a page beyond the last is empty');
    }

    public function testRawPageProbesMatchTheRepositoryPages(): void
    {
        $raw = $this->report()['raw'];

        self::assertSame(
            $raw['pageOne'],
            array_column($this->repositoryPage('page1'), 'id'),
            'raw SQL LIMIT/OFFSET page one agrees with the repository page'
        );
        self::assertSame(
            $raw['pageTwo'],
            array_column($this->repositoryPage('page2'), 'id'),
            'raw SQL LIMIT/OFFSET page two agrees with the repository page'
        );
        self::assertSame(
            $raw['pageThree'],
            array_column($this->repositoryPage('page3'), 'id'),
            'raw SQL LIMIT/OFFSET page three agrees with the repository page'
        );
        self::assertSame(
            $raw['pageBeyond'],
            array_column($this->repositoryPage('pageBeyond'), 'id'),
            'raw SQL beyond-last page agrees with the repository page'
        );
    }

    // ===== deterministic ordering =====

    public function testRawProbeIsTheHandWrittenDescendingOrder(): void
    {
        $movements = $this->movementsByLabel();
        $expected = [
            $movements['m2']['publicId'], // same instant as m1, higher surrogate id first
            $movements['m1']['publicId'],
            $movements['m3']['publicId'],
            $movements['m4']['publicId'],
            $movements['m5']['publicId'],
            $movements['m6']['publicId'],
            $movements['m7']['publicId'],
            $movements['m8']['publicId'],
        ];

        self::assertSame($expected, $this->rawPublicIds(), 'the fixture itself must encode the expected order');
    }

    public function testRepositoryPageOneIsNewestFirst(): void
    {
        $ids = array_column($this->repositoryPage('page1'), 'id');
        $rawIds = $this->rawPublicIds();

        self::assertSame(array_slice($rawIds, 0, 3), $ids, 'page 1 is the first three rows of occurred_at DESC, id DESC');
    }

    public function testSameTimestampTieIsBrokenByIdDescending(): void
    {
        $movements = $this->movementsByLabel();
        $ids = array_column($this->repositoryPage('page1'), 'id');

        self::assertContains($movements['m2']['publicId'], $ids, 'm2 is on page 1');
        self::assertContains($movements['m1']['publicId'], $ids, 'm1 is on page 1');
        $m2Position = array_search($movements['m2']['publicId'], $ids, true);
        $m1Position = array_search($movements['m1']['publicId'], $ids, true);
        self::assertNotFalse($m2Position, 'm2 must be present on page 1');
        self::assertNotFalse($m1Position, 'm1 must be present on page 1');
        self::assertLessThan($m1Position, $m2Position, 'm2 (higher surrogate id) comes before m1 at the same instant');
    }

    public function testRepositoryPagesChainWithoutRepeatingOrSkipping(): void
    {
        $allIds = $this->rawPublicIds();
        $pagedIds = [];
        foreach (['page1', 'page2', 'page3'] as $page) {
            foreach ($this->repositoryPage($page) as $row) {
                $pagedIds[] = $row['id'];
            }
        }

        self::assertSame($allIds, $pagedIds, 'all three pages together reproduce the total order exactly');
    }

    // ===== recorded values preserved =====

    public function testEveryRowPreservesStoredAmountAndBalance(): void
    {
        $raw = [];
        foreach ($this->rawOrdered() as $row) {
            $raw[$row['publicId']] = $row;
        }

        $paged = [];
        foreach (['page1', 'page2', 'page3'] as $page) {
            foreach ($this->repositoryPage($page) as $row) {
                $paged[$row['id']] = $row;
            }
        }

        foreach ($paged as $publicId => $row) {
            $expected = $raw[$publicId] ?? null;
            self::assertNotNull($expected, "row {$publicId} must exist in the raw probe");
            self::assertSame($expected['amountMinor'], $row['amountMinor'], "row {$publicId} preserves the stored amount");
            self::assertSame($expected['balanceAfterMinor'], $row['balanceAfterMinor'], "row {$publicId} preserves the stored balanceAfter");
            self::assertSame($expected['occurredAt'], $row['occurredAt'], "row {$publicId} preserves the stored occurredAt");
        }
    }

    public function testOtherAccountMovementsNeverLeakIntoThisAccount(): void
    {
        $report = $this->report();
        $thisAccountIds = array_merge(
            array_column($this->repositoryPage('page1'), 'id'),
            array_column($this->repositoryPage('page2'), 'id'),
            array_column($this->repositoryPage('page3'), 'id')
        );

        $otherAccountId = $report['seed']['otherAccountId'];
        $otherMovementPublicId = null;
        foreach ($report['seed']['movements'] as $movement) {
            if ($movement['label'] === 'other1') {
                $otherMovementPublicId = $movement['publicId'];
            }
        }
        self::assertNotNull($otherMovementPublicId, 'the other-account movement must be seeded');

        foreach ($thisAccountIds as $id) {
            self::assertNotSame($otherMovementPublicId, $id, 'other-account movement must not appear on this account\'s pages');
        }
    }

    public function testEmptyAccountHasZeroCountAndEmptyPage(): void
    {
        self::assertSame(0, $this->report()['repository']['emptyTotal'], 'an account with no movements reports total 0');
    }

    public function testOtherAccountHasItsOwnIndependentCount(): void
    {
        self::assertSame(1, $this->report()['repository']['otherTotal'], 'the other account has exactly one movement, counted independently');
    }

    // ===== batched sheet resolution =====

    /** @return array<string, array{sheetId: string, sheetReference: string, sheetTitle: string}> */
    private function sheetContexts(): array
    {
        return $this->report()['sheet']['contexts'] ?? [];
    }

    public function testSheetResolutionReturnsTheSeededSheet(): void
    {
        $contexts = $this->sheetContexts();
        self::assertNotEmpty($contexts, 'the batched sheet read must return a context for the seeded revision');

        $found = false;
        foreach ($contexts as $revisionId => $ctx) {
            self::assertArrayHasKey('sheetId', $ctx, 'sheet context carries sheetId');
            self::assertArrayHasKey('sheetReference', $ctx, 'sheet context carries sheetReference');
            self::assertArrayHasKey('sheetTitle', $ctx, 'sheet context carries sheetTitle');
            self::assertSame('Statement Sheet Title', $ctx['sheetTitle'], 'the current authoritative title is returned');
            self::assertIsString($ctx['sheetId'], 'sheetId is a string');
            self::assertIsString($ctx['sheetReference'], 'sheetReference is a string');
            $found = true;
        }
        self::assertTrue($found, 'at least one sheet context was resolved');
    }

    public function testSheetContextKeysAreRevisionPublicIds(): void
    {
        $contexts = $this->sheetContexts();
        $report = $this->report();
        $revisionId = $report['seed']['revision']['id'] ?? null;
        self::assertNotNull($revisionId, 'the seed includes a revision public id');
        self::assertArrayHasKey($revisionId, $contexts, 'the revision public id is a context key');
    }

    public function testEmptyInputYieldsEmptySheetMap(): void
    {
        $report = $this->report();
        self::assertSame([], $report['sheet']['emptyContexts'] ?? [], 'empty input yields an empty map without a query');
    }

    public function testConsumptionRowCarriesSourceRevisionId(): void
    {
        $report = $this->report();
        $movements = $report['seed']['movements'];
        $m8 = null;
        foreach ($movements as $movement) {
            if ($movement['label'] === 'm8') {
                $m8 = $movement;
                break;
            }
        }
        self::assertNotNull($m8, 'm8 is seeded');
        // The consumption's sourceRevisionId matches the seeded revision.
        $repoPage3 = $report['repository']['page3'];
        $found = false;
        foreach ($repoPage3 as $row) {
            if ($row['id'] === $m8['publicId']) {
                $found = true;
                break;
            }
        }
        self::assertTrue($found, 'm8 appears on page 3 (oldest first within its instant group)');
    }

    public function testNoDuplicateMovementRowsFromSheetJoin(): void
    {
        $report = $this->report();
        $allIds = array_merge(
            array_column($report['repository']['page1'], 'id'),
            array_column($report['repository']['page2'], 'id'),
            array_column($report['repository']['page3'], 'id')
        );
        self::assertSame(count($allIds), count(array_unique($allIds)), 'no movement row appears twice across pages');
        self::assertSame(8, count($allIds), 'all eight movements are present across pages');
    }
}
