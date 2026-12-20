<template>
	<div class="queue-view" :dir="direction" data-testid="finance-queue">
		<nav class="breadcrumbs" :aria-label="t('pettycash', 'common.breadcrumbs')">
			<ol class="breadcrumbs__list">
				<li class="breadcrumbs__item">
					<RouterLink :to="{ name: 'dashboard' }">{{ t('pettycash', 'navigation.dashboard') }}</RouterLink>
				</li>
				<li class="breadcrumbs__item" aria-current="page">{{ t('pettycash', 'reviews.financeQueue') }}</li>
			</ol>
		</nav>

		<header class="queue-header">
			<div class="queue-header__intro">
				<p class="queue-header__eyebrow">{{ t('pettycash', 'reviews.sheetQueue.eyebrow') }}</p>
				<h2 class="queue-header__title">{{ t('pettycash', 'reviews.sheetQueue.title') }}</h2>
			</div>
			<div class="queue-header__aside">
				<NcButton :disabled="loading" data-testid="refresh-btn" @click="refresh">
					<template #icon>
						<NcIconSvgWrapper :path="mdiRefresh" />
					</template>
					{{ t('pettycash', 'common.refresh') }}
				</NcButton>
			</div>
		</header>

		<div v-if="loading" class="queue-state" data-testid="loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="queue-state" data-testid="error">
			<NcIconSvgWrapper :path="mdiAlertCircle" :size="44" class="queue-state__icon--error" />
			<p>{{ t('pettycash', error.startsWith('pettycash.') ? error.slice(10) : error) }}</p>
			<NcButton data-testid="retry-btn" @click="refresh">
				{{ t('pettycash', 'common.retry') }}
			</NcButton>
		</div>

		<!--
			Grouping completeness (FR-009-007/FR-009-008): a partial finance set is never presented
			as complete Cost Sheet rows. An honest unavailable state with retry renders instead.
		-->
		<div v-else-if="!completeness.complete" class="queue-state queue-state--unavailable" data-testid="grouping-unavailable">
			<NcIconSvgWrapper :path="mdiAlertCircle" :size="44" class="queue-state__icon--warning" />
			<h3>{{ t('pettycash', 'reviews.financeSheet.unavailable.title') }}</h3>
			<p class="queue-state__message">{{ t('pettycash', 'reviews.financeSheet.unavailable.body') }}</p>
			<NcButton data-testid="retry-btn" @click="refresh">
				{{ t('pettycash', 'reviews.financeSheet.unavailable.action') }}
			</NcButton>
		</div>

		<template v-else>
			<div v-if="visibleSheets.length === 0" data-testid="empty-queue">
				<NcEmptyContent
					:name="t('pettycash', 'reviews.financeSheet.empty.title')"
					:description="t('pettycash', 'reviews.financeSheet.empty.body')"
				/>
			</div>

			<template v-else>
			<div class="summary" data-testid="finance-stats">
				<article class="stat" data-testid="stat-sheets">
					<div class="stat__top">
						<span class="stat__label">
							{{ t('pettycash', 'reviews.sheetQueue.stats.sheets') }}
						</span>
						<span class="stat__icon stat__icon--primary" aria-hidden="true">
							<NcIconSvgWrapper :path="mdiFileDocumentOutline" :size="20" />
						</span>
					</div>
					<strong class="stat__value">{{ formatNumber(awaitingSheetCount) }}</strong>
					<span class="stat__hint stat__hint--accent">
						{{ t('pettycash', 'reviews.sheetQueue.stats.sheetsHint', { count: formatNumber(awaitingTransactionCount) }) }}
					</span>
				</article>
				<article class="stat" data-testid="stat-transactions">
					<div class="stat__top">
						<span class="stat__label">
							{{ t('pettycash', 'reviews.sheetQueue.stats.transactions') }}
						</span>
						<span class="stat__icon stat__icon--review" aria-hidden="true">
							<NcIconSvgWrapper :path="mdiClipboardCheckOutline" :size="20" />
						</span>
					</div>
					<strong class="stat__value">{{ formatNumber(awaitingTransactionCount) }}</strong>
					<span class="stat__hint">{{ t('pettycash', 'reviews.sheetQueue.stats.transactionsHint') }}</span>
				</article>
			</div>

				<div class="senior-queue-toolbar" data-testid="senior-queue-toolbar">
				<div class="senior-queue-search" data-testid="senior-queue-search-field">
					<input
						type="search"
						class="senior-queue-search__input"
						:value="sheetSearchQuery"
						:placeholder="t('pettycash', 'reviews.financeSheet.searchPlaceholder')"
						:aria-label="t('pettycash', 'reviews.financeSheet.searchLabel')"
						data-testid="finance-queue-search-field"
						@input="onSheetSearchInput"
					>
					<NcButton
						v-if="sheetSearchQuery !== ''"
						variant="tertiary"
						size="small"
						data-testid="finance-queue-search-clear"
						@click="clearSheetSearch"
					>
						{{ t('pettycash', 'common.clear') }}
					</NcButton>
				</div>

					<div
						class="senior-queue-tabs"
						role="group"
						:aria-label="t('pettycash', 'reviews.sheetQueue.tabsLabel')"
						data-testid="senior-queue-tabs"
					>
						<button
							v-for="tab in QUEUE_TABS"
							:key="tab.value"
							type="button"
							class="senior-queue-tabs__tab"
							:class="{ 'senior-queue-tabs__tab--active': sheetStatusTab === tab.value }"
							:data-testid="`finance-queue-tab-${tab.value}`"
							@click="setQueueTab(tab.value)"
						>
							{{ t('pettycash', tab.labelKey) }}
						</button>
					</div>
				</div>

				<div v-if="visibleSheets.length === 0" class="sheet-queue-no-results" data-testid="finance-queue-no-results">
					{{ t('pettycash', 'reviews.sheetQueue.noResults') }}
				</div>

				<div v-else class="sheet-panel" data-testid="finance-sheet-queue">
				<ResponsiveTable
					:columns="sheetColumns()"
					:rows="visibleSheets"
					:cell="sheetCell"
					:row-key="sheetRowKey"
					:caption="queueCaption"
					:sort="sheetSort"
					:on-sort="setSheetSort"
					test-id="finance-sheet-table"
					test-id-prefix="finance-queue"
					:row-test-id="sheetRowTestId"
					:card-row-test-id="sheetCardRowTestId"
					surface
				/>
				</div>
			</template>
		</template>

		<!--
			The shared Sheet Details Modal (UXC-5-01) over the still-mounted queue: Finance identity,
			tabs and overlays arrive through the adapter and slots, and the shell owns the canonical
			structure, focus lifecycle and single-overlay rules. The queue is never navigated away from.
		-->
		<SheetDetailsModal
			:open="openSheetItem !== null"
			:adapter="financeAdapter"
			@close="closeSheetModal"
		>
			<!--
				Option A: the flat finance queue carries no sheet title, purchaser or submission date.
				The shell renders the honest unavailable title from `identity.title = null`; this slot
				keeps the reference and the explicit owner-unavailable state the Finance surface has
				always shown — nothing is fabricated.
			-->
			<template #identity-meta>
				<CompactIdentifier :value="openSheetItem?.id ?? ''" class="finance-identity__reference" data-testid="sheet-details-modal-reference" />
				<span v-if="openSheetItem?.ownerDisplayName" class="finance-identity__dot" aria-hidden="true">&#183;</span>
				<span v-if="openSheetItem?.ownerDisplayName" data-testid="sheet-details-modal-owner">{{ openSheetItem.ownerDisplayName }}</span>
				<span v-else data-testid="sheet-details-modal-owner">{{ t('pettycash', 'reviews.financeSheet.modal.ownerUnavailable') }}</span>
			</template>

			<template #tab-transactions="{ activeFilter }">
				<div v-if="reviewLoading" class="finance-review-state" data-testid="sheet-details-modal-loading">
					<NcLoadingIcon :size="44" />
					<p>{{ t('pettycash', 'reviews.financeSheet.modal.loading') }}</p>
				</div>

				<!-- A refusal, an absence and a failure stay distinct; the retry re-runs the bounded prefetch. -->
				<div v-else-if="reviewUnavailable" class="finance-review-state" data-testid="sheet-details-modal-unavailable">
					<h4>{{ t('pettycash', 'reviews.financeSheet.modal.unavailableTitle') }}</h4>
					<p>{{ t('pettycash', 'reviews.financeSheet.modal.unavailableBody') }}</p>
					<NcButton data-testid="sheet-details-modal-retry" @click="retryReview">
						{{ t('pettycash', 'common.retry') }}
					</NcButton>
				</div>

				<NcEmptyContent
					v-else-if="entries.length === 0"
					:name="t('pettycash', 'reviews.financeSheet.modal.emptyTransactions')"
					data-testid="sheet-details-modal-no-transactions"
				/>

			<template v-else>
				<p class="finance-review-count" data-testid="sheet-details-modal-transaction-count">
					{{ t('pettycash', 'reviews.seniorSheet.filter.count', { count: formatNumber(filteredEntries(activeFilter).length) }) }}
				</p>
				<ul class="finance-transactions" data-testid="transaction-review-cards">
					<li
						v-for="entry in filteredEntries(activeFilter)"
						:key="entry.id"
						:data-testid="`sheet-transaction-${entry.id}`"
					>
							<!--
								The shared compact review card (UXC-5-02, v2 interaction per UXC-V2-11): summary
								fields, transaction-scoped evidence summary, stage-separated previous-decision
								indicators, always-visible decide bar, and the title that toggles this card's
								Inline Expanded Transaction in place — no second overlay, no route change. Decide
								actions come only from the server's `allowedActions`; a transaction Finance
								already decided keeps no decide bar. The expansion data comes from the same
								guarded per-transaction detail read.
							-->
							<TransactionReviewCard
								:transaction="entry"
								:evidence="transactionEvidence(entry.id)"
								:stage-decisions="stageDecisionsFor(entry)"
								:allowed-actions="allowedActionsFor(entry.id)"
								:busy="submittingTransactionId === entry.id"
								:show-actions="!financeCardDecided(entry)"
								@open-details="(transactionId) => openTransactionDetailModal(transactionId)"
								@open-preview="(evidenceId) => openPreviewFromCard(entry, evidenceId)"
								@decide="(kind) => openConfirmForTransaction(entry.id, kind)"
							/>
						</li>
					</ul>
				</template>
			</template>

			<!--
				Approvals (UXC-7-01): the sheet-level aggregate surface — the server's whole-sheet
				approved totals per workflow stage, consumed authoritatively from the queue-provided
				aggregate (UXC-7F-05). Per-transaction decision history stays in each transaction's
				Previous Decisions section inside the inline expansion only.
			-->
			<template #tab-approvals>
				<SheetApprovalsSummary :stages="approvalsStages" />
			</template>

			<template #tab-overview>
				<dl class="finance-overview" data-testid="finance-tab-overview">
					<div class="finance-overview__item">
						<dt>{{ t('pettycash', 'reviews.financeSheet.reference') }}</dt>
						<dd><CompactIdentifier :value="openSheetItem?.id ?? ''" /></dd>
					</div>
					<div class="finance-overview__item">
						<dt>{{ t('pettycash', 'reviews.financeSheet.pendingCount') }}</dt>
						<dd data-testid="finance-overview-transaction-count">{{ formatNumber(openSheetItem?.financePendingCount ?? 0) }}</dd>
					</div>
					<div class="finance-overview__item">
						<dt>{{ t('pettycash', 'reviews.amount') }}</dt>
						<dd data-testid="finance-overview-totals">
							<span
								v-for="total in openSheetItem?.submittedTotal ? [openSheetItem.submittedTotal] : []"
								:key="`${total.currency}-${total.minorUnit}`"
								class="finance-overview__money"
							>
								<bdi>{{ formatMoney(total) }}</bdi>
							</span>
						</dd>
					</div>
					<div class="finance-overview__item">
						<dt>{{ t('pettycash', 'reviews.financeSheet.latestActivity') }}</dt>
						<dd>
							{{ openSheetItem?.latestActivityAt
								? formatSheetDateTime(openSheetItem.latestActivityAt)
								: t('pettycash', 'reviews.quickReview.card.metaUnavailable') }}
						</dd>
					</div>
				</dl>
			</template>

			<!-- No sheet-level event history exists under the Option A projection — honestly empty (UXC-7-03). -->
			<template #tab-history>
				<div class="sheet-details-modal__empty" data-testid="finance-tab-history-empty">
					{{ t('pettycash', 'reviews.sheetHistory.unavailable') }}
				</div>
			</template>

			<!--
				Evidence Preview and Decision Confirmation remain the only overlays above the sheet modal
				(UXC-V2-11): the transaction detail lives in the card's inline expansion, not in a second
				full-height layer. The queue and sheet context stay mounted behind it.
			-->
			<template #overlays>
				<EvidencePreview
					:open="activeOverlay === 'preview'"
					:evidence="previewEvidence"
					:documents="previewDocuments"
					:index="previewIndex"
					@close="closeOverlay"
					@navigate="navigatePreview"
				/>

				<DecisionConfirmation
					:open="activeOverlay === 'confirm'"
					:decision="confirmDecision"
					:transaction="confirmSnapshot"
					:expected-version="confirmExpectedVersion"
					:allowed-actions="confirmAllowedActions"
					@close="closeOverlay"
					@decided="onDecided"
				/>
			</template>
		</SheetDetailsModal>

		<TransactionDetailsModal
			v-model:open="modalOpen"
			:transaction-id="modalTransactionId!"
			:transparent-scrim="true" />
	</div>
