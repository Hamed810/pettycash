<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\Account;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\PettyCash\Domain\Shared\Enum\MovementType;

/**
 * The optional movement filters applied server-side before pagination.
 *
 * Every member is optional so existing callers that supply none keep the current
 * unfiltered URL; only explicitly supplied values are serialized. `from` and `to`
 * are inclusive by whole calendar day (the `to` instant is the end of that day).
 */
final readonly class MovementFilters
{
    /**
     * @param ?DateTimeImmutable $from inclusive start of day, or null
     * @param ?DateTimeImmutable $to inclusive end of day, or null
     * @param ?MovementType $type or null for both
     * @param ?string $search trimmed non-empty literal, or null
     */
    public function __construct(
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
        public ?MovementType $type = null,
        public ?string $search = null
    ) {
        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException('from must not be after to');
        }
    }
}
