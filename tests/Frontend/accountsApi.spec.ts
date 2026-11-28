import { describe, it, expect, vi, beforeEach } from 'vitest'

// The real generateOcsUrl owns the /ocs/v2.php/apps/<app> prefix, so the mock is an identity
// function and the assertions read the app-relative path accountsApi asked it to resolve — the
// same arrangement `tests/Frontend/http.spec.ts` uses for the shared client.
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: vi.fn((path: string) => `/ocs/v2.php${path}`),
	imagePath: vi.fn((path: string) => `/apps/pettycash/${path}`),
	appName: 'pettycash',
	appVersion: '1.0.0'
}))

const request = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: { request: (...args: unknown[]) => request(...args) }
}))

import {
	listAccounts,
	listMovements,
	createAccount,
	chargeAccount,
	updateAccount
} from '@/services/accountsApi'
import type { MovementTypeFilter } from '@/types/api'

/** An OCS success body the server would legitimately return for one of the account reads. */
function ocsOk<T>(data: T) {
	return { status: 200, data: { ocs: { meta: { status: 'ok', statuscode: 200 }, data } } }
}

beforeEach(() => {
	request.mockReset()
})

describe('accountsApi paths and parameters', () => {
	it('lists accounts with default pagination and no includeInactive when none given', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 100, total: 0 }))
		await listAccounts()
		expect(request).toHaveBeenCalledWith(
			expect.objectContaining({
				url: '/ocs/v2.php/apps/pettycash/api/v1/accounts?page=1&pageSize=100'
			})
		)
	})

	it('omits includeInactive when it is not supplied', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 100, total: 0 }))
		await listAccounts({ page: 3, pageSize: 50 })
		const url = request.mock.calls.at(0)?.[0]?.url ?? ''
		expect(url).toContain('/accounts?page=3&pageSize=50')
		expect(url).not.toContain('includeInactive')
	})

	it('serializes includeInactive=true on the account list', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 100, total: 0 }))
		await listAccounts({ includeInactive: true })
		expect(request).toHaveBeenCalledWith(
			expect.objectContaining({
				url:
					'/ocs/v2.php/apps/pettycash/api/v1/accounts?page=1&pageSize=100&includeInactive=true'
			})
		)
	})

	it('lists movements with default page size 25 and no filters', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 25, total: 0 }))
		await listMovements('0b1f5c1e-6f6a-4a1e-9f0c-2f0d6a7b8c9d')
		expect(request).toHaveBeenCalledWith(
			expect.objectContaining({
				url:
					'/ocs/v2.php/apps/pettycash/api/v1/accounts/0b1f5c1e-6f6a-4a1e-9f0c-2f0d6a7b8c9d/movements?page=1&pageSize=25'
			})
		)
	})

	it('encodes optional movement filters and pagination', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 2, pageSize: 25, total: 60 }))
		await listMovements('0b1f5c1e-6f6a-4a1e-9f0c-2f0d6a7b8c9d', {
			page: 2,
			pageSize: 25,
			from: '2026-01-01',
			to: '2026-01-31',
			type: 'consumption',
			search: '  office  '
		})
		const url = request.mock.calls.at(0)?.[0]?.url ?? ''
		expect(url).toContain('from=2026-01-01')
		expect(url).toContain('to=2026-01-31')
		expect(url).toContain('type=consumption')
		expect(url).toContain('search=office')
		expect(url).toContain('page=2&pageSize=25')
	})

	it('omits the search parameter when it is blank after trimming', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 25, total: 0 }))
		await listMovements('0b1f5c1e-6f6a-4a1e-9f0c-2f0d6a7b8c9d', { search: '   ' })
		const url = request.mock.calls.at(0)?.[0]?.url ?? ''
		expect(url).toContain('/movements?')
		expect(url).not.toContain('search')
	})

	it('encodes the account id in the movements path', async () => {
		request.mockResolvedValue(ocsOk({ items: [], page: 1, pageSize: 25, total: 0 }))
		await listMovements('user/uid?x')
		const url = request.mock.calls.at(0)?.[0]?.url ?? ''
		expect(url).toContain('/accounts/user%2Fuid%3Fx/movements?page=1&pageSize=25')
	})
})

describe('accountsApi preserves existing write wrappers', () => {
	it('exposes the unchanged charge, create, and update account writers', () => {
		expect(typeof chargeAccount).toBe('function')
		expect(typeof createAccount).toBe('function')
		expect(typeof updateAccount).toBe('function')
	})
})

// Invalid movement type literals are rejected by the MovementTypeFilter type (verified by typecheck).
// @ts-expect-error 'bogus' is not a member of MovementTypeFilter
const _rejectedMovementType: MovementTypeFilter = 'bogus'