</template>

<script setup lang="ts">
import { computed, h, nextTick, onMounted, ref, watch, type VNode } from 'vue'
import { RouterLink } from 'vue-router'
import { t } from '@nextcloud/l10n'
import { mdiAlertCircle, mdiClipboardCheckOutline, mdiFileDocumentOutline, mdiRefresh } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ResponsiveTable from '@/components/shared/ResponsiveTable.vue'
import StatusBadge from '@/components/shared/StatusBadge.vue'
import SheetDetailsModal, { type SheetDetailsModalAdapter } from '@/components/review/SheetDetailsModal.vue'
import CompactIdentifier from '@/components/review/CompactIdentifier.vue'
import CompactSheetIdentity from '@/components/review/CompactSheetIdentity.vue'
import SheetApprovalsSummary from '@/components/review/SheetApprovalsSummary.vue'
import TransactionReviewCard, { type TransactionReviewCardStageDecisions } from '@/components/review/TransactionReviewCard.vue'
import TransactionDetailsModal from '@/components/transactions/TransactionDetailsModal.vue'
import DecisionConfirmation, { type DecisionConfirmationTransaction } from '@/components/review/DecisionConfirmation.vue'
import EvidencePreview from '@/components/evidence/EvidencePreview.vue'
import { direction } from '@/utils/direction'
import {
	authoritativeStageApprovals,
	unprovenApprovalsStages,
	type ApprovalsStageList,
} from '@/utils/stageApprovals'
import { formatMoney } from '@/utils/money'
import { formatNumber } from '@/utils/number'
import { formatSheetDateTime } from '@/utils/date'
import type { FinanceSheetQueueItem, FinanceSheetStatus, StageApprovedTotals } from '@/types/api'
import { useReviewsStore } from '@/stores/reviews'
import type {
	Decision,
	DecisionResult,
	DecisionValue,
	Evidence,
	ManagerTransactionState,
	TransactionDetail,
	TransactionSummary,
} from '@/types/api'

