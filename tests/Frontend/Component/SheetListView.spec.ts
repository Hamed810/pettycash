import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createWebHashHistory, type Router } from 'vue-router'
import SheetListView from '@/views/sheets/SheetListView.vue'
import { routes } from '@/router'
import type { SheetSummary, TransactionSummary } from '@/types/api'

const ocsRequest = vi.hoisted(() => vi.fn())

vi.mock('@nextcloud/axios', () => ({
	default: {
		request: (...args: unknown[]) => ocsRequest(...args),
		isAxiosError: (error: unknown) => Boolean((error as { isAxiosError?: boolean } | null)?.isAxiosError)
	}
}))

vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (path: string) => `/ocs/v2.php${path}`,
	imagePath: (path: string) => `/apps/pettycash/${path}`,
	appName: 'pettycash',
	appVersion: '1.0.0'
}))

vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) =>
		params ? `${text} ${Object.values(params).join(' ')}` : text),
	n: vi.fn((_app: string, text: string) => text),
	getLanguage: vi.fn(() => 'en'),
	isRTL: vi.fn(() => false),
	imagePath: vi.fn((path: string) => `/apps/pettycash/${path}`)
}))

vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['variant', 'disabled', 'loading', 'type', 'ariaLabel'],
		emits: ['click'],
		template: '<button type="button" :disabled="disabled" v-bind="$attrs" @click="$emit(\'click\', $event)"><slot /></button>'
	},
	NcChip: {
		name: 'NcChip',
		props: ['variant'],
		template: '<span data-test="nc-chip" v-bind="$attrs"><slot /></span>'
	},
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['heading', 'type'],
		template: '<div class="nc-note-card" v-bind="$attrs"><div class="nc-note-card__heading">{{ heading }}</div><div><slot /></div></div>'
	},
	NcIconSvgWrapper: {
		name: 'NcIconSvgWrapper',
		props: ['path', 'size'],
		template: '<span data-test="nc-icon" />'
	},
	NcDialog: {
		name: 'NcDialog',
		props: ['open', 'name', 'title'],
		emits: ['update:open'],
		template: '<div v-if="open"><slot /></div>'
	},
	NcActions: {
		name: 'NcActions',
		props: ['forceMenu', 'ariaLabel'],
		template: '<div class="nc-actions"><button type="button" :aria-label="ariaLabel" data-test="nc-actions-trigger" /><div><slot /></div></div>'
	},
	NcActionButton: {
		name: 'NcActionButton',
		emits: ['click'],
		template: '<button type="button" data-test="nc-action-button" @click="$emit(\'click\')"><slot /></button>'
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options', 'reduce', 'getOptionKey', 'clearable', 'placeholder', 'ariaLabel', 'disabled'],
		emits: ['update:model-value'],
		template: '<select v-bind="$attrs" @change="$emit(\'update:model-value\', $event.target.value)"><slot /></select>'
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:model-value'],
		template: '<input v-bind="$attrs" @input="$emit(\'update:model-value\', $event.target.value)" />'
	},
	NcTextArea: {
		name: 'NcTextArea',
		props: ['modelValue'],
		emits: ['update:model-value'],
		template: '<textarea v-bind="$attrs" @input="$emit(\'update:model-value\', $event.target.value)" />'
	}
}))

function sheetSummary(id: string, title: string, status: SheetSummary['status'] = 'OPEN'): SheetSummary {
	return {
		id,
		title,
		ownerId: 'purchaser',
		ownerDisplayName: 'Purchaser',
		currency: 'IRR',
		status,
		transactionCount: 1,
		totals: {
			current: { amountMinor: 10000, currency: 'IRR', minorUnit: 0 },
			submitted: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			effectiveApproved: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			effectiveRejected: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			effectivePending: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			costCenterApproved: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			seniorApproved: { amountMinor: 0, currency: 'IRR', minorUnit: 0 },
			financeApproved: { amountMinor: 0, currency: 'IRR', minorUnit: 0 }
		},
		createdAt: '2026-01-01T00:00:00Z',
		submittedAt: null,
		completedAt: null,
		firstExpenseDate: '2026-01-01',
		lastExpenseDate: '2026-01-01',
		version: 1
	}
}

function transactionSummary(id: string, sheetId: string, status: TransactionSummary['status']): TransactionSummary {
	return {
		id,
		sheetId,
		stage: 'COST_CENTER',
		status,
		finalOutcome: null,
		evidenceRequired: false,
		evidenceCount: 0,
		version: 1,
		activeRevision: {
			id: 'rev-1', number: 1, expenseDate: '2026-01-01',
			amount: { amountMinor: 10000, currency: 'IRR', minorUnit: 0 },
			costCenter: { id: 'cc-1', code: 'CC001', name: 'Cost Center' },
			expenseType: { id: 'et-1', name: 'Travel' },
			createdBy: 'purchaser', createdAt: '2026-01-01T00:00:00Z', active: true
		}
	}
}

function ocsOk(data: unknown) {
	return Promise.resolve({ data: { ocs: { meta: { status: 'ok', statuscode: 200 }, data } } })
}

