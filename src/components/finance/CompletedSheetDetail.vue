<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { useRoute } from 'vue-router'
import { mdiAlertCircleOutline } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import SheetDetailsModal, {
	type SheetDetailsModalAdapter,
} from '@/components/review/SheetDetailsModal.vue'
import TransactionReviewCard from '@/components/review/TransactionReviewCard.vue'
import type { ReviewStageDecisions } from '@/components/review/ReviewStageMarkers.vue'
import SheetApprovalsSummary from '@/components/review/SheetApprovalsSummary.vue'
import EvidencePreview from '@/components/evidence/EvidencePreview.vue'
import CompactIdentifier from '@/components/review/CompactIdentifier.vue'
import BalanceAmount from './BalanceAmount.vue'
import { useFinanceStore } from '@/stores/finance'
import { formatSheetDateTime } from '@/utils/date'
import { formatNumber } from '@/utils/number'
import { unprovenApprovalsStages } from '@/utils/stageApprovals'
import type {
	CompletedSheetTransaction,
	Decision,
	Evidence,
	TransactionDetail,
	TransactionSummary,
} from '@/types/api'

const props = withDefaults(
	defineProps<{
		sheetId: string | null
	}>(),
	{}
)

const emit = defineEmits<{
	(e: 'close'): void
}>()

const store = useFinanceStore()
const route = useRoute()

const sheetId = computed(() => {
	const id = props.sheetId ?? route.params.sheetId
	return typeof id === 'string' ? id : null
})

const detail = computed(() => store.completedSheetDetail)

/**
 * The shared layer must sit above the holder modal that hosts it. The canonical review views
 * omit the override and keep the shell's own `--z-index-dialog` fallback; only this nested
 * surface raises it, and only while the shared modal is actually open.
 */
const sheetModalZIndex = 'calc(var(--z-index-dialog, 10000) + 10)'

const expandedTransactionId = ref<string | null>(null)
const previewOpen = ref(false)
const previewIndex = ref(0)

watch(
	sheetId,
	(id) => {
		if (id !== null) {
			void store.openCompletedSheet(id)
			return
		}
		store.closeCompletedSheet()
	},
	{ immediate: true }
)

// A refreshed sheet read replaces the authoritative transaction set. Collapse a dangling
// expansion and reset the preview rather than presenting a stale region.
watch(
	() => detail.value?.transactions.map((transaction) => transaction.id) ?? [],
	(ids) => {
		if (expandedTransactionId.value !== null && !ids.includes(expandedTransactionId.value)) {
			expandedTransactionId.value = null
		}
	}
)

watch(
	() => detail.value?.id ?? null,
	() => {
		expandedTransactionId.value = null
		previewOpen.value = false
		previewIndex.value = 0
	}
)

/**
 * The canonical completed status labels. The completed-history payload only carries the two
 * terminal sheet states; anything else is not a sheet status this surface may invent.
 */
const sheetStatusLabel = computed(() => {
	const status = detail.value?.status
	if (status === 'COMPLETED_WITH_REJECTIONS') {
		return t('pettycash', 'sheets.status.completed_with_rejections')
	}
	if (status === 'COMPLETED') {
		return t('pettycash', 'sheets.status.completed')
	}
	return null
})

/**
 * Map one completed-history transaction into the shared card's summary shape.
 *
 * `CompletedSheetTransaction` is deliberately a narrower read model than the review queue's
 * `TransactionSummary`: it carries the authoritative description, expense date, amount,
 * revision number, terminal status, final outcome, decisions, posting, and evidence, but not a
 * full `Revision` identity, cost center, expense type, or version. Only the fields the shared
 * card actually presents are mapped. The contract-missing cost center and expense type keep the
 * card's established unavailable state, and the technical fields the payload does not carry are
 * never rendered, so they cannot masquerade as authoritative data.
 */
function toTransactionSummary(transaction: CompletedSheetTransaction): TransactionSummary {
	return {
		id: transaction.id,
		sheetId: detail.value?.id ?? '',
		activeRevision: {
			id: '',
			number: transaction.revisionNumber,
			expenseDate: transaction.expenseDate,
			amount: transaction.amount,
			description: transaction.description,
			costCenter: { id: '', name: '' },
			expenseType: { id: '', name: '' },
			createdBy: '',
			createdAt: '',
			active: true,
		},
		stage: 'FINAL',
		status: transaction.status,
		finalOutcome: transaction.finalOutcome,
		evidenceRequired: transaction.evidence.length > 0,
		evidenceCount: transaction.evidence.length,
		version: 0,
	}
}

