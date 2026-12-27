<script setup lang="ts">
import { computed } from 'vue'
import { t } from '@nextcloud/l10n'
import { NcChip, NcIconSvgWrapper } from '@nextcloud/vue'
import { mdiCheck, mdiClose } from '@mdi/js'
import { formatSheetDate, formatSheetDateTime } from '@/utils/date'
import { roleKey } from '@/l10n'
import type { Decision, Revision, TransactionDetail } from '@/types/api'

const props = withDefaults(defineProps<{
	transaction: TransactionDetail | null
	revisions?: Revision[]
}>(), {})

const isEmptyDecisions = computed<boolean>(() => {
	const effective = props.transaction?.effectiveDecisions
	if (effective === undefined) return false // unavailable, not empty
	return effective.length === 0
})

const decisionsUnavailable = computed<boolean>(() => {
	return props.transaction != null && props.transaction.effectiveDecisions === undefined
})

const effectiveTimelineDecisions = computed<Decision[]>(() => {
	const decisions = props.transaction?.effectiveDecisions
	if (!decisions) return []
	return decisions.filter((decision) => decision.decision !== 'RETURN')
})

const stageLabelKeys: Record<Decision['stage'], string> = {
	COST_CENTER: 'reviews.decisionStage.costCenter',
	SENIOR: 'reviews.decisionStage.senior',
	FINANCE: 'reviews.decisionStage.finance',
}

const outcomeLabelKeys: Record<Decision['decision'], string> = {
	APPROVE: 'reviews.decision.approve',
	REJECT: 'reviews.decision.reject',
	RETURN: 'reviews.decision.return',
}

const purchaserName = computed<string>(() => {
	const name = props.transaction?.activeRevision?.createdBy?.trim() ?? ''
	return name !== '' ? name : ''
})

function revisionNumber(revisionId?: string): number | string | null {
	if (!revisionId) return null
	return props.revisions?.find((revision) => revision.id === revisionId)?.number ?? revisionId
}

/** The earliest submitted revision (lowest number) for original submission timestamp. */
const firstRevision = computed<Revision | null>(() => {
	const revs = props.revisions
	if (!revs || revs.length === 0) return null
	const sorted = [...revs].sort((a, b) => a.number - b.number)
	return sorted[0] ?? null
})

/** Original submission timestamp from the first revision's activatedAt (authoritative per D3). */
const originalSubmissionTimestamp = computed<string | null>(() => {
	const first = firstRevision.value
	if (!first) return null
	return first.activatedAt ?? null
})
</script>

