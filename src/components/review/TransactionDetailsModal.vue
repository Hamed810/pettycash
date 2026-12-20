<template>
	<Teleport to="body">
		<div
			v-if="open"
			class="transaction-details-modal-layer"
			:dir="direction"
			data-testid="transaction-details-modal-layer"
		>
			<div
				class="transaction-details-modal-layer__scrim"
				data-testid="transaction-details-modal-scrim"
				@click="onScrimClick"
			/>
			<section
				ref="rootRef"
				class="transaction-details-modal"
				role="dialog"
				aria-modal="true"
				:aria-labelledby="TITLE_ID"
				tabindex="-1"
				data-testid="transaction-details-modal"
				@keydown="onKeydown"
				:style="{ zIndex }"
			>
				<header class="transaction-details-modal__header">
					<div class="transaction-details-modal__titles">
						<p class="transaction-details-modal__eyebrow">
							{{ t('pettycash', 'reviews.quickReview.eyebrow') }}
						</p>
						<h2
							:id="TITLE_ID"
							class="transaction-details-modal__title"
							data-testid="transaction-details-modal-title"
						>
							{{ title }}
						</h2>
					</div>
					<NcButton
						variant="tertiary"
						:disabled="props.busy"
						:aria-label="t('pettycash', 'common.cancel')"
						data-testid="transaction-details-modal-close"
						@click="emit('close')"
					>
						<NcIconSvgWrapper :path="mdiClose" :size="18" />
					</NcButton>
				</header>

				<div class="transaction-details-modal__body" data-testid="transaction-details-modal-body">
					<div v-if="detail === null" class="transaction-details-modal__state">
						<div v-if="readState === 'loading'" class="transaction-details-modal__state--loading" data-testid="modal-loading">
							<NcLoadingIcon :size="32" />
							<p>{{ t('pettycash', 'reviews.quickReview.loading') }}</p>
						</div>

						<div v-else-if="readState === 'forbidden'" class="transaction-details-modal__state transaction-details-modal__state--unavailable" data-testid="modal-forbidden">
							<NcIconSvgWrapper :path="mdiShieldLockOutline" :size="28" aria-hidden="true" />
							<p>{{ t('pettycash', 'reviews.quickReview.drawer.forbidden') }}</p>
						</div>

						<div v-else-if="readState === 'notFound'" class="transaction-details-modal__state transaction-details-modal__state--unavailable" data-testid="modal-not-found">
							<NcIconSvgWrapper :path="mdiAlertCircleOutline" :size="28" aria-hidden="true" />
							<p>{{ t('pettycash', 'reviews.quickReview.drawer.notFound') }}</p>
						</div>

						<div v-else class="transaction-details-modal__state transaction-details-modal__state--unavailable" data-testid="modal-unavailable">
							<NcIconSvgWrapper :path="mdiAlertCircleOutline" :size="28" aria-hidden="true" />
							<p>{{ t('pettycash', 'reviews.quickReview.drawer.loadFailed') }}</p>
						</div>
					</div>

					<template v-else>
						<div class="transaction-details-modal__columns">
							<div class="transaction-details-modal__primary">
								<div data-testid="modal-section-details">
									<dl class="transaction-details-modal__grid" data-testid="modal-details-grid">
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.quickReview.drawer.sheet') }}</dt>
											<dd data-testid="modal-field-sheet">
												<span v-if="sheetTitleAvailable" class="transaction-details-modal__value">
													{{ sheet?.title }}
												</span>
												<span v-else class="transaction-details-modal__value--unavailable">
													{{ t('pettycash', 'reviews.sheetQueue.sheetTitleUnavailable') }}
												</span>
												<CompactIdentifier :value="detail.sheetId" class="transaction-details-modal__reference" />
											</dd>
										</div>
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.quickReview.drawer.purchasedBy') }}</dt>
											<dd data-testid="modal-field-purchaser">
												<span v-if="purchaserName !== ''" class="transaction-details-modal__value">
													{{ purchaserName }} <span class="transaction-details-modal__role">({{ t('pettycash', 'roles.purchaser') }})</span>
												</span>
												<span v-else class="transaction-details-modal__value--unavailable">
													{{ t('pettycash', 'reviews.sheetQueue.purchaserUnavailable') }}
												</span>
											</dd>
										</div>
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.sheetQueue.submitted') }}</dt>
											<dd data-testid="modal-field-submitted">
												<span v-if="submittedLabel !== null" class="transaction-details-modal__value">
													{{ submittedLabel }}
												</span>
												<span v-else class="transaction-details-modal__value--unavailable">
													{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}
												</span>
											</dd>
										</div>
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.quickReview.drawer.merchant') }}</dt>
											<dd class="transaction-details-modal__value--unavailable" data-testid="modal-field-merchant">
												{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
											</dd>
										</div>
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.quickReview.drawer.paidOn') }}</dt>
											<dd class="transaction-details-modal__value--unavailable" data-testid="modal-field-paid-on">
												{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
											</dd>
										</div>
										<div class="transaction-details-modal__item">
											<dt>{{ t('pettycash', 'reviews.quickReview.drawer.method') }}</dt>
											<dd class="transaction-details-modal__value--unavailable" data-testid="modal-field-method">
												{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
											</dd>
										</div>
									</dl>

									<section class="transaction-details-modal__section">
										<h3 class="transaction-details-modal__section-title">
											{{ t('pettycash', 'reviews.quickReview.drawer.tabDescription') }}
										</h3>
										<p class="transaction-details-modal__description" data-testid="modal-description">
											{{ description }}
										</p>
									</section>

									<section class="transaction-details-modal__section" data-testid="modal-section-return-context">
										<h3 class="transaction-details-modal__section-title">
											{{ t('pettycash', 'reviews.quickReview.drawer.returnContext') }}
										</h3>
										<dl class="transaction-details-modal__grid" data-testid="modal-return-context-grid">
											<div class="transaction-details-modal__item">
												<dt>{{ t('pettycash', 'reviews.quickReview.drawer.returningStage') }}</dt>
												<dd data-testid="modal-field-returning-stage">
													<span v-if="returningStageLabel !== null" class="transaction-details-modal__value">
														{{ returningStageLabel }}
													</span>
													<span v-else class="transaction-details-modal__value--unavailable">
														{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
													</span>
												</dd>
											</div>
											<div class="transaction-details-modal__item">
												<dt>{{ t('pettycash', 'reviews.quickReview.drawer.returningReviewer') }}</dt>
												<dd data-testid="modal-field-returning-reviewer">
													<span v-if="returningReviewerName !== ''" class="transaction-details-modal__value">
														{{ returningReviewerName }} <span class="transaction-details-modal__role">({{ returningReviewerRole }})</span>
													</span>
													<span v-else class="transaction-details-modal__value--unavailable">
														{{ t('pettycash', 'reviews.sheetQueue.purchaserUnavailable') }}
													</span>
												</dd>
											</div>
											<div class="transaction-details-modal__item">
												<dt>{{ t('pettycash', 'reviews.quickReview.drawer.returnReason') }}</dt>
												<dd data-testid="modal-field-return-reason">
													<span v-if="returnReason !== null" class="transaction-details-modal__value">
														{{ returnReason }}
													</span>
													<span v-else class="transaction-details-modal__value--unavailable">
														{{ t('pettycash', 'reviews.quickReview.card.noExplanation') }}
													</span>
												</dd>
											</div>
											<div class="transaction-details-modal__item">
												<dt>{{ t('pettycash', 'reviews.quickReview.drawer.returnedAt') }}</dt>
												<dd data-testid="modal-field-returned-at">
													<span v-if="returnedAtLabel !== null" class="transaction-details-modal__value">
														{{ returnedAtLabel }}
													</span>
													<span v-else class="transaction-details-modal__value--unavailable">
														{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}
													</span>
												</dd>
											</div>
											<div class="transaction-details-modal__item">
												<dt>{{ t('pettycash', 'reviews.revisionNumber') }}</dt>
												<dd data-testid="modal-field-active-revision">
													<span class="transaction-details-modal__value">{{ revisionNumber }}</span>
												</dd>
											</div>
										</dl>
									</section>

									<section class="transaction-details-modal__section" data-testid="modal-section-evidence">
										<h3 class="transaction-details-modal__section-title">
											{{ t('pettycash', 'reviews.quickReview.drawer.attachments') }}
											<span v-if="attachments.length > 0" class="transaction-details-modal__attachment-count" data-testid="modal-evidence-count">
												{{ formatNumber(attachments.length) }}
											</span>
										</h3>
										<p v-if="attachments.length === 0" class="transaction-details-modal__caption" data-testid="modal-no-attachments">
											{{ t('pettycash', 'reviews.quickReview.drawer.noAttachments') }}
										</p>
										<ul v-else class="transaction-details-modal__attachments" data-testid="modal-attachments">
											<li v-for="item in attachments" :key="item.id">
												<button
													type="button"
													class="transaction-details-modal__attachment"
													:aria-label="t('pettycash', 'reviews.quickReview.card.opensPreviewNamed', { name: item.name })"
													:data-testid="`modal-attachment-${item.id}`"
													@click="emit('preview', item)"
												>
													<span class="transaction-details-modal__attachment-art">
														<EvidenceTile :item="item" :interactive="false" :icon-size="20" />
													</span>
													<span class="transaction-details-modal__attachment-text">
														<span class="transaction-details-modal__attachment-name">{{ item.name }}</span>
														<span dir="ltr" class="transaction-details-modal__attachment-meta">
															{{ extensionOf(item) }} · {{ formatFileSize(item.sizeBytes) }}
														</span>
													</span>
												</button>
											</li>
										</ul>
									</section>
								</div>

								<div class="transaction-details-modal__secondary">
									<section class="transaction-details-modal__section" data-testid="modal-section-decisions">
										<h3 class="transaction-details-modal__section-title">{{ t('pettycash', 'reviews.priorDecisions') }}</h3>
										<p v-if="effectiveProjectionUnknown" class="transaction-details-modal__effective-unknown" data-testid="modal-effective-unknown">
											{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
										</p>
										<div
											v-for="group in stageDecisionGroups"
											:key="group.stage"
											class="transaction-details-modal__decision-group"
											:data-testid="`modal-decisions-${group.key}`"
										>
											<p v-if="effectiveOutcomeKey(group.stage) !== null" class="transaction-details-modal__effective" :data-testid="`modal-effective-${group.key}`">
												{{ t('pettycash', 'sheets.latestEffectiveOutcome') }}: {{ t('pettycash', effectiveOutcomeKey(group.stage)!) }}
											</p>
											<PriorDecisionHistory
												variant="compact"
												:decisions="group.decisions"
												:heading="t('pettycash', group.stageLabelKey)"
												:empty-text="t('pettycash', 'reviews.decisionStage.noDecision')"
											/>
										</div>
									</section>

									<div class="transaction-details-modal__actions" data-testid="modal-section-actions">
										<ReviewDecideActions
											v-if="showDecideBar"
											:kinds="decideKinds"
											:allowed-actions="detail?.allowedActions ?? null"
											:busy="busy"
											:label="t('pettycash', 'reviews.quickReview.drawer.decideLabel')"
											test-id-prefix="modal-decide"
											@decide="emit('decide', $event)"
										/>
										<p v-if="showDecideBar" class="transaction-details-modal__note" data-testid="modal-decide-note">
											{{ t('pettycash', 'reviews.transactionDrawer.decideNote') }}
										</p>
									</div>
								</div>
							</div>
						</div>
					</template>
				</div>
			</section>
		</div>
	</Teleport>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, useTemplateRef, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import { mdiAlertCircleOutline, mdiClose, mdiShieldLockOutline } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import PriorDecisionHistory from '@/components/review/PriorDecisionHistory.vue'
import ReviewDecideActions from '@/components/review/ReviewDecideActions.vue'
import EvidenceTile from '@/components/review/EvidenceTile.vue'
import CompactIdentifier from '@/components/review/CompactIdentifier.vue'
import { direction } from '@/utils/direction'
import { formatSheetDateTime } from '@/utils/date'
import { formatNumber } from '@/utils/number'
import { useReviewsStore } from '@/stores/reviews'
import type { Decision, Evidence, ManagerTransactionReadState, ManagerTransactionState, TransactionDetail } from '@/types/api'

/**
 * The shared manager transaction-details modal (the approved amendment to the Inline Expanded
 * Transaction). It opens above the mounted Sheet Details Modal and presents a single transaction's
 * full detail — transaction facts, return context, previous decisions separated per stage, evidence
 * bound to exactly one transaction, and the current-stage decide actions — without navigating away
 * from the sheet. The sheet workspace stays mounted behind it; closing restores focus to the
 * invoking transaction control.
 */
interface Props {
	open: boolean
	/** The transaction whose detail the modal presents. */
	transactionId: string
	/** Sheet header facts (title, purchaser, submitted); `null` renders honest unavailable states. */
	sheet?: { title?: string | null; ownerDisplayName?: string | null; submittedAt?: string | null } | null
	/** This manager's state for the transaction; decides whether the current-stage decide bar shows. */
	managerState?: ManagerTransactionState | null
	/** True while a decision for this transaction is submitted, so a second cannot start. */
	busy?: boolean
}

const props = withDefaults(defineProps<Props>(), {
	sheet: null,
	managerState: null,
	busy: false,
})

const emit = defineEmits<{
	close: []
	/** The user confirmed a current-stage decision for the modal's transaction. */
	decide: [kind: 'APPROVE' | 'REJECT' | 'RETURN']
	/** The user asked to preview one of the transaction's evidence documents. */
	preview: [evidence: Evidence]
}>()

const TITLE_ID = 'transaction-details-modal-title'
const FOCUSABLE = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'

const rootRef = useTemplateRef<HTMLElement>('rootRef')
const reviewsStore = useReviewsStore()

let previouslyFocused: HTMLElement | null = null

const detail = computed<TransactionDetail | null>(() => {
	const raw = reviewsStore.managerTransactionDetails
	const valueProp = (raw as { value?: unknown } | null)?.value
	const map = valueProp !== undefined ? valueProp : raw
	return (map as Record<string, TransactionDetail> | undefined)?.[props.transactionId] ?? null
})
const readState = computed(() => {
	const raw = reviewsStore.managerTransactionReads
	const valueProp = (raw as { value?: unknown } | null)?.value
	const map = valueProp !== undefined ? valueProp : raw
	return (map as Record<string, ManagerTransactionReadState> | undefined)?.[props.transactionId] ?? 'loading'
})

/** Fetch the guarded per-transaction detail whenever the modal opens (cached by the store). */
watch(
	() => [props.open, props.transactionId] as const,
	([open]) => {
		if (open) {
			previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null
			void reviewsStore.fetchManagerTransactionDetail(props.transactionId)
		}
	},
	{ immediate: true }
)

onBeforeUnmount(() => {
	if (previouslyFocused !== null && document.contains(previouslyFocused)) {
		previouslyFocused.focus()
	}
	previouslyFocused = null
})

const title = computed(() => {
	const value = detail.value?.activeRevision?.description?.trim() ?? ''
	return value !== '' ? value : t('pettycash', 'reviews.quickReview.card.noDescription')
})

const description = computed(() => {
	const value = detail.value?.activeRevision?.description?.trim() ?? ''
	return value !== '' ? value : t('pettycash', 'reviews.quickReview.card.noDescription')
})

const sheetTitleAvailable = computed(() => (props.sheet?.title?.trim() ?? '') !== '')
const purchaserName = computed(() => props.sheet?.ownerDisplayName?.trim() ?? '')
const submittedLabel = computed(() => {
	const value = props.sheet?.submittedAt
	return typeof value === 'string' && value !== '' ? formatSheetDateTime(value) : null
})

/** Authorized return context: returning stage, reviewer, reason, timestamp, active revision. */
const returnDecision = computed<Decision | null>(() => {
	const tx = detail.value
	if (!tx) return null
	if (tx.latestDecision?.decision === 'RETURN') {
		return tx.latestDecision ?? null
	}
	const returns = (tx.decisions ?? []).filter((decision) => decision.decision === 'RETURN')
	return returns.length > 0 ? (returns[returns.length - 1] ?? null) : null
})

/** The returning review stage label, or `null` when no return decision is available. */
const returningStageLabel = computed<string | null>(() => {
	const decision = returnDecision.value
	if (!decision) return null
	const stageKey = decision.stage === 'COST_CENTER' ? 'costCenter' : decision.stage.toLowerCase()
	return t('pettycash', `reviews.decisionStage.${stageKey}`)
})

/** The returning reviewer's display name, or empty string when unavailable. */
const returningReviewerName = computed<string>(() => {
	const actor = returnDecision.value?.actor
	const name = actor?.displayName?.trim() ?? ''
	return name !== '' ? name : ''
})

/** The returning reviewer's role, or empty string when unavailable. */
const returningReviewerRole = computed<string>(() => {
	const actor = returnDecision.value?.actor
	const role = actor?.role?.trim() ?? ''
	return role !== '' ? role : ''
})

/** The return reason (explanation), or `null` when unavailable. */
const returnReason = computed<string | null>(() => {
	const explanation = returnDecision.value?.explanation
	return typeof explanation === 'string' && explanation.trim() !== '' ? explanation.trim() : null
})

/** The formatted return timestamp, or `null` when unavailable. */
const returnedAtLabel = computed<string | null>(() => {
	const decidedAt = returnDecision.value?.decidedAt
	return typeof decidedAt === 'string' && decidedAt !== '' ? formatSheetDateTime(decidedAt) : null
})

/** The active revision number (1 for initial submissions, >1 for corrected/resubmitted). */
const revisionNumber = computed<number>(() => detail.value?.activeRevision?.number ?? 1)

const attachments = computed(() => detail.value?.evidence ?? [])
function extensionOf(item: Evidence): string {
	const name = item.name ?? ''
	const dot = name.lastIndexOf('.')
	return dot >= 0 && dot < name.length - 1 ? name.slice(dot + 1).toLocaleUpperCase() : '—'
}
function formatFileSize(bytes: number): string {
	if (!Number.isFinite(bytes) || bytes < 0) return '—'
	if (bytes < 1024) return `${formatNumber(bytes)} B`
	if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
	return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

const effectiveProjectionUnknown = computed(() => detail.value?.effectiveDecisions === undefined)

interface DecisionGroup {
	stage: 'COST_CENTER' | 'SENIOR' | 'FINANCE'
	key: string
	stageLabelKey: string
	decisions: Decision[]
}

const stageDecisionGroups = computed<DecisionGroup[]>(() => {
	const decisions = detail.value?.decisions ?? []
	return [
		{ stage: 'COST_CENTER', key: 'cost-center', stageLabelKey: 'reviews.decisionStage.costCenter', decisions: decisions.filter((decision) => decision.stage === 'COST_CENTER') },
		{ stage: 'SENIOR', key: 'senior-manager', stageLabelKey: 'reviews.decisionStage.senior', decisions: decisions.filter((decision) => decision.stage === 'SENIOR') },
		{ stage: 'FINANCE', key: 'finance-manager', stageLabelKey: 'reviews.decisionStage.finance', decisions: decisions.filter((decision) => decision.stage === 'FINANCE') },
	]
})

const effectiveOutcomeKey = (stage: DecisionGroup['stage']): string | null => {
	const effective = detail.value?.effectiveDecisions
	if (effective === undefined) return null
	const decision = effective.find((d) => d.stage === stage)
	return decision ? (decision.decision === 'REJECT' ? 'reviews.outcome.rejected' : 'reviews.outcome.approved') : null
}

const decideKinds: ('APPROVE' | 'REJECT' | 'RETURN')[] = ['REJECT', 'RETURN', 'APPROVE']
const showDecideBar = computed(() => props.managerState === 'AWAITING_MANAGER_DECISION')

function onScrimClick(): void {
	if (props.busy) return
	emit('close')
}

function onKeydown(event: KeyboardEvent): void {
	if (event.key === 'Escape') {
		event.preventDefault()
		event.stopPropagation()
		emit('close')
		return
	}
	if (event.key !== 'Tab' || !rootRef.value) return
	const nodes = Array.from(rootRef.value.querySelectorAll<HTMLElement>(FOCUSABLE)).filter(
		(node) => !(node as HTMLButtonElement | HTMLTextAreaElement).disabled
	)
	if (nodes.length === 0) return
	const first = nodes[0] as HTMLElement
	const last = nodes[nodes.length - 1] as HTMLElement
	if (event.shiftKey && (document.activeElement === first || document.activeElement === rootRef.value)) {
		event.preventDefault()
		last.focus()
	} else if (!event.shiftKey && document.activeElement === last) {
		event.preventDefault()
		first.focus()
	}
}

/** T036-style focus lifecycle: trap focus in the dialog on open, restore to the invoker on close. */
watch(
	() => props.open,
	(open) => {
		if (open) {
			void nextTick(() => rootRef.value?.focus())
		} else if (previouslyFocused !== null) {
			previouslyFocused.focus()
			previouslyFocused = null
		}
	}
)

const zIndex = 1600
</script>

<style scoped>
.transaction-details-modal-layer {
	position: fixed;
	inset-block: var(--header-height, 50px) 0;
	inset-inline: 0;
	z-index: 1600;
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 16px;
	font-size: var(--font-size-floor);
}

.transaction-details-modal-layer__scrim {
	position: absolute;
	inset: 0;
	background-color: var(--pettycash-scrim, color-mix(in srgb, black 55%, transparent));
}

.transaction-details-modal {
	position: relative;
	display: flex;
	flex-direction: column;
	inline-size: min(52rem, 100%);
	max-block-size: 100%;
	overflow: auto;
	border-radius: 14px;
	background-color: var(--color-main-background);
	box-shadow: 0 12px 40px color-mix(in srgb, black 30%, transparent);
	contain: layout style;
}

.transaction-details-modal__header {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 12px;
	padding: 16px 18px 12px;
	border-block-end: 1px solid var(--color-border);
	flex-shrink: 0;
}

.transaction-details-modal__titles {
	min-inline-size: 0;
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.transaction-details-modal__eyebrow {
	margin: 0 0 2px;
	color: var(--color-primary-element);
	font-weight: 700;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	font-size: var(--font-size-floor);
}

.transaction-details-modal__title {
	margin: 0;
	font-size: var(--font-size-section);
	font-weight: 700;
	line-height: 1.25;
	overflow-wrap: anywhere;
	min-inline-size: 0;
}

.transaction-details-modal__body {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 14px 18px;
	overflow: auto;
	min-inline-size: 0;
	max-block-size: 100%;
}

.transaction-details-modal__state {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	text-align: center;
	padding: 24px 16px;
	gap: 10px;
	color: var(--color-text-maxcontrast);
}

.transaction-details-modal__state--unavailable {
	opacity: 0.9;
}

.transaction-details-modal__columns {
	display: flex;
	flex-direction: column;
	gap: 14px;
	width: 100%;
}

.transaction-details-modal__primary {
	min-inline-size: 0;
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.transaction-details-modal__secondary {
	min-inline-size: 0;
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.transaction-details-modal__grid {
	display: grid;
	grid-template-columns: 1fr 2fr;
	gap: 8px 16px;
	margin: 0;
	min-inline-size: 0;
}

.transaction-details-modal__item {
	display: contents;
	min-inline-size: 0;
}

.transaction-details-modal__item dt {
	margin: 0;
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
}

.transaction-details-modal__item dd {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-main-text);
	overflow-wrap: anywhere;
	min-width: 0;
}

.transaction-details-modal__value {
	overflow-wrap: anywhere;
}

.transaction-details-modal__value--unavailable {
	color: var(--color-text-maxcontrast);
	opacity: 0.6;
	overflow-wrap: anywhere;
}

.transaction-details-modal__reference {
	font-family: monospace;
	unicode-bidi: isolate;
	overflow-wrap: anywhere;
}

.transaction-details-modal__role {
	font-weight: 500;
	opacity: 0.8;
	overflow-wrap: anywhere;
}

.transaction-details-modal__section {
	display: flex;
	flex-direction: column;
	gap: 8px;
	min-inline-size: 0;
}

.transaction-details-modal__section-title {
	margin: 0;
	font-size: var(--font-size-section);
	font-weight: 700;
	overflow-wrap: anywhere;
}

.transaction-details-modal__description {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-main-text);
	line-height: 1.5;
	overflow-wrap: anywhere;
	white-space: pre-wrap;
}

.transaction-details-modal__attachment-count {
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-primary-element);
	overflow-wrap: anywhere;
}

.transaction-details-modal__caption {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.transaction-details-modal__attachments {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
	min-inline-size: 0;
}

.transaction-details-modal__attachment {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 8px 10px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background-color: var(--color-main-background);
	color: inherit;
	font-size: var(--font-size-floor);
	cursor: pointer;
	text-align: start;
	overflow-wrap: anywhere;
	transition: border-color 0.15s ease, background-color 0.15s ease;
	width: 100%;
}

.transaction-details-modal__attachment:hover,
.transaction-details-modal__attachment:focus-visible {
	border-color: var(--color-primary-element);
	background-color: color-mix(in srgb, var(--color-primary-element) 8%, var(--color-main-background));
}

.transaction-details-modal__attachment:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.transaction-details-modal__attachment-art {
	flex: none;
	inline-size: 36px;
	block-size: 36px;
}

.transaction-details-modal__attachment-text {
	display: flex;
	flex-direction: column;
	gap: 2px;
	min-inline-size: 0;
}

.transaction-details-modal__attachment-name {
	font-weight: 600;
	overflow-wrap: anywhere;
}

.transaction-details-modal__attachment-meta {
	font-size: var(--font-size-smallest);
	color: var(--color-text-maxcontrast);
	opacity: 0.8;
	overflow-wrap: anywhere;
}

.transaction-details-modal__effective-unknown {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	opacity: 0.6;
}

.transaction-details-modal__decision-group {
	display: flex;
	flex-direction: column;
	gap: 6px;
	min-inline-size: 0;
	border: 1px solid var(--color-border);
	border-radius: 10px;
	padding: 10px 12px;
	background-color: var(--color-background-hover);
}

.transaction-details-modal__effective {
	margin: 0 0 6px;
	font-size: var(--font-size-floor);
	font-weight: 700;
	overflow-wrap: anywhere;
}

.transaction-details-modal__actions {
	display: flex;
	flex-direction: column;
	gap: 10px;
	min-inline-size: 0;
}

.transaction-details-modal__note {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.transaction-details-modal__footer {
	display: none;
}

@media (width <= 640px) {
	.transaction-details-modal-layer {
		padding: 0;
		inset-block: 0;
		align-items: stretch;
		justify-content: stretch;
	}

	.transaction-details-modal {
		inline-size: 100%;
		max-block-size: 100%;
		block-size: 100%;
		border-radius: 0;
		height: 100%;
	}

	.transaction-details-modal__header {
		padding: 12px 16px 10px;
	}

	.transaction-details-modal__body {
		padding: 12px 16px;
	}

	.transaction-details-modal__columns {
		gap: 10px;
	}

	.transaction-details-modal__primary,
	.transaction-details-modal__secondary {
		gap: 10px;
	}

	.transaction-details-modal__grid {
		grid-template-columns: 1fr;
		gap: 6px 12px;
	}

	.transaction-details-modal__attachment {
		min-block-size: 44px;
	}

	.transaction-details-modal__actions :deep(.button-vue) {
		min-block-size: 44px;
		justify-content: center;
	}
}

@media (prefers-reduced-motion: reduce) {
	.transaction-details-modal,
	.transaction-details-modal * {
		transition: none !important;
		animation: none !important;
	}
}
</style>
