import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import SettingsSectionState from '@/views/settings/SettingsSectionState.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app: string, key: string) => key }))

describe('Feature 014 section states', () => {
	it.each(['loading', 'empty', 'error', 'forbidden', 'pending'] as const)('presents %s honestly', async (state) => {
		const wrapper = mount(SettingsSectionState, { props: { state } })
		try {
			expect(wrapper.get('[data-settings-state]').attributes('data-settings-state')).toBe(state)
			expect(wrapper.text()).toContain(`settingsAdmin.${state}`)
			const retry = wrapper.find('[data-test="settings-retry"]')
			expect(retry.exists()).toBe(state === 'error')
			if (retry.exists()) {
				await retry.trigger('click')
				expect(wrapper.emitted('retry')).toHaveLength(1)
			}
		} finally { wrapper.unmount() }
	})
})
