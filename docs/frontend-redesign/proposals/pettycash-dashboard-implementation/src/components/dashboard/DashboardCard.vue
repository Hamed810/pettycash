<script setup lang="ts">
import { t } from '@nextcloud/l10n'
import {
	mdiClipboardCheckOutline,
	mdiCogOutline,
	mdiFileDocumentOutline,
	mdiWalletOutline,
} from '@mdi/js'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import type { DashboardMetric, DashboardNote, DashboardRole } from '@/types/dashboard'

withDefaults(defineProps<{
	role: DashboardRole
	metrics: DashboardMetric[]
	notes?: DashboardNote[]
	loading?: boolean
}>(), { notes: () => [], loading: false })

const ROLE_ICONS: Record<DashboardRole, string> = {
	purchaser: mdiFileDocumentOutline,
	costCenter: mdiClipboardCheckOutline,
	senior: mdiClipboardCheckOutline,
	finance: mdiWalletOutline,
	admin: mdiCogOutline,
}

/**
 * The role label comes from the catalog. A role the Persian catalog does not name yet keeps the
 * contract's bucket name rather than rendering an untranslated key.
 */
function roleLabel(role: DashboardRole): string {
	const key = `dashboard.role.${role}`
	const label = t('pettycash', key)
	return label === key ? role : label
}

/** Keep metric keys server-owned; translate their labels without rewriting or reordering them. */
function metricLabel(key: string): string {
	const translationKey = `dashboard.metric.${key}`
	const label = t('pettycash', translationKey)
	return label === translationKey ? key : label
}

/** Notes qualify figures and remain visually secondary to the metric rows. */
function noteLabel(key: string): string {
	const translationKey = `dashboard.note.${key}`
	const label = t('pettycash', translationKey)
	return label === translationKey ? key : label
}

function metricText(metric: DashboardMetric): string {
	if (metric.kind === 'boolean') {
		return metric.boolean ? t('pettycash', 'common.yes') : t('pettycash', 'common.no')
	}
	return metric.text
}
</script>

<template>
	<article
		class="dashboard-card"
		:class="`dashboard-card--${role}`"
		:aria-busy="loading"
		:aria-labelledby="`dashboard-card-title-${role}`"
		:data-testid="`dashboard-card-${role}`"
	>
		<header class="dashboard-card__header">
			<span class="dashboard-card__icon" aria-hidden="true">
				<NcIconSvgWrapper :path="ROLE_ICONS[role]" :size="20" />
			</span>
			<h3 :id="`dashboard-card-title-${role}`" class="dashboard-card__title">
				{{ roleLabel(role) }}
			</h3>
		</header>

		<p v-if="metrics.length === 0" class="dashboard-card__empty" data-testid="dashboard-card-empty">
			{{ t('pettycash', 'dashboard.empty') }}
		</p>

		<dl v-else class="dashboard-card__metrics">
			<div
				v-for="metric in metrics"
				:key="metric.key"
				class="dashboard-card__metric"
				:data-testid="`dashboard-metric-${metric.key}`"
				:data-metric-kind="metric.kind"
			>
				<dt class="dashboard-card__metric-label">
					{{ metricLabel(metric.key) }}
				</dt>
				<dd
					class="dashboard-card__metric-value"
					:class="{ 'dashboard-card__metric-value--raw': metric.kind === 'raw' }"
					:data-testid="`dashboard-value-${metric.key}`"
				>
					{{ metricText(metric) }}
				</dd>
			</div>
		</dl>

		<footer v-if="notes.length" class="dashboard-card__notes" data-testid="dashboard-notes">
			<span
				v-for="note in notes"
				:key="note.key"
				class="dashboard-card__note"
				:data-testid="`dashboard-note-${note.key}`"
			>
				<span class="dashboard-card__note-label">{{ noteLabel(note.key) }}</span>
				<span class="dashboard-card__note-value">{{ metricText(note) }}</span>
			</span>
		</footer>
	</article>
</template>

<style scoped>
.dashboard-card {
	--dashboard-card-accent: var(--color-primary-element, #0082c9);
	display: flex;
	flex-direction: column;
	gap: 0.9rem;
	min-inline-size: 0;
	padding: 1.1rem;
	border: 1px solid var(--color-border, #dfe5ea);
	border-block-start: 4px solid var(--dashboard-card-accent);
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-main-background, #fff);
	box-shadow: 0 3px 12px rgb(28 39 51 / 5%);
}

.dashboard-card--purchaser {
	--dashboard-card-accent: var(--color-primary-element, #0082c9);
}

.dashboard-card--costCenter {
	--dashboard-card-accent: #667eea;
}

.dashboard-card--senior {
	--dashboard-card-accent: #7a5af8;
}

.dashboard-card--finance {
	--dashboard-card-accent: #16856b;
}

.dashboard-card--admin {
	--dashboard-card-accent: #c47b15;
}

.dashboard-card__header {
	display: flex;
	align-items: center;
	gap: 0.7rem;
	min-inline-size: 0;
}

.dashboard-card__icon {
	display: grid;
	place-items: center;
	flex: 0 0 2.15rem;
	inline-size: 2.15rem;
	block-size: 2.15rem;
	border-radius: 50%;
	background: color-mix(in srgb, var(--dashboard-card-accent) 11%, transparent);
	color: var(--dashboard-card-accent);
}

.dashboard-card__title {
	min-inline-size: 0;
	margin: 0;
	font-size: var(--font-size-section);
	line-height: 1.45;
}

.dashboard-card__empty {
	margin: 0;
	color: var(--color-text-maxcontrast, #6b6b6b);
	font-size: var(--font-size-floor);
}

.dashboard-card__metrics {
	display: flex;
	flex-direction: column;
	margin: 0;
}

.dashboard-card__metric {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: baseline;
	gap: 0.35rem 0.75rem;
	padding-block: 0.7rem;
	border-block-start: 1px solid var(--color-border, #edf0f3);
}

.dashboard-card__metric-label {
	color: var(--color-text-maxcontrast, #667788);
	font-size: var(--font-size-floor);
}

.dashboard-card__metric-value {
	max-inline-size: 60%;
	margin: 0;
	font-size: var(--font-size-emphasis);
	font-weight: 700;
	text-align: end;
	overflow-wrap: anywhere;
}

.dashboard-card__metric-value--raw {
	max-inline-size: 100%;
	font-size: var(--font-size-floor);
	font-weight: 400;
	font-family: monospace;
}

.dashboard-card__notes {
	display: flex;
	flex-wrap: wrap;
	gap: 0.25rem 0.75rem;
	margin-block-start: auto;
	padding-block-start: 0.65rem;
	border-block-start: 1px solid var(--color-border, #edf0f3);
}

.dashboard-card__note {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 0.25rem;
	font-size: var(--font-size-floor);
}

.dashboard-card__note-label,
.dashboard-card__note-value {
	color: var(--color-text-maxcontrast, #667788);
	overflow-wrap: anywhere;
}
</style>
