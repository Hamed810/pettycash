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
import type { Revision, TransactionDetail } from '@/types/api'

const props = withDefaults(defineProps<{
	transactionId?: string | null
	sheetTitle?: string | null
	/** Optional: parent-supplied transaction (avoids re-loading). */
	transaction?: TransactionDetail | null
	/** Optional: parent-supplied revisions (avoids re-loading). undefined means not supplied and must be fetched. */
	revisions?: Revision[]
	/** When true, the scrim is transparent so this modal can stack above an already-open parent modal. */
	transparentScrim?: boolean
	open?: boolean
}>(), {
	sheetTitle: null,
	revisions: undefined,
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
const transactionLoaded = ref(false)
const revisionsLoaded = ref(false)
let requestToken = 0

const transaction = computed<TransactionDetail | null>(() => props.transaction ?? localTransaction.value)
const revisions = computed<Revision[]>(() => {
	if (props.revisions !== undefined) return props.revisions
	return localRevisions.value
})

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
	return key ? t('pettycash', key) : transaction.value.status
})

const statusTone = computed<'success' | 'error' | 'warning' | 'info' | 'neutral'>(() => {
	const status = transaction.value?.status ?? ''
	if (status.includes('APPROVED')) return 'success'
	if (status.includes('REJECTED')) return 'error'
	if (status === 'AWAITING_PURCHASER_CORRECTION') return 'warning'
	if (status.startsWith('AWAITING_')) return 'info'
	return 'neutral'
})

async function loadData(): Promise<void> {
	const token = ++requestToken
	loading.value = true
	loadError.value = null
	try {
		if (!props.transactionId) {
			loadError.value = t('pettycash', 'transactions.transactionUnavailable')
			transactionLoaded.value = true
			revisionsLoaded.value = true
			return
		}
		const [detail, revs] = await Promise.all([
			fetchTransactionForReview(props.transactionId),
			fetchRevisions(props.transactionId)
		])
		if (token !== requestToken) return
		localTransaction.value = detail
		localRevisions.value = revs
		transactionLoaded.value = true
		revisionsLoaded.value = true
	} catch (err) {
		if (token !== requestToken) return
		loadError.value = err instanceof Error ? err.message : t('pettycash', 'common.loadFailed')
		transactionLoaded.value = true
		revisionsLoaded.value = true
	} finally {
		if (token === requestToken) loading.value = false
	}
}

const needsLoad = computed<boolean>(() => {
	const hasTransactionId = !!props.transactionId
	const hasTransaction = !!props.transaction
	const hasRevisions = props.revisions !== undefined
	if (!hasTransactionId || loading.value) return false
	const needTransaction = !hasTransaction && !transactionLoaded.value && localTransaction.value == null
	const needRevisions = !hasRevisions && !revisionsLoaded.value
	return needTransaction || needRevisions
})

watch(needsLoad, (shouldLoad) => {
	if (shouldLoad) void loadData()
}, { immediate: true })

watch(
	() => props.open,
	(isOpen) => {
		if (isOpen) {
			void nextTick(() => dialogRef.value?.focus())
		}
	}
)

