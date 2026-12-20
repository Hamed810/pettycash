<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import { useAccountStore } from '@/stores/accounts'
import { listAccountDirectory, listCurrencies } from '@/services/configurationApi'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import UserPicker from '@/components/shared/UserPicker.vue'
import type { AccountDirectoryItem } from '@/services/configurationApi'

const store = useAccountStore()

const search = ref('')
const currencyFilter = ref('all')
const statusFilter = ref('all')
const page = ref(1)
const pageSize = ref(25)

const accounts = ref<AccountDirectoryItem[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const availableCurrencies = ref<string[]>([])

const createOpen = ref(false)
const creating = ref(false)
const createError = ref<string | null>(null)
const createForm = ref({ userId: '', currency: '' })

const pageCount = computed(() => Math.max(1, Math.ceil(accounts.value.length / pageSize.value)))

const filtered = computed(() => {
	const pageItems = accounts.value.slice((page.value - 1) * pageSize.value, page.value * pageSize.value)
	return pageItems.filter((a) => {
		if (search.value && !a.holder.toLowerCase().includes(search.value.toLowerCase())) return false
		if (currencyFilter.value !== 'all' && a.currency !== currencyFilter.value) return false
		if (statusFilter.value === 'active' && !a.active) return false
		if (statusFilter.value === 'inactive' && a.active) return false
		return true
	})
})

const totalCount = computed(() => accounts.value.length)
const activeCount = computed(() => accounts.value.filter((a) => a.active).length)
const inactiveCount = computed(() => accounts.value.filter((a) => !a.active).length)

async function load(): Promise<void> {
	loading.value = true
	error.value = null
	try {
		const [directory, currencies] = await Promise.all([
			listAccountDirectory({ page: 1, pageSize: 1000 }),
			listCurrencies(),
		])
		accounts.value = directory.items
		availableCurrencies.value = currencies.items.map((c) => c.code)
	} catch (e: unknown) {
		error.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.loadFailed')
	} finally {
		loading.value = false
	}
}

async function createAccount(): Promise<void> {
	creating.value = true
	createError.value = null
	try {
		await store.openAccount({
			userId: createForm.value.userId,
			currency: createForm.value.currency,
		})
		createOpen.value = false
		resetCreateForm()
		await load()
	} catch (e: unknown) {
		createError.value = (e as Error).message ?? t('pettycash', 'settingsAdmin.error.saveFailed')
	} finally {
		creating.value = false
	}
}

function resetCreateForm(): void {
	createForm.value = { userId: '', currency: '' }
	createError.value = null
}

function toggleActive(account: AccountDirectoryItem): void {
	store.setAccountActive(account.id, { active: !account.active, explanation: '' }, account.version).catch(() => {
		// handled by store error
	})
}

onMounted(() => void load())
</script>

<template>
	<section class="pc-accounts" :dir="direction" data-test="account-holder-directory">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.accounts') }}</h2>

		<div class="pc-toolbar">
			<NcInputField
				v-model="search"
				class="pc-search"
				data-testid="account-holder-search"
				:placeholder="t('pettycash', 'settingsAdmin.searchPlaceholder')"
			/>
			<NcButton
				data-testid="account-holder-create"
				@click="() => { createOpen = true; resetCreateForm() }"
			>
				{{ t('pettycash', 'settingsAdmin.action.create') }}
			</NcButton>
			<NcSelect
				v-model="currencyFilter"
				class="pc-currency-filter"
				data-testid="account-holder-currency-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.currency.all') }}</option>
				<option v-for="currency in availableCurrencies" :key="currency" :value="currency">{{ currency }}</option>
			</NcSelect>
			<NcSelect
				v-model="statusFilter"
				class="pc-status-filter"
				data-testid="account-holder-status-filter"
			>
				<option value="all">{{ t('pettycash', 'settingsAdmin.status.all') }}</option>
				<option value="active">{{ t('pettycash', 'settingsAdmin.status.active') }}</option>
				<option value="inactive">{{ t('pettycash', 'settingsAdmin.status.inactive') }}</option>
			</NcSelect>
		</div>

		<div class="pc-summary">
			<span class="pc-count" data-testid="account-holder-total">{{ t('pettycash', 'settingsAdmin.metric.accountHolders') }}: {{ totalCount }}</span>
			<span class="pc-count pc-count--active" data-testid="account-holder-active">{{ t('pettycash', 'settingsAdmin.metric.activeAccounts') }}: {{ activeCount }}</span>
			<span class="pc-count pc-count--inactive" data-testid="account-holder-inactive">{{ t('pettycash', 'settingsAdmin.metric.inactiveAccounts') }}: {{ inactiveCount }}</span>
		</div>

		<div v-if="loading" class="pc-state" data-testid="account-holder-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="account-holder-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ t('pettycash', error) }}</NcNoteCard>
			<NcButton data-testid="account-holder-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else-if="accounts.length === 0" class="pc-state" data-testid="account-holder-empty">
			<NcEmptyContent
				:name="t('pettycash', 'settingsAdmin.accounts')"
				:description="t('pettycash', 'settingsAdmin.empty')"
			/>
		</div>

		<div v-else class="pc-content">
			<table class="pc-account-table" data-testid="account-holder-table">
				<thead>
					<tr>
						<th scope="col">{{ t('pettycash', 'settingsAdmin.column.holder') }}</th>
						<th scope="col">{{ t('pettycash', 'settingsAdmin.column.currency') }}</th>
						<th scope="col">{{ t('pettycash', 'settingsAdmin.column.balance') }}</th>
						<th scope="col">{{ t('pettycash', 'settingsAdmin.column.status') }}</th>
						<th scope="col">{{ t('pettycash', 'settingsAdmin.column.actions') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="account in filtered" :key="account.id" class="pc-account-row" :data-testid="`account-row-${account.id}`">
						<td class="pc-cell-holder">{{ account.holder }}</td>
						<td class="pc-cell-currency">{{ account.currency }}</td>
						<td class="pc-cell-balance">{{ account.balance }}</td>
						<td class="pc-cell-status">{{ account.active ? t('pettycash', 'settingsAdmin.status.active') : t('pettycash', 'settingsAdmin.status.inactive') }}</td>
						<td class="pc-cell-actions">
							<NcButton
								class="pc-action-btn"
								data-testid="account-holder-toggle"
								@click="toggleActive(account)"
							>
								{{ account.active ? t('pettycash', 'settingsAdmin.action.deactivate') : t('pettycash', 'settingsAdmin.action.activate') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<nav v-if="pageCount > 1" class="pc-pagination" data-testid="account-holder-pagination">
			<NcButton
				:disabled="page <= 1"
				data-testid="account-holder-prev"
				@click="page--"
			>
				{{ t('pettycash', 'common.previous') }}
			</NcButton>
			<span data-testid="account-holder-page-indicator">{{ page }} / {{ pageCount }}</span>
			<NcButton
				:disabled="page >= pageCount"
				data-testid="account-holder-next"
				@click="page++"
			>
				{{ t('pettycash', 'common.next') }}
			</NcButton>
		</nav>

		<NcDialog
			v-model:open="createOpen"
			:name="t('pettycash', 'settingsAdmin.dialog.createTitle')"
			size="normal"
			@closing="createOpen = false; resetCreateForm()"
		>
			<template #default>
				<div class="pc-dialog-form">
				<UserPicker
					v-model="createForm.userId"
					:label="t('pettycash', 'settingsAdmin.field.holder')"
					:placeholder="t('pettycash', 'settingsAdmin.userPicker.placeholder')"
					required
				/>
					<NcSelect
						v-model="createForm.currency"
						class="pc-dialog-field"
						data-testid="account-create-currency"
						:placeholder="t('pettycash', 'settingsAdmin.placeholder.currency')"
						required
					>
						<option value="all">{{ t('pettycash', 'settingsAdmin.currency.all') }}</option>
						<option
							v-for="currency in availableCurrencies"
							:key="currency"
							:value="currency"
						>{{ currency }}</option>
					</NcSelect>
					<div class="pc-dialog-actions">
						<NcButton
							data-testid="account-create-cancel"
							@click="createOpen = false; resetCreateForm()"
						>
							{{ t('pettycash', 'common.cancel') }}
						</NcButton>
						<NcButton
							data-testid="account-create-save"
							:disabled="creating || !createForm.userId || !createForm.currency"
							@click="createAccount"
						>
							{{ creating ? t('pettycash', 'settingsAdmin.saving') : t('pettycash', 'settingsAdmin.action.create') }}
						</NcButton>
					</div>
					<div v-if="createError" class="pc-dialog-error" role="alert" aria-live="assertive">
						{{ t('pettycash', createError) }}
					</div>
				</div>
			</template>
		</NcDialog>
	</section>
</template>

<style scoped>
.pc-accounts {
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

.pc-currency-filter,
.pc-status-filter {
	flex: 0 0 auto;
	min-width: 140px;
}

.pc-summary {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	font-size: var(--font-size-floor);
	color: var(--color-main-text);
}

.pc-count {
	padding: 4px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	background-color: var(--color-main-background);
}

.pc-count--active {
	color: #24734b;
}

.pc-count--inactive {
	color: #8a5a10;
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

.pc-account-table {
	width: 100%;
	border-collapse: collapse;
	font-size: var(--font-size-floor);
	table-layout: fixed;
}

.pc-account-table th,
.pc-account-table td {
	padding: 10px 12px;
	border: 1px solid var(--color-border);
	text-align: start;
	overflow-wrap: anywhere;
}

.pc-account-table th {
	font-weight: 600;
	background-color: var(--color-main-background);
}

.pc-account-row {
	cursor: pointer;
}

.pc-account-row:hover {
	background-color: var(--color-background-hover);
}

.pc-cell-actions {
	text-align: center;
}

.pc-action-btn {
	font-size: var(--font-size-floor);
	padding: 4px 10px;
}

.pc-pagination {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-top: 16px;
	font-size: var(--font-size-floor);
	border-top: 1px solid var(--color-border);
	padding-top: 12px;
}

@media (width <= 390px) {
	.pc-toolbar {
		flex-direction: column;
		align-items: stretch;
	}

	.pc-search,
	.pc-currency-filter,
	.pc-status-filter {
		width: 100%;
		max-width: none;
	}

	.pc-account-table {
		font-size: var(--font-size-floor);
	}

	.pc-account-table th,
	.pc-account-table td {
		padding: 6px;
	}
}
</style>