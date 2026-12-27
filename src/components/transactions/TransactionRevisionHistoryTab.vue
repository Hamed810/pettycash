<script setup lang="ts">
import { computed, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { formatMoney } from '@/utils/money'
import { formatSheetDate, formatSheetDateTime } from '@/utils/date'
import PriorDecisionHistory from '@/components/review/PriorDecisionHistory.vue'
import EvidencePreview from '@/components/evidence/EvidencePreview.vue'
import { getEvidenceContent } from '@/services/evidenceApi'
import type { Decision, Evidence, Revision, TransactionDetail } from '@/types/api'

const props = withDefaults(defineProps<{
	transaction: TransactionDetail | null
	revisions: Revision[]
}>(), {
	revisions: () => [] as Revision[]
})

/** All revisions sorted newest first (active included as the newest). */
const allRevisions = computed<Revision[]>(() => {
	return [...props.revisions].sort((a, b) => b.number - a.number)
})

/** Historical revisions only (active excluded), newest first. */
const historicalRevisions = computed<Revision[]>(() => {
	return allRevisions.value.filter((revision) => !revision.active)
})

/** Decisions grouped by revisionId from the transaction detail. */
const decisionsByRevision = computed<Map<string | null, Decision[]>>(() => {
	const map = new Map<string | null, Decision[]>()
	;(props.transaction?.decisions ?? []).forEach((decision) => {
		const key = decision.revisionId ?? null
		const existing = map.get(key) ?? []
		map.set(key, [...existing, decision])
	})
	return map
})

/** The most recent non-RETURN decision on a revision determines its historical outcome. */
function historicalOutcome(revision: Revision): 'APPROVED' | 'REJECTED' | null {
	const decisions = decisionsByRevision.value.get(revision.id) ?? []
	const nonReturn = [...decisions].filter((d) => d.decision !== 'RETURN')
	if (nonReturn.length === 0) return null
	// Last non-return decision by timestamp
	nonReturn.sort((a, b) => a.decidedAt.localeCompare(b.decidedAt))
	return nonReturn[nonReturn.length - 1]!.decision === 'APPROVE' ? 'APPROVED' : 'REJECTED'
}

function decisionsForRevision(revision: Revision): Decision[] {
	return decisionsByRevision.value.get(revision.id) ?? []
}

/** Evidence for a revision, distinguishing unavailable (null) from empty ([]). */
function evidenceForRevision(revision: Revision): Evidence[] | null {
	if (revision.evidence === null || revision.evidence === undefined) return null
	return revision.evidence
}

/** Whether evidence membership is unavailable for this revision. */
function evidenceUnavailable(revision: Revision): boolean {
	return revision.evidence === null || revision.evidence === undefined
}

/** Whether evidence membership is confirmed empty for this revision. */
function evidenceEmpty(revision: Revision): boolean {
	return Array.isArray(revision.evidence) && revision.evidence.length === 0
}

/** The subsequent (newer) revision for a given revision, including the active revision. */
function subsequentRevision(revision: Revision): Revision | null {
	const sorted = allRevisions.value
	const index = sorted.findIndex((r) => r.id === revision.id)
	if (index <= 0) return null
	return sorted[index - 1] ?? null
}

/** Compare evidence between this revision and the subsequent revision. */
function evidenceChanges(revision: Revision): {
	added: Evidence[]
	deactivated: Evidence[]
	unchanged: Evidence[]
	unavailable: boolean
} {
	const subsequent = subsequentRevision(revision)
	if (!subsequent) return { added: [], deactivated: [], unchanged: [], unavailable: false }

	const thisEvs = evidenceForRevision(revision)
	const subsequentEvs = evidenceForRevision(subsequent)

	// If either membership dataset is unavailable, we cannot calculate definitive changes.
	if (thisEvs === null || subsequentEvs === null) {
		return { added: [], deactivated: [], unchanged: [], unavailable: true }
	}

	const thisById = new Map(thisEvs.map((e) => [e.id, e]))
	const subsequentById = new Map(subsequentEvs.map((e) => [e.id, e]))

	const added: Evidence[] = []
	const deactivated: Evidence[] = []
	const unchanged: Evidence[] = []

	subsequentEvs.forEach((ev) => {
		if (!thisById.has(ev.id)) added.push(ev)
		else unchanged.push(ev)
	})

	thisEvs.forEach((ev) => {
		if (!subsequentById.has(ev.id)) deactivated.push(ev)
	})

	return { added, deactivated, unchanged, unavailable: false }
}

/** Field changes between this revision and the subsequent revision. */
function fieldChanges(revision: Revision): {
	amountChanged: boolean
	expenseDateChanged: boolean
	descriptionChanged: boolean
	costCenterChanged: boolean
	expenseTypeChanged: boolean
} {
	const subsequent = subsequentRevision(revision)
	if (!subsequent) {
		return {
			amountChanged: false,
			expenseDateChanged: false,
			descriptionChanged: false,
			costCenterChanged: false,
			expenseTypeChanged: false,
		}
	}
	return {
		amountChanged: revision.amount.amountMinor !== subsequent.amount.amountMinor,
		expenseDateChanged: revision.expenseDate !== subsequent.expenseDate,
		descriptionChanged: revision.description !== subsequent.description,
		costCenterChanged: revision.costCenter.name !== subsequent.costCenter.name,
		expenseTypeChanged: revision.expenseType.name !== subsequent.expenseType.name,
	}
}

const showEvidencePreview = ref(false)
const previewEvidence = ref<Pick<Evidence, 'id' | 'name' | 'mediaType' | 'active'> | null>(null)

function openEvidencePreview(ev: Evidence): void {
	previewEvidence.value = { id: ev.id, name: ev.name, mediaType: ev.mediaType, active: ev.active }
	showEvidencePreview.value = true
}

function closeEvidencePreview(): void {
	showEvidencePreview.value = false
	previewEvidence.value = null
}

async function downloadEvidence(ev: Evidence): Promise<void> {
	try {
		const blob = await getEvidenceContent(ev.id, 'attachment')
		const url = URL.createObjectURL(blob)
		const a = document.createElement('a')
		a.href = url
		a.download = ev.name
		document.body.appendChild(a)
		a.click()
		document.body.removeChild(a)
		URL.revokeObjectURL(url)
	} catch {
		// Download failure is shown honestly by the browser; no silent fallback.
	}
}
</script>

<template>
	<section class="transaction-revision-history-tab" data-test="transaction-revision-history-tab">
		<h3 class="transaction-revision-history-tab__title" data-test="tab-revisions-title">
			{{ t('pettycash', 'transactions.previousVersions') }}
		</h3>

		<div v-if="historicalRevisions.length === 0" class="transaction-revision-history-tab__empty" data-test="tab-revisions-empty">
			{{ t('pettycash', 'transactions.noPreviousVersions') }}
		</div>

		<div v-else class="transaction-revision-history-tab__timeline" data-test="tab-revisions-timeline">
			<div
				v-for="revision in historicalRevisions"
				:key="revision.id"
				class="transaction-revision-history-tab__revision-card"
				data-test="tab-revision-card"
			>
				<div class="transaction-revision-history-tab__revision-header">
					<span class="transaction-revision-history-tab__revision-number" data-test="tab-revision-number">
						{{ t('pettycash', 'transactions.revision') }} {{ revision.number }}
					</span>
					<span class="transaction-revision-history-tab__revision-badge" data-test="tab-revision-badge">
						{{ t('pettycash', 'audit.revisionHistorical') }}
					</span>
					<span class="transaction-revision-history-tab__revision-outcome" data-test="tab-revision-outcome">
						{{ historicalOutcome(revision) ?? t('pettycash', 'reviews.decisionStage.noDecision') }}
					</span>
				</div>

				<dl class="transaction-revision-history-tab__field-list" data-test="tab-revision-fields">
					<div class="transaction-revision-history-tab__field" data-test="tab-field-amount">
						<dt>{{ t('pettycash', 'transactions.amount') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-amount-value">
							{{ formatMoney(revision.amount) }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-purchaser">
						<dt>{{ t('pettycash', 'transactions.purchaser') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-purchaser-value">
							{{ revision.createdBy ?? t('pettycash', 'reviews.sheetQueue.purchaserUnavailable') }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-cost-center">
						<dt>{{ t('pettycash', 'transactions.costCenter') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-cost-center-value">
							{{ revision.costCenter.name }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-expense-type">
						<dt>{{ t('pettycash', 'transactions.expenseType') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-expense-type-value">
							{{ revision.expenseType.name }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-expense-date">
						<dt>{{ t('pettycash', 'transactions.expenseDate') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-expense-date-value">
							{{ formatSheetDate(revision.expenseDate) }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-description">
						<dt>{{ t('pettycash', 'transactions.description') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-description-value">
							{{ revision.description ?? t('pettycash', 'common.notProvided') }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-revision-created">
						<dt>{{ t('pettycash', 'transactions.revisionCreated') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-revision-created-value">
							{{ formatSheetDateTime(revision.createdAt) }}
						</dd>
					</div>
					<div class="transaction-revision-history-tab__field" data-test="tab-field-submitted">
						<dt>{{ t('pettycash', 'transactions.revisionSubmitted') }}</dt>
						<dd class="transaction-revision-history-tab__value" data-test="tab-field-submitted-value">
							<template v-if="revision.activatedAt !== undefined">
								<span v-if="revision.activatedAt" class="transaction-revision-history-tab__value">
									{{ formatSheetDateTime(revision.activatedAt) }}
								</span>
								<span v-else class="transaction-revision-history-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}</span>
							</template>
							<template v-else>
								<span class="transaction-revision-history-tab__value--unavailable">{{ t('pettycash', 'reviews.sheetQueue.submittedUnavailable') }}</span>
							</template>
						</dd>
					</div>
				</dl>

				<!-- Historical decisions -->
				<section v-if="decisionsForRevision(revision).length" class="transaction-revision-history-tab__decisions" data-test="tab-revision-decisions">
					<h4 class="transaction-revision-history-tab__section-title" data-test="tab-revision-decisions-title">
						{{ t('pettycash', 'transactions.historicalDecisions') }}
					</h4>
					<PriorDecisionHistory
						:decisions="decisionsForRevision(revision)"
						:heading="null"
						variant="compact"
					/>
				</section>

				<!-- Historical evidence -->
				<section class="transaction-revision-history-tab__evidence" data-test="tab-revision-evidence">
					<h4 class="transaction-revision-history-tab__section-title" data-test="tab-revision-evidence-title">
						{{ t('pettycash', 'transactions.historicalEvidence') }}
					</h4>

					<div v-if="evidenceUnavailable(revision)" class="transaction-revision-history-tab__evidence-unavailable" data-test="tab-revision-evidence-unavailable">
						{{ t('pettycash', 'transactions.evidenceMembershipUnavailable') }}
					</div>

					<div v-else-if="evidenceEmpty(revision)" class="transaction-revision-history-tab__evidence-empty" data-test="tab-revision-evidence-empty">
						{{ t('pettycash', 'transactions.noEvidence') }}
					</div>

					<ul v-else class="transaction-revision-history-tab__evidence-list" data-test="tab-revision-evidence-list">
						<li
							v-for="ev in evidenceForRevision(revision) ?? []"
							:key="ev.id"
							class="transaction-revision-history-tab__evidence-item"
							data-test="tab-revision-evidence-item"
						>
							<span class="transaction-revision-history-tab__evidence-name" data-test="tab-revision-evidence-name">
								{{ ev.name }}
							</span>
							<span class="transaction-revision-history-tab__evidence-status" data-test="tab-revision-evidence-status">
								{{ ev.active ? t('pettycash', 'common.active') : t('pettycash', 'reviews.deactivated') }}
							</span>
							<span
								v-if="ev.deactivatedAt"
								class="transaction-revision-history-tab__evidence-deactivated"
								data-test="tab-revision-evidence-deactivated"
							>
								{{ t('pettycash', 'evidence.deactivatedAt') }} {{ formatSheetDateTime(ev.deactivatedAt ?? '') }}
								<span v-if="ev.deactivatedBy">
									{{ t('pettycash', 'transactions.deactivatedBy', { actor: ev.deactivatedBy }) }}
								</span>
							</span>
							<button
								v-if="ev.active"
								type="button"
								class="transaction-revision-history-tab__evidence-preview"
								data-test="tab-revision-evidence-preview"
								:aria-label="t('pettycash', 'evidence.previewNamed', { name: ev.name })"
								@click="openEvidencePreview(ev)"
							>
								{{ t('pettycash', 'evidence.preview') }}
							</button>
							<button
								v-if="ev.active"
								type="button"
								class="transaction-revision-history-tab__evidence-download"
								data-test="tab-revision-evidence-download"
								:aria-label="t('pettycash', 'evidence.downloadNamed', { name: ev.name })"
								@click="downloadEvidence(ev)"
							>
								{{ t('pettycash', 'evidence.download') }}
							</button>
						</li>
					</ul>
				</section>

				<!-- Subsequent revision changes -->
				<section
					v-if="subsequentRevision(revision)"
					class="transaction-revision-history-tab__changes"
					data-test="tab-revision-changes"
				>
					<h4 class="transaction-revision-history-tab__section-title" data-test="tab-revision-changes-title">
						{{ t('pettycash', 'transactions.subsequentChanges') }}
					</h4>
					<dl class="transaction-revision-history-tab__change-list" data-test="tab-revision-change-list">
						<template v-if="fieldChanges(revision).amountChanged">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-amount">
								<dt>{{ t('pettycash', 'transactions.amount') }}</dt>
								<dd class="transaction-revision-history-tab__change-previous">
									{{ formatMoney(revision.amount) }}
								</dd>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ formatMoney(subsequentRevision(revision)!.amount) }}
								</dd>
							</div>
						</template>
						<template v-if="fieldChanges(revision).expenseDateChanged">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-expense-date">
								<dt>{{ t('pettycash', 'transactions.expenseDate') }}</dt>
								<dd class="transaction-revision-history-tab__change-previous">
									{{ formatSheetDate(revision.expenseDate) }}
								</dd>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ formatSheetDate(subsequentRevision(revision)!.expenseDate) }}
								</dd>
							</div>
						</template>
						<template v-if="fieldChanges(revision).descriptionChanged">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-description">
								<dt>{{ t('pettycash', 'transactions.description') }}</dt>
								<dd class="transaction-revision-history-tab__change-previous">
									{{ revision.description ?? t('pettycash', 'common.notProvided') }}
								</dd>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ subsequentRevision(revision)!.description ?? t('pettycash', 'common.notProvided') }}
								</dd>
							</div>
						</template>
						<template v-if="fieldChanges(revision).costCenterChanged">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-cost-center">
								<dt>{{ t('pettycash', 'transactions.costCenter') }}</dt>
								<dd class="transaction-revision-history-tab__change-previous">
									{{ revision.costCenter.name }}
								</dd>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ subsequentRevision(revision)!.costCenter.name }}
								</dd>
							</div>
						</template>
						<template v-if="fieldChanges(revision).expenseTypeChanged">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-expense-type">
								<dt>{{ t('pettycash', 'transactions.expenseType') }}</dt>
								<dd class="transaction-revision-history-tab__change-previous">
									{{ revision.expenseType.name }}
								</dd>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ subsequentRevision(revision)!.expenseType.name }}
								</dd>
							</div>
						</template>
						<template v-if="evidenceChanges(revision).added.length > 0">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-evidence-added">
								<dt>{{ t('pettycash', 'transactions.evidenceAdded') }}</dt>
								<dd class="transaction-revision-history-tab__change-subsequent">
									<ul class="transaction-revision-history-tab__evidence-names">
										<li v-for="ev in evidenceChanges(revision).added" :key="ev.id">
											{{ ev.name }}
										</li>
									</ul>
								</dd>
							</div>
						</template>
						<template v-if="evidenceChanges(revision).deactivated.length > 0">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-evidence-deactivated">
								<dt>{{ t('pettycash', 'transactions.evidenceDeactivated') }}</dt>
								<dd class="transaction-revision-history-tab__change-subsequent">
									<ul class="transaction-revision-history-tab__evidence-names">
										<li v-for="ev in evidenceChanges(revision).deactivated" :key="ev.id">
											{{ ev.name }}
										</li>
									</ul>
								</dd>
							</div>
						</template>
						<template v-if="evidenceChanges(revision).unchanged.length > 0">
							<div class="transaction-revision-history-tab__change-item" data-test="tab-change-evidence-unchanged">
								<dt>{{ t('pettycash', 'transactions.evidenceUnchanged') }}</dt>
								<dd class="transaction-revision-history-tab__change-subsequent">
									{{ evidenceChanges(revision).unchanged.length }} {{ t('pettycash', 'transactions.evidenceItems') }}
								</dd>
							</div>
						</template>
						<div v-if="subsequentRevision(revision)!.activatedAt" class="transaction-revision-history-tab__change-item" data-test="tab-change-subsequent-submission">
							<dt>{{ t('pettycash', 'transactions.subsequentSubmission') }}</dt>
							<dd class="transaction-revision-history-tab__change-subsequent">
								{{ formatSheetDateTime(subsequentRevision(revision)!.activatedAt) }}
							</dd>
						</div>
					</dl>
				</section>
			</div>
		</div>
	</section>

	<EvidencePreview
		:evidence="previewEvidence"
		:open="showEvidencePreview"
		@close="closeEvidencePreview" />
</template>

<style scoped>
.transaction-revision-history-tab {
	font-size: var(--font-size-floor);
}

.transaction-revision-history-tab__title {
	margin-block-end: 1rem;
	font-size: var(--font-size-section);
}

.transaction-revision-history-tab__empty {
	margin-block: 1rem;
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-size: var(--font-size-floor);
	font-style: italic;
	text-align: center;
}

.transaction-revision-history-tab__timeline {
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.transaction-revision-history-tab__revision-card {
	padding: 1rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
}

.transaction-revision-history-tab__revision-header {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.5rem;
	margin-block-end: 0.75rem;
	border-block-end: 1px solid var(--color-border);
	padding-block-end: 0.75rem;
}

.transaction-revision-history-tab__revision-number {
	font-size: var(--font-size-emphasis);
	font-weight: 700;
	color: var(--color-main-text);
}

.transaction-revision-history-tab__revision-badge {
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background-color: color-mix(in srgb, var(--color-text-maxcontrast) 8%, transparent);
	padding: 0.15rem 0.6rem;
	border-radius: var(--border-radius);
	text-transform: uppercase;
}

.transaction-revision-history-tab__revision-outcome {
	margin-inline-start: auto;
	font-size: var(--font-size-floor);
	font-weight: 600;
}

.transaction-revision-history-tab__field-list {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.transaction-revision-history-tab__field {
	display: flex;
	gap: 1rem;
	flex-wrap: wrap;
}

.transaction-revision-history-tab__field dt {
	margin: 0;
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
	flex-shrink: 0;
	min-width: 13rem;
}

.transaction-revision-history-tab__field dd {
	margin: 0;
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
	flex: 1;
	min-inline-size: 0;
}

.transaction-revision-history-tab__value {
	font-weight: 500;
}

.transaction-revision-history-tab__value--unavailable {
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-style: italic;
}

.transaction-revision-history-tab__decisions,
.transaction-revision-history-tab__evidence,
.transaction-revision-history-tab__changes {
	margin-block-start: 1rem;
	padding-block-start: 0.75rem;
	border-block-start: 1px solid var(--color-border);
}

.transaction-revision-history-tab__section-title {
	margin: 0 0 0.5rem;
	font-size: var(--font-size-floor);
	font-weight: 700;
	color: var(--color-main-text);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.transaction-revision-history-tab__evidence-list {
	display: flex;
	flex-direction: column;
	gap: 0.4rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.transaction-revision-history-tab__evidence-item {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 0.5rem;
	padding: 0.4rem 0;
	border-block-end: 1px solid var(--color-border);
}

.transaction-revision-history-tab__evidence-item:last-child {
	border-block-end: none;
}

.transaction-revision-history-tab__evidence-name {
	font-weight: 500;
}

.transaction-revision-history-tab__evidence-status {
	font-size: var(--font-size-floor);
}

.transaction-revision-history-tab__evidence-revision {
	font-family: var(--font-family-monospace, monospace);
	font-size: var(--font-size-floor);
	color: color-mix(in srgb, var(--color-text-maxcontrast) 60%, transparent);
}

.transaction-revision-history-tab__evidence-deactivated {
	font-size: var(--font-size-floor);
	color: color-mix(in srgb, var(--color-error) 70%, transparent);
	font-style: italic;
}

.transaction-revision-history-tab__evidence-unavailable,
.transaction-revision-history-tab__evidence-empty {
	margin: 0;
	font-size: var(--font-size-floor);
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-style: italic;
}

.transaction-revision-history-tab__change-list {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	margin: 0;
	padding: 0;
	list-style: none;
}

.transaction-revision-history-tab__change-item {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
}

.transaction-revision-history-tab__change-item dt {
	margin: 0;
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
	flex-shrink: 0;
	min-width: 13rem;
}

.transaction-revision-history-tab__change-item dd {
	margin: 0;
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
	flex: 1;
	min-inline-size: 0;
}

.transaction-revision-history-tab__change-previous {
	color: color-mix(in srgb, var(--color-text-maxcontrast) 60%, transparent);
	font-family: var(--font-family-monospace, monospace);
}

.transaction-revision-history-tab__change-subsequent {
	font-weight: 600;
	color: var(--color-main-text);
	font-family: var(--font-family-monospace, monospace);
}

.transaction-revision-history-tab__evidence-names {
	margin: 0.25rem 0 0 1rem;
	padding: 0;
	list-style: disc;
	font-size: var(--font-size-floor);
}

.transaction-revision-history-tab__evidence-names li {
	margin-block: 0.15rem;
}

@media (width <= 390px) {
	.transaction-revision-history-tab__field {
		flex-direction: column;
	}

	.transaction-revision-history-tab__field dt {
		min-width: auto;
	}

	.transaction-revision-history-tab__change-item {
		flex-direction: column;
	}

	.transaction-revision-history-tab__change-item dt {
		min-width: auto;
	}
}
</style>