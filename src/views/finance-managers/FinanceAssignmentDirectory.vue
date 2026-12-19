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
import type { FinanceAssignment, FinanceAssignmentWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const editing = ref<FinanceAssignment | null>(null)
const creating = ref(false)
const saving = ref(false)
const saveError = ref<string | null>(null)
const form = ref<FinanceAssignmentWrite>({
	userId: '',
	validFrom: '',
	validTo: '',
	active: true,
	changeReason: '',
})

const items = computed(() => store.financeAssignments)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const filtered = computed(() => items.value.filter((a) => {
	if (search.value && !a.userId.toLowerCase().includes(search.value.toLowerCase())) return false
	if (statusFilter.value === 'active' && !a.active) return false
	if (statusFilter.value === 'inactive' && a.active) return false
	if (statusFilter.value === 'ended' && a.active) return false
	if (statusFilter.value === 'future') {
		const now = new Date().toISOString().slice(0, 10)
		if (!a.validFrom || a.validFrom <= now) return false
	}
	return true
}))

const columns = [
	{ key: 'userId', label: t('pettycash', 'settingsAdmin.column.user') },
	{ key: 'role', label: t('pettycash', 'settingsAdmin.column.role') },
	{ key: 'validity', label: t('pettycash', 'settingsAdmin.column.validity') },
	{ key: 'status', label: t('pettycash', 'settingsAdmin.column.status') },
	{ key: 'actions', label: '' },
]

function cell(row: FinanceAssignment, column: { key: string }): string | number | VNode {
	switch (column.key) {
		case 'userId':
			return h('span', { class: 'pc-user-id' }, row.userId)
		case 'role':
			return h('span', {}, row.role)
		case 'validity':
			return h('span', {}, `${row.validFrom} ${row.validTo ? '— ' + row.validTo : t('pettycash', 'settingsAdmin.openEnded')}`)
		case 'status':
			if (!row.active) return h('span', { class: 'pc-status-inactive' }, t('pettycash', 'settingsAdmin.status.inactive'))
			const now = new Date().toISOString().slice(0, 10)
			if (row.validTo && row.validTo < now) return h('span', { class: 'pc-status-ended' }, t('pettycash', 'settingsAdmin.status.ended'))
			if (row.validFrom && row.validFrom > now) return h('span', { class: 'pc-status-future' }, t('pettycash', 'settingsAdmin.status.future'))
			return h('span', { class: 'pc-status-active' }, t('pettycash', 'settingsAdmin.status.active'))
		case 'actions':
			return h('div', { class: 'pc-actions' }, [
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => toggleActive(row),
				}, { default: () => row.active ? t('pettycash', 'settingsAdmin.action.deactivate') : t('pettycash', 'settingsAdmin.action.reactivate') }),
			])
		default:
			return ''
	}
}

async function load(): Promise<void> {
	await store.loadFinanceAssignments()
}

