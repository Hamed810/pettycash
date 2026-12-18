import { afterEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import LegacyConfigurationEntry from '@/views/admin/LegacyConfigurationEntry.vue'
import { nativeSettingsUrl, resolveLegacyAdminDestination } from '@/utils/nativeSettingsNavigation'

const fetchContext = vi.hoisted(() => vi.fn())
const openNative = vi.hoisted(() => vi.fn())
vi.mock('@/services/sessionApi', () => ({ fetchSessionContext: fetchContext }))
vi.mock('@/utils/nativeSettingsNavigation', async (importOriginal) => ({
	...await importOriginal<typeof import('@/utils/nativeSettingsNavigation')>(),
	openNativeSettings: openNative,
}))
vi.mock('@/views/admin/ConfigurationView.vue', () => ({ default: { template: '<div data-test="old-configuration" />' } }))
vi.mock('@nextcloud/l10n', () => ({ t: (_app: string, key: string) => key, getLanguage: () => 'en', isRTL: () => false }))

function setPlatformUrl(value: string) {
	document.getElementById('pettycash-app')?.remove()
	const el = document.createElement('div')
	el.id = 'pettycash-app'
	el.dataset.nativeSettingsUrl = value
	document.body.append(el)
}

async function enter(canAdminister: boolean, url: string, legacy = false) {
	setPlatformUrl(url)
	fetchContext.mockResolvedValue({ capabilities: { canAdminister } })
	const router = createRouter({ history: createMemoryHistory(), routes: [
		{ path: '/', name: 'dashboard', component: { template: '<div />' } },
		{ path: '/admin/configuration', name: 'admin-configuration', component: LegacyConfigurationEntry },
		{ path: '/admin/funding', name: 'admin-funding', component: { template: '<div />' } },
	] })
	await router.push(legacy ? '/admin/configuration?legacy=1' : '/admin/configuration')
	await router.isReady()
	const wrapper = mount(LegacyConfigurationEntry, { global: { plugins: [router] } })
	await flushPromises()
	return { wrapper, router }
}

afterEach(() => {
	document.getElementById('pettycash-app')?.remove()
	vi.clearAllMocks()
})

describe('authorization-aware legacy administration entry', () => {
	it('sends a platform administrator to native settings', async () => {
		const { wrapper } = await enter(true, '/cloud/index.php/settings/admin/pettycash')
		try {
			expect(openNative).toHaveBeenCalledWith('/cloud/index.php/settings/admin/pettycash')
			expect(wrapper.find('[data-test="old-configuration"]').exists()).toBe(false)
		} finally { wrapper.unmount() }
	})

	it('retains the existing configuration only through the explicit platform-admin transition fallback', async () => {
		const { wrapper } = await enter(true, '/settings/admin/pettycash', true)
		try {
			expect(openNative).not.toHaveBeenCalled()
			expect(wrapper.find('[data-test="old-configuration"]').exists()).toBe(true)
		} finally { wrapper.unmount() }
	})

	it.each([false, true])('preserves internal administrator account operations without native access (fallback=%s)', async (legacy) => {
		const { wrapper, router } = await enter(true, '', legacy)
		try {
			expect(router.currentRoute.value.name).toBe('admin-funding')
			expect(openNative).not.toHaveBeenCalled()
			expect(wrapper.find('[data-test="old-configuration"]').exists()).toBe(false)
		} finally { wrapper.unmount() }
	})

	it('does not open either administrative surface without entitlement, even with a hint', async () => {
		const { wrapper } = await enter(false, '/settings/admin/pettycash', true)
		try {
			expect(wrapper.get('[data-settings-state]').attributes('data-settings-state')).toBe('forbidden')
			expect(wrapper.find('[data-test="old-configuration"]').exists()).toBe(false)
			expect(openNative).not.toHaveBeenCalled()
		} finally { wrapper.unmount() }
	})

	it('ignores a non-local navigation hint and never interprets it as an authorization grant', () => {
		setPlatformUrl('https://unrelated.example/settings/admin/pettycash')
		expect(nativeSettingsUrl()).toBeNull()
		expect(resolveLegacyAdminDestination(false, '/settings/admin/pettycash', false)).toBe('forbidden')
	})
})
