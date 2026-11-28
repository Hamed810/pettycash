// 005 T090 / FR-005-074 — the purchaser transaction surface's effective-decision summary.
//
// The summary is sourced EXCLUSIVELY from the server-computed `TransactionDetail.effectiveDecisions`
// projection (001 FR-094). This suite pins the wire-facing behaviour the owner approved: the three
// review stages render in the server's own order, each showing its single effective decision —
// decision pill, reviewer identity, timestamp, explanation — or the explicit no-decision state;
// an empty projection is the server's real answer; a MISSING projection renders as unavailable and
// is never synthesized from `decisions[]`; and the manager-facing history beside it is not
// duplicated into the purchaser summary.

import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createWebHashHistory } from 'vue-router'
import { type Decision, type Revision, type TransactionDetail, type TransactionStatus } from '@/types/api'
import { routes } from '@/router'

const transactionsApi = vi.hoisted(() => ({
	createTransaction: vi.fn(),
	getTransaction: vi.fn(),
	updateTransaction: vi.fn(),
	deleteTransaction: vi.fn(),
	submitTransactionDecision: vi.fn(),
	createCorrection: vi.fn(),
	resubmitCorrection: vi.fn(),
	listRevisions: vi.fn(),
	listAudit: vi.fn()
}))

const evidenceApi = vi.hoisted(() => ({
	getEvidenceContent: vi.fn(),
	deleteEvidence: vi.fn()
}))

const configurationApi = vi.hoisted(() => ({
	listCostCenters: vi.fn(),
	listActiveExpenseTypes: vi.fn()
}))

vi.mock('@/services/transactionsApi', () => transactionsApi)
vi.mock('@/services/evidenceApi', () => ({
	getEvidenceContent: evidenceApi.getEvidenceContent,
	deleteEvidence: evidenceApi.deleteEvidence
}))
vi.mock('@/services/configurationApi', () => configurationApi)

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
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type', 'role'],
		template: '<div v-bind="$attrs"><slot /></div>'
	}
}))

import TransactionSurface from '@/components/transactions/TransactionSurface.vue'

const COST_CENTER = { id: 'cc-1', code: 'OPS', name: 'Operations' }
const EXPENSE_TYPE = { id: 'et-1', code: 'TAXI', name: 'Taxi' }
const MONEY = { amountMinor: 125000, currency: 'IRR', minorUnit: 0 }

function revision(overrides: Partial<Revision> = {}): Revision {
	return {
		id: 'rev-1',
		number: 1,
		expenseDate: '2026-09-20',
		amount: MONEY,
		description: 'Airport taxi',
		costCenter: COST_CENTER,
		expenseType: EXPENSE_TYPE,
		createdBy: 'employee1',
		createdAt: '2026-09-20T10:00:00+00:00',
		active: true,
		...overrides
	}
}

function effectiveDecision(overrides: Partial<Decision> = {}): Decision {
	return {
		id: 'dec-1',
		stage: 'COST_CENTER',
		decision: 'APPROVE',
		explanation: undefined,
		actor: { userId: 'manager1', displayName: 'Mana Ger', role: 'MANAGER' },
		decidedAt: '2026-11-20T08:30:00+00:00',
		...overrides
	}
}

/**
 * A detail whose `effectiveDecisions` is absent unless the caller supplies one — the field is
 * optional in the contract (pre-delivery servers omit it), so the omission is typed, not cast.
 */
function detail(overrides: Partial<TransactionDetail> = {}): TransactionDetail {
	const status: TransactionStatus = overrides.status ?? 'AWAITING_COST_CENTER_REVIEW'
	const payload: TransactionDetail = {
		id: 'tx-1',
		sheetId: 'sh-1',
		activeRevision: revision(),
		stage: 'COST_CENTER',
		status,
		finalOutcome: null,
		evidenceRequired: false,
		evidenceCount: 0,
		version: 4,
		allowedActions: {},
		decisions: [],
		evidence: [],
		...overrides
	}
	if (overrides.effectiveDecisions === undefined) delete payload.effectiveDecisions
	return payload
}

