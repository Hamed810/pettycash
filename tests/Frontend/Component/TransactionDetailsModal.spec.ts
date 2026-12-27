// T071–T073 — Shared Transaction Details Modal component tests.
//
// Covers: two-tab structure, active revision information, submission timestamps,
// effective decisions from server projection, historical revision ordering,
// historical evidence (null/[]/non-empty), deactivated evidence, evidence changes,
// missing historical info, multiple correction cycles.

import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import TransactionDetailsModal from '@/components/transactions/TransactionDetailsModal.vue'
import TransactionInformationTab from '@/components/transactions/TransactionInformationTab.vue'
import TransactionRevisionHistoryTab from '@/components/transactions/TransactionRevisionHistoryTab.vue'
import type { Decision, Evidence, Money, Revision, TransactionDetail } from '@/types/api'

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
	},
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['description', 'name'],
		template: '<div><slot /></div>'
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

function evidence(overrides: Partial<Evidence> = {}): Evidence {
	return {
		id: 'ev-1',
		transactionId: 'tx-1',
		revisionId: 'rev-1',
		name: 'invoice.pdf',
		mediaType: 'application/pdf',
		sizeBytes: 1234,
		active: true,
		uploadedBy: 'purchaser-1',
		uploadedAt: '2026-09-20T08:00:00+00:00',
		...overrides
	}
}

describe('TransactionDetailsModal (T071)', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('renders exactly two primary tabs', () => {
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: [] },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		const tabs = document.body.querySelectorAll('[data-test="tab-transaction-information"], [data-test="tab-previous-versions"]')
		expect(tabs).toHaveLength(2)
		wrapper.unmount()
	})

	it('emits close event on Escape key', async () => {
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: [] },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		const dialog = document.body.querySelector('[data-test="transaction-details-modal__dialog"]')
		expect(dialog).not.toBeNull()
		dialog!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))
		await vi.waitFor(() => {
			expect(wrapper.emitted('close')).toHaveLength(1)
		})
		wrapper.unmount()
	})

	it('displays shared header fields', () => {
		const wrapper = mount(TransactionDetailsModal, {
			props: {
				transactionId: 'tx-1',
				sheetTitle: 'Office Supplies Sheet',
				revisions: [],
				transaction: transaction({ activeRevision: revision({ description: 'Office supplies purchase' }) })
			},
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		expect(document.body.querySelector('[data-test="transaction-details-modal-title"]')!.textContent).toContain('Office supplies purchase')
		expect(document.body.querySelector('[data-test="eyebrow-transaction-id"]')!.textContent).toContain('tx-1')
		wrapper.unmount()
	})

	it('shows Previous Versions tab count when historical revisions exist', () => {
		const revs = [revision({ number: 1, active: true }), revision({ number: 2, active: false, id: 'rev-2' })]
		const wrapper = mount(TransactionDetailsModal, {
			props: { transactionId: 'tx-1', revisions: revs },
			global: { stubs: { TransactionInformationTab: true, TransactionRevisionHistoryTab: true } }
		})
		expect(document.body.querySelector('[data-test="tab-previous-versions-count"]')!.textContent).toContain('1')
		wrapper.unmount()
	})
})

