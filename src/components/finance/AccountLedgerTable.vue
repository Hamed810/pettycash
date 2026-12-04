<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { formatSheetDateTime } from '@/utils/date'
import { useFinanceStore } from '@/stores/finance'
import BalanceAmount from './BalanceAmount.vue'

const props = withDefaults(
	defineProps<{
		accountId: string | null
	}>(),
	{}
)

const emit = defineEmits<{
	(e: 'open-sheet-detail', sheetId: string): void
}>()

const store = useFinanceStore()

const pageCount = computed(() => Math.max(1, Math.ceil(store.ledgerTotal / store.ledgerPageSize)))

function openSheetDetail(sheetId: string): void {
	emit('open-sheet-detail', sheetId)
}

onMounted(() => {
	if (props.accountId !== null) void store.loadLedger(1)
})

watch(
	() => props.accountId,
	(newId) => {
		if (newId !== null) void store.loadLedger(1)
	}
)

watch(
	() => store.ledgerFrom,
	() => {
		if (props.accountId !== null) void store.loadLedger(1)
	}
)

watch(
	() => store.ledgerTo,
	() => {
		if (props.accountId !== null) void store.loadLedger(1)
	}
)

watch(
	() => store.ledgerType,
	() => {
		if (props.accountId !== null) void store.loadLedger(1)
	}
)

watch(
	() => store.ledgerSearch,
	() => {
		if (props.accountId !== null) void store.loadLedger(1)
	}
)

function loadPage(page: number): void {
	store.loadLedger(page)
}

function clearFilters(): void {
	store.clearLedgerFilters()
	if (props.accountId !== null) void store.loadLedger(1)
}
</script>

