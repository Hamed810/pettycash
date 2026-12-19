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
import type { Currency, CurrencyWrite } from '@/types/api'

const store = useConfigurationStore()

const search = ref('')
const statusFilter = ref('all')
const editing = ref<Currency | null>(null)
const creating = ref(false)
const saving = ref(false)
const saveError = ref<string | null>(null)
const form = ref<CurrencyWrite>({
	code: '',
	name: '',
	minorUnit: 2,
	active: true,
})

const items = computed(() => store.currencies)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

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
					onClick: () => editCurrency(row),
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

async function createCurrency(): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		await store.saveCurrency(form.value, undefined)
		creating.value = false
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

async function editCurrency(currency: Currency): Promise<void> {
	saving.value = true
	saveError.value = null
	try {
		form.value = {
			code: currency.code,
			name: currency.name,
			minorUnit: currency.minorUnit,
			active: currency.active,
		}
		editing.value = currency
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.loadFailed')
	} finally {
		saving.value = false
	}
}

async function saveCurrency(): Promise<void> {
	if (!editing.value) return
	saving.value = true
	saveError.value = null
	try {
		await store.saveCurrency(form.value, editing.value.version ?? 0)
		editing.value = null
		resetForm()
		await load()
	} catch (e: unknown) {
		saveError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		saving.value = false
	}
}

function toggleActive(currency: Currency): void {
	form.value = {
		code: currency.code,
		name: currency.name,
		minorUnit: currency.minorUnit,
		active: !currency.active,
	}
	editing.value = currency
	saveCurrency()
}

function resetForm(): void {
	form.value = {
		code: '',
		name: '',
		minorUnit: 2,
		active: true,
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
			<NcButton data-testid="currency-create" @click="creating = true; resetForm()">
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
		</div>

		<div v-if="loading" class="pc-state" data-testid="currency-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="currency-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ error }}</NcNoteCard>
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

		<div v-if="creating || editing" class="pc-form-panel" data-testid="currency-form">
			<h3 class="pc-form-title">
				{{ creating ? t('pettycash', 'settingsAdmin.form.createTitle') : t('pettycash', 'settingsAdmin.form.editTitle') }}
			</h3>
			<div class="pc-form-grid">
				<NcInputField
					v-model="form.code"
					class="pc-form-field"
					data-testid="currency-code"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.code')"
					:disabled="editing !== null || form.code === 'IRR'"
				/>
				<NcInputField
					v-model="form.name"
					class="pc-form-field"
					data-testid="currency-name"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.name')"
				/>
				<NcInputField
					type="number"
					v-model.number="form.minorUnit"
					class="pc-form-field pc-numeric"
					data-testid="currency-minorUnit"
					:placeholder="t('pettycash', 'settingsAdmin.placeholder.minorUnit')"
					min="0"
					max="4"
				/>
				<NcSelect
					v-model="form.active"
					class="pc-form-field"
					data-testid="currency-active"
					:disabled="editing !== null && form.code === 'IRR'"
				>
					<option :value="true">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
					<option :value="false">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
				</NcSelect>
			</div>
			<div class="pc-form-actions">
				<NcButton
					v-if="creating"
					data-testid="currency-cancel"
					@click="creating = false; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					v-else
					data-testid="currency-cancel-edit"
					@click="editing = null; resetForm()"
				>
					{{ t('pettycash', 'common.cancel') }}
				</NcButton>
				<NcButton
					type="submit"
					data-testid="currency-save"
					:disabled="saving"
					@click="creating ? createCurrency() : saveCurrency()"
				>
					{{ saving ? t('pettycash', 'settingsAdmin.saving') : (creating ? t('pettycash', 'settingsAdmin.action.create') : t('pettycash', 'settingsAdmin.action.save')) }}
				</NcButton>
			</div>
			<div v-if="saveError" class="pc-form-error" data-testid="currency-save-error" role="alert">
				{{ saveError }}
			</div>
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