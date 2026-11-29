<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Account;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\PettyCash\Domain\Account\AccountMovement;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;
use OCA\PettyCash\Domain\Shared\Money;
use PHPUnit\Framework\TestCase;

/**
 * Aggregate movement domain invariants (T055, A02).
 *
 * Verifies that:
 *   * Charge and legacy consumption movements carry null sheetPublicId.
 *   * Aggregate consumption movements can carry a sheet identity.
 *   * sheetPublicId is nullable for every movement type.
 *   * Movement amount must be positive; invalid amounts are refused.
 *   * Consumption requires a source revision and (when created) a source decision.
 *   * Historical hydrated rows may lack source_decision_id and sheetPublicId.
 *   * The final rejection decision is the settlement trigger, not the expense authorizer:
 *     an aggregate consumption with a rejecting trigger decision carries the sheet
 *     identity; the decision vs amount relationship is validated at the service layer.
 */
final class AccountMovementAggregateInvariantTest extends TestCase
{
    private static function money(int $minorUnits, string $code = 'IRR'): Money
    {
        return Money::of($minorUnits, CurrencyCode::fromString($code));
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function testChargeMovementHasNullSheetIdentity(): void
    {
        $m = new AccountMovement(
            'id-1',
            MovementType::Charge,
            self::money(5000),
            self::money(5000),
            'recharge',
            'cmd-1',
            null,
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
        self::assertNull($m->sheetPublicId);
        self::assertSame(MovementType::Charge, $m->type);
    }

    public function testLegacyConsumptionMovementHasNullSheetIdentity(): void
    {
        $m = new AccountMovement(
            'id-2',
            MovementType::Consumption,
            self::money(5000),
            self::money(5000),
            'legacy expense',
            'cmd-2',
            'rev-1',
            self::now(),
            null,
            null,
            null,
            'dec-1',
            null
        );
        self::assertNull($m->sheetPublicId);
        self::assertSame(MovementType::Consumption, $m->type);
    }

    public function testAggregateConsumptionMovementCarriesSheetIdentity(): void
    {
        $sheetPublicId = 'sheet-abc-123';
        $m = new AccountMovement(
            'id-3',
            MovementType::Consumption,
            self::money(15000),
            self::money(15000),
            'aggregate settlement',
            'cmd-3',
            'rev-final',
            self::now(),
            null,
            null,
            null,
            'dec-final',
            $sheetPublicId
        );
        self::assertSame($sheetPublicId, $m->sheetPublicId);
        self::assertSame(MovementType::Consumption, $m->type);
        self::assertSame('rev-final', $m->sourceRevisionId);
        self::assertSame('dec-final', $m->sourceDecisionId);
    }

    public function testRejectedTriggerStillRecordsSheetIdentity(): void
    {
        // A final rejection can trigger settlement but carries no approved amount.
        // The domain layer records the trigger decision, not a synthetic authorization.
        // The decision vs amount relationship is validated at the service layer (T006+);
        // the domain layer only stores the values passed to it.
        $m = new AccountMovement(
            'id-4',
            MovementType::Consumption,
            self::money(15000),
            self::money(15000),
            'fully rejected sheet settled with zero net',
            'cmd-4',
            'rev-reject',
            self::now(),
            null,
            null,
            null,
            'dec-reject',
            'sheet-xyz'
        );
        self::assertSame('sheet-xyz', $m->sheetPublicId);
        self::assertSame('dec-reject', $m->sourceDecisionId);
        self::assertSame(MovementType::Consumption, $m->type);
    }

    public function testNegativeAmountIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Movement amount must be positive');
        new AccountMovement(
            'id-5',
            MovementType::Charge,
            self::money(-100),
            self::money(-100),
            'invalid',
            'cmd-5',
            null,
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
    }

    public function testZeroAmountIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Movement amount must be positive');
        new AccountMovement(
            'id-6',
            MovementType::Charge,
            self::money(0),
            self::money(0),
            'invalid',
            'cmd-6',
            null,
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
    }

    public function testConsumptionWithoutSourceRevisionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Consumption source is required');
        new AccountMovement(
            'id-7',
            MovementType::Consumption,
            self::money(1000),
            self::money(1000),
            'desc',
            'cmd-7',
            null,
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
    }

    public function testNewConsumptionWithoutSourceDecisionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Consumption source decision is required');
        new AccountMovement(
            'id-8',
            MovementType::Consumption,
            self::money(1000),
            self::money(1000),
            'desc',
            'cmd-8',
            'rev-8',
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
    }

    public function testHydratedConsumptionWithoutSourceDecisionIsAllowed(): void
    {
        // Historical rows may lack source_decision_id; hydration must not fail.
        $m = new AccountMovement(
            'id-9',
            MovementType::Consumption,
            self::money(1000),
            self::money(1000),
            'desc',
            'cmd-9',
            'rev-9',
            self::now(),
            1,
            'pub-9',
            null,
            null,
            null
        );
        self::assertSame(1, $m->dbId);
        self::assertSame('rev-9', $m->sourceRevisionId);
        self::assertNull($m->sourceDecisionId);
        self::assertNull($m->sheetPublicId);
    }

    public function testSheetIdentityIsNullableForEveryType(): void
    {
        $charge = new AccountMovement(
            'id-a',
            MovementType::Charge,
            self::money(100),
            self::money(100),
            'c',
            'cmd-a',
            null,
            self::now(),
            null,
            null,
            null,
            null,
            null
        );
        self::assertNull($charge->sheetPublicId);

        $legacy = new AccountMovement(
            'id-b',
            MovementType::Consumption,
            self::money(100),
            self::money(100),
            'c',
            'cmd-b',
            'rev',
            self::now(),
            null,
            null,
            null,
            'dec',
            null
        );
        self::assertNull($legacy->sheetPublicId);

        $aggregate = new AccountMovement(
            'id-c',
            MovementType::Consumption,
            self::money(100),
            self::money(100),
            'c',
            'cmd-c',
            'rev',
            self::now(),
            null,
            null,
            null,
            'dec',
            'sheet-1'
        );
        self::assertSame('sheet-1', $aggregate->sheetPublicId);

        $aggregateNull = new AccountMovement(
            'id-d',
            MovementType::Consumption,
            self::money(100),
            self::money(100),
            'c',
            'cmd-d',
            'rev',
            self::now(),
            null,
            null,
            null,
            'dec',
            null
        );
        self::assertNull($aggregateNull->sheetPublicId);
    }
}
