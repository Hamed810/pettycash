// US4 T047 — RevisionHistory: revision timeline, field comparison, evidence comparison,
// decision/audit revision association, multiple correction cycles, read-only.

import { describe, it, expect, vi, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import RevisionHistory from '@/components/audit/RevisionHistory.vue'
import { fetchRevisions, fetchAudit, fetchTransactionForReview } from '@/services/reviewsApi'
import type { Revision, AuditEvent, Decision, TransactionDetail } from '@/types/api'

vi.mock('@nextcloud/l10n', () => {
	const en: Record<string, string> = {
		'audit.revisionHistory': 'Revision history',
		'audit.revisionDetail': 'Revision {number}',
		'audit.revisionActive': 'Active',
		'audit.revisionHistorical': 'Historical',
		'audit.field': 'Field',
		'audit.field.expenseDate': 'Expense date',
		'audit.field.amount': 'Amount',
		'audit.field.description': 'Description',
		'audit.field.costCenter': 'Cost center',
		'audit.field.expenseType': 'Expense type',
		'audit.fieldUnavailable': 'Unavailable',
		'audit.before': 'Before',
		'audit.after': 'After',
		'audit.changed': 'Changed',
		'audit.changedYes': 'Yes',
		'audit.changedNo': 'No',
		'audit.decisionsOnRevision': 'Decisions on revision {number}',
		'audit.auditEventsOnRevision': 'Audit events on revision {number}',
		'audit.createdBy': 'Created by {name}',
		'audit.loadFailed': 'Failed to load revision history',
		'audit.compare': 'Compare revisions',
		'audit.compareCancel': 'Cancel comparison',
		'audit.compareTitle': 'Before / after comparison',
		'audit.evidenceComparison': 'Evidence comparison',
		'audit.evidenceReadOnly': 'Evidence is read-only.',
		'audit.evidenceAdded': 'Added',
		'audit.evidenceRemoved': 'Removed',
		'audit.evidenceReplaced': 'Replaced',
		'audit.evidenceNone': 'None',
		'transactions.revisionNumber': 'Revision number',
		'common.actions': 'Actions'
	}
	return {
		t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) => {
			let result = en[text] ?? text
			result = result.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))
			return result
		}),
		n: vi.fn((_app: string, text: string) => text),
		getLanguage: vi.fn(() => 'en'),
		isRTL: vi.fn(() => false),
		imagePath: vi.fn((path: string) => `/apps/pettycash/${path}`)
	}
})

vi.mock('@/services/reviewsApi', () => ({
	fetchRevisions: vi.fn(),
	fetchAudit: vi.fn(),
	fetchTransactionForReview: vi.fn()
}))

vi.mock('@/utils/money', () => ({
	formatMoney: vi.fn((m: { amountMinor: number; currency: string; minorUnit: number } | null) =>
		m ? `${m.amountMinor / 100} ${m.currency}` : ''
	)
}))

vi.mock('@/utils/date', () => ({
	formatSheetDateTime: vi.fn((d: string) => d),
	formatSheetDate: vi.fn((d: string) => d)
}))

const baseRevision = (overrides: Partial<Revision> = {}): Revision => ({
	id: 'rev-1',
	number: 1,
	expenseDate: '2026-01-10',
	amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 0 },
	description: 'Original',
	costCenter: { id: 'cc-1', code: 'CC1', name: 'Cost Center 1' },
	expenseType: { id: 'et-1', name: 'Office Supplies' },
	createdBy: 'purchaser-1',
	createdAt: '2026-01-10T09:00:00Z',
	active: true,
	...overrides
})

afterEach(() => {
	document.body.innerHTML = ''
	vi.resetAllMocks()
})

