import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { t } from '@nextcloud/l10n'
import { formatMoney } from '@/utils/money'

const financeApi = vi.hoisted(() => ({
	listHolders: vi.fn(),
	listHolderAccounts: vi.fn(),
	fetchLedger: vi.fn(),
	listCompletedSheets: vi.fn(),
	getCompletedSheet: vi.fn(),
}))

const evidenceApi = vi.hoisted(() => ({
	getEvidenceContent: vi.fn(),
}))

vi.mock('@/services/financeApi', () => financeApi)
vi.mock('@/services/evidenceApi', () => evidenceApi)

vi.mock('@nextcloud/l10n', () => {
	const dict: Record<string, string> = {
		'common.loading': 'Loading',
		'common.empty': 'No items',
		'common.error': 'Error',
		'common.previous': 'Previous',
		'common.next': 'Next',
		'common.retry': 'Retry',
		'common.close': 'Close',
		'common.notProvided': 'Not provided',
		'completedSheets.title': 'Completed Cost Sheet History',
		'completedSheets.column.reference': 'Reference',
		'completedSheets.column.title': 'Title',
		'completedSheets.column.purchaser': 'Purchaser',
		'completedSheets.column.status': 'Status',
		'completedSheets.column.total': 'Total',
		'completedSheets.column.approved': 'Approved',
		'completedSheets.column.rejected': 'Rejected',
		'completedSheets.column.postedAmount': 'Posted amount',
		'completedSheets.column.postingCount': 'Posted count',
		'completedSheets.column.completedAt': 'Completed at',
		'completedSheetDetail.createdAt': 'Created at',
		'completedSheetDetail.completedAt': 'Completed at',
		'completedSheetDetail.column.revision': 'Revision',
		'completedSheetDetail.noTransaction': 'No transactions',
		'sheets.status.completed': 'Completed',
		'sheets.status.completed_with_rejections': 'Completed with rejections',
		'reviews.status.completedApproved': 'Completed approved',
		'reviews.status.completedRejected': 'Completed rejected',
		'reviews.expenseDate': 'Expense date',
		'reviews.expenseType': 'Expense type',
		'reviews.costCenter': 'Cost center',
		'reviews.priorDecisions': 'Previous decisions',
		'reviews.noPriorDecisions': 'No previous decisions',
		'reviews.advisory': 'Advisory',
		'reviews.decision.approve': 'Approve',
		'reviews.decision.reject': 'Reject',
		'reviews.decision.return': 'Return',
		'roles.cost_center_manager': 'Cost center manager',
		'roles.senior_manager': 'Senior manager',
		'roles.finance': 'Finance',
		'reviews.quickReview.card.costCenter': 'Cost center',
		'reviews.decisionStage.costCenter': 'Cost Center',
		'reviews.decisionStage.senior': 'Senior Manager',
		'reviews.decisionStage.finance': 'Finance Manager',
		'reviews.decisionStage.noDecision': 'No decision yet',
		'reviews.outcome.approved': 'Approved',
		'reviews.outcome.rejected': 'Rejected',
		'reviews.quickReview.card.noDescription': 'No description',
		'reviews.quickReview.card.unavailable': 'Unavailable',
		'reviews.quickReview.card.transactionId': 'Transaction ID',
		'reviews.quickReview.card.attachments': 'Attachments',
		'reviews.quickReview.card.opensPreviewNamed': 'Open {name}',
		'reviews.quickReview.drawer.eyebrow': 'Transaction detail',
		'reviews.quickReview.drawer.sheet': 'Sheet',
		'reviews.quickReview.drawer.purchasedBy': 'Purchased by',
		'reviews.quickReview.drawer.merchant': 'Merchant',
		'reviews.quickReview.drawer.paidOn': 'Paid on',
		'reviews.quickReview.drawer.method': 'Method',
		'reviews.quickReview.drawer.submitted': 'Submitted',
		'reviews.quickReview.drawer.tabDescription': 'Description',
		'reviews.quickReview.drawer.attachments': 'Attachments',
		'reviews.quickReview.drawer.noAttachments': 'No attachments',
		'reviews.quickReview.drawer.sheetTitleUnavailable': 'Sheet title unavailable',
		'reviews.quickReview.loading': 'Loading transaction',
		'reviews.quickReview.drawer.forbidden': 'Forbidden',
		'reviews.quickReview.drawer.notFound': 'Not found',
		'reviews.quickReview.drawer.loadFailed': 'Could not load',
		'reviews.sheetQueue.sheetTitleUnavailable': 'Sheet title unavailable',
		'reviews.sheetQueue.purchaserUnavailable': 'Purchaser unavailable',
		'reviews.sheetQueue.submittedUnavailable': 'Submission unavailable',
		'reviews.sheetQueue.unavailableField': 'Unavailable',
		'reviews.sheetHistory.unavailable': 'No sheet-level history is available for this view.',
		'reviews.approvals.unavailable': 'Approved total not available from the loaded data',
		'reviews.approvals.scopeNote': 'Sheet-level approved totals',
		'reviews.approvals.noneYet': 'None yet',
		'workspace.tabs': 'Sheet sections',
		'workspace.tabTransactions': 'Transactions',
		'workspace.tabApprovals': 'Approvals',
		'workspace.tabOverview': 'Overview',
		'workspace.tabHistory': 'History',
		'financeBalance.owedLabel': 'Owed',
		'evidence.inactiveNote': 'Inactive evidence',
		'evidence.previewUnavailable': 'Preview unavailable',
		'evidence.previewFailed': 'Preview failed',
		'evidence.previewPrevious': 'Previous document',
		'evidence.previewNext': 'Next document',
		'evidence.previewCounter': '{index} / {total}',
		'evidence.previewNavigationLabel': 'Evidence documents',
	}
	return {
		t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) => {
			let result = dict[text] ?? text
			result = result.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))
			return result
		}),
		getLanguage: vi.fn(() => 'en'),
		isRTL: vi.fn(() => false),
	}
})

