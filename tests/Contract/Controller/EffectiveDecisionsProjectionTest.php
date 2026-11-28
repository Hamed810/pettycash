<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Controller;

use GuzzleHttp\Client;
use OCA\PettyCash\Tests\Contract\Fixture\ContractFixtures;
use PHPUnit\Framework\TestCase;

/**
 * FR-094: the live contract for `TransactionDetail.effectiveDecisions`.
 *
 * The formatter unit suite pins the selection matrix in isolation; this suite pins the wire
 * behavior an authorized purchaser client actually sees: the field on `GET /transactions/{id}`
 * and inside `DecisionResult.transaction`, the empty answers, the retained approvals of a
 * pending review, the exclusion of RETURNs and of superseded revisions, the unchanged full
 * history beside it, the additive envelope, and the unchanged authorization refusal.
 *
 * Every test stages the fixture transaction fresh via `prepare('submitted')`, because deciding
 * it — like every decision suite — moves it out of the state it names.
 */
final class EffectiveDecisionsProjectionTest extends TestCase
{
    /**
     * A role-less principal this suite creates and removes for the foreign-read
     * assertion. The shared credential owns every fixture transaction, so the
     * out-of-scope read must come from someone else — the same reason
     * `HistoryEvidenceControllerTest` uses a probe instead of the owner.
     */
    private const PROBE_UID = 'pettycash-fr094-probe';

    private Client $client;

    private Client $probe;

    private string $probePassword = '';

    protected function setUp(): void
    {
        $this->client = OcsTestClient::create();
        $this->probePassword = bin2hex(random_bytes(16));
        $this->runFixture('probe-user-fixture.php', 'create', [$this->probePassword]);
        $baseUrl = getenv('PETTYCASH_TEST_BASE_URL') ?: 'http://localhost';
        $this->probe = new Client([
            'base_uri' => $baseUrl,
            'headers' => ['Accept' => 'application/json', 'OCS-APIRequest' => 'true'],
            'http_errors' => false,
            'verify' => false,
            'allow_redirects' => false,
            'auth' => [self::PROBE_UID, $this->probePassword],
        ]);
        ContractFixtures::prepare('submitted');
    }

    protected function tearDown(): void
    {
        // The probe fixture reuses its name across runs, so a leftover role
        // grant or account would silently widen a later incarnation's scope.
        $this->runFixture('probe-user-fixture.php', 'purge', []);
    }

    public function testAnUndecidedTransactionPresentsAnEmptyProjection(): void
    {
        // Scenario 1: no effective decisions. The empty array is the field's real empty answer,
        // not an omitted field — presence and emptiness are asserted together.
        $data = $this->transactionDetail();

        self::assertArrayHasKey('effectiveDecisions', $data, 'FR-094 field presence on the detail payload');
        self::assertSame([], $data['effectiveDecisions']);
        self::assertSame([], $data['decisions'], 'The undecided transaction has no history either');
    }

    public function testAPendingSeniorReviewKeepsTheCostCenterApprovalEffective(): void
    {
        // Scenario 2: awaiting the next stage is not an empty projection. The recorded approval
        // stays effective, and the transaction's own status is unchanged by the projection.
        $this->decide('APPROVE');

        $data = $this->transactionDetail();

        self::assertSame('COST_CENTER_APPROVED', $data['status']);
        self::assertCount(1, $data['effectiveDecisions']);
        self::assertSame('COST_CENTER', $data['effectiveDecisions'][0]['stage']);
        self::assertSame('APPROVE', $data['effectiveDecisions'][0]['decision']);
        self::assertCount(1, $data['decisions'], 'The history and the projection have the same single entry');
    }

    public function testASeniorRejectionPresentsTheApprovalAndTheRejection(): void
    {
        // Scenario 3: a terminal rejection does not invalidate the approval recorded before it.
        $this->decide('APPROVE');
        $this->decide('REJECT', 'Contract fixture: outside policy.');

        $data = $this->transactionDetail();

        self::assertSame('SENIOR_REJECTED', $data['status']);
        self::assertSame(
            [['stage' => 'COST_CENTER', 'decision' => 'APPROVE'], ['stage' => 'SENIOR', 'decision' => 'REJECT']],
            array_map(static fn (array $e): array => ['stage' => $e['stage'], 'decision' => $e['decision']], $data['effectiveDecisions'])
        );
    }