<template>
	<section class="transaction-information-tab" data-test="transaction-information-tab">
		<!-- Active revision fields -->
		<section v-if="transaction?.activeRevision" class="transaction-information-tab__section" data-test="tab-information-active-revision">
			<h4 class="transaction-information-tab__section-title" data-test="tab-information-active-revision-title">
			{{ t('pettycash', 'transactions.activeRevisionInformation') }}
			</h4>
			<dl class="transaction-information-tab__field-list" data-test="tab-information-active-fields">
				<div class="transaction-information-tab__field" data-test="tab-field-purchaser">
					<dt>{{ t('pettycash', 'transactions.purchaser') }}</dt>
					<dd data-test="tab-field-purchaser-value">
						<span v-if="purchaserName !== ''" class="transaction-information-tab__value">{{ purchaserName }}</span>
						<span v-else class="transaction-information-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.purchaserUnavailable') }}</span>
					</dd>
				</div>
				<div class="transaction-information-tab__field" data-test="tab-field-cost-center">
					<dt>{{ t('pettycash', 'transactions.costCenter') }}</dt>
					<dd data-test="tab-field-cost-center-value" class="transaction-information-tab__value">
						{{ transaction.activeRevision.costCenter.name }}
					</dd>
				</div>
				<div class="transaction-information-tab__field" data-test="tab-field-expense-type">
					<dt>{{ t('pettycash', 'transactions.expenseType') }}</dt>
					<dd data-test="tab-field-expense-type-value" class="transaction-information-tab__value">
						{{ transaction.activeRevision.expenseType.name }}
					</dd>
				</div>
				<div class="transaction-information-tab__field" data-test="tab-field-expense-date">
					<dt>{{ t('pettycash', 'transactions.expenseDate') }}</dt>
					<dd data-test="tab-field-expense-date-value" class="transaction-information-tab__value">
						{{ formatSheetDate(transaction.activeRevision.expenseDate) }}
					</dd>
				</div>
				<div class="transaction-information-tab__field" data-test="tab-field-original-submission">
					<dt>{{ t('pettycash', 'transactions.originalSubmission') }}</dt>
					<dd data-test="tab-field-original-submission-value" class="transaction-information-tab__value">
						<span v-if="originalSubmissionTimestamp" class="transaction-information-tab__value">
							{{ formatSheetDateTime(originalSubmissionTimestamp) }}
						</span>
						<span v-else class="transaction-information-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}</span>
					</dd>
				</div>
				<div class="transaction-information-tab__field" data-test="tab-field-active-revision-submission">
					<dt>{{ t('pettycash', 'transactions.activeRevisionSubmission') }}</dt>
					<dd data-test="tab-field-active-revision-submission-value" class="transaction-information-tab__value">
						<template v-if="transaction.activeRevision.activatedAt !== undefined">
							<span v-if="transaction.activeRevision.activatedAt" class="transaction-information-tab__value">
								{{ formatSheetDateTime(transaction.activeRevision.activatedAt) }}
							</span>
							<span v-else class="transaction-information-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}</span>
						</template>
						<template v-else>
							<span class="transaction-information-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}</span>
						</template>
					</dd>
				</div>
				<div class="transaction-information-tab__field wide" data-test="tab-field-description">
					<dt>{{ t('pettycash', 'transactions.description') }}</dt>
					<dd data-test="tab-field-description-value" class="transaction-information-tab__value wide">
						{{ transaction.activeRevision.description ?? t('pettycash', 'common.notProvided') }}
					</dd>
				</div>
			</dl>
		</section>

		<!-- Effective decisions -->
		<section class="transaction-information-tab__section" data-test="tab-information-effective-decisions">
			<h4 class="transaction-information-tab__section-title" data-test="tab-information-effective-decisions-title">
				{{ t('pettycash', 'transactions.effectiveDecisions') }}
			</h4>
			<p class="transaction-information-tab__decision-note" data-test="tab-information-effective-decisions-note">
				{{ t('pettycash', 'transactions.effectiveDecisionsNote') }}
			</p>

			<p v-if="decisionsUnavailable" class="transaction-information-tab__muted" data-test="tab-information-effective-decisions-unavailable">
				{{ t('pettycash', 'reviews.sheetQueue.unavailableField') }}
			</p>

			<div v-else-if="isEmptyDecisions" class="transaction-information-tab__empty" data-test="tab-information-effective-decisions-empty">
				{{ t('pettycash', 'transactions.noDecisions') }}
			</div>

			<ul v-else class="transaction-information-tab__decision-list" data-test="tab-information-effective-decision-list">
				<li v-for="decision in effectiveTimelineDecisions" :key="decision.id" class="transaction-information-tab__decision-item" data-test="tab-information-effective-decision-item">
					<div class="transaction-information-tab__decision-header">
						<span class="transaction-information-tab__decision-stage" data-test="tab-information-decision-stage">
							{{ t('pettycash', stageLabelKeys[decision.stage]) }}
						</span>
						<NcChip
							v-if="decision.decision === 'APPROVE'"
							variant="success"
							class="transaction-information-tab__decision-chip"
							data-test="tab-information-decision-chip"
						>
							<template #icon>
								<NcIconSvgWrapper :path="mdiCheck" :size="14" aria-hidden="true" />
							</template>
							{{ t('pettycash', outcomeLabelKeys[decision.decision]) }}
						</NcChip>
						<NcChip
							v-else-if="decision.decision === 'REJECT'"
							variant="error"
							class="transaction-information-tab__decision-chip"
							data-test="tab-information-decision-chip"
						>
							<template #icon>
								<NcIconSvgWrapper :path="mdiClose" :size="14" aria-hidden="true" />
							</template>
							{{ t('pettycash', outcomeLabelKeys[decision.decision]) }}
						</NcChip>
						<NcChip
							v-else-if="decision.decision === 'RETURN'"
							variant="warning"
							class="transaction-information-tab__decision-chip"
							data-test="tab-information-decision-chip"
						>
							{{ t('pettycash', outcomeLabelKeys[decision.decision]) }}
						</NcChip>
					</div>
					<div class="transaction-information-tab__decision-meta">
						<strong class="transaction-information-tab__decision-actor" data-test="tab-information-decision-actor">
							{{ decision.actor.displayName }}
						</strong>
						<span class="transaction-information-tab__decision-identity">
							<span class="transaction-information-tab__decision-actor-id" data-test="tab-information-decision-actor-id">{{ decision.actor.userId }}</span>
							<span aria-hidden="true">·</span>
							<span class="transaction-information-tab__decision-role" data-test="tab-information-decision-role">{{ t('pettycash', roleKey(decision.actor.role)) }}</span>
						</span>
					</div>
					<time class="transaction-information-tab__decision-time" data-test="tab-information-decision-time">
						{{ formatSheetDateTime(decision.decidedAt) }}
					</time>
					<div
						v-if="decision.explanation"
						class="transaction-information-tab__decision-explanation"
						data-test="tab-information-decision-explanation"
					>
						{{ decision.explanation }}
					</div>
					<div
						v-if="decision.revisionId !== undefined && decision.revisionId !== null"
						class="transaction-information-tab__decision-revision"
						data-test="tab-information-decision-revision"
					>
						{{ t('pettycash', 'transactions.revision') }} {{ revisionNumber(decision.revisionId) }}
					</div>
				</li>
			</ul>
		</section>

		<!-- Keep the established entry point for active evidence available from the transaction table. -->
		<section class="transaction-information-tab__section transaction-information-tab__section--evidence-hint" data-test="tab-information-evidence-hint">
			<p class="transaction-information-tab__evidence-hint" data-test="tab-information-evidence-hint-text">
				{{ t('pettycash', 'transactions.activeEvidenceInTableHint') }}
			</p>
		</section>

	</section>