async function createAssignment(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		await store.assignFinance(form.value)
		creating.value = false
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

async function saveAssignment(): Promise<void> {
	if (!editing.value) return
	saving.value = true
	saveError.value = null
	try {
		await store.assignFinance(form.value)
		editing.value = null
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

function toggleActive(assignment: FinanceAssignment): void {
	form.value = {
		userId: assignment.userId,
		validFrom: assignment.validFrom,
		validTo: assignment.validTo ?? '',
		active: !assignment.active,
		changeReason: '',
	}
	editing.value = assignment
	saveAssignment()
}

function resetForm(): void {
	form.value = {
		userId: '',
		validFrom: '',
		validTo: '',
		active: true,
		changeReason: '',
	}
	editing.value = null
	creating.value = false
	saveError.value = null
}

onMounted(() => void load())
</script>

<template>
	<section class="pc-finance-managers" :dir="direction" data-test="finance-assignment-directory">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.financeManagers') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="finance-assignment-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
			<NcSelect
				v-model="statusFilter"
				class="pc-status-filter"
				data-testid="finance-assignment-status-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.status.all') }}</option>
				<option value="active">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
				<option value="inactive">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
				<option value="ended">{{ t('pettycash', 'settingsAdmin.status.ended') }}</option>
				<option value="future">{{ t('pettycash', 'settingsAdmin.status.future') }}</option>
			</NcSelect>
			<NcButton data-testid="finance-assignment-create" @click="creating = true; resetForm()">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="finance-assignment-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="finance-assignment-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ error }}</NcNoteCard>
			<NcButton data-testid="finance-assignment-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="filtered.length === 0" class="pc-state" data-testid="finance-assignment-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.financeManagers')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<ResponsiveTable
				:columns="columns"
				:rows="filtered"
				:cell="cell"
				:row-key="(row) => row.id"
				:caption="t('pettycash', 'settingsAdmin.financeManagers')"
				test-id="finance-assignment-table"
				:loading="loading"
			/>
		</div>

		<div v-if="creating || editing" class="pc-form-panel" data-testid="finance-assignment-form">
			<h3 class="pc-form-title">
				{{ creating ? t('pettycash', 'settingsAdmin.form.createTitle') : t('pettycash', 'settingsAdmin.form.editTitle') }}
			</h3>
			<div class="pc-form-grid">
				<NcInputField
					v-model="form.userId"
					class="pc-form-field"
					data-testid="finance-assignment-userId"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.userId')"
					:disabled="editing !== null"
				/>
				<NcInputField
					type="date"
					v-model="form.validFrom"
					class="pc-form-field"
					data-testid="finance-assignment-validFrom"
				/>
				<NcInputField
					type="date"
					:model-value="form.validTo ?? ''"
					@update:model-value="form.validTo = ($event as string) || undefined"
					class="pc-form-field"
					data-testid="finance-assignment-validTo"
				/>
				<NcSelect
					v-model="form.active"
					class="pc-form-field"
					data-testid="finance-assignment-active"
				>
					<option :value="true">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
					<option :value="false">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
				</NcSelect>
				<NcInputField
					v-model="form.changeReason"
					class="pc-form-field"
					data-testid="finance-assignment-changeReason"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.changeReason')"
				/>
			</div>
			<div class="pc-form-actions">
				<NcButton
					v-if="creating"
					data-testid="finance-assignment-cancel"
					@click="creating = false; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					v-else
					data-testid="finance-assignment-cancel-edit"
					@click="editing = null; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					type="submit"
					data-testid="finance-assignment-save"
					:disabled="saving"
					@click="creating ? createAssignment() : saveAssignment()"
				>
					{{ saving ? t('pettycash', 'settingsAdmin.saving') : (creating ? t('pettycash', 'settingsAdmin.action.create') : t('pettycash', 'settingsAdmin.action.save')) }}
				</NcButton>
			</div>
			<div v-if="saveError" class="pc-form-error" data-testid="finance-assignment-save-error" role="alert">
				{{ saveError }}
			</div>
		</div>
	</section>
</template>

<style scoped>
.pc-finance-managers {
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
	gap: 12px;
	align-items: center;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 12px 16px;
	background-color: var(--color-main-background);
}

.pc-search {
	flex: 1 1 260px;
	max-width: 320px;
}

.pc-status-filter {
	flex: 0 0 auto;
	min-width: 160px;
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

.pc-user-id {
	font-family: monospace;
}

.pc-status-active {
	color: #24734b;
}

.pc-status-inactive {
	color: #69737b;
}

.pc-status-ended {
	color: #8a5a10;
}

.pc-status-future {
	color: #1f5c9d;
}

.pc-form-panel {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 16px;
	background-color: var(--color-main-background);
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.pc-form-title {
	font-size: var(--font-size-emphasis);
	font-weight: 600;
	margin: 0 0 8px;
}

.pc-form-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
	gap: 12px;
}

.pc-form-field {
	min-width: 0;
}

.pc-form-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 8px;
}

.pc-form-error {
	color: var(--color-error-text, var(--color-error));
	font-size: var(--font-size-floor);
	background-color: var(--nc-color-error-container, #fdecea);
	padding: 8px 12px;
	border-radius: var(--border-radius-medium, 4px);
}

.pc-actions {
	display: flex;
	gap: 6px;
}

.pc-action-btn {
	font-size: var(--font-size-floor);
	padding: 4px 10px;
}

@media (width <= 390px) {
	.pc-toolbar {
		flex-direction: column;
		align-items: stretch;
	}

	.pc-search,
	.pc-status-filter {
		width: 100%;
		max-width: none;
	}
}
</style>