    public function testAFinanceRejectionPresentsAllThreeStagesInOrder(): void
    {
        // Scenario 4: two approvals then the finance rejection, in deterministic stage order.
        $this->decide('APPROVE');
        $this->decide('APPROVE');
        $this->decide('REJECT', 'Contract fixture: outside policy.');

        $data = $this->transactionDetail();

        self::assertSame(
            ['COST_CENTER', 'SENIOR', 'FINANCE'],
            array_column($data['effectiveDecisions'], 'stage'),
            'The presentation order is the stage order, not the decision order'
        );
        self::assertSame(['APPROVE', 'APPROVE', 'REJECT'], array_column($data['effectiveDecisions'], 'decision'));
    }

    public function testAReturnPresentsNothingWhileTheHistoryKeepsTheReturn(): void
    {
        // Scenario 6: no RETURN entry, and the approval that preceded it on the same revision
        // is not resurrected. Scenario 8's half: the full history is untouched.
        $this->decide('APPROVE');
        $this->decide('RETURN', 'Contract fixture: returned for correction.');

        $data = $this->transactionDetail();

        self::assertSame('AWAITING_PURCHASER_CORRECTION', $data['status']);
        self::assertSame([], $data['effectiveDecisions'], 'A returned revision presents nothing as currently effective');
        self::assertCount(2, $data['decisions']);
        self::assertSame(
            ['COST_CENTER', 'SENIOR'],
            array_column($data['decisions'], 'stage'),
            'decisions[] keeps both recorded decisions, the RETURN included'
        );
    }

    public function testAResubmittedTransactionPresentsOnlyItsNewRevisionDecisions(): void
    {
        // Scenario 7: after correction and resubmission the new revision starts empty, and the
        // old revision's approval is never presented — even though decisions[] still carries it.
        // Re-deciding the new revision then shows exactly its own decision.
        $this->decide('APPROVE');
        $this->decide('RETURN', 'Contract fixture: returned for correction.');
        $returnedDetail = $this->transactionDetail();
        $revisionOneApprovalId = $returnedDetail['decisions'][0]['id'];

        $this->createCorrectionDraft();
        $this->resubmit();

        $resubmitted = $this->transactionDetail();
        self::assertSame('AWAITING_COST_CENTER_REVIEW', $resubmitted['status'], 'Resubmission restarts review at cost center');
        self::assertSame([], $resubmitted['effectiveDecisions'], 'The new revision has no effective decisions yet');
        self::assertCount(2, $resubmitted['decisions'], 'The resubmitted transaction keeps its revision-1 history');

        $this->decide('APPROVE');

        $redecided = $this->transactionDetail();
        self::assertCount(1, $redecided['effectiveDecisions']);
        self::assertSame('APPROVE', $redecided['effectiveDecisions'][0]['decision']);
        self::assertNotSame(
            $revisionOneApprovalId,
            $redecided['effectiveDecisions'][0]['id'],
            'The presented decision is the new revision\'s, never the superseded one'
        );
        self::assertCount(3, $redecided['decisions'], 'The history now carries both revisions\' decisions');
    }

    public function testTheDecisionResponseEmbedsTheProjectionOnItsTransaction(): void
    {
        // `DecisionResult.transaction` embeds the detail payload, so the projection must be
        // present there too — the decisioning client reads the same shape.
        $response = $this->decide('APPROVE');
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(201, $response->getStatusCode());
        self::assertArrayHasKey('effectiveDecisions', $body['ocs']['data']['transaction']);
        self::assertSame(
            [['stage' => 'COST_CENTER', 'decision' => 'APPROVE']],
            array_map(static fn (array $e): array => ['stage' => $e['stage'], 'decision' => $e['decision']], $body['ocs']['data']['transaction']['effectiveDecisions'])
        );
    }

