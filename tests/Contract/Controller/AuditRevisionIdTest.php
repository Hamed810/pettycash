<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Controller;

use GuzzleHttp\Client;
use OCA\PettyCash\Tests\Contract\Fixture\ContractFixtures;
use PHPUnit\Framework\TestCase;

/**
 * FR-012-065: `GET /transactions/{id}/audit` emits each audit event's `revisionId`, taken from the
 * event's own revision identifier -- never inferred from ordering or timestamps -- and omits it when
 * the event carries none.
 */
final class AuditRevisionIdTest extends TestCase
{
    private Client $client;

    protected function setUp(): void
    {
        $this->client = OcsTestClient::create();
    }

    private function transactionUrl(string $suffix = ''): string
    {
        return '/ocs/v2.php/apps/pettycash/api/v1/transactions/' . ContractFixtures::transactionId() . $suffix;
    }

    private function sheetUrl(string $suffix): string
    {
        return '/ocs/v2.php/apps/pettycash/api/v1/sheets/' . ContractFixtures::sheetId() . $suffix;
    }

    private function currentVersion(): int
    {
        $response = $this->client->request('GET', $this->transactionUrl());
        $data = json_decode((string) $response->getBody(), true)['ocs']['data'] ?? [];

        return (int) ($data['version'] ?? -1);
    }

    /** Submit the sheet, then record one cost-centre approval, producing audit events with a revision. */
    private function submitAndApproveOnce(): void
    {
        $submit = $this->client->request('POST', $this->sheetUrl('/submit'), [
            'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
            'json' => ['expectedVersion' => ContractFixtures::sheetVersion()],
        ]);
        self::assertSame(200, $submit->getStatusCode(), 'the submit must succeed. Answered instead: ' . (string) $submit->getBody());

        $decision = $this->client->request('POST', $this->transactionUrl('/decisions'), [
            'headers' => ['X-PettyCash-Command-ID' => ContractFixtures::commandId()],
            'json' => ['decision' => 'APPROVE', 'expectedVersion' => $this->currentVersion()],
        ]);
        self::assertSame(
            201,
            $decision->getStatusCode(),
            'the cost-centre approval must succeed so the audit trail has a decision event. '
            . 'Answered instead: ' . (string) $decision->getBody()
        );
    }

    /** @return list<array<string, mixed>> */
    private function timeline(): array
    {
        $response = $this->client->request('GET', $this->transactionUrl('/audit'), [
            'query' => ['page' => 1, 'pageSize' => 100],
        ]);
        self::assertSame(200, $response->getStatusCode(), 'the audit page must answer 200');
        $data = json_decode((string) $response->getBody(), true)['ocs']['data'] ?? [];
        self::assertIsArray($data['items'] ?? null, 'AuditPage carries `items`');

        return $data['items'];
    }

    /** @return list<array<string, mixed>> */
    private function revisions(): array
    {
        $response = $this->client->request('GET', $this->transactionUrl('/revisions'));
        self::assertSame(200, $response->getStatusCode(), 'the revisions endpoint must answer 200');
        $data = json_decode((string) $response->getBody(), true)['ocs']['data'] ?? [];
        self::assertIsArray($data, 'the revisions response is a list');

        return $data;
    }

    public function testDecisionAuditEventCarriesRevisionId(): void
    {
        ContractFixtures::prepare('draft');
        $this->submitAndApproveOnce();

        $items = $this->timeline();
        self::assertNotEmpty($items, 'the audit trail must contain events');

        $decisionEvents = array_values(array_filter(
            $items,
            static fn (array $e): bool => ($e['eventType'] ?? null) === 'APPROVED'
        ));
        self::assertNotEmpty($decisionEvents, 'the audit trail must contain the recorded approval');

        $revisions = $this->revisions();
        self::assertNotEmpty($revisions, 'the transaction must expose its revisions');
        $revisionIds = array_map(static fn (array $r): mixed => $r['id'] ?? null, $revisions);
        self::assertNotContains(null, $revisionIds, 'every revision must carry a public id');

        $decisionEvent = $decisionEvents[0];
        self::assertArrayHasKey('revisionId', $decisionEvent, 'a decision audit event must carry revisionId');
        self::assertIsString($decisionEvent['revisionId'], 'revisionId must be the revision public uuid, not a surrogate key');
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $decisionEvent['revisionId'],
            'revisionId must match the contract uuid shape'
        );
        self::assertContains(
            $decisionEvent['revisionId'],
            $revisionIds,
            'the audit event revisionId must identify one of the transaction revisions'
        );
    }

    public function testRevisionIdIsOmittedWhenAnEventCarriesNone(): void
    {
        ContractFixtures::prepare('draft');
        $this->submitAndApproveOnce();

        $items = $this->timeline();
        self::assertNotEmpty($items);

        // The sheet submission event carries no revision identifier.
        $submittedEvents = array_values(array_filter(
            $items,
            static fn (array $e): bool => ($e['eventType'] ?? null) === 'SUBMITTED'
        ));
        self::assertNotEmpty($submittedEvents, 'the audit trail must contain the submission');

        self::assertArrayNotHasKey(
            'revisionId',
            $submittedEvents[0],
            'a submission audit event must omit revisionId when it carries none'
        );
    }
}
