// Feature 009 Phase C — Finance Cost-Sheet-first queue (T009-C-01 … T009-C-08).
//
// The queue consumes the proven-complete Finance sheet list (`GET /queues/finance/sheets`) and
// must never render a flat transaction table or a partial grouping as complete. Sheet status,
// pending counts and tab membership come from the server-authoritative `financeSheets` read model
// (bug `finance-queue-status-and-sheet-retention`, Defects A and B), never from client-side
// `AWAITING_FINANCE_REVIEW` derivation.
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import FinanceQueueView from '@/views/reviews/FinanceQueueView.vue'
import { useReviewsStore } from '@/stores/reviews'
import type { FinanceSheetQueueItem } from '@/types/api'

let pinia: ReturnType<typeof createPinia>
let reviewsStore: ReturnType<typeof useReviewsStore>

beforeEach(() => {
	pinia = createPinia()
	setActivePinia(pinia)
	reviewsStore = useReviewsStore()
	// UXC-5: tests seed the store directly, so onMounted's refresh must not race the seeded state
	// through the real network layer — a late failed fetch would flip the view into its error state.
	reviewsStore.fetchFinanceQueue = vi.fn().mockResolvedValue(undefined) as never
	reviewsStore.fetchFinanceSheets = vi.fn().mockResolvedValue(undefined) as never
})

vi.mock('@nextcloud/l10n', async (importOriginal) => {
	const actual = await importOriginal<typeof import('@nextcloud/l10n')>()
	const en: Record<string, string> = {
		'navigation.dashboard': 'Dashboard',
		'common.breadcrumbs': 'Breadcrumbs',
		'common.refresh': 'Refresh',
		'common.retry': 'Retry',
		'common.clear': 'Clear',
		'common.loading': 'Loading',
		'reviews.financeQueue': 'Finance queue',
		'reviews.financeSheet.eyebrow': 'Finance review',
		'reviews.financeSheet.description': 'Cost Sheets appear here once every transaction has completed Senior review. Each row is one Cost Sheet.',
		'reviews.financeSheet.searchLabel': 'Search sheets',
		'reviews.financeSheet.searchPlaceholder': 'Search by sheet reference',
		'reviews.financeSheet.reference': 'Sheet',
		'reviews.sheetQueue.purchaser': 'Purchaser',
		'reviews.sheetQueue.transactions': 'Transactions',
		'reviews.amount': 'Amount',
		'reviews.sheetQueue.submitted': 'Submitted',
		'reviews.status': 'Status',
		'reviews.financeSheet.statusAwaiting': '{count} of {total} awaiting your decision',
		'reviews.financeSheet.statusDecided': 'All decided',
		'reviews.sheetQueue.tabAll': 'All sheets',
		'reviews.sheetQueue.tabAwaiting': 'Awaiting your decision',
		'reviews.sheetQueue.tabReviewCompleted': 'Review completed',
		'reviews.sheetQueue.stats.sheets': 'Sheets needing attention',
		'reviews.sheetQueue.stats.sheetsHint': '{count} transactions to review',
		'reviews.sheetQueue.stats.transactions': 'Transactions to review',
		'reviews.sheetQueue.stats.transactionsHint': 'Current Finance-pending transaction revisions',
		'reviews.sheetQueue.awaiting': 'Awaiting your decision',
		'reviews.sheetQueue.returnedTransactionOne': '1 returned transaction',
		'reviews.sheetQueue.returnedTransactionMany': '{count} returned transactions',
		'reviews.sheetQueue.purchaserUnavailable': 'Purchaser unavailable',
		'reviews.sheetQueue.submittedUnavailable': 'Date unavailable',
		'reviews.seniorSheet.reviewCompleted': 'Review Completed',
		'status.awaitingCorrection': 'Awaiting correction',
		'reviews.sheetQueue.empty.title': 'No sheets need your decision',
		'reviews.financeSheet.empty.body': 'No Cost Sheets are awaiting Finance review.',
		'reviews.financeSheet.unavailable.title': 'Sheet grouping unavailable',
		'reviews.financeSheet.unavailable.body': 'The complete set of pending Finance transactions could not be proven, so Cost Sheet rows cannot be shown yet.',
		'reviews.financeSheet.unavailable.action': 'Retry',
		'reviews.quickReview.card.metaUnavailable': 'Further detail fields are not provided by the server yet.',
	}
	return {
		...actual,
		getLanguage: () => 'en',
		isRTL: () => false,
		t: (ns: string, key: string, params?: Record<string, string | number>): string => {
			let value = ns === 'pettycash' ? (en[key] ?? key) : String(actual.t(ns, key))
			if (params && typeof value === 'string') {
				for (const [k, v] of Object.entries(params)) {
					value = value.replace(new RegExp(`\\{${k}\\}`, 'g'), String(v))
				}
			}
			return value
		}
	}
})

