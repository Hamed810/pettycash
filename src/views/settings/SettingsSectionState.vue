<script setup lang="ts">
import { computed } from 'vue'
import { t } from '@nextcloud/l10n'
import { direction } from '@/utils/direction'
import type { SettingsSectionState } from './settingsSections'

const props = defineProps<{ state: SettingsSectionState }>()
const emit = defineEmits<{ retry: [] }>()

const title = computed(() => {
	switch (props.state) {
		case 'loading': return t('pettycash', 'settingsAdmin.initializing')
		case 'empty': return t('pettycash', 'settingsAdmin.empty')
		case 'error': return t('pettycash', 'settingsAdmin.error.loadFailed')
		case 'forbidden': return t('pettycash', 'settingsAdmin.forbidden')
		case 'pending': return t('pettycash', 'settingsAdmin.initializing')
		default: return ''
	}
})
</script>

<template>
	<div
		class="pc-settings-state"
		:dir="direction"
		:data-settings-state="state"
		:role="state === 'error' || state === 'forbidden' ? 'alert' : 'status'"
		:aria-busy="state === 'loading'"
	>
		<h3>{{ title }}</h3>
		<p v-if="state === 'pending'">{{ t('pettycash', 'common.loading') }}</p>
		<button v-if="state === 'error'" type="button" data-test="settings-retry" @click="emit('retry')">
			{{ t('pettycash', 'common.retry') }}
		</button>
	</div>
</template>

<style scoped>
.pc-settings-state {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 8px);
	padding: 2rem 1rem;
	text-align: center;
	overflow-wrap: anywhere;
}

.pc-settings-state h3 {
	margin: 0 0 0.5rem;
	font-size: 20px;
	font-weight: 650;
}

.pc-settings-state p {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.pc-settings-state button {
	min-block-size: 44px;
	margin-block-start: 0.75rem;
	font-size: 16px;
}
</style>