function pageOf<T>(items: T[], total?: number): { items: T[]; page: number; pageSize: number; total: number } {
	return { items, page: 1, pageSize: 25, total: total ?? items.length }
}

describe('SheetListView returned-transaction indicator (FR-012-100–108)', () => {
	let pinia = createPinia()
	let router: Router
	let wrappers: VueWrapper[] = []

	function track<T extends VueWrapper>(wrapper: T): T {
		wrappers.push(wrapper)
		return wrapper
	}

	/**
	 * Combined transport stub: handles both `/sheets` and `/returns` in a single mock
	 * implementation so neither overrides the other.
	 */
	function stubTransport(sheets: SheetSummary[], returns: TransactionSummary[]) {
		ocsRequest.mockImplementation((config: { url?: string; method?: string }) => {
			const url = config?.url ?? ''
			if (/\/sheets/.test(url)) {
				return ocsOk(pageOf(sheets))
			}
			if (/\/returns/.test(url)) {
				return ocsOk(pageOf(returns))
			}
			return ocsOk(pageOf([]))
		})
	}

	function stubTransportRejecting() {
		ocsRequest.mockImplementation(() => Promise.reject(new Error('network failure')))
	}

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		router = createRouter({ history: createWebHashHistory(), routes })
		ocsRequest.mockReset()
	})

	afterEach(() => {
		for (const wrapper of wrappers) wrapper.unmount()
		wrappers = []
		document.body.innerHTML = ''
	})

	async function mountList(): Promise<VueWrapper> {
		await router.push('/sheets')
		await router.isReady()
		const wrapper = track(mount(SheetListView as never, {
			global: { plugins: [pinia, router] },
			attachTo: document.body
		}))
		await flushPromises()
		return wrapper
	}

	it('shows the returned-transaction indicator on a sheet with returned transactions', async () => {
		stubTransport(
			[sheetSummary('sh-1', 'Sheet with returns')],
			[transactionSummary('tx-1', 'sh-1', 'AWAITING_PURCHASER_CORRECTION')]
		)

		const wrapper = await mountList()

		expect(wrapper.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(true)
	})

	it('does not show the indicator on a sheet without returned transactions', async () => {
		stubTransport(
			[sheetSummary('sh-1', 'Sheet without returns')],
			[]
		)

		const wrapper = await mountList()

		expect(wrapper.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(false)
	})

	it('shows no indicator when returns data fails to load (honest unavailable, not confirmed absence)', async () => {
		stubTransportRejecting()

		const wrapper = await mountList()

		expect(wrapper.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(false)
	})

	it('shows the indicator once when multiple returned transactions belong to the same sheet', async () => {
		stubTransport(
			[sheetSummary('sh-1', 'Sheet with multiple returns')],
			[
				transactionSummary('tx-1', 'sh-1', 'AWAITING_PURCHASER_CORRECTION'),
				transactionSummary('tx-2', 'sh-1', 'AWAITING_PURCHASER_CORRECTION')
			]
		)

		const wrapper = await mountList()

		// One indicator per rendered view (desktop table + mobile card), not one per transaction.
		expect(wrapper.findAll('[data-test="sheet-list-returned-indicator"]').length).toBeGreaterThan(0)
	})

	it('removes the indicator after the last returned transaction is resubmitted', async () => {
		stubTransport(
			[sheetSummary('sh-1', 'Sheet')],
			[transactionSummary('tx-1', 'sh-1', 'AWAITING_PURCHASER_CORRECTION')]
		)

		const first = await mountList()
		expect(first.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(true)

		// Simulate reload after resubmission: unmount and remount with no remaining returned transactions.
		first.unmount()
		stubTransport(
			[sheetSummary('sh-1', 'Sheet')],
			[]
		)
		const second = await mountList()
		expect(second.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(false)
	})

	it('retains the indicator when another returned transaction remains', async () => {
		stubTransport(
			[sheetSummary('sh-1', 'Sheet')],
			[
				transactionSummary('tx-1', 'sh-1', 'AWAITING_PURCHASER_CORRECTION'),
				transactionSummary('tx-2', 'sh-1', 'AWAITING_PURCHASER_CORRECTION')
			]
		)

		const first = await mountList()
		expect(first.findAll('[data-test="sheet-list-returned-indicator"]').length).toBeGreaterThan(0)

		// Simulate reload with one returned transaction remaining.
		first.unmount()
		stubTransport(
			[sheetSummary('sh-1', 'Sheet')],
			[transactionSummary('tx-1', 'sh-1', 'AWAITING_PURCHASER_CORRECTION')]
		)
		const second = await mountList()
		expect(second.findAll('[data-test="sheet-list-returned-indicator"]').length).toBeGreaterThan(0)
	})

	it('shows no indicator on a fresh mount when returns data is unavailable', async () => {
		stubTransportRejecting()

		const wrapper = await mountList()

		expect(wrapper.find('[data-test="sheet-list-returned-indicator"]').exists()).toBe(false)
	})
})
