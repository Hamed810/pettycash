import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'

vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) =>
		text.replace(/\{(\w+)\}/g, (_match: string, key: string) => String(params?.[key] ?? `{${key}}`))),
	getLanguage: vi.fn(() => 'en'),
	isRTL: vi.fn(() => false),
}))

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
		template: '<div v-if="open" role="dialog" data-test="nc-dialog" :aria-label="name"><h2 data-test="nc-dialog-heading">{{ name }}</h2><slot /></div>'
	}
	return { NcButton: button, NcDialog: dialog }
})

const financeApi = vi.hoisted(() => ({
	listHolderAccounts: vi.fn(),
	fetchLedger: vi.fn()
}))

vi.mock('@/services/financeApi', () => financeApi)

vi.mock('@/services/accountsApi', () => ({
	chargeAccount: vi.fn()
}))

import { chargeAccount } from '@/services/accountsApi'
import { listHolderAccounts, fetchLedger } from '@/services/financeApi'
import { useFinanceStore } from '@/stores/finance'
import type { AccountMutationResult, FinanceLedgerPage, HolderAccountSummary } from '@/types/api'
import { ApiError } from '@/types/api'
import HolderAccountList from '@/components/finance/HolderAccountList.vue'

const chargeAccountMock = vi.mocked(chargeAccount)
const listHolderAccountsMock = vi.mocked(listHolderAccounts)
const fetchLedgerMock = vi.mocked(fetchLedger)

function account(overrides: Partial<HolderAccountSummary> = {}): HolderAccountSummary {
	return {
		id: 'acc-1',
		userId: 'uid-1',
		currency: 'IRR',
		minorUnit: 2,
		balance: { amountMinor: 150000, currency: 'IRR', minorUnit: 2 },
		active: true,
		version: 3,
		movementCount: 2,
		lastMovementAt: '2026-11-15T10:00:00+00:00',
		...overrides
	}
}

function chargeResult(overrides: Partial<AccountMutationResult> = {}): AccountMutationResult {
	return {
		account: { ...account(), balance: { amountMinor: 650000, currency: 'IRR', minorUnit: 2 }, version: 4 },
		movement: {
			id: 'mv-1',
			type: 'CHARGE',
			amount: { amountMinor: 500000, currency: 'IRR', minorUnit: 2 },
			balanceAfter: { amountMinor: 650000, currency: 'IRR', minorUnit: 2 },
			description: 'Recharge',
			occurredAt: '2026-11-16T10:00:00+00:00',
			sourceRevisionId: null
		},
		...overrides
	}
}

function ledgerPage(): FinanceLedgerPage {
	return { account: account({ id: 'acc-1' }), items: [], page: 1, pageSize: 25, total: 0 }
}

async function settle(): Promise<void> {
	await flushPromises()
	await new Promise((resolve) => setTimeout(resolve, 0))
	await flushPromises()
}

const cards = () => document.body.querySelectorAll<HTMLElement>('.holder-account-modal__account-card')

async function mountAccountList(accounts: HolderAccountSummary[]) {
	const store = useFinanceStore()
	store.selectedHolderUid = 'uid-1'
	store.selectedHolderName = 'Alice'
	listHolderAccountsMock.mockResolvedValue({
		holder: { userId: 'uid-1', displayName: 'Alice' },
		items: accounts,
		page: 1,
		pageSize: 25,
		total: accounts.length
	})
	const wrapper = mount(HolderAccountList, {
		props: { holderId: 'uid-1', holderName: 'Alice' },
		global: {},
		attachTo: document.body
	})
	await flushPromises()
	return { wrapper, store }
}

function rechargeButton(cardIndex = 0): HTMLElement {
	return cards()[cardIndex]!.querySelector<HTMLElement>('[data-testid="account-recharge"]')!
}

function rechargeDisabled(cardIndex = 0): HTMLElement {
	return cards()[cardIndex]!.querySelector<HTMLElement>('[data-testid="account-recharge-disabled"]')!
}

function el(selector: string): HTMLElement | null {
	return document.body.querySelector<HTMLElement>(selector)
}

async function setInput(selector: string, value: string): Promise<void> {
	const input = el(selector)! as HTMLInputElement
	input.value = value
	input.dispatchEvent(new Event('input', { bubbles: true }))
	await flushPromises()
}

async function click(selector: string): Promise<void> {
	el(selector)!.click()
	await flushPromises()
}