const reviewsStore = useReviewsStore()

const financeSheets = computed(() => reviewsStore.financeSheets)
const financeQueue = computed(() => reviewsStore.financeQueue)
const loading = computed(() => reviewsStore.loading)
const error = computed(() => reviewsStore.error)

/** Grouping completeness over the proven-complete Finance sheet set (Defect B). */
const completeness = computed(() => {
	const page = financeSheets.value
	if (!Number.isFinite(page.total) || page.total < 0) {
		return { complete: false, reason: 'no-total' }
	}
	return page.items.length >= page.total ? { complete: true, reason: 'complete' }
		: { complete: false, reason: 'truncated' }
})

/** Distinct sheets containing at least one current Finance-actionable transaction. */
const awaitingSheetCount = computed(() =>
	financeSheets.value.items.filter((sheet) => sheet.financePendingCount > 0).length
)

/** Current Finance-actionable transaction revisions. */
const awaitingTransactionCount = computed(() =>
	financeSheets.value.items.reduce((sum, sheet) => sum + sheet.financePendingCount, 0)
)

const sheetSearchQuery = ref('')

const QUEUE_TABS: ReadonlyArray<{ value: 'all' | 'pending' | 'completed'; labelKey: string }> = [
	{ value: 'all', labelKey: 'reviews.sheetQueue.tabAll' },
	{ value: 'pending', labelKey: 'reviews.sheetQueue.tabAwaiting' },
	{ value: 'completed', labelKey: 'reviews.sheetQueue.tabReviewCompleted' },
]

const sheetStatusTab = ref<'all' | 'pending' | 'completed'>('all')

const sheetSortKey = ref<'reference' | 'purchaser' | 'transactions' | 'amount' | 'status' | 'submitted' | null>(null)
const sheetSortDirection = ref<'asc' | 'desc'>('asc')

const sheetSort = computed(() =>
	sheetSortKey.value === null ? null : { key: sheetSortKey.value, direction: sheetSortDirection.value }
)

function setSheetSort(key: string): void {
	if (sheetSortKey.value === key) {
		sheetSortDirection.value = sheetSortDirection.value === 'asc' ? 'desc' : 'asc'
		return
	}
	sheetSortKey.value = key as typeof sheetSortKey.value
	sheetSortDirection.value = 'asc'
}

function setQueueTab(value: 'all' | 'pending' | 'completed'): void {
	sheetStatusTab.value = value
}

const visibleSheets = computed(() => {
	const query = sheetSearchQuery.value.trim().toLocaleLowerCase()
	let searched = financeSheets.value.items
	if (query !== '') {
		searched = searched.filter((sheet) =>
			sheet.id.toLocaleLowerCase().includes(query)
			|| sheet.title.toLocaleLowerCase().includes(query)
			|| sheet.ownerDisplayName.toLocaleLowerCase().includes(query)
		)
	}
	if (sheetStatusTab.value === 'completed') {
		searched = searched.filter((sheet) => sheet.financeStatus === 'REVIEW_COMPLETED')
	} else if (sheetStatusTab.value === 'pending') {
		searched = searched.filter((sheet) => sheet.financeStatus === 'AWAITING_DECISION')
	}
	const key = sheetSortKey.value
	if (key === null) return searched
	return sortFinanceSheetsByColumn(searched, { key, direction: sheetSortDirection.value }, sheetSortAccess)
})

function sheetAmountScalar(sheet: FinanceSheetQueueItem): { currency: string; amountMinor: number } | null {
	if (sheet.submittedTotal === null) return null
	return { currency: sheet.submittedTotal.currency, amountMinor: sheet.submittedTotal.amountMinor }
}

function sortFinanceSheetsByColumn(
	items: readonly FinanceSheetQueueItem[],
	sort: { key: string; direction: 'asc' | 'desc' },
	access: (sheet: FinanceSheetQueueItem) => { title: string | null; purchaser: string | null; amount: { currency: string; amountMinor: number } | null; status: FinanceSheetStatus; submitted: string | null }
): FinanceSheetQueueItem[] {
	const copy = [...items]
	const direction = sort.direction === 'asc' ? 1 : -1
	copy.sort((a, b) => {
		const aa = access(a)
		const ba = access(b)
		let primary = 0
		switch (sort.key) {
			case 'reference': {
				const aValue = aa.title?.trim() !== '' ? aa.title!.trim() 			: a.id
				const bValue = ba.title?.trim() !== '' ? ba.title!.trim() 			: b.id
				if (aValue === '' && bValue !== '') { primary = 1; break }
				if (aValue !== '' && bValue === '') { primary = -1; break }
				primary = aValue.localeCompare(bValue)
				break
			}
			case 'purchaser': {
				const aName = aa.purchaser?.trim() ?? ''
				const bName = ba.purchaser?.trim() ?? ''
				if (aName === '' && bName !== '') { primary = 1; break }
				if (aName !== '' && bName === '') { primary = -1; break }
				primary = aName.localeCompare(bName)
				break
			}
			case 'transactions': {
				primary = a.progress.total - b.progress.total
				break
			}
			case 'amount': {
				const aAmt = aa.amount
				const bAmt = ba.amount
				if (aAmt === null && bAmt !== null) { primary = 1; break }
				if (aAmt !== null && bAmt === null) { primary = -1; break }
				if (aAmt !== null && bAmt !== null) {
					if (aAmt.amountMinor !== bAmt.amountMinor) primary = aAmt.amountMinor - bAmt.amountMinor
					else if (aAmt.currency !== bAmt.currency) primary = aAmt.currency.localeCompare(bAmt.currency)
				}
				break
			}
			case 'status': {
				primary = aa.status.localeCompare(ba.status)
				break
			}
			case 'submitted': {
				const aTime = aa.submitted === null ? null : Date.parse(aa.submitted)
				const bTime = ba.submitted === null ? null : Date.parse(ba.submitted)
				if (aTime === null && bTime === null) primary = 0
				else if (aTime === null) primary = 1
				else if (bTime === null) primary = -1
				else primary = aTime - bTime
				break
			}
		}
		return primary * direction
	})
	return copy
}