vi.mock('vue-router', () => ({
	useRouter: vi.fn(() => ({
		push: vi.fn(),
	})),
	useRoute: vi.fn(() => ({ params: { sheetId: 'sheet-1' } })),
}))

import CompletedSheetDetail from '@/components/finance/CompletedSheetDetail.vue'
import SheetDetailsModal from '@/components/review/SheetDetailsModal.vue'
import TransactionReviewCard from '@/components/review/TransactionReviewCard.vue'
import { useFinanceStore } from '@/stores/finance'
import type { Decision } from '@/types/api'

function decision(stage: Decision['stage'], value: Decision['decision'], suffix: string): Decision {
	return {
		id: `decision-${suffix}`,
		stage,
		decision: value,
		explanation: value === 'APPROVE' ? 'Matches the receipt.' : undefined,
		actor: {
			userId: `user-${suffix}`,
			displayName: `User ${suffix}`,
			role: stage,
		},
		decidedAt: '2026-11-13T09:00:00+00:00',
	}
}

const costCenterDecision = decision('COST_CENTER', 'APPROVE', 'cc')
const seniorDecision = decision('SENIOR', 'APPROVE', 'senior')
const financeDecision = decision('FINANCE', 'APPROVE', 'finance')
const rejection = decision('FINANCE', 'REJECT', 'reject')