async function mountSurface(options: {
	detail?: TransactionDetail
	revisions?: Revision[]
} = {}) {
	transactionsApi.getTransaction.mockResolvedValue(options.detail ?? detail())
	transactionsApi.listRevisions.mockResolvedValue(options.revisions ?? [revision()])

	const router = createRouter({ history: createWebHashHistory(), routes })
	await router.push('/sheets/sh-1')
	await router.isReady()

	const wrapper = mount(TransactionSurface, {
		props: {
			transactionId: 'tx-1',
			sheetId: 'sh-1',
			sheetStatus: 'SENIOR'
		},
		global: { plugins: [router, createPinia()] },
		attachTo: document.body
	})
	await flushPromises()
	return wrapper
}

describe('EffectiveDecisionSummary (T090 / FR-005-074)', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		for (const fn of Object.values(transactionsApi)) fn.mockReset()
		for (const fn of Object.values(evidenceApi)) fn.mockReset()
		for (const fn of Object.values(configurationApi)) fn.mockReset()
	})

	it('renders the three review stages with the explicit no-decision state when the projection is empty', async () => {
		const wrapper = await mountSurface({
			detail: detail({ effectiveDecisions: [] })
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.exists()).toBe(true)
		expect(section.text()).toContain('reviews.decisionStage.costCenter')
		expect(section.text()).toContain('reviews.decisionStage.senior')
		expect(section.text()).toContain('reviews.decisionStage.finance')
		expect(section.findAll('[data-testid="prior-decision-history-empty"]').length).toBe(3)
		expect(section.text()).toContain('reviews.decisionStage.noDecision')
	})

	it('renders a cost-center approval while the later stages have not decided', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [effectiveDecision()],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		const costCenter = section.find('[data-test="transaction-surface-effective-cost-center"]')
		expect(costCenter.find('[data-testid="decision-item-dec-1"]').exists()).toBe(true)
		expect(costCenter.find('[data-testid="decision-type"]').classes()).toContain('decision-approve')
		expect(costCenter.text()).toContain('reviews.decision.approve')
		// The pending stages stay explicit: no-decision, never a placeholder approval.
		expect(section.find('[data-test="transaction-surface-effective-senior"]').text()).toContain('reviews.decisionStage.noDecision')
		expect(section.find('[data-test="transaction-surface-effective-finance"]').text()).toContain('reviews.decisionStage.noDecision')
	})

	it('associates the rejection reason with the rejecting stage', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({
						id: 'dec-senior',
						stage: 'SENIOR',
						decision: 'REJECT',
						explanation: 'Receipt does not cover the amount',
						actor: { userId: 'senior1', displayName: 'Senior Reviewer', role: 'SENIOR' },
					}),
				],
			})
		})

		const senior = wrapper.find('[data-test="transaction-surface-effective-senior"]')
		expect(senior.find('[data-testid="decision-item-dec-senior"]').exists()).toBe(true)
		expect(senior.find('[data-testid="decision-type"]').classes()).toContain('decision-reject')
		expect(senior.text()).toContain('reviews.decision.reject')
		expect(senior.text()).toContain('Receipt does not cover the amount')
		expect(senior.text()).toContain('Senior Reviewer')

		const costCenter = wrapper.find('[data-test="transaction-surface-effective-cost-center"]')
		expect(costCenter.text()).toContain('reviews.decision.approve')
		expect(costCenter.text()).not.toContain('Receipt does not cover the amount')
	})

	it('renders all three stages for a finance rejection, in the server order', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({ id: 'dec-senior', stage: 'SENIOR', decision: 'APPROVE' }),
					effectiveDecision({ id: 'dec-fin', stage: 'FINANCE', decision: 'REJECT', explanation: 'Outside policy' }),
				],
			})
		})

		const groups = wrapper.findAll('[data-test^="transaction-surface-effective-"]')
		expect(groups.map((group) => group.attributes('data-test'))).toEqual([
			'transaction-surface-effective-cost-center',
			'transaction-surface-effective-senior',
			'transaction-surface-effective-finance',
		])
		expect(wrapper.find('[data-test="transaction-surface-effective-finance"]').text()).toContain('reviews.decision.reject')
	})

	it('renders three approvals for a finally approved transaction', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				status: 'COMPLETED_APPROVED',
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({ id: 'dec-senior', stage: 'SENIOR', decision: 'APPROVE' }),
					effectiveDecision({ id: 'dec-fin', stage: 'FINANCE', decision: 'APPROVE' }),
				],
			})
		})

		const pills = wrapper.findAll('[data-testid="decision-type"]')
		expect(pills.length).toBe(3)
		for (const pill of pills) {
			expect(pill.classes()).toContain('decision-approve')
		}
	})

	it('presents nothing from a returned revision while keeping the summary available', async () => {
		// A returned transaction's projection is empty; the RETURN and the approval that preceded
		// it live only in the history and must NOT appear in the summary.
		const wrapper = await mountSurface({
			detail: detail({
				status: 'AWAITING_PURCHASER_CORRECTION',
				effectiveDecisions: [],
				decisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({
						id: 'dec-return',
						stage: 'SENIOR',
						decision: 'RETURN',
						explanation: 'Returned for correction',
					}),
				],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.text()).not.toContain('dec-return')
		expect(section.text()).not.toContain('Returned for correction')
		expect(section.findAll('[data-testid="decision-item-dec-cc"]').length).toBe(0)
		expect(section.findAll('[data-testid="prior-decision-history-empty"]').length).toBe(3)
	})

	it('renders only the resubmitted revision\'s decisions, never the superseded ones', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				status: 'COST_CENTER_APPROVED',
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-r2-cc', stage: 'COST_CENTER', decision: 'APPROVE', decidedAt: '2026-11-22T09:00:00+00:00' }),
				],
				decisions: [
					effectiveDecision({ id: 'dec-r1-cc', stage: 'COST_CENTER', decision: 'APPROVE', decidedAt: '2026-11-20T09:00:00+00:00' }),
					effectiveDecision({ id: 'dec-r1-return', stage: 'SENIOR', decision: 'RETURN', explanation: 'Returned for correction' }),
					effectiveDecision({ id: 'dec-r2-cc', stage: 'COST_CENTER', decision: 'APPROVE', decidedAt: '2026-11-22T09:00:00+00:00' }),
				],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.find('[data-testid="decision-item-dec-r2-cc"]').exists()).toBe(true)
		expect(section.find('[data-testid="decision-item-dec-r1-cc"]').exists()).toBe(false)
		expect(section.find('[data-testid="decision-item-dec-r1-return"]').exists()).toBe(false)
		expect(section.text()).not.toContain('Returned for correction')
	})

	it('renders the projection as unavailable when the field is missing, and never falls back to decisions[]', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				decisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
				],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.find('[data-test="transaction-surface-decisions-unavailable"]').exists()).toBe(true)
		expect(section.text()).toContain('reviews.sheetQueue.unavailableField')
		// The missing field must not be synthesized from the history.
		expect(section.find('[data-testid="decision-item-dec-cc"]').exists()).toBe(false)
		expect(section.find('[data-test="transaction-surface-effective-cost-center"]').exists()).toBe(false)
	})

	it('presents the recorded reviewer identity, timestamp and explanation verbatim', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
					effectiveDecision({
						id: 'dec-senior',
						stage: 'SENIOR',
						decision: 'REJECT',
						explanation: 'Amount disagrees with the attached receipt',
						actor: { userId: 'senior9', displayName: 'Sadegh Rahimi', role: 'SENIOR' },
						decidedAt: '2026-11-21T14:05:00+00:00',
					}),
				],
			})
		})

		const senior = wrapper.find('[data-test="transaction-surface-effective-senior"]')
		expect(senior.text()).toContain('Sadegh Rahimi')
		expect(senior.text()).toContain('roles.senior')
		expect(senior.text()).toContain('Amount disagrees with the attached receipt')
		expect(senior.find('[data-testid="decision-item-dec-senior"]').exists()).toBe(true)
	})
})
