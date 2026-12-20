<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch, useTemplateRef } from 'vue'
import { t } from '@nextcloud/l10n'
import { NcButton, NcChip, NcIconSvgWrapper } from '@nextcloud/vue'
import { mdiClose } from '@mdi/js'
import { direction } from '@/utils/direction'
import { formatMoney } from '@/utils/money'
import TransactionInformationTab from '@/components/transactions/TransactionInformationTab.vue'
import TransactionRevisionHistoryTab from '@/components/transactions/TransactionRevisionHistoryTab.vue'
import { fetchRevisions, fetchTransactionForReview } from '@/services/reviewsApi'
import type { Decision, Revision, TransactionDetail } from '@/types/api'

const props = withDefaults(defineProps<{
	transactionId?: string | null
	sheetTitle?: string | null
	/** Optional: parent-supplied transaction (avoids re-loading). */
	transaction?: TransactionDetail | null
	/** Optional: parent-supplied revisions (avoids re-loading). */
	revisions?: Revision[]
	/** When true, the scrim is transparent so this modal can stack above an already-open parent modal. */
	transparentScrim?: boolean
	open?: boolean
}>(), {
	sheetTitle: null,
	revisions: () => [] as Revision[],
	transparentScrim: false,
	open: true
})

const emit = defineEmits<{
    (e: 'close'): void
    (e: 'update:open', value: boolean): void
}>()

const dialogRef = useTemplateRef<HTMLElement>('dialogRef')
const modalTitleId = 'transaction-details-modal-title'
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

const activeTab = ref<'information' | 'revisions'>('information')

const localTransaction = ref<TransactionDetail | null>(null)
const localRevisions = ref<Revision[]>([])
const loading = ref(false)
const loadError = ref<string | null>(null)

const transaction = computed<TransactionDetail | null>(() => props.transaction ?? localTransaction.value)
const revisions = computed<Revision[]>(() => props.revisions ?? localRevisions.value)

const returnEventCount = computed<number>(() => {
	if (!transaction.value) return 0
	// Completed return events: one per RETURN decision (each return records exactly one).
	return (transaction.value.decisions ?? []).filter((d) => d.decision === 'RETURN').length
})

const statusLabelKeys: Record<string, string> = {
	DRAFT: 'reviews.status.draft',
	AWAITING_COST_CENTER_REVIEW: 'reviews.status.awaitingCostCenterReview',
	COST_CENTER_APPROVED: 'reviews.status.costCenterApproved',
	COST_CENTER_REJECTED: 'reviews.status.costCenterRejected',
	AWAITING_SENIOR_REVIEW: 'reviews.status.awaitingSeniorReview',
	SENIOR_APPROVED: 'reviews.status.seniorApproved',
	SENIOR_REJECTED: 'reviews.status.seniorRejected',
	AWAITING_FINANCE_REVIEW: 'reviews.status.awaitingFinanceReview',
	AWAITING_PURCHASER_CORRECTION: 'reviews.status.awaitingPurchaserCorrection',
	COMPLETED_APPROVED: 'reviews.status.completedApproved',
	COMPLETED_REJECTED: 'reviews.status.completedRejected'
}

const statusLabel = computed<string | null>(() => {
	if (!transaction.value) return null
	const key = statusLabelKeys[transaction.value.status]
	return key ?? transaction.value.status
})

async function loadData(): Promise<void> {
	loading.value = true
	loadError.value = null
	try {
		if (!props.transactionId) {
			loadError.value = t('pettycash', 'transactions.transactionUnavailable')
			return
		}
		const [detail, revs] = await Promise.all([
			fetchTransactionForReview(props.transactionId),
			fetchRevisions(props.transactionId)
		])
		localTransaction.value = detail
		localRevisions.value = revs
	} catch (err) {
		loadError.value = err instanceof Error ? err.message : t('pettycash', 'common.loadFailed')
	} finally {
		loading.value = false
	}
}

const needsLoad = computed<boolean>(() => {
    const hasTransactionId = !!props.transactionId
    const hasTransaction = !!props.transaction
    return !hasTransaction && hasTransactionId && !localTransaction.value && !loading.value
})

watch(needsLoad, (shouldLoad) => {
	if (shouldLoad) void loadData()
})

watch(
	() => props.open,
	(isOpen) => {
		if (isOpen) {
			void nextTick(() => dialogRef.value?.focus())
		}
	}
)

onMounted(() => {
	if (needsLoad.value) void loadData()
	void nextTick(() => dialogRef.value?.focus())
})

