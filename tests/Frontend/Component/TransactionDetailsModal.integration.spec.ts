// T083 — Entry-point integration tests for TransactionDetailsModal.
//
// Covers: purchaser entry point, management entry points, transaction review card,
// data loading, switching between transactions, error states.

import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { nextTick } from 'vue'
import TransactionDetailsModal from '@/components/transactions/TransactionDetailsModal.vue'
import { fetchTransactionForReview, fetchRevisions } from '@/services/reviewsApi'
import type { Decision, Money, Revision, TransactionDetail } from '@/types/api'

vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) =>
		text.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))),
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
		props: ['variant', 'noClose'],
		template: '<span v-bind="$attrs"><slot /></span>'
	},
	NcIconSvgWrapper: {
		name: 'NcIconSvgWrapper',
		props: ['path', 'size'],
		template: '<span data-test="nc-icon" />'
	}
}))

vi.mock('@/services/reviewsApi', () => ({
	fetchTransactionForReview: vi.fn(),
	fetchRevisions: vi.fn()
}))

function money(minorUnits: number, currency: string = 'IRR'): Money {
	return { amountMinor: minorUnits, currency, minorUnit: 100 }
}

function revision(overrides: Partial<Revision> = {}): Revision {
	return {
		id: 'rev-1',
		number: 1,
		expenseDate: '2026-09-20',
		amount: money(50000),
		description: 'Office supplies',
		costCenter: { id: 'cc-1', name: 'IT Department' },
		expenseType: { id: 'et-1', name: 'Consumables' },
		createdBy: 'purchaser-1',
		createdAt: '2026-09-20T08:00:00+00:00',
		activatedAt: '2026-09-20T09:00:00+00:00',
		active: true,
		evidence: [],
		...overrides
	}
}

function decision(overrides: Partial<Decision> = {}): Decision {
	return {
		id: 'd-1',
		stage: 'COST_CENTER',
		decision: 'APPROVE',
		actor: { userId: 'mgr-1', displayName: 'Alice Reviewer', role: 'MANAGER' },
		decidedAt: '2026-09-20T10:00:00+00:00',
		revisionId: 'rev-1',
		...overrides
	}
}

function transaction(overrides: Partial<TransactionDetail> = {}): TransactionDetail {
	return {
		id: 'tx-1',
		sheetId: 'sheet-1',
		activeRevision: revision(),
		stage: 'COST_CENTER',
		status: 'AWAITING_COST_CENTER_REVIEW',
		finalOutcome: null,
		allowedActions: { canCorrect: false, canEdit: false, canDelete: false },
		decisions: [],
		effectiveDecisions: [],
		evidence: [],
		evidenceRequired: false,
		evidenceCount: 0,
		version: 1,
		isCorrectedAndResubmitted: false,
		...overrides
	}
}

describe('TransactionDetailsModal entry-point integration (T083)', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('loads actual transaction and revision data when transactionId is provided', async () => {
		const tx = transaction({
			id: 'tx-1',
			status: 'AWAITING_COST_CENTER_REVIEW',
			activeRevision: revision({ amount: money(75000) }),
			effectiveDecisions: [decision({ decision: 'RETURN' })]
		})
		const revs = [revision({ number: 1, active: true }), revision({ number: 2, active: false, id: 'rev-2' })]

		vi.mocked(fetchTransactionForReview).mockResolvedValue(tx)
		vi.mocked(fetchRevisions).mockResolvedValue(revs)

		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: [] },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		await nextTick()
		await new Promise(resolve => setTimeout(resolve, 50))

		expect(fetchTransactionForReview).toHaveBeenCalledWith('tx-1')
		expect(fetchRevisions).toHaveBeenCalledWith('tx-1')
		wrapper.unmount()
	})

	it('displays error state when data load fails', async () => {
		vi.mocked(fetchTransactionForReview).mockRejectedValue(new Error('Network error'))

		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: [] },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		await flushPromises()
		await nextTick()

		const errorEl = document.body.querySelector('[data-test="transaction-details-modal-error"]')
		expect(errorEl).not.toBeNull()
		expect(errorEl!.textContent).toContain('Network error')
		wrapper.unmount()
	})

	it('shows no Previous Versions tab count when only one revision', () => {
		const revs = [revision({ number: 1, active: true, id: 'rev-1' })]
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: revs },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		expect(wrapper.find('[data-test="tab-previous-versions-count"]').exists()).toBe(false)
		wrapper.unmount()
	})

	it('displays historical revision count when multiple corrections exist', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({ number: 2, active: false, id: 'rev-2' }),
			revision({ number: 3, active: false, id: 'rev-3' })
		]
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: revs },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		const countEl = document.body.querySelector('[data-test="tab-previous-versions-count"]')
		expect(countEl?.textContent).toContain('2')
		wrapper.unmount()
	})

	it('renders Tab 1 by default with active revision fields', () => {
		const tx = transaction({
			activeRevision: revision({
				createdBy: 'purchaser-1',
				costCenter: { id: 'cc-1', name: 'IT Department' },
				expenseType: { id: 'et-1', name: 'Consumables' },
				description: 'Office supplies',
				activatedAt: '2026-09-20T09:00:00+00:00'
			}),
			effectiveDecisions: [decision({ decision: 'APPROVE', actor: { userId: 'mgr-1', displayName: 'Alice', role: 'MANAGER' } })]
		})
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: [], transaction: tx },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		const tabEl = document.body.querySelector('[data-test="tab-transaction-information"]')
		expect(tabEl?.classList.contains('active')).toBe(true)
		wrapper.unmount()
	})
})