function sheetSortAccess(sheet: FinanceSheetQueueItem) {
	return {
		title: sheet.title ?? null,
		purchaser: sheet.ownerDisplayName ?? null,
		amount: sheetAmountScalar(sheet),
		status: sheet.financeStatus,
		submitted: sheet.submittedAt ?? null,
	} as { title: string | null; purchaser: string | null; amount: { currency: string; amountMinor: number } | null; status: FinanceSheetStatus; submitted: string | null }
}

function purchaserInitials(sheet: FinanceSheetQueueItem): string {
	const name = sheet.ownerDisplayName ?? ''
	if (name === '') return ''
	return name.split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('').toLocaleUpperCase()
}

function onSheetSearchInput(event: Event): void {
	sheetSearchQuery.value = (event.target as HTMLInputElement).value
}

function clearSheetSearch(): void {
	sheetSearchQuery.value = ''
}

interface SheetColumn {
	key: string
	label: string
	sortable?: boolean
}

function sheetColumns(): SheetColumn[] {
	return [
		{ key: 'reference', label: t('pettycash', 'reviews.financeSheet.reference'), sortable: true },
		{ key: 'purchaser', label: t('pettycash', 'reviews.sheetQueue.purchaser'), sortable: true },
		{ key: 'pendingCount', label: t('pettycash', 'reviews.sheetQueue.transactions'), sortable: true },
		{ key: 'amount', label: t('pettycash', 'reviews.amount'), sortable: true },
		{ key: 'status', label: t('pettycash', 'reviews.status'), sortable: true },
		{ key: 'submitted', label: t('pettycash', 'reviews.sheetQueue.submitted'), sortable: true },
	]
}

const queueCaption = t('pettycash', 'reviews.financeQueue')

function sheetCell(sheet: FinanceSheetQueueItem, column: SheetColumn): VNode | string | number {
	switch (column.key) {
	case 'reference':
		return h(CompactSheetIdentity, {
			title: sheet.title || sheet.id,
			reference: sheet.id,
			onTitleClick: () => openSheet(sheet),
		})
	case 'pendingCount':
		return h('span', { class: 'sheet-row__count', 'data-testid': 'sheet-pending-count' }, [
			formatNumber(sheet.progress.total),
		])
	case 'amount':
		return h('span', { class: 'sheet-row__amount', 'data-testid': 'sheet-amount' }, [
			...(sheet.submittedTotal ? [sheet.submittedTotal] : []).map((total) =>
				h('span', { key: `${total.currency}-${total.minorUnit}`, class: 'sheet-row__money' }, formatMoney(total))
			),
		])
	case 'purchaser': {
		const name = sheet.ownerDisplayName ?? ''
		const initials = purchaserInitials(sheet)
		return h('span', { class: 'sheet-row__owner', 'data-testid': 'sheet-purchaser' },
			name !== ''
				? [
					initials
						? h('span', { class: 'sheet-row__owner-avatar', 'aria-hidden': 'true' }, initials)
						: null,
					h('span', { class: 'sheet-row__owner-name', 'data-testid': 'sheet-purchaser-name' }, name),
				].filter(Boolean)
				: t('pettycash', 'reviews.sheetQueue.purchaserUnavailable'))
	}
	case 'submitted':
		return h('span', { class: 'sheet-row__submitted', 'data-testid': 'sheet-submitted' }, [
			sheet.submittedAt !== null && sheet.submittedAt !== ''
				? formatSheetDateTime(sheet.submittedAt)
				: t('pettycash', 'reviews.sheetQueue.submittedUnavailable'),
		])
	case 'status':
		return h('span', { class: 'sheet-row__status', 'data-testid': 'sheet-status' }, [
			h('span', { 'data-testid': 'sheet-status-badge' }, [
				h(StatusBadge, {
					status: 'COST_CENTER',
					variant: sheet.financeStatus === 'AWAITING_DECISION'
						? 'warning'
						: sheet.financeStatus === 'REVIEW_COMPLETED'
							? 'success'
							: 'secondary',
					label: sheet.financeStatus === 'AWAITING_DECISION'
						? t('pettycash', 'reviews.sheetQueue.awaiting')
						: sheet.financeStatus === 'REVIEW_COMPLETED'
							? t('pettycash', 'reviews.seniorSheet.reviewCompleted')
							: t('pettycash', 'status.awaitingCorrection'),
				}),
			]),
			spanReturnedIndicator(sheet),
		])
	default:
		return h('span', { 'data-testid': `sheet-unrendered-${column.key}` }, column.key)
	}
}

function spanReturnedIndicator(sheet: FinanceSheetQueueItem): VNode | null {
	// B01: the authoritative, current-revision, returner-independent count from the server's
	// sheet list row (FR-012-041/054). Independent of `financeReturnedCount`, which counts
	// transactions returned from Finance and awaiting the purchaser.
	const count = sheet.correctedAwaitingDecisionCount
	if (count === 0) return null
	return h('span', { class: 'sheet-row__returned' }, count === 1
		? t('pettycash', 'reviews.sheetQueue.returnedTransactionOne')
		: t('pettycash', 'reviews.sheetQueue.returnedTransactionMany', { count: formatNumber(count) }))
}

/** Derived only from the proven-complete set; never fabricated. */

function sheetRowTestId(sheet: FinanceSheetQueueItem): string {
	return `sheet-row-${sheet.id || 'unresolved'}`
}

function sheetCardRowTestId(sheet: FinanceSheetQueueItem): string {
	return `sheet-card-row-${sheet.id || 'unresolved'}`
}

function sheetRowKey(sheet: FinanceSheetQueueItem, index: number): string {
	return sheet.id || `sheet-row-${index}`
}

