<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { t } from '@nextcloud/l10n'
import { fetchRevisions, fetchAudit } from '@/services/reviewsApi'
import { fetchTransactionForReview } from '@/services/reviewsApi'
import type { Revision, AuditEvent, Decision, Evidence } from '@/types/api'
import { formatMoney } from '@/utils/money'
import { formatSheetDate, formatSheetDateTime } from '@/utils/date'
import { stageKey } from '@/l10n'
import PriorDecisionHistory from '@/components/review/PriorDecisionHistory.vue'

export interface RevisionComparison {
	field: string
	label: string
	before: string | null
	after: string | null
	changed: boolean
}

const props = defineProps<{
	transactionId?: string | null
	revisions?: Revision[]
}>()
const emit = defineEmits(['revision-selected'])

const isLoading = ref(false)
const loadError = ref<string | null>(null)
const fetchedRevisions = ref<Revision[] | null>(null)
const fetchedAudit = ref<AuditEvent[] | null>(null)
const fetchedDetail = ref<{ decisions: Decision[]; evidence: Evidence[] } | null>(null)
const selectedRevisionId = ref<string | null>(null)
const compareRevisionId = ref<string | null>(null)
const comparing = computed(() => !!compareRevisionId.value)

const revisions = computed<Revision[]>(() => props.revisions ?? fetchedRevisions.value ?? [])
const selectedRevision = computed<Revision | null>(() =>
	revisions.value.find((r) => r.id === selectedRevisionId.value) ?? null
)
const compareRevision = computed<Revision | null>(() =>
	revisions.value.find((r) => r.id === compareRevisionId.value) ?? null
)

/** Decisions from the transaction detail, grouped by revisionId. */
const decisionsByRevision = computed<Map<string | null, Decision[]>>(() => {
	const map = new Map<string | null, Decision[]>()
	;(fetchedDetail.value?.decisions ?? []).forEach((decision) => {
		const key = decision.revisionId ?? null
		const existing = map.get(key) ?? []
		map.set(key, [...existing, decision])
	})
	return map
})

/** Audit events grouped by revisionId. */
const auditByRevision = computed<Map<string | null, AuditEvent[]>>(() => {
	const map = new Map<string | null, AuditEvent[]>()
	;(fetchedAudit.value ?? []).forEach((event) => {
		const key = event.revisionId ?? null
		const existing = map.get(key) ?? []
		map.set(key, [...existing, event])
	})
	return map
})

/** Evidence grouped by revisionId. */
const evidenceByRevision = computed<Map<string | null, Evidence[]>>(() => {
	const map = new Map<string | null, Evidence[]>()
	;(fetchedDetail.value?.evidence ?? []).forEach((evidence) => {
		const key = evidence.revisionId ?? null
		const existing = map.get(key) ?? []
		map.set(key, [...existing, evidence])
	})
	return map
})

const decisionsForSelected = computed<Decision[]>(() => {
	if (!selectedRevision.value) return []
	return decisionsByRevision.value.get(selectedRevisionId.value) ?? []
})

const auditEventsForSelected = computed<AuditEvent[]>(() => {
	if (!selectedRevision.value) return []
	return auditByRevision.value.get(selectedRevisionId.value) ?? []
})

const evidenceForSelected = computed<Evidence[]>(() => {
	if (!selectedRevision.value) return []
	return evidenceByRevision.value.get(selectedRevisionId.value) ?? []
})

const evidenceForCompare = computed<Evidence[]>(() => {
	if (!compareRevision.value) return []
	return evidenceByRevision.value.get(compareRevisionId.value) ?? []
})

function formatRevisionLabel(revision: Revision): string {
	return t('pettycash', 'audit.revisionDetail', { number: revision.number })
}

function isHistorical(revision: Revision): boolean {
	return !revision.active
}

