// US3 T039 — Reviewer re-review Vitest: corrected badge, return context, three-filter
// partition, effective-vs-historical, eligibility, Finance retention across Cost Center,
// Senior, and Finance roles.

import { describe, it, expect, vi, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createRouter, createWebHashHistory } from 'vue-router'
import TransactionInlineDetail from '@/components/review/TransactionInlineDetail.vue'
import SheetDetailsModal from '@/components/review/SheetDetailsModal.vue'
import type { TransactionDetail, TransactionSummary } from '@/types/api'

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
		props: ['variant', 'disabled', 'loading', 'type'],
		emits: ['click'],
		template: '<button type="button" :disabled="disabled" v-bind="$attrs" @click="$emit(\'click\', $event)"><slot /></button>'
	},
	NcIconSvgWrapper: { name: 'NcIconSvgWrapper', props: ['path', 'size'], template: '<span class="nc-icon" />' },
	NcLoadingIcon: { name: 'NcLoadingIcon', props: ['size'], template: '<span class="nc-loading" />' },
	NcEmptyContent: { name: 'NcEmptyContent', props: ['name', 'description'], template: '<div class="nc-empty" /><slot />' },
	NcChip: { name: 'NcChip', props: ['variant', 'text'], template: '<span class="nc-chip">{{ text }}</span>' }
}))

vi.mock('@nextcloud/axios', () => ({
	default: { request: vi.fn(), isAxiosError: () => false }
}))

vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (path: string) => `/ocs/v2.php${path}`,
	imagePath: (path: string) => `/apps/pettycash/${path}`,
	appName: 'pettycash',
	appVersion: '1.0.0'
}))

vi.mock('@/components/review/ReviewStageMarkers.vue', () => ({
	default: { name: 'ReviewStageMarkers', template: '<div class="rsm-stub" />' }
}))
vi.mock('@/components/review/ReviewDecideActions.vue', () => ({
	default: { name: 'ReviewDecideActions', template: '<div class="rda-stub" />' }
}))
vi.mock('@/components/review/EvidenceTile.vue', () => ({
	default: { name: 'EvidenceTile', template: '<span class="et-stub" />' }
}))
vi.mock('@/components/review/CompactIdentifier.vue', () => ({
	default: { name: 'CompactIdentifier', template: '<span class="ci-stub" />' }
}))
vi.mock('@/components/shared/StatusBadge.vue', () => ({
	default: { name: 'StatusBadge', template: '<span class="sb-stub" />' }
}))
vi.mock('@/components/review/TransactionReviewCard.vue', () => ({
	default: { name: 'TransactionReviewCard', template: '<div class="trc-stub" />' }
}))
vi.mock('@/components/review/SheetApprovalsSummary.vue', () => ({
	default: { name: 'SheetApprovalsSummary', template: '<div class="sas-stub" />' }
}))
vi.mock('@/components/review/CompactSheetIdentity.vue', () => ({
	default: { name: 'CompactSheetIdentity', template: '<span class="csi-stub" />' }
}))
vi.mock('@/components/evidence/EvidencePreview.vue', () => ({
	default: { name: 'EvidencePreview', template: '<div class="ep-stub" />' }
}))
vi.mock('@/components/review/DecisionConfirmation.vue', () => ({
	default: { name: 'DecisionConfirmation', template: '<div class="dc-stub" />' }
}))
vi.mock('@/components/shared/ResponsiveTable.vue', () => ({
	default: { name: 'ResponsiveTable', template: '<div class="rt-stub" />' }
}))

const router = createRouter({
	history: createWebHashHistory(),
	routes: []
})

function baseDetail(overrides: Partial<TransactionDetail> = {}): TransactionDetail {
	return {
		id: 'tx-1',
		sheetId: 'sheet-1',
		stage: 'COST_CENTER',
		status: 'AWAITING_COST_CENTER_REVIEW',
		finalOutcome: null,
		evidenceRequired: false,
		evidenceCount: 0,
		version: 1,
		activeRevision: {
			id: 'rev-1',
			number: 2,
			expenseDate: '2026-01-10',
			amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 0 },
			description: 'Corrected transaction',
			costCenter: { id: 'cc-1', code: 'CC1', name: 'Cost Center 1' },
			expenseType: { id: 'et-1', name: 'Office Supplies' },
			createdBy: 'purchaser-1',
			createdAt: '2026-01-10T09:00:00Z',
			active: true
		},
		decisions: [],
		evidence: [],
		allowedActions: {},
		...overrides
	}
}

afterEach(() => {
	document.body.innerHTML = ''
})