function onKeydown(event: KeyboardEvent): void {
	if (event.key === 'Escape') {
		event.preventDefault()
		event.stopPropagation()
		emit('close')
		return
	}
	if (event.key !== 'Tab' || !dialogRef.value) return
	const nodes = Array.from(dialogRef.value.querySelectorAll<HTMLElement>(FOCUSABLE))
		.filter((element) => {
			let node: HTMLElement | null = element
			while (node) {
				const style = window.getComputedStyle(node)
				if (style.display === 'none' || style.visibility === 'hidden') return false
				node = node.parentElement
			}
			return true
		})
	if (nodes.length === 0) return
	const first = nodes[0] as HTMLElement
	const last = nodes[nodes.length - 1] as HTMLElement
	if (event.shiftKey && document.activeElement === first) {
		event.preventDefault()
		last.focus()
	} else if (!event.shiftKey && document.activeElement === last) {
		event.preventDefault()
		first.focus()
	}
}

function close(): void {
	emit('close')
	emit('update:open', false)
}

function setTab(tab: 'information' | 'revisions'): void {
	activeTab.value = tab
}

const headerAmount = computed(() => {
	if (!transaction.value) return null
	const rev = transaction.value.activeRevision
	return rev ? { amount: rev.amount, currency: rev.amount.currency } : null
})

const historicalRevisionCount = computed<number>(() => {
	return revisions.value.filter((r) => !r.active).length
})
</script>

<template>
	<Teleport to="body">
		<div v-if="props.open" class="transaction-details-modal" :dir="direction" data-test="transaction-details-modal">
			<div class="transaction-details-modal__scrim" data-test="transaction-details-modal-scrim" @click.stop="close" :style="{ opacity: props.transparentScrim ? 0.05 : 1, backgroundColor: props.transparentScrim ? 'black' : undefined }" />
		<section
			ref="dialogRef"
			class="transaction-details-modal__dialog"
			role="dialog"
			aria-modal="true"
			:aria-labelledby="modalTitleId"
			tabindex="-1"
			data-test="transaction-details-modal__dialog"
			@keydown="onKeydown"
			autofocus
		>
			<header class="transaction-details-modal__header">
				<div class="transaction-details-modal__identity">
					<h2 :id="modalTitleId" class="transaction-details-modal__title" data-test="transaction-details-modal-title">
						{{ sheetTitle ?? t('pettycash', 'transactions.surfaceTitle') }}
					</h2>
					<span v-if="transaction?.id" class="transaction-details-modal__id" data-test="transaction-details-modal-id">
						{{ transaction.id }}
					</span>
				</div>
				<div class="transaction-details-modal__header-actions">
					<NcButton
						variant="tertiary"
						:aria-label="t('pettycash', 'common.close')"
						data-test="close-transaction-details-modal"
						@click.stop="close"
					>
						<NcIconSvgWrapper :path="mdiClose" :size="20" />
					</NcButton>
				</div>
			</header>

			<div class="transaction-details-modal__summary" data-test="transaction-details-modal-summary">
				<div class="transaction-details-modal__summary-item" data-test="summary-transaction-title">
					<strong>{{ t('pettycash', 'transactions.transactionTitle') }}</strong>
					<span>{{ sheetTitle ?? t('pettycash', 'common.notProvided') }}</span>
				</div>
				<div class="transaction-details-modal__summary-item" data-test="summary-associated-sheet">
					<strong>{{ t('pettycash', 'transactions.associatedSheet') }}</strong>
					<span>{{ sheetTitle ?? t('pettycash', 'common.notProvided') }}</span>
				</div>
				<div class="transaction-details-modal__summary-item" data-test="summary-current-status">
					<strong>{{ t('pettycash', 'transactions.currentStatus') }}</strong>
					<NcChip no-close data-test="summary-current-status-chip">
						{{ statusLabel ?? t('pettycash', 'common.notProvided') }}
					</NcChip>
				</div>
				<div class="transaction-details-modal__summary-item" data-test="summary-current-amount">
					<strong>{{ t('pettycash', 'transactions.currentAmount') }}</strong>
					<span>{{ headerAmount ? formatMoney(headerAmount.amount) : t('pettycash', 'common.notProvided') }}</span>
				</div>
				<div class="transaction-details-modal__summary-item" data-test="summary-active-revision">
					<strong>{{ t('pettycash', 'transactions.activeRevisionNumber') }}</strong>
					<span>{{ transaction?.activeRevision?.number ?? t('pettycash', 'common.notProvided') }}</span>
				</div>
				<div class="transaction-details-modal__summary-item" data-test="summary-return-events">
					<strong>{{ t('pettycash', 'transactions.completedReturnEvents') }}</strong>
					<span data-test="summary-return-events-count">{{ returnEventCount }}</span>
				</div>
			</div>

			<nav class="transaction-details-modal__tabs" data-test="transaction-details-modal-tabs" role="tablist" aria-label="{{ t('pettycash', 'transactions.tabsLabel') }}">
				<button
					type="button"
					role="tab"
					:aria-selected="activeTab === 'information'"
					:class="[ 'transaction-details-modal__tab', { active: activeTab === 'information' } ]"
					data-test="tab-transaction-information"
					@click="setTab('information')"
				>
					{{ t('pettycash', 'transactions.transactionInformation') }}
				</button>
				<button
					type="button"
					role="tab"
					:aria-selected="activeTab === 'revisions'"
					:class="[ 'transaction-details-modal__tab', { active: activeTab === 'revisions' } ]"
					data-test="tab-previous-versions"
					@click="setTab('revisions')"
				>
					{{ t('pettycash', 'transactions.previousVersions') }}
					<span v-if="historicalRevisionCount > 0" class="transaction-details-modal__tab-count" data-test="tab-previous-versions-count">
						({{ historicalRevisionCount }})
					</span>
				</button>
			</nav>

			<div v-if="loading" class="transaction-details-modal__state" data-test="transaction-details-modal-loading">
				{{ t('pettycash', 'common.loading') }}
			</div>

			<div v-else-if="loadError" class="transaction-details-modal__state" role="alert" data-test="transaction-details-modal-error">
				<p>{{ loadError }}</p>
				<NcButton variant="secondary" data-test="transaction-details-modal-retry" @click="loadData">
					{{ t('pettycash', 'common.retry') }}
				</NcButton>
			</div>

			<div v-else-if="!transaction" class="transaction-details-modal__state" data-test="transaction-details-modal-unavailable">
				<p>{{ t('pettycash', 'transactions.transactionUnavailable') }}</p>
			</div>

			<template v-else>
				<TransactionInformationTab
					v-if="activeTab === 'information'"
					:transaction="transaction"
				/>
				<TransactionRevisionHistoryTab
					v-else
					:transaction="transaction"
					:revisions="revisions"
				/>
			</template>
		</section>
		</div>
	</Teleport>