const detail = {
	id: 'sheet-1',
	userId: 'uid-1',
	reference: 'SHEET-001',
	title: 'Office supplies Q1',
	currency: 'IRR',
	minorUnit: 2,
	purchaser: { userId: 'uid-1', displayName: 'Alice' },
	status: 'COMPLETED' as const,
	totalTransactionCount: 2,
	approvedTransactionCount: 1,
	rejectedTransactionCount: 1,
	postedAmount: { amountMinor: 150000, currency: 'IRR', minorUnit: 2 },
	postingCount: 1,
	createdAt: '2026-11-15T10:00:00+00:00',
	completedAt: '2026-11-16T11:00:00+00:00',
	accountId: 'acc-1',
	financeStartedAt: null,
	firstSubmittedAt: '2026-11-15T12:00:00+00:00',
	transactions: [
		{
			id: 'tx-1',
			reference: 'TX-001',
			revisionNumber: 3,
			description: 'Office chairs',
			expenseDate: '2026-11-10',
			amount: { amountMinor: 100000, currency: 'IRR', minorUnit: 2 },
			finalOutcome: 'APPROVED' as const,
			status: 'COMPLETED_APPROVED' as const,
			decisions: {
				costCenter: costCenterDecision,
				senior: seniorDecision,
				finance: financeDecision,
			},
			decisionHistory: [costCenterDecision, seniorDecision, financeDecision],
			evidence: [
				{
					id: 'ev-1',
					name: 'receipt.png',
					mediaType: 'image/png',
					active: true,
					sizeBytes: 1024,
					uploadedAt: '2026-11-10T10:00:00+00:00',
					uploadedBy: 'uid-1',
				},
			],
			posting: {
				amount: { amountMinor: 100000, currency: 'IRR', minorUnit: 2 },
				balanceAfter: { amountMinor: 50000, currency: 'IRR', minorUnit: 2 },
				occurredAt: '2026-11-13T10:00:00+00:00',
			},
		},
		{
			id: 'tx-2',
			reference: 'TX-002',
			revisionNumber: 2,
			description: 'Travel',
			expenseDate: '2026-11-11',
			amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 2 },
			finalOutcome: 'REJECTED' as const,
			status: 'COMPLETED_REJECTED' as const,
			decisions: {
				costCenter: null,
				senior: null,
				finance: rejection,
			},
			decisionHistory: [rejection],
			evidence: [],
			posting: null,
		},
	],
}

function mountDetail() {
	return mount(CompletedSheetDetail, {
		props: { sheetId: 'sheet-1' },
		attachTo: document.body,
	})
}