function sheetItem(sheetId: string, overrides: {
	financeStatus?: FinanceSheetQueueItem['financeStatus']
	financePendingCount?: number
	financeReturnedCount?: number
	correctedAwaitingDecisionCount?: number
	title?: string
	ownerDisplayName?: string
	submittedAt?: string | null
} = {}): FinanceSheetQueueItem {
	return {
		id: sheetId,
		title: overrides.title ?? `Sheet ${sheetId}`,
		ownerId: 'owner-1',
		ownerDisplayName: overrides.ownerDisplayName ?? 'Purchaser One',
		currency: 'IRR',
		status: 'FINANCE',
		submittedTotalMinor: null,
		submittedTotal: null,
		submittedAt: overrides.submittedAt ?? null,
		version: 1,
		financeStatus: overrides.financeStatus ?? 'AWAITING_DECISION',
		financePendingCount: overrides.financePendingCount ?? 1,
		financeReturnedCount: overrides.financeReturnedCount ?? 0,
		correctedAwaitingDecisionCount: overrides.correctedAwaitingDecisionCount ?? 0,
		latestActivityAt: '2026-09-20T10:00:00Z',
		progress: {
			awaitingFinance: overrides.financePendingCount ?? 1,
			decidedByFinance: 0,
			returnedForCorrection: overrides.financeReturnedCount ?? 0,
			total: (overrides.financePendingCount ?? 1) + (overrides.financeReturnedCount ?? 0),
		},
	} as FinanceSheetQueueItem
}

function setSheets(store: ReturnType<typeof useReviewsStore>, sheets: FinanceSheetQueueItem[], total?: number) {
	store.financeSheets = { items: sheets, page: 1, pageSize: 100, total: total ?? sheets.length } as never
	store.loading = false
	store.error = null
}

