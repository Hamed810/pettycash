<template>
	<div class="account-view" :dir="direction" data-testid="account-view">
		<nav class="breadcrumbs" :aria-label="t('pettycash', 'common.breadcrumbs')">
			<ol class="breadcrumbs__list">
				<li class="breadcrumbs__item">
					<RouterLink :to="{ name: 'dashboard' }">{{ t('pettycash', 'navigation.dashboard') }}</RouterLink>
				</li>
				<li class="breadcrumbs__item" aria-current="page">{{ t('pettycash', 'accounts.title') }}</li>
			</ol>
		</nav>

		<div class="account-view__panel">
			<div class="account-view__header">
				<h2 class="account-view__title">{{ t('pettycash', 'accounts.title') }}</h2>
				<NcButton :disabled="loading" data-testid="refresh-btn" @click="load">
					<template #icon>
						<NcIconSvgWrapper :path="mdiRefresh" />
					</template>
					{{ t('pettycash', 'common.refresh') }}
				</NcButton>
			</div>

			<div v-if="loading" class="account-view__state" data-testid="loading">
				<NcLoadingIcon :size="44" />
				<p>{{ t('pettycash', 'common.loading') }}</p>
			</div>

			<!-- `role="alert"` + `aria-live` so the failure is announced, not merely drawn. This is the
			     view's entire failed state, so without a live region a screen-reader user who triggers a
			     communication failure is told nothing at all. Same pattern as `SheetDetailView.vue:272`
			     and `TransactionFormView.vue:249-254`; T116's gate checks it. -->
			<div v-else-if="error" class="account-view__state" data-testid="error" role="alert" aria-live="assertive">
				<NcIconSvgWrapper :path="mdiAlertCircle" :size="44" class="account-view__state-icon--error" />
				<p class="account-view__error-message" data-testid="error-message">{{ error }}</p>
				<p data-testid="manual-retry-hint">{{ t('pettycash', 'accounts.manualRetryRequired') }}</p>
				<NcButton data-testid="retry-btn" @click="load">
					{{ t('pettycash', 'common.retry') }}
				</NcButton>
			</div>

			<NcEmptyContent
				v-else-if="!hasAccounts"
				:name="t('pettycash', 'accounts.title')"
				:description="t('pettycash', 'accounts.none')"
				data-testid="no-accounts"
			/>

				<div v-else class="account-view__content">
					<div class="account-cards-scroll" data-testid="account-cards-scroll">
						<div class="account-view__cards" data-testid="account-cards">
							<button
								v-for="account in accounts"
								:key="account.id"
								:data-testid="`account-card-${account.id}`"
								class="account-card"
								:class="{ 'account-card--selected': isSelected(account.id) }"
								:aria-pressed="isSelected(account.id)"
								type="button"
								@click="selectAccount(account.id)"
							>
								<span class="account-card__currency">{{ account.balance.currency }}</span>
								<span class="account-card__balance">{{ formatMoney(account.balance) }}</span>
								<span class="account-card__status">
									{{ account.active
										? t('pettycash', 'accounts.status.active')
										: t('pettycash', 'accounts.status.inactive') }}
								</span>
							</button>
						</div>
					</div>

					<section class="account-view__statement" data-testid="account-statement">
						<div class="account-view__statement-header">
							<h3 class="account-view__section-title">{{ t('pettycash', 'accounts.statement') }}</h3>
							<span class="account-view__statement-currency" data-testid="statement-currency">
								{{ selectedAccount ? selectedAccount.balance.currency : '—' }}
							</span>
							<span class="account-view__statement-order" data-testid="statement-order">
								{{ t('pettycash', 'accounts.newestFirst') }}
							</span>
						</div>

						<div v-if="selectedAccount" class="account-view__filter-bar" data-testid="filter-bar">
							<label class="filter-label">{{ t('pettycash', 'accounts.filter.from') }}</label>
							<input
								type="date"
								:value="filterFrom"
								@input="onFilterFrom($event)"
								data-testid="filter-from"
								class="filter-input"
							/>
							<label class="filter-label">{{ t('pettycash', 'accounts.filter.to') }}</label>
							<input
								type="date"
								:value="filterTo"
								@input="onFilterTo($event)"
								data-testid="filter-to"
								class="filter-input"
							/>
							<label class="filter-label">{{ t('pettycash', 'accounts.filter.type') }}</label>
							<NcSelect
								:model-value="filterType"
								@update:model-value="onFilterType"
								data-testid="filter-type"
								class="filter-select"
							>
								<option :value="'all'">{{ t('pettycash', 'accounts.filter.type.all') }}</option>
								<option :value="'charge'">{{ t('pettycash', 'accounts.filter.type.charge') }}</option>
								<option :value="'consumption'">{{ t('pettycash', 'accounts.filter.type.consumption') }}</option>
							</NcSelect>
							<label class="filter-label">{{ t('pettycash', 'accounts.filter.search') }}</label>
							<NcInputField
								:model-value="filterSearch"
								@update:model-value="onFilterSearch"
								data-testid="filter-search"
								class="filter-input"
							/>
							<NcButton
								v-if="hasActiveFilters"
								data-testid="filter-clear-btn"
								@click="clearFilters"
								class="filter-clear"
							>
								{{ t('pettycash', 'accounts.filter.clear') }}
							</NcButton>
						</div>

						<div v-if="movementsLoading" class="account-view__state" data-testid="movements-loading">
							<NcLoadingIcon :size="44" />
							<p>{{ t('pettycash', 'common.loading') }}</p>
						</div>

						<div v-else-if="movementsError" class="account-view__state" data-testid="movements-error" role="alert" aria-live="assertive">
							<NcIconSvgWrapper :path="mdiAlertCircle" :size="44" class="account-view__state-icon--error" />
							<p class="account-view__error-message" data-testid="movements-error-message">
								{{ movementsError }}
							</p>
							<p data-testid="movements-manual-retry-hint">
								{{ t('pettycash', 'accounts.manualRetryRequired') }}
							</p>
							<NcButton data-testid="movements-retry-btn" @click="loadMovements(currentPage)">
								{{ t('pettycash', 'common.retry') }}
							</NcButton>
						</div>

						<div v-else-if="!movements.length">
							<NcEmptyContent
								:name="t('pettycash', 'accounts.movements')"
								:description="t('pettycash', 'accounts.noMovements')"
								data-testid="no-movements"
							/>
						</div>

						<div class="statement-scroll" data-testid="statement-scroll" v-else>
							<table class="statement-table" data-testid="statement-table">
								<thead>
									<tr>
										<th scope="col" data-testid="statement-col-date">{{ t('pettycash', 'accounts.operationDate') }}</th>
										<th scope="col" data-testid="statement-col-operation">{{ t('pettycash', 'accounts.operation') }}</th>
										<th scope="col" data-testid="statement-col-description">{{ t('pettycash', 'accounts.descriptionSheet') }}</th>
										<th scope="col" class="statement-cell--amount" data-testid="statement-col-credit">{{ t('pettycash', 'accounts.movementCharge') }}</th>
										<th scope="col" class="statement-cell--amount" data-testid="statement-col-debit">{{ t('pettycash', 'accounts.movementConsumption') }}</th>
										<th scope="col" class="statement-cell--amount" data-testid="statement-col-balance">{{ t('pettycash', 'accounts.balanceColumn') }}</th>
									</tr>
								</thead>
								<tbody>
									<tr
										v-for="movement in movements"
										:key="movement.id"
										class="statement-table__row"
										:data-testid="`statement-row-${movement.id}`"
										:data-movement-type="movement.type"
									>
										<td :data-testid="`statement-cell-date-${movement.id}`">
											{{ formatSheetDateTime(movement.occurredAt) }}
										</td>
										<td :data-testid="`statement-cell-operation-${movement.id}`">
											{{ movement.type === 'CHARGE'
												? t('pettycash', 'accounts.operationCharge')
												: t('pettycash', 'accounts.operationConsumption') }}
										</td>
										<td :data-testid="`statement-cell-description-${movement.id}`">
											<template v-if="movement.type === 'CONSUMPTION' && movement.sheet">
												<RouterLink
													:to="{ name: 'sheet-detail', params: { id: movement.sheet.id } }"
													data-testid="statement-cell-sheet-link"
													:aria-label="t('pettycash', 'accounts.sheetLink', { title: movement.sheet.title })"
													class="sheet-link"
												>
													{{ movement.sheet.title }}
												</RouterLink>
											</template>
											<template v-else-if="movement.type === 'CONSUMPTION'">
												<span
													data-testid="statement-cell-sheet-unavailable"
													class="sheet-unavailable"
												>
													{{ t('pettycash', 'accounts.sheetUnavailable') }}
												</span>
											</template>
											<template v-else>
												{{ movement.description }}
											</template>
										</td>
										<td class="statement-cell--amount statement-cell--credit" :data-testid="`statement-cell-credit-${movement.id}`">
											{{ movement.type === 'CHARGE' ? formatMoney(movement.amount) : t('pettycash', 'financeLedger.notApplicable') }}
										</td>
										<td class="statement-cell--amount statement-cell--debit" :data-testid="`statement-cell-debit-${movement.id}`">
											{{ movement.type === 'CONSUMPTION' ? formatMoney(movement.amount) : t('pettycash', 'financeLedger.notApplicable') }}
										</td>
										<td class="statement-cell--amount statement-cell--balance" :data-testid="`statement-cell-balance-${movement.id}`">
											{{ formatMoney(movement.balanceAfter) }}
										</td>
									</tr>
								</tbody>
							</table>
						</div>

						<p class="statement-range" data-testid="statement-range">
							{{ rangeText }}
						</p>

						<nav v-if="pageCount > 1" class="account-view__pagination" data-testid="movements-pagination">
							<NcButton
								:disabled="currentPage <= 1"
								data-testid="prev-page-btn"
								@click="loadMovements(currentPage - 1)"
							>
								{{ t('pettycash', 'common.previous') }}
							</NcButton>
							<span data-testid="page-indicator">{{ currentPage }} / {{ pageCount }}</span>
							<NcButton
								:disabled="currentPage >= pageCount"
								data-testid="next-page-btn"
								@click="loadMovements(currentPage + 1)"
							>
								{{ t('pettycash', 'common.next') }}
							</NcButton>
						</nav>
					</section>
				</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import { direction } from '@/utils/direction'
