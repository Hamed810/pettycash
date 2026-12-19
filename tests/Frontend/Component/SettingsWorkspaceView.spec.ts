import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import SettingsWorkspaceView from '@/views/settings/SettingsWorkspaceView.vue'
import { SETTINGS_SECTIONS } from '@/views/settings/settingsSections'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, key: string) => key,
	getLanguage: () => 'en',
	isRTL: () => false,
}))

const applicationUrl = '/cloud/index.php/apps/pettycash/'

const SECTION_TEST_IDS: Record<string, string> = {
	overview: 'configuration-overview',
	'cost-centers': 'cost-center-directory',
	'finance-managers': 'finance-assignment-directory',
	'expense-types': 'expense-type-directory',
	currencies: 'currency-directory',
	accounts: 'account-holder-directory',
	audit: 'configuration-audit-workspace',
}

const pinia = createPinia()
setActivePinia(pinia)

function mountWorkspace() {
	return mount(SettingsWorkspaceView, { props: { applicationUrl }, attachTo: document.body, global: { plugins: [pinia] } })
}

describe('Feature 014 native workspace foundation', () => {
	it('has exactly seven destinations, defaults to Overview and never fabricates data', async () => {
		const wrapper = mountWorkspace()
		try {
			expect(wrapper.findAll('[data-settings-section]')).toHaveLength(7)
			expect(wrapper.get('[aria-current="page"]').attributes('data-settings-section')).toBe('overview')
			for (const section of SETTINGS_SECTIONS) {
				await wrapper.get(`[data-settings-section="${section}"]`).trigger('click')
				expect(wrapper.get('[aria-current="page"]').attributes('data-settings-section')).toBe(section)
				expect(wrapper.find(`[data-test="${SECTION_TEST_IDS[section]}"]`).exists()).toBe(true)
				expect(wrapper.get('#pettycash-admin-section-heading').element).toBe(document.activeElement)
			}
			expect(wrapper.get('[data-test="settings-legacy-link"]').attributes('href')).toBe(`${applicationUrl}#/admin/configuration?legacy=1`)
			expect(wrapper.get('[data-test="settings-funding-link"]').attributes('href')).toBe(`${applicationUrl}#/admin/funding`)
		} finally { wrapper.unmount() }
	})

	it('guards dirty forms before section switches and page unload, not pristine forms', async () => {
		const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
		const wrapper = mountWorkspace()
		try {
			await wrapper.get('[data-settings-section="cost-centers"]').trigger('click')
			expect(confirm).not.toHaveBeenCalled()
			wrapper.vm.setDirty(true)
			const leave = new Event('beforeunload', { cancelable: true })
			window.dispatchEvent(leave)
			expect(leave.defaultPrevented).toBe(true)
			await wrapper.get('[data-settings-section="currencies"]').trigger('click')
			expect(confirm).toHaveBeenCalledTimes(1)
			expect(wrapper.get('[aria-current="page"]').attributes('data-settings-section')).toBe('cost-centers')
			confirm.mockReturnValue(true)
			await wrapper.get('[data-settings-section="currencies"]').trigger('click')
			expect(wrapper.get('[aria-current="page"]').attributes('data-settings-section')).toBe('currencies')
			const pristine = new Event('beforeunload', { cancelable: true })
			window.dispatchEvent(pristine)
			expect(pristine.defaultPrevented).toBe(false)
		} finally {
			wrapper.unmount()
			confirm.mockRestore()
		}
	})
})