/**
 * `FinanceEvidenceMetadata` carries every field the shared card, inline detail, and preview
 * render; the completed-history contract does not carry the transaction/revision linkage.
 */
function toEvidence(transaction: CompletedSheetTransaction): Evidence[] {
	return transaction.evidence.map((item) => ({
		id: item.id,
		transactionId: transaction.id,
		revisionId: '',
		name: item.name,
		mediaType: item.mediaType,
		sizeBytes: item.sizeBytes,
		active: item.active,
		uploadedBy: item.uploadedBy,
		uploadedAt: item.uploadedAt,
	}))
}

type CompletedDecision = CompletedSheetTransaction['decisionHistory'][number]

/** The generated schema allows a null explanation; the shared decision shape does not. */
function toDecision(decision: CompletedDecision): Decision {
	return {
		id: decision.id,
		stage: decision.stage,
		decision: decision.decision,
		explanation: decision.explanation ?? undefined,
		actor: decision.actor,
		decidedAt: decision.decidedAt,
	}
}

/**
 * Prefer the audit-grade chronological history. Older/partial payloads that omit it still carry
 * the latest decision per stage, so the three canonical stages remain visible without inventing
 * a decision.
 */
function decisionsFor(transaction: CompletedSheetTransaction): Decision[] {
	if (transaction.decisionHistory.length > 0) {
		return transaction.decisionHistory.map(toDecision)
	}
	return [transaction.decisions.costCenter, transaction.decisions.senior, transaction.decisions.finance]
		.filter((decision): decision is CompletedDecision => decision !== null)
		.map(toDecision)
}

function toTransactionDetail(transaction: CompletedSheetTransaction): TransactionDetail {
	return {
		...toTransactionSummary(transaction),
		allowedActions: {},
		decisions: decisionsFor(transaction),
		evidence: toEvidence(transaction),
	}
}

function stageDecisionsFor(transaction: CompletedSheetTransaction): ReviewStageDecisions {
	return {
		costCenter: transaction.decisions.costCenter !== null
			? toDecision(transaction.decisions.costCenter)
			: null,
		senior: transaction.decisions.senior !== null
			? toDecision(transaction.decisions.senior)
			: null,
		finance: transaction.decisions.finance !== null
			? toDecision(transaction.decisions.finance)
			: null,
	}
}

const expandedTransaction = computed(() => {
	if (detail.value === null || expandedTransactionId.value === null) {
		return null
	}
	return detail.value.transactions.find((transaction) => transaction.id === expandedTransactionId.value) ?? null
})

const expandedDetail = computed(() =>
	expandedTransaction.value !== null ? toTransactionDetail(expandedTransaction.value) : null
)

const detailSheet = computed(() => {
	if (detail.value === null) {
		return null
	}
	return {
		title: detail.value.title,
		ownerDisplayName: detail.value.purchaser.displayName,
		submittedAt: detail.value.firstSubmittedAt,
	}
})

const evidenceDocuments = computed<Evidence[]>(() =>
	detail.value?.transactions.flatMap((transaction) => toEvidence(transaction)) ?? []
)

const previewEvidence = computed(() => evidenceDocuments.value[previewIndex.value] ?? null)

function toggleExpansion(transactionId: string): void {
	expandedTransactionId.value =
		expandedTransactionId.value === transactionId ? null : transactionId
}

function openPreview(evidenceId: string): void {
	const index = evidenceDocuments.value.findIndex((item) => item.id === evidenceId)
	if (index < 0) {
		return
	}
	previewIndex.value = index
	previewOpen.value = true
}

function navigatePreview(index: number): void {
	previewIndex.value = index
}

function closePreview(): void {
	previewOpen.value = false
}

function retry(): void {
	if (sheetId.value !== null) {
		void store.openCompletedSheet(sheetId.value)
	}
}

function closeDetail(): void {
	previewOpen.value = false
	store.closeCompletedSheet()
	emit('close')
}