</template>

<style scoped>
.transaction-details-modal {
	position: fixed;
	inset-block: var(--header-height, 50px) 0;
	inset-inline: 0;
	z-index: calc(var(--z-index-dialog, 10000) + 10);
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 1rem;
	font-size: var(--font-size-floor);
}

.transaction-details-modal__scrim {
	position: absolute;
	inset: 0;
	background-color: var(--pettycash-scrim, color-mix(in srgb, black 55%, transparent));
}

.transaction-details-modal__dialog {
	position: relative;
	inline-size: min(100%, 72rem);
	max-block-size: 92vh;
	overflow: clip auto;
	padding: 1.5rem;
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 8px 40px var(--color-box-shadow);
}

.transaction-details-modal__header {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	justify-content: space-between;
	gap: 1rem;
	margin-block-end: 1rem;
}

.transaction-details-modal__identity {
	display: flex;
	flex-direction: column;
	gap: 0.2rem;
	min-inline-size: 0;
}

.transaction-details-modal__title {
	margin: 0;
	font-size: var(--font-size-section);
}

.transaction-details-modal__id,
.transaction-details-modal__muted {
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
}

.transaction-details-modal__header-actions {
	display: flex;
	align-items: center;
	gap: 0.5rem;
}

.transaction-details-modal__summary {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
	gap: 0.75rem 1rem;
	margin-block-end: 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 1rem;
	background-color: var(--color-background-hover);
}

.transaction-details-modal__summary-item {
	display: flex;
	flex-direction: column;
	gap: 0.2rem;
}

.transaction-details-modal__summary-item strong {
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
}

.transaction-details-modal__summary-item span {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
}

.transaction-details-modal__tabs {
	display: flex;
	gap: 0;
	border-block-end: 1px solid var(--color-border);
	margin-block-end: 1rem;
}

.transaction-details-modal__tab {
	padding: 0.75rem 1rem;
	border: none;
	border-block-end: 3px solid transparent;
	background-color: transparent;
	color: var(--color-text-maxcontrast);
	font-family: inherit;
	font-size: var(--font-size-floor);
	font-weight: 500;
	cursor: pointer;
}

.transaction-details-modal__tab.active {
	border-block-end-color: var(--color-primary-element);
	color: var(--color-primary-element);
	font-weight: 600;
}

.transaction-details-modal__tab-count {
	font-size: var(--font-size-floor);
	font-weight: 400;
	color: var(--color-text-maxcontrast);
	margin-inline-start: 0.5rem;
}

.transaction-details-modal__state {
	margin-block: 1rem;
	color: var(--color-text-maxcontrast);
	text-align: center;
}

.transaction-details-modal__state p {
	margin: 0 0 0.75rem;
}

@media (width <= 640px) {
	.transaction-details-modal {
		padding: 0;
	}

	.transaction-details-modal__dialog {
		inline-size: 100%;
		block-size: 100%;
		max-block-size: 100%;
		border-radius: 0;
	}

	.transaction-details-modal__summary {
		grid-template-columns: 1fr;
		gap: 0.5rem;
		padding: 0.75rem;
	}

	.transaction-details-modal__tabs {
		flex-wrap: wrap;
	}

	.transaction-details-modal__tab {
		flex: 1;
		text-align: center;
	}
}
</style>