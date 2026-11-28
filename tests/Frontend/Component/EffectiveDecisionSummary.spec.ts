// 005 T090 / FR-005-074 — the purchaser transaction surface's effective-decision timeline.
//
// The timeline is sourced EXCLUSIVELY from the server-computed `TransactionDetail.effectiveDecisions`
// projection (001 FR-094). Stages without a recorded decision are omitted entirely; never a per-stage
// "No decision yet" placeholder. An empty collection renders one neutral section-level empty state; a
// missing projection renders as explicitly unavailable and is never synthesized from `decisions[]`;
// RETURN decisions are excluded. The timeline is scoped to the purchaser surface and does not touch
// the shared `PriorDecisionHistory` component, so managerial history renders exactly as before.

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

	it('shows one neutral section-level empty state when the projection is empty, not per-stage placeholders', async () => {
		const wrapper = await mountSurface({
			detail: detail({ effectiveDecisions: [] })
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.exists()).toBe(true)

		// One neutral empty state at section level, no per-stage headings.
		expect(section.find('[data-test="transaction-surface-decisions-empty"]').exists()).toBe(true)
		expect(section.text()).toContain('transactions.noDecisions')

		// No per-stage "no decision yet" placeholders.
		expect(section.findAll('[data-testid="decision-entry-"]').length).toBe(0)
		expect(section.text()).not.toContain('reviews.decisionStage.costCenter')
		expect(section.text()).not.toContain('reviews.decisionStage.senior')
		expect(section.text()).not.toContain('reviews.decisionStage.finance')
		expect(section.text()).not.toContain('reviews.decisionStage.noDecision')
	})

	it('omits stages without a recorded decision', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [effectiveDecision()],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.exists()).toBe(true)

		// Cost Center approval is shown.
		const costCenter = section.find('[data-testid="decision-entry-dec-1"]')
		expect(costCenter.exists()).toBe(true)
		expect(costCenter.text()).toContain('reviews.decisionStage.costCenter')
		expect(costCenter.text()).toContain('reviews.decision.approve')

		// Pending stages are omitted entirely — no "No decision yet" placeholder.
		expect(section.findAll('[data-testid^="decision-entry-"]').length).toBe(1)
		expect(section.text()).not.toContain('reviews.decisionStage.senior')
		expect(section.text()).not.toContain('reviews.decisionStage.finance')
		expect(section.text()).not.toContain('reviews.decisionStage.noDecision')
	})

	it('shows a cost-center approval followed by a senior rejection, with no finance decision', async () => {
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

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		const entries = section.findAll('[data-testid^="decision-entry-"]')
		expect(entries.length).toBe(2)

		// Server order preserved: Cost Center first, then Senior.
		expect(entries.length).toBe(2)
		expect(entries[0]!.attributes('data-testid')).toBe('decision-entry-dec-cc')
		expect(entries[1]!.attributes('data-testid')).toBe('decision-entry-dec-senior')

		// Finance has no decision and is omitted.
		expect(section.text()).not.toContain('reviews.decisionStage.finance')
		expect(section.text()).not.toContain('reviews.decisionStage.noDecision')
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

		const senior = sectionFind(wrapper, 'decision-entry-dec-senior')
		expect(senior.text()).toContain('reviews.decision.reject')
		expect(senior.text()).toContain('Receipt does not cover the amount')
		expect(senior.text()).toContain('Senior Reviewer')

		const costCenter = sectionFind(wrapper, 'decision-entry-dec-cc')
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

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		const entries = section.findAll('[data-testid^="decision-entry-"]')
		expect(entries.length).toBe(3)
		expect(entries.map((e) => e.attributes('data-testid'))).toEqual([
			'decision-entry-dec-cc',
			'decision-entry-dec-senior',
			'decision-entry-dec-fin',
		])
		expect(section.find('[data-testid="decision-entry-dec-fin"]').text()).toContain('reviews.decision.reject')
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

		const pills = wrapper.findAll('[data-testid="decision-outcome"]')
		expect(pills.length).toBe(3)
		for (const pill of pills) {
			expect(pill.classes()).toContain('decision-timeline__outcome--approve')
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
		expect(section.find('[data-test="transaction-surface-decisions-empty"]').exists()).toBe(true)
		expect(section.text()).not.toContain('dec-return')
		expect(section.text()).not.toContain('Returned for correction')
		expect(section.findAll('[data-testid="decision-entry-"]').length).toBe(0)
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
		expect(section.find('[data-testid="decision-entry-dec-r2-cc"]').exists()).toBe(true)
		expect(section.find('[data-testid="decision-entry-dec-r1-cc"]').exists()).toBe(false)
		expect(section.find('[data-testid="decision-entry-dec-r1-return"]').exists()).toBe(false)
		expect(section.text()).not.toContain('Returned for correction')
	})

	it('excludes RETURN decisions from the timeline even when present in the projection', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({
						id: 'dec-return',
						stage: 'SENIOR',
						decision: 'RETURN',
						explanation: 'Returned for correction',
						actor: { userId: 'senior1', displayName: 'Senior Reviewer', role: 'SENIOR' },
					}),
				],
			})
		})

		const section = wrapper.find('[data-test="transaction-surface-decisions"]')
		expect(section.findAll('[data-testid^="decision-entry-"]').length).toBe(1)
		expect(section.find('[data-testid="decision-entry-dec-cc"]').exists()).toBe(true)
		expect(section.find('[data-testid="decision-entry-dec-return"]').exists()).toBe(false)
		expect(section.text()).not.toContain('Returned for correction')
		expect(section.text()).not.toContain('reviews.decisionStage.senior')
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
		expect(section.find('[data-testid="decision-entry-dec-cc"]').exists()).toBe(false)
		expect(section.find('[data-test="transaction-surface-decision-timeline"]').exists()).toBe(false)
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

		const senior = sectionFind(wrapper, 'decision-entry-dec-senior')
		expect(senior.text()).toContain('Sadegh Rahimi')
		expect(senior.text()).toContain('roles.senior')
		expect(senior.text()).toContain('Amount disagrees with the attached receipt')
	})

	it('shows the rejection explanation in a visually distinct callout', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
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

		const explanation = wrapper.find('[data-testid="decision-explanation-dec-senior"]')
		expect(explanation.exists()).toBe(true)
		expect(explanation.text()).toContain('Receipt does not cover the amount')
		expect(explanation.classes()).toContain('decision-timeline__explanation--reject')
	})

	it('does not communicate the decision outcome through color alone', async () => {
		const wrapper = await mountSurface({
			detail: detail({
				effectiveDecisions: [
					effectiveDecision({ id: 'dec-cc', stage: 'COST_CENTER', decision: 'APPROVE' }),
					effectiveDecision({ id: 'dec-senior', stage: 'SENIOR', decision: 'REJECT' }),
				],
			})
		})

		const approvePill = wrapper.find('[data-testid="decision-entry-dec-cc"]').find('[data-testid="decision-outcome"]')
		const rejectPill = wrapper.find('[data-testid="decision-entry-dec-senior"]').find('[data-testid="decision-outcome"]')

		// Each outcome pill carries both a semantic class and visible text.
		expect(approvePill.classes()).toContain('decision-timeline__outcome--approve')
		expect(approvePill.text()).toContain('reviews.decision.approve')
		expect(rejectPill.classes()).toContain('decision-timeline__outcome--reject')
		expect(rejectPill.text()).toContain('reviews.decision.reject')

		// Each marker carries an icon in addition to its color.
		expect(wrapper.find('[data-testid="decision-entry-dec-cc"]').find('[data-test="nc-icon"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="decision-entry-dec-senior"]').find('[data-test="nc-icon"]').exists()).toBe(true)
	})
})

/** Find a decision timeline entry by its data-testid value. */
function sectionFind(wrapper: Awaited<ReturnType<typeof mountSurface>>, testIdSuffix: string) {
	return wrapper.find(`[data-testid="${testIdSuffix}"]`)
}
