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
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import ResponsiveTable from '@/components/shared/ResponsiveTable.vue'
import type { Currency, CurrencyWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const dialogOpen = ref(false)
const creating = ref(false)
const editing = ref<Currency | null>(null)
const saving = ref(false)
const saveError = ref<string | null>(null)
const form = ref<CurrencyWrite>({
	code: '',
	name: '',
	minorUnit: 2,
	active: true,
	changeReason: '',
})

const items = computed(() => store.currencies)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const dialogTitle = computed(() =>
	creating.value ? t('pettycash', 'settingsAdmin.dialog.createTitle') : t('pettycash', 'settingsAdmin.dialog.editTitle')
)

const filtered = computed(() => items.value.filter((c) => {
	if (search.value && !c.code.toLowerCase().includes(search.value.toLowerCase()) && !c.name.toLowerCase().includes(search.value.toLowerCase())) return false
	if (statusFilter.value === 'active' && !c.active) return false
	if (statusFilter.value === 'inactive' && c.active) return false
	return true
}))

const isDefaultRial = (c: Currency) => c.code === 'IRR'

const columns = [
	{ key: 'code', label: t('pettycash', 'settingsAdmin.column.code') },
	{ key: 'name', label: t('pettycash', 'settingsAdmin.column.name') },
	{ key: 'minorUnit', label: t('pettycash', 'settingsAdmin.column.precision') },
	{ key: 'status', label: t('pettycash', 'settingsAdmin.column.status') },
	{ key: 'actions', label: '' },
]

function cell(row: Currency, column: { key: string }): string | number | VNode {
	switch (column.key) {
		case 'code':
			return h('span', { class: 'pc-currency-code' }, row.code)
		case 'name':
			return h('span', {}, row.name)
		case 'minorUnit':
			return h('span', { class: 'pc-numeric' }, String(row.minorUnit))
		case 'status':
			return h('span', { class: 'pc-status' }, row.active ? t('pettycash', 'settingsAdmin.status.active') : t('pettycash', 'settingsAdmin.status.inactive'))
		case 'actions':
			return h('div', { class: 'pc-actions' }, [
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => toggleActive(row),
					disabled: isDefaultRial(row),
					title: isDefaultRial(row) ? t('pettycash', 'settingsAdmin.protected.defaultIRR') : undefined,
				}, { default: () => row.active ? t('pettycash', 'settingsAdmin.action.deactivate') : t('pettycash', 'settingsAdmin.action.activate') }),
				h(NcButton, {
					class: 'pc-action-btn',
					onClick: () => openEditDialog(row),
					disabled: isDefaultRial(row),
					title: isDefaultRial(row) ? t('pettycash', 'settingsAdmin.protected.defaultIRR') : undefined,
				}, { default: () => t('pettycash', 'settingsAdmin.action.edit') }),
			])
		default:
			return ''
	}
}

async function load(): Promise<void> {
	await store.loadCurrencies()
}

function openCreateDialog(): void {
	creating.value = true
	editing.value = null
	resetForm()
	dialogOpen.value = true
}

function openEditDialog(currency: Currency): void {
	creating.value = false
	editing.value = currency
	form.value = {
		code: currency.code,
		name: currency.name,
		minorUnit: currency.minorUnit,
		active: currency.active,
		changeReason: '',
	}
	dialogOpen.value = true
}

async function saveDialog(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		if (creating.value) {
			await store.saveCurrency(form.value, undefined)
		} else if (editing.value) {
			await store.saveCurrency(form.value, editing.value.version ?? 0)
		}
		dialogOpen.value = false
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

function toggleActive(currency: Currency): void {
	// Activating or deactivating a currency is a configuration change, so it must
	// carry a change explanation just like the edit dialog. Open the edit dialog
	// with the desired active state pre-filled; the mandatory changeReason field
	// must be completed before the change is persisted.
	creating.value = false
	editing.value = currency
	form.value = {
		code: currency.code,
		name: currency.name,
		minorUnit: currency.minorUnit,
		active: !currency.active,
		changeReason: '',
	}
	dialogOpen.value = true
}

function resetForm(): void {
	form.value = {
		code: '',
		name: '',
		minorUnit: 2,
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
	<section class="pc-currencies" :dir="direction" data-test="currency-directory">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.currencies') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="currency-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
			<NcSelect
				v-model="statusFilter"
				class="pc-status-filter"
				data-testid="currency-status-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.status.all') }}</option>
				<option value="active">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
				<option value="inactive">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
			</NcSelect>
			<NcButton data-testid="currency-create" @click="openCreateDialog">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="currency-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="currency-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ t('pettycash', error) }}</NcNoteCard>
			<NcButton data-testid="currency-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="filtered.length === 0" class="pc-state" data-testid="currency-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.currencies')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<ResponsiveTable
				:columns="columns"
				:rows="filtered"
				:cell="cell"
				:row-key="(row) => row.code"
				:caption="t('pettycash', 'settingsAdmin.currencies')"
				test-id="currency-table"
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
					data-testid="currency-dialog-code"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.code')"
					required
				/>
					<NcInputField
						v-model="form.name"
						class="pc-dialog-field"
						data-testid="currency-dialog-name"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.name')"
						required
					/>
					<NcInputField
						type="number"
						v-model.number="form.minorUnit"
						class="pc-dialog-field pc-numeric"
						data-testid="currency-dialog-minorUnit"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.minorUnit')"
						min="0"
						max="4"
					/>
					<NcSelect
						v-model="form.active"
						class="pc-dialog-field"
						data-testid="currency-dialog-active"
						:disabled="editing !== null && form.code === 'IRR'"
					>
						<option :value="true">{{ t('pettycash', 'settingsAdmin.field.active') }}</option>
						<option :value="false">{{ t('pettycash', 'settingsAdmin.field.inactive') }}</option>
					</NcSelect>
					<NcTextArea
						v-model="form.changeReason"
						class="pc-dialog-field"
						data-testid="currency-dialog-changeReason"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.changeReason')"
						required
					/>
					<div class="pc-dialog-actions">
						<NcButton
							data-testid="currency-dialog-cancel"
							@click="dialogOpen = false; resetForm()"
						>
							{{ t('pettycash', 'common.cancel') }}
						</NcButton>
						<NcButton
							data-testid="currency-dialog-save"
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
.pc-currencies {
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

.pc-currency-code {
	font-family: monospace;
	font-weight: 600;
}

.pc-numeric {
	text-align: end;
	font-variant-numeric: tabular-nums;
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
