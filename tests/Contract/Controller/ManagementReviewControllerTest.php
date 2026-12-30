<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Controller;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use OCA\PettyCash\Tests\Contract\Fixture\ContractFixtures;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for ManagementReviewController OCS API endpoints.
 *
 * These tests verify that the OCS API endpoints defined in contracts/ocs-api.yaml
 * for management review (cost-center, senior, finance queues and decisions) are
 * implemented as the contract specifies.
 *
 * Each decision assertion stages the fixture transaction fresh, because deciding it
 * moves it out of cost-center review and the next assertion would otherwise be
 * asserting against a transaction that is no longer in the state it names.
 */
final class ManagementReviewControllerTest extends TestCase
{
    private Client $client;
    private string $baseUrl;

    protected function setUp(): void
    {
        $this->baseUrl = 'http://localhost';
        $this->client = OcsTestClient::create();
        ContractFixtures::prepare('submitted');
    }

    /**
     * Decide the staged transaction. The decision endpoint is addressed by the
     * transaction's real public id, never by a placeholder UUID.
     */
    private function decide(string $decision, ?string $explanation = null, bool $withCommandId = true): \Psr\Http\Message\ResponseInterface
    {
        $payload = [
            'decision' => $decision,
            'expectedVersion' => ContractFixtures::transactionVersion(),
        ];
        if ($explanation !== null) {
            $payload['explanation'] = $explanation;
        }

        $headers = [];
        if ($withCommandId) {
            $headers['X-PettyCash-Command-ID'] = ContractFixtures::commandId();
        }

        return $this->client->request('POST', '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId() . '/decisions', [
            'headers' => $headers,
            'json' => $payload,
        ]);
    }

    // ===== QUEUES =====

    public function testCostCenterQueueReturns200WithPagedTransactions(): void
    {
        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/queues/cost-center');

        // Contract: GET /queues/cost-center returns 200 with TransactionPage
        $this->assertEquals(200, $response->getStatusCode(), 'GET /queues/cost-center should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);
    }

    public function testSeniorQueueReturns200WithPagedTransactions(): void
    {
        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/queues/senior');

        // Contract: GET /queues/senior returns 200 with TransactionPage
        $this->assertEquals(200, $response->getStatusCode(), 'GET /queues/senior should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);
    }

    public function testFinanceQueueReturns200WithPagedTransactions(): void
    {
        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/queues/finance');

        // Contract: GET /queues/finance returns 200 with TransactionPage
        $this->assertEquals(200, $response->getStatusCode(), 'GET /queues/finance should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);
    }

    public function testFinanceQueueItemsCarrySheetMetadata(): void
    {
        ContractFixtures::prepare('finance');

        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/queues/finance');
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertOcsResponseStructure($response, 200);

        $data = $this->ocsData($response);
        $items = $data['items'] ?? [];
        $this->assertNotEmpty($items, 'The finance queue fixture must carry at least one transaction');

        foreach ($items as $item) {
            self::assertArrayHasKey('sheetTitle', $item, 'Finance queue item must carry sheet title');
            self::assertArrayHasKey('sheetOwnerId', $item, 'Finance queue item must carry purchaser id');
            self::assertArrayHasKey('sheetOwnerDisplayName', $item, 'Finance queue item must carry purchaser display name');
            self::assertArrayHasKey('sheetSubmittedAt', $item, 'Finance queue item must carry submitted timestamp');
            self::assertIsString($item['sheetTitle']);
            self::assertNotEmpty($item['sheetTitle'], 'Sheet title must be non-empty');
            self::assertIsString($item['sheetOwnerId']);
            self::assertNotEmpty($item['sheetOwnerId'], 'Purchaser id must be non-empty');
            self::assertIsString($item['sheetOwnerDisplayName']);
            self::assertNotEmpty($item['sheetOwnerDisplayName'], 'Purchaser display name must be non-empty');
        }
    }

    public function testInvalidQueueStageReturns400Or404(): void
    {
        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/queues/invalid-stage');

        // Contract: Invalid stage should return 400 or 404
        $this->assertTrue(
            in_array($response->getStatusCode(), [400, 404], true),
            'GET /queues/invalid-stage should return 400 or 404'
        );
    }

    // ===== MANAGER-SCOPED SHEET REVIEW (B001–B004) =====

    public function testManagerScopedSheetReturnsAuthorizedMetadataAndAwaitingState(): void
    {
        $response = $this->managerSheet(ContractFixtures::sheetId());

        $this->assertEquals(200, $response->getStatusCode(), 'A managed sheet must be readable');
        $this->assertOcsResponseStructure($response, 200);

        $data = $this->ocsData($response);

        self::assertSame(ContractFixtures::sheetId(), $data['sheet']['id']);
        self::assertSame('Contract Fixture Sheet', $data['sheet']['title']);
        self::assertSame(getenv('PETTYCASH_TEST_USER'), $data['sheet']['ownerId']);
        self::assertNotEmpty($data['sheet']['ownerDisplayName'], 'The purchaser display name must be resolved');
        self::assertSame('IRR', $data['sheet']['currency']);
        self::assertSame('COST_CENTER', $data['sheet']['status']);
        self::assertSame(100000, $data['sheet']['submittedTotalMinor']);
        self::assertSame(
            ['amountMinor' => 100000, 'currency' => 'IRR', 'minorUnit' => 0],
            $data['sheet']['submittedTotal'],
            'The submitted total must be currency-safe and derived from the submission snapshot'
        );
        self::assertNotEmpty($data['sheet']['submittedAt'], 'firstSubmittedAt must be exposed as submittedAt');

        self::assertSame(1, $data['progress']['awaitingManager']);
        self::assertSame(0, $data['progress']['decidedByManager']);
        self::assertSame(0, $data['progress']['returnedForCorrection']);
        self::assertSame(1, $data['progress']['total']);
        self::assertFalse($data['progress']['managerComplete']);
        // B01: the additive canonical count is present and non-negative; the fixture is on its
        // first revision, so nothing is corrected-awaiting.
        self::assertArrayHasKey('correctedAwaitingDecisionCount', $data);
        self::assertSame(0, $data['correctedAwaitingDecisionCount']);

        self::assertCount(1, $data['transactions']);
        self::assertSame(ContractFixtures::transactionId(), $data['transactions'][0]['id']);
        self::assertSame('AWAITING_MANAGER_DECISION', $data['transactions'][0]['managerState']);
        self::assertNull($data['transactions'][0]['managerDecision']);
    }

    public function testManagerScopedSheetReportsDecidedByThisManager(): void
    {
        $decision = $this->decide('APPROVE');
        $this->assertEquals(201, $decision->getStatusCode(), 'The fixture transaction should be decidable');

        $response = $this->managerSheet(ContractFixtures::sheetId());
        $this->assertEquals(200, $response->getStatusCode());

        $data = $this->ocsData($response);

        self::assertSame(0, $data['progress']['awaitingManager']);
        self::assertSame(1, $data['progress']['decidedByManager']);
        self::assertSame(0, $data['progress']['returnedForCorrection']);
        self::assertTrue($data['progress']['managerComplete']);
        self::assertSame('DECIDED_BY_MANAGER', $data['transactions'][0]['managerState']);
        self::assertSame('APPROVE', $data['transactions'][0]['managerDecision']['decision']);
        self::assertSame(getenv('PETTYCASH_TEST_USER'), $data['transactions'][0]['managerDecision']['actor']['userId']);
    }

    public function testManagerScopedSheetReportsReturnedForCorrectionDistinctly(): void
    {
        $decision = $this->decide('RETURN', 'Missing evidence');
        $this->assertEquals(201, $decision->getStatusCode(), 'The fixture transaction should be returnable');

        $response = $this->managerSheet(ContractFixtures::sheetId());
        $this->assertEquals(200, $response->getStatusCode());

        $data = $this->ocsData($response);

        self::assertSame(0, $data['progress']['awaitingManager']);
        self::assertSame(0, $data['progress']['decidedByManager']);
        self::assertSame(1, $data['progress']['returnedForCorrection']);
        self::assertTrue($data['progress']['managerComplete']);
        self::assertSame('RETURNED_FOR_CORRECTION', $data['transactions'][0]['managerState']);
        self::assertSame('RETURN', $data['transactions'][0]['managerDecision']['decision']);
    }

    /**
     * UXC-7F-02 (owner decision, 2026-11-20): the sheet summary carries the whole-Cost-Sheet
     * `stageApprovedTotals` aggregate — computed server-side from the sheet's complete transaction
     * set, aggregate monetary disclosure only.
     */
    public function testManagerScopedSheetCarriesWholeSheetStageApprovedTotals(): void
    {
        $this->assertEquals(201, $this->decide('APPROVE')->getStatusCode());

        $data = $this->ocsData($this->managerSheet(ContractFixtures::sheetId()));

        self::assertSame(
            ['amountMinor' => 100000, 'currency' => 'IRR', 'minorUnit' => 0],
            $data['sheet']['stageApprovedTotals']['costCenterApproved'],
            'the approved fixture transaction counts toward the Cost Center stage total'
        );
        self::assertSame(
            ['amountMinor' => 0, 'currency' => 'IRR', 'minorUnit' => 0],
            $data['sheet']['stageApprovedTotals']['seniorApproved'],
            'no Senior decision exists yet — zero is the derived answer, not a gap'
        );
        self::assertSame(
            ['amountMinor' => 0, 'currency' => 'IRR', 'minorUnit' => 0],
            $data['sheet']['stageApprovedTotals']['financeApproved']
        );
    }

    /**
     * Only the finance queue stamps its items (owner decision, 2026-11-20); the cost-center queue
     * keeps the plain `TransactionSummary` — the sheet aggregate belongs to the per-sheet read.
     */
    public function testTheCostCenterQueueItemsDoNotCarryStageApprovedTotals(): void
    {
        ContractFixtures::prepare('submitted');

        $data = $this->ocsData($this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/queues/cost-center'
        ));

        foreach ($data['items'] as $item) {
            self::assertArrayNotHasKey('stageApprovedTotals', $item);
        }
    }

    public function testManagerScopedSheetHidesAnOutOfScopeSheetAndItsTransactions(): void
    {
        ContractFixtures::prepare('scope');

        $outOfScope = $this->managerSheet(ContractFixtures::outOfScopeSheetId());
        $this->assertEquals(
            404,
            $outOfScope->getStatusCode(),
            'A sheet whose only transaction is in an unmanaged cost centre must not be disclosed'
        );
        $this->assertOcsResponseStructure($outOfScope, 404);

        $managed = $this->managerSheet(ContractFixtures::sheetId());
        $this->assertEquals(200, $managed->getStatusCode());

        $data = $this->ocsData($managed);
        self::assertCount(1, $data['transactions']);
        self::assertSame(ContractFixtures::transactionId(), $data['transactions'][0]['id']);
        self::assertSame(1, $data['progress']['total']);
    }

    public function testManagerScopedSheetUnknownSheetReturns404(): void
    {
        $response = $this->managerSheet(ContractFixtures::unknownId());

        $this->assertEquals(404, $response->getStatusCode());
        $this->assertOcsResponseStructure($response, 404);
    }

    // ===== RETURNS (PURCHASER CORRECTION QUEUE) =====

    public function testReturnsQueueReturns200WithPagedTransactions(): void
    {
        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/returns');

        // Contract: GET /returns returns 200 with TransactionPage
        $this->assertEquals(200, $response->getStatusCode(), 'GET /returns should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);
    }

    public function testReturnsQueueItemsCarryOwningSheetTitle(): void
    {
        ContractFixtures::prepare('correction');

        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/returns');

        // Existing behavior preserved: 200 with the standard OCS page structure.
        $this->assertEquals(200, $response->getStatusCode(), 'GET /returns should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);

        $data = $this->ocsData($response);
        $items = $data['items'] ?? [];
        $this->assertNotEmpty($items, 'The correction fixture must surface at least one returned transaction');

        $found = false;
        foreach ($items as $item) {
            if (($item['id'] ?? null) === ContractFixtures::transactionId()) {
                $found = true;
                self::assertSame(ContractFixtures::sheetId(), $item['sheetId'], 'the item must name its owning sheet');
                // FR-012-004: the owning sheet's authoritative title is projected, never inferred.
                self::assertArrayHasKey('sheetTitle', $item, 'the returned item must carry its owning sheet title');
                self::assertIsString($item['sheetTitle'], 'sheetTitle must be a string');
                self::assertNotEmpty($item['sheetTitle'], 'sheetTitle must be non-empty');
                self::assertSame(
                    'Contract Fixture Sheet',
                    $item['sheetTitle'],
                    'sheetTitle must equal the authoritative cost-sheet title'
                );
            }
        }

        self::assertTrue($found, 'the fixture transaction must appear in the returns queue');
    }

    public function testReturnsQueueItemsCarryAllowedActions(): void
    {
        ContractFixtures::prepare('correction');

        $response = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/returns');

        $this->assertEquals(200, $response->getStatusCode(), 'GET /returns should return 200 OK');
        $this->assertOcsResponseStructure($response, 200);

        $data = $this->ocsData($response);
        $items = $data['items'] ?? [];
        $this->assertNotEmpty($items, 'The correction fixture must surface at least one returned transaction');

        $found = false;
        foreach ($items as $item) {
            if (($item['id'] ?? null) === ContractFixtures::transactionId()) {
                $found = true;
                // allowedActions is optional per contract but emitted by summary() for GET /returns;
                // when present it carries the server-computed capability set.
                self::assertArrayHasKey('allowedActions', $item, 'the returned item must carry allowedActions');
                self::assertIsArray($item['allowedActions'], 'allowedActions must be an array');
                self::assertArrayHasKey('canCorrect', $item['allowedActions'], 'allowedActions must name canCorrect');
                self::assertIsBool($item['allowedActions']['canCorrect'], 'canCorrect must be a boolean');
            }
        }

        self::assertTrue($found, 'the fixture transaction must appear in the returns queue');
    }

    // ===== DECISIONS =====

    public function testRecordDecisionApproveReturns201WithDecisionResult(): void
    {
        $response = $this->decide('APPROVE');

        // Contract: POST /transactions/{id}/decisions with APPROVE returns 201 with DecisionResult
        // or 403/409/422 for authorization/conflict/validation errors
        $this->assertEquals(201, $response->getStatusCode(), 'POST /transactions/{id}/decisions with APPROVE should return 201 Created');
        $this->assertOcsResponseStructure($response, 201);
    }

    public function testRecordDecisionRejectRequiresExplanation(): void
    {
        // No explanation supplied - the contract requires one for this decision.
        $response = $this->decide('REJECT');

        // Contract: REJECT requires explanation - should return 422 ValidationError
        $this->assertEquals(422, $response->getStatusCode(), 'REJECT without explanation should return 422 ValidationError');
        $this->assertOcsResponseStructure($response, 422);
    }

    public function testRecordDecisionRejectWithExplanationReturns201(): void
    {
        $response = $this->decide('REJECT', 'Invalid expense');

        // Contract: REJECT with explanation returns 201 with DecisionResult
        $this->assertEquals(201, $response->getStatusCode(), 'REJECT with explanation should return 201 Created');
        $this->assertOcsResponseStructure($response, 201);
    }

    public function testRecordDecisionReturnRequiresExplanation(): void
    {
        // No explanation supplied - the contract requires one for this decision.
        $response = $this->decide('RETURN');

        // Contract: RETURN requires explanation - should return 422 ValidationError
        $this->assertEquals(422, $response->getStatusCode(), 'RETURN without explanation should return 422 ValidationError');
        $this->assertOcsResponseStructure($response, 422);
    }

    public function testRecordDecisionReturnWithExplanationReturns201(): void
    {
        $response = $this->decide('RETURN', 'Missing evidence');

        // Contract: RETURN with explanation returns 201 with DecisionResult
        $this->assertEquals(201, $response->getStatusCode(), 'RETURN with explanation should return 201 Created');
        $this->assertOcsResponseStructure($response, 201);
    }

    public function testRecordDecisionInvalidDecisionReturns400Or422(): void
    {
        $response = $this->decide('INVALID');

        // Contract: Invalid decision value should return 400 or 422
        $this->assertTrue(
            in_array($response->getStatusCode(), [400, 422], true),
            'Invalid decision should return 400 or 422'
        );
    }

    /**
     * A revision read back from the database must still carry its business fields.
     *
     * `DbTransactionRevisionRepository::save()` writes `description()` and
     * `expenseTypeTitle()` back to the row, so a revision whose accessors came back
     * empty from `mapRow()` had its description overwritten with an empty string and
     * its expense type set to NULL every time it was saved. Recording a decision
     * saves the transaction, so this exercises that write-then-read round trip
     * against the real repository and guards the data loss.
     */
    public function testDecisionDoesNotEraseTheRevisionBusinessFields(): void
    {
        $response = $this->decide('APPROVE');
        $this->assertEquals(201, $response->getStatusCode(), 'The staged decision should be accepted');

        $detail = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId());
        $this->assertEquals(200, $detail->getStatusCode(), 'The decided transaction should still be readable');

        $body = json_decode((string) $detail->getBody(), true);
        $revision = $body['ocs']['data']['activeRevision'] ?? [];

        $this->assertNotEmpty(
            $revision['description'] ?? null,
            'A saved revision must keep its description; an empty value means save() wrote back a lost field'
        );
        $this->assertNotEmpty(
            $revision['expenseType']['name'] ?? null,
            'A saved revision must keep its expense type'
        );
        $this->assertSame(
            'CC-100',
            $revision['costCenter']['code'] ?? null,
            'A saved revision must keep its cost-center snapshot'
        );
    }

    public function testRecordDecisionMissingCommandIdReturns400(): void
    {
        $response = $this->decide('APPROVE', null, false);

        // Contract: Missing X-PettyCash-Command-ID should return 400
        $this->assertEquals(400, $response->getStatusCode(), 'Missing command ID should return 400');
    }

    // ===== OUT-OF-SCOPE AUTHORIZATION (FR-004, FR-005, FR-009) =====

    /**
     * A manager must not be able to decide a transaction outside their own cost centers.
     *
     * `ManagementReviewService` builds its `AuthorizationContext` from the cost center
     * of the record under review, and `AuthorizationService::canReview()` then asks
     * whether that cost center is in that list — a comparison of a value against a
     * list built from the same value, which is always true. With only one cost center
     * in the fixture, and the acting user assigned to it, that defect is invisible;
     * this state adds a second cost center the user holds no assignment for.
     *
     * Constitution IV requires authorization to be enforced on the server regardless
     * of client behaviour, and FR-004/FR-005/FR-009 make scope part of the decision,
     * so hiding the action in the interface must never be the only restriction.
     */
    public function testDecisionOnAnUnmanagedCostCenterIsRefused(): void
    {
        ContractFixtures::prepare('scope');

        $response = $this->client->request(
            'POST',
            '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::outOfScopeTransactionId() . '/decisions',
            [
                'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
                'json' => [
                    'decision' => 'APPROVE',
                    'expectedVersion' => ContractFixtures::outOfScopeTransactionVersion(),
                ],
            ]
        );

        $this->assertEquals(
            403,
            $response->getStatusCode(),
            'A manager assigned only to CC-100 must not be able to decide a CC-200 transaction'
        );
        $this->assertOcsResponseStructure($response, 403);
    }

    /**
     * The same manager must still be allowed to decide inside their own cost center.
     *
     * A scope fix that denies everything would also satisfy the test above, so the
     * permitted case is asserted alongside it to keep the check from degrading into a
     * blanket refusal.
     */
    public function testDecisionInsideTheManagedCostCenterIsStillAllowed(): void
    {
        ContractFixtures::prepare('scope');

        $response = $this->decide('APPROVE');

        $this->assertEquals(
            201,
            $response->getStatusCode(),
            'A manager assigned to CC-100 must still be able to decide a CC-100 transaction'
        );
    }

    // ===== HELPER METHODS =====

    private function managerSheet(string $sheetId): \Psr\Http\Message\ResponseInterface
    {
        return $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/queues/cost-center/sheets/' . $sheetId
        );
    }

    /** @return array<string, mixed> */
    private function ocsData(\Psr\Http\Message\ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        self::assertArrayHasKey('ocs', $body);
        self::assertArrayHasKey('data', $body['ocs']);

        return $body['ocs']['data'];
    }

    /**
     * Assert that the response follows the OCS standard envelope structure.
     * OCS responses have: { "ocs": { "meta": {...}, "data": ... } }
     */
    private function assertOcsResponseStructure(\Psr\Http\Message\ResponseInterface $response, int $expectedStatus): void
    {
        $this->assertEquals($expectedStatus, $response->getStatusCode(), 'Unexpected status code');

        $contentType = $response->getHeaderLine('Content-Type');
        $this->assertStringContainsString('application/json', $contentType, 'Response should be JSON');

        $body = (string)$response->getBody();
        $this->assertNotEmpty($body, 'Response body should not be empty');

        $data = json_decode($body, true);
        $this->assertIsArray($data, 'Response body should be valid JSON');

        // OCS standard envelope
        $this->assertArrayHasKey('ocs', $data, 'Response should have "ocs" root key');
        $ocs = $data['ocs'];

        // OCS meta
        $this->assertArrayHasKey('meta', $ocs, 'OCS envelope should have "meta"');
        $meta = $ocs['meta'];
        $this->assertArrayHasKey('status', $meta, 'OCS meta should have "status"');
        if ($expectedStatus < 400) {
            $this->assertEquals('ok', $meta['status'], 'OCS meta.status should be "ok" for success responses');
        }
        $this->assertArrayHasKey('statuscode', $meta, 'OCS meta should have "statuscode"');
        $this->assertEquals((string)$expectedStatus, $meta['statuscode'], 'OCS meta.statuscode should match HTTP status');

        // OCS data
        $this->assertArrayHasKey('data', $ocs, 'OCS envelope should have "data"');
    }
}