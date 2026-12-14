<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

final class OperationalInventory
{
    /**
     * @return list<OperationalTable>
     */
    public function getDeletionOrder(): array
    {
        return [
            new OperationalTable('pettycash_evidence_links', 'evidence_id', 'pettycash_evidence', 'id'),
            new OperationalTable('pettycash_evidence', 'transaction_id', 'pettycash_transactions', 'id'),
            new OperationalTable('pettycash_workflow_decisions', 'transaction_id', 'pettycash_transactions', 'id'),
            new OperationalTable('pettycash_transaction_revisions', 'transaction_id', 'pettycash_transactions', 'id'),
            new OperationalTable('pettycash_transactions', 'sheet_id', 'pettycash_sheets', 'id'),
            new OperationalTable('pettycash_sheets', 'id', null, null),
            new OperationalTable('pettycash_account_movements', 'account_id', 'pettycash_accounts', 'id'),
            new OperationalTable('pettycash_transaction_audit', 'sheet_id', 'pettycash_sheets', 'id'),
            new OperationalTable(
                'pettycash_command_results',
                'target_public_id',
                'pettycash_sheets',
                'public_id',
                "operation IN ('transaction.create', 'evidence_link_create', 'transaction.update', 'transaction.delete', 'sheet.delete', 'sheet.submit', 'resubmit_correction', 'evidence.deactivate', 'evidence_link_deactivate', 'account.charge') OR operation LIKE 'review.decision.%'"
            ),
            new OperationalTable(
                'pettycash_configuration_audit',
                'entity_id',
                null,
                null,
                "entity_type IN ('sheet','transaction','evidence','workflow_decision','account_movement','command_result') OR (entity_type = 'account' AND event_type IN ('ACCOUNT_FUNDED', 'ACCOUNT_CHARGED'))"
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getCountTableNames(): array
    {
        return [
            'pettycash_sheets' => 'pettycash_sheets',
            'pettycash_transactions' => 'pettycash_transactions',
            'pettycash_transaction_revisions' => 'pettycash_transaction_revisions',
            'pettycash_workflow_decisions' => 'pettycash_workflow_decisions',
            'pettycash_evidence' => 'pettycash_evidence',
            'pettycash_evidence_links' => 'pettycash_evidence_links',
            'pettycash_account_movements' => 'pettycash_account_movements',
            'pettycash_transaction_audit' => 'pettycash_transaction_audit',
        ];
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public function getConditionalCountSpecs(): array
    {
        return [
            'pettycash_command_results' => [
                'table' => 'pettycash_command_results',
                'where' => "operation IN ('transaction.create', 'evidence_link_create', 'transaction.update', 'transaction.delete', 'sheet.delete', 'sheet.submit', 'resubmit_correction', 'evidence.deactivate', 'evidence_link_deactivate', 'account.charge') OR operation LIKE 'review.decision.%'",
            ],
            'pettycash_configuration_audit' => [
                'table' => 'pettycash_configuration_audit',
                'where' => "entity_type IN ('sheet','transaction','evidence','workflow_decision','account_movement','command_result') OR (entity_type = 'account' AND event_type IN ('ACCOUNT_FUNDED', 'ACCOUNT_CHARGED'))",
            ],
        ];
    }
}

final class OperationalTable
{
    public function __construct(
        public readonly string $name,
        public readonly string|null $fkColumn,
        public readonly string|null $referencesTable,
        public readonly string|null $referencesColumn,
        public readonly string|null $whereClause = null,
    ) {
    }
}
