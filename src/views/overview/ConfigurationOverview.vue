<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import { useConfigurationStore } from '@/stores/configuration'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'

const props = withDefaults(defineProps<{
	navigate?: (section: string) => void
}>(), {})

const store = useConfigurationStore()

const overview = computed(() => store.configurationOverview)
const loading = computed(() => store.loading)
const error = computed(() => store.error)

const sectionLinks = [
	{ id: 'overview', label: t('pettycash', 'settingsAdmin.overview'), section: 'overview' },
	{ id: 'cost-centers', label: t('pettycash', 'settingsAdmin.costCenters'), section: 'cost-centers' },
	{ id: 'finance-managers', label: t('pettycash', 'settingsAdmin.financeManagers'), section: 'finance-managers' },
	{ id: 'expense-types', label: t('pettycash', 'settingsAdmin.expenseTypes'), section: 'expense-types' },
	{ id: 'currencies', label: t('pettycash', 'settingsAdmin.currencies'), section: 'currencies' },
	{ id: 'accounts', label: t('pettycash', 'settingsAdmin.accounts'), section: 'accounts' },
	{ id: 'audit', label: t('pettycash', 'settingsAdmin.audit'), section: 'audit' },
]

async function load(): Promise<void> {
	await store.loadConfigurationOverview()
}

function navigateTo(section: string): void {
	if (props.navigate) props.navigate(section)
}

onMounted(() => void load())
</script>

<template>
	<section class="pc-configuration-overview" :dir="direction" data-test="configuration-overview">
		<h2 class="pc-section-title">{{ t('pettycash', 'settingsAdmin.configurationOverview') }}</h2>

		<div v-if="loading" class="pc-state" data-testid="overview-loading">
			<NcLoadingIcon :size="44" />
			<p>{{ t('pettycash', 'common.loading') }}</p>
		</div>

		<div v-else-if="error" class="pc-state pc-state--error" data-testid="overview-error" role="alert" aria-live="assertive">
			<NcNoteCard type="error">{{ t('pettycash', error) }}</NcNoteCard>
			<NcButton data-testid="overview-retry" @click="load">{{ t('pettycash', 'common.retry') }}</NcButton>
		</div>

		<div v-else class="pc-content">
			<div class="pc-counts-grid">
				<div class="pc-count-card" data-testid="overview-activeCostCenters">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.activeCostCenters') }}</span>
					<span class="pc-count-value">{{ overview?.activeCostCenters ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-validFinanceManagers">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.validFinanceManagers') }}</span>
					<span class="pc-count-value">{{ overview?.validFinanceManagers ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-activeExpenseTypes">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.activeExpenseTypes') }}</span>
					<span class="pc-count-value">{{ overview?.activeExpenseTypes ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-activeCurrencies">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.activeCurrencies') }}</span>
					<span class="pc-count-value">{{ overview?.activeCurrencies ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-accountHolders">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.accountHolders') }}</span>
					<span class="pc-count-value">{{ overview?.accountHolders ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-activeAccounts">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.activeAccounts') }}</span>
					<span class="pc-count-value">{{ overview?.activeAccounts ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-inactiveAccounts">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.inactiveAccounts') }}</span>
					<span class="pc-count-value">{{ overview?.inactiveAccounts ?? 0 }}</span>
				</div>
				<div class="pc-count-card" data-testid="overview-recentChanges">
					<span class="pc-count-label">{{ t('pettycash', 'settingsAdmin.metric.recentChanges') }}</span>
					<span class="pc-count-value">{{ overview?.recentChanges ?? 0 }}</span>
				</div>
			</div>

			<div class="pc-attention" v-if="overview?.attentionItems && overview.attentionItems.length > 0" data-testid="overview-attention">
				<h3 class="pc-attention-title">{{ t('pettycash', 'settingsAdmin.attention.title') }}</h3>
				<p class="pc-attention-hint">{{ t('pettycash', 'settingsAdmin.attention.hint') }}</p>
				<ul class="pc-attention-list">
					<li v-for="item in overview.attentionItems" :key="item.id" class="pc-attention-item" :data-testid="`overview-attention-${item.id}`">
						<span class="pc-attention-entity">{{ item.entityType }}</span>
						<span class="pc-attention-identity">{{ item.entityIdentity }}</span>
						<span class="pc-attention-due">{{ item.dueDate }}</span>
						<NcButton class="pc-attention-nav" @click="navigateTo(item.section)">
							{{ t('pettycash', 'settingsAdmin.attention.goTo') }}
						</NcButton>
					</li>
				</ul>
			</div>

			<div v-else class="pc-state" data-testid="overview-no-attention">
				<NcEmptyContent
					:name="t('pettycash', 'settingsAdmin.attention.title')"
					:description="t('pettycash', 'settingsAdmin.attention.none')"
				/>
			</div>

			<div class="pc-sections" data-testid="overview-sections">
				<h3 class="pc-sections-title">{{ t('pettycash', 'settingsAdmin.sections') }}</h3>
				<div class="pc-section-links">
					<NcButton
						v-for="link in sectionLinks"
						:key="link.id"
						class="pc-section-link"
						data-testid="overview-link-{{ link.id }}"
						@click="navigateTo(link.section)"
					>
						{{ link.label }}
					</NcButton>
				</div>
			</div>
		</div>
	</section>
</template>

<style scoped>
.pc-configuration-overview {
	display: flex;
	flex-direction: column;
	gap: 20px;
	font-size: var(--font-size-floor);
}

.pc-section-title {
	font-size: var(--font-size-section);
	font-weight: 600;
	margin: 0;
}

.pc-counts-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
	gap: 12px;
}

.pc-count-card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 16px;
	background-color: var(--color-main-background);
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.pc-count-label {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
}

.pc-count-value {
	font-size: 24px;
	font-weight: 700;
	color: var(--color-main-text);
	font-variant-numeric: tabular-nums;
}

.pc-state {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 48px 0;
	text-align: center;
}

.pc-state--error {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--nc-color-error-container, #fdecea);
	color: var(--nc-color-on-error-container, #b3261e);
}

.pc-content {
	min-inline-size: 0;
}

.pc-attention {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 16px;
	background-color: var(--color-main-background);
}

.pc-attention-title {
	font-size: var(--font-size-emphasis);
	font-weight: 600;
	margin: 0 0 8px;
}

.pc-attention-hint {
	font-size: var(--font-size-floor);
	color: var(--color-main-text-muted);
	margin: 0 0 12px;
}

.pc-attention-list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.pc-attention-item {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	padding: 8px 12px;
	background-color: var(--color-main-background);
}

.pc-attention-entity,
.pc-attention-identity,
.pc-attention-due {
	font-size: var(--font-size-floor);
	font-family: monospace;
}

.pc-attention-nav {
	font-size: var(--font-size-floor);
	padding: 4px 10px;
}

.pc-sections {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 16px;
	background-color: var(--color-main-background);
}

.pc-sections-title {
	font-size: var(--font-size-emphasis);
	font-weight: 600;
	margin: 0 0 12px;
}

.pc-section-links {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.pc-section-link {
	font-size: var(--font-size-floor);
	padding: 6px 12px;
}

@media (width <= 390px) {
	.pc-counts-grid {
		grid-template-columns: repeat(2, 1fr);
	}

	.pc-toolbar,
	.pc-attention-item {
		flex-direction: column;
		align-items: stretch;
	}
}
</style>