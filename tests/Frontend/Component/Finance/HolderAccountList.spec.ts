import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

const financeApi = vi.hoisted(() => ({
	listHolders: vi.fn(),
	listHolderAccounts: vi.fn(),
	fetchLedger: vi.fn(),
	listCompletedSheets: vi.fn(),
	getCompletedSheet: vi.fn(),
}))

vi.mock('@/services/financeApi', () => financeApi)

vi.mock('@nextcloud/l10n', () => {
	const translations: Record<string, string> = {
		'common.close': 'Close',
		'financeAccounts.accounts': 'Currency accounts',
		'financeAccounts.accountsHint': 'Each currency balance is independent.',
		'financeAccounts.accountsLabel': 'accounts',
		'financeAccounts.currentBalance': 'Current balance',
		'financeAccounts.movementsLabel': 'movements',
		'financeAccounts.recharge': 'Recharge',
		'financeAccounts.rechargeDisabled': 'Cannot recharge inactive account',
		'financeAccounts.status.active': 'Active',
		'financeAccounts.status.inactive': 'Inactive',
		'financeAccounts.userIdLabel': 'User ID: {id}',
	}
	return {
		t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) => {
			let result = translations[text] ?? text
			result = result.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))
			return result
		}),
		getLanguage: vi.fn(() => 'en'),
		isRTL: vi.fn(() => false),
	}
})

vi.mock('@nextcloud/vue', () => {
	const button = {
		name: 'NcButton',
		props: ['variant', 'disabled', 'loading', 'type', 'size'],
		emits: ['click'],
		template: '<button type="button" v-bind="$attrs" :disabled="disabled || loading" @click="$emit(\'click\', $event)"><slot /></button>'
	}
	const dialog = {
		name: 'NcDialog',
		props: ['open', 'name', 'size', 'noClose', 'closeOnClickOutside'],
		emits: ['update:open'],
		template: '<div v-if="open" role="dialog" data-test="nc-dialog" :aria-label="name"><slot /></div>'
	}
	return { NcButton: button, NcDialog: dialog }
})

import HolderAccountList from '@/components/finance/HolderAccountList.vue'

const accounts = [
	{
		id: 'acc-1',
		userId: 'uid-1',
		currency: 'IRR',
		minorUnit: 2,
		balance: { amountMinor: 150000, currency: 'IRR', minorUnit: 2 },
		active: true,
		version: 3,
		movementCount: 5,
		lastMovementAt: '2026-11-15T10:00:00+00:00',
	},
	{
		id: 'acc-2',
		userId: 'uid-1',
		currency: 'IRR',
		minorUnit: 2,
		balance: { amountMinor: -50000, currency: 'IRR', minorUnit: 2 },
		active: false,
		version: 1,
		movementCount: 0,
		lastMovementAt: null,
	},
]

function mountModal(pinia: ReturnType<typeof createPinia>, holderId: string = 'uid-1') {
	return mount(HolderAccountList, {
		props: { holderId, holderName: 'Alice' },
		global: { plugins: [pinia] },
	})
}

describe('HolderAccountList (T030)', () => {
	let pinia: ReturnType<typeof createPinia>

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		financeApi.listHolderAccounts.mockReset()
	})

	it('opens as a modal overlay when holderId is provided', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		expect(wrapper.find('[data-testid="holder-account-modal"]').exists()).toBe(true)
		wrapper.unmount()
	})

	it('does not render when no holderId is provided', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mount(HolderAccountList, {
			props: { holderId: null, holderName: null },
			global: { plugins: [pinia] },
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="holder-account-modal"]').exists()).toBe(false)
		wrapper.unmount()
	})

	it('renders account cards instead of table rows', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const cards = wrapper.findAll('[data-testid="account-card"]')
		expect(cards.length).toBe(2)
		wrapper.unmount()
	})

	it('shows holder name and user ID in modal header', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		expect(wrapper.text()).toContain('Alice')
		expect(wrapper.text()).toContain('User ID: uid-1')
		wrapper.unmount()
	})

	it('shows balance via BalanceAmount on active card', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const firstCard = wrapper.findAll('[data-testid="account-card"]')[0]!
		expect(firstCard.text()).toContain('1,500.00 IRR')
		wrapper.unmount()
	})

	it('shows owed label for negative balance', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const cards = wrapper.findAll('[data-testid="account-card"]')
		const secondCard = cards[1]!
		expect(secondCard.text()).toContain('financeBalance.owedLabel')
		wrapper.unmount()
	})

	it('shows recharge button for active accounts only', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const cards = wrapper.findAll('[data-testid="account-card"]')
		const activeCard = cards[0]!
		expect(activeCard.find('[data-testid="account-recharge"]').exists()).toBe(true)
		const inactiveCard = cards[1]!
		expect(inactiveCard.find('[data-testid="account-recharge-disabled"]').exists()).toBe(true)
		wrapper.unmount()
	})

	it('emits close event when close button is clicked', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		await wrapper.find('[data-testid="holder-account-modal-close"]').trigger('click')
		expect(wrapper.emitted('close')).toBeTruthy()
		wrapper.unmount()
	})

	it('closes modal on Escape key', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		await wrapper.find('[data-testid="holder-account-modal-dialog"]').trigger('keydown.esc')
		expect(wrapper.emitted('close')).toBeTruthy()
		wrapper.unmount()
	})
})