/** No route navigation: the single overlay opens over the still-mounted queue. */
function openSheet(sheet: FinanceSheetQueueItem): void {
	openSheetItem.value = sheet
}

/** Close restores focus to the originating sheet row. */
async function closeSheetModal(): Promise<void> {
	const origin = openSheetItem.value?.id ?? null
	openSheetItem.value = null
	if (origin === null) return
	await nextTick()
	const candidates = document.querySelectorAll<HTMLElement>(
		`[data-testid="sheet-row-${origin}"] [data-testid="sheet-title"], [data-testid="sheet-card-row-${origin}"] [data-testid="sheet-title"]`
	)
	const trigger = Array.from(candidates).find((el) => {
		const rect = el.getBoundingClientRect()
		return rect.width > 0 && rect.height > 0
	})
	if (trigger) {
		trigger.focus()
		return
	}
	const row = document.querySelector<HTMLElement>(`[data-testid="sheet-row-${origin}"]`)
	const rowTrigger = row?.querySelector<HTMLElement>('[data-testid="sheet-title"]')
	if (rowTrigger) {
		rowTrigger.focus()
		return
	}
	row?.focus()
}

let openSheetItem = ref<FinanceSheetQueueItem | null>(null)

// ---------------------------------------------------------------------------
// Shared review overlays (EvidencePreview, DecisionConfirmation) + the inline
// expansion (UXC-V2-11). The overlays stay one layer at a time above the Sheet
// Details Modal; the transaction detail lives in the card's inline expansion and
// the queue stays mounted behind everything.
// ---------------------------------------------------------------------------

type Overlay = 'none' | 'preview' | 'confirm'

const activeOverlay = ref<Overlay>('none')
const previewTransactionId = ref('')
const previewIndex = ref(0)
const confirmDecision = ref<DecisionValue | null>(null)
const confirmTransactionId = ref('')
const submittingTransactionId = ref<string | null>(null)
/**
 * The server's authoritative post-decision transaction (UXC-5-05): the card re-renders from it
 * immediately, before the refreshed reads arrive.
 */
const patchedTransactions = ref<Record<string, TransactionDetail>>({})
/** Transactions Finance decided in this session; their cards keep no decide bar. */
const decidedTransactionIds = ref<Set<string>>(new Set())

/** The sheet's authorized Finance-visible transactions with the authoritative decision patches applied.
 *
 * Entries come from the server-side sheet-detail read (`financeSheetReviews`), which retains decided
 * and returned transactions, not from the currently-actionable Finance queue (`financeQueue`).
 * A transaction that left the Finance-actionable stage after Approve, Reject, or Return therefore
 * stays visible on its retained sheet (bug `finance-queue-status-and-sheet-retention`).
 */
const entries = computed<TransactionSummary[]>(() => {
	const item = openSheetItem.value
	if (!item) return []
	const sheetReview = reviewsStore.financeSheetReviews[item.id]
	if (!sheetReview) return []
	return sheetReview.transactions
		.map((tx) => patchedTransactions.value[tx.id] ?? tx)
})

/**
 * FR-012-045: partition Finance-visible entries by the shared transaction filter.
 * All = Initial ∪ Corrected; Initial (revision 1) and Corrected (revision > 1) are mutually
 * exclusive and together cover every current-revision transaction.
 */
function filteredEntries(activeFilter: 'all' | 'initial' | 'corrected'): TransactionSummary[] {
	if (activeFilter === 'all') return entries.value
	if (activeFilter === 'initial') {
		return entries.value.filter((tx) => tx.isCorrectedAndResubmitted === false)
	}
	return entries.value.filter((tx) => tx.isCorrectedAndResubmitted === true)
}

/** Per-transaction detail reads (evidence, decisions, capabilities), from the bounded prefetch. */
function transactionDetail(transactionId: string): TransactionDetail | null {
	return reviewsStore.managerTransactionDetails[transactionId] ?? null
}

function transactionEvidence(transactionId: string): Evidence[] {
	return transactionDetail(transactionId)?.evidence ?? []
}

/** The server-granted decision capabilities for one transaction (from its detail read). */
function allowedActionsFor(transactionId: string) {
	return transactionDetail(transactionId)?.allowedActions ?? {}
}

/**
 * Per-stage previous decisions for the card's indicator row.
 *
 * FR-012-046 / FR-094: the indicator is the **effective** current-revision decision, sourced
 * exclusively from the server-computed `effectiveDecisions` projection (active revision only;
 * RETURN excluded). The full `decisions[]` history and `latestDecision` are never used to infer
 * effectiveness — a superseded-revision decision must not present as current. An absent projection
 * (`undefined`) is "not yet delivered": every stage renders the distinct "Decision status
 * unavailable" marker, never a synthesized decision; an empty array is a real "No decision yet"
 * answer. The post-decision `result.transaction` (patched entry) carries its own
 * `effectiveDecisions`, so a freshly recorded decision still renders.
 */
function stageDecisionsFor(entry: TransactionSummary): TransactionReviewCardStageDecisions {
	const effective = transactionDetail(entry.id)?.effectiveDecisions
		?? (entry as TransactionDetail).effectiveDecisions
	if (effective === undefined) {
		return { costCenter: 'unavailable', senior: 'unavailable', finance: 'unavailable' }
	}
	const effectiveForStage = (stage: Decision['stage']): Decision | null =>
		effective.find((decision) => decision.stage === stage) ?? null
	return {
		costCenter: effectiveForStage('COST_CENTER'),
		senior: effectiveForStage('SENIOR'),
		finance: effectiveForStage('FINANCE'),
	}
}

/**
 * FR-009-043 / FR-012-047: a Finance decision belonging to a **superseded** revision MUST NOT
 * suppress review of the active revision. The card counts as decided only when the current session
 * recorded a Finance decision (`decidedTransactionIds`, the optimistic patch) or the server's
 * active-revision `effectiveDecisions` projection contains a Finance entry. `latestDecision` and the
 * full `decisions[]` history are never used — a historical Finance decision must not mark the active
 * revision decided. An absent projection (`undefined`) is "not yet delivered" and is not a Finance
 * decision. The server's `allowedActions` remains the authority for which actions may actually be
 * performed; sheet-level `financeStatus`, awaiting-correction visibility, and retention are untouched.
 */
function financeCardDecided(entry: TransactionSummary): boolean {
	if (decidedTransactionIds.value.has(entry.id)) return true
	const effective = transactionDetail(entry.id)?.effectiveDecisions
		?? (entry as TransactionDetail).effectiveDecisions
	return effective?.some((decision) => decision.stage === 'FINANCE') ?? false
}

