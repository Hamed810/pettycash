import { describe, it, expect, vi, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

vi.mock('@/services/accountsApi', () => ({
	listAccounts: vi.fn(),
	listMovements: vi.fn(),
	createAccount: vi.fn(),
	chargeAccount: vi.fn(),
	updateAccount: vi.fn()
}))

import {
	listAccounts,
	listMovements,
	createAccount,
	chargeAccount,
	updateAccount
} from '@/services/accountsApi'
import { useAccountStore } from '@/stores/accounts'
import type { Movement, Page, Account } from '@/types/api'

const listAccountsMock = vi.mocked(listAccounts)
const listMovementsMock = vi.mocked(listMovements)
const createAccountMock = vi.mocked(createAccount)
const chargeAccountMock = vi.mocked(chargeAccount)
const updateAccountMock = vi.mocked(updateAccount)

function accountPage(items: Account[], total = items.length): Page<Account> {
	return { items, page: 1, pageSize: 100, total }
}

function movementPage(items: Movement[], total = items.length): Page<Movement> {
	return { items, page: 1, pageSize: 25, total }
}

function anAccount(id: string): Account {
	return {
		id,
		userId: 'user-1',
		balance: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
		active: true,
		version: 1
	}
}

function aMovement(id: string): Movement {
	return {
		id,
		type: 'CHARGE',
		amount: { amountMinor: 1000, currency: 'IRR', minorUnit: 0 },
		balanceAfter: { amountMinor: 1000, currency: 'IRR', minorUnit: 0 },
		description: 'Test movement',
		occurredAt: '2026-01-01T00:00:00Z'
	}
}

beforeEach(() => {
	setActivePinia(createPinia())
	vi.resetAllMocks()
	listAccountsMock.mockResolvedValue(accountPage([]))
	listMovementsMock.mockResolvedValue(movementPage([]))
	createAccountMock.mockResolvedValue(anAccount('acc-1'))
	chargeAccountMock.mockResolvedValue({ account: anAccount('acc-1'), movement: aMovement('m-1') })
	updateAccountMock.mockResolvedValue(anAccount('acc-1'))
})

describe('account store filters', () => {
	it('setFilters stores filters and resets page to 1', () => {
		const store = useAccountStore()
		store.movementPage = 3
		store.movementTotal = 50

		store.setFilters({ from: '2026-01-01', type: 'charge' })

		expect(store.movementFilters).toEqual({ from: '2026-01-01', type: 'charge' })
		expect(store.movementPage).toBe(1)
		expect(store.movements).toEqual([])
		expect(store.movementTotal).toBe(0)
	})

	it('clearFilters empties filters and resets page to 1', () => {
		const store = useAccountStore()
		store.setFilters({ from: '2026-01-01', search: 'foo' })
		store.movementPage = 3

		store.clearFilters()

		expect(store.movementFilters).toEqual({})
		expect(store.movementPage).toBe(1)
		expect(store.movements).toEqual([])
		expect(store.movementTotal).toBe(0)
	})

	it('loadMovements sends filters to the API', async () => {
		const store = useAccountStore()
		store.accounts = [anAccount('acc-public')]
		store.selectedAccountId = 'acc-public'
		store.movementFilters = { from: '2026-01-01', to: '2026-01-31', type: 'consumption', search: 'coffee' }
		listMovementsMock.mockResolvedValue(movementPage([aMovement('m-1')], 1))

		await store.loadMovements(1)

		expect(listMovementsMock).toHaveBeenCalledWith('acc-public', {
			page: 1,
			pageSize: 25,
			from: '2026-01-01',
			to: '2026-01-31',
			type: 'consumption',
			search: 'coffee'
		})
		expect(store.movements).toHaveLength(1)
		expect(store.movementTotal).toBe(1)
	})

	it('loadMovements omits unset filters', async () => {
		const store = useAccountStore()
		store.accounts = [anAccount('acc-public')]
		store.selectedAccountId = 'acc-public'
		store.movementFilters = { search: 'tea' }
		listMovementsMock.mockResolvedValue(movementPage([]))

		await store.loadMovements(2)

		expect(listMovementsMock).toHaveBeenCalledWith(
			expect.any(String),
			expect.objectContaining({ page: 2, pageSize: 25, search: 'tea' })
		)
		expect(listMovementsMock).not.toHaveBeenCalledWith(
			expect.any(String),
			expect.objectContaining({ from: expect.anything() })
		)
	})

	it('filters persist across multiple loadMovements calls', async () => {
		const store = useAccountStore()
		store.accounts = [anAccount('acc-public')]
		store.selectedAccountId = 'acc-public'
		store.movementFilters = { type: 'charge' }
		listMovementsMock.mockResolvedValue(movementPage([aMovement('m-1')]))

		await store.loadMovements(1)
		await store.loadMovements(2)

		expect(listMovementsMock).toHaveBeenCalledTimes(2)
		expect(listMovementsMock.mock.calls[0]![1]).toMatchObject({ type: 'charge' })
		expect(listMovementsMock.mock.calls[1]![1]).toMatchObject({ type: 'charge', page: 2 })
	})

	it('clearFilters removes filters from subsequent requests', async () => {
		const store = useAccountStore()
		store.accounts = [anAccount('acc-public')]
		store.selectedAccountId = 'acc-public'
		store.movementFilters = { from: '2026-01-01' }
		listMovementsMock.mockResolvedValue(movementPage([]))

		await store.loadMovements(1)
		expect(listMovementsMock.mock.calls[0]![1]).toMatchObject({ from: '2026-01-01' })

		store.clearFilters()
		await store.loadMovements(1)
		expect(listMovementsMock.mock.calls[1]![1]).not.toHaveProperty('from')
	})

	it('selectAccount resets page but preserves filters', () => {
		const store = useAccountStore()
		store.setFilters({ type: 'consumption' })
		store.movementPage = 3

		store.selectAccount('acc-2')

		expect(store.movementFilters).toEqual({ type: 'consumption' })
		expect(store.movementPage).toBe(1)
	})
})