describe('TransactionInformationTab (T072)', () => {
	it('displays active revision fields', () => {
		const tx = transaction({
			activeRevision: revision({
				createdBy: 'purchaser-1',
				description: 'Office supplies purchase',
				costCenter: { id: 'cc-1', name: 'IT Department' },
				expenseType: { id: 'et-1', name: 'Consumables' }
			})
		})
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx } })
		expect(wrapper.find('[data-test="tab-field-purchaser-value"]').text()).toContain('purchaser-1')
		expect(wrapper.find('[data-test="tab-field-cost-center-value"]').text()).toContain('IT Department')
		expect(wrapper.find('[data-test="tab-field-expense-type-value"]').text()).toContain('Consumables')
		expect(wrapper.find('[data-test="tab-field-description-value"]').text()).toContain('Office supplies purchase')
		wrapper.unmount()
	})

	it('displays original submission timestamp', () => {
		const tx = transaction({
			activeRevision: revision({ createdAt: '2026-09-20T08:00:00+00:00', activatedAt: '2026-09-20T09:00:00+00:00' })
		})
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx, revisions: [tx.activeRevision] } })
		expect(wrapper.find('[data-test="tab-field-original-submission-value"]').text()).toContain('2026/09/20')
		wrapper.unmount()
	})

	it('displays active revision submission timestamp from activatedAt', () => {
		const tx = transaction({
			activeRevision: revision({ activatedAt: '2026-09-20T09:00:00+00:00' })
		})
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx } })
		expect(wrapper.find('[data-test="tab-field-active-revision-submission-value"]').text()).toContain('2026/09/20')
		wrapper.unmount()
	})

	it('renders effective decisions from server projection with actor info', () => {
		const tx = transaction({
			effectiveDecisions: [
				decision({ stage: 'COST_CENTER', decision: 'APPROVE', actor: { userId: 'mgr-1', displayName: 'Alice Reviewer', role: 'MANAGER' } })
			]
		})
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx } })
		expect(wrapper.find('[data-test="tab-information-effective-decision-list"]').exists()).toBe(true)
		expect(wrapper.find('[data-test="tab-information-decision-actor"]').text()).toContain('Alice Reviewer')
		expect(wrapper.find('[data-test="tab-information-decision-actor-id"]').text()).toContain('mgr-1')
		wrapper.unmount()
	})

	it('distinguishes unavailable effective decisions from empty', () => {
		const txUnavailable = transaction({ effectiveDecisions: undefined as any })
		const wrapper1 = mount(TransactionInformationTab, { props: { transaction: txUnavailable } })
		expect(wrapper1.find('[data-test="tab-information-effective-decisions-unavailable"]').exists()).toBe(true)
		wrapper1.unmount()

		const txEmpty = transaction({ effectiveDecisions: [] })
		const wrapper2 = mount(TransactionInformationTab, { props: { transaction: txEmpty } })
		expect(wrapper2.find('[data-test="tab-information-effective-decisions-empty"]').exists()).toBe(true)
		wrapper2.unmount()
	})

	it('does not duplicate active evidence list', () => {
		const tx = transaction({ evidence: [evidence()] })
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx } })
		expect(wrapper.find('[data-test="tab-information-evidence-hint-text"]').exists()).toBe(true)
		// Should NOT render an EvidenceList component
		expect(wrapper.findComponent({ name: 'EvidenceList' }).exists()).toBe(false)
		wrapper.unmount()
	})

	it('shows unavailable state when activatedAt is undefined', () => {
		const tx = transaction({
			activeRevision: revision({ activatedAt: undefined as any })
		})
		const wrapper = mount(TransactionInformationTab, { props: { transaction: tx } })
		expect(wrapper.find('[data-test="tab-field-active-revision-submission-value"]').text()).toContain('submittedUnavailable')
		wrapper.unmount()
	})
})

