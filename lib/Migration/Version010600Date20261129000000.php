<?php

declare(strict_types=1);

namespace OCA\PettyCash\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `sheet_public_id` to `pettycash_account_movements` for aggregate settlement (T052).
 *
 * ## Why
 *
 * Aggregate sheet-level settlement (Feature 011, D1-D2) records one `CONSUMPTION` movement per
 * settled sheet, tagged with the sheet's public UUID so ledger and history reads can resolve the
 * sheet directly. The column is additive and nullable: historical per-transaction movements and
 * recharge rows keep NULL, and no existing row is touched.
 *
 * ## What changed
 *
 * Adds nullable `sheet_public_id` (CHAR(36)) and a unique index
 * `pettycash_account_movements_sheet_uniq`. The unique index enforces "exactly one aggregate
 * movement per sheet" at the database level: only aggregate movements populate the field, so
 * legacy NULL rows never collide.
 *
 * ## Safety
 *
 * Forward-only and row-preserving: no column is dropped, retyped destructively or rewritten,
 * and no existing row is touched. No backfill is performed. Migration execution against the
 * existing application environment remains owner-gated and is not performed here.
 */
final class Version010600Date20261129000000 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        /** @var ISchemaWrapper $schema */ $schema = $schemaClosure();
        if (!$schema->hasTable('pettycash_account_movements')) {
            return $schema;
        }
        $table = $schema->getTable('pettycash_account_movements');
        if (!$table->hasColumn('sheet_public_id')) {
            $table->addColumn('sheet_public_id', Types::STRING, ['length' => 36, 'notnull' => false]);
        }
        if (!$table->hasIndex('pettycash_account_movements_sheet_uniq')) {
            $table->addUniqueIndex(['sheet_public_id'], 'pettycash_account_movements_sheet_uniq');
        }
        return $schema;
    }
}
