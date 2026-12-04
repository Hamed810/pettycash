import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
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

vi.mock('vue-router', () => ({
	useRoute: () => ({ params: {} }),
	useRouter: () => ({ push: vi.fn() }),
}))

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
			result = result.replace(/\{(\w+)\}/g, (_match: string, key: string) => String(params?.[key] ?? `{${key}}`))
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
		attachTo: document.body,
	})
}

const modal = () => document.body.querySelector('[data-testid="holder-account-modal"]')
const cards = () => document.body.querySelectorAll<HTMLElement>('.holder-account-modal__account-card')

afterEach(() => {
	document.body.innerHTML = ''
})

describe('HolderAccountList (T030)', () => {
	let pinia: ReturnType<typeof createPinia>

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		financeApi.listHolderAccounts.mockReset()
		financeApi.fetchLedger.mockReset()
		financeApi.getCompletedSheet.mockReset()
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
		expect(modal()).not.toBeNull()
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
		mount(HolderAccountList, {
			props: { holderId: null, holderName: null },
			global: { plugins: [pinia] },
			attachTo: document.body,
		})
		await flushPromises()
		expect(modal()).toBeNull()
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
		expect(cards().length).toBe(2)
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
		expect(modal()!.textContent).toContain('Alice')
		expect(modal()!.textContent).toContain('User ID: uid-1')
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
		const firstCard = cards()[0]!
		expect(firstCard.textContent).toContain('1,500.00 IRR')
		wrapper.unmount()
	})

	it('shows signed negative balance without owed label', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const card = cards()[1]!
		expect(card.textContent).toContain('-500.00 IRR')
		expect(card.textContent).not.toContain('financeBalance.owedLabel')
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
		const card = cards()[0]!
		expect(card.querySelector('[data-testid="account-recharge"]')).not.toBeNull()
		const inactiveCard = cards()[1]!
		expect(inactiveCard.querySelector('[data-testid="account-recharge-disabled"]')).not.toBeNull()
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
		const close = document.body.querySelector<HTMLElement>('[data-testid="holder-account-modal-close"]')!
		close.click()
		await wrapper.vm.$nextTick()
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
		const dialog = document.body.querySelector<HTMLElement>('[data-testid="holder-account-modal-dialog"]')!
		dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
		await wrapper.vm.$nextTick()
		expect(wrapper.emitted('close')).toBeTruthy()
		wrapper.unmount()
	})

	it('keeps the ledger mounted while the shared completed-sheet modal is open and restores focus to the sheet link', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		financeApi.fetchLedger.mockResolvedValue({
			account: accounts[0],
			items: [
				{
					id: 'mv-sheet',
					type: 'CONSUMPTION',
					currency: 'IRR',
					minorUnit: 2,
					occurredAt: '2026-11-15T09:00:00+00:00',
					description: '',
					recharge: null,
					expense: { amountMinor: 200000, currency: 'IRR', minorUnit: 2 },
					balanceAfter: { amountMinor: 150000, currency: 'IRR', minorUnit: 2 },
					approved: { approvedCount: 1, totalCount: 1 },
					sheet: { id: 'sheet-1', reference: 'SHEET-001', title: 'Office supplies' },
					sourceRevisionId: 'rev-1',
					sheetDetailEligible: true,
				},
			],
			page: 1,
			pageSize: 25,
			total: 1,
		})
		financeApi.getCompletedSheet.mockResolvedValue({
			id: 'sheet-1',
			userId: 'uid-1',
			reference: 'SHEET-001',
			title: 'Office supplies',
			currency: 'IRR',
			minorUnit: 2,
			purchaser: { userId: 'uid-1', displayName: 'Alice' },
			status: 'COMPLETED',
			totalTransactionCount: 0,
			approvedTransactionCount: 0,
			rejectedTransactionCount: 0,
			postedAmount: { amountMinor: 0, currency: 'IRR', minorUnit: 2 },
			postingCount: 0,
			createdAt: '2026-11-15T08:00:00+00:00',
			completedAt: '2026-11-16T08:00:00+00:00',
			accountId: 'acc-1',
			financeStartedAt: null,
			firstSubmittedAt: '2026-11-15T09:00:00+00:00',
			transactions: [],
		})

		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()

		const ledgerBefore = document.body.querySelector<HTMLElement>('[data-testid="account-ledger-table"]')
		const link = document.body.querySelector<HTMLElement>('[data-testid="ledger-sheet-link"]')
		expect(ledgerBefore).not.toBeNull()
		expect(link).not.toBeNull()
		const ledgerReadsBefore = financeApi.fetchLedger.mock.calls.length

		link!.focus()
		link!.click()
		await flushPromises()

		expect(document.body.querySelector('[data-testid="sheet-details-modal"]')).not.toBeNull()
		// The hosted ledger is not unmounted, so its selection, filters, pagination, and scroll survive.
		expect(document.body.querySelector('[data-testid="account-ledger-table"]')).toBe(ledgerBefore)
		expect(financeApi.fetchLedger).toHaveBeenCalledTimes(ledgerReadsBefore)

		document.body.querySelector<HTMLElement>('[data-testid="sheet-details-modal-close"]')!.click()
		await flushPromises()

		expect(document.body.querySelector('[data-testid="sheet-details-modal"]')).toBeNull()
		expect(document.body.querySelector('[data-testid="account-ledger-table"]')).toBe(ledgerBefore)
		expect(document.activeElement).toBe(link)
		wrapper.unmount()
	})

	it('finance-holder-recharge-dialog-not-opening: the recharge layer does not intercept pointer events while closed', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const layer = document.body.querySelector<HTMLElement>('.holder-account-modal__recharge-layer')!
		expect(layer).not.toBeNull()
		expect(layer.style.pointerEvents).toBe('none')
		wrapper.unmount()
	})

	it('finance-holder-recharge-dialog-not-opening: the recharge layer receives pointer events while open', async () => {
		financeApi.listHolderAccounts.mockResolvedValue({
			holder: { userId: 'uid-1', displayName: 'Alice' },
			items: accounts,
			page: 1,
			pageSize: 25,
			total: 2,
		})
		const wrapper = mountModal(pinia, 'uid-1')
		await flushPromises()
		const recharge = document.body.querySelector<HTMLElement>('[data-testid="account-recharge"]')!
		recharge.click()
		await wrapper.vm.$nextTick()
		const layer = document.body.querySelector<HTMLElement>('.holder-account-modal__recharge-layer')!
		expect(layer.style.pointerEvents).toBe('auto')
		wrapper.unmount()
	})
})
