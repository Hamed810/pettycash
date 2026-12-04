<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { useFinanceStore } from '@/stores/finance'
import BalanceAmount from './BalanceAmount.vue'
import RechargeDialog from './RechargeDialog.vue'
import AccountLedgerTable from './AccountLedgerTable.vue'
import CompletedSheetDetail from './CompletedSheetDetail.vue'
import { currencyName } from '@/utils/currency'
import type { HolderAccountSummary } from '@/types/api'

const props = withDefaults(
	defineProps<{
		holderId: string | null
		holderName: string | null
	}>(),
	{}
)

const emit = defineEmits<{
	(e: 'close'): void
}>()

const store = useFinanceStore()

const modalOpen = computed(() => props.holderId !== null)
const selectedAccountId = ref<string | null>(null)
const accountPage = ref(1)
const rechargingAccount = ref<HolderAccountSummary | null>(null)
const rechargeOpen = ref(false)
const sheetDetailOpen = ref(false)
const selectedSheetId = ref<string | null>(null)
/** The ledger sheet link that opened the shared modal; focus returns here on close. */
const sheetTrigger = ref<HTMLElement | null>(null)

onMounted(() => {
	if (props.holderId !== null) {
		void store.selectHolder(props.holderId, props.holderName)
	}
})

watch(
	() => props.holderId,
	(newId) => {
		if (newId !== null) {
			void store.selectHolder(newId, props.holderName)
			accountPage.value = 1
		}
		if (newId === null) {
			closeSheetDetail()
		}
	}
)

watch(
	() => store.holderAccounts,
	() => {
		const first = store.holderAccounts[0]
		if (selectedAccountId.value === null && first) {
			selectAccount(first)
		}
	}
)

async function loadAccountPage(page: number): Promise<void> {
	accountPage.value = page
	await store.loadHolderAccounts(page)
}

function prevAccountPage(): void {
	if (store.holderAccountsPage <= 1) return
	void loadAccountPage(store.holderAccountsPage - 1)
}

function nextAccountPage(): void {
	if (store.holderAccountsPage * store.holderAccountsPageSize >= store.holderAccountsTotal) return
	void loadAccountPage(store.holderAccountsPage + 1)
}

function closeModal(): void {
	store.selectHolder(null)
	emit('close')
}

function selectAccount(account: HolderAccountSummary): void {
	store.selectAccount(account.id)
	selectedAccountId.value = account.id
}

function openSheetDetail(sheetId: string): void {
	const active = document.activeElement
	sheetTrigger.value = active instanceof HTMLElement ? active : null
	selectedSheetId.value = sheetId
	sheetDetailOpen.value = true
}

async function closeSheetDetail(): Promise<void> {
	const closedSheetId = selectedSheetId.value
	sheetDetailOpen.value = false
	selectedSheetId.value = null
	await nextTick()

	const savedTrigger = sheetTrigger.value
	sheetTrigger.value = null
	if (savedTrigger !== null && savedTrigger.isConnected) {
		savedTrigger.focus()
		return
	}
	if (closedSheetId === null) {
		return
	}
	const fallback = Array.from(
		document.querySelectorAll<HTMLElement>('[data-testid="ledger-sheet-link"]')
	).find((element) => element.dataset.sheetId === closedSheetId)
	fallback?.focus()
}

function beginRecharge(account: HolderAccountSummary): void {
	store.startRecharge(account, store.selectedHolderName)
	rechargingAccount.value = account
	rechargeOpen.value = true
}

async function onRechargeSuccess(): Promise<void> {
	await store.loadHolderAccounts()
	if (store.selectedAccountId !== null) {
		await store.loadLedger(1)
	}
}

const accountsGrid = computed(() => store.holderAccounts)

const closeLabel = computed(() => t('pettycash', 'common.close'))
</script>

