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
import type { CostCenter, CostCenterWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const editing = ref<CostCenter | null>(null)
const creating = ref(false)
const saving = ref(false)
const saveError = ref<string | null>(null)
const form = ref<CostCenterWrite>({
	code: '',
	name: '',
	description: '',
	validFrom: '',
	validTo: '',
	active: true,
	managerUserId: '',
	seniorManagerUserId: '',
	changeReason: '',
})

const items = computed(() => store.costCenters)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const filtered = computed(() => {
	const now = new Date().toISOString().slice(0, 10)
	return items.value.filter((c) => {
		if (search.value && !c.code.toLowerCase().includes(search.value.toLowerCase()) && !c.name.toLowerCase().includes(search.value.toLowerCase())) return false
		if (statusFilter.value === 'active' && !c.active) return false
		if (statusFilter.value === 'inactive' && c.active) return false
		if (statusFilter.value === 'expired' && (c.active || !c.validTo || c.validTo >= now)) return false
		if (statusFilter.value === 'future' && (!c.validFrom || c.validFrom <= now)) return false
		return true
	})
})

const columns = [
	{ key: 'code', label: t('pettycash', 'settingsAdmin.column.code') },
	{ key: 'name', label: t('pettycash', 'settingsAdmin.column.name') },
	{ key: 'status', label: t('pettycash', 'settingsAdmin.column.status') },
	{ key: 'managers', label: t('pettycash', 'settingsAdmin.column.managers') },
	{ key: 'validity', label: t('pettycash', 'settingsAdmin.column.validity') },
	{ key: 'actions', label: '' },
]

function cell(row: CostCenter, column: { key: string }): string | number | VNode {
	switch (column.key) {
		case 'code':
			return h('span', { class: 'pc-cost-center-code' }, row.code)
		case 'name':
			return h('span', {}, row.name)
		case 'status':
			return h('span', { class: 'pc-status' }, statusBadge(row))
		case 'managers':
			return h('span', { class: 'pc-managers' }, t('pettycash', 'settingsAdmin.managers.assigned'))
		case 'validity':
			return h('span', {}, `${row.validFrom} ${row.validTo ? '— ' + row.validTo : t('pettycash', 'settingsAdmin.openEnded')}`)
		case 'actions':
			return h('div', { class: 'pc-actions' }, [
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => toggleActive(row),
				}, { default: () => row.active ? t('pettycash', 'settingsAdmin.action.deactivate') : t('pettycash', 'settingsAdmin.action.activate') }),
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => editCostCenter(row),
				}, { default: () => t('pettycash', 'settingsAdmin.action.edit') }),
			])
		default:
			return String(row[column.key as keyof CostCenter] ?? '')
	}
}

function statusBadge(costCenter: CostCenter): string {
	if (!costCenter.active) return t('pettycash', 'settingsAdmin.status.inactive')
	const now = new Date().toISOString().slice(0, 10)
	if (costCenter.validTo && costCenter.validTo < now) return t('pettycash', 'settingsAdmin.status.expired')
	if (costCenter.validFrom && costCenter.validFrom > now) return t('pettycash', 'settingsAdmin.status.future')
	return t('pettycash', 'settingsAdmin.status.active')
}

async function load(): Promise<void> {
	await store.loadCostCenters()
}

async function createCostCenter(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		await store.saveCostCenter(null, form.value, 0)
		creating.value = false
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

async function editCostCenter(costCenter: CostCenter): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		form.value = {
			code: costCenter.code,
			name: costCenter.name,
			description: costCenter.description ?? '',
			validFrom: costCenter.validFrom,
			validTo: costCenter.validTo ?? '',
			active: costCenter.active,
			managerUserId: costCenter.managerUserId ?? '',
			seniorManagerUserId: costCenter.seniorManagerUserId ?? '',
			changeReason: '',
		}
		editing.value = costCenter
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.loadFailed')
	} finally {
		saving.value = false
	}
}

