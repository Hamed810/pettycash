<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import SettingsSectionState from './SettingsSectionState.vue'
import { SETTINGS_SECTIONS, type SettingsSection } from './settingsSections'
import CostCenterDirectory from '@/views/cost-centers/CostCenterDirectory.vue'
import FinanceAssignmentDirectory from '@/views/finance-managers/FinanceAssignmentDirectory.vue'
import ExpenseTypeDirectory from '@/views/expense-types/ExpenseTypeDirectory.vue'
import CurrencyDirectory from '@/views/currencies/CurrencyDirectory.vue'
import HolderDirectory from '@/views/accounts/HolderDirectory.vue'
import ConfigurationAuditWorkspace from '@/views/configuration-audit/ConfigurationAuditWorkspace.vue'
import ConfigurationOverview from '@/views/overview/ConfigurationOverview.vue'

const props = defineProps<{ applicationUrl: string }>()
const activeSection = ref<SettingsSection>('overview')
const heading = ref<HTMLElement | null>(null)
const dirty = ref(false)

const labels = computed<Record<SettingsSection, string>>(() => ({
	overview: t('pettycash', 'settingsAdmin.overview'),
	'cost-centers': t('pettycash', 'settingsAdmin.costCenters'),
	'finance-managers': t('pettycash', 'settingsAdmin.financeManagers'),
	'expense-types': t('pettycash', 'settingsAdmin.expenseTypes'),
	currencies: t('pettycash', 'settingsAdmin.currencies'),
	accounts: t('pettycash', 'settingsAdmin.accounts'),
	audit: t('pettycash', 'settingsAdmin.audit'),
}))

const legacyUrl = computed(() => `${props.applicationUrl}#/admin/configuration?legacy=1`)
const fundingUrl = computed(() => `${props.applicationUrl}#/admin/funding`)

/** Form-owning sections set true only after actual edits; save/reset clears it. */
function setDirty(value: boolean): void {
	dirty.value = value
}

function mayLeave(): boolean {
	if (!dirty.value) return true
	if (!window.confirm(t('pettycash', 'settingsAdmin.discardChanges'))) return false
	setDirty(false)
	return true
}

async function navigate(section: string): Promise<void> {
	if (section !== activeSection.value) {
		if (!mayLeave()) return
		activeSection.value = section as SettingsSection
	}
	await nextTick()
	heading.value?.focus({ preventScroll: true })
}

function onLink(event: MouseEvent): void {
	// A separate tab does not abandon the current form.
	if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return
	if (!mayLeave()) event.preventDefault()
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
	if (!dirty.value) return
	event.preventDefault()
	event.returnValue = ''
}

onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))

defineExpose({ setDirty })
</script>

<template>
	<div class="pc-settings-workspace" :dir="direction" aria-labelledby="pettycash-admin-heading" data-test="settings-workspace">
		<header class="pc-settings-heading">
			<p class="pc-settings-breadcrumb">{{ t('pettycash', 'settingsAdmin.breadcrumb') }}</p>
			<h2 id="pettycash-admin-heading">{{ t('pettycash', 'settingsAdmin.title') }}</h2>
			<p class="pc-settings-muted">{{ t('pettycash', 'settingsAdmin.subtitle') }}</p>
		</header>

		<nav class="pc-settings-navigation" :aria-label="t('pettycash', 'settingsAdmin.sections')">
			<button
				v-for="section in SETTINGS_SECTIONS"
				:key="section"
				type="button"
				:data-settings-section="section"
				:aria-current="section === activeSection ? 'page' : undefined"
				@click="navigate(section)"
			>
				{{ labels[section] }}
			</button>
		</nav>

		<section class="pc-settings-content" aria-labelledby="pettycash-admin-section-heading">
			<h2 id="pettycash-admin-section-heading" ref="heading" tabindex="-1">{{ labels[activeSection] }}</h2>
			<component
				v-if="activeSection === 'overview'"
				:is="ConfigurationOverview"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'cost-centers'"
				:is="CostCenterDirectory"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'finance-managers'"
				:is="FinanceAssignmentDirectory"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'expense-types'"
				:is="ExpenseTypeDirectory"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'currencies'"
				:is="CurrencyDirectory"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'accounts'"
				:is="HolderDirectory"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<component
				v-else-if="activeSection === 'audit'"
				:is="ConfigurationAuditWorkspace"
				:set-dirty="setDirty"
				:navigate="navigate"
			/>
			<SettingsSectionState v-else state="pending" />
		</section>

		<aside class="pc-settings-transition" :aria-label="t('pettycash', 'settingsAdmin.transitionTitle')">
			<p>{{ t('pettycash', 'settingsAdmin.transitionDescription') }}</p>
			<p v-if="dirty" class="pc-settings-dirty-warning">{{ t('pettycash', 'settingsAdmin.discardChanges') }}</p>
			<div class="pc-settings-links">
				<a :href="legacyUrl" data-test="settings-legacy-link" @click="onLink">{{ t('pettycash', 'settingsAdmin.legacyLink') }}</a>
				<a :href="fundingUrl" data-test="settings-funding-link" @click="onLink">{{ t('pettycash', 'settingsAdmin.fundingLink') }}</a>
				<a :href="applicationUrl" @click="onLink">{{ t('pettycash', 'settingsAdmin.applicationLink') }}</a>
			</div>
		</aside>
	</div>
