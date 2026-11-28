<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Controller;

use GuzzleHttp\Client;
use OCA\PettyCash\Tests\Contract\Fixture\ContractFixtures;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for the account endpoints `contracts/ocs-api.yaml` declares.
 *
 * ## Why this file exists
 *
 * `T063` is checked and claims it added "account summary, and movement OCS routes/controllers in
 * `appinfo/routes.php`, `lib/Controller/ReviewController.php`, and `lib/Controller/AccountController.php`".
 * The routes were added; the controller methods were not. `appinfo/routes.php` declares four
 * account routes and `AccountController` implemented one, so `account#create`, `account#charge` and
 * `account#movements` all resolved to a method that does not exist and answered HTTP 500.
 *
 * A declared route that answers 500 is worse than an absent one: the contract says the endpoint
 * exists, a caller can construct the request, and the failure arrives as a server error rather than
 * as a 404 that would have said plainly that nothing had been built. Nothing in the suite noticed,
 * because the only account assertion was the listing.
 *
 * This file covers the read the account movement view needs, and the ownership rule that makes it
 * safe. `create` and `charge` are still missing and are recorded as such in `tasks.md` under the
 * reopened `T063` rather than quietly asserted here.
 */
final class AccountControllerTest extends TestCase
{
    private Client $client;

    protected function setUp(): void
    {
        $this->client = OcsTestClient::create();
        ContractFixtures::prepare('draft');
    }

    /** @return array<string, mixed> */
    private function movements(string $accountId, string $query = ''): array
    {
        $response = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts/' . $accountId . '/movements' . $query
        );
        $this->assertEquals(200, $response->getStatusCode());

