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
import type { ExpenseType, ExpenseTypeWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const editing = ref<ExpenseType | null>(null)
const creating = ref(false)
const saving = ref(false)
const saveError = ref<string | null>(null)
const form = ref<ExpenseTypeWrite>({
	title: '',
	description: '',
	evidenceRequired: false,
	active: true,
	changeReason: '',
})

const items = computed(() => store.expenseTypes)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const filtered = computed(() => items.value.filter((e) => {
	if (search.value && !e.title.toLowerCase().includes(search.value.toLowerCase()) && !e.id.toLowerCase().includes(search.value.toLowerCase())) return false
	if (statusFilter.value === 'active' && !e.active) return false
	if (statusFilter.value === 'inactive' && e.active) return false
	return true
}))

const columns = [
	{ key: 'title', label: t('pettycash', 'settingsAdmin.column.title') },
	{ key: 'evidence', label: t('pettycash', 'settingsAdmin.column.evidence') },
	{ key: 'status', label: t('pettycash', 'settingsAdmin.column.status') },
	{ key: 'actions', label: '' },
]

function cell(row: ExpenseType, column: { key: string }): string | number | VNode {
	switch (column.key) {
		case 'title':
			return h('span', { class: 'pc-expense-type-title' }, row.title)
		case 'evidence':
			return h('span', { class: 'pc-evidence' }, row.evidenceRequired ? t('pettycash', 'settingsAdmin.evidence.required') : t('pettycash', 'settingsAdmin.evidence.notRequired'))
		case 'status':
			return h('span', { class: 'pc-status' }, row.active ? t('pettycash', 'settingsAdmin.status.active') : t('pettycash', 'settingsAdmin.status.inactive'))
		case 'actions':
			return h('div', { class: 'pc-actions' }, [
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => toggleActive(row),
				}, { default: () => row.active ? t('pettycash', 'settingsAdmin.action.deactivate') : t('pettycash', 'settingsAdmin.action.activate') }),
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => editExpenseType(row),
				}, { default: () => t('pettycash', 'settingsAdmin.action.edit') }),
			])
		default:
			return String(row[column.key as keyof ExpenseType] ?? '')
	}
}

async function load(): Promise<void> {
	await store.loadExpenseTypes()
}

async function createExpenseType(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		await store.saveExpenseType(null, form.value, 0)
		creating.value = false
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

async function editExpenseType(expenseType: ExpenseType): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		form.value = {
			title: expenseType.title,
			description: expenseType.description ?? '',
			evidenceRequired: expenseType.evidenceRequired,
			active: expenseType.active,
			changeReason: '',
		}
		editing.value = expenseType
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.loadFailed')
	} finally {
		saving.value = false
	}
}

async function saveExpenseType(): Promise<void> {
	if (!editing.value) return
	saving.value = true
	saveError.value = null
	try {
		await store.saveExpenseType(editing.value.title, form.value, editing.value.version ?? 0)
		editing.value = null
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

function toggleActive(expenseType: ExpenseType): void {
	form.value = {
		title: expenseType.title,
		description: expenseType.description ?? '',
		evidenceRequired: expenseType.evidenceRequired,
		active: !expenseType.active,
		changeReason: '',
	}
	editing.value = expenseType
	saveExpenseType()
}

function resetForm(): void {
	form.value = {
		title: '',
		description: '',
		evidenceRequired: false,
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
	<section class="pc-expense-types" :dir="direction" data-test="expense-type-directory">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.expenseTypes') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="expense-type-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
			<NcSelect
				v-model="statusFilter"
				class="pc-status-filter"
				data-testid="expense-type-status-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.status.all') }}</option>
				<option value="active">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
				<option value="inactive">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
			</NcSelect>
			<NcButton data-testid="expense-type-create" @click="creating = true; resetForm()">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="expense-type-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="expense-type-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ error }}</NcNoteCard>
			<NcButton data-testid="expense-type-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="filtered.length === 0" class="pc-state" data-testid="expense-type-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.expenseTypes')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<ResponsiveTable
				:columns="columns"
				:rows="filtered"
				:cell="cell"
				:row-key="(row) => row.title"
				:caption="t('pettycash', 'settingsAdmin.expenseTypes')"
				test-id="expense-type-table"
				:loading="loading"
			/>
		</div>

		<div v-if="creating || editing" class="pc-form-panel" data-testid="expense-type-form">
			<h3 class="pc-form-title">
				{{ creating ? t('pettycash', 'settingsAdmin.form.createTitle') : t('pettycash', 'settingsAdmin.form.editTitle') }}
			</h3>
			<div class="pc-form-grid">
				<NcInputField
					v-model="form.title"
					class="pc-form-field"
					data-testid="expense-type-title"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.title')"
					:disabled="editing !== null"
				/>
				<NcInputField
					:model-value="form.description ?? ''"
					@update:model-value="form.description = ($event as string) || undefined"
					class="pc-form-field"
					data-testid="expense-type-description"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.description')"
				/>
				<NcSelect
					v-model="form.evidenceRequired"
					class="pc-form-field"
					data-testid="expense-type-evidence"
				>
					<option :value="false">{{ t('pettycash', 'settingsAdmin.evidence.notRequired') }}</option>
					<option :value="true">{{ t('pettycash', 'settingsAdmin.evidence.required') }}</option>
				</NcSelect>
				<NcSelect
					v-model="form.active"
					class="pc-form-field"
					data-testid="expense-type-active"
				>
					<option :value="true">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
					<option :value="false">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
				</NcSelect>
				<NcInputField
					v-model="form.changeReason"
					class="pc-form-field"
					data-testid="expense-type-changeReason"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.changeReason')"
				/>
			</div>
			<div class="pc-form-actions">
				<NcButton
					v-if="creating"
					data-testid="expense-type-cancel"
					@click="creating = false; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					v-else
					data-testid="expense-type-cancel-edit"
					@click="editing = null; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					type="submit"
					data-testid="expense-type-save"
					:disabled="saving"
					@click="creating ? createExpenseType() : saveExpenseType()"
				>
					{{ saving ? t('pettycash', 'settingsAdmin.saving') : (creating ? t('pettycash', 'settingsAdmin.action.create') : t('pettycash', 'settingsAdmin.action.save')) }}
				</NcButton>
			</div>
			<div v-if="saveError" class="pc-form-error" data-testid="expense-type-save-error" role="alert">
				{{ saveError }}
			</div>
		</div>
	</section>
</template>

<style scoped>
.pc-expense-types {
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