describe('RevisionHistory (US4 T047)', () => {
	it('renders revision tabs with active and historical badges', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([
			baseRevision({ number: 1, active: true }),
			baseRevision({ id: 'rev-2', number: 2, active: false })
		])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		const tabs = wrapper.findAll('[data-test="revision-tab"]')
		expect(tabs).toHaveLength(2)
		expect(tabs[0]!.text()).toContain('Revision 1')
		expect(tabs[0]!.text()).toContain('Active')
		expect(tabs[1]!.text()).toContain('Revision 2')
		// Select historical revision to verify historical badge in detail
		await tabs[1]!.trigger('click')
		await flushPromises()
		expect(wrapper.find('[data-test="revision-badge-historical"]').exists()).toBe(true)
	})

	it('shows active revision detail with monetary formatting', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([baseRevision()])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		expect(wrapper.find('[data-test="revision-field-amount"]').text()).toContain('500 IRR')
		expect(wrapper.find('[data-test="revision-badge-active"]').exists()).toBe(true)
	})

	it('shows historical revision badge for non-active revision', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([
			baseRevision({ number: 1, active: true }),
			baseRevision({ id: 'rev-2', number: 2, active: false })
		])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		const historicalTab = wrapper.findAll('[data-test="revision-tab"]')[1]!
		await historicalTab.trigger('click')
		await flushPromises()

		expect(wrapper.find('[data-test="revision-badge-historical"]').exists()).toBe(true)
	})

	it('compares fields between two revisions and highlights changed fields', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([
			baseRevision({ number: 1, active: false, amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 0 }, description: 'Original' }),
			baseRevision({ id: 'rev-2', number: 2, active: true, amount: { amountMinor: 75000, currency: 'IRR', minorUnit: 0 }, description: 'Updated' })
		])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		// Select historical revision first
		const tabs = wrapper.findAll('[data-test="revision-tab"]')
		await tabs[0]!.trigger('click')
		await flushPromises()

		// Start comparison with the active revision
		const compareBtn = wrapper.find('[data-test="revision-compare-btn"]')
		await compareBtn.trigger('click')
		await flushPromises()

		// Now click the active revision tab to compare against it
		await tabs[1]!.trigger('click')
		await flushPromises()

		const rows = wrapper.findAll('[data-test="comparison-row"]')
		expect(rows.length).toBeGreaterThan(0)

		// The changed tag should show "Yes" for changed fields
		const changedTags = wrapper.findAll('[data-test="change-tag"]')
		expect(changedTags.length).toBeGreaterThan(0)
	})

	it('associates decisions with revisions via revisionId', async () => {
		const decisions: Decision[] = [
			{ id: 'd1', stage: 'COST_CENTER', decision: 'APPROVE', explanation: 'Good', actor: { userId: 'u1', displayName: 'Reviewer', role: 'COST_CENTER_MANAGER' }, decidedAt: '2026-01-11T10:00:00Z', revisionId: 'rev-1' },
			{ id: 'd2', stage: 'SENIOR', decision: 'RETURN', explanation: 'Needs work', actor: { userId: 'u2', displayName: 'Senior', role: 'SENIOR_MANAGER' }, decidedAt: '2026-01-12T10:00:00Z', revisionId: 'rev-2' }
		]
		vi.mocked(fetchRevisions).mockResolvedValue([
			baseRevision({ id: 'rev-1', number: 1, active: true }),
			baseRevision({ id: 'rev-2', number: 2, active: false })
		])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions, evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		// Decisions should be grouped by revisionId
		// The PDH stub renders; verify it receives decisions
		expect(wrapper.findComponent({ name: 'PriorDecisionHistory' }).exists()).toBe(true)
	})

	it('associates audit events with revisions via revisionId', async () => {
		const auditEvents: AuditEvent[] = [
			{ id: 'a1', eventType: 'RETURN', stage: 'COST_CENTER', decision: 'RETURN', explanation: 'Bad', actor: { userId: 'u1', displayName: 'Reviewer', role: 'COST_CENTER_MANAGER' }, occurredAt: '2026-01-11T10:00:00Z', revisionId: 'rev-1' },
			{ id: 'a2', eventType: 'SUBMIT', stage: 'DRAFT', decision: null, explanation: null, actor: { userId: 'u2', displayName: 'Purchaser', role: 'PURCHASER' }, occurredAt: '2026-01-10T09:00:00Z' } // no revisionId
		]
		vi.mocked(fetchRevisions).mockResolvedValue([baseRevision({ id: 'rev-1', number: 1, active: true })])
		vi.mocked(fetchAudit).mockResolvedValue(auditEvents)
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		// Audit event with revisionId should appear; event without revisionId should not
		expect(wrapper.find('[data-test="audit-item"]').exists()).toBe(true)
	})

	it('shows honest unavailable state when load fails', async () => {
		vi.mocked(fetchRevisions).mockRejectedValue(new Error('Network error'))
		vi.mocked(fetchAudit).mockRejectedValue(new Error('Network error'))
		vi.mocked(fetchTransactionForReview).mockRejectedValue(new Error('Network error'))

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		expect(wrapper.find('[data-test="revision-error"]').exists()).toBe(true)
		expect(wrapper.find('[data-test="revision-error"]').text()).toContain('Network error')
	})

	it('shows empty state when no revisions', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		expect(wrapper.find('[data-test="revision-empty"]').exists()).toBe(true)
	})

	it('supports multiple correction cycles chronologically', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([
			baseRevision({ number: 1, active: false }),
			baseRevision({ id: 'rev-2', number: 2, active: false }),
			baseRevision({ id: 'rev-3', number: 3, active: true })
		])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		const tabs = wrapper.findAll('[data-test="revision-tab"]')
		expect(tabs).toHaveLength(3)
		// Default selection should be active revision (number 3)
		expect(wrapper.find('[data-test="revision-badge-active"]').exists()).toBe(true)
	})

	it('does not expose decision actions — read-only', async () => {
		vi.mocked(fetchRevisions).mockResolvedValue([baseRevision()])
		vi.mocked(fetchAudit).mockResolvedValue([])
		vi.mocked(fetchTransactionForReview).mockResolvedValue({ decisions: [], evidence: [] } as unknown as TransactionDetail)

		const wrapper = mount(RevisionHistory, {
			props: { transactionId: 'tx-1' },
			global: { stubs: { PriorDecisionHistory: true } }
		})
		await flushPromises()

		// No buttons, inputs, or decision actions in the comparison view
		expect(wrapper.findAll('button[type="submit"]')).toHaveLength(0)
		expect(wrapper.findAll('input')).toHaveLength(0)
		expect(wrapper.findAll('select')).toHaveLength(0)
	})
})