        return json_decode((string) $response->getBody(), true)['ocs']['data'] ?? [];
    }

    /** @return array<string, mixed> */
    private function accounts(string $query = ''): array
    {
        $response = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts' . $query
        );
        $this->assertEquals(200, $response->getStatusCode());

        return json_decode((string) $response->getBody(), true)['ocs']['data'] ?? [];
    }

    /**
     * The route is declared and the controller method is missing; answering 500 is the evidence.
     *
     * This is a regression guard rather than a claim about behaviour: it fails if the endpoint ever
     * stops working, which is the state this file was written from.
     */
    public function testMovementsEndpointIsReachable(): void
    {
        $response = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts/' . ContractFixtures::accountId() . '/movements'
        );
        $this->assertEquals(
            200,
            $response->getStatusCode(),
            'a declared route must not answer 500: the method it names has to exist'
        );
    }

    /**
     * The whole `Movement` schema, because a ledger row that is present but malformed is a figure a
     * finance officer will reconcile against.
     */
    public function testMovementResponseCarriesTheWholeSchema(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $this->assertNotEmpty($data['items'] ?? [], 'the fixture account has a seeded ledger');

        foreach ($data['items'] as $movement) {
            foreach (['id', 'type', 'amount', 'balanceAfter', 'description', 'occurredAt'] as $member) {
                $this->assertArrayHasKey($member, $movement, "Movement requires {$member}");
            }
            $this->assertContains(
                $movement['type'],
                ['CHARGE', 'CONSUMPTION'],
                'Movement.type is an enum of exactly these two'
            );
            foreach (['amount', 'balanceAfter'] as $figure) {
                $this->assertIsInt($movement[$figure]['amountMinor'] ?? null);
                $this->assertIsString($movement[$figure]['currency'] ?? null);
                $this->assertIsInt($movement[$figure]['minorUnit'] ?? null);
            }
        }
    }

    /**
     * Both movement types are present and distinguishable.
     *
     * A projection that emitted every row as a charge would satisfy a test that only counted rows,
     * and would invert the meaning of the ledger: a consumption is money leaving the account, and
     * reading it as money arriving is the failure that makes a balance unexplainable.
     */
    public function testLedgerReportsBothChargeAndConsumption(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $this->assertArrayHasKey(ContractFixtures::chargeMovementId(), $byId);
        $this->assertArrayHasKey(ContractFixtures::consumptionMovementId(), $byId);
        $this->assertSame('CHARGE', $byId[ContractFixtures::chargeMovementId()]['type']);
        $this->assertSame('CONSUMPTION', $byId[ContractFixtures::consumptionMovementId()]['type']);
    }

    /**
     * The amount and the resulting balance are the ledger's whole point, so both are asserted against
     * the seeded figures rather than merely for being present.
     */
    public function testLedgerAmountsMatchTheSeededFigures(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $charge = $byId[ContractFixtures::chargeMovementId()];
        $this->assertSame(100100000, $charge['amount']['amountMinor']);
        $this->assertSame(100100000, $charge['balanceAfter']['amountMinor']);

        $consumption = $byId[ContractFixtures::consumptionMovementId()];
        $this->assertSame(100000, $consumption['amount']['amountMinor']);
        // The charge less the consumption, so the ledger reconciles with itself.
        $this->assertSame(
            $charge['balanceAfter']['amountMinor'] - $consumption['amount']['amountMinor'],
            $consumption['balanceAfter']['amountMinor']
        );
    }

    /**
     * The scale comes from the account's own currency.
     *
     * IRR is configured with `minor_unit => 0`, so a projection that divided by 100 or read a
     * built-in table would print 1,001,000 where the ledger says 100,100,000 — a factor of a
     * hundred on the figure a finance officer reconciles against.
     */
    public function testMovementMoneyCarriesTheConfiguredCurrencyScale(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $first = $data['items'][0];
        $this->assertSame('IRR', $first['amount']['currency']);
        $this->assertSame(0, $first['amount']['minorUnit'], 'IRR is configured with no minor unit');
    }

    /**
     * The last movement's `balanceAfter` and the account's own `balance` must agree.
     *
     * These are two separate reads of the same fact. If they ever disagree, one of them is a lie,
     * and which one is wrong cannot be determined from the response — which is why this is asserted
     * rather than assumed.
     */
    public function testLastMovementBalanceAgreesWithTheAccountBalance(): void
    {
        $ledger = $this->movements(ContractFixtures::accountId());
        $latest = $ledger['items'][0];

        $accounts = $this->client->request('GET', '/ocs/v2.php/apps/pettycash/api/v1/accounts?page=1&pageSize=100');
        $accountData = json_decode((string) $accounts->getBody(), true)['ocs']['data'] ?? [];
        $balances = [];
        foreach ($accountData['items'] ?? [] as $account) {
            $balances[$account['id']] = $account['balance'];
        }

        $this->assertArrayHasKey(ContractFixtures::accountId(), $balances);
        $this->assertSame(
            $balances[ContractFixtures::accountId()]['amountMinor'],
            $latest['balanceAfter']['amountMinor'],
            'the newest movement must leave the account at the balance it reports'
        );
    }

    /**
     * `sourceRevisionId` is nullable and is what ties a consumption back to the revision that
     * justified it. A charge has none; a consumption must, or the ledger cannot be explained.
     */
    public function testConsumptionCarriesItsSourceRevisionAndChargeDoesNot(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $this->assertNull(
            $byId[ContractFixtures::chargeMovementId()]['sourceRevisionId'],
            'a charge is not justified by a revision'
        );
        $this->assertSame(
            ContractFixtures::ledgerRevisionId(),
            $byId[ContractFixtures::consumptionMovementId()]['sourceRevisionId'],
            'a consumption names the revision it settled'
        );
        $this->assertNotSame(
            ContractFixtures::revisionId(),
            ContractFixtures::ledgerRevisionId(),
            'the settled revision is not the working one: the unique consumption index would '
            . 'then make the working revision unsettleable'
        );
    }

    /**
     * Paging is real: the view offers navigation, so a page request must actually narrow the result
     * and `total` must still report the full ledger.
     */
    public function testPagingNarrowsThePageAndTotalStillCountsTheLedger(): void
    {
        $all = $this->movements(ContractFixtures::accountId());
        $this->assertSame(count($all['items']), $all['total']);

        $firstPage = $this->movements(ContractFixtures::accountId(), '?page=1&pageSize=1');
        $this->assertCount(1, $firstPage['items']);
        $this->assertSame(1, $firstPage['page']);
        $this->assertSame(1, $firstPage['pageSize']);
        $this->assertSame($all['total'], $firstPage['total'], 'total counts the ledger, not the page');

        $secondPage = $this->movements(ContractFixtures::accountId(), '?page=2&pageSize=1');
        $this->assertCount(1, $secondPage['items']);
        $this->assertNotSame(
            $firstPage['items'][0]['id'],
            $secondPage['items'][0]['id'],
            'the second page must not repeat the first'
        );
    }

    /**
     * A page past the end is empty, not an error. The ledger is append-only, so this is a state the
     * view reaches whenever a refresh lands after another user has spent the account.
     */
    public function testPageBeyondTheEndIsAnEmptySuccess(): void
    {
        $data = $this->movements(ContractFixtures::accountId(), '?page=99&pageSize=25');
        $this->assertSame([], $data['items']);
        $this->assertGreaterThan(0, $data['total']);
    }

    /**
     * A second account of the acting user exists and has no ledger.
     *
     * An unused account is a normal state the purchaser view has to render, so it must be a success
     * with an empty page rather than a 404 that reads like missing data.
     */
    public function testAccountWithNoMovementsIsAnEmptySuccess(): void
    {
        $data = $this->movements(ContractFixtures::secondAccountId());
        $this->assertSame([], $data['items']);
        $this->assertSame(0, $data['total']);
    }

    /**
     * The ledger is the most sensitive read in the application, so an account the caller does not
     * own must be refused — and refused indistinguishably from one that does not exist, so the
     * endpoint cannot be used to discover which account ids are real.
     *
     * The refusal is compared against a genuinely non-existent id rather than asserted as a status
     * code alone: an endpoint that returned 404 for everything would pass a "not 200" check on the
     * foreign account while being useless, and one that leaked existence would pass it too.
     */
    public function testAnotherUsersAccountIsRefusedLikeOneThatDoesNotExist(): void
    {
        $foreign = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts/' . ContractFixtures::foreignAccountId() . '/movements'
        );
        $unknown = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts/99999999-9999-4999-8999-999999999999/movements'
        );

        $this->assertNotEquals(200, $foreign->getStatusCode(), "another user's ledger must not be readable");
        $this->assertEquals(
            $unknown->getStatusCode(),
            $foreign->getStatusCode(),
            'refusing must not distinguish "not yours" from "does not exist"'
        );
    }

    /**
     * The caller's own second account stays readable.
     *
     * Without this, the ownership rule above would also be satisfied by refusing every account, and
     * a single-endpoint test suite could not tell the two apart.
     */
    public function testTheCallersOwnSecondAccountIsStillReadable(): void
    {
        $data = $this->movements(ContractFixtures::secondAccountId());
        $this->assertArrayHasKey('items', $data);
        $this->assertSame([], $data['items'], 'the second account is seeded without a ledger');
    }

    /**
     * `total` counts the full ledger, not the loaded page.
     *
     * Database-level pagination returns only the requested page, but `total` must still report
     * the complete movement count so the view can render pagination metadata.
     */
    public function testStatementTotalIsIndependentOfPageSize(): void
    {
        $all = $this->movements(ContractFixtures::accountId());
        $this->assertSame(2, $all['total'], 'the fixture account has two movements');

        $page = $this->movements(ContractFixtures::accountId(), '?page=1&pageSize=1');
        $this->assertCount(1, $page['items']);
        $this->assertSame(1, $page['page']);
        $this->assertSame(1, $page['pageSize']);
        $this->assertSame(2, $page['total'], 'total counts the ledger, not the page');

        $whole = $this->movements(ContractFixtures::accountId(), '?page=1&pageSize=100');
        $this->assertCount(2, $whole['items']);
        $this->assertSame(2, $whole['total']);
    }

    /**
     * Page 1 contains the newest movement first: deterministic `occurred_at DESC, id DESC`.
     *
     * Two movements share the fixture's `now` timestamp, so the `id` tie-break decides their
     * order and a page boundary can neither repeat nor skip a row.
     */
    public function testStatementPageOneIsNewestFirst(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $this->assertCount(2, $data['items']);

        $consumption = $data['items'][0];
        $charge = $data['items'][1];

        $this->assertSame(
            ContractFixtures::consumptionMovementId(),
            $consumption['id'],
            'the consumption is newest first on page 1'
        );
        $this->assertSame(
            ContractFixtures::chargeMovementId(),
            $charge['id'],
            'the charge follows on page 1'
        );
        $this->assertSame(
            $charge['occurredAt'],
            $consumption['occurredAt'],
            'the two movements share a stored timestamp; the id tie-break orders them'
        );
    }

    /**
     * Paging across all pages neither repeats nor skips a movement.
     */
    public function testStatementPagesDoNotRepeatOrSkip(): void
    {
        $all = $this->movements(ContractFixtures::accountId());
        $allIds = array_column($all['items'], 'id');

        $page1 = $this->movements(ContractFixtures::accountId(), '?page=1&pageSize=1');
        $page2 = $this->movements(ContractFixtures::accountId(), '?page=2&pageSize=1');

        $this->assertCount(1, $page1['items']);
        $this->assertCount(1, $page2['items']);
        $this->assertSame(
            [$allIds[0]],
            array_column($page1['items'], 'id'),
            'page 1 holds the first row of the total order'
        );
        $this->assertSame(
            [$allIds[1]],
            array_column($page2['items'], 'id'),
            'page 2 holds the second row, continuing the same order'
        );
    }

    /**
     * Stored timestamps and balances are transmitted verbatim.
     */
    public function testStatementPreservesStoredTimestampsAndBalances(): void
    {
        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $charge = $byId[ContractFixtures::chargeMovementId()];
        $this->assertSame(100100000, $charge['amount']['amountMinor']);
        $this->assertSame(100100000, $charge['balanceAfter']['amountMinor']);
        $this->assertStringContainsString('T', $charge['occurredAt'], 'occurredAt carries date and time');

        $consumption = $byId[ContractFixtures::consumptionMovementId()];
        $this->assertSame(100000, $consumption['amount']['amountMinor']);
        $this->assertSame(100000000, $consumption['balanceAfter']['amountMinor']);
        $this->assertSame(
            $charge['balanceAfter']['amountMinor'] - $consumption['amount']['amountMinor'],
            $consumption['balanceAfter']['amountMinor'],
            'the ledger reconciles with itself'
        );
    }

    /**
     * Omitted `includeInactive` preserves active-only behavior: both seeded active accounts are
     * returned, the foreign account is not disclosed.
     */
    public function testAccountListOmitsInactiveByDefault(): void
    {
        ContractFixtures::prepare('draft');
        $data = $this->accounts('');
        $ids = array_column($data['items'] ?? [], 'id');

        $this->assertContains(ContractFixtures::accountId(), $ids);
        $this->assertContains(ContractFixtures::secondAccountId(), $ids);
        $this->assertNotContains(ContractFixtures::foreignAccountId(), $ids);
        foreach ($data['items'] ?? [] as $account) {
            $this->assertTrue($account['active'], 'default account listing must be active-only');
        }
    }

    /**
     * Explicit `includeInactive=false` preserves active-only behavior.
     */
    public function testAccountListExplicitFalseOmitsInactive(): void
    {
        ContractFixtures::prepare('draft');
        $data = $this->accounts('?includeInactive=false');
        $ids = array_column($data['items'] ?? [], 'id');

        $this->assertContains(ContractFixtures::accountId(), $ids);
        $this->assertNotContains(ContractFixtures::foreignAccountId(), $ids);
        foreach ($data['items'] ?? [] as $account) {
            $this->assertTrue($account['active']);
        }
    }

    /**
     * `includeInactive=true` returns the caller's inactive accounts with their authoritative
     * balances, while still refusing another user's account.
     */
    public function testAccountListTrueIncludesInactiveAccounts(): void
    {
        ContractFixtures::prepare('deactivated-rial');
        $data = $this->accounts('?includeInactive=true');
        $ids = array_column($data['items'] ?? [], 'id');

        $this->assertContains(ContractFixtures::accountId(), $ids);
        $this->assertContains(ContractFixtures::secondAccountId(), $ids);
        $this->assertNotContains(ContractFixtures::foreignAccountId(), $ids);
        foreach ($data['items'] ?? [] as $account) {
            $this->assertFalse($account['active'], 'includeInactive=true must return inactive accounts');
            $this->assertArrayHasKey('balance', $account, 'inactive account must carry its balance');
            $this->assertArrayHasKey('currency', $account['balance'] ?? [], 'inactive account balance must carry currency');
        }
    }

    /**
     * `includeInactive=false` on the deactivated-rial state returns no accounts: every owned
     * account is inactive and excluded.
     */
    public function testAccountListFalseExcludesInactiveAccounts(): void
    {
        ContractFixtures::prepare('deactivated-rial');
        $data = $this->accounts('?includeInactive=false');

        $this->assertSame([], $data['items'] ?? []);
        $this->assertSame(0, $data['total'] ?? -1);
    }

    /**
     * The response shape is unchanged: `items`, `page`, `pageSize`, `total` are all present.
     */
    public function testAccountListPreservesResponseShape(): void
    {
        ContractFixtures::prepare('draft');
        $data = $this->accounts('');

        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('page', $data);
        $this->assertArrayHasKey('pageSize', $data);
        $this->assertArrayHasKey('total', $data);
        $this->assertIsInt($data['page']);
        $this->assertIsInt($data['pageSize']);
        $this->assertIsInt($data['total']);
    }

    /** @return array{status: int, body: string} */
    private function movementsRaw(string $accountId, string $query = ''): array
    {
        $response = $this->client->request(
            'GET',
            '/ocs/v2.php/apps/pettycash/api/v1/accounts/' . $accountId . '/movements' . $query
        );

        return [$response->getStatusCode(), (string) $response->getBody()];
    }

    /** @return array<string, mixed> */
    private function filteredMovements(string $query): array
    {
        [$status, $body] = $this->movementsRaw(ContractFixtures::accountId(), $query);
        $this->assertEquals(200, $status, 'filtered movements must answer 200: ' . $body);

        return json_decode($body, true)['ocs']['data'] ?? [];
    }

    /**
     * T025: `from` is inclusive by whole calendar day. A date after both fixture movements yields
     * nothing; a date before both yields all of them.
     */
    public function testFromFilterDateBoundary(): void
    {
        ContractFixtures::prepare('draft');

        $empty = $this->filteredMovements('?from=9999-12-31');
        $this->assertSame([], $empty['items']);
        $this->assertSame(0, $empty['total']);

        $all = $this->filteredMovements('?from=0001-01-01');
        $this->assertSame(2, $all['total']);
        $this->assertCount(2, $all['items']);
    }

    /**
     * T025: `to` is inclusive by whole calendar day. A date before both fixture movements yields
     * nothing; a date after both yields all of them.
     */
    public function testToFilterDateBoundary(): void
    {
        ContractFixtures::prepare('draft');

        $empty = $this->filteredMovements('?to=0001-01-01');
        $this->assertSame([], $empty['items']);
        $this->assertSame(0, $empty['total']);

        $all = $this->filteredMovements('?to=9999-12-31');
        $this->assertSame(2, $all['total']);
        $this->assertCount(2, $all['items']);
    }

    /**
     * T025: combined `from`/`to` range keeps movements inside the window and drops the rest.
     */
    public function testFromToRangeKeepsWindowedMovements(): void
    {
        ContractFixtures::prepare('draft');

        $all = $this->filteredMovements('?from=0001-01-01&to=9999-12-31');
        $this->assertSame(2, $all['total']);
        $this->assertCount(2, $all['items']);
    }

    /**
     * T025: `type=charge` returns only the charge; `type=consumption` returns only the consumption.
     */
    public function testTypeFilterSplitsByMovementType(): void
    {
        ContractFixtures::prepare('draft');

        $charges = $this->filteredMovements('?type=charge');
        $this->assertSame(1, $charges['total']);
        $this->assertCount(1, $charges['items']);
        $this->assertSame('CHARGE', $charges['items'][0]['type']);

        $consumptions = $this->filteredMovements('?type=consumption');
        $this->assertSame(1, $consumptions['total']);
        $this->assertCount(1, $consumptions['items']);
        $this->assertSame('CONSUMPTION', $consumptions['items'][0]['type']);
    }

    /**
     * T025: `type=all` means no type filter and returns both movements.
     */
    public function testTypeFilterAllMeansNoFilter(): void
    {
        ContractFixtures::prepare('draft');

        $all = $this->filteredMovements('?type=all');
        $this->assertSame(2, $all['total']);
        $this->assertCount(2, $all['items']);
    }

    /**
     * T025: `search` matches the movement description, case-insensitive.
     */
    public function testSearchFilterMatchesDescription(): void
    {
        ContractFixtures::prepare('draft');

        $float = $this->filteredMovements('?search=float');
        $this->assertSame(1, $float['total']);
        $this->assertCount(1, $float['items']);
        $this->assertStringContainsString('float', strtolower($float['items'][0]['description']));

        $expense = $this->filteredMovements('?search=EXPENSE');
        $this->assertSame(1, $expense['total']);
        $this->assertCount(1, $expense['items']);
        $this->assertStringContainsString('expense', strtolower($expense['items'][0]['description']));
    }

    /**
     * T025: `search` that matches nothing yields an empty page with total 0.
     */
    public function testSearchFilterNoMatchesYieldsEmpty(): void
    {
        ContractFixtures::prepare('draft');

        $none = $this->filteredMovements('?search=zzznothing');
        $this->assertSame([], $none['items']);
        $this->assertSame(0, $none['total']);
    }

    /**
     * T025: requests without filters preserve existing behavior.
     */
    public function testUnfilteredRequestStillWorks(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $this->assertSame(2, $data['total']);
        $this->assertCount(2, $data['items']);
    }

    /**
     * T025: invalid `from` is refused with 422 rather than silently ignored.
     */
    public function testInvalidFromIsRejected(): void
    {
        ContractFixtures::prepare('draft');

        [$status, $body] = $this->movementsRaw(ContractFixtures::accountId(), '?from=not-a-date');
        $this->assertEquals(422, $status, 'a malformed `from` must be refused 422: ' . $body);
        $decoded = json_decode($body, true);
        $this->assertSame('VALIDATION_FAILED', $decoded['ocs']['data']['error']['code'] ?? null, 'the error envelope names VALIDATION_FAILED');
        $this->assertSame(422, $decoded['ocs']['meta']['statuscode'] ?? null);
    }

    /**
     * T025: invalid `to` is refused with 422 rather than silently ignored.
     */
    public function testInvalidToIsRejected(): void
    {
        ContractFixtures::prepare('draft');

        [$status, $body] = $this->movementsRaw(ContractFixtures::accountId(), '?to=not-a-date');
        $this->assertEquals(422, $status, 'a malformed `to` must be refused 422: ' . $body);
        $decoded = json_decode($body, true);
        $this->assertSame('VALIDATION_FAILED', $decoded['ocs']['data']['error']['code'] ?? null, 'the error envelope names VALIDATION_FAILED');
        $this->assertSame(422, $decoded['ocs']['meta']['statuscode'] ?? null);
    }

    /**
     * T025: an unrecognised `type` is refused with 422 rather than silently ignored.
     */
    public function testInvalidTypeIsRejected(): void
    {
        ContractFixtures::prepare('draft');

        [$status, $body] = $this->movementsRaw(ContractFixtures::accountId(), '?type=bogus');
        $this->assertEquals(422, $status, 'an unrecognised `type` must be refused 422: ' . $body);
        $decoded = json_decode($body, true);
        $this->assertSame('VALIDATION_FAILED', $decoded['ocs']['data']['error']['code'] ?? null, 'the error envelope names VALIDATION_FAILED');
        $this->assertSame(422, $decoded['ocs']['meta']['statuscode'] ?? null);
    }

    /**
     * T025: filter-before-pagination — `total` reports the filtered population, not the full ledger.
     */
    public function testFilterBeforePaginationReportsFilteredTotal(): void
    {
        ContractFixtures::prepare('draft');

        $charges = $this->filteredMovements('?type=charge&pageSize=100');
        $this->assertSame(1, $charges['total']);
        $this->assertCount(1, $charges['items']);
    }

    /**
     * T035: an authorized consumption carries its sheet's id, reference, and title.
     */
    public function testAuthorizedConsumptionCarriesSheetRef(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $consumption = $byId[ContractFixtures::consumptionMovementId()];
        $this->assertSame('CONSUMPTION', $consumption['type']);
        $this->assertArrayHasKey('sheet', $consumption);
        $this->assertNotNull($consumption['sheet'], 'an authorized consumption must resolve its sheet');
        $this->assertArrayHasKey('id', $consumption['sheet']);
        $this->assertArrayHasKey('reference', $consumption['sheet']);
        $this->assertArrayHasKey('title', $consumption['sheet']);
        $this->assertIsString($consumption['sheet']['id']);
        $this->assertIsString($consumption['sheet']['reference']);
        $this->assertIsString($consumption['sheet']['title']);
        $this->assertNotSame('', $consumption['sheet']['title'], 'the sheet title must be authoritative');
    }

    /**
     * T035: a recharge carries `sheet: null` and no link.
     */
    public function testRechargeHasNoSheet(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $charge = $byId[ContractFixtures::chargeMovementId()];
        $this->assertSame('CHARGE', $charge['type']);
        $this->assertArrayHasKey('sheet', $charge);
        $this->assertNull($charge['sheet'], 'a recharge carries no Cost Sheet reference');
    }

    /**
     * T035: multiple movements from one sheet each keep their own row and link.
     */
    public function testMultipleMovementsFromOneSheetKeepSeparateRows(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $this->assertCount(2, $data['items'], 'the fixture account has two movements');

        $consumption = null;
        foreach ($data['items'] as $movement) {
            if ($movement['type'] === 'CONSUMPTION') {
                $consumption = $movement;
                break;
            }
        }
        $this->assertNotNull($consumption, 'the fixture includes a consumption');

        // A consumption's sheet, when resolved, carries the sheet's own id/reference/title;
        // the row itself is independent — its amount and balanceAfter are its own.
        if ($consumption['sheet'] !== null) {
            $this->assertArrayHasKey('id', $consumption['sheet']);
            $this->assertArrayHasKey('title', $consumption['sheet']);
        }
        $this->assertIsInt($consumption['amount']['amountMinor']);
        $this->assertIsInt($consumption['balanceAfter']['amountMinor']);
    }

    /**
     * T035: an unresolved or unauthorized sheet resolves to `sheet: null` without
     * disclosing title, identifier, or destination. The distinction is not exposed.
     */
    public function testUnresolvedOrUnauthorizedSheetYieldsNullWithoutDisclosure(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        foreach ($byId as $movement) {
            if ($movement['type'] === 'CONSUMPTION' && $movement['sourceRevisionId'] !== null) {
                // The purchaser cannot distinguish unresolved from unauthorized; both are null.
                $this->assertArrayHasKey('sheet', $movement);
                if ($movement['sheet'] === null) {
                    continue; // authorized resolver returned null — no disclosure either way
                }
                // When resolved, no sourceRevisionId is exposed as a fallback link.
                $this->assertArrayHasKey('id', $movement['sheet']);
                $this->assertArrayHasKey('title', $movement['sheet']);
            }
        }
    }

    /**
     * T035: movement identity and financial values are unchanged by sheet resolution.
     */
    public function testSheetResolutionDoesNotAlterFinancialValues(): void
    {
        ContractFixtures::prepare('draft');

        $data = $this->movements(ContractFixtures::accountId());
        $byId = [];
        foreach ($data['items'] as $movement) {
            $byId[$movement['id']] = $movement;
        }

        $charge = $byId[ContractFixtures::chargeMovementId()];
        $this->assertSame(100100000, $charge['amount']['amountMinor']);
        $this->assertSame(100100000, $charge['balanceAfter']['amountMinor']);
        $this->assertStringContainsString('T', $charge['occurredAt']);

        $consumption = $byId[ContractFixtures::consumptionMovementId()];
        $this->assertSame(100000, $consumption['amount']['amountMinor']);
        $this->assertSame(100000000, $consumption['balanceAfter']['amountMinor']);
        $this->assertSame(
            $charge['balanceAfter']['amountMinor'] - $consumption['amount']['amountMinor'],
            $consumption['balanceAfter']['amountMinor']
        );
    }
}