async function openAndConfirm(amount = '10.00'): Promise<void> {
	rechargeButton().click()
	await flushPromises()
	await setInput('[data-testid="recharge-amount-input"]', amount)
	await click('[data-testid="recharge-button-review"]')
	await click('[data-testid="recharge-button-confirm"]')
}

describe('RechargeDialog via HolderAccountList (T027)', () => {
	let pinia: Pinia

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		chargeAccountMock.mockReset()
		listHolderAccountsMock.mockReset()
		fetchLedgerMock.mockReset()
	})

	afterEach(() => {
		document.body.innerHTML = ''
	})

	it('opens the recharge dialog for an active account', async () => {
		await mountAccountList([account(), account({ id: 'acc-2', active: false })])
		await rechargeButton().click()
		await flushPromises()
		expect(el('[data-testid="recharge-step-amount"]')).not.toBeNull()
	})

	it('offers no executable recharge action for an inactive account', async () => {
		await mountAccountList([account(), account({ id: 'acc-2', active: false })])
		expect(rechargeDisabled(1)).not.toBeNull()
		expect(el('[data-testid="recharge-step-amount"]')).toBeNull()
	})

	it('blocks review on an invalid amount and sends no POST', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		const { store } = await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', 'abc')
		expect(store.rechargeValidationReason).toBe('malformed')
		expect(store.canConfirm).toBe(false)
		expect(store.rechargeStatus).toBe('idle')
		await click('[data-testid="recharge-button-review"]')
		expect(store.rechargeStatus).toBe('idle')
		expect(chargeAccountMock).not.toHaveBeenCalled()
	})

	it('reaches review with a valid amount', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		const { store } = await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		expect(store.rechargeAmountMinor).toBe(1000)
		await click('[data-testid="recharge-button-review"]')
		await flushPromises()
		expect(el('[data-testid="recharge-step-review"]')).not.toBeNull()
	})

	it('sends no POST when entering review', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		await click('[data-testid="recharge-button-review"]')
		await flushPromises()
		expect(chargeAccountMock).not.toHaveBeenCalled()
	})

	it('shows account, currency, amount and balance in review', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		await click('[data-testid="recharge-button-review"]')
		await flushPromises()
		const review = el('[data-testid="recharge-step-review"]')!
		expect(review.textContent).toContain('acc-1')
		expect(review.textContent).toContain('IRR')
		expect(review.textContent).toContain('10.00 IRR')
		expect(review.textContent).toContain('1,500.00 IRR')
	})

	it('calls the store submission exactly once on explicit confirm', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		await mountAccountList([account()])
		await openAndConfirm()
		expect(chargeAccountMock).toHaveBeenCalledTimes(1)
	})

	it('does not re-submit while submitting and reaches success', async () => {
		let resolveCharge!: (value: AccountMutationResult) => void
		const pending = new Promise<AccountMutationResult>((res) => {
			resolveCharge = res
		})
		chargeAccountMock.mockReturnValue(pending)
		const { store } = await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		await click('[data-testid="recharge-button-review"]')
		await flushPromises()
		await click('[data-testid="recharge-button-confirm"]')
		await flushPromises()
		expect(chargeAccountMock).toHaveBeenCalledTimes(1)
		expect(store.rechargeStatus).toBe('submitting')
		expect(el('[data-testid="recharge-button-confirm"]')).toBeNull()
		expect(el('[data-testid="recharge-step-submitting"]')).not.toBeNull()
		resolveCharge(chargeResult())
		await settle()
		expect(chargeAccountMock).toHaveBeenCalledTimes(1)
		expect(store.rechargeStatus).toBe('success')
	})

	it('shows the server-authoritative balance on success', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		const { store } = await mountAccountList([account()])
		await openAndConfirm()
		await settle()
		expect(store.rechargeStatus).toBe('success')
		const success = el('[data-testid="recharge-step-success"]')!
		expect(success.textContent).toContain('financeRecharge.state.success')
		expect(success.textContent).toContain('6,500.00 IRR')
		expect(success.textContent).not.toContain('1,510.00 IRR')
		expect(store.rechargeBalance?.amountMinor).toBe(650000)
	})

	it('refreshes holder accounts and ledger page 1 after success', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		fetchLedgerMock.mockResolvedValue(ledgerPage())
		const { store } = await mountAccountList([account()])
		store.selectedAccountId = 'acc-1'
		await openAndConfirm()
		await settle()
		expect(listHolderAccountsMock).toHaveBeenCalledTimes(2)
		expect(fetchLedgerMock).toHaveBeenCalledWith('acc-1', { page: 1, pageSize: 25 })
	})

	it('keeps a definitive failure as error, never success', async () => {
		chargeAccountMock.mockRejectedValue(new Error('pettycash.error.forbidden'))
		const { store } = await mountAccountList([account()])
		await openAndConfirm()
		await settle()
		expect(store.rechargeStatus).toBe('error')
		expect(el('[data-testid="recharge-step-error"]')).not.toBeNull()
		expect(el('[data-testid="recharge-error"]')!.textContent).toContain('pettycash.error.forbidden')
		expect(store.rechargeBalance?.amountMinor).toBe(150000)
	})

	it('exposes safe retry for an unknown network result', async () => {
		chargeAccountMock.mockRejectedValue(new ApiError(0, { code: 'NETWORK_FAILURE', message: 'pettycash.error.network' }))
		const { store } = await mountAccountList([account()])
		await openAndConfirm()
		await settle()
		expect(store.rechargeStatus).toBe('unknown')
		expect(el('[data-testid="recharge-step-unknown"]')).not.toBeNull()
		expect(el('[data-testid="recharge-button-retry"]')!.textContent).toContain('financeRecharge.button.retry')
	})

	it('retry reuses the same command id via the store', async () => {
		chargeAccountMock.mockRejectedValueOnce(new ApiError(0, { code: 'NETWORK_FAILURE', message: 'pettycash.error.network' }))
		chargeAccountMock.mockResolvedValue(chargeResult())
		const { store } = await mountAccountList([account()])
		await openAndConfirm()
		await settle()
		const firstId = chargeAccountMock.mock.calls[0]![2]?.commandId
		expect(firstId).toBeDefined()
		await click('[data-testid="recharge-button-retry"]')
		await settle()
		expect(chargeAccountMock).toHaveBeenCalledTimes(2)
		expect(chargeAccountMock.mock.calls[1]![2]?.commandId).toBe(firstId)
		expect(store.rechargeStatus).toBe('success')
	})

	it('cancel/close clears the recharge draft', async () => {
		chargeAccountMock.mockResolvedValue(chargeResult())
		const { store } = await mountAccountList([account()])
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		expect(store.rechargeAccountId).toBe('acc-1')
		expect(store.rechargeAmountMinor).toBe(1000)
		await click('[data-testid="recharge-button-cancel"]')
		await flushPromises()
		expect(store.rechargeAccountId).toBeNull()
		expect(store.rechargeAmountText).toBe('')
		expect(store.rechargeAmountMinor).toBeNull()
		expect(store.rechargeStatus).toBe('idle')
		expect(store.rechargeCommandId).toBeNull()
		expect(el('[data-testid="recharge-step-amount"]')).toBeNull()
	})

	it('switching account clears the recharge draft', async () => {
		const { store } = await mountAccountList([
			account(),
			account({ id: 'acc-2', active: true, userId: 'uid-1', version: 5 })
		])
		fetchLedgerMock.mockResolvedValue(ledgerPage())
		await rechargeButton().click()
		await flushPromises()
		await setInput('[data-testid="recharge-amount-input"]', '10.00')
		expect(store.rechargeAccountId).toBe('acc-1')
		expect(store.rechargeStatus).toBe('idle')
		store.selectAccount('acc-2')
		expect(store.rechargeAccountId).toBeNull()
		expect(store.rechargeStatus).toBe('idle')
		expect(store.rechargeCommandId).toBeNull()
	})

	it('finance-holder-recharge-dialog-not-opening: the recharge dialog layer mounts on Recharge and unmounts on cancel while the holder stays', async () => {
		await mountAccountList([account(), account({ id: 'acc-2', active: false })])
		expect(el('[data-testid="recharge-dialog"]')).toBeNull()
		await rechargeButton().click()
		await flushPromises()
		// Dialog is mounted and interactive (amount step present).
		expect(el('[data-testid="recharge-dialog"]')).not.toBeNull()
		expect(el('[data-testid="recharge-step-amount"]')).not.toBeNull()
		expect(el('[data-testid="recharge-amount-input"]')).not.toBeNull()
		// Cancel closes only the recharge dialog; the holder modal / account cards remain.
		await click('[data-testid="recharge-button-cancel"]')
		await flushPromises()
		expect(el('[data-testid="recharge-dialog"]')).toBeNull()
		expect(cards().length).toBe(2)
		expect(el('[data-testid="account-recharge"]')).not.toBeNull()
	})
})