</template>

<style scoped>
.transaction-information-tab {
	font-size: var(--font-size-floor);
}

.transaction-information-tab__title {
	margin-block-end: 1rem;
	font-size: var(--font-size-section);
}

.transaction-information-tab__section {
	margin-block-end: 1.5rem;
}

.transaction-information-tab__section-title {
	margin: 0 0 0.75rem;
	font-size: 1rem;
	font-weight: 700;
	color: var(--color-main-text);
}

.transaction-information-tab__field-list {
	display: grid;
	grid-template-columns: repeat(3, minmax(0, 1fr));
	gap: 0;
	margin: 0;
	padding: 0;
	list-style: none;
	border: 1px solid var(--color-border);
	border-radius: 10px;
	overflow: hidden;
	background-color: var(--color-main-background);
}

.transaction-information-tab__field {
	display: block;
	min-inline-size: 0;
	padding: 0.5625rem 0.9375rem;
	border-block-end: 1px solid var(--color-border);
}

.transaction-information-tab__field:nth-child(3n + 2),
.transaction-information-tab__field:nth-child(3n + 3) {
	border-inline-start: 1px solid var(--color-border);
}

.transaction-information-tab__field.wide {
	grid-column: 1 / -1;
	border-inline-start: 0;
	border-block-end: 0;
}

