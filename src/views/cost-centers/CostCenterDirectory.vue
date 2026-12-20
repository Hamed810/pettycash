<script setup lang="ts">
import { computed, h, onMounted, ref, type VNode } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import { useConfigurationStore } from '@/stores/configuration'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import UserPicker from '@/components/shared/UserPicker.vue'
import ResponsiveTable from '@/components/shared/ResponsiveTable.vue'
import type { CostCenter, CostCenterWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const dialogOpen = ref(false)
const creating = ref(false)
const editing = ref<CostCenter | null>(null)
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

const dialogTitle = computed(() =>
	creating.value ? t('pettycash', 'settingsAdmin.dialog.createTitle') : t('pettycash', 'settingsAdmin.dialog.editTitle')
)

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
					onClick: () => openEditDialog(row),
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

function openCreateDialog(): void {
	creating.value = true
	editing.value = null
	resetForm()
	dialogOpen.value = true
}

function openEditDialog(costCenter: CostCenter): void {
	creating.value = false
	editing.value = costCenter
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
	dialogOpen.value = true
}

async function saveDialog(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		if (creating.value) {
			await store.saveCostCenter(null, form.value, 0)
		} else if (editing.value) {
			await store.saveCostCenter(editing.value.id, form.value, editing.value.version ?? 0)
		}
		dialogOpen.value = false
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
	saving.value = true
	saveError.value = null
	store.saveCostCenter(costCenter.id, form.value, costCenter.version ?? 0)
		.then(() => void load())
		.catch((e: unknown) => {
			saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
		})
		.finally(() => { saving.value = false })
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
			<NcButton data-testid="cost-center-create" @click="openCreateDialog">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="cost-center-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="cost-center-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ t('pettycash', error) }}</NcNoteCard>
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

		<NcDialog
			v-model:open="dialogOpen"
			:name="dialogTitle"
			size="normal"
			@closing="dialogOpen = false; resetForm()"
		>
			<template #default>
				<div class="pc-dialog-form">
				<NcInputField
					v-model="form.code"
					class="pc-dialog-field"
					data-testid="cost-center-dialog-code"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.code')"
					required
				/>
					<NcInputField
						v-model="form.name"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-name"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.name')"
						required
					/>
					<NcInputField
						:model-value="form.description ?? ''"
						@update:model-value="form.description = ($event as string) || undefined"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-description"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.description')"
					/>
					<NcInputField
						type="date"
						:model-value="form.validFrom"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-validFrom"
						required
					/>
					<NcInputField
						type="date"
						:model-value="form.validTo ?? ''"
						@update:model-value="form.validTo = ($event as string) || undefined"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-validTo"
					/>
					<UserPicker
						v-model="form.managerUserId"
						data-testid="cost-center-dialog-manager"
						:label="t('pettycash', 'settingsAdmin.field.manager')"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.manager')"
					/>
					<UserPicker
						v-model="form.seniorManagerUserId"
						data-testid="cost-center-dialog-seniorManager"
						:label="t('pettycash', 'settingsAdmin.field.seniorManager')"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.seniorManager')"
					/>
					<NcInputField
						v-model="form.changeReason"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-changeReason"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.changeReason')"
						required
					/>
					<NcSelect
						v-model="form.active"
						class="pc-dialog-field"
						data-testid="cost-center-dialog-active"
					>
						<option :value="true">{{ t('pettycash', 'settingsAdmin.field.active') }}</option>
						<option :value="false">{{ t('pettycash', 'settingsAdmin.field.inactive') }}</option>
					</NcSelect>
					<div class="pc-dialog-actions">
						<NcButton
							data-testid="cost-center-dialog-cancel"
							@click="dialogOpen = false; resetForm()"
						>
							{{ t('pettycash', 'common.cancel') }}
						</NcButton>
						<NcButton
							data-testid="cost-center-dialog-save"
							:disabled="saving"
							@click="saveDialog"
						>
							{{ saving ? t('pettycash', 'settingsAdmin.saving') : (creating ? t('pettycash', 'settingsAdmin.action.create') : t('pettycash', 'settingsAdmin.action.save')) }}
						</NcButton>
					</div>
				</div>
			</template>
		</NcDialog>
		<div v-if="saveError" class="pc-dialog-error" role="alert" aria-live="assertive">
			{{ t('pettycash', saveError) }}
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

.pc-dialog-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.pc-dialog-field {
	min-width: 0;
}

.pc-dialog-error {
	margin-top: 12px;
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
