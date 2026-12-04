<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import { useFinanceStore } from '@/stores/finance'
import BalanceAmount from './BalanceAmount.vue'

const props = withDefaults(
	defineProps<{
		searchPlaceholder?: string
	}>(),
	{}
)

const emit = defineEmits<{
	(e: 'holder-selected', uid: string): void
}>()

const store = useFinanceStore()

const searchTerm = computed({
	get: () => store.holdersSearch,
	set: (value: string) => void store.searchHolders(value),
})

const pageCount = computed(() => Math.max(1, Math.ceil(store.holdersTotal / store.holdersPageSize)))

const resultCount = computed(() => {
	if (store.holdersTotal === 0) return t('pettycash', 'financeHolders.empty')
	const from = (store.holdersPage - 1) * store.holdersPageSize + 1
	const to = Math.min(store.holdersPage * store.holdersPageSize, store.holdersTotal)
	return `${from} – ${to} ${t('pettycash', 'financeHolders.holdersLabel')}`
})

onMounted(() => void store.loadHolders())

function selectHolder(holder: { userId: string; displayName: string }): void {
	emit('holder-selected', holder.userId)
	store.selectHolder(holder.userId, holder.displayName)
}

function loadPage(page: number): void {
	store.loadHolders(page)
}
</script>

<template>
	<section class="holder-directory" :dir="direction" data-testid="holder-directory">
		<p class="holder-directory__subtitle">
			{{ t('pettycash', 'financeHolders.guidance') }}
		</p>

		<div class="holder-directory__toolbar">
			<span class="holder-directory__result-count" data-testid="holders-result-count">
				{{ resultCount }}
			</span>
		</div>

		<div class="holder-directory__search">
			<label class="holder-directory__search-label" for="holder-search">
				{{ t('pettycash', 'financeHolders.searchLabel') }}
			</label>
			<div class="holder-directory__search-wrap">
				<span class="holder-directory__search-icon">⌕</span>
				<input
					id="holder-search"
					v-model="searchTerm"
					class="holder-directory__search-input"
					data-testid="holder-search"
					:placeholder="props.searchPlaceholder ?? t('pettycash', 'financeHolders.searchPlaceholder')"
				/>
			</div>
		</div>

		<div v-if="store.holdersLoading" class="holder-directory__state" data-testid="holders-loading">
			{{ t('pettycash', 'common.loading') }}
		</div>

		<div
			v-else-if="store.holdersError"
			class="holder-directory__state holder-directory__state--error"
			data-testid="holders-error"
			role="alert"
		>
			{{ store.holdersError }}
		</div>

		<div v-else-if="store.holders.length === 0" class="holder-directory__state" data-testid="holders-empty">
			{{ searchTerm ? t('pettycash', 'financeHolders.emptySearch') : t('pettycash', 'financeHolders.empty') }}
		</div>

		<div v-else class="holder-directory__panel">
			<table class="holder-directory__table" data-testid="holders-table">
				<thead>
					<tr>
						<th scope="col" class="holder-directory__th--holder">
							{{ t('pettycash', 'financeHolders.column.holder') }}
						</th>
						<th scope="col" class="holder-directory__th--accounts">
							{{ t('pettycash', 'financeHolders.column.accounts') }}
						</th>
						<th scope="col" class="holder-directory__th--numeric holder-directory__th--irr">
							{{ t('pettycash', 'financeHolders.column.irrBalance') }}
						</th>
						<th scope="col" class="holder-directory__th--status">
							{{ t('pettycash', 'financeHolders.column.status') }}
						</th>
						<th scope="col" class="holder-directory__th--action"></th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="holder in store.holders"
						:key="holder.userId"
						class="holder-directory__row"
						:data-testid="`holder-${holder.userId}`"
						@click="selectHolder(holder)"
						@keydown.enter="selectHolder(holder)"
						role="button"
						tabindex="0"
						:aria-label="t('pettycash', 'common.view') + ' ' + holder.displayName"
					>
						<td class="holder-directory__cell--name">
							<div class="holder-directory__avatar">{{ holder.displayName.slice(0, 1) }}</div>
							<div>
								<div class="holder-directory__holder-name">{{ holder.displayName }}</div>
								<div class="holder-directory__holder-id">{{ holder.userId }}</div>
							</div>
						</td>
						<td class="holder-directory__cell--count holder-directory__cell--numeric" data-testid="holder-accounts">
							{{ holder.accountCount }}
						</td>
						<td class="holder-directory__cell--irr holder-directory__cell--numeric" data-testid="holder-irr-balance">
							<template v-if="holder.irrBalance === null || holder.irrBalance === undefined">
								<span class="holder-directory__irr-none">{{ t('pettycash', 'financeHolders.column.irrNone') }}</span>
							</template>
							<template v-else>
								<BalanceAmount
									:balance="holder.irrBalance"
									:minor-unit="holder.irrBalance.minorUnit"
									signed
									data-testid="holder-irr-amount"
								/>
							</template>
						</td>
						<td class="holder-directory__cell--status" data-testid="holder-status">
							<span
								:class="[
									'holder-directory__status',
									{
										'holder-directory__status--active': holder.status === 'ACTIVE',
										'holder-directory__status--inactive': holder.status === 'INACTIVE',
										'holder-directory__status--mixed': holder.status === 'MIXED',
									},
								]"
							>
								{{ holder.status === 'ACTIVE' ? t('pettycash', 'financeAccounts.status.active') : holder.status === 'INACTIVE' ? t('pettycash', 'financeAccounts.status.inactive') : t('pettycash', 'financeAccounts.status.mixed') }}
							</span>
						</td>
						<td class="holder-directory__cell--action">
							<button class="holder-directory__view-details" data-testid="holder-view-details">
								{{ t('pettycash', 'transactions.viewDetails') }}
							</button>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<nav v-if="pageCount > 1" class="holder-directory__pagination" data-testid="holders-pagination">
			<span class="holder-directory__range" data-testid="holders-range">
				{{ resultCount }}
			</span>
			<div class="holder-directory__pager">
				<button
					:disabled="store.holdersPage <= 1"
					data-testid="holders-prev"
					@click="loadPage(store.holdersPage - 1)"
				>
					{{ t('pettycash', 'common.previous') }}
				</button>
				<span data-testid="holders-page-indicator">{{ store.holdersPage }} / {{ pageCount }}</span>
				<button
					:disabled="store.holdersPage >= pageCount"
					data-testid="holders-next"
					@click="loadPage(store.holdersPage + 1)"
				>
					{{ t('pettycash', 'common.next') }}
				</button>
			</div>
		</nav>
	</section>
