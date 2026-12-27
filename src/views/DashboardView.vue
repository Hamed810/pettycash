<script setup lang="ts">
import { direction } from '@/utils/direction'
import { computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { t } from '@nextcloud/l10n'
import {
	mdiAccountGroupOutline,
	mdiCashPlus,
	mdiChartBar,
	mdiClipboardCheckOutline,
	mdiCogOutline,
	mdiDotsHorizontal,
	mdiFileDocumentOutline,
	mdiWalletOutline,
} from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import DashboardCard from '@/components/dashboard/DashboardCard.vue'
import { useDashboardStore } from '@/stores/dashboard'
import { useAuthStore } from '@/stores/auth'
import { nativeSettingsUrl } from '@/utils/nativeSettingsNavigation'
import { visibleEntries } from '@/types/navigation'

const dashboard = useDashboardStore()
const auth = useAuthStore()

/** Keep shortcut symbols aligned with AppNavigation.vue; visibility remains owned by visibleEntries. */
const QUICK_LINK_ICONS: Record<string, string> = {
	sheets: mdiFileDocumentOutline,
	'review-queue-cost-center': mdiClipboardCheckOutline,
	'review-queue-senior': mdiClipboardCheckOutline,
	'review-queue-finance': mdiClipboardCheckOutline,
	accounts: mdiWalletOutline,
	reports: mdiChartBar,
	'admin-configuration': mdiCogOutline,
	'admin-funding': mdiCashPlus,
	'finance-holders': mdiAccountGroupOutline,
	'personal-settings': mdiCogOutline,
}

function quickLinkIcon(name: string): string {
	return QUICK_LINK_ICONS[name] ?? mdiDotsHorizontal
}

/**
 * Keep dashboard shortcuts sourced from the same role-aware table as the application shell.
 * These links add a second entry point; they do not grant access or define new destinations.
 */
const quickLinks = computed(() =>
	visibleEntries({
		roles: auth.roles,
		canAdminister: auth.capabilities.canAdminister === true,
		canOpenNativeSettings: nativeSettingsUrl() !== null,
		isAuthenticated: auth.isAuthenticated,
		sessionFailed: auth.error !== null && !auth.isAuthenticated,
	}).filter((entry) => entry.name !== 'dashboard')
)

/**
 * The store records a failed read and this view renders a manual retry, so mount-time failures
 * are caught here instead of escaping as an unhandled rejection.
 */
function onLoad(): void {
	dashboard.loadDashboard().catch(() => undefined)
}

onMounted(onLoad)
</script>

<template>
	<section class="dashboard" :dir="direction" aria-labelledby="dashboard-title" data-testid="dashboard-view">
		<header class="dashboard__header">
			<h2 id="dashboard-title" class="dashboard__title">
				{{ t('pettycash', 'dashboard.title') }}
			</h2>
			<p class="dashboard__subtitle">
				{{ t('pettycash', 'dashboard.subtitle') }}
			</p>
		</header>

		<div v-if="dashboard.loading" class="dashboard__state" data-testid="dashboard-loading">
			{{ t('pettycash', 'common.loading') }}
		</div>

		<div
			v-else-if="dashboard.error"
			class="dashboard__state dashboard__state--error"
			role="alert"
			data-testid="dashboard-error"
		>
			<span>{{ dashboard.error }}</span>
			<NcButton
				variant="tertiary"
				data-testid="dashboard-retry"
				@click="onLoad"
			>
				{{ t('pettycash', 'common.retry') }}
			</NcButton>
		</div>

		<div v-else-if="dashboard.isEmpty" class="dashboard__state" data-testid="dashboard-empty">
			{{ t('pettycash', 'dashboard.noRoles') }}
		</div>

		<div v-else class="dashboard__content">
			<p class="dashboard__notice" role="note" data-testid="dashboard-scope-note">
				<span class="dashboard__notice-mark" aria-hidden="true">i</span>
				{{ t('pettycash', 'dashboard.scopeNotice') }}
			</p>

			<ul class="dashboard__cards" :aria-label="t('pettycash', 'dashboard.cards')">
				<li v-for="card in dashboard.cards" :key="card.role" class="dashboard__card-item">
					<DashboardCard
						:role="card.role"
						:metrics="card.metrics"
						:notes="card.notes"
					/>
				</li>
			</ul>

		</div>

		<section
			v-if="quickLinks.length > 0"
			class="dashboard__quicklinks"
			aria-labelledby="dashboard-quicklinks-title"
			data-testid="dashboard-quicklinks"
		>
			<header class="dashboard__quicklinks-header">
				<h3 id="dashboard-quicklinks-title" class="dashboard__quicklinks-title">
					{{ t('pettycash', 'dashboard.quickLinks') }}
				</h3>
				<p class="dashboard__quicklinks-description">
					{{ t('pettycash', 'dashboard.quickLinksDescription') }}
				</p>
			</header>
			<nav :aria-label="t('pettycash', 'navigation.title')">
				<ul class="dashboard__quicklinks-list">
					<li v-for="entry in quickLinks" :key="entry.name" class="dashboard__quicklinks-item">
						<RouterLink :to="{ name: entry.name }" :data-testid="`dashboard-link-${entry.name}`" class="dashboard__quicklink">
							<span class="dashboard__quicklink-icon" aria-hidden="true">
								<NcIconSvgWrapper :path="quickLinkIcon(entry.name)" :size="20" />
							</span>
							<span class="dashboard__quicklink-label">{{ t('pettycash', entry.labelKey) }}</span>
							<span class="dashboard__quicklink-arrow" aria-hidden="true">‹</span>
						</RouterLink>
					</li>
				</ul>
			</nav>
		</section>
	</section>
</template>

<style scoped>
.dashboard {
	display: flex;
	flex-direction: column;
	gap: 1.25rem;
	min-inline-size: 0;
}

.dashboard__header {
	display: flex;
	flex-direction: column;
	gap: 0.4rem;
}

.dashboard__title {
	margin: 0;
	font-size: var(--font-size-title);
}

.dashboard__subtitle,
.dashboard__quicklinks-description {
	margin: 0;
	color: var(--color-text-maxcontrast, #4a5568);
	font-size: var(--font-size-floor);
}

.dashboard__content {
	display: flex;
	flex-direction: column;
	gap: 1.25rem;
	min-inline-size: 0;
}

.dashboard__notice {
	display: flex;
	align-items: center;
	gap: 0.65rem;
	margin: 0;
	padding: 0.8rem 1rem;
	border: 1px solid var(--color-border, #d7eaf5);
	border-radius: var(--border-radius-large, 10px);
	background: var(--color-primary-element-light, #eef6fb);
	color: var(--color-main-text, #42677c);
	font-size: var(--font-size-floor);
}

.dashboard__notice-mark {
	display: inline-grid;
	place-items: center;
	flex: 0 0 1.2rem;
	inline-size: 1.2rem;
	block-size: 1.2rem;
	border-radius: 50%;
	background: var(--color-primary-element, #004c87);
	color: var(--color-primary-element-text, #fff);
	font-size: var(--font-size-floor);
	font-weight: 700;
}

.dashboard__cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr));
	gap: 1rem;
	list-style: none;
	margin: 0;
	padding: 0;
}

.dashboard__card-item {
	min-inline-size: 0;
}

.dashboard__quicklinks {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.dashboard__quicklinks-header {
	display: flex;
	flex-direction: column;
	gap: 0.35rem;
}

.dashboard__quicklinks-title {
	margin: 0;
	font-size: var(--font-size-section);
}

.dashboard__quicklinks-list {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
	gap: 0.75rem;
	list-style: none;
	margin: 0;
	padding: 0;
}

.dashboard__quicklink {
	display: flex;
	align-items: center;
	gap: 0.7rem;
	min-block-size: 4.5rem;
	padding: 0.75rem 1rem;
	border: 1px solid var(--color-border, #dfe5ea);
	border-radius: var(--border-radius-large, 13px);
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #202b36);
	text-decoration: none;
	transition: border-color 120ms ease, background-color 120ms ease, box-shadow 120ms ease;
}

.dashboard__quicklink:hover,
.dashboard__quicklink:focus-visible {
	border-color: var(--color-primary-element, #0082c9);
	background: var(--color-background-hover, #f8fbfd);
	box-shadow: 0 2px 8px rgb(0 0 0 / 6%);
}

.dashboard__quicklink:focus-visible {
	outline: 2px solid var(--color-primary-element, #0082c9);
	outline-offset: 2px;
}

.dashboard__quicklink-icon {
	display: grid;
	place-items: center;
	flex: 0 0 2.25rem;
	inline-size: 2.25rem;
	block-size: 2.25rem;
	border-radius: 50%;
	background: var(--color-primary-element-light, #eaf5fb);
	color: var(--color-primary-element, #004c87);
}

.dashboard__quicklink-label {
	flex: 1;
	font-size: var(--font-size-floor);
	font-weight: 600;
}

.dashboard__quicklink-arrow {
	color: var(--color-text-maxcontrast, #55606e);
	font-size: 1.25rem;
}

.dashboard__state {
	padding: 1.5rem;
	border: 1px solid var(--color-border, #dbdbdb);
	border-radius: var(--border-radius-large, 8px);
	font-size: var(--font-size-floor);
	text-align: center;
}

.dashboard__state--error {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 0.5rem;
	background-color: var(--nc-color-error-container, #fce4ec);
	color: var(--nc-color-on-error-container, #c62828);
}

@media (width <= 600px) {
	.dashboard__cards,
	.dashboard__quicklinks-list {
		grid-template-columns: 1fr;
	}
}
</style>