<template>
	<Teleport to="body">
		<div
			v-if="modalOpen"
			class="holder-account-modal"
			data-testid="holder-account-modal"
		>
		<div
			class="holder-account-modal__scrim"
			data-testid="holder-account-modal-scrim"
			@click="closeModal"
		/>
		<div
			ref="dialogEl"
			class="holder-account-modal__dialog"
			role="dialog"
			aria-modal="true"
			tabindex="-1"
			data-testid="holder-account-modal-dialog"
			@keydown.esc="closeModal"
		>
			<header class="holder-account-modal__header">
				<div class="holder-account-modal__heading">
					<div class="holder-account-modal__avatar">
						{{ store.selectedHolderName?.slice(0, 1) || '?' }}
					</div>
					<div>
						<h2 class="holder-account-modal__title">
							{{ store.selectedHolderName }}
						</h2>
						<div class="holder-account-modal__sub">
							{{ t('pettycash', 'financeAccounts.userIdLabel', { id: store.selectedHolderUid }) }}
							<span class="holder-account-modal__dot"> · </span>
							{{ store.holderAccountsTotal }} {{ t('pettycash', 'financeAccounts.accountsLabel') }}
						</div>
					</div>
				</div>
				<button
					type="button"
					class="holder-account-modal__close"
					:aria-label="closeLabel"
					data-testid="holder-account-modal-close"
					@click="closeModal"
				>
					×
				</button>
			</header>

			<div class="holder-account-modal__body" data-testid="holder-account-list">
				<!-- Bounded account-card region: independent scroll, ~25-30% of modal height on desktop. -->
				<div class="holder-account-modal__account-region">
					<div class="holder-account-modal__section-head">
						<h3 class="holder-account-modal__section-title">
							{{ t('pettycash', 'financeAccounts.accounts') }}
						</h3>
					</div>

					<div v-if="store.holderAccountsLoading" class="holder-account-modal__state" data-testid="accounts-loading">
						{{ t('pettycash', 'common.loading') }}
					</div>

					<div class="holder-account-modal__accounts-grid" data-testid="accounts-table">
						<div
							v-for="account in accountsGrid"
							:key="account.id"
							class="holder-account-modal__account-card"
							:class="{ 'holder-account-modal__account-card--selected': selectedAccountId === account.id }"
							:aria-pressed="selectedAccountId === account.id"
							role="button"
							tabindex="0"
							:id="`account-${account.id}`"
							data-testid="account-card"
							@click="selectAccount(account)"
							@keydown.enter="selectAccount(account)"
						>
							<div class="holder-account-modal__card-top">
								<span class="holder-account-modal__currency-code" dir="ltr">
									{{ account.currency }}
								</span>
								<span
									v-if="currencyName(account.currency) !== account.currency"
									class="holder-account-modal__currency-name"
								>
									{{ currencyName(account.currency) }}
								</span>
								<span class="holder-account-modal__selected-mark">
									{{ selectedAccountId === account.id ? '✓' : '' }}
								</span>
							</div>
							<span class="holder-account-modal__card-balance">
								<BalanceAmount
									:balance="account.balance"
									:minor-unit="account.minorUnit"
									signed
								/>
							</span>
							<div class="holder-account-modal__card-actions">
								<span
									class="holder-account-modal__card-status"
									:class="account.active ? 'holder-account-modal__card-status--active' : 'holder-account-modal__card-status--inactive'"
								>
									{{ account.active ? t('pettycash', 'financeAccounts.status.active') : t('pettycash', 'financeAccounts.status.inactive') }}
								</span>
								<button
									v-if="account.active"
									class="holder-account-modal__card-recharge"
									data-testid="account-recharge"
									:disabled="store.rechargeStatus === 'submitting'"
									@click.stop="beginRecharge(account)"
								>
									{{ t('pettycash', 'financeAccounts.recharge') }}
								</button>
								<span
									v-else
									data-testid="account-recharge-disabled"
									class="holder-account-modal__card-recharge-disabled"
								>
									{{ t('pettycash', 'financeAccounts.rechargeDisabled') }}
								</span>
							</div>
						</div>
					</div>

					<div
						v-if="store.holderAccountsTotal > store.holderAccountsPageSize"
						class="holder-account-modal__account-pagination"
					>
						<button
							:disabled="store.holderAccountsPage <= 1"
							class="holder-account-modal__account-page-btn"
							@click="prevAccountPage"
						>
							{{ t('pettycash', 'common.previous') }}
						</button>
						<span class="holder-account-modal__account-page-indicator">
							{{ store.holderAccountsPage }} /
							{{
								Math.ceil(
									store.holderAccountsTotal / store.holderAccountsPageSize
								)
							}}
						</span>
						<button
							:disabled="store.holderAccountsPage * store.holderAccountsPageSize >=
								store.holderAccountsTotal"
							class="holder-account-modal__account-page-btn"
							@click="nextAccountPage"
						>
							{{ t('pettycash', 'common.next') }}
						</button>
					</div>
				</div>

				<!--
					The ledger stays mounted while the shared completed-sheet modal is open: its selected
					account, filters, pagination, and scroll position are the context the modal returns to.
				-->
				<AccountLedgerTable
					v-if="selectedAccountId !== null"
					:account-id="selectedAccountId"
					@open-sheet-detail="openSheetDetail"
				/>

				<CompletedSheetDetail
					v-if="sheetDetailOpen"
					:sheet-id="selectedSheetId"
					@close="closeSheetDetail"
				/>
			</div>
		</div>
	</div>

	<div class="holder-account-modal__recharge-layer" :style="{ pointerEvents: rechargeOpen ? 'auto' : 'none' }">
		<RechargeDialog
			v-if="rechargingAccount"
			v-model:open="rechargeOpen"
			:account="rechargingAccount"
			:holder-name="store.selectedHolderName"
			@update:open="(value: boolean) => {
				rechargeOpen = value
				if (!value) rechargingAccount = null
			}"
			@success="onRechargeSuccess"
		/>
		</div>
	</Teleport>