import { computed, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { t } from '@nextcloud/l10n'
import { mdiAlertCircle, mdiRefresh } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { useAccountStore } from '@/stores/accounts'
import { formatMoney } from '@/utils/money'
import { formatSheetDateTime } from '@/utils/date'
import { restoreScrollOffset } from '@/utils/sheetListSession'
import type { MovementTypeFilter } from '@/types/api'

const accountStore = useAccountStore()

const accounts = computed(() => accountStore.accounts)
const hasAccounts = computed(() => accountStore.hasAccounts)
const selectedAccount = computed(() => accountStore.selectedAccount)
const movements = computed(() => accountStore.movements)
const loading = computed(() => accountStore.loading)
const error = computed(() => accountStore.error)
const movementsLoading = computed(() => accountStore.movementsLoading)
const movementsError = computed(() => accountStore.movementsError)
const currentPage = computed(() => accountStore.movementPage)
const pageCount = computed(() =>
	Math.max(1, Math.ceil(accountStore.movementTotal / accountStore.movementPageSize))
)

const filterFrom = computed({
	get: () => accountStore.movementFilters.from ?? '',
	set: (v: string) => accountStore.setFilters({ ...accountStore.movementFilters, from: v || undefined })
})
const filterTo = computed({
	get: () => accountStore.movementFilters.to ?? '',
	set: (v: string) => accountStore.setFilters({ ...accountStore.movementFilters, to: v || undefined })
})
const filterType = computed({
	get: () => accountStore.movementFilters.type ?? 'all',
	set: (v: string) => accountStore.setFilters({ ...accountStore.movementFilters, type: v as MovementTypeFilter })
})
const filterSearch = computed({
	get: () => accountStore.movementFilters.search ?? '',
	set: (v: string) => accountStore.setFilters({ ...accountStore.movementFilters, search: v || undefined })
})

const hasActiveFilters = computed(() => {
	const f = accountStore.movementFilters
	return Boolean(f.from || f.to || f.type && f.type !== 'all' || f.search)
})

const rangeText = computed(() => {
	if (!selectedAccount.value || movements.value.length === 0) return ''
	const from = ((currentPage.value - 1) * accountStore.movementPageSize) + 1
	const to = Math.min(from + movements.value.length - 1, accountStore.movementTotal)
	return t('pettycash', 'accounts.range', { from, to, total: accountStore.movementTotal })
})

function isSelected(id: string): boolean {
	return selectedAccount.value?.id === id
}

function selectAccount(id: string): void {
	accountStore.selectAccount(id)
	loadMovements(1)
}

async function loadMovements(page = 1): Promise<void> {
	await accountStore.loadMovements(page)
}

async function load(): Promise<void> {
	await accountStore.loadAccounts(true, true)
	await loadMovements(1)
}

function onFilterFrom(event: Event) {
	const value = (event.target as HTMLInputElement).value
	accountStore.setFilters({ ...accountStore.movementFilters, from: value || undefined })
	loadMovements(1)
}

function onFilterTo(event: Event) {
	const value = (event.target as HTMLInputElement).value
	accountStore.setFilters({ ...accountStore.movementFilters, to: value || undefined })
	loadMovements(1)
}

function onFilterType(value: string | number) {
	accountStore.setFilters({ ...accountStore.movementFilters, type: String(value) as MovementTypeFilter })
	loadMovements(1)
}

function onFilterSearch(value: string | number) {
	accountStore.setFilters({ ...accountStore.movementFilters, search: String(value).trim() || undefined })
	loadMovements(1)
}

function clearFilters() {
	accountStore.clearFilters()
	loadMovements(1)
}

onMounted(async () => {
	// UI-PUR-010: if this is a return from a sheet, restore account, filters, page, and scroll,
	// then refetch authoritative data rather than reusing remembered rows.
	const restored = accountStore.restoreStatementContext()
	if (restored.accountId !== null) {
		// Restore scroll once the statement has rendered.
		await nextTick()
		restoreScrollOffset(restored.scrollOffset)
	}
	await accountStore.loadAccounts(false, true)
	// FR-020 provisions a default rial account on the first attempt, so "no account at all" is a state
	// the view must render rather than treat as an error — hence the empty state above rather than a
	// message telling the purchaser something went wrong.
	await loadMovements(1)
})

// Capture the statement context when the reader leaves Accounts for a sheet, so a return can
// restore the same place. Captured on every navigation away from the accounts route.
onBeforeUnmount(() => {
	accountStore.captureStatementContext()
})
</script>

<style scoped>

.breadcrumbs {
	margin-block-end: 16px;
}

.breadcrumbs__list {
	display: flex;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
	font-size: var(--font-size-floor);
	flex-wrap: wrap;
}

.breadcrumbs__item + .breadcrumbs__item::before {
	content: '/';
	margin-inline-end: 8px;
	color: var(--color-text-maxcontrast);
}

.account-view__cards {
	display: flex;
	gap: 8px;

	/* Cards scroll within their own container at narrow widths; never page-level overflow. */
	margin-block-end: 12px;
	padding-block-end: 8px;
	border-block-end: 1px solid var(--color-border);
}

.account-cards-scroll {
	display: flex;
	flex-direction: column;
}

.account-card {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 6px;
	min-width: 110px;
	padding: 10px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
	text-align: center;
	font-size: var(--font-size-floor);
	text-decoration: none;
}

.account-card:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.account-card--selected {
	border-color: var(--color-link);
	background-color: color-mix(in srgb, var(--color-link) 8%, var(--color-main-background));
}

.account-card__currency {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.account-card__balance {
	font-size: var(--font-size-emphasis);
	font-weight: 600;
}

.account-card__status {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.account-view__panel {
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.account-view__header {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
	margin-block-end: 16px;
}

.account-view__title {
	font-size: var(--font-size-section);
	font-weight: 600;
	margin: 0;
}

.account-view__state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 0;
	text-align: center;
}

.account-view__state-icon--error {
	color: var(--color-error-text);
}

.account-view__error-message {
	font-weight: 600;
}

.account-view__content {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.account-view__statement {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.account-view__statement-header {
	display: flex;
	align-items: baseline;
	gap: 12px;
	flex-wrap: wrap;
	margin-block-end: 8px;
}

.account-view__statement-currency {
	font-weight: 600;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.account-view__statement-order {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.account-view__section-title {
	font-size: var(--font-size-emphasis);
	font-weight: 600;
	margin: 0;
}

.statement-scroll {
	overflow-x: auto;
}

.statement-table {
	width: 100%;
	border-collapse: collapse;
	font-size: var(--font-size-floor);
	table-layout: auto;
}

.statement-table thead th {
	padding: 6px 8px;
	border-block-end: 2px solid var(--color-border);
	border-inline: none;
	text-align: start;
	font-weight: 600;
	background-color: color-mix(in srgb, var(--color-main-text) 6%, var(--color-main-background));
	font-size: var(--font-size-floor);
	white-space: nowrap;
}

.statement-table tbody td {
	padding: 4px 8px;
	border-block-start: 1px solid var(--color-border);
	border-inline: none;
	text-align: start;
	overflow-wrap: anywhere;
	font-size: var(--font-size-floor);
}

.statement-cell--amount {
	text-align: end;
	font-family: monospace;
}

.statement-cell--credit {
	color: var(--color-success-text, var(--color-text-maxcontrast));
}

.statement-cell--debit {
	color: var(--color-error-text, var(--color-text-maxcontrast));
}

.statement-cell--balance {
	font-weight: 600;
}

.sheet-link {
	color: var(--color-link);
	text-decoration: underline;
	cursor: pointer;
}

.sheet-link:hover {
	text-decoration: underline;
}

.sheet-link:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
}

.sheet-unavailable {
	color: var(--color-text-muted);
	font-style: italic;
}

.statement-table__row {
	display: table-row;
}

.statement-range {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	margin: 0;
	margin-block-start: 8px;
}

.account-view__pagination {
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 12px;
	margin-block-start: 16px;
}

.account-view__filter-bar {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
	margin-block-end: 12px;
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	background-color: var(--color-main-background);
}

.filter-label {
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.filter-input {
	font-size: var(--font-size-floor);
	padding: 5px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	min-width: 100px;
}

.filter-select {
	font-size: var(--font-size-floor);
	padding: 5px 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	min-width: 100px;
}

.filter-clear {
	font-size: var(--font-size-floor);
	padding: 5px 10px;
}

@media (width <= 390px) {
	.account-view__content {
		gap: 12px;
	}

	.account-view__header {
		flex-direction: column;
		align-items: stretch;
	}

	.account-view__statement-header {
		flex-direction: column;
		align-items: stretch;
		gap: 4px;
	}

	.statement-table thead th,
	.statement-table tbody td {
		padding: 4px 6px;
	}

	.account-view__pagination {
		flex-wrap: wrap;
		gap: 8px;
	}

	.account-cards-scroll {
		overflow-x: auto;
		scrollbar-width: none;
		-ms-overflow-style: none;
	}

	.account-cards-scroll::-webkit-scrollbar {
		display: none;
	}
}
</style>
