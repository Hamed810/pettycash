<script setup lang="ts">
import { computed, h, onMounted, ref, type VNode } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import { useConfigurationStore } from '@/stores/configuration'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import ResponsiveTable from '@/components/shared/ResponsiveTable.vue'
import type { ConfigurationAuditEntry } from '@/types/api'

const store = useConfigurationStore()

const dateFrom = ref('')
const dateTo = ref('')
const entityType = ref('all')
const actor = ref('')
const operation = ref('')
const search = ref('')

const items = computed(() => store.configurationAudit)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const entityTypes = computed(() => [
	{ value: 'all', label: t('pettycash', 'settingsAdmin.entity.all') },
	{ value: 'cost_center', label: t('pettycash', 'settingsAdmin.entity.costCenter') },
	{ value: 'role_assignment', label: t('pettycash', 'settingsAdmin.entity.roleAssignment') },
	{ value: 'finance_assignment', label: t('pettycash', 'settingsAdmin.entity.financeAssignment') },
	{ value: 'expense_type', label: t('pettycash', 'settingsAdmin.entity.expenseType') },
	{ value: 'currency', label: t('pettycash', 'settingsAdmin.entity.currency') },
	{ value: 'account', label: t('pettycash', 'settingsAdmin.entity.account') },
])

const operations = computed(() => [
	{ value: 'all', label: t('pettycash', 'settingsAdmin.operation.all') },
	{ value: 'create', label: t('pettycash', 'settingsAdmin.operation.create') },
	{ value: 'update', label: t('pettycash', 'settingsAdmin.operation.update') },
	{ value: 'deactivate', label: t('pettycash', 'settingsAdmin.operation.deactivate') },
	{ value: 'activate', label: t('pettycash', 'settingsAdmin.operation.activate') },
	{ value: 'transfer', label: t('pettycash', 'settingsAdmin.operation.transfer') },
])

const filtered = computed(() => items.value.filter((entry) => {
	if (search.value && !entry.actorIdentity.toLowerCase().includes(search.value.toLowerCase()) && !entry.entityIdentity.toLowerCase().includes(search.value.toLowerCase())) return false
	if (dateFrom.value && entry.occurredAt < dateFrom.value) return false
	if (dateTo.value && entry.occurredAt > dateTo.value) return false
	if (entityType.value !== 'all' && entry.entityType !== entityType.value) return false
	if (actor.value && !entry.actorIdentity.toLowerCase().includes(actor.value.toLowerCase())) return false
	if (operation.value !== 'all' && entry.operation !== operation.value) return false
	return true
}))

const columns = [
	{ key: 'occurredAt', label: t('pettycash', 'settingsAdmin.column.timestamp') },
	{ key: 'actor', label: t('pettycash', 'settingsAdmin.column.actor') },
	{ key: 'entityType', label: t('pettycash', 'settingsAdmin.column.entityType') },
	{ key: 'entityIdentity', label: t('pettycash', 'settingsAdmin.column.entityIdentity') },
	{ key: 'operation', label: t('pettycash', 'settingsAdmin.column.operation') },
	{ key: 'explanation', label: t('pettycash', 'settingsAdmin.column.explanation') },
]

function cell(row: ConfigurationAuditEntry, column: { key: string }): string | number | VNode {
	switch (column.key) {
		case 'occurredAt':
			return h('span', { class: 'pc-timestamp' }, row.occurredAt)
		case 'actor':
			return h('span', { class: 'pc-actor' }, row.actorIdentity ?? t('pettycash', 'settingsAdmin.unavailable'))
		case 'entityType':
			return h('span', {}, row.entityType)
		case 'entityIdentity':
			return h('span', { class: 'pc-entity-id' }, row.entityIdentity ?? t('pettycash', 'settingsAdmin.unavailable'))
		case 'operation':
			return h('span', {}, row.operation)
		case 'explanation':
			return h('span', { class: 'pc-explanation' }, row.explanation ?? t('pettycash', 'settingsAdmin.unavailable'))
		default:
			return ''
	}
}

async function load(): Promise<void> {
	await store.loadConfigurationAudit()
}

onMounted(() => void load())
</script>

<template>
	<section class="pc-configuration-audit" :dir="direction" data-test="configuration-audit-workspace">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.audit') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="dateFrom"
				type="date"
				class="pc-date-filter"
				data-testid="audit-dateFrom"
				:placeholder="t('pettycash', 'settingsAdmin.placeholder.dateFrom')"
			/>
			<NcInputField
				type="date"
				v-model="dateTo"
				class="pc-date-filter"
				data-testid="audit-dateTo"
				:placeholder="t('pettycash', 'settingsAdmin.placeholder.dateTo')"
			/>
			<NcSelect
				v-model="entityType"
				class="pc-entity-filter"
				data-testid="audit-entityFilter"
			>
				<option v-for="et in entityTypes" :key="et.value" :value="et.value">{{ et.label }}</option>
			</NcSelect>
			<NcInputField
				v-model="actor"
				class="pc-actor-filter"
				data-testid="audit-actorFilter"
				:placeholder="t('pettycash', 'settingsAdmin.placeholder.actor')"
			/>
			<NcSelect
				v-model="operation"
				class="pc-operation-filter"
				data-testid="audit-operationFilter"
			>
				<option v-for="op in operations" :key="op.value" :value="op.value">{{ op.label }}</option>
			</NcSelect>
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="audit-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
		</div>

		<div v-if="loading" class="pc-state" data-testid="audit-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="audit-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ t('pettycash', error) }}</NcNoteCard>
			<NcButton data-testid="audit-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="filtered.length === 0" class="pc-state" data-testid="audit-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.audit')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<ResponsiveTable
				:columns="columns"
				:rows="filtered"
				:cell="cell"
				:row-key="(row) => row.id"
				:caption="t('pettycash', 'settingsAdmin.audit')"
				test-id="audit-table"
				:loading="loading"
			/>
		</div>
	</section>
</template>

<style scoped>
.pc-configuration-audit {
	display: flex;
	flex-direction: column;
	gap: 16px;
	font-size: var(--font-size-floor);
}

.pc-section-title {
	font-size: var(--font-size-section);
	font-weight: 600;
	margin: 0;
}

.pc-toolbar {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 12px 16px;
	background-color: var(--color-main-background);
}

.pc-date-filter,
.pc-entity-filter,
.pc-actor-filter,
.pc-operation-filter {
	flex: 0 0 auto;
	min-width: 140px;
}

.pc-search {
	flex: 1 1 260px;
	max-width: 320px;
}

.pc-state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 48px 0;
	text-align: center;
}

.pc-state--error {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--nc-color-error-container, #fdecea);
	color: var(--nc-color-on-error-container, #b3261e);
}

.pc-content {
	min-inline-size: 0;
}

.pc-timestamp {
	font-family: monospace;
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
}

.pc-actor {
	font-family: monospace;
}

.pc-entity-id {
	font-family: monospace;
}

.pc-explanation {
	font-size: var(--font-size-floor);
	color: var(--color-main-text);
}

@media (width <= 390px) {
	.pc-toolbar {
		flex-direction: column;
		align-items: stretch;
	}

	.pc-date-filter,
	.pc-entity-filter,
	.pc-actor-filter,
	.pc-operation-filter,
	.pc-search {
		width: 100%;
		max-width: none;
	}
}
</style>