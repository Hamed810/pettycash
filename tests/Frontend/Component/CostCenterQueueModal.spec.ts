// Cost Center queue - transaction detail modal opens instead of navigating away (Bug: cost-center-modal-stuck)
//
// Regression test for the post-F012 regression where clicking a transaction's "View details" from within
// the cost center sheet's transaction table navigated away via `router.push('review-detail')` instead of
// opening the shared `TransactionDetailsModal` overlay above the sheet. After the fix, the `actions`
// cell's `openDetail` callback is `openTransactionDetailModal`, so no route navigation occurs.
//
// Mounts `CostCenterQueueView` with a stubbed pinia/router and asserts:
//   - clicking the row's "View" button opens `TransactionDetailsModal` (modalOpen becomes true)
//   - `router.push` is NOT called (no navigation away from the sheet)
//
// l10n returns catalogue keys in this test environment, so assertions target keys.
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia, type Pinia } from 'pinia'
import { createRouter, createWebHashHistory, type Router } from 'vue-router'
import CostCenterQueueView from '@/views/reviews/CostCenterQueueView.vue'
import { useReviewsStore } from '@/stores/reviews'
import { routes } from '@/router'
import type { TransactionSummary } from '@/types/api'

const ocsRequest = vi.hoisted(() => vi.fn())

vi.mock('@nextcloud/l10n', async (importOriginal) => {
	const actual = await importOriginal<typeof import('@nextcloud/l10n')>()
	return { ...actual, getLanguage: () => 'en', isRTL: () => false }
})

vi.mock('@nextcloud/axios', () => ({
	default: {
		request: (...args: unknown[]) => ocsRequest(...args),
		isAxiosError: (error: unknown) => Boolean((error as { isAxiosError?: boolean } | null)?.isAxiosError),
		interceptors: {
			request: { use: vi.fn() },
			response: { use: vi.fn() }
		}
	}
}))

vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (path: string) => `/ocs/v2.php${path}`,
	generateRemoteUrl: (path: string) => `/remote.php${path}`,
	imagePath: (path: string) => `/apps/pettycash/${path}`,
	appName: 'pettycash',
	appVersion: '1.0.0'
}))

function emptyOcsResponse(config: { url?: string }) {
	const url = config?.url ?? ''
	const data = /\/transactions(\?|$)/.test(url) ? [] : { items: [], page: 1, pageSize: 25, total: 0 }
	return { status: 200, data: { ocs: { meta: { status: 'ok', statuscode: 200 }, data } } }
}

function createTestRouter(): Router {
	return createRouter({
		history: createWebHashHistory(),
		routes: routes.map(({ path, name, props }) => ({
			path,
			name,
			props,
			component: { template: '<div />' }
		}))
	})
}

function costCenterTransaction(
	id: string,
	overrides: Partial<TransactionSummary> = {}
): TransactionSummary {
	const base = {
		id,
		sheetId: 'sheet-1',
		stage: 'COST_CENTER',
		status: 'AWAITING_COST_CENTER_REVIEW',
		finalOutcome: null,
		evidenceRequired: false,
		evidenceCount: 0,
		version: 1,
		latestDecision: null,
		activeRevision: {
			id: `rev-${id}`,
			number: 1,
			expenseDate: '2026-09-20',
			amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 0 },
			description: 'Expense',
			costCenter: { id: 'cc-1', code: 'CC001', name: 'Cost Center' },
			expenseType: { id: 'et-1', name: 'Travel' },
			createdBy: 'user1',
			createdAt: '2026-09-20T10:00:00Z',
			active: true
		}
	}
	return {
		...base,
		...overrides,
		activeRevision: overrides.activeRevision
			? { ...base.activeRevision, ...overrides.activeRevision }
			: base.activeRevision
	} as TransactionSummary
}

describe('CostCenterQueueView - transaction detail modal (bug: cost-center-modal-stuck)', () => {
	let pinia: Pinia
	let router: Router

	beforeEach(() => {
		pinia = createPinia()
		router = createTestRouter()
		setActivePinia(pinia)
		ocsRequest.mockReset()
		// Queue fetch resolves to an empty-but-valid page; per-sheet / per-transaction detail reads
		// resolve to empty too, so the view mounts without hanging on the network.
		ocsRequest.mockImplementation((config: { url?: string }) => {
			const url = config?.url ?? ''
			if (/queues\/cost-center\/sheets/.test(url)) {
				return Promise.resolve(emptyOcsResponse({ url }))
			}
			if (/\/sheets\/[^/]+\/reviews?/.test(url) || /\/transactions\/[^/]+/.test(url)) {
				return Promise.resolve(emptyOcsResponse({ url }))
			}
			return Promise.resolve(emptyOcsResponse({ url }))
		})
	})

	afterEach(() => {
		document.body.innerHTML = ''
	})

	async function mountLocalQueue(): Promise<VueWrapper> {
		await router.push('/reviews/cost-center')
		await router.isReady()
		const wrapper = mount(CostCenterQueueView, {
			global: { plugins: [pinia, router] },
			attachTo: document.body
		})
		await flushPromises()
		return wrapper
	}

	function seedCostCenterQueue(items: TransactionSummary[]) {
		const reviewsStore = useReviewsStore()
		reviewsStore.costCenterQueue = { items, total: items.length, page: 1, pageSize: 25 } as never
		reviewsStore.fetchCostCenterQueue = vi.fn().mockResolvedValue(undefined)
		return reviewsStore
	}

	it('opens the shared TransactionDetailsModal instead of navigating away when "View details" is clicked', async () => {
		const reviewsStore = seedCostCenterQueue([costCenterTransaction('tx-1')])
		reviewsStore.fetchManagerTransactionDetail = vi.fn().mockResolvedValue(undefined)
		reviewsStore.managerTransactionDetails = {}

		const pushSpy = vi.spyOn(router, 'push')

		const wrapper = await mountLocalQueue()
		await flushPromises()

		// Switch to the transaction-table view where the shared "View details" actions cell is rendered.
		await (wrapper.vm as any).showTransactions()
		await flushPromises()

		// Clear navigation recorded during mount so only the click is observed.
		pushSpy.mockClear()

		// Click the row's "View details" button (the actions cell).
		const viewBtn = wrapper.find('[data-testid="view-details-btn"]')
		expect(viewBtn.exists()).toBe(true)
		await viewBtn.trigger('click')
		await flushPromises()

		// The transaction-detail modal should open (modalOpen becomes true).
		expect(wrapper.findComponent({ name: 'TransactionDetailsModal' }).exists()).toBe(true)

		// No route navigation should occur.
		expect(pushSpy).not.toHaveBeenCalled()
	})
})