/**
 * The completed-history read does not disclose a whole-sheet `stageApprovedTotals` aggregate, so
 * the shared Approvals tab renders every stage's honest unavailable state. No client-side sum is
 * substituted for the server aggregate.
 */
const approvalsStages = unprovenApprovalsStages()

const modalAdapter = computed<SheetDetailsModalAdapter>(() => ({
	stage: 'finance-completed',
	identity: {
		reference: detail.value?.reference ?? null,
		eyebrow: t('pettycash', 'completedSheets.title'),
		title: detail.value?.title?.trim() || null,
		owner: detail.value?.purchaser.displayName?.trim() || null,
		submitted: detail.value?.firstSubmittedAt
			? formatSheetDateTime(detail.value.firstSubmittedAt)
			: null,
		status: sheetStatusLabel.value,
		currency: detail.value?.currency ?? null,
		totals: [],
		progress: null,
	},
	metrics: { transactionCount: detail.value?.totalTransactionCount ?? null },
	readOnly: true,
	submitting: false,
}))
</script>

<template>
	<SheetDetailsModal
		:open="true"
		:adapter="modalAdapter"
		:z-index="sheetModalZIndex"
		@close="closeDetail"
	>
		<template #identity-meta>
			<template v-if="detail">
				<CompactIdentifier
					:value="detail.reference"
					class="completed-sheet-modal__reference completed-sheet-modal__meta-item"
					data-testid="sheet-details-modal-reference"
				/>
				<span class="completed-sheet-modal__meta-item" data-testid="sheet-details-modal-owner">
					{{ detail.purchaser.displayName }}
				</span>
				<span class="completed-sheet-modal__meta-item" data-testid="completed-sheet-header-created">
					{{ t('pettycash', 'completedSheetDetail.createdAt') }}:
					{{ formatSheetDateTime(detail.createdAt) }}
				</span>
				<span class="completed-sheet-modal__meta-item" data-testid="completed-sheet-header-completed">
					{{ t('pettycash', 'completedSheetDetail.completedAt') }}:
					{{ formatSheetDateTime(detail.completedAt) }}
				</span>
				<span class="completed-sheet-modal__meta-item" data-testid="sheet-details-modal-status">
					{{ sheetStatusLabel }}
				</span>
			</template>
		</template>

		<template #tab-transactions>
			<div
				v-if="store.completedSheetLoading && !detail"
				class="completed-sheet-modal__state"
				data-testid="completed-sheet-detail-loading"
			>
				<NcLoadingIcon :size="32" />
				<p>{{ t('pettycash', 'common.loading') }}</p>
			</div>

			<div
				v-else-if="store.completedSheetError"
				class="completed-sheet-modal__state completed-sheet-modal__state--error"
				data-testid="completed-sheet-detail-error"
				role="alert"
			>
				<NcIconSvgWrapper :path="mdiAlertCircleOutline" :size="28" aria-hidden="true" />
				<p>{{ store.completedSheetError }}</p>
				<NcButton data-testid="completed-sheet-retry" @click="retry">
					{{ t('pettycash', 'common.retry') }}
				</NcButton>
			</div>

			<div
				v-else-if="!detail"
				class="completed-sheet-modal__state"
				data-testid="completed-sheet-detail-empty"
			>
				{{ t('pettycash', 'common.empty') }}
			</div>

			<div
				v-else-if="detail.transactions.length === 0"
				class="completed-sheet-modal__state"
				data-testid="completed-tx-empty"
			>
				{{ t('pettycash', 'completedSheetDetail.noTransaction') }}
			</div>

			<ul v-else class="completed-sheet-modal__transactions" data-testid="completed-sheet-transactions">
				<li
					v-for="transaction in detail.transactions"
					:key="transaction.id"
					class="completed-sheet-modal__transaction"
					:data-testid="`completed-tx-${transaction.id}`"
				>
					<p class="completed-sheet-modal__revision" :data-testid="`completed-tx-revision-${transaction.id}`">
						{{ t('pettycash', 'completedSheetDetail.column.revision') }}:
						{{ formatNumber(transaction.revisionNumber) }}
					</p>
					<TransactionReviewCard
						:transaction="toTransactionSummary(transaction)"
						:evidence="toEvidence(transaction)"
						:stage-decisions="stageDecisionsFor(transaction)"
						:allowed-actions="null"
						:busy="false"
						:read-only="true"
						:show-actions="false"
						expandable
						:expanded="expandedTransactionId === transaction.id"
						:detail="expandedTransactionId === transaction.id ? expandedDetail : null"
						detail-read-state="loaded"
						:detail-sheet="detailSheet"
						:detail-stage="null"
						@toggle-expand="toggleExpansion"
						@open-preview="openPreview"
					/>
				</li>
			</ul>
		</template>

		<template #tab-approvals>
			<SheetApprovalsSummary :stages="approvalsStages" />
		</template>

		<template #tab-overview>
			<dl
				v-if="detail"
				class="completed-sheet-modal__overview"
				data-testid="completed-sheet-overview"
			>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheets.column.total') }}</dt>
					<dd>{{ formatNumber(detail.totalTransactionCount) }}</dd>
				</div>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheets.column.approved') }}</dt>
					<dd>{{ formatNumber(detail.approvedTransactionCount) }}</dd>
				</div>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheets.column.rejected') }}</dt>
					<dd>{{ formatNumber(detail.rejectedTransactionCount) }}</dd>
				</div>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheets.column.postedAmount') }}</dt>
					<dd>
						<span data-testid="completed-sheet-posted-amount">
							<BalanceAmount
								:balance="detail.postedAmount"
								:minor-unit="detail.postedAmount.minorUnit"
							/>
						</span>
					</dd>
				</div>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheets.column.postingCount') }}</dt>
					<dd data-testid="completed-sheet-posting-count">{{ formatNumber(detail.postingCount) }}</dd>
				</div>
				<div class="completed-sheet-modal__overview-item">
					<dt>{{ t('pettycash', 'completedSheetDetail.completedAt') }}</dt>
					<dd data-testid="completed-sheet-completed-at">
						{{ formatSheetDateTime(detail.completedAt) }}
					</dd>
				</div>
			</dl>
		</template>

		<template #tab-history>
			<div
				class="completed-sheet-modal__empty"
				data-testid="completed-sheet-tab-history-empty"
			>
				{{ t('pettycash', 'reviews.sheetHistory.unavailable') }}
			</div>
		</template>

		<template #overlays>
			<EvidencePreview
				:open="previewOpen"
				:evidence="previewEvidence"
				:documents="evidenceDocuments"
				:index="previewIndex"
				@close="closePreview"
				@navigate="navigatePreview"
			/>
		</template>
	</SheetDetailsModal>