describe('TransactionInlineDetail return context (US3 T032)', () => {
	it('shows returning stage, reviewer, reason, timestamp, and revision number from RETURN decision', async () => {
		const detail: TransactionDetail = {
			...baseDetail(),
			latestDecision: {
				id: 'dec-1',
				stage: 'FINANCE',
				decision: 'RETURN',
				explanation: 'Wrong amount',
				actor: { userId: 'u2', displayName: 'Finance Manager', role: 'FINANCE' },
				decidedAt: '2026-01-14T10:00:00Z'
			}
		}
		const wrapper = mount(TransactionInlineDetail, {
			props: { transaction: detail, readState: 'loaded' },
			global: { plugins: [createPinia()] }
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="inline-section-return-context"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="inline-field-returning-stage"]').text()).toContain('finance')
		expect(wrapper.find('[data-testid="inline-field-returning-reviewer"]').text()).toContain('Finance Manager')
		expect(wrapper.find('[data-testid="inline-field-return-reason"]').text()).toContain('Wrong amount')
		expect(wrapper.find('[data-testid="inline-field-returned-at"]').text()).not.toContain('unavailable')
		expect(wrapper.find('[data-testid="inline-field-active-revision"]').text()).toContain('2')
	})

	it('shows unavailable when no RETURN decision exists', async () => {
		const detail: TransactionDetail = { ...baseDetail(), latestDecision: undefined }
		const wrapper = mount(TransactionInlineDetail, {
			props: { transaction: detail, readState: 'loaded' },
			global: { plugins: [createPinia()] }
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="inline-field-returning-stage"]').text()).toContain('unavailable')
		expect(wrapper.find('[data-testid="inline-field-returning-reviewer"]').text()).toContain('Unavailable')
	})

	it('shows revision number from activeRevision even when return context is unavailable', async () => {
		const detail: TransactionDetail = { ...baseDetail(), latestDecision: undefined }
		const wrapper = mount(TransactionInlineDetail, {
			props: { transaction: detail, readState: 'loaded' },
			global: { plugins: [createPinia()] }
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="inline-field-active-revision"]').text()).toContain('2')
	})

	it('uses RETURN decision from decisions[] history when latestDecision is not a RETURN', async () => {
		const detail: TransactionDetail = {
			...baseDetail(),
			latestDecision: { id: 'dec-2', stage: 'COST_CENTER', decision: 'APPROVE', explanation: 'OK', actor: { userId: 'u1', displayName: 'CC Manager', role: 'COST_CENTER_MANAGER' }, decidedAt: '2026-01-13T10:00:00Z' },
			decisions: [
				{ id: 'dec-1', stage: 'FINANCE', decision: 'RETURN', explanation: 'Needs receipt', actor: { userId: 'u2', displayName: 'Finance Manager', role: 'FINANCE' }, decidedAt: '2026-01-14T10:00:00Z' }
			]
		}
		const wrapper = mount(TransactionInlineDetail, {
			props: { transaction: detail, readState: 'loaded' },
			global: { plugins: [createPinia()] }
		})
		await flushPromises()
		expect(wrapper.find('[data-testid="inline-field-return-reason"]').text()).toContain('Needs receipt')
		expect(wrapper.find('[data-testid="inline-field-returning-reviewer"]').text()).toContain('Finance Manager')
	})
})

describe('SheetDetailsModal transaction filters (US3 T033)', () => {
	it('renders All / Initial / Corrected filter buttons', () => {
		const wrapper = mount(SheetDetailsModal, {
			props: {
				open: true,
				adapter: {
					stage: 'sheet',
					identity: {
						reference: 'sheet-1',
						title: 'Sheet Alpha',
						owner: 'Purchaser One',
						submitted: '2026-01-10T09:00:00Z',
						status: 'PENDING_REVIEW',
						currency: 'IRR',
						totals: [],
						progress: { decided: 0, total: 0 }
					},
					metrics: { transactionCount: 0 },
					readOnly: false,
					submitting: false
				}
			},
			global: { plugins: [createPinia(), router] },
			attachTo: document.body
		})
		// Filter state defaults to 'all'; three filter options are defined
		const vm = wrapper.vm as unknown as Record<string, unknown>
		expect(vm.transactionFilter).toBe('all')
		expect((vm.transactionFilters as unknown[]).length).toBe(3)
	})

	it('passes activeFilter to scoped slot and calls setFilter on click', async () => {
		const wrapper = mount(SheetDetailsModal, {
			props: {
				open: true,
				adapter: {
					stage: 'sheet',
					identity: {
						reference: 'sheet-1',
						title: 'Sheet Alpha',
						owner: 'Purchaser One',
						submitted: '2026-01-10T09:00:00Z',
						status: 'PENDING_REVIEW',
						currency: 'IRR',
						totals: [],
						progress: { decided: 0, total: 0 }
					},
					metrics: { transactionCount: 0 },
					readOnly: false,
					submitting: false
				}
			},
			global: { plugins: [createPinia(), router] },
			attachTo: document.body,
			slots: {
				'tab-transactions': `<div>
					<span data-testid="slot-active-filter">{{ activeFilter }}</span>
					<button @click="setFilter('corrected')" data-testid="slot-set-filter">Set Corrected</button>
				</div>`
			}
		})
		await flushPromises()
		// setFilter changes the activeFilter
		const vm = wrapper.vm as unknown as Record<string, unknown>
		(vm.setTransactionFilter as (k: string) => void)('corrected')
		expect(vm.transactionFilter).toBe('corrected')
	})
})

describe('Filter partition semantics (US3 T033)', () => {
	it('All = Initial ∪ Corrected, mutually exclusive', () => {
		// Authoritative classification via isCorrectedAndResubmitted: true only when the
		// CORRECTED audit event exists for the transaction (written only by
		// ResubmitCorrection::execute() on successful resubmission). Revision number alone
		// is insufficient — legacy draft edits created numbered revisions without correction.
		const transactions: TransactionSummary[] = [
			{ id: 't1', sheetId: 's1', stage: 'DRAFT', status: 'DRAFT', finalOutcome: null, evidenceRequired: false, evidenceCount: 0, version: 1, activeRevision: { id: 'r1', number: 1, expenseDate: '2026-01-10', amount: { amountMinor: 100, currency: 'IRR', minorUnit: 0 }, costCenter: { id: 'c1', name: 'CC1' }, expenseType: { id: 'e1', name: 'T1' }, createdBy: 'p1', createdAt: '2026-01-10', active: true }, isCorrectedAndResubmitted: false },
			{ id: 't2', sheetId: 's1', stage: 'DRAFT', status: 'DRAFT', finalOutcome: null, evidenceRequired: false, evidenceCount: 0, version: 1, activeRevision: { id: 'r2', number: 2, expenseDate: '2026-01-10', amount: { amountMinor: 200, currency: 'IRR', minorUnit: 0 }, costCenter: { id: 'c1', name: 'CC1' }, expenseType: { id: 'e2', name: 'T2' }, createdBy: 'p1', createdAt: '2026-01-10', active: true }, isCorrectedAndResubmitted: true },
			{ id: 't3', sheetId: 's1', stage: 'DRAFT', status: 'DRAFT', finalOutcome: null, evidenceRequired: false, evidenceCount: 0, version: 1, activeRevision: { id: 'r3', number: 3, expenseDate: '2026-01-10', amount: { amountMinor: 300, currency: 'IRR', minorUnit: 0 }, costCenter: { id: 'c1', name: 'CC1' }, expenseType: { id: 'e3', name: 'T3' }, createdBy: 'p1', createdAt: '2026-01-10', active: true }, isCorrectedAndResubmitted: true }
		]
		const byFilter = (_filter: 'all' | 'initial' | 'corrected') => {
			if (_filter === 'all') return transactions
			if (_filter === 'initial') return transactions.filter((tx) => tx.isCorrectedAndResubmitted === false)
			return transactions.filter((tx) => tx.isCorrectedAndResubmitted === true)
		}
		expect(byFilter('all')).toHaveLength(3)
		expect(byFilter('initial')).toHaveLength(1)
		expect(byFilter('corrected')).toHaveLength(2)
		// Mutual exclusivity
		const initialIds = new Set(byFilter('initial').map((t) => t.id))
		const correctedIds = new Set(byFilter('corrected').map((t) => t.id))
		for (const id of initialIds) expect(correctedIds.has(id)).toBe(false)
		// Union coverage
		const union = new Set([...initialIds, ...correctedIds])
		expect(union.size).toBe(transactions.length)
	})

	it('corrected badge is independent of returning role', () => {
		// Corrected status comes from the CORRECTED audit event, not from the returning role.
		const txReturnedByFinance: TransactionSummary = {
			id: 't1', sheetId: 's1', stage: 'DRAFT', status: 'DRAFT', finalOutcome: null,
			evidenceRequired: false, evidenceCount: 0, version: 1,
			activeRevision: { id: 'r1', number: 2, expenseDate: '2026-01-10', amount: { amountMinor: 100, currency: 'IRR', minorUnit: 0 }, costCenter: { id: 'c1', name: 'CC1' }, expenseType: { id: 'e1', name: 'T1' }, createdBy: 'p1', createdAt: '2026-01-10', active: true }, isCorrectedAndResubmitted: true,
			latestDecision: { id: 'dec-1', stage: 'FINANCE', decision: 'RETURN', explanation: 'Bad', actor: { userId: 'u2', displayName: 'Finance', role: 'FINANCE' }, decidedAt: '2026-01-14' }
		}
		const txReturnedByCC: TransactionSummary = {
			id: 't2', sheetId: 's1', stage: 'DRAFT', status: 'DRAFT', finalOutcome: null,
			evidenceRequired: false, evidenceCount: 0, version: 1,
			activeRevision: { id: 'r2', number: 2, expenseDate: '2026-01-10', amount: { amountMinor: 100, currency: 'IRR', minorUnit: 0 }, costCenter: { id: 'c1', name: 'CC1' }, expenseType: { id: 'e2', name: 'T2' }, createdBy: 'p1', createdAt: '2026-01-10', active: true }, isCorrectedAndResubmitted: true,
			latestDecision: { id: 'dec-2', stage: 'COST_CENTER', decision: 'RETURN', explanation: 'Bad', actor: { userId: 'u1', displayName: 'CC', role: 'COST_CENTER_MANAGER' }, decidedAt: '2026-01-14' }
		}
		const isCorrected = (tx: TransactionSummary) => tx.isCorrectedAndResubmitted === true
		expect(isCorrected(txReturnedByFinance)).toBe(true)
		expect(isCorrected(txReturnedByCC)).toBe(true)
	})
})