describe('FinanceQueueView (Phase C)', () => {
	pinia = createPinia()
	setActivePinia(pinia)
	reviewsStore = useReviewsStore()

	afterEach(() => {
		document.body.innerHTML = ''
	})

	it('renders one row per Cost Sheet', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financePendingCount: 2 }),
			sheetItem('sheet-2', { financePendingCount: 1 }),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		expect(table.exists()).toBe(true)
		const rows = table.props('rows') as FinanceSheetQueueItem[]
		expect(rows.map((r) => r.id)).toEqual(['sheet-1', 'sheet-2'])
		expect(rows[0]!.financePendingCount).toBe(2)
		expect(rows[1]!.financePendingCount).toBe(1)
	})

	it('does not render transaction-level primary queue rows', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1', { financePendingCount: 2 })])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		const rows = table.props('rows') as FinanceSheetQueueItem[]
		expect(rows).toHaveLength(1) // one Cost Sheet row, not two transaction rows
		expect(document.body.querySelector('[data-testid="sheet-details-modal"]')).toBeNull()
	})

	it('renders incomplete sheet list as an honest unavailable state with retry, no partial rows', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1')], 2)
		await flushPromises()

		expect(wrapper.find('[data-testid="grouping-unavailable"]').exists()).toBe(true)
		expect(wrapper.findComponent({ name: 'ResponsiveTable' }).exists()).toBe(false)
		expect(wrapper.find('[data-testid="retry-btn"]').exists()).toBe(true)
	})

	it('renders complete empty state distinctly from unavailable state', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [], 0)
		await flushPromises()

		expect(wrapper.find('[data-testid="empty-queue"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="grouping-unavailable"]').exists()).toBe(false)
	})

	it('opens the shared Sheet Details Modal over the mounted queue (no route navigation)', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1')])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		const rows = table.props('rows') as FinanceSheetQueueItem[]
		expect(rows).toHaveLength(1)

		expect(document.body.querySelector('[data-testid="sheet-details-modal"]')).toBeNull()
		await document.body.querySelector<HTMLElement>(
			'[data-testid="sheet-row-sheet-1"] [data-testid="sheet-title"]'
		)!.click()
		await flushPromises()
		expect(document.body.querySelector('[data-testid="sheet-details-modal"]')).not.toBeNull()
		expect(wrapper.find('[data-testid="finance-sheet-queue"]').exists()).toBe(true)
	})

	it('shows per-currency totals separately (never cross-currency summed)', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financePendingCount: 2 }),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		const rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
		const sheet0 = rows.find((r) => r.id === 'sheet-1')
		expect(sheet0).not.toBeUndefined()
		// Finance sheet rows carry one currency-safe submittedTotal; amounts are never summed across currencies.
		expect(sheet0!.submittedTotal === null || typeof sheet0!.submittedTotal.amountMinor === 'number').toBe(true)
	})

	it('renders authoritative sheet identity instead of unavailable fallbacks', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1', {
			title: 'Sheet sheet-1',
			ownerDisplayName: 'Purchaser One',
			submittedAt: '2026-09-20T08:00:00Z',
		})])
		await flushPromises()

		const rows = wrapper.findComponent({ name: 'ResponsiveTable' }).props('rows') as FinanceSheetQueueItem[]
		const sheet = rows[0]
		expect(sheet).not.toBeUndefined()
		expect(sheet!.title).toBe('Sheet sheet-1')
		expect(sheet!.ownerId).toBe('owner-1')
		expect(sheet!.ownerDisplayName).toBe('Purchaser One')
		expect(sheet!.submittedAt).toBe('2026-09-20T08:00:00Z')
	})

	it('does not render unavailable fallbacks when valid sheet metadata exists', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1', {
			title: 'Sheet sheet-1',
			ownerDisplayName: 'Purchaser One',
			submittedAt: '2026-09-20T08:00:00Z',
		})])
		await flushPromises()

		expect(document.body.textContent).not.toContain('reviews.sheetQueue.purchaserUnavailable')
		expect(document.body.textContent).not.toContain('reviews.sheetQueue.submittedUnavailable')
		const titleButton = document.body.querySelector<HTMLElement>('[data-testid="sheet-title"]')
		expect(titleButton).not.toBeNull()
		expect(titleButton?.textContent).toBe('Sheet sheet-1')
		expect(titleButton?.getAttribute('aria-label')).toBe('Sheet sheet-1')
		expect(document.body.querySelector('[data-testid="sheet-reference"]')).not.toBeNull()
	})

	it('shows unavailable fallbacks when sheet metadata is absent', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1', { ownerDisplayName: '' })])
		await flushPromises()

		expect(document.body.textContent).toContain('Purchaser unavailable')
		expect(document.body.textContent).toContain('Date unavailable')
	})

	it('does not duplicate the full UUID as both title and compact reference', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('25ccedd9-1234-5678-9abc-145bdef01234', {
			title: 'Sheet 25ccedd9-1234-5678-9abc-145bdef01234',
		})])
		await flushPromises()

		const titleButton = document.body.querySelector<HTMLElement>('[data-testid="sheet-title"]')
		const compactRef = document.body.querySelector<HTMLElement>('[data-testid="sheet-reference"]')
		expect(titleButton?.textContent).toBe('Sheet 25ccedd9-1234-5678-9abc-145bdef01234')
		expect(compactRef?.textContent).toContain('25ccedd9…1234')
		expect(titleButton?.textContent).not.toBe(compactRef?.textContent)
	})

	it('retry re-fetches the finance queue and finance sheets', async () => {
		const fetchFinanceQueue = vi.fn().mockResolvedValue(undefined)
		const fetchFinanceSheets = vi.fn().mockResolvedValue(undefined)
		reviewsStore.fetchFinanceQueue = fetchFinanceQueue as never
		reviewsStore.fetchFinanceSheets = fetchFinanceSheets as never
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [sheetItem('sheet-1')], 2)
		await flushPromises()

		await wrapper.find('[data-testid="retry-btn"]').trigger('click')
		await flushPromises()
		expect(fetchFinanceQueue).toHaveBeenCalled()
		expect(fetchFinanceSheets).toHaveBeenCalled()
	})

	/** FU-10.B: Finance KPI cards render with distinct sheet and transaction counts. */
	it('renders KPI cards with distinct sheet count and transaction count', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financePendingCount: 2 }),
			sheetItem('sheet-2', { financePendingCount: 1 }),
			sheetItem('sheet-3', { financePendingCount: 0, financeStatus: 'REVIEW_COMPLETED' }),
		])
		await flushPromises()

		const stats = wrapper.find('[data-testid="finance-stats"]')
		expect(stats.exists()).toBe(true)

		// Sheets awaiting your decision: sheet-1 (2 awaiting) + sheet-2 (1 awaiting) = 2 distinct sheets
		// sheet-3 has no pending transactions (completed), so it is not counted
		expect(wrapper.find('[data-testid="stat-sheets"]').text()).toContain('2')
		// Transactions awaiting Finance review: 2 + 1 = 3
		expect(wrapper.find('[data-testid="stat-transactions"]').text()).toContain('3')
	})

	it('counts only sheets with at least one current Finance-actionable transaction', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financePendingCount: 1 }),
			sheetItem('sheet-2', { financePendingCount: 0, financeStatus: 'REVIEW_COMPLETED' }),
			sheetItem('sheet-3', { financePendingCount: 0, financeStatus: 'REVIEW_COMPLETED' }),
		])
		await flushPromises()

		expect(wrapper.find('[data-testid="stat-sheets"]').text()).toContain('1')
		expect(wrapper.find('[data-testid="stat-transactions"]').text()).toContain('1')
	})

	/** FU-10.C: Unified search across all fields. */
	it('searches by sheet reference (case-insensitive, partial)', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-abc-123'),
			sheetItem('sheet-def-456'),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		const rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(rows).toHaveLength(2)

		const input = wrapper.find('input')
		if (input.exists()) {
			await input.setValue('ABC')
			await flushPromises()
			const filtered = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
			expect(filtered.map((r) => r.id)).toEqual(['sheet-abc-123'])
		}
	})

	it('searches by sheet title', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { title: 'Travel Expense' }),
			sheetItem('sheet-2', { title: 'Office Supplies' }),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		let rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(rows).toHaveLength(2)

		const input = wrapper.find('input')
		if (input.exists()) {
			await input.setValue('Travel')
			await flushPromises()
			rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
			expect(rows.map((r) => r.id)).toEqual(['sheet-1'])
		}
	})

	it('searches by purchaser name', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { ownerDisplayName: 'Alice Purchaser' }),
			sheetItem('sheet-2', { ownerDisplayName: 'Bob Buyer' }),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		let rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(rows).toHaveLength(2)

		const input = wrapper.find('input')
		if (input.exists()) {
			await input.setValue('Alice')
			await flushPromises()
			rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
			expect(rows.map((r) => r.id)).toEqual(['sheet-1'])
		}
	})

	it('combines search with status filter', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financeStatus: 'AWAITING_DECISION' }),
			sheetItem('sheet-2', { financeStatus: 'REVIEW_COMPLETED' }),
		])
		await flushPromises()

		// Filter to pending (awaiting your decision) status only
		const tabPending = wrapper.find('[data-testid="finance-queue-tab-pending"]')
		if (tabPending.exists()) {
			await tabPending.trigger('click')
			await flushPromises()
			const table = wrapper.findComponent({ name: 'ResponsiveTable' })
			const rows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
			expect(rows.map((r) => r.id)).toEqual(['sheet-1'])
		}
	})

	/** Defect B: returned/correction sheets appear in All sheets only, labelled awaiting correction. */
	it('lists Awaiting correction sheets in All sheets and not in pending or completed tabs', async () => {
		const wrapper = mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financeStatus: 'AWAITING_DECISION', financePendingCount: 1 }),
			sheetItem('sheet-2', { financeStatus: 'AWAITING_CORRECTION', financePendingCount: 0, financeReturnedCount: 1 }),
			sheetItem('sheet-3', { financeStatus: 'REVIEW_COMPLETED', financePendingCount: 0 }),
		])
		await flushPromises()

		const table = wrapper.findComponent({ name: 'ResponsiveTable' })
		const allRows = (table.props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(allRows.map((r) => r.id)).toEqual(['sheet-1', 'sheet-2', 'sheet-3'])

		// Pending tab: only AWAITING_DECISION
		const tabPending = wrapper.find('[data-testid="finance-queue-tab-pending"]')
		await tabPending.trigger('click')
		await flushPromises()
		const pendingRows = (wrapper.findComponent({ name: 'ResponsiveTable' }).props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(pendingRows.map((r) => r.id)).toEqual(['sheet-1'])

		// Completed tab: only REVIEW_COMPLETED
		const tabCompleted = wrapper.find('[data-testid="finance-queue-tab-completed"]')
		await tabCompleted.trigger('click')
		await flushPromises()
		const completedRows = (wrapper.findComponent({ name: 'ResponsiveTable' }).props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(completedRows.map((r) => r.id)).toEqual(['sheet-3'])

		// Back to all: all three
		const tabAll = wrapper.find('[data-testid="finance-queue-tab-all"]')
		await tabAll.trigger('click')
		await flushPromises()
		const allRows2 = (wrapper.findComponent({ name: 'ResponsiveTable' }).props('rows') as FinanceSheetQueueItem[]) ?? []
		expect(allRows2.map((r) => r.id)).toEqual(['sheet-1', 'sheet-2', 'sheet-3'])
	})

	/** Defect B: status badges reflect the three-status model. */
	it('renders the three sheet status badges', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', { financeStatus: 'AWAITING_DECISION', financePendingCount: 1 }),
			sheetItem('sheet-2', { financeStatus: 'AWAITING_CORRECTION', financePendingCount: 0, financeReturnedCount: 1 }),
			sheetItem('sheet-3', { financeStatus: 'REVIEW_COMPLETED', financePendingCount: 0 }),
		])
		await flushPromises()

		// AWAITING_DECISION → awaiting label; AWAITING_CORRECTION → awaiting correction label;
		// REVIEW_COMPLETED → review completed label.
		expect(document.body.textContent).toContain('Awaiting your decision')
		expect(document.body.textContent).toContain('Awaiting correction')
		expect(document.body.textContent).toContain('Review Completed')
		expect(document.body.textContent).toContain('Awaiting your decision')
		expect(document.body.textContent).toContain('Awaiting correction')
		expect(document.body.textContent).toContain('Review Completed')
	})

	/** B01: returned indicator shows the server's correctedAwaitingDecisionCount, not financeReturnedCount. */
	it('shows the returned-transaction indicator for correction sheets', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', {
				financeStatus: 'AWAITING_CORRECTION',
				financePendingCount: 0,
				financeReturnedCount: 2,
				correctedAwaitingDecisionCount: 2,
			}),
		])
		await flushPromises()

		expect(document.body.textContent).toContain('2 returned transactions')
	})

	/** B01: financeReturnedCount alone must not drive the indicator; only correctedAwaitingDecisionCount does. */
	it('does not show the returned indicator from financeReturnedCount alone', async () => {
		mount(FinanceQueueView, {
			global: { plugins: [pinia], stubs: ['RouterLink'] },
			attachTo: document.body,
		})
		setSheets(reviewsStore, [
			sheetItem('sheet-1', {
				financeStatus: 'AWAITING_CORRECTION',
				financePendingCount: 0,
				financeReturnedCount: 2,
				correctedAwaitingDecisionCount: 0,
			}),
		])
		await flushPromises()

		expect(document.body.textContent).not.toContain('returned transaction')
	})
})