</template>

<style scoped>
.holder-account-modal {
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 24px;
	position: fixed;
	inset: 0;
	background: rgb(18 34 45 / 48%);
	z-index: var(--z-index-dialog, 10000);
	overscroll-behavior: contain;
}

.holder-account-modal__scrim {
	position: fixed;
	inset: 0;
	z-index: 0;
}

.holder-account-modal__dialog {
	width: min(1280px, 100%);
	height: min(900px, 94vh);
	z-index: 1;
	background: #fff;
	border-radius: 10px;
	box-shadow: 0 18px 60px rgb(20 39 52 / 22%);
	display: flex;
	flex-direction: column;
	overflow: hidden;
}

.holder-account-modal__header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 15px;
	padding: 17px 22px;
	border-bottom: 1px solid var(--color-border);
	background: #fff;
	flex-shrink: 0;
}

.holder-account-modal__heading {
	display: flex;
	align-items: center;
	gap: 12px;
	min-width: 0;
}

.holder-account-modal__avatar {
	width: 42px;
	height: 42px;
	display: grid;
	place-items: center;
	border-radius: 50%;
	background: #edf3f6;
	color: #35647d;
	font-weight: 750;
	font-size: 18px;
}

.holder-account-modal__title {
	font-size: 18px;
	margin: 0 0 3px;
	font-weight: 750;
}

.holder-account-modal__sub {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
}

.holder-account-modal__dot {
	margin: 0 2px;
}

.holder-account-modal__close {
	width: 35px;
	height: 35px;
	border: 1px solid var(--color-border);
	border-radius: 7px;
	background: #fff;
	color: #45525a;
	font-size: 20px;
	line-height: 1;
	cursor: pointer;
}

.holder-account-modal__close:hover {
	background-color: var(--color-background-hover);
}

.holder-account-modal__body {
	overflow: auto;
	padding: 18px 22px 25px;
	overscroll-behavior: contain;
	display: flex;
	flex-direction: column;
	gap: 16px;
	min-height: 0;
}

.holder-account-modal__section-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	margin: 0 0 12px;
}

.holder-account-modal__section-title {
	font-size: var(--font-size-floor);
	margin: 0;
	font-weight: 750;
}

.holder-account-modal__account-region {
	border: 1px solid var(--color-border);
	border-radius: 10px;
	overflow: hidden;
	display: flex;
	flex-direction: column;
	flex-shrink: 0;
	max-height: 280px;
}