.transaction-information-tab__field dt {
	margin: 0 0 0.1875rem;
	font-size: 0.75rem;
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__field dd {
	margin: 0;
	color: var(--color-main-text);
	font-weight: 600;
	overflow-wrap: anywhere;
}

.transaction-information-tab__value {
	font-weight: 500;
}

.transaction-information-tab__value--unavailable {
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-style: italic;
}

.transaction-information-tab__decision-list {
	display: flex;
	flex-direction: column;
	gap: 0;
	margin: 0;
	padding: 0;
	list-style: none;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
}

.transaction-information-tab__decision-note {
	margin: 0 0 0.75rem;
	font-size: 0.75rem;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__decision-item {
	display: grid;
	grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr) minmax(0, 1.35fr) minmax(0, 0.9fr);
	align-items: start;
	gap: 0.75rem;
	padding: 0.5625rem 0.9375rem;
	border-block-end: 1px solid var(--color-border);
}

.transaction-information-tab__decision-item:last-child {
	border-block-end: none;
}

.transaction-information-tab__decision-header {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	flex-wrap: wrap;
}

.transaction-information-tab__decision-stage {
	font-size: 0.75rem;
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__decision-chip {
	font-size: var(--font-size-floor);
}

.transaction-information-tab__decision-meta {
	display: flex;
	flex-direction: column;
	gap: 0.125rem;
	min-inline-size: 0;
	font-size: 0.75rem;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__decision-actor {
	font-weight: 600;
	color: var(--color-main-text);
}

.transaction-information-tab__decision-actor-id {
	font-family: var(--font-family-monospace, monospace);
}

.transaction-information-tab__decision-identity {
	display: flex;
	flex-wrap: wrap;
	gap: 0.25rem;
	font-size: 0.75rem;
}

.transaction-information-tab__decision-role {
	font-weight: 400;
}

.transaction-information-tab__decision-time {
	grid-column: 4;
	grid-row: 1;
	text-align: end;
	font-variant-numeric: tabular-nums;
	font-size: 0.75rem;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__decision-explanation {
	grid-column: 3;
	grid-row: 1 / span 2;
	margin: 0;
	padding: 0;
	font-size: 0.75rem;
	color: var(--color-text-maxcontrast);
}

.transaction-information-tab__decision-revision {
	grid-column: 4;
	grid-row: 2;
	text-align: end;
	font-size: 0.75rem;
	color: color-mix(in srgb, var(--color-text-maxcontrast) 60%, transparent);
}

.transaction-information-tab__muted,
.transaction-information-tab__empty {
	margin: 0;
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-size: var(--font-size-floor);
	font-style: italic;
}

.transaction-information-tab__evidence-hint {
	margin-block-start: 1rem;
	padding: 0.75rem;
	border-radius: var(--border-radius);
	background-color: var(--color-background-dark);
}

.transaction-information-tab__evidence-hint p {
	margin: 0;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

@media (width <= 390px) {
	.transaction-information-tab__field-list {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.transaction-information-tab__field {
		padding: 0.625rem;
		border-inline-start: 0 !important;
	}

	.transaction-information-tab__field:nth-child(even):not(.wide) {
		border-inline-start: 1px solid var(--color-border) !important;
	}

	.transaction-information-tab__field.wide {
		grid-column: 1 / -1;
	}

	.transaction-information-tab__field.wide dt {
		grid-column: 1 / -1;
	}

	.transaction-information-tab__field.wide dd {
		grid-column: 1 / -1;
	}

	.transaction-information-tab__field {
		display: block;
	}

	.transaction-information-tab__field dt {
		min-width: auto;
		font-size: 0.6875rem;
	}

	.transaction-information-tab__field dd {
		font-size: 0.8125rem;
	}

	.transaction-information-tab__decision-meta {
		grid-column: 2;
		grid-row: 1;
	}

	.transaction-information-tab__decision-time {
		grid-column: 1 / -1;
		grid-row: 3;
		text-align: start;
	}

	.transaction-information-tab__decision-header {
		grid-column: 1;
		grid-row: 1;
	}

	.transaction-information-tab__decision-explanation {
		grid-column: 1 / -1;
		grid-row: 2;
	}

	.transaction-information-tab__decision-revision {
		grid-column: 1 / -1;
		grid-row: 4;
		text-align: start;
	}
}
</style>