</template>

<style scoped>
.completed-sheet-modal__reference {
	font-family: monospace;
}

.completed-sheet-modal__meta-item {
	overflow-wrap: anywhere;
}

/* Keep the separator with the item it precedes so a narrow header never leaves a dot on its own line. */
.completed-sheet-modal__meta-item + .completed-sheet-modal__meta-item::before {
	content: '·';
	margin-inline-end: 4px;
	opacity: 0.6;
}

.completed-sheet-modal__state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 16px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.completed-sheet-modal__state--error {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--nc-color-error-container, #fce4ec);
	color: var(--nc-color-on-error-container, #c62828);
}

.completed-sheet-modal__transactions {
	display: flex;
	flex-direction: column;
	gap: 14px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.completed-sheet-modal__transaction {
	display: flex;
	flex-direction: column;
	gap: 4px;
	min-inline-size: 0;
}

.completed-sheet-modal__revision {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	font-weight: 600;
	overflow-wrap: anywhere;
}

.completed-sheet-modal__overview {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
	align-content: start;
	gap: 12px 20px;
	margin: 0;
}

.completed-sheet-modal__overview-item {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-inline-size: 0;
}

.completed-sheet-modal__overview-item dt {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	font-weight: 600;
	text-align: start;
	padding: 0;
}

.completed-sheet-modal__overview-item dd {
	margin: 0;
	padding: 0;
	font-variant-numeric: tabular-nums;
	overflow-wrap: anywhere;
}

.completed-sheet-modal__empty {
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 40px 16px;
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
}

@media (width <= 640px) {
	.completed-sheet-modal__overview {
		grid-template-columns: 1fr;
	}
}
</style>