/**
 * Sheet-level approved monetary totals per workflow stage (UXC-7-01), from the queue-provided
 * whole-sheet `stageApprovedTotals` carried by this sheet's finance queue items (UXC-7F-05, owner
 * decision 2026-11-20) — never per-transaction decision history, which stays in each transaction's
 * inline expansion, and never a client-side sum over the finance-visible transaction subset.
 *
 * `openSheetItem.stageApprovedTotals` is `null` — and every stage renders honestly unavailable —
 * when no item carried a well-formed aggregate or the sheet's items disagreed; the grouping in
 * `buildFinanceSheetQueue` owns that judgment. A decoded zero total is a real answer, rendered as
 * a known zero.
 */

/** Whether two decoded whole-sheet aggregates are identical, field by field. */
function sameStageApprovedTotals(a: StageApprovedTotals, b: StageApprovedTotals): boolean {
	const same = (m: StageApprovedTotals['costCenterApproved'], n: StageApprovedTotals['costCenterApproved']) =>
		m.currency === n.currency && m.minorUnit === n.minorUnit && m.amountMinor === n.amountMinor
	return same(a.costCenterApproved, b.costCenterApproved)
		&& same(a.seniorApproved, b.seniorApproved)
		&& same(a.financeApproved, b.financeApproved)
}

const approvalsStages = computed<ApprovalsStageList>(() => {
	if (openSheetItem.value === null) return unprovenApprovalsStages()
	const sheetTotals = openSheetItem.value.stageApprovedTotals
	if (sheetTotals !== null && sheetTotals !== undefined) {
		return authoritativeStageApprovals(sheetTotals) ?? unprovenApprovalsStages()
	}
	// Fall back to the consensus of the sheet's transactions' stageApprovedTotals (UXC-7F-05).
	// The server stamps every transaction of one Cost Sheet with the identical whole-sheet value,
	// so conflicting stamps mean the aggregate is unavailable — never an arbitrary choice.
	const totals = entries.value
		.map((tx) => tx.stageApprovedTotals)
		.filter((t): t is StageApprovedTotals => t !== null && t !== undefined)
	if (totals.length === 0) return unprovenApprovalsStages()
	const consensus = totals[0]!
	if (totals.some((t) => !sameStageApprovedTotals(consensus, t))) {
		console.warn(
			`[pettycash] finance sheet ${openSheetItem.value.id} transactions carry conflicting stageApprovedTotals; the aggregate is treated as unavailable.`
		)
		return unprovenApprovalsStages()
	}
	return authoritativeStageApprovals(consensus) ?? unprovenApprovalsStages()
})

/** The Finance stage adapter for the shared shell: authoritative identity, totals and progress. */
const financeAdapter = computed<SheetDetailsModalAdapter>(() => {
	const item = openSheetItem.value
	const total = item?.financePendingCount ?? 0
	const decided = entries.value.filter((tx) => tx.latestDecision?.stage === 'FINANCE').length
	const readOnly = item !== null && item.financeStatus !== 'AWAITING_DECISION'
	return {
		stage: 'finance',
		identity: {
		reference: item?.id ?? null,
		eyebrow: t('pettycash', 'reviews.financeSheet.modal.eyebrow'),
		title: item?.title || null,
		owner: item?.ownerDisplayName || null,
		submitted: item?.submittedAt ?? null,
			status: null,
			currency: item?.currency ?? null,
			totals: item?.submittedTotal ? [item.submittedTotal] : [],
			progress: total > 0 ? { decided, total } : null,
		},
		metrics: { transactionCount: total },
		readOnly,
		submitting: submittingTransactionId.value !== null,
	}
})

/** Zero or one transaction opened in the shared Transaction Details Modal above the sheet. */
const modalTransactionId = ref<string | null>(null)
const modalOpen = ref(false)
const restoreFocusTarget = ref<HTMLElement | null>(null)

/** Open the transaction-detail modal for one transaction, remembering the focus target to restore. */
function openTransactionDetailModal(transactionId: string): void {
	restoreFocusTarget.value = document.activeElement instanceof HTMLElement ? document.activeElement : null
	modalTransactionId.value = transactionId
	modalOpen.value = true
}

/** Close the modal and restore focus to the invoking transaction control. */
function closeModal(): void {
	modalOpen.value = false
	modalTransactionId.value = null
	void nextTick(() => restoreFocusTarget.value?.focus())
	restoreFocusTarget.value = null
}

/** This manager's state for the modal's transaction; gates the current-stage decide bar. */
const modalManagerState = computed<ManagerTransactionState | null>(() => {
	const entry = modalTransactionId.value !== null
		? entries.value.find((entry) => entry.id === modalTransactionId.value) ?? null
		: null
	return entry && financeCardDecided(entry) ? 'DECIDED_BY_MANAGER' : 'AWAITING_MANAGER_DECISION'
})

/** Open the evidence preview for one document of the modal's transaction. */
async function openPreviewFromModal(transactionId: string, evidence: Evidence): Promise<void> {
	const detail = await ensureTransactionDetail(transactionId)
	const index = detail?.evidence.findIndex((item) => item.id === evidence.id) ?? -1
	if (detail && index >= 0) {
		previewTransactionId.value = transactionId
		previewIndex.value = index
		activeOverlay.value = 'preview'
	}
}

/**
 * Dangling-expansion guard (UXC-V2-11 state lifecycle): if the expanded transaction leaves the
 * sheet's finance-eligible set (refreshed queue, reconciliation, sheet repoint), the expansion
 * collapses instead of rendering a stale region against data the server no longer presents.
 */
watch(
	() => entries.value.map((entry) => entry.id),
	(ids) => {
		if (modalTransactionId.value !== null && !ids.includes(modalTransactionId.value)) {
			closeModal()
		}
	}
)

const previewDocuments = computed<Evidence[]>(() => transactionEvidence(previewTransactionId.value))
const previewEvidence = computed<Evidence | null>(() => previewDocuments.value[previewIndex.value] ?? null)

const confirmSnapshot = computed<DecisionConfirmationTransaction | null>(() => {
	const detail = transactionDetail(confirmTransactionId.value)
	if (!detail) return null
	return {
		id: detail.id,
		title: detail.activeRevision?.description?.trim() || t('pettycash', 'reviews.quickReview.card.noDescription'),
		sheetReference: openSheetItem.value?.id || detail.sheetId,
		amount: detail.activeRevision?.amount ?? null,
		expenseDate: detail.activeRevision?.expenseDate ?? null,
	}
})

const confirmExpectedVersion = computed<number | undefined>(() =>
	transactionDetail(confirmTransactionId.value)?.version)

const confirmAllowedActions = computed(() =>
	transactionDetail(confirmTransactionId.value)?.allowedActions)

const sheetReviewLoading = computed(() => {
	const item = openSheetItem.value
	return item !== null && reviewsStore.financeSheetReadStates[item.id] === 'loading'
})

const sheetReviewUnavailable = computed(() => {
	const item = openSheetItem.value
	return item !== null && reviewsStore.financeSheetReadStates[item.id] === 'unavailable'
})