.holder-account-modal__accounts-grid {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 6px;
	padding: 6px 8px 8px;
	overflow-y: auto;
}

.holder-account-modal__account-card {
	position: relative;
	min-width: 0;
	text-align: start;
	border: 1px solid var(--color-border);
	background: #fff;
	border-radius: 8px;
	padding: 6px 8px;
	color: var(--color-main-text);
	cursor: pointer;
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.holder-account-modal__account-card:hover {
	border-color: var(--color-border-strong);
}

.holder-account-modal__account-card--selected {
	border: 2px solid #0074ad;
	background: #eff8fc;
	padding: 5px 7px;
}

.holder-account-modal__card-top {
	display: flex;
	align-items: center;
	gap: 4px;
}

.holder-account-modal__currency-code {
	font-weight: 800;
	font-size: 12px;
}

.holder-account-modal__currency-name {
	font-size: 11px;
	color: var(--color-main-text-muted);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	max-width: 100px;
}


.holder-account-modal__selected-mark {
	margin-inline-start: auto;
	width: 14px;
	height: 14px;
	border-radius: 50%;
	border: 1px solid #b8c5cd;
	display: grid;
	place-items: center;
	font-size: 10px;
	flex-shrink: 0;
}

.holder-account-modal__account-card--selected .holder-account-modal__selected-mark {
	background: #0074ad;
	border-color: #0074ad;
	color: #fff;
}

.holder-account-modal__card-label {
	font-size: 10px;
	color: var(--color-main-text-muted);
}

.holder-account-modal__card-balance {
	font-size: 14px;
	font-weight: 800;
	line-height: 1.25;
	overflow-wrap: anywhere;
	margin: 0;
}

	.holder-account-modal__card-actions {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 8px;
	}

.holder-account-modal__card-status {
	font-size: 10px;
}

.holder-account-modal__card-status--active {
	color: #24734b;
}

.holder-account-modal__card-status--inactive {
	color: #69737b;
}

.holder-account-modal__card-recharge {
	font-size: 10px;
	padding: 4px 8px;
	border: 1px solid var(--color-border);
	border-radius: 4px;
	background: #fff;
	color: var(--color-main-text);
	cursor: pointer;
}

.holder-account-modal__card-recharge:disabled {
	opacity: 0.45;
	cursor: not-allowed;
}

.holder-account-modal__card-recharge-disabled {
	font-size: 10px;
	color: #a4aab0;
}

.holder-account-modal__account-pagination {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	margin-top: 10px;
	padding: 0 12px 12px;
	font-size: var(--font-size-floor);
	border-top: 1px solid var(--color-border);
}

.holder-account-modal__account-page-btn {
	padding: 4px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
	font-size: var(--font-size-floor);
}

.holder-account-modal__account-page-btn:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

	.holder-account-modal__account-page-indicator {
		color: var(--color-main-text-muted);
	}

	.holder-account-modal__recharge-layer {
		position: fixed;
		inset: 0;
		z-index: calc(var(--z-index-dialog, 10000) + 1);
		display: flex;
		align-items: center;
		justify-content: center;
		pointer-events: none;
	}

	@media (width <= 1000px) {
	.holder-account-modal__dialog {
		width: 100%;
		height: 100%;
		border-radius: 0;
	}

	.holder-account-modal__body {
		padding: 14px 12px 20px;
	}

	.holder-account-modal__accounts-grid {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.holder-account-modal__header {
		padding: 13px 14px;
	}
}

@media (width <= 680px) {
	.holder-account-modal {
		padding: 0;
	}

	.holder-account-modal__dialog {
		height: 100dvh;
		max-height: 100dvh;
		border-radius: 0;
		width: 100%;
	}

	.holder-account-modal__accounts-grid {
		display: flex;
		overflow: auto;
		padding: 2px 1px 7px;
		gap: 8px;
	}

	.holder-account-modal__account-card {
		min-width: 220px;
	}

	.holder-account-modal__header {
		padding: 13px 14px;
	}
}
</style>