<template>
	<section class="account-ledger-table" data-testid="account-ledger-table">
		<div class="account-ledger-table__filters">
			<label class="account-ledger-table__filter-field">
				<span>{{ t('pettycash', 'financeLedger.filter.from') }}</span>
				<input
					type="date"
					dir="ltr"
					:model-value="store.ledgerFrom"
					@input="store.setLedgerFilters(($event.target as HTMLInputElement).value, store.ledgerTo, store.ledgerType, store.ledgerSearch)"
				/>
			</label>
			<label class="account-ledger-table__filter-field">
				<span>{{ t('pettycash', 'financeLedger.filter.to') }}</span>
				<input
					type="date"
					dir="ltr"
					:model-value="store.ledgerTo"
					@input="store.setLedgerFilters(store.ledgerFrom, ($event.target as HTMLInputElement).value, store.ledgerType, store.ledgerSearch)"
				/>
			</label>
			<label class="account-ledger-table__filter-field">
				<span>{{ t('pettycash', 'financeLedger.filter.type') }}</span>
				<select
					:model-value="store.ledgerType"
					@change="store.setLedgerFilters(store.ledgerFrom, store.ledgerTo, ($event.target as HTMLSelectElement).value, store.ledgerSearch)"
				>
					<option :value="null">{{ t('pettycash', 'financeLedger.filter.typeAll') }}</option>
					<option value="CHARGE">{{ t('pettycash', 'financeLedger.filter.typeCharge') }}</option>
					<option value="CONSUMPTION">{{ t('pettycash', 'financeLedger.filter.typeExpense') }}</option>
				</select>
			</label>
			<label class="account-ledger-table__filter-field account-ledger-table__filter-field--search">
				<span>{{ t('pettycash', 'financeLedger.filter.search') }}</span>
				<input
					type="search"
					:model-value="store.ledgerSearch"
					@input="store.setLedgerFilters(store.ledgerFrom, store.ledgerTo, store.ledgerType, ($event.target as HTMLInputElement).value)"
					:placeholder="t('pettycash', 'financeLedger.filter.searchPlaceholder')"
				/>
			</label>
			<button class="account-ledger-table__filter-clear" @click="clearFilters">
				{{ t('pettycash', 'financeLedger.filter.clear') }}
			</button>
		</div>

		<div v-if="store.ledgerLoading" class="account-ledger-table__state" data-testid="ledger-loading">
			{{ t('pettycash', 'common.loading') }}
		</div>

		<div
			v-else-if="store.ledgerError"
			class="account-ledger-table__state account-ledger-table__state--error"
			data-testid="ledger-error"
			role="alert"
		>
			{{ store.ledgerError }}
		</div>

		<div v-else-if="store.ledgerRows.length === 0" class="account-ledger-table__state" data-testid="ledger-empty">
			{{ t('pettycash', 'financeLedger.empty') }}
		</div>

		<div v-else class="account-ledger-table__wrap">
			<table class="account-ledger-table__table" data-testid="ledger-table" :aria-label="t('pettycash', 'financeLedger.title')">
				<colgroup>
					<col style="width: 18%" />
					<col style="width: 30%" />
					<col style="width: 10%" />
					<col style="width: 14%" />
					<col style="width: 14%" />
					<col style="width: 14%" />
				</colgroup>
				<thead>
					<tr>
						<th>{{ t('pettycash', 'financeLedger.column.date') }}</th>
						<th>{{ t('pettycash', 'financeLedger.column.description') }}</th>
						<th>{{ t('pettycash', 'financeLedger.column.approved') }}</th>
						<th>{{ t('pettycash', 'financeLedger.column.recharge') }}</th>
						<th>{{ t('pettycash', 'financeLedger.column.expense') }}</th>
						<th>{{ t('pettycash', 'financeLedger.column.balance') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="movement in store.ledgerRows"
						:key="movement.id"
						class="account-ledger-table__row"
						:data-testid="`ledger-${movement.id}`"
					>
						<td class="account-ledger-table__cell--date" data-testid="ledger-date">
							{{ formatSheetDateTime(movement.occurredAt) }}
						</td>
						<td class="account-ledger-table__cell--description" data-testid="ledger-description">
							<template v-if="movement.sheetDetailEligible && movement.sheet">
								<button
									class="account-ledger-table__sheet-link"
									data-testid="ledger-sheet-link"
									:data-sheet-id="movement.sheet.id"
									type="button"
									@click="openSheetDetail(movement.sheet.id)"
								>
									{{ movement.sheet.title }}
								</button>
							</template>
							<template v-else>
								{{ movement.type === 'CONSUMPTION' && movement.sheet
									? movement.sheet.title
									: movement.description }}
							</template>
						</td>
						<td class="account-ledger-table__cell--approved" data-testid="ledger-approved">
							{{ movement.type === 'CONSUMPTION' && movement.approved
								? t('pettycash', 'financeLedger.approvedPattern', {
										approvedCount: movement.approved.approvedCount,
										totalCount: movement.approved.totalCount,
									})
								: t('pettycash', 'financeLedger.notApplicable') }}
						</td>
						<td class="account-ledger-table__cell--amount" data-testid="ledger-recharge">
							<template v-if="movement.type === 'CHARGE' && movement.recharge">
								<BalanceAmount :balance="movement.recharge" :minor-unit="movement.recharge.minorUnit" signed />
							</template>
							<template v-else>—</template>
						</td>
						<td class="account-ledger-table__cell--amount" data-testid="ledger-expense">
							<template v-if="movement.type === 'CONSUMPTION' && movement.expense">
								<BalanceAmount :balance="movement.expense" :minor-unit="movement.expense.minorUnit" signed />
							</template>
							<template v-else>—</template>
						</td>
						<td class="account-ledger-table__cell--balance" data-testid="ledger-balance">
							<BalanceAmount :balance="movement.balanceAfter" :minor-unit="movement.balanceAfter.minorUnit" signed />
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<nav v-if="pageCount > 1" class="account-ledger-table__pagination" data-testid="ledger-pagination">
			<button
				:disabled="store.ledgerPage <= 1"
				data-testid="ledger-prev"
				@click="loadPage(store.ledgerPage - 1)"
			>
				{{ t('pettycash', 'common.previous') }}
			</button>
			<span data-testid="ledger-page-indicator">{{ store.ledgerPage }} / {{ pageCount }}</span>
			<button
				:disabled="store.ledgerPage >= pageCount"
				data-testid="ledger-next"
				@click="loadPage(store.ledgerPage + 1)"
			>
				{{ t('pettycash', 'common.next') }}
			</button>
		</nav>
	</section>
</template>

<style scoped>
.account-ledger-table__state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 0;
	text-align: center;
}

.account-ledger-table__state--error {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--nc-color-error-container, #fce4ec);
	color: var(--nc-color-on-error-container, #c62828);
}


.account-ledger-table__filters {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 10px;
	margin-bottom: 14px;
	padding: 0 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.account-ledger-table__filter-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	font-size: var(--font-size-floor);
	min-width: 0;
	flex: 0 0 auto;
}

.account-ledger-table__filter-field span {
	font-weight: 500;
	color: var(--color-main-text-muted);
}

.account-ledger-table__filter-field input,
.account-ledger-table__filter-field select {
	height: 36px;
	padding: 5px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	font-size: var(--font-size-floor);
	min-width: 0;
}

.account-ledger-table__filter-field--search {
	flex: 1;
	min-width: 180px;
}

.account-ledger-table__filter-field--search input {
	width: 100%;
}

.account-ledger-table__filter-clear {
	flex: 0 0 auto;
	height: 36px;
	padding: 5px 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
	font-size: var(--font-size-floor);
}

.account-ledger-table__filter-clear:hover {
	background-color: var(--color-main-background-hover, #f5f5f5);
}

.account-ledger-table__wrap {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	overflow: auto;
	max-height: 420px;
}

.account-ledger-table__table {
	width: 100%;
	border-collapse: collapse;
	font-size: var(--font-size-floor);
	table-layout: fixed;
}

	.account-ledger-table__table th,
	.account-ledger-table__table td {
		padding: 10px 12px;
		border: 1px solid var(--color-border);
		text-align: start;
		overflow-wrap: break-word;
	}

.account-ledger-table__table th {
	font-weight: 600;
	background-color: var(--color-main-background);
}

	.account-ledger-table__cell--date {
		text-align: start;
	}

	.account-ledger-table__cell--description {
		min-width: 0;
		white-space: normal;
		overflow-wrap: anywhere;
		word-break: normal;
	}

	.account-ledger-table__cell--approved {
		text-align: center;
	}

	.account-ledger-table__cell--amount {
		text-align: end;
		font-family: monospace;
		overflow-wrap: anywhere;
	}

	.account-ledger-table__cell--balance {
		text-align: end;
		font-family: monospace;
		font-weight: 600;
		overflow-wrap: anywhere;
	}

.account-ledger-table__pagination {
	display: flex;
	align-items: center;
	gap: 12px;
	margin-top: 16px;
	font-size: var(--font-size-floor);
}

.account-ledger-table__pagination button {
	padding: 6px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
}

.account-ledger-table__pagination button:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

.account-ledger-table__sheet-link {
	background: none;
	border: none;
	padding: 0;
	font: inherit;
	color: #0074ad;
	font-weight: 700;
	text-decoration: underline;
	text-decoration-skip-ink: auto;
	cursor: pointer;
	text-align: start;
	white-space: normal;
	overflow-wrap: anywhere;
	word-break: normal;
}

.account-ledger-table__sheet-link:hover {
	background-color: var(--color-background-hover);
	border-radius: var(--border-radius-large, 8px);
}

.account-ledger-table__sheet-link:focus-visible {
	outline: 2px solid #0074ad;
	outline-offset: 2px;
}

@media (width <= 390px) {
	.account-ledger-table__table {
		font-size: var(--font-size-floor);
	}

	.account-ledger-table__table th,
	.account-ledger-table__table td {
		padding: 6px;
	}

	.account-ledger-table__pagination {
		flex-wrap: wrap;
		gap: 8px;
	}

	.account-ledger-table__filters {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.account-ledger-table__filter-field--search {
		grid-column: 1 / -1;
	}

	.account-ledger-table__wrap {
		max-height: 300px;
	}
}
</style>
