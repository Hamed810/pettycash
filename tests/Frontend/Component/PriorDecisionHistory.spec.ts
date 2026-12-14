// US3 T034 — PriorDecisionHistory regression: effective-vs-historical tri-state,
// historical decisions render read-only as history, never as effective decisions.

import { describe, it, expect, vi, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import PriorDecisionHistory from '@/components/review/PriorDecisionHistory.vue'
import type { Decision } from '@/types/api'

vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((_app: string, text: string, params?: Record<string, string | number>) => {
		const stageMap: Record<string, string> = {
			'reviews.stage.cost_center': 'Cost center',
			'reviews.stage.senior': 'Senior',
			'reviews.stage.finance': 'Finance',
			'roles.cost_center_manager': 'COST_CENTER_MANAGER',
			'roles.senior_manager': 'SENIOR_MANAGER',
			'roles.finance': 'FINANCE'
		}
		if (text in stageMap) return stageMap[text]
		return text.replace(/\{(\w+)\}/g, (_match, key: string) => String(params?.[key] ?? `{${key}}`))
	}),
	n: vi.fn((_app: string, text: string) => text),
	getLanguage: vi.fn(() => 'en'),
	isRTL: vi.fn(() => false),
	imagePath: vi.fn((path: string) => `/apps/pettycash/${path}`)
}))

vi.mock('@nextcloud/vue/components/NcEmptyContent', () => ({
	default: {
		name: 'NcEmptyContent',
		props: ['name', 'description'],
		template: '<div class="nc-empty-content"><span data-testid="empty-name">{{ name }}</span><span data-testid="empty-desc">{{ description }}</span></div>'
	}
}))
vi.mock('@nextcloud/vue/components/NcChip', () => ({
	default: { name: 'NcChip', props: ['variant', 'text'], template: '<span class="nc-chip">{{ text }}</span>' }
}))

vi.mock('@nextcloud/vue', () => ({
	NcChip: {
		name: 'NcChip',
		props: ['variant', 'text'],
		template: '<span class="nc-chip" :class="variant">{{ text }}</span>'
	},
	NcEmptyContent: {
		name: 'NcEmptyContent',
		props: ['name', 'description'],
		template: '<div class="nc-empty-content"><span data-testid="empty-name">{{ name }}</span><span data-testid="empty-desc">{{ description }}</span></div>'
	}
}))

function baseDecision(overrides: Partial<Decision> = {}): Decision {
	return {
		id: 'dec-1',
		stage: 'COST_CENTER',
		decision: 'APPROVE',
		explanation: 'Looks good',
		actor: { userId: 'u1', displayName: 'Reviewer One', role: 'COST_CENTER_MANAGER' },
		decidedAt: '2026-01-15T10:00:00Z',
		...overrides
	}
}

afterEach(() => {
	document.body.innerHTML = ''
})

describe('PriorDecisionHistory (US3 T034)', () => {
	it('renders "No decision yet" when decisions is empty and emptyText is provided', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: { decisions: [], emptyText: 'No decision yet' }
		})
		expect(wrapper.find('[data-testid="prior-decision-history-empty"]').text()).toBe('No decision yet')
		expect(wrapper.find('[data-testid="decision-history-list"]').exists()).toBe(false)
	})

	it('renders NcEmptyContent when decisions is empty and no emptyText', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: { decisions: [], emptyText: null }
		})
		expect(wrapper.find('.nc-empty-content').exists()).toBe(true)
		expect(wrapper.find('[data-testid="prior-decision-history-empty"]').exists()).toBe(false)
	})

	it('renders each decision as read-only history', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: {
				decisions: [
					baseDecision({ stage: 'COST_CENTER', decision: 'APPROVE' }),
					baseDecision({ id: 'dec-2', stage: 'SENIOR', decision: 'RETURN', explanation: 'Needs receipt' })
				]
			}
		})
		const items = wrapper.findAll('[data-testid^="decision-item-"]')
		expect(items).toHaveLength(2)
		const first = items[0]!
		const second = items[1]!
		// First decision: APPROVE at Cost Center
		expect(first.find('[data-testid="decision-type"]').text()).toContain('approve')
		expect(first.find('[data-testid="decision-stage"]').text()).toContain('Cost center')
		// Second decision: RETURN at Senior
		expect(second.find('[data-testid="decision-type"]').text()).toContain('return')
		expect(second.find('[data-testid="decision-stage"]').text()).toContain('Senior')
		// Actor and time present
		expect(first.text()).toContain('Reviewer One')
		expect(first.text()).toContain('COST_CENTER_MANAGER')
		expect(first.text()).toContain('2026/01/15')
		// Explanation present
		expect(first.text()).toContain('Looks good')
		expect(second.text()).toContain('Needs receipt')
	})

	it('renders advisory badge for Cost Center decisions when currentStage is Senior', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: {
				decisions: [baseDecision({ stage: 'COST_CENTER', decision: 'APPROVE' })],
				currentStage: 'SENIOR'
			}
		})
		expect(wrapper.find('[data-testid="advisory-badge"]').exists()).toBe(true)
	})

	it('does not render advisory badge when currentStage is not Senior', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: {
				decisions: [baseDecision({ stage: 'COST_CENTER', decision: 'APPROVE' })],
				currentStage: 'COST_CENTER'
			}
		})
		expect(wrapper.find('[data-testid="advisory-badge"]').exists()).toBe(false)
	})

	it('compact variant renders decision-lead rows without per-item stage chip', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: {
				decisions: [baseDecision()],
				variant: 'compact'
			}
		})
		expect(wrapper.classes()).toContain('prior-decision-history--compact')
		// Compact: decision type leads, no stage chip
		expect(wrapper.find('[data-testid="decision-stage"]').exists()).toBe(false)
		expect(wrapper.find('[data-testid="decision-type"]').exists()).toBe(true)
	})

	it('uses custom heading when provided', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: { decisions: [], heading: 'Custom History Heading' }
		})
		expect(wrapper.find('.prior-decision-history__title').text()).toBe('Custom History Heading')
	})

	it('renders no mutation controls — historical decisions are read-only', () => {
		const wrapper = mount(PriorDecisionHistory, {
			props: { decisions: [baseDecision()] }
		})
		// No buttons, no inputs, no editable fields — purely presentational
		expect(wrapper.findAll('button')).toHaveLength(0)
		expect(wrapper.findAll('input')).toHaveLength(0)
		expect(wrapper.findAll('select')).toHaveLength(0)
	})
})
