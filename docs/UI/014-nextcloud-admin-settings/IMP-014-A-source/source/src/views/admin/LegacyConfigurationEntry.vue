<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { t } from '@nextcloud/l10n'
import { fetchSessionContext } from '@/services/sessionApi'
import { ApiError } from '@/types/api'
import { direction } from '@/utils/direction'
import { nativeSettingsUrl, openNativeSettings, resolveLegacyAdminDestination } from '@/utils/nativeSettingsNavigation'
import ConfigurationView from './ConfigurationView.vue'
import SettingsSectionState from '@/views/settings/SettingsSectionState.vue'

const route = useRoute()
const router = useRouter()
const state = ref<'loading' | 'forbidden' | 'error' | 'legacy'>('loading')
const displayState = computed(() => state.value === 'legacy' ? 'loading' : state.value)
let generation = 0

async function resolveDestination(): Promise<void> {
	const current = ++generation
	state.value = 'loading'
	try {
		const session = await fetchSessionContext()
		if (current !== generation) return
		const url = nativeSettingsUrl()
		const destination = resolveLegacyAdminDestination(session.capabilities?.canAdminister === true, url, route.query.legacy === '1')
		switch (destination) {
		case 'native':
			if (url) openNativeSettings(url)
			break
		case 'funding':
			await router.replace({ name: 'admin-funding' })
			break
		case 'legacy':
			state.value = 'legacy'
			break
		case 'forbidden':
			state.value = 'forbidden'
			break
		}
	} catch (error) {
		if (current !== generation) return
		state.value = error instanceof ApiError && (error.status === 401 || error.status === 403) ? 'forbidden' : 'error'
	}
}

// The same route component can be reused when the explicit transition fallback query changes.
watch(() => route.query.legacy, resolveDestination, { immediate: true })
onBeforeUnmount(() => { generation++ })
</script>

<template>
	<ConfigurationView v-if="state === 'legacy'" />
	<section v-else :dir="direction" data-test="legacy-configuration-entry" aria-labelledby="legacy-configuration-title">
		<h2 id="legacy-configuration-title">{{ t('pettycash', 'settingsAdmin.title') }}</h2>
		<SettingsSectionState :state="displayState" @retry="resolveDestination" />
		<RouterLink :to="{ name: 'dashboard' }">{{ t('pettycash', 'navigation.dashboard') }}</RouterLink>
	</section>
</template>