watch(() => props.transactionId, (newId, oldId) => {
	if (newId === oldId) return
	localTransaction.value = null
	localRevisions.value = []
	transactionLoaded.value = false
	revisionsLoaded.value = false
	loadError.value = null
})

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
			<div class="transaction-details-modal__scrim" data-test="transaction-details-modal-scrim" @click.stop="close" :style="{ opacity: props.transparentScrim ? 0.05 : 1, backgroundColor: props.transparentScrim ? 'var(--color-main-text)' : undefined }" />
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
				<div class="transaction-details-modal__header-top">
					<div class="transaction-details-modal__eyebrow">
						<span v-if="transaction?.id" class="transaction-details-modal__eyebrow-id" data-test="eyebrow-transaction-id">
							{{ transaction.id }}
						</span>
						<NcChip no-close class="transaction-details-modal__eyebrow-status" :class="`transaction-details-modal__eyebrow-status--${statusTone}`" data-test="eyebrow-status-chip">
							{{ statusLabel ?? t('pettycash', 'common.notProvided') }}
						</NcChip>
					</div>
					<NcButton
						variant="tertiary"
						:aria-label="t('pettycash', 'common.close')"
						data-test="close-transaction-details-modal"
						@click.stop="close"
					>
						<NcIconSvgWrapper :path="mdiClose" :size="20" />
					</NcButton>
				</div>
				<div class="transaction-details-modal__hero">
					<div class="transaction-details-modal__hero-lead">
						<h1 :id="modalTitleId" class="transaction-details-modal__title" data-test="transaction-details-modal-title">
							{{ transaction?.activeRevision?.description ?? t('pettycash', 'transactions.surfaceTitle') }}
						</h1>
						<div class="transaction-details-modal__hero-sheet" data-test="hero-associated-sheet">
							{{ t('pettycash', 'transactions.associatedSheet') }}: <strong>{{ sheetTitle ?? transaction?.sheetTitle ?? t('pettycash', 'common.notProvided') }}</strong>
						</div>
					</div>
					<div class="transaction-details-modal__hero-amount">
						<div class="transaction-details-modal__hero-amount-label" data-test="hero-amount-label">{{ t('pettycash', 'transactions.currentAmount') }}</div>
						<strong class="transaction-details-modal__hero-amount-value" data-test="hero-amount-value">{{ headerAmount ? formatMoney(headerAmount.amount) : t('pettycash', 'common.notProvided') }}</strong>
					</div>
				</div>
				<div class="transaction-details-modal__meta">
					<NcChip no-close class="transaction-details-modal__meta-chip" data-test="meta-active-revision-chip">
						{{ t('pettycash', 'transactions.activeRevision') }} {{ transaction?.activeRevision?.number ?? t('pettycash', 'common.notProvided') }}
					</NcChip>
					<NcChip no-close class="transaction-details-modal__meta-chip" data-test="meta-return-events-chip">
						{{ returnEventCount }} {{ t('pettycash', 'transactions.completedReturnEvents') }}
					</NcChip>
				</div>
			</header>

			<nav class="transaction-details-modal__tabs" data-test="transaction-details-modal-tabs" role="tablist" :aria-label="t('pettycash', 'transactions.tabsLabel')">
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

			<div class="transaction-details-modal__body" data-test="transaction-details-modal-body">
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
						:revisions="revisions"
					/>
					<TransactionRevisionHistoryTab
						v-else
						:transaction="transaction"
						:revisions="revisions"
					/>
				</template>
			</div>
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
	padding: 1.25rem;
	font-size: var(--font-size-floor);
}

.transaction-details-modal__scrim {
	position: absolute;
	inset: 0;
		background-color: var(--pettycash-scrim, color-mix(in srgb, var(--color-main-text) 55%, transparent));
}

.transaction-details-modal__dialog {
	position: relative;
	inline-size: min(1040px, 100%);
	block-size: min(790px, 100%);
	max-block-size: 100%;
	overflow: hidden;
	display: flex;
	flex-direction: column;
	border-radius: 16px;
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 8px 40px var(--color-box-shadow);
	border: 1px solid var(--color-border);
}

.transaction-details-modal__header {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
	flex: none;
	padding: 0.875rem 1.75rem 0.75rem;
	margin: 0;
	background-color: var(--color-main-background);
}

.transaction-details-modal__header-top {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	width: 100%;
	gap: 1rem;
}

.transaction-details-modal__eyebrow {
	display: flex;
	align-items: center;
	gap: 0.75rem;
}

.transaction-details-modal__eyebrow-id {
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
}

.transaction-details-modal__eyebrow-status {
	font-size: var(--font-size-floor);
	font-weight: 650;
	border-color: transparent;
}

.transaction-details-modal__eyebrow-status--success {
	color: var(--color-success-text, var(--color-success));
	background-color: color-mix(in srgb, var(--color-success) 14%, transparent);
}

.transaction-details-modal__eyebrow-status--error {
	color: var(--color-error);
	background-color: color-mix(in srgb, var(--color-error) 12%, transparent);
}

.transaction-details-modal__eyebrow-status--warning {
	color: var(--color-warning-text, var(--color-warning));
	background-color: color-mix(in srgb, var(--color-warning) 14%, transparent);
}

.transaction-details-modal__eyebrow-status--info {
	color: var(--color-primary-element);
	background-color: color-mix(in srgb, var(--color-primary-element) 12%, transparent);
}