const reviewLoading = computed(() =>
	sheetReviewLoading.value
	|| (entries.value.length > 0
		&& entries.value.every((tx) => !transactionDetail(tx.id))))

const reviewUnavailable = computed(() =>
	sheetReviewUnavailable.value
	|| (entries.value.length > 0
		&& entries.value.every((tx) => !transactionDetail(tx.id))))

/** Bounded prefetch of the sheet's per-transaction details (evidence + decisions + capabilities). */
async function prefetchTransactionDetails(transactionIds?: readonly string[]): Promise<void> {
	const ids = [...new Set((transactionIds ?? entries.value.map((entry) => entry.id)).filter((id): id is string => id !== ''))]
	let nextIndex = 0
	const workers = Array.from({ length: Math.min(4, ids.length) }, async () => {
		while (nextIndex < ids.length) {
			const id = ids[nextIndex]
			if (id === undefined) return
			nextIndex += 1
			await reviewsStore.fetchManagerTransactionDetail(id)
		}
	})
	await Promise.all(workers)
}

async function loadReview(): Promise<void> {
	const item = openSheetItem.value
	if (!item || item.id === '') return
	try {
		const review = await reviewsStore.fetchFinanceSheetReview(item.id)
		if (review) {
			await prefetchTransactionDetails(review.transactions.map((tx) => tx.id))
		}
	} catch {
		// The store classifies failures into financeSheetReadStates / managerTransactionReads;
		// the transactions tab renders them.
	}
}

function retryReview(): void {
	void loadReview()
}

async function ensureTransactionDetail(transactionId: string): Promise<TransactionDetail | null> {
	const existing = transactionDetail(transactionId)
	if (existing) return existing
	try {
		return await reviewsStore.fetchManagerTransactionDetail(transactionId)
	} catch {
		return null
	}
}

function closeOverlay(): void {
	activeOverlay.value = 'none'
	submittingTransactionId.value = null
}

/**
 * A thumbnail opens the preview at exactly that document; a tile whose detail read failed cannot
 * open an empty overlay, so it expands the transaction, whose inline region shows the honest read
 * state.
 */
async function openPreviewFromCard(entry: TransactionSummary, evidenceId: string): Promise<void> {
	const detail = await ensureTransactionDetail(entry.id)
	const index = detail?.evidence.findIndex((item) => item.id === evidenceId) ?? -1
	if (detail && index >= 0) {
		previewTransactionId.value = entry.id
		previewIndex.value = index
		activeOverlay.value = 'preview'
		return
	}
	openTransactionDetailModal(entry.id)
}

function navigatePreview(index: number): void {
	previewIndex.value = index
}

/**
 * Open the shared confirmation for exactly one transaction. Without the guarded detail read there
 * is neither a version to be optimistic against nor a capability grant to honour, so the inline
 * expansion — whose read state says what happened — opens instead of a confirmation that cannot
 * submit.
 */
async function openConfirmForTransaction(transactionId: string, kind: DecisionValue): Promise<void> {
	if (submittingTransactionId.value !== null) return
	const entry = entries.value.find((candidate) => candidate.id === transactionId)
	if (entry && financeCardDecided(entry)) return
	const detail = await ensureTransactionDetail(transactionId)
	if (detail === null) {
		openTransactionDetailModal(transactionId)
		return
	}
	confirmDecision.value = kind
	confirmTransactionId.value = transactionId
	submittingTransactionId.value = transactionId
	activeOverlay.value = 'confirm'
}

/**
 * Decision recorded (UXC-5-05): close the layer, re-render the card from the server's
 * `result.transaction`, drop the now-stale per-transaction detail, refetch the queue so rows
 * reflect authoritative post-decision state, and repoint the open sheet — closing it when the
 * sheet no longer has any finance-pending transaction. Never a client-side invention of final
 * financial state.
 */
async function onDecided(result: DecisionResult): Promise<void> {
	const transactionId = result.transaction.id

	activeOverlay.value = 'none'
	submittingTransactionId.value = null
	closeModal()
	patchedTransactions.value = { ...patchedTransactions.value, [transactionId]: result.transaction }
	decidedTransactionIds.value = new Set([...decidedTransactionIds.value, transactionId])
	reviewsStore.clearManagerTransactionDetail(transactionId)

		void (async () => {
			try {
				await Promise.all([reviewsStore.fetchFinanceQueue(), reviewsStore.fetchFinanceSheets()])
				const origin = openSheetItem.value?.id
				if (origin !== undefined && origin !== null && origin !== '') {
					const nextSheet = financeSheets.value.items.find((sheet) => sheet.id === origin)
					if (nextSheet) {
						// The sheet is retained authoritatively after the decision; repoint to it
						// instead of closing the modal merely because the actionable set emptied.
						openSheetItem.value = nextSheet
					}
					// Keep the cached sheet detail authoritative for the post-decision state so a
					// close/reopen renders the retained (decided or returned) transaction content.
					void reviewsStore.fetchFinanceSheetReview(origin, true)
					// Otherwise the sheet remains within Finance scope; keep the modal open on the
					// current sheet rather than fabricating a closure.
				}
			} catch {
				// The store exposes the failure; the queue keeps its previous set.
			}
			void reviewsStore.fetchManagerTransactionDetail(transactionId, true)
		})()

	try {
		const { showSuccess } = await import('@nextcloud/dialogs')
		showSuccess(t('pettycash', 'reviews.quickReview.decision.toastText'))
	} catch {
		// The decision is recorded and the layer refreshed; a toast is presentation, not evidence.
	}
}

// Opening a sheet resets the overlay stack, the expansion, and runs the bounded prefetch
// (preserved Finance behavior from the shared-shell migration).
watch(
	() => [openSheetItem.value !== null, openSheetItem.value?.id ?? ''] as const,
	([open]) => {
		if (open) {
			activeOverlay.value = 'none'
			closeModal()
			previewTransactionId.value = ''
			previewIndex.value = 0
			confirmTransactionId.value = ''
			confirmDecision.value = null
			submittingTransactionId.value = null
			void loadReview()
		}
	}
)

async function refresh(): Promise<void> {
	try {
		await Promise.all([reviewsStore.fetchFinanceQueue(), reviewsStore.fetchFinanceSheets()])
		openSheetItem.value = null
		void prefetchTransactionDetails(
			financeSheets.value.items.flatMap((sheet) =>
				financeQueue.value.items.filter((tx) => tx.sheetId === sheet.id).map((t) => t.id)
			)
		)
	} catch {
		// The store exposes the failure; the template renders it.
	}
}

onMounted(() => {
	void refresh()
})
</script>

<style scoped>
.queue-view {
	/* Direction comes from the `:dir="direction"` binding only. A hardcoded `direction` here would
	   force RTL even in English LTR — the layout bug the shared utility prevents. */
}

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
}