    public function testTheProjectionDisclosesNoReviewerInformationBeyondTheHistory(): void
    {
        // Scenario 9's identity half: the projection's actor data is the same recorded snapshot
        // `decisions[]` already carries — no new identity field, no rewritten name or role.
        $this->decide('APPROVE');

        $data = $this->transactionDetail();

        $historyActor = $data['decisions'][0]['actor'];
        self::assertSame($historyActor, $data['effectiveDecisions'][0]['actor']);
        self::assertSame($data['decisions'][0]['decidedAt'], $data['effectiveDecisions'][0]['decidedAt']);
        self::assertSame($data['decisions'][0]['explanation'], $data['effectiveDecisions'][0]['explanation']);
    }

    public function testAForeignTransactionRemainsUndisclosed(): void
    {
        // Scenario 9's authorization half: a role-less foreign principal keeps the existing
        // 404 answer on the detail read; the projection widens nothing and its absence
        // discloses nothing.
        ContractFixtures::prepare('scope');

        $response = $this->probe->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::outOfScopeTransactionId()
        );

        self::assertSame(404, $response->getStatusCode(), 'The foreign detail read keeps its existing refusal');
    }

    public function testTheDetailResponseRemainsAdditivelyCompatible(): void
    {
        // Scenario 10: the historic detail members are all still present beside the new field,
        // so an existing consumer that ignores `effectiveDecisions` reads exactly what it read
        // before.
        $data = $this->transactionDetail();

        foreach (['id', 'sheetId', 'activeRevision', 'stage', 'status', 'version', 'allowedActions', 'decisions', 'evidence', 'evidenceCount', 'evidenceRequired'] as $member) {
            self::assertArrayHasKey($member, $data, "The additive amendment must not remove `$member`");
        }
        self::assertArrayHasKey('effectiveDecisions', $data);
    }

    private function transactionDetail(): array
    {
        $response = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId()
        );

        self::assertSame(200, $response->getStatusCode(), 'The staged transaction must be readable');

        return $this->ocsData($response);
    }

    private function decide(string $decision, ?string $explanation = null): \Psr\Http\Message\ResponseInterface
    {
        $payload = [
            'decision' => $decision,
            'expectedVersion' => $this->currentVersion(),
        ];
        if ($explanation !== null) {
            $payload['explanation'] = $explanation;
        }

        $response = $this->client->request('POST', '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId() . '/decisions', [
            'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
            'json' => $payload,
        ]);

        self::assertSame(
            201,
            $response->getStatusCode(),
            "The staged `$decision` must be recordable. Answered instead: " . (string) $response->getBody()
        );

        return $response;
    }

    private function createCorrectionDraft(): void
    {
        $response = $this->client->request('POST', '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId() . '/correction', [
            'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
            'json' => ['expectedVersion' => $this->currentVersion()],
        ]);

        self::assertSame(
            201,
            $response->getStatusCode(),
            'The correction draft must be creatable. Answered instead: ' . (string) $response->getBody()
        );
    }

    private function resubmit(): void
    {
        $response = $this->client->request('POST', '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId() . '/resubmit', [
            'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
            'json' => ['expectedVersion' => $this->currentVersion()],
        ]);

        self::assertSame(
            200,
            $response->getStatusCode(),
            'The correction must resubmit. Answered instead: ' . (string) $response->getBody()
        );
    }

    private function currentVersion(): int
    {
        return (int) $this->transactionDetail()['version'];
    }

    private function ocsData(\Psr\Http\Message\ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true);
        self::assertIsArray($body);
        self::assertArrayHasKey('ocs', $body);
        self::assertArrayHasKey('data', $body['ocs']);

        return $body['ocs']['data'];
    }

    /** @return array<string, mixed> */
    private function runFixture(string $script, string $action, array $args): array
    {
        $fixture = dirname(__DIR__) . '/Fixture/' . $script;
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($fixture) . ' ' . $action . ' ' . escapeshellarg(self::PROBE_UID);
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }
        $output = shell_exec($command . ' 2>&1');

        self::assertIsString($output, 'the probe fixture must run');
        $decoded = json_decode(trim($output), true);
        self::assertIsArray($decoded, 'the probe fixture must print a JSON manifest: ' . (string) $output);

        return $decoded;
    }
}