async function saveCostCenter(): Promise<void> {
	if (!editing.value) return
	saving.value = true
	saveError.value = null
	try {
		await store.saveCostCenter(editing.value.id, form.value, editing.value.version ?? 0)
		editing.value = null
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

function toggleActive(costCenter: CostCenter): void {
	form.value = {
		code: costCenter.code,
		name: costCenter.name,
		description: costCenter.description ?? '',
		validFrom: costCenter.validFrom,
		validTo: costCenter.validTo ?? '',
		active: !costCenter.active,
		managerUserId: costCenter.managerUserId ?? '',
		seniorManagerUserId: costCenter.seniorManagerUserId ?? '',
		changeReason: '',
	}
	editing.value = costCenter
	saveCostCenter()
}

function resetForm(): void {
	form.value = {
		code: '',
		name: '',
		description: '',
		validFrom: '',
		validTo: '',
		active: true,
		managerUserId: '',
		seniorManagerUserId: '',
		changeReason: '',
	}
	editing.value = null
	creating.value = false
	saveError.value = null
}

onMounted(() => void load())
</script>

<template>
	<section class="pc-cost-centers" :dir="direction" data-test="cost-center-directory">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.costCenters') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="cost-center-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
			<NcSelect
				v-model="statusFilter"
				class="pc-status-filter"
				data-testid="cost-center-status-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.status.all') }}</option>
				<option value="active">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
				<option value="inactive">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
				<option value="expired">{{ t('pettycash', 'settingsAdmin.status.expired') }}</option>
				<option value="future">{{ t('pettycash', 'settingsAdmin.status.future') }}</option>
			</NcSelect>
			<NcButton data-testid="cost-center-create" @click="creating = true; resetForm()">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="cost-center-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="cost-center-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ error }}</NcNoteCard>
			<NcButton data-testid="cost-center-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="filtered.length === 0" class="pc-state" data-testid="cost-center-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.costCenters')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<ResponsiveTable
				:columns="columns"
				:rows="filtered"
				:cell="cell"
				:row-key="(row) => row.id"
				:caption="t('pettycash', 'settingsAdmin.costCenters')"
				test-id="cost-center-table"
				:loading="loading"
			/>
		</div>

		<div v-if="creating || editing" class="pc-form-panel" data-testid="cost-center-form">
			<h3 class="pc-form-title">
				{{ creating ? t('pettycash', 'settingsAdmin.form.createTitle') : t('pettycash', 'settingsAdmin.form.editTitle') }}
			</h3>
			<div class="pc-form-grid">
				<NcInputField
					v-model="form.code"
					class="pc-form-field"
					data-testid="cost-center-code"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.code')"
					:disabled="editing !== null"
				/>
				<NcInputField
					v-model="form.name"
					class="pc-form-field"
					data-testid="cost-center-name"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.name')"
				/>
				<NcInputField
					:model-value="form.description ?? ''"
					@update:model-value="form.description = ($event as string) || undefined"
					class="pc-form-field"
					data-testid="cost-center-description"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.description')"
				/>
				<NcInputField
					type="date"
					:model-value="form.validFrom"
					class="pc-form-field"
					data-testid="cost-center-validFrom"
				/>
				<NcInputField
					type="date"
					:model-value="form.validTo ?? ''"
					@update:model-value="form.validTo = ($event as string) || undefined"
					class="pc-form-field"
					data-testid="cost-center-validTo"
				/>
				<NcInputField
					v-model="form.managerUserId"
					class="pc-form-field"
					data-testid="cost-center-manager"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.manager')"
				/>
				<NcInputField
					v-model="form.seniorManagerUserId"
					class="pc-form-field"
					data-testid="cost-center-seniorManager"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.seniorManager')"
				/>
				<NcInputField
					v-model="form.changeReason"
					class="pc-form-field"
					data-testid="cost-center-changeReason"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.changeReason')"
				/>
			</div>
			<div class="pc-form-actions">
				<NcButton
					v-if="creating"
					data-testid="cost-center-cancel"
					@click="creating = false; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					v-else
					data-testid="cost-center-cancel-edit"
					@click="editing = null; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					type="submit"
					data-testid="cost-center-save"
					:disabled="saving"
					@click="creating ? createCostCenter() : saveCostCenter()"
				>
					{{ saving ? t('pettycash', 'settingsAdmin.saving') : (creating ? t('pettycash', 'settingsAdmin.action.create') : t('pettycash', 'settingsAdmin.action.save')) }}
				</NcButton>
			</div>
			<div v-if="saveError" class="pc-form-error" data-testid="cost-center-save-error" role="alert">
				{{ saveError }}
			</div>
		</div>
	</section>
</template>

<style scoped>
.pc-cost-centers {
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