.breadcrumbs__item + .breadcrumbs__item::before {
	content: '/';
	margin-inline-end: 8px;
	color: var(--color-text-maxcontrast);
}

.queue-header {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 12px;
	flex-wrap: wrap;
	margin-block-end: 16px;
}

.queue-header__eyebrow {
	margin: 0 0 4px;
	font-size: var(--font-size-floor);
	font-weight: 700;
	letter-spacing: 0.06em;
	text-transform: uppercase;
	color: var(--color-primary-element);
}

.queue-header__title {
	font-size: var(--font-size-title);
	font-weight: 700;
	margin: 0;
	line-height: 1.2;
}

.queue-header__subtitle {
	margin: 6px 0 0;
	max-inline-size: 62ch;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
}

.queue-header__aside {
	display: flex;
	align-items: center;
	gap: 12px;
}

.queue-state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 0;
	text-align: center;
}

.queue-state__icon--error {
	color: var(--color-error-text);
}

.queue-state__icon--warning {
	color: var(--color-warning-text);
}

.queue-state h3 {
	margin: 8px 0 0;
	font-size: 1rem;
	font-weight: 600;
}

.queue-state__message {
	margin: 0 0 8px;
	color: var(--color-text-maxcontrast);
}

.sheet-panel {
	min-inline-size: 0;
}

.sheet-queue-no-results {
	margin: 0;
	padding: 24px 0;
	text-align: center;
	color: var(--color-text-maxtrast);
}

.senior-queue-toolbar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	margin-block-end: 12px;
}

.senior-queue-search {
	display: flex;
	align-items: center;
	gap: 6px;
	min-width: min(280px, 100%);
}

.senior-queue-search__input {
	flex: 1;
	min-width: 0;
	padding: 6px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-size: var(--font-size-floor);
}

.senior-queue-tabs {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.senior-queue-tabs__tab {
	padding: 4px 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-size: var(--font-size-floor);
	cursor: pointer;
}

.senior-queue-tabs__tab--active {
	border-color: var(--color-primary);
	background-color: var(--color-primary-light, var(--color-primary));
	color: var(--color-text-maxcontrast);
}

.senior-queue-no-results {
	margin: 0;
	padding: 24px 0;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

@media (width <= 640px) {
	.senior-queue-tabs {
		inline-size: 100%;
	}

	.senior-queue-tabs__tab {
		flex: 1 1 auto;
		justify-content: center;
		min-block-size: 44px;
	}

	.senior-queue-search {
		min-width: 100%;
	}

	.senior-queue-search__input {
		min-block-size: 44px;
	}
}

/* Finance review content inside the shared Sheet Details Modal slots. */
.finance-identity__reference {
	font-family: 'Noto Sans Mono', monospace;
	unicode-bidi: isolate;
	overflow-wrap: anywhere;
}

.finance-identity__dot {
	opacity: 0.6;
}

.finance-review-state {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 8px;
	padding: 16px 0;
	color: var(--color-text-maxcontrast);
}

.finance-review-state h4 {
	margin: 0;
	font-size: 1rem;
	font-weight: 600;
	color: var(--color-main-text);
}

.finance-review-state p {
	margin: 0;
	font-size: var(--font-size-floor);
}

.finance-review-count {
	margin: 0 0 8px;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	font-weight: 600;
}

.finance-transactions {
	margin: 0;
	padding: 0;
	list-style: none;
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.finance-overview {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
	gap: 12px 16px;
	margin: 0;
}

.finance-overview__item dt {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	font-weight: 600;
}

.finance-overview__item dd {
	margin: 2px 0 0;
	min-inline-size: 0;
	white-space: nowrap;
	overflow-wrap: normal;
	font-weight: 500;
}

.finance-overview__money {
	display: block;
	font-family: 'Noto Sans Mono', monospace;
	font-variant-numeric: tabular-nums;
}

@media (width <= 640px) {
	.queue-header {
		flex-direction: column;
		align-items: flex-start;
	}

	.queue-header__aside {
		width: 100%;
	}

	.senior-queue-search {
		min-width: 100%;
	}

	.senior-queue-search__input {
		min-block-size: 44px;
	}
}

/* The row cells are built by `sheetCell()` and rendered inside `ResponsiveTable` (child scope), so
   scoped selectors need `:deep()`. */
:deep(.sheet-row__count),
:deep(.sheet-row__activity),
:deep(.sheet-row__status) {
	display: block;
	text-align: end;
}

:deep(.sheet-row__returned) {
	font-size: var(--font-size-floor);
	font-weight: 400;
	color: var(--color-text-maxcontrast);
	opacity: 0.7;
	margin-block-start: 2px;
	display: block;
	text-align: end;
}

:deep(.sheet-row__owner) {
	display: flex;
	align-items: center;
	gap: 8px;
	min-width: 0;
	overflow: hidden;
	font-size: var(--font-size-floor);
}

:deep(.sheet-row__owner-avatar) {
	flex: none;
	inline-size: 26px;
	block-size: 26px;
	border-radius: 50%;
	display: grid;
	place-items: center;
	background-color: color-mix(in srgb, var(--color-primary-element) 15%, transparent);
	color: var(--color-primary-element);
	font-weight: 700;
}

:deep(.sheet-row__owner-name) {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

:deep(.sheet-row__amount) {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 2px;
}

:deep(.sheet-row__money) {
	font-family: 'Noto Sans Mono', monospace;
	font-variant-numeric: tabular-nums;
}

/* FR-005-066: the submitted date cell stays on one line. */
:deep(.responsive-table__desktop .sheet-row__submitted) {
	white-space: nowrap;
}

:deep(.sheet-row__activity) {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.summary {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: baseline;
	padding: 0;
}

.stat {
	display: flex;
	flex-direction: row;
	gap: 6px;
	align-items: center;
	min-inline-size: 0;
	padding: 3px 8px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background-color: var(--color-main-background);
}

.stat__top {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 6px;
	width: 100%;
}

.stat__label {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	font-weight: 600;
	line-height: 1.35;
}

.stat__icon {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex: none;
	inline-size: 20px;
	block-size: 20px;
	border-radius: 6px;
}

.stat__icon--primary {
	background-color: color-mix(in srgb, var(--color-primary-element) 12%, transparent);
	color: var(--color-primary-element);
}

.stat__icon--review {
	background-color: color-mix(in srgb, var(--pettycash-review) 14%, transparent);
	color: var(--pettycash-review);
}

.stat__value {
	font-size: 16px;
	font-weight: 700;
	line-height: 1.15;
	white-space: nowrap;
	overflow-wrap: normal;
}

.stat__hint {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	line-height: 1.4;
}

.stat__hint--accent {
	display: flex;
	align-items: center;
	gap: 6px;
}

.stat__hint--accent::before {
	content: '';
	flex: none;
	inline-size: 6px;
	block-size: 6px;
	border-radius: 50%;
	background-color: var(--color-success);
}
</style>