</template>

<style scoped>
.holder-directory__subtitle {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
	margin: 0 0 16px;
}

.holder-directory__toolbar {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 16px;
}

.holder-directory__result-count {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
}

.holder-directory__search {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-bottom: 16px;
}

.holder-directory__search-label {
	font-weight: 500;
	font-size: var(--font-size-floor);
}

.holder-directory__search-wrap {
	position: relative;
	width: 100%;
	max-width: 520px;
}

.holder-directory__search-icon {
	position: absolute;
	inset-inline-end: 12px;
	top: 50%;
	transform: translateY(-50%);
	color: #7b8790;
	font-size: 17px;
	pointer-events: none;
}

.holder-directory__search-input {
	width: 100%;
	height: 39px;
	font-size: var(--font-size-floor);
	padding: 8px 38px 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
}

.holder-directory__state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 0;
	text-align: center;
}

.holder-directory__state--error {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--nc-color-error-container, #fce4ec);
	color: var(--nc-color-on-error-container, #c62828);
}

.holder-directory__table {
	width: 100%;
	border-collapse: collapse;
	font-size: var(--font-size-floor);
	table-layout: fixed;
}

.holder-directory__panel {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	overflow: hidden;
}

.holder-directory__table th,
.holder-directory__table td {
	padding: 10px 12px;
	border: 1px solid var(--color-border);
	text-align: start;
	overflow-wrap: anywhere;
}

.holder-directory__table th {
	font-weight: 600;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
}

.holder-directory__th--holder {
	width: 30%;
}

.holder-directory__th--accounts {
	width: 10%;
	text-align: end;
}

.holder-directory__th--irr {
	width: 30%;
	text-align: end;
}

.holder-directory__th--status {
	width: 15%;
}

.holder-directory__th--action {
	width: 15%;
	text-align: center;
}

.holder-directory__th--numeric,
.holder-directory__cell--count,
.holder-directory__cell--irr {
	text-align: end;
}

.holder-directory__cell--irr {
	max-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.holder-directory__cell--status {
	overflow-wrap: break-word;
	max-width: 0;
}

.holder-directory__row {
	cursor: pointer;
}

.holder-directory__row:hover {
	background-color: var(--color-background-hover);
}

.holder-directory__cell--name {
	display: flex;
	align-items: center;
	gap: 10px;
}

.holder-directory__avatar {
	width: 32px;
	height: 32px;
	display: grid;
	place-items: center;
	border-radius: 50%;
	background: #edf3f6;
	color: #35647d;
	font-weight: 750;
	font-size: 16px;
	flex-shrink: 0;
}

.holder-directory__holder-name {
	font-weight: 600;
	line-height: 1.2;
}

.holder-directory__holder-id {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	max-width: 180px;
}

.holder-directory__status {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 4px 9px;
	border-radius: 20px;
	font-size: var(--font-size-floor);
	font-weight: 700;
}

.holder-directory__status::before {
	content: '';
	width: 6px;
	height: 6px;
	border-radius: 50%;
	background: currentcolor;
}

.holder-directory__status--active {
	color: #24734b;
	background: #edf5ee;
}

.holder-directory__status--inactive {
	color: #69737b;
	background: #f0f2f3;
}

.holder-directory__status--mixed {
	color: #8a5a10;
	background: #fff6e5;
}

.holder-directory__view-details {
	font-size: var(--font-size-floor);
	padding: 4px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background: #fff;
	color: var(--color-main-text);
	cursor: pointer;
}

.holder-directory__view-details:hover {
	background-color: var(--color-background-hover);
}

.holder-directory__irr-none {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
}

.holder-directory__pagination {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-top: 16px;
	font-size: var(--font-size-floor);
	border-top: 1px solid var(--color-border);
	padding-top: 12px;
}

.holder-directory__pagination button {
	padding: 6px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
}

.holder-directory__pagination button:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

@media (width <= 390px) {
	.holder-directory__table {
		font-size: var(--font-size-floor);
	}

	.holder-directory__table th,
	.holder-directory__table td {
		padding: 6px;
	}

	.holder-directory__pagination {
		flex-wrap: wrap;
		gap: 8px;
	}

	.holder-directory__toolbar {
		flex-direction: column;
		gap: 8px;
		align-items: flex-start;
	}

	.holder-directory__holder-id {
		max-width: 140px;
	}

	.holder-directory__search-wrap {
		max-width: 100%;
	}
}
</style>