describe('TransactionRevisionHistoryTab (T073)', () => {
	it('orders historical revisions reverse chronological, excludes active', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({ number: 2, active: false, id: 'rev-2', createdAt: '2026-09-21T08:00:00+00:00' }),
			revision({ number: 3, active: false, id: 'rev-3', createdAt: '2026-09-22T08:00:00+00:00' })
		]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		const cards = wrapper.findAll('[data-test="tab-revision-card"]')
		expect(cards).toHaveLength(2)
		expect(cards[0]!.find('[data-test="tab-revision-number"]').text()).toContain('3')
		expect(cards[1]!.find('[data-test="tab-revision-number"]').text()).toContain('2')
		wrapper.unmount()
	})

	it('displays historical revision fields', () => {
		const revs = [revision({ number: 1, active: true }), revision({ number: 2, active: false, id: 'rev-2', amount: money(75000) })]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		expect(wrapper.find('[data-test="tab-field-amount-value"]').text()).toContain('75000')
		expect(wrapper.find('[data-test="tab-field-purchaser-value"]').text()).toContain('purchaser-1')
		expect(wrapper.find('[data-test="tab-field-cost-center-value"]').text()).toContain('IT Department')
		expect(wrapper.find('[data-test="tab-field-expense-type-value"]').text()).toContain('Consumables')
		wrapper.unmount()
	})

	it('displays historical decisions associated with revisionId', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({ number: 2, active: false, id: 'rev-2' })
		]
		const tx = transaction({
			decisions: [
				decision({ id: 'd-1', revisionId: 'rev-2', stage: 'COST_CENTER', decision: 'REJECT', actor: { userId: 'mgr-2', displayName: 'Bob Reviewer', role: 'MANAGER' } })
			]
		})
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: tx, revisions: revs } })
		expect(wrapper.find('[data-test="tab-revision-decisions"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="decision-item-d-1"]').exists()).toBe(true)
		wrapper.unmount()
	})

	it('renders historical evidence membership from server', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({ number: 2, active: false, id: 'rev-2', evidence: [evidence({ name: 'invoice.pdf', active: true })] })
		]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		expect(wrapper.find('[data-test="tab-revision-evidence-name"]').text()).toContain('invoice.pdf')
		expect(wrapper.find('[data-test="tab-revision-evidence-status"]').text()).toContain('common.active')
		wrapper.unmount()
	})

	it('renders deactivated historical evidence', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({
				number: 2,
				active: false,
				id: 'rev-2',
				evidence: [evidence({ name: 'old-invoice.pdf', active: false, deactivatedAt: '2026-09-21T10:00:00+00:00', uploadedBy: 'mgr-1', deactivatedBy: 'mgr-1' })]
			})
		]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		expect(wrapper.find('[data-test="tab-revision-evidence-name"]').text()).toContain('old-invoice.pdf')
		expect(wrapper.find('[data-test="tab-revision-evidence-status"]').text()).toContain('reviews.deactivated')
		expect(wrapper.find('[data-test="tab-revision-evidence-deactivated"]').text()).toContain('transactions.deactivatedBy')
		wrapper.unmount()
	})

	it('distinguishes unavailable evidence from empty evidence', () => {
		const revUnavailable = revision({ number: 1, active: true, id: 'rev-1' })
		const revNull = revision({ number: 2, active: false, id: 'rev-2', evidence: null as any })
		const revEmpty = revision({ number: 3, active: false, id: 'rev-3', evidence: [] })

		const wrapper = mount(TransactionRevisionHistoryTab, {
			props: { transaction: transaction(), revisions: [revUnavailable, revNull, revEmpty] }
		})
		// null evidence shows unavailable, [] shows empty
		expect(wrapper.findAll('[data-test="tab-revision-evidence-unavailable"]')).toHaveLength(1)
		expect(wrapper.findAll('[data-test="tab-revision-evidence-empty"]')).toHaveLength(1)
		wrapper.unmount()
	})

	it('shows evidence changes between revisions', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({
				number: 2,
				active: false,
				id: 'rev-2',
				evidence: [evidence({ id: 'ev-a', name: 'a.pdf' }), evidence({ id: 'ev-b', name: 'b.pdf', active: false })]
			}),
			revision({
				number: 3,
				active: false,
				id: 'rev-3',
				evidence: [evidence({ id: 'ev-a', name: 'a.pdf' }), evidence({ id: 'ev-c', name: 'c.pdf' })]
			})
		]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		// Revision 2 vs revision 3: ev-c added, ev-b deactivated
		expect(wrapper.findAll('[data-test="tab-change-evidence-added"]')).toHaveLength(1)
		expect(wrapper.findAll('[data-test="tab-change-evidence-deactivated"]')).toHaveLength(1)
		wrapper.unmount()
	})

	it('supports multiple correction cycles', () => {
		const revs = [
			revision({ number: 1, active: true, id: 'rev-1' }),
			revision({ number: 2, active: false, id: 'rev-2' }),
			revision({ number: 3, active: false, id: 'rev-3' }),
			revision({ number: 4, active: false, id: 'rev-4' }),
			revision({ number: 5, active: false, id: 'rev-5' })
		]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		const cards = wrapper.findAll('[data-test="tab-revision-card"]')
		expect(cards).toHaveLength(4)
		// Ordered newest first: 5, 4, 3, 2
		expect(cards[0]!.find('[data-test="tab-revision-number"]').text()).toContain('5')
		expect(cards[3]!.find('[data-test="tab-revision-number"]').text()).toContain('2')
		wrapper.unmount()
	})

	it('shows no previous versions when only active revision exists', () => {
		const revs = [revision({ number: 1, active: true, id: 'rev-1' })]
		const wrapper = mount(TransactionRevisionHistoryTab, { props: { transaction: transaction(), revisions: revs } })
		expect(wrapper.find('[data-test="tab-revisions-empty"]').exists()).toBe(true)
		wrapper.unmount()
	})
})