</template>

<style scoped>
.pc-settings-workspace {
	box-sizing: border-box;
	inline-size: 100%;
	max-inline-size: 1600px;
	min-inline-size: 0;
	color: var(--color-main-text);
	font-size: 16px;
	line-height: 1.5;
}

.pc-settings-heading h2,
.pc-settings-content h2 {
	margin: 0;
	font-size: 24px;
	font-weight: 700;
	line-height: 1.35;
}

.pc-settings-heading p {
	margin: 0 0 0.5rem;
}

.pc-settings-breadcrumb,
.pc-settings-muted {
	color: var(--color-text-maxcontrast);
}

.pc-settings-heading .pc-settings-muted {
	margin-block-start: 0.25rem;
}

.pc-settings-navigation {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	margin-block: 24px 26px;
	border-block-end: 1px solid var(--color-border);
}

.pc-settings-navigation button {
	min-block-size: 44px;
	min-inline-size: 0;
	max-inline-size: 100%;
	margin: 0;
	padding: 10px 12px;
	border: 0;
	border-block-end: 3px solid transparent;
	border-radius: 6px 6px 0 0;
	background: transparent;
	color: var(--color-main-text);
	font-size: 16px;
	font-weight: 550;
	white-space: normal;
	overflow-wrap: anywhere;
}

.pc-settings-navigation button:hover {
	background: var(--color-background-hover);
}

.pc-settings-navigation button[aria-current='page'] {
	border-block-end-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
	font-weight: 700;
}

.pc-settings-content {
	min-inline-size: 0;
}

.pc-settings-content h2 {
	margin-block-end: 20px;
}

.pc-settings-links {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 20px;
}

.pc-settings-links a {
	display: inline-flex;
	align-items: center;
	min-block-size: 44px;
	color: var(--color-main-text);
	text-decoration: underline;
	overflow-wrap: anywhere;
}

.pc-settings-navigation button:focus-visible,
.pc-settings-workspace a:focus-visible,
.pc-settings-content h2:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 3px;
}

.pc-settings-transition {
	margin-block-start: 28px;
	padding-block-start: 16px;
	border-block-start: 1px solid var(--color-border);
	color: var(--color-text-maxcontrast);
}

.pc-settings-dirty-warning {
	margin: 0 0 8px;
	font-size: var(--font-size-floor);
	color: var(--nc-color-on-error-container, #b3261e);
	background-color: var(--nc-color-error-container, #fdecea);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-medium, 4px);
	padding: 8px 12px;
}

@media (width <= 600px) {
	.pc-settings-navigation button {
		flex: 1 1 9rem;
		text-align: start;
	}

	.pc-settings-navigation {
		margin-block: 16px 20px;
	}

	.pc-settings-links {
		flex-direction: column;
		align-items: start;
	}
}
</style>