.transaction-details-modal__eyebrow-status--neutral {
	color: var(--color-text-maxcontrast);
	background-color: var(--color-background-hover);
}

.transaction-details-modal__hero {
	display: flex;
	align-items: flex-end;
	justify-content: space-between;
	gap: 1.125rem;
	margin-block-start: 0.125rem;
}

.transaction-details-modal__hero-lead {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	flex: 1;
	min-inline-size: 0;
}

.transaction-details-modal__title {
	margin: 0;
	font-size: 1.5625rem;
	line-height: 1.35;
	font-weight: 720;
	letter-spacing: -0.025em;
	color: var(--color-main-text);
	overflow-wrap: anywhere;
}

.transaction-details-modal__hero-sheet {
	font-size: 0.8125rem;
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
}

.transaction-details-modal__hero-sheet strong {
	font-weight: 600;
	color: var(--color-main-text);
}

.transaction-details-modal__hero-amount {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 0.1rem;
	text-align: end;
	white-space: nowrap;
}

.transaction-details-modal__hero-amount-label {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.transaction-details-modal__hero-amount-value {
	font-size: 1.75rem;
	line-height: 1.3;
	font-weight: 700;
	color: var(--color-main-text);
	font-variant-numeric: tabular-nums;
	letter-spacing: -0.03em;
}

.transaction-details-modal__hero-amount-currency {
	font-size: var(--font-size-floor);
	color: var(--color-main-text);
}

.transaction-details-modal__meta {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	margin-block-start: 0.5rem;
	flex-wrap: wrap;
}

.transaction-details-modal__meta-chip {
	font-size: var(--font-size-floor);
	font-weight: 650;
}

.transaction-details-modal__meta-chip:first-child {
	color: var(--color-primary-element);
	background-color: color-mix(in srgb, var(--color-primary-element) 12%, transparent);
}

.transaction-details-modal__meta-chip:last-child {
	background-color: var(--color-background-hover);
}

.transaction-details-modal__tabs {
	display: flex;
	gap: 1.5rem;
	padding-inline: 1.75rem;
	border-block-end: 1px solid var(--color-border);
	margin: 0;
	flex: none;
}

.transaction-details-modal__tab {
	padding: 0.75rem 0 0.625rem;
	min-block-size: 2.875rem;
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

.transaction-details-modal__body {
	overflow: auto;
	overscroll-behavior: contain;
	flex: 1;
	min-block-size: 0;
	padding: 1.25rem 1.75rem 1.5rem;
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.transaction-details-modal__state {
	margin-block: 1rem;
	color: var(--color-text-maxcontrast);
	text-align: center;
}

.transaction-details-modal__state p {
	margin: 0 0 0.75rem;
}

@media (width <= 700px) {
	.transaction-details-modal {
		padding: 0.5rem;
	}

	.transaction-details-modal__dialog {
		inline-size: 100%;
		block-size: 100%;
		max-block-size: 100%;
		border-radius: 12px;
	}

	.transaction-details-modal__header {
		padding: 0.75rem 0.9375rem;
	}

	.transaction-details-modal__hero {
		align-items: flex-start;
		gap: 0.625rem;
	}

	.transaction-details-modal__hero-amount {
		align-items: flex-end;
		text-align: end;
	}

	.transaction-details-modal__title {
		font-size: 1.1875rem;
	}

	.transaction-details-modal__hero-amount-value {
		font-size: 1.375rem;
	}

	.transaction-details-modal__hero-sheet {
		font-size: var(--font-size-floor);
	}

	.transaction-details-modal__body {
		padding: 0.9375rem;
	}

	.transaction-details-modal__tabs {
		gap: 1rem;
		padding-inline: 0.9375rem;
	}

	.transaction-details-modal__tab {
		font-size: 0.75rem;
		padding-block: 0.5625rem;
		min-block-size: 2.625rem;
	}
}

@media (width <= 380px) {
	.transaction-details-modal__header {
		padding: 0.625rem;
	}

	.transaction-details-modal__tabs {
		padding-inline: 0.625rem;
	}

	.transaction-details-modal__body {
		padding: 0.75rem;
	}
}
</style>
