// US3 T039 — TransactionReviewCard: corrected/resubmitted badge + revision chip.
// The indicator is supplementary, independent of the returning reviewer role,
// and never replaces the transaction status.

import { describe, it, expect, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import TransactionReviewCard from '@/components/review/TransactionReviewCard.vue'
import type { TransactionSummary } from '@/types/api'

const cardMessages: Record<string, string> = {
	'reviews.quickReview.card.corrected': 'Corrected / resubmitted',
	'reviews.revisionChip': 'rev {number}'
}

vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) => {
		let msg = cardMessages[text] ?? text
		msg = msg.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))
		return msg
	}),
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
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['name', 'description'],
		template: '<div class="nc-empty-content"><slot /></div>'
	},
	NcIconSvgWrapper: { name: 'NcIconSvgWrapper', props: ['path', 'size'], template: '<span class="nc-icon" />' },
	NcLoadingIcon: { name: 'NcLoadingIcon', props: ['size'], template: '<span class="nc-loading" />' }
}))

vi.mock('@/components/review/ReviewStageMarkers.vue', () => ({
	default: { name: 'ReviewStageMarkers', props: ['decisions', 'test-id-prefix'], template: '<div class="review-stage-markers" data-testid="review-stage-markers"><slot /></div>' }
}))
vi.mock('@/components/review/ReviewDecideActions.vue', () => ({
	default: { name: 'ReviewDecideActions', props: ['kinds', 'allowed-actions', 'busy', 'label', 'test-id-prefix'], emits: ['decide'], template: '<div class="review-decide-actions" data-testid="review-decide-actions"><slot /></div>' }
}))
vi.mock('@/components/review/EvidenceTile.vue', () => ({
	default: { name: 'EvidenceTile', props: ['item', 'class', 'test-id'], template: '<span class="evidence-tile" data-testid="evidence-tile" />' }
}))
vi.mock('@/components/review/CompactIdentifier.vue', () => ({
	default: { name: 'CompactIdentifier', props: ['value', 'class'], template: '<span class="compact-identifier">{{ value }}</span>' }
}))
vi.mock('@/components/review/TransactionInlineDetail.vue', () => ({
	default: { name: 'TransactionInlineDetail', props: ['transaction', 'read-state', 'sheet', 'stage', 'busy'], emits: ['decide', 'preview'], template: '<div class="transaction-inline-detail-stub" data-testid="transaction-inline-detail-stub" />' }
}))
vi.mock('@/components/shared/StatusBadge.vue', () => ({
	default: { name: 'StatusBadge', props: ['status', 'variant', 'label'], template: '<span class="status-badge" data-testid="status-badge">{{ status }}</span>' }
}))

function baseTransaction(overrides: Partial<TransactionSummary> = {}): TransactionSummary {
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
			number: 1,
			expenseDate: '2026-01-10',
			amount: { amountMinor: 50000, currency: 'IRR', minorUnit: 0 },
			description: 'Test transaction',
			costCenter: { id: 'cc-1', code: 'CC1', name: 'Cost Center 1' },
			expenseType: { id: 'et-1', name: 'Office Supplies' },
			createdBy: 'purchaser-1',
			createdAt: '2026-01-10T09:00:00Z',
			active: true
		},
		...overrides
	}
}

describe('TransactionReviewCard corrected indicator (US3 T039)', () => {
	it('does not show the corrected badge for revision 1 (initial submission)', () => {
		const wrapper = mount(TransactionReviewCard, {
			props: { transaction: baseTransaction({ activeRevision: { ...baseTransaction().activeRevision, number: 1 } }) }
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
		// Revision chip renders independently of corrected status
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').text()).toContain('rev 1')
	})

	it('does not show the corrected badge for a high-numbered revision without a supersession link (legacy draft edit)', () => {
		// ADR-008 / Feature 012: revision number > 1 alone is insufficient proof of correction.
		// A legacy draft edit created revision 3 without superseding anything — not corrected.
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					activeRevision: {
						...baseTransaction().activeRevision,
						number: 3
						// no supersedesRevisionId — not a genuine correction
					}
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
	})

	it('shows the corrected badge when isCorrectedAndResubmitted is true', () => {
		// Authoritative server classification: CORRECTED audit event → isCorrectedAndResubmitted=true
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					isCorrectedAndResubmitted: true,
					activeRevision: { ...baseTransaction().activeRevision, number: 3 }
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').text()).toContain('Corrected / resubmitted')
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').text()).toContain('rev 3')
	})

	it('does not show the corrected badge when isCorrectedAndResubmitted is false', () => {
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					isCorrectedAndResubmitted: false,
					activeRevision: { ...baseTransaction().activeRevision, number: 3 }
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').text()).toContain('rev 3')
	})

	it('does not show the corrected badge when isCorrectedAndResubmitted is absent (unknown)', () => {
		// Absent means unknown, not "initial submission" — badge is withheld honestly.
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					activeRevision: { ...baseTransaction().activeRevision, number: 3 }
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
	})

	it('does not show the corrected badge for revision 1 (initial submission)', () => {
		const wrapper = mount(TransactionReviewCard, {
			props: { transaction: baseTransaction({ isCorrectedAndResubmitted: false, activeRevision: { ...baseTransaction().activeRevision, number: 1 } }) }
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
		// Revision chip renders independently of corrected status
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').exists()).toBe(true)
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').text()).toContain('rev 1')
	})

	it('does not show the corrected badge for a high-numbered revision without correction history', () => {
		// ADR-008 / Feature 012: revision number > 1 alone is insufficient proof of correction.
		// A legacy draft edit created revision 3 without a CORRECTED audit event — not corrected.
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					isCorrectedAndResubmitted: false,
					activeRevision: {
						...baseTransaction().activeRevision,
						number: 3
					}
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="transaction-card-corrected-badge"]').exists()).toBe(false)
	})

	it('does not show the corrected badge independently of which reviewer returned the transaction', () => {
		// Corrected status comes from the CORRECTED audit event, not from the returning role.
		const tx = baseTransaction({
			isCorrectedAndResubmitted: false,
			activeRevision: { ...baseTransaction().activeRevision, number: 2 },
			latestDecision: {
				id: 'dec-1',
				stage: 'FINANCE',
				decision: 'RETURN',
				explanation: 'Wrong amount',
				actor: { userId: 'u2', displayName: 'Finance Manager', role: 'FINANCE' },
				decidedAt: '2026-01-14T10:00:00Z'
			}
		})
		const wrapper = mount(TransactionReviewCard, { props: { transaction: tx } })
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
	})

	it('does not replace the existing transaction status badge', () => {
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					isCorrectedAndResubmitted: false,
					activeRevision: { ...baseTransaction().activeRevision, number: 2 }
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-status"]').exists()).toBe(true)
		// Corrected badge is absent when not corrected
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
	})

	it('shows revision number chip without a corrected badge', () => {
		const wrapper = mount(TransactionReviewCard, {
			props: {
				transaction: baseTransaction({
					isCorrectedAndResubmitted: false,
					activeRevision: { ...baseTransaction().activeRevision, number: 2 }
				})
			}
		})
		expect(wrapper.find('[data-testid="transaction-card-revision-chip"]').text()).toContain('rev 2')
		expect(wrapper.find('[data-testid="transaction-card-corrected"]').exists()).toBe(false)
	})
})