function bodyTestId(id: string): HTMLElement | null {
	return document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`)
}

function bodyTestIdPrefix(prefix: string): NodeListOf<HTMLElement> {
	return document.body.querySelectorAll<HTMLElement>(`[data-testid^="${prefix}"]`)
}

function clickBody(id: string): void {
	const element = bodyTestId(id)
	if (element === null) {
		throw new Error(`Missing element: ${id}`)
	}
	element.click()
}

async function expandTransaction(transactionId: string): Promise<void> {
	const card = bodyTestId(`transaction-review-card-${transactionId}`)
	const title = card?.querySelector<HTMLButtonElement>('[data-testid="transaction-card-title"]')
	if (!title) {
		throw new Error(`Missing transaction title for ${transactionId}`)
	}
	title.click()
	await flushPromises()
}

beforeEach(() => {
	setActivePinia(createPinia())
	financeApi.getCompletedSheet.mockReset()
	evidenceApi.getEvidenceContent.mockReset()
	evidenceApi.getEvidenceContent.mockResolvedValue(new Blob(['receipt'], { type: 'image/png' }))
})

afterEach(() => {
	document.body.innerHTML = ''
})

describe('CompletedSheetDetail shared-modal adapter (T033/T037/T045/T046)', () => {
	it('shows loading inside the shared modal while the detail read is in flight', async () => {
		financeApi.getCompletedSheet.mockReturnValue(new Promise(() => {}))
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('sheet-details-modal')).not.toBeNull()
		expect(bodyTestId('completed-sheet-detail-loading')).not.toBeNull()
		wrapper.unmount()
	})

	it('renders the shared modal header with title, compact reference, purchaser, dates, and completed status', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('sheet-details-modal-title')?.textContent?.trim()).toBe('Office supplies Q1')
		const reference = bodyTestId('sheet-details-modal-reference')
		expect(reference?.getAttribute('title')).toBe('SHEET-001')
		expect(reference?.getAttribute('aria-label')).toBe('SHEET-001')
		expect(bodyTestId('sheet-details-modal-owner')?.textContent).toContain('Alice')
		expect(bodyTestId('completed-sheet-header-created')?.textContent).toContain('Created at')
		expect(bodyTestId('completed-sheet-header-completed')?.textContent).toContain('Completed at')
		expect(bodyTestId('sheet-details-modal-status')?.textContent?.trim()).toBe(t('pettycash', 'sheets.status.completed'))
		expect(bodyTestId('sheet-details-modal')?.textContent).not.toContain(t('pettycash', 'financeAccounts.status.active'))
		wrapper.unmount()
	})

	it('uses the canonical completed-with-rejections status label', async () => {
		financeApi.getCompletedSheet.mockResolvedValue({ ...detail, status: 'COMPLETED_WITH_REJECTIONS' })
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('sheet-details-modal-status')?.textContent?.trim()).toBe(
			t('pettycash', 'sheets.status.completed_with_rejections')
		)
		expect(bodyTestId('sheet-details-modal')?.textContent).not.toContain('Active')
		wrapper.unmount()
	})

	it('renders the actual shared transaction cards, not the former custom layout', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		expect(wrapper.findComponent(SheetDetailsModal).exists()).toBe(true)
		const cards = wrapper.findAllComponents(TransactionReviewCard)
		expect(cards).toHaveLength(2)
		for (const card of cards) {
			expect(card.props('readOnly')).toBe(true)
			expect(card.props('showActions')).toBe(false)
			expect(card.props('allowedActions')).toBeNull()
			expect(card.props('detailStage')).toBeNull()
		}
		expect(document.body.querySelectorAll('.transaction-review-card')).toHaveLength(2)
		expect(document.body.querySelector('.completed-sheet-detail__transaction')).toBeNull()
		expect(bodyTestId('completed-tx-tx-1')).not.toBeNull()
		expect(bodyTestId('completed-tx-tx-2')).not.toBeNull()
		wrapper.unmount()
	})

	it('preserves revision, description, expense date, identity, amount, outcome, and unavailable contract gaps', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('completed-tx-revision-tx-1')?.textContent).toContain('3')
		expect(bodyTestId('transaction-card-title')?.textContent?.trim()).toBe('Office chairs')
		expect(bodyTestId('transaction-card-date')?.textContent).toContain('2026/11/10')
		expect(bodyTestId('transaction-card-id')?.getAttribute('title')).toBe('tx-1')
		expect(bodyTestId('transaction-card-amount')?.textContent).toContain(formatMoney(detail.transactions[0]!.amount))
		expect(bodyTestId('transaction-card-status')?.textContent).toContain(t('pettycash', 'reviews.status.completedApproved'))
		expect(bodyTestId('transaction-card-cost-center')?.textContent?.trim()).toBe(t('pettycash', 'reviews.quickReview.card.unavailable'))
		expect(bodyTestId('transaction-card-expense-type')?.textContent).toContain(t('pettycash', 'reviews.quickReview.card.unavailable'))
		wrapper.unmount()
	})

	it('expands one shared inline detail at a time and exposes all three stage decisions plus evidence', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		await expandTransaction('tx-1')
		expect(document.body.querySelectorAll('[data-testid="transaction-expanded-detail"]')).toHaveLength(1)
		expect(bodyTestId('transaction-review-card-tx-1')?.querySelector('[data-testid="transaction-expanded-detail"]')).not.toBeNull()
		expect(bodyTestId('inline-decisions-cost-center')?.textContent).toContain(t('pettycash', 'reviews.decision.approve'))
		expect(bodyTestId('inline-decisions-senior')?.textContent).toContain(t('pettycash', 'reviews.decision.approve'))
		expect(bodyTestId('inline-decisions-finance')?.textContent).toContain(t('pettycash', 'reviews.decision.approve'))
		expect(bodyTestId('inline-attachment-ev-1')).not.toBeNull()
		expect(bodyTestIdPrefix('transaction-card-decide-')).toHaveLength(0)
		expect(bodyTestIdPrefix('inline-decide-')).toHaveLength(0)

		await expandTransaction('tx-2')
		expect(document.body.querySelectorAll('[data-testid="transaction-expanded-detail"]')).toHaveLength(1)
		expect(bodyTestId('transaction-review-card-tx-2')?.querySelector('[data-testid="transaction-expanded-detail"]')).not.toBeNull()
		expect(bodyTestId('transaction-review-card-tx-1')?.querySelector('[data-testid="transaction-expanded-detail"]')).toBeNull()
		expect(bodyTestId('inline-decisions-cost-center')?.textContent).toContain(t('pettycash', 'reviews.decisionStage.noDecision'))
		wrapper.unmount()
	})

	it('opens the shared evidence preview from the inline expansion with navigation context', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		await expandTransaction('tx-1')
		clickBody('inline-attachment-ev-1')
		await flushPromises()

		expect(document.body.querySelector('[data-test="evidence-preview"]')).not.toBeNull()
		expect(evidenceApi.getEvidenceContent).toHaveBeenCalledWith('ev-1', 'inline')
		expect(bodyTestId('sheet-details-modal')).not.toBeNull()

		document.body.querySelector<HTMLButtonElement>('[data-test="close-evidence-preview"]')?.click()
		await flushPromises()
		expect(document.body.querySelector('[data-test="evidence-preview"]')).toBeNull()
		wrapper.unmount()
	})

	it('reuses the shared Approvals summary with honest unavailable stages', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		clickBody('sheet-details-modal-tab-approvals')
		await flushPromises()

		expect(bodyTestId('sheet-approvals-summary')).not.toBeNull()
		expect(bodyTestId('sheet-approvals-stage-costCenter-unavailable')).not.toBeNull()
		expect(bodyTestId('sheet-approvals-stage-senior-unavailable')).not.toBeNull()
		expect(bodyTestId('sheet-approvals-stage-finance-unavailable')).not.toBeNull()
		wrapper.unmount()
	})

	it('shows counts, aggregate posted amount once, posting count, and completion date in Overview', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		clickBody('sheet-details-modal-tab-overview')
		await flushPromises()

		const overview = bodyTestId('completed-sheet-overview')
		expect(overview?.textContent).toContain('2')
		expect(overview?.textContent).toContain('1')
		expect(document.body.querySelectorAll('[data-testid="completed-sheet-posted-amount"]')).toHaveLength(1)
		expect(bodyTestId('completed-sheet-posted-amount')?.textContent).toContain(formatMoney(detail.postedAmount))
		expect(bodyTestId('completed-sheet-posting-count')?.textContent?.trim()).toBe('1')
		expect(bodyTestId('completed-sheet-completed-at')?.textContent?.trim()).not.toBe('')
		wrapper.unmount()
	})

	it('renders the honest unavailable sheet-level History state', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		clickBody('sheet-details-modal-tab-history')
		await flushPromises()

		expect(bodyTestId('completed-sheet-tab-history-empty')?.textContent?.trim()).toBe(
			t('pettycash', 'reviews.sheetHistory.unavailable')
		)
		wrapper.unmount()
	})

	it('exposes no mutation controls and emits close through the shared modal', async () => {
		financeApi.getCompletedSheet.mockResolvedValue(detail)
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('approve-btn')).toBeNull()
		expect(bodyTestId('reject-btn')).toBeNull()
		expect(bodyTestId('return-for-correction-btn')).toBeNull()
		expect(document.body.querySelector('.review-decide-actions')).toBeNull()

		clickBody('sheet-details-modal-close')
		await flushPromises()

		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(useFinanceStore().completedSheetDetail).toBeNull()
		wrapper.unmount()
	})

	it('shows the shared error state and retries the same read', async () => {
		financeApi.getCompletedSheet.mockRejectedValueOnce(new Error('load failed'))
		financeApi.getCompletedSheet.mockResolvedValueOnce(detail)
		const wrapper = mountDetail()
		await flushPromises()

		expect(bodyTestId('completed-sheet-detail-error')).not.toBeNull()
		clickBody('completed-sheet-retry')
		await flushPromises()

		expect(bodyTestId('completed-sheet-detail-error')).toBeNull()
		expect(bodyTestId('transaction-review-card-tx-1')).not.toBeNull()
		expect(financeApi.getCompletedSheet).toHaveBeenCalledTimes(2)
		wrapper.unmount()
	})
})