function formatBytes(bytes: number): string {
	if (bytes < 1024) return `${bytes} B`
	if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
	return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

/** Localized label for an audit-event type, with raw-value fallback. Mirrors SheetDetailView's mapping. */
function eventLabel(eventType: string): string {
	switch (eventType) {
		case 'SUBMITTED': return t('pettycash', 'history.event.SUBMITTED')
		case 'ROUTED': return t('pettycash', 'history.event.ROUTED')
		case 'APPROVED': return t('pettycash', 'history.event.APPROVED')
		case 'REJECTED': return t('pettycash', 'history.event.REJECTED')
		case 'RETURNED': return t('pettycash', 'history.event.RETURNED')
		case 'CORRECTED': return t('pettycash', 'history.event.CORRECTED')
		case 'REVISION_CREATED': return t('pettycash', 'history.event.REVISION_CREATED')
		case 'TRANSACTION_CHANGED': return t('pettycash', 'history.event.TRANSACTION_CHANGED')
		case 'EVIDENCE_ADDED': return t('pettycash', 'history.event.EVIDENCE_ADDED')
		case 'EVIDENCE_DEACTIVATED': return t('pettycash', 'history.event.EVIDENCE_DEACTIVATED')
		case 'SUPERSEDED_ATTEMPT': return t('pettycash', 'history.event.SUPERSEDED_ATTEMPT')
		default: return eventType
	}
}

/** Field comparison between two revisions. Returns one row per comparable field. */
function fieldComparison(before: Revision | null, after: Revision | null): RevisionComparison[] {
	if (!before || !after) return []
	const rows: RevisionComparison[] = []
	const push = (field: string, labelKey: string, b: string | null, a: string | null) => {
		rows.push({
			field,
			label: t('pettycash', labelKey),
			before: b,
			after: a,
			changed: b !== a
		})
	}
	push('expenseDate', 'audit.field.expenseDate', before.expenseDate, after.expenseDate)
	push('amount', 'audit.field.amount', formatMoney(before.amount), formatMoney(after.amount))
	push('description', 'audit.field.description', before.description ?? null, after.description ?? null)
	push('costCenter', 'audit.field.costCenter', before.costCenter.name, after.costCenter.name)
	push('expenseType', 'audit.field.expenseType', before.expenseType.name, after.expenseType.name)
	return rows
}

/** Evidence comparison between two revisions. Matches by evidence id; classifies added/removed/replaced/unchanged. */
function evidenceDiff(before: Evidence[], after: Evidence[]): {
	added: Evidence[]
	removed: Evidence[]
	replaced: { before: Evidence; after: Evidence }[]
	unchanged: Evidence[]
} {
	const beforeById = new Map(before.map((e) => [e.id, e]))
	const afterById = new Map(after.map((e) => [e.id, e]))
	const added: Evidence[] = []
	const removed: Evidence[] = []
	const replaced: { before: Evidence; after: Evidence }[] = []
	const unchanged: Evidence[] = []
	after.forEach((afterEv) => {
		const beforeEv = beforeById.get(afterEv.id)
		if (!beforeEv) {
			added.push(afterEv)
		} else if (
			beforeEv.name !== afterEv.name ||
			beforeEv.mediaType !== afterEv.mediaType ||
			beforeEv.sizeBytes !== afterEv.sizeBytes
		) {
			replaced.push({ before: beforeEv, after: afterEv })
		} else {
			unchanged.push(afterEv)
		}
	})
	before.forEach((beforeEv) => {
		if (!afterById.has(beforeEv.id)) removed.push(beforeEv)
	})
	return { added, removed, replaced, unchanged }
}

async function load() {
	if (!props.transactionId) return
	isLoading.value = true
	loadError.value = null
	try {
		const [revisionsRes, auditRes, detailRes] = await Promise.all([
			fetchRevisions(props.transactionId),
			fetchAudit(props.transactionId),
			fetchTransactionForReview(props.transactionId)
		])
		fetchedRevisions.value = revisionsRes
		fetchedAudit.value = auditRes
		fetchedDetail.value = { decisions: detailRes.decisions ?? [], evidence: detailRes.evidence ?? [] }
		// Default selection: active revision, else newest (highest number)
		const active = revisionsRes.find((r) => r.active)
		const newest = [...revisionsRes].sort((a, b) => b.number - a.number)[0]
		selectedRevisionId.value = (active ?? newest)?.id ?? null
		compareRevisionId.value = null
	} catch (err) {
		loadError.value = err instanceof Error ? err.message : t('pettycash', 'audit.loadFailed')
	} finally {
		isLoading.value = false
	}
}

watch(
	() => props.transactionId,
	(id) => {
		if (id) load()
	}
)

onMounted(() => {
	if (props.transactionId) load()
})

function selectRevision(id: string) {
	selectedRevisionId.value = id
	// Keep compareRevisionId so two different revisions can be compared.
	// Selecting the same revision as the compare target cancels the comparison.
	if (id === compareRevisionId.value) {
		compareRevisionId.value = null
	}
	emit('revision-selected', id)
}

function setCompareRevision(id: string | null) {
	compareRevisionId.value = id
}
</script>

<template>
	<div class="revision-history" data-test="revision-history">
		<!-- Revision selection / timeline -->
		<section class="revision-history__timeline" data-test="revision-timeline">
			<h3 class="revision-history__title">{{ t('pettycash', 'audit.revisionHistory') }}</h3>

			<div v-if="isLoading" class="revision-history__loading" data-test="revision-loading">
				{{ t('pettycash', 'audit.loading') }}
			</div>
			<div v-else-if="loadError" class="revision-history__error" data-test="revision-error">
				{{ loadError }}
			</div>

			<div v-else-if="revisions.length === 0" class="revision-history__empty" data-test="revision-empty">
				{{ t('pettycash', 'transactions.noRevisions') }}
			</div>

			<div v-else class="revision-history__controls" data-test="revision-controls">
				<div class="revision-tabs" data-test="revision-tabs" role="tablist">
					<button
						v-for="revision in revisions"
						:key="revision.id"
						type="button"
						role="tab"
						:aria-selected="selectedRevisionId === revision.id"
						:class="[
							'revision-tab',
							{ active: selectedRevisionId === revision.id, 'revision-tab--historical': isHistorical(revision) }
						]"
						data-test="revision-tab"
						@click="selectRevision(revision.id)"
					>
						{{ formatRevisionLabel(revision) }}
						<span v-if="revision.active" class="revision-tab__active-badge" data-test="revision-tab-active">
							{{ t('pettycash', 'audit.revisionActive') }}
						</span>
					</button>
				</div>

				<div class="revision-compare-toggle" data-test="revision-compare-toggle" v-if="revisions.length >= 2">
					<button
						type="button"
						class="revision-compare-btn"
						:class="{ active: comparing }"
						data-test="revision-compare-btn"
						@click="setCompareRevision(comparing ? null : selectedRevisionId)"
					>
						{{ comparing ? t('pettycash', 'audit.compareCancel') : t('pettycash', 'audit.compare') }}
					</button>
				</div>
			</div>
		</section>

		<!-- Selected revision detail -->
		<section v-if="selectedRevision" class="revision-history__detail" data-test="revision-detail">
			<div class="revision-header" data-test="revision-header">
				<h4>{{ t('pettycash', 'audit.revisionDetail', { number: selectedRevision.number }) }}</h4>
				<span v-if="selectedRevision.active" class="revision-badge active" data-test="revision-badge-active">
					{{ t('pettycash', 'audit.revisionActive') }}
				</span>
				<span v-else class="revision-badge historical" data-test="revision-badge-historical">
					{{ t('pettycash', 'audit.revisionHistorical') }}
				</span>
			</div>

			<dl class="revision-fields" data-test="revision-fields">
				<div class="revision-field">
					<dt>{{ t('pettycash', 'audit.field.expenseDate') }}</dt>
					<dd data-test="revision-field-expense-date">{{ formatSheetDate(selectedRevision.expenseDate) }}</dd>
				</div>
				<div class="revision-field">
					<dt>{{ t('pettycash', 'audit.field.amount') }}</dt>
					<dd data-test="revision-field-amount">{{ formatMoney(selectedRevision.amount) }}</dd>
				</div>
				<div class="revision-field">
					<dt>{{ t('pettycash', 'audit.field.description') }}</dt>
					<dd data-test="revision-field-description">{{ selectedRevision.description ?? t('pettycash', 'audit.fieldUnavailable') }}</dd>
				</div>
				<div class="revision-field">
					<dt>{{ t('pettycash', 'audit.field.costCenter') }}</dt>
					<dd data-test="revision-field-cost-center">{{ selectedRevision.costCenter.name }}</dd>
				</div>
				<div class="revision-field">
					<dt>{{ t('pettycash', 'audit.field.expenseType') }}</dt>
					<dd data-test="revision-field-expense-type">{{ selectedRevision.expenseType.name }}</dd>
				</div>
			</dl>

			<p class="revision-meta" data-test="revision-meta">
				{{ t('pettycash', 'audit.createdBy', { name: selectedRevision.createdBy }) }}
				<span class="revision-meta-sep" aria-hidden="true">&#183;</span>
				{{ formatSheetDateTime(selectedRevision.createdAt) }}
			</p>

			<!-- Historical decisions for the selected revision -->
			<section v-if="decisionsForSelected.length" class="revision-decisions" data-test="revision-decisions">
				<h5>{{ t('pettycash', 'audit.decisionsOnRevision', { number: selectedRevision?.number }) }}</h5>
				<PriorDecisionHistory
					:decisions="decisionsForSelected"
					:heading="null"
				/>
			</section>

			<!-- Audit events associated with this revision -->
			<section v-if="auditEventsForSelected.length" class="revision-audit" data-test="revision-audit">
				<h5>{{ t('pettycash', 'audit.auditEventsOnRevision', { number: selectedRevision.number }) }}</h5>
				<ul class="audit-list" data-test="audit-list">
					<li v-for="event in auditEventsForSelected" :key="event.id" class="audit-item" data-test="audit-item">
						<span class="audit-event-type">{{ eventLabel(event.eventType) }}</span>
						<span class="audit-event-stage">{{ t('pettycash', stageKey(event.stage)) }}</span>
						<span class="audit-event-time">{{ formatSheetDateTime(event.occurredAt) }}</span>
						<span v-if="event.decision" class="audit-event-decision">{{ event.decision }}</span>
						<span v-if="event.explanation" class="audit-event-explanation">{{ event.explanation }}</span>
						<span v-if="event.actor" class="audit-event-actor">{{ event.actor.displayName }}</span>
					</li>
				</ul>
			</section>
		</section>

		<!-- Before/after comparison -->
		<section v-if="comparing && selectedRevision && compareRevision" class="revision-history__comparison" data-test="revision-comparison">
			<h3>{{ t('pettycash', 'audit.compareTitle') }}</h3>

			<div class="comparison-header" data-test="comparison-header">
				<div class="comparison-side before" data-test="comparison-side-before">
					<h4>{{ t('pettycash', 'audit.revisionDetail', { number: compareRevision.number }) }}</h4>
					<span class="comparison-badge historical">{{ t('pettycash', 'audit.revisionHistorical') }}</span>
				</div>
				<div class="comparison-side after" data-test="comparison-side-after">
					<h4>{{ t('pettycash', 'audit.revisionDetail', { number: selectedRevision.number }) }}</h4>
					<span v-if="selectedRevision.active" class="comparison-badge active">{{ t('pettycash', 'audit.revisionActive') }}</span>
				</div>
			</div>

			<!-- UX-012-04 draws the comparison as a scrollable region: at 390px the four-column
			     table is wider than the page, and without its own scroll container it stretched
			     the whole app instead (T048's "no 390px h-scroll"). -->
			<div
				class="comparison-table-wrap"
				data-test="comparison-table-wrap"
				role="region"
				tabindex="0"
				:aria-label="t('pettycash', 'audit.compareTitle')"
			>
			<table class="comparison-table" data-test="comparison-table">
				<thead>
					<tr>
						<th>{{ t('pettycash', 'audit.field') }}</th>
						<th>{{ t('pettycash', 'audit.before') }}</th>
						<th>{{ t('pettycash', 'audit.after') }}</th>
						<th>{{ t('pettycash', 'audit.changed') }}</th>
					</tr>
				</thead>
				<tbody data-test="comparison-rows">
					<tr
						v-for="row in fieldComparison(compareRevision, selectedRevision)"
						:key="row.field"
						class="comparison-row"
						:class="{ 'comparison-row--changed': row.changed }"
						data-test="comparison-row"
					>
						<td class="comparison-field" data-test="comparison-field">{{ row.label }}</td>
						<td class="comparison-before" data-test="comparison-before">{{ row.before ?? t('pettycash', 'audit.fieldUnavailable') }}</td>
						<td class="comparison-after" data-test="comparison-after">{{ row.after ?? t('pettycash', 'audit.fieldUnavailable') }}</td>
						<td class="comparison-changed" data-test="comparison-changed">
							<span class="change-tag" :class="{ 'change-tag--changed': row.changed }" data-test="change-tag">
								{{ row.changed ? t('pettycash', 'audit.changedYes') : t('pettycash', 'audit.changedNo') }}
							</span>
						</td>
					</tr>
				</tbody>
			</table>
			</div>
		</section>

		<!-- Evidence comparison -->
		<section v-if="comparing && selectedRevision && compareRevision" class="revision-history__evidence-comparison" data-test="evidence-comparison">
			<h3>{{ t('pettycash', 'audit.evidenceComparison') }}</h3>
			<p class="evidence-comparison__note" data-test="evidence-comparison-note">
				{{ t('pettycash', 'audit.evidenceReadOnly') }}
			</p>
			<div class="evidence-diff" data-test="evidence-diff">
				<div class="evidence-category" data-test="evidence-added">
					<h4>{{ t('pettycash', 'audit.evidenceAdded') }}</h4>
					<ul class="evidence-list" data-test="evidence-added-list">
						<li v-for="ev in evidenceDiff(evidenceForCompare, evidenceForSelected).added" :key="ev.id" class="evidence-item" data-test="evidence-item">
							<span class="evidence-name">{{ ev.name }}</span>
							<span class="evidence-meta">{{ ev.mediaType }} · {{ formatBytes(ev.sizeBytes) }}</span>
						</li>
						<li v-if="evidenceDiff(evidenceForCompare, evidenceForSelected).added.length === 0" class="evidence-none" data-test="evidence-added-none">
							{{ t('pettycash', 'audit.evidenceNone') }}
						</li>
					</ul>
				</div>
				<div class="evidence-category" data-test="evidence-removed">
					<h4>{{ t('pettycash', 'audit.evidenceRemoved') }}</h4>
					<ul class="evidence-list" data-test="evidence-removed-list">
						<li v-for="ev in evidenceDiff(evidenceForCompare, evidenceForSelected).removed" :key="ev.id" class="evidence-item" data-test="evidence-item">
							<span class="evidence-name">{{ ev.name }}</span>
							<span class="evidence-meta">{{ ev.mediaType }} · {{ formatBytes(ev.sizeBytes) }}</span>
						</li>
						<li v-if="evidenceDiff(evidenceForCompare, evidenceForSelected).removed.length === 0" class="evidence-none" data-test="evidence-removed-none">
							{{ t('pettycash', 'audit.evidenceNone') }}
						</li>
					</ul>
				</div>
				<div class="evidence-category" data-test="evidence-replaced">
					<h4>{{ t('pettycash', 'audit.evidenceReplaced') }}</h4>
					<ul class="evidence-list" data-test="evidence-replaced-list">
						<li v-for="pair in evidenceDiff(evidenceForCompare, evidenceForSelected).replaced" :key="pair.after.id" class="evidence-item" data-test="evidence-item">
							<span class="evidence-name">{{ pair.before.name }} → {{ pair.after.name }}</span>
							<span class="evidence-meta">{{ pair.after.mediaType }} · {{ formatBytes(pair.after.sizeBytes) }}</span>
						</li>
						<li v-if="evidenceDiff(evidenceForCompare, evidenceForSelected).replaced.length === 0" class="evidence-none" data-test="evidence-replaced-none">
							{{ t('pettycash', 'audit.evidenceNone') }}
						</li>
					</ul>
				</div>
			</div>
		</section>
	</div>
</template>

<style scoped>
.revision-history {
	font-size: var(--font-size-floor);
}

.revision-history__title {
	margin-block-end: 12px;
	font-size: var(--font-size-emphasis);
}

.revision-history__loading,
.revision-history__error,
.revision-history__empty {
	margin-block-start: 16px;
	color: var(--color-text-maxcontrast);
}

.revision-history__controls {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin-block-end: 16px;
}

.revision-tabs {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin-block-end: 8px;
}

.revision-tab {
	padding: 6px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-family: inherit;
	font-size: var(--font-size-floor);
	font-weight: 500;
	cursor: pointer;
	min-block-size: 40px;
	white-space: nowrap;
}

.revision-tab:hover {
	border-color: var(--color-primary-element);
}

.revision-tab.active {
	border-color: var(--color-primary-element);
	background-color: var(--color-primary-light, var(--color-primary));
	color: var(--color-main-text);
	font-weight: 600;
}

.revision-tab--historical {
	opacity: 0.85;
	font-style: italic;
}

.revision-tab__active-badge {
	margin-inline-start: 6px;
	font-size: var(--font-size-floor);
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.04em;
	padding: 1px 6px;
	border-radius: 10px;
	border: 1px solid var(--color-success-element);
	background-color: color-mix(in srgb, var(--color-success-element) 8%, var(--color-main-background));
	color: var(--color-success-text);
}

.revision-compare-toggle {
	display: flex;
	justify-content: flex-end;
}

.revision-compare-btn {
	padding: 6px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
	color: var(--color-main-text);
	font-family: inherit;
	font-size: var(--font-size-floor);
	font-weight: 500;
	cursor: pointer;
}

.revision-compare-btn:hover {
	border-color: var(--color-primary-element);
	color: var(--color-primary-element);
}

.revision-compare-btn.active {
	border-color: var(--color-primary-element);
	background-color: var(--color-primary-light, var(--color-primary));
	color: var(--color-primary-text);
}

.revision-history__detail {
	margin-block-end: 20px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.revision-header {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-block-end: 12px;
	flex-wrap: wrap;
}

.revision-header h4 {
	margin: 0;
	font-size: var(--font-size-emphasis);
}

.revision-badge {
	font-size: var(--font-size-floor);
	font-weight: 600;
	padding: 2px 8px;
	border-radius: 10px;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.revision-badge.active {
	border: 1px solid var(--color-success-element);
	background-color: color-mix(in srgb, var(--color-success-element) 8%, var(--color-main-background));
	color: var(--color-success-text);
}

.revision-badge.historical {
	border: 1px solid color-mix(in srgb, var(--color-text-maxcontrast) 25%, transparent);
	background-color: color-mix(in srgb, var(--color-text-maxcontrast) 5%, var(--color-main-background));
	color: var(--color-text-maxcontrast);
}

.revision-fields {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
}

.revision-field {
	display: flex;
	gap: 16px;
}

.revision-field dt {
	margin: 0;
	font-weight: 600;
	color: var(--color-main-text);
	flex-shrink: 0;
	min-width: 110px;
}

.revision-field dd {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-family: var(--font-family-monospace, monospace);
	font-size: var(--font-size-floor);
}

.revision-meta {
	margin-block-start: 12px;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.revision-meta-sep {
	margin: 0 4px;
	color: var(--color-border);
}

.revision-decisions,
.revision-audit {
	margin-block-start: 16px;
	padding-top: 12px;
	border-block-start: 1px solid var(--color-border);
}

.revision-decisions h5,
.revision-audit h5 {
	margin: 0 0 8px;
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.audit-list {
	margin: 0;
	padding: 0;
	list-style: none;
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.audit-item {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	padding: 8px 0;
	border-block-end: 1px solid var(--color-border);
}

.audit-item:last-child {
	border-block-end: 0;
}

.audit-event-type {
	font-weight: 600;
	color: var(--color-primary-element);
}

.audit-event-stage {
	margin-inline-start: 8px;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.audit-event-time {
	margin-inline-start: 8px;
	font-variant-numeric: tabular-nums;
}

.audit-event-decision,
.audit-event-explanation,
.audit-event-actor {
	margin-inline-start: 8px;
	font-size: var(--font-size-floor);
}

/* Comparison */
.revision-history__comparison {
	margin-block-end: 20px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.revision-history__evidence-comparison {
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.comparison-header {
	display: flex;
	justify-content: space-between;
	gap: 16px;
	margin-block-end: 12px;
	flex-wrap: wrap;
}

.comparison-side {
	flex: 1;
	min-width: 150px;
}

.comparison-side h4 {
	margin: 0 0 4px;
	font-size: var(--font-size-emphasis);
}

.comparison-badge {
	font-size: var(--font-size-floor);
	font-weight: 600;
	padding: 2px 8px;
	border-radius: 10px;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.comparison-badge.active {
	border: 1px solid var(--color-success-element);
	background-color: color-mix(in srgb, var(--color-success-element) 8%, var(--color-main-background));
	color: var(--color-success-text);
}

.comparison-badge.historical {
	border: 1px solid color-mix(in srgb, var(--color-text-maxcontrast) 25%, transparent);
	background-color: color-mix(in srgb, var(--color-text-maxcontrast) 5%, var(--color-main-background));
	color: var(--color-text-maxcontrast);
}

.comparison-table {
	width: 100%;
	border-collapse: collapse;
	margin-block-end: 12px;
}

.comparison-table-wrap {
	max-width: 100%;
	overflow-x: auto;
}

.comparison-table th {
	text-align: start;
	font-size: var(--font-size-floor);
	font-weight: 600;
	color: var(--color-main-text);
	padding: 8px;
	border-block-end: 1px solid var(--color-border);
}

.comparison-table td {
	padding: 8px;
	border-block-end: 1px solid var(--color-border);
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
}

.comparison-row--changed {
	background-color: color-mix(in srgb, var(--color-warning-element) 6%, var(--color-main-background));
}

.comparison-field {
	font-weight: 600;
	color: var(--color-main-text);
}

.change-tag {
	font-size: var(--font-size-floor);
	font-weight: 600;
	padding: 2px 8px;
	border-radius: 10px;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.change-tag--changed {
	border: 1px solid var(--color-warning-element);
	background-color: color-mix(in srgb, var(--color-warning-element) 8%, var(--color-main-background));
	color: var(--color-warning-text);
}

.change-tag:not(.change-tag--changed) {
	border: 1px solid color-mix(in srgb, var(--color-text-maxcontrast) 25%, transparent);
	background-color: color-mix(in srgb, var(--color-text-maxcontrast) 5%, var(--color-main-background));
	color: var(--color-text-maxcontrast);
}

.evidence-comparison__note {
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.evidence-diff {
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.evidence-category {
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background);
}

.evidence-category h4 {
	margin: 0 0 8px;
	font-size: var(--font-size-emphasis);
	color: var(--color-main-text);
}

.evidence-list {
	margin: 0;
	padding: 0;
	list-style: none;
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.evidence-item {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	gap: 8px;
	font-size: var(--font-size-floor);
	color: var(--color-text-maxcontrast);
	padding: 6px 0;
	border-block-end: 1px solid var(--color-border);
}

.evidence-item:last-child {
	border-block-end: 0;
}

.evidence-name {
	font-weight: 500;
}

.evidence-meta {
	color: color-mix(in srgb, var(--color-text-maxcontrast) 60%, transparent);
}

.evidence-none {
	font-size: var(--font-size-floor);
	color: color-mix(in srgb, var(--color-text-maxcontrast) 50%, transparent);
	font-style: italic;
	padding: 8px 0;
}

/* Responsive */
@media (width <= 390px) {
	.revision-tabs {
		flex-direction: column;
	}

	.revision-tab {
		width: 100%;
		text-align: start;
	}

	.revision-header {
		flex-direction: column;
		align-items: flex-start;
		gap: 4px;
	}

	.comparison-header {
		flex-direction: column;
		align-items: flex-start;
	}

	.comparison-side {
		width: 100%;
	}

	.revision-field {
		flex-direction: column;
		align-items: flex-start;
		gap: 4px;
	}

	.revision-field dt {
		min-width: auto;
	}

	.comparison-table {
		font-size: var(--font-size-floor);
	}

	.comparison-table th,
	.comparison-table td {
		padding: 6px 4px;
	}
}
</style>