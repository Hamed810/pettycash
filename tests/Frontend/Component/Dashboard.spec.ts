import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createWebHashHistory } from 'vue-router'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { routes } from '@/router'

// `generateOcsUrl` only prefixes the OCS base path; the caller supplies the app route, exactly as
// the real helper does, so the requested URL can be asserted end to end.
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: vi.fn((path: string) => `/ocs/v2.php${path}`),
	imagePath: vi.fn((path: string) => `/apps/pettycash/${path}`),
	appName: 'pettycash',
	appVersion: '1.0.0'
}))

vi.mock('@nextcloud/axios', () => ({
	default: { request: vi.fn(), post: vi.fn() }
}))

// The catalog does not exist yet (T119 owns it), so `t` returns the key. That is what makes an
// assertion about a *label* mean the same thing in any locale, and it is why the fallbacks in the
// components are asserted on their key rather than on an English word.
vi.mock('@nextcloud/l10n', () => ({
	t: vi.fn((app: string, key: string, vars?: Record<string, string>) =>
		vars ? `${key} ${Object.values(vars).join(' ')}` : key),
	n: vi.fn((key: string) => key),
	getLanguage: vi.fn(() => 'fa'),
	isRTL: vi.fn(() => true)
}))

vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled', 'loading', 'type', 'size', 'ariaPressed'],
		template: '<button :type="type" :disabled="disabled" :aria-pressed="ariaPressed"><slot /></button>'
	}
}))

import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import DashboardCard from '@/components/dashboard/DashboardCard.vue'
import DashboardView from '@/views/DashboardView.vue'
import { fetchDashboard } from '@/services/dashboardApi'
import { useAuthStore } from '@/stores/auth'
import { useDashboardStore } from '@/stores/dashboard'
import type { Role } from '@/types/api'
import type { DashboardMetric } from '@/types/dashboard'
import { dashboardMetrics, dashboardNotes, isMoney } from '@/utils/dashboard'

const requestMock = vi.mocked(axios.request)

/** Every source this slice adds or changes, read once so the declaration gates cannot go stale. */
const SOURCES = [
	'src/views/DashboardView.vue',
	'src/components/dashboard/DashboardCard.vue',
	'src/stores/dashboard.ts',
	'src/services/dashboardApi.ts',
	'src/utils/dashboard.ts',
	'src/types/dashboard.ts'
].map((file) => ({ file, source: readFileSync(join(process.cwd(), file), 'utf8') }))

/**
 * The projection as `DashboardController::card()` actually builds it, and not as a convenient guess.
 *
 * The previous fixture was hand-written flat — `{ openSheets: 2, returnedTransactions: 1 }` — while
 * `card()` has always answered `{ userId, figures: {...}, figuresBoundedBy, figuresTruncated }`
 * (`lib/Controller/DashboardController.php:152-164`). A flat fixture is the reason fourteen of
 * Phase 55's seventeen wire-level gaps were invisible to this suite: the test hands the client the
 * shape it wishes the server sent, so the client is never exercised against the shape it receives.
 *
 * These keys and values are the ones the server emits, read off the controller and pinned by
 * `tests/Contract/Controller/DashboardControllerTest.php` (`figures` present, `figuresBoundedBy`
 * exactly 100 on a bounded card, `figuresExact` a bool, `figuresTruncated` a bool, every figure an
 * int). Where a hand-written key such as `queueItems` or `balance` appeared before, the server's own
 * key appears now — `awaitingReview` for the three review queues, and
 * `DashboardQuery::administrativeSummary()`'s three counts for admin.
 *
 * **The `admin` card is the one exact envelope, and the fixture used to get it wrong (T379).** It
 * carried `figuresBoundedBy: 100` beside three `COUNT`s, which is a claim those numbers never had —
 * the same defect as the `totalAccounts: 0` T379 removed, in the form of an invented window. The
 * server now answers `figuresBoundedBy: null` and `figuresExact: true` for it, and this fixture says
 * so. A fixture that disagrees with the controller does not fail loudly; it makes every assertion
 * below test a shape the server stopped sending.
 */
const PROJECTION = {
	purchaser: {
		userId: 'u-1',
		figures: { openSheets: 2, returnedToMe: 1 },
		figuresBoundedBy: 100,
		figuresTruncated: false,
		figuresExact: false
	},
	costCenter: {
		userId: 'u-1',
		figures: { awaitingReview: 7 },
		figuresBoundedBy: 100,
		figuresTruncated: false,
		figuresExact: false
	},
	senior: {
		userId: 'u-1',
		figures: { awaitingReview: 4 },
		figuresBoundedBy: 100,
		figuresTruncated: false,
		figuresExact: false
	},
	finance: {
		userId: 'u-1',
		figures: { awaitingReview: 9 },
		figuresBoundedBy: 100,
		figuresTruncated: true,
		figuresExact: false
	},
	admin: {
		userId: 'u-1',
		figures: { totalSheets: 12, totalTransactions: 34, totalAccounts: 2 },
		figuresBoundedBy: null,
		figuresTruncated: false,
		figuresExact: true
	}
}

function ocsResponse(data: unknown) {
	return { data: { ocs: { meta: { status: 'ok' }, data } } }
}

function setSessionRoles(...roles: Role[]): void {
	useAuthStore().setUser({ userId: 'u-1', displayName: 'کاربر آزمایشی', roles })
}

function requestedUrl(call = 0): string {
	return String(requestMock.mock.calls[call]?.[0]?.url ?? '')
}

function requestedHeaders(call = 0): Record<string, unknown> {
	return (requestMock.mock.calls[call]?.[0]?.headers ?? {}) as Record<string, unknown>
}

async function flushPromises(): Promise<void> {
	await Promise.resolve()
	await Promise.resolve()
	await Promise.resolve()
}

function metric(metrics: DashboardMetric[], key: string): DashboardMetric {
	const found = metrics.find((entry) => entry.key === key)
	if (!found) throw new Error(`no metric named ${key} in ${metrics.map((entry) => entry.key).join(', ')}`)
	return found
}

describe('US7 Role-aware Dashboard — Vue Component Tests', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		// Restated per test: a test that names a label in the catalog overrides this, and
		// `mockClear` keeps an implementation, so the default has to be put back explicitly.
		vi.mocked(t).mockImplementation((_app, key, vars) => (vars ? `${key} ${Object.values(vars).join(' ')}` : key))
		setActivePinia(createPinia())
		requestMock.mockResolvedValue(ocsResponse(PROJECTION))
	})

	describe('dashboardApi service', () => {
		it('reads the contract path and unwraps the OCS envelope', async () => {
			const projection = await fetchDashboard()
			expect(requestedUrl()).toBe('/ocs/v2.php/apps/pettycash/api/v1/dashboard')
			expect(projection).toEqual(PROJECTION)
		})

		it('sends no command identifier for a read (FR-042 has nothing to replay)', async () => {
			await fetchDashboard()
			expect(requestedHeaders()['X-PettyCash-Command-ID']).toBeUndefined()
			expect(requestedHeaders()['OCS-APIRequest']).toBe('true')
		})
	})

	describe('metric derivation', () => {
		it('formats a count with the Persian locale digits', () => {
			expect(metric(dashboardMetrics({ openSheets: 1250 }), 'openSheets')).toEqual({
				key: 'openSheets',
				kind: 'count',
				text: '۱٬۲۵۰'
			})
		})

		it('formats an amount at the currency scale the payload carries, not a fixed divisor', () => {
			const rial = metric(dashboardMetrics({ balance: { amountMinor: 1250000, currency: 'IRR', minorUnit: 0 } }), 'balance')
			expect(rial.kind).toBe('money')
			expect(rial.text).toBe('۱٬۲۵۰٬۰۰۰ IRR')

			const dollars = metric(dashboardMetrics({ balance: { amountMinor: 123456, currency: 'USD', minorUnit: 2 } }), 'balance')
			expect(dollars.text).toBe('۱٬۲۳۴٫۵۶ USD')
		})

		it('reads a bare number as a count so an amount scale is never guessed', () => {
			expect(isMoney(1250000)).toBe(false)
			expect(isMoney({ amountMinor: 100, currency: 'IRR' })).toBe(false)
			expect(isMoney({ amountMinor: 100, currency: 'IRR', minorUnit: 0 })).toBe(true)
		})

		it('keeps a boolean for the catalog to name rather than printing true or false', () => {
			expect(metric(dashboardMetrics({ requiresEvidence: true }), 'requiresEvidence')).toEqual({
				key: 'requiresEvidence',
				kind: 'boolean',
				text: '',
				boolean: true
			})
		})

		it('marks a value the projection did not supply instead of rendering a blank', () => {
			expect(metric(dashboardMetrics({ movements: null }), 'movements').text).toBe('—')
		})

		it('shows a structured value rather than dropping it', () => {
			const raw = metric(dashboardMetrics({ recentActivity: [{ id: 'a' }] }), 'recentActivity')
			expect(raw.kind).toBe('raw')
			expect(raw.text).toBe('[{"id":"a"}]')
		})

		it('keeps the order the projection sent the entries in', () => {
			expect(dashboardMetrics({ queueItems: 1, decisions: 2, balance: { amountMinor: 0, currency: 'IRR', minorUnit: 0 } })
				.map((entry) => entry.key))
				.toEqual(['queueItems', 'decisions', 'balance'])
		})
	})

	describe('dashboard store', () => {
		it('projects the buckets into cards in the contract order', async () => {
			setSessionRoles('PURCHASER', 'COST_CENTER_MANAGER', 'FINANCE')
			const store = useDashboardStore()
			await store.loadDashboard()
			expect(store.cards.map((card) => card.role)).toEqual(['purchaser', 'costCenter', 'finance'])
			expect(store.error).toBeNull()
			expect(store.isEmpty).toBe(false)
		})

		it('leaves out a bucket the session does not hold, without claiming to enforce scope (FR-061)', async () => {
			setSessionRoles('FINANCE')
			const store = useDashboardStore()
			await store.loadDashboard()
			expect(store.cards.map((card) => card.role)).toEqual(['finance'])
			expect(store.buckets.purchaser).toEqual(PROJECTION.purchaser)
		})

		it('presents every role a multi-role user holds', async () => {
			setSessionRoles('SENIOR_MANAGER', 'ADMINISTRATOR')
			const store = useDashboardStore()
			await store.loadDashboard()
			expect(store.sessionCards).toEqual(['senior', 'admin'])
			expect(store.cards.map((card) => card.role)).toEqual(['senior', 'admin'])
		})

		it('does not second-guess the server while the session is unknown', async () => {
			const store = useDashboardStore()
			expect(useAuthStore().isAuthenticated).toBe(false)
			await store.loadDashboard()
			expect(store.cards.map((card) => card.role)).toEqual(['purchaser', 'costCenter', 'senior', 'finance', 'admin'])
		})

		it('ignores a bucket that is not an object instead of rendering it as a card', async () => {
			requestMock.mockResolvedValue(ocsResponse({ finance: 'unavailable' }))
			setSessionRoles('FINANCE')
			const store = useDashboardStore()
			await store.loadDashboard()
			expect(store.cards).toEqual([])
			expect(store.isEmpty).toBe(true)
		})

		it('records a failure and drops the previous cards instead of showing stale counts', async () => {
			setSessionRoles('PURCHASER')
			const store = useDashboardStore()
			await store.loadDashboard()
			expect(store.cards).toHaveLength(1)

			requestMock.mockRejectedValueOnce({
				isAxiosError: true,
				response: { status: 500, data: { ocs: { data: { error: { code: 'SERVER', message: 'dashboard failed' } } } } }
			})
			await expect(store.loadDashboard()).rejects.toThrow('dashboard failed')
			expect(store.error).toBe('dashboard failed')
			expect(store.cards).toEqual([])
			expect(store.loaded).toBe(false)
		})

		it('does not retry a failed read on its own (FR-075)', async () => {
			requestMock.mockRejectedValue({
				isAxiosError: true,
				response: { status: 503, data: { ocs: { data: { error: { code: 'SERVER', message: 'unavailable' } } } } }
			})
			const store = useDashboardStore()
			await expect(store.loadDashboard()).rejects.toThrow('unavailable')
			expect(requestMock).toHaveBeenCalledTimes(1)
		})
	})

	describe('DashboardCard', () => {
		it('names the role and every metric through the catalog, keyed for the test hooks', () => {
			vi.mocked(t).mockImplementation((_app, key) => {
				const catalog: Record<string, string> = {
					'dashboard.role.finance': 'کارهای مالی',
					'dashboard.metric.queueItems': 'موارد صف'
				}
				return catalog[key] ?? key
			})
			const wrapper = mount(DashboardCard, {
				props: { role: 'finance', metrics: dashboardMetrics({ queueItems: 9 }) }
			})
			expect(wrapper.find('h3').text()).toBe('کارهای مالی')
			expect(wrapper.find('dt').text()).toBe('موارد صف')
			expect(wrapper.find('[data-testid="dashboard-value-queueItems"]').text()).toBe('۹')
			expect(wrapper.find('[data-testid="dashboard-metric-queueItems"]').attributes('data-metric-kind')).toBe('count')
		})

		it('keeps the contract key when the catalog does not name it yet (T119 owns the catalog)', () => {
			const wrapper = mount(DashboardCard, {
				props: { role: 'finance', metrics: dashboardMetrics({ queueItems: 9 }) }
			})
			expect(wrapper.find('h3').text()).toBe('finance')
			expect(wrapper.find('dt').text()).toBe('queueItems')
			expect(wrapper.find('[data-testid="dashboard-value-queueItems"]').text()).toBe('۹')
		})

		it('resolves a boolean through the catalog instead of printing it', () => {
			const wrapper = mount(DashboardCard, {
				props: { role: 'admin', metrics: dashboardMetrics({ hasPendingReview: false }) }
			})
			expect(wrapper.find('[data-testid="dashboard-value-hasPendingReview"]').text()).toBe('common.no')
		})

		it('states that a role has nothing to do rather than rendering an empty card', () => {
			const wrapper = mount(DashboardCard, { props: { role: 'senior', metrics: [] } })
			expect(wrapper.find('[data-testid="dashboard-card-empty"]').text()).toBe('dashboard.empty')
			expect(wrapper.find('dl').exists()).toBe(false)
		})

		it('keeps an amount at the scale the projection sent (FR-061 balances)', () => {
			const wrapper = mount(DashboardCard, {
				props: { role: 'purchaser', metrics: dashboardMetrics({ balance: { amountMinor: 45000, currency: 'IRR', minorUnit: 0 } }) }
			})
			expect(wrapper.find('[data-testid="dashboard-value-balance"]').text()).toBe('۴۵٬۰۰۰ IRR')
		})
	})

	/**
	 * T331: the bucket the server actually sends, end to end.
	 *
	 * Everything above this block feeds the client a shape of its own choosing. This block feeds it
	 * `DashboardController::card()`'s, so the assertions below are about what a real instance answers.
	 *
	 * The defect being pinned: `dashboardMetrics()` walked only the *top level* of a bucket, so
	 * `figures` — where every FR-061 figure lives — fell through to the `kind: 'raw'` branch and was
	 * printed as a monospace JSON blob. Each role card then showed four rows: the `userId`, a JSON
	 * object labelled *figures*, the read-window bound `100` dressed as a headline count, and
	 * `figuresTruncated` as yes/no. Not one FR-061 figure was reachable, and the bound was the
	 * largest number on the card.
	 */
	describe('T331 the server-shaped bucket', () => {
		describe('figures are metrics, not a JSON blob', () => {
			it('reads one figure out of `figures` as the count it is', () => {
				const metrics = dashboardMetrics(PROJECTION.purchaser)

				expect(metrics.map((entry) => entry.key)).toEqual(['openSheets', 'returnedToMe'])
				expect(metric(metrics, 'openSheets')).toEqual({
					key: 'openSheets',
					kind: 'count',
					text: '۲'
				})
				expect(metric(metrics, 'returnedToMe').text).toBe('۱')
			})

			it('produces no `raw` metric for any bucket the server builds', () => {
				// `raw` is the "the client has no renderer for this" branch. A single occurrence on a
				// server-shaped bucket means an FR-061 figure is being shown as a blob again.
				for (const [role, bucket] of Object.entries(PROJECTION)) {
					expect(
						dashboardMetrics(bucket).filter((entry) => entry.kind === 'raw'),
						`the ${role} card fell through to a raw metric`
					).toEqual([])
				}
			})

			it('covers every FR-061 figure the server sends for every role', () => {
				for (const [role, bucket] of Object.entries(PROJECTION)) {
					const figures = bucket.figures as Record<string, number>
					expect(dashboardMetrics(bucket).map((entry) => entry.key), role).toEqual(Object.keys(figures))
				}
			})

			it('keeps a value nested inside `figures` renderable rather than flattening blindly', () => {
				// The server sends integers under `figures` (pinned by `testFiguresAreIntegers`), so a
				// money value there is not something it does today. It is asserted anyway because
				// "flatten one level" must not mean "coerce whatever is one level down into a count":
				// an amount that lost its currency would print 100 times too small.
				const metrics = dashboardMetrics({ figures: { balance: { amountMinor: 1250000, currency: 'IRR', minorUnit: 0 } } })
				expect(metric(metrics, 'balance').kind).toBe('money')
			})

			it('does not treat `figures` as a figure when it is not a record', () => {
				// A bucket whose `figures` is a scalar is not a shape this server emits; it must not
				// silently become an empty list of metrics either, so the value stays visible.
				expect(metric(dashboardMetrics({ figures: 3 }), 'figures').kind).toBe('count')
			})
		})

		describe('the envelope is stated, and is not a figure', () => {
			it('keeps the bound and the truncation flag out of the headline figures', () => {
				// "A bound is a caveat, not a figure, and it must not be the largest number on the
				// card." `figuresBoundedBy` is 100 on every card; as a `count` it outranked every real
				// figure a user could have.
				const keys = dashboardMetrics(PROJECTION.senior).map((entry) => entry.key)
				expect(keys).toEqual(['awaitingReview'])
				expect(keys).not.toContain('figuresBoundedBy')
				expect(keys).not.toContain('figuresTruncated')
				expect(keys).not.toContain('userId')
			})

			it('states the identity and the bound as notes', () => {
				expect(dashboardNotes(PROJECTION.purchaser).map((note) => note.key))
					.toEqual(['userId', 'figuresBoundedBy', 'figuresTruncated', 'figuresExact'])
			})

			it('states an exact card as exact, and does not invent a bound for it', () => {
				// The admin card's three figures are COUNTs (T379). `figuresBoundedBy` is `null` there
				// because a COUNT has no window, and `figuresExact: true` is the note that says so.
				// Both halves are asserted: a client that printed a bound beside these numbers would be
				// asserting a limit they never had.
				expect(metric(dashboardNotes(PROJECTION.admin), 'figuresExact')).toEqual({
					key: 'figuresExact',
					kind: 'boolean',
					text: '',
					boolean: true
				})
				expect(metric(dashboardNotes(PROJECTION.admin), 'figuresBoundedBy')?.text).not.toContain('۱۰۰')
			})

			it('keeps `figuresExact` out of the headline figures on a bounded card too', () => {
				// It is an envelope key whatever its value, so a card must not promote the flag to a
				// metric simply because this card happens to answer `false`.
				const keys = dashboardMetrics(PROJECTION.senior).map((entry) => entry.key)
				expect(keys).not.toContain('figuresExact')
			})

			it('resolves the truncation flag through the catalog instead of printing true or false', () => {
				expect(metric(dashboardNotes(PROJECTION.finance), 'figuresTruncated')).toEqual({
					key: 'figuresTruncated',
					kind: 'boolean',
					text: '',
					boolean: true
				})
			})

			it('formats the bound as a number but presents it as a caveat', () => {
				expect(metric(dashboardNotes(PROJECTION.purchaser), 'figuresBoundedBy')).toEqual({
					key: 'figuresBoundedBy',
					kind: 'count',
					text: '۱۰۰'
				})
			})

			it('reads a bucket with no envelope at all as having no notes', () => {
				expect(dashboardNotes({ openSheets: 2 })).toEqual([])
				expect(dashboardNotes(undefined)).toEqual([])
			})
		})

		describe('DashboardCard renders the server shape', () => {
			function mountCard(bucket: unknown) {
				return mount(DashboardCard, {
					props: {
						role: 'purchaser',
						metrics: dashboardMetrics(bucket as Record<string, unknown>),
						notes: dashboardNotes(bucket as Record<string, unknown>)
					}
				})
			}

			it('draws one labelled, translated row per FR-061 figure', () => {
				vi.mocked(t).mockImplementation((_app, key) => {
					const catalog: Record<string, string> = {
						'dashboard.role.purchaser': 'کارهای خریدار',
						'dashboard.metric.openSheets': 'برگه‌های باز',
						'dashboard.metric.returnedToMe': 'بازگشتی به من'
					}
					return catalog[key] ?? key
				})

				const wrapper = mountCard(PROJECTION.purchaser)

				expect(wrapper.find('h3').text()).toBe('کارهای خریدار')
				expect(wrapper.findAll('dt').map((label) => label.text())).toEqual(['برگه‌های باز', 'بازگشتی به من'])
				expect(wrapper.find('[data-testid="dashboard-value-openSheets"]').text()).toBe('۲')
				expect(wrapper.find('[data-testid="dashboard-value-returnedToMe"]').text()).toBe('۱')
			})

			it('draws no raw row and no `figures` row, whatever the catalog says', () => {
				const wrapper = mountCard(PROJECTION.admin)

				expect(wrapper.find('[data-metric-kind="raw"]').exists()).toBe(false)
				expect(wrapper.find('[data-testid="dashboard-metric-figures"]').exists()).toBe(false)
				expect(wrapper.findAll('dt').map((label) => label.text()))
					.toEqual(['totalSheets', 'totalTransactions', 'totalAccounts'])
			})

			it('renders the envelope apart from the figures, so the bound is not a headline number', () => {
				const wrapper = mountCard(PROJECTION.senior)

				// The bound is 100 and the only figure is 4. If both sat in the same list the bound
				// would be the largest number on the card, which is what the requirement forbids.
				expect(wrapper.find('[data-testid="dashboard-notes"]').exists()).toBe(true)
				expect(wrapper.findAll('[data-testid^="dashboard-note-"]').map((note) => note.attributes('data-testid')))
					.toEqual([
						'dashboard-note-userId',
						'dashboard-note-figuresBoundedBy',
						'dashboard-note-figuresTruncated',
						'dashboard-note-figuresExact'
					])
				expect(wrapper.find('[data-testid="dashboard-note-figuresBoundedBy"]').text()).toContain('۱۰۰')
				expect(wrapper.find('[data-testid="dashboard-metric-figuresBoundedBy"]').exists()).toBe(false)
			})

			it('draws no bound beside an exact card, so no window is implied where none exists', () => {
				// The admin card renders three COUNTs. A `100` beside them would be a limit those
				// numbers never had, so the rendered envelope must carry the exactness flag and the
				// bound must not print a number at all.
				const wrapper = mountCard(PROJECTION.admin)

				expect(wrapper.find('[data-testid="dashboard-note-figuresExact"]').exists()).toBe(true)
				expect(wrapper.find('[data-testid="dashboard-note-figuresBoundedBy"]').text()).not.toContain('۱۰۰')
			})

			it('states that a role has nothing to do once the envelope stops counting as content', () => {
				// The empty state was unreachable: `userId` alone satisfied `metrics.length > 0` on
				// every card the server ever sends, so a role with no figure could never say so.
				const wrapper = mountCard({
					userId: 'u-1',
					figures: {},
					figuresBoundedBy: 100,
					figuresTruncated: false
				})

				expect(wrapper.find('[data-testid="dashboard-card-empty"]').text()).toBe('dashboard.empty')
				expect(wrapper.find('dl.dashboard-card__metrics').exists()).toBe(false)
			})
		})

		describe('the store carries both halves', () => {
			it('separates figures from notes for every bucket the projection sent', async () => {
				setSessionRoles('PURCHASER', 'ADMINISTRATOR')
				const store = useDashboardStore()
				await store.loadDashboard()

				expect(store.cards.map((card) => [card.role, card.metrics.map((e) => e.key)])).toEqual([
					['purchaser', ['openSheets', 'returnedToMe']],
					['admin', ['totalSheets', 'totalTransactions', 'totalAccounts']]
				])
				// Asserted per card against the envelope it was actually sent, not against a fixed
				// count. `3` was every card's answer while `figuresExact` did not exist; a constant
				// here would have kept passing while the two cards genuinely differ — the purchaser's
				// figures are a window, the administrator's are COUNTs (T379).
				expect(store.cards.map((card) => [
					card.role,
					card.notes.map((note) => note.key)
				])).toEqual([
					['purchaser', ['userId', 'figuresBoundedBy', 'figuresTruncated', 'figuresExact']],
					['admin', ['userId', 'figuresBoundedBy', 'figuresTruncated', 'figuresExact']]
				])
			})

			it('reports a role whose figures are empty as having nothing to show', async () => {
				requestMock.mockResolvedValue(ocsResponse({
					senior: { userId: 'u-1', figures: {}, figuresBoundedBy: 100, figuresTruncated: false }
				}))
				setSessionRoles('SENIOR_MANAGER')
				const store = useDashboardStore()
				await store.loadDashboard()

				// The card is still rendered — the role is held — but it carries no figure, so the
				// empty state is reachable and `hasMetrics` stops being satisfied by the `userId` row.
				expect(store.cards.map((card) => card.role)).toEqual(['senior'])
				expect(store.hasMetrics).toBe(false)
				expect(store.isEmpty).toBe(false)
			})
		})
	})

	describe('DashboardView', () => {
		function mountView() {
			const pinia = createPinia()
			setActivePinia(pinia)
			return mount(DashboardView, { global: { plugins: [pinia] } })
		}

		/**
		 * T023: the dashboard's action links reuse `visibleEntries`, so the view needs the real
		 * `RouterLink` machinery to prove each role gets the entries the table promises. The route
		 * components are inert because the view is mounted directly; only the names and hrefs matter.
		 */
		afterEach(() => document.getElementById('pettycash-app')?.remove())

		async function mountWithSession(roles: Role[], canAdminister: boolean, platformAdmin = canAdminister) {
			document.getElementById('pettycash-app')?.remove()
			const hostMount = document.createElement('div')
			hostMount.id = 'pettycash-app'
			hostMount.dataset.nativeSettingsUrl = platformAdmin ? '/settings/admin/pettycash' : ''
			document.body.append(hostMount)
			const pinia = createPinia()
			setActivePinia(pinia)
			useAuthStore().setUser({ userId: 'u-1', displayName: 'کاربر آزمایشی', roles })
			useAuthStore().setCapabilities({ canAdminister })
			const router = createRouter({
				history: createWebHashHistory(),
				routes: routes.map(({ path, name, props }) => ({
					path,
					name,
					props,
					component: { template: '<div />' }
				}))
			})
			await router.push('/')
			await router.isReady()
			const wrapper = mount(DashboardView, { global: { plugins: [pinia, router] } })
			await flushPromises()
			return wrapper
		}

		it('offers the purchaser one-click sheets, returns, accounts, and reports', async () => {
			const wrapper = await mountWithSession(['PURCHASER'], false)
			const links = wrapper.findAll('[data-testid^="dashboard-link-"]')

			expect(links.map((link) => link.attributes('data-testid'))).toEqual([
				'dashboard-link-sheets',
				'dashboard-link-accounts',
				'dashboard-link-reports',
				'dashboard-link-personal-settings'
			])
			expect(wrapper.find('[data-testid="dashboard-link-review-queue-finance"]').exists()).toBe(false)
		})

		it('offers each reviewer only the queue in their role scope', async () => {
			const wrapper = await mountWithSession(['PURCHASER', 'SENIOR_MANAGER'], false)

			expect(wrapper.find('[data-testid="dashboard-link-review-queue-senior"]').exists()).toBe(true)
			expect(wrapper.find('[data-testid="dashboard-link-review-queue-cost-center"]').exists()).toBe(false)
			expect(wrapper.find('[data-testid="dashboard-link-review-queue-finance"]').exists()).toBe(false)
		})

		it('offers administration only when the session can administer', async () => {
			const administrator = await mountWithSession(['PURCHASER', 'ADMINISTRATOR'], true)
			expect(administrator.find('[data-testid="dashboard-link-admin-configuration"]').exists()).toBe(true)
			expect(administrator.find('[data-testid="dashboard-link-admin-funding"]').exists()).toBe(true)
			expect(administrator.find('[data-testid="dashboard-link-review-queue-finance"]').exists()).toBe(false)

			const internalAdministrator = await mountWithSession(['PURCHASER', 'ADMINISTRATOR'], true, false)
			expect(internalAdministrator.find('[data-testid="dashboard-link-admin-configuration"]').exists()).toBe(false)
			expect(internalAdministrator.find('[data-testid="dashboard-link-admin-funding"]').exists()).toBe(true)

			const nonAdministrator = await mountWithSession(['PURCHASER', 'ADMINISTRATOR'], false)
			expect(nonAdministrator.find('[data-testid="dashboard-link-admin-configuration"]').exists()).toBe(false)
			expect(nonAdministrator.find('[data-testid="dashboard-link-admin-funding"]').exists()).toBe(false)
		})

		it('shows the loading state until the projection answers', async () => {
			let resolve: (value: unknown) => void = () => undefined
			requestMock.mockReturnValue(new Promise((r) => { resolve = r }))

			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.find('[data-testid="dashboard-loading"]').exists()).toBe(true)
			expect(wrapper.find('[data-testid="dashboard-card-purchaser"]').exists()).toBe(false)

			resolve(ocsResponse(PROJECTION))
			await flushPromises()
			expect(wrapper.find('[data-testid="dashboard-loading"]').exists()).toBe(false)
			expect(wrapper.find('[data-testid="dashboard-card-purchaser"]').exists()).toBe(true)
		})

it('renders one card per bucket the projection sent', async () => {
		const wrapper = mountView()
		await flushPromises()
		expect(requestedUrl()).toContain('/dashboard')
		const cards = wrapper.findAll('[data-testid^="dashboard-card-"]')
		expect(cards.map((card) => card.attributes('data-testid'))).toEqual([
			'dashboard-card-purchaser',
			'dashboard-card-costCenter',
			'dashboard-card-senior',
			'dashboard-card-finance',
			'dashboard-card-admin'
		])
		expect(wrapper.find('[data-testid="dashboard-value-awaitingReview"]').text()).toBe('۷')
	})

		it('presents the empty state when the projection carries no bucket', async () => {
			requestMock.mockResolvedValue(ocsResponse({}))
			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.find('[data-testid="dashboard-empty"]').exists()).toBe(true)
			expect(wrapper.find('[data-testid="dashboard-error"]').exists()).toBe(false)
		})

		it('shows the failure with a retry the user must trigger (FR-075)', async () => {
			requestMock.mockRejectedValue({
				isAxiosError: true,
				response: { status: 500, data: { ocs: { data: { error: { code: 'SERVER', message: 'no projection' } } } } }
			})
			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.find('[data-testid="dashboard-error"]').text()).toContain('no projection')
			expect(requestMock).toHaveBeenCalledTimes(1)

			requestMock.mockResolvedValue(ocsResponse(PROJECTION))
			await wrapper.find('[data-testid="dashboard-retry"]').trigger('click')
			await flushPromises()
			expect(requestMock).toHaveBeenCalledTimes(2)
			expect(wrapper.find('[data-testid="dashboard-error"]').exists()).toBe(false)
			expect(wrapper.find('[data-testid="dashboard-card-purchaser"]').exists()).toBe(true)
		})

		it('renders the scope notice and subtitle from the catalog', async () => {
			const wrapper = mountView()
			await flushPromises()

			expect(wrapper.find('[data-testid="dashboard-scope-note"]').text()).toContain('dashboard.scopeNotice')
			expect(wrapper.find('.dashboard__subtitle').text()).toBe('dashboard.subtitle')
		})
	})

	/**
	 * FR-071 and FR-072, checked where they are written.
	 *
	 * jsdom has no layout engine and no font metrics: a horizontal overflow at 390px, a rendered
	 * glyph size, and a contrast ratio over the *rendered* theme cannot be decided here, and the
	 * browser matrix (T122) and the manual matrix (T123) own those. What can be decided is that the
	 * declarations do not themselves break the requirement — the direction is right, a mobile
	 * breakpoint reaches 390px, nothing forces the viewport wider than 390px, no text size falls
	 * under the 12pt floor, and every text colour this slice declares with a fallback pair meets WCAG
	 * AA against the background it sits on. The same substitutes T283 and T286 adopted.
	 */
	describe('FR-071/FR-072 declaration gates', () => {
		it('reads the declarations it intends to check', () => {
			const scoped = SOURCES.filter((entry) => entry.source.includes('<style'))
			expect(scoped.length).toBeGreaterThan(0)
		})

		it('derives the direction from the running language on every rendered surface', () => {
			// UI-PUR-001: the dashboard used to pin `dir="rtl"` in the view and in its card. The view now
			// declares the shared value and the card inherits it, so the page follows the language while
			// staying a single direction for its whole subtree.
			for (const { file, source } of SOURCES.filter((entry) => entry.file.endsWith('DashboardView.vue'))) {
				expect(source, `${file} must declare the shared direction`).toContain(':dir="direction"')
			}
			for (const { file, source } of SOURCES.filter((entry) => entry.file.endsWith('.vue'))) {
				expect(source, `${file} must not hardcode a direction`).not.toContain('dir="rtl"')
			}
		})

		it('declares a mobile breakpoint that reaches the 390px viewport on the page surface', () => {
			// The requirement is a property of the page, not of every component: a card that reflows
			// on a wrapping flex row needs no breakpoint of its own, and requiring one would push an
			// empty media query into every file. The view is the surface the viewport applies to.
			for (const { file, source } of SOURCES.filter((entry) => entry.file.endsWith('DashboardView.vue'))) {
				const breakpoints = [...source.matchAll(/(?:max-width|width\s*<=)\s*:?\s*(\d+)px/g)].map((m) => Number(m[1]))
				expect(breakpoints.length, `${file} declares no mobile breakpoint`).toBeGreaterThan(0)
				expect(Math.max(...breakpoints), `${file} breakpoint never reaches 390px`).toBeGreaterThanOrEqual(390)
			}
		})

		it('declares no fixed or minimum width that would force a 390px viewport to scroll sideways', () => {
			for (const { file, source } of SOURCES) {
				const widths = [...source.matchAll(/(?:^|[;{\s])(?:min-)?(?:width|inline-size)\s*:\s*([\d.]+)(px|rem)/g)]
				for (const [, value, unit] of widths) {
					const px = unit === 'rem' ? Number(value) * 16 : Number(value)
					expect(px, `${file} declares width: ${value}${unit}`).toBeLessThanOrEqual(390)
				}
			}
		})

		it('declares no text size below the 12pt (16px) floor', () => {
			for (const { file, source } of SOURCES) {
				const sizes = [...source.matchAll(/font-size\s*:\s*([\d.]+)(px|rem)/g)]
				for (const [, value, unit] of sizes) {
					const px = unit === 'rem' ? Number(value) * 16 : Number(value)
					expect(px, `${file} declares font-size: ${value}${unit}`).toBeGreaterThanOrEqual(16)
				}
			}
		})

		it('keeps a status readable as text and not by colour alone', () => {
			// WCAG 1.4.1: the card states its role in a heading and every metric keeps a text label, so
			// removing every colour from these components loses no information.
			const wrapper = mount(DashboardCard, {
				props: { role: 'finance', metrics: dashboardMetrics({ queueItems: 9, balance: { amountMinor: 5, currency: 'IRR', minorUnit: 0 } }) }
			})
			expect(wrapper.find('h3').text()).not.toBe('')
			expect(wrapper.findAll('dt').map((label) => label.text())).toEqual(['queueItems', 'balance'])
			expect(wrapper.attributes('aria-labelledby')).toBe('dashboard-card-title-finance')
		})
	})

	describe('WCAG AA contrast of the declared colour fallbacks', () => {
		/**
		 * WCAG 2.x relative luminance and contrast ratio, over the hex fallbacks the components
		 * declare behind the Nextcloud theme variables. The theme variable is what a real instance
		 * renders; the fallback is what renders when the variable is absent, so the fallback is what
		 * has to pass on its own.
		 */
		function luminance(hex: string): number {
			const channel = (value: number) => {
				const srgb = value / 255
				return srgb <= 0.03928 ? srgb / 12.92 : ((srgb + 0.055) / 1.055) ** 2.4
			}
			// Stylelint's `color-hex-length` shortens `#aabbcc` to `#abc`, so both spellings are read
			// and the short one is expanded before it is measured.
			const full = /^#[0-9a-f]{3}$/i.test(hex)
				? `#${(hex[1] ?? '')}${(hex[1] ?? '')}${(hex[2] ?? '')}${(hex[2] ?? '')}${(hex[3] ?? '')}${(hex[3] ?? '')}`
				: hex
			const parts = [1, 3, 5].map((offset) => channel(Number.parseInt(full.slice(offset, offset + 2), 16) || 0))
			return 0.2126 * (parts[0] ?? 0) + 0.7152 * (parts[1] ?? 0) + 0.0722 * (parts[2] ?? 0)
		}

		function contrast(foreground: string, background: string): number {
			const a = luminance(foreground)
			const b = luminance(background)
			return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
		}
		it('rejects a pair it should reject, so the check is not vacuous', () => {
			expect(contrast('#cccccc', '#ffffff')).toBeLessThan(4.5)
		})

		/**
		 * Every text colour the new components declare, paired with the background it actually sits
		 * on: the rule's own `background-color` when it declares one, otherwise the surface the rule
		 * renders inside.
		 *
		 * The pairs are read out of the sources rather than restated here. A gate that lists the
		 * colours it expects proves only that the literals in the test still hold — changing a label
		 * to an AA-failing grey in the component would leave it green, which is the same
		 * "asserting something the source never promised" defect T286 catalogued.
		 */
		it('meets AA for every text colour the new components declare', () => {
			const surfaces = SOURCES.filter((entry) => entry.file.endsWith('.vue'))
			expect(surfaces.length, 'no rendered surface to check').toBeGreaterThan(0)

			const violations: string[] = []
			let checked = 0

			for (const { file, source } of surfaces) {
				const surface = /background-color\s*:\s*var\([^,]+,\s*(#[0-9a-f]{3,6})\)/i.exec(source)?.[1] ?? '#ffffff'
				for (const match of source.matchAll(/\{([^{}]*)\}/g)) {
					const body = match[1] ?? ''
					const foreground = /(?:^|[;{\s])color\s*:\s*var\([^,]+,\s*(#[0-9a-f]{3,6})\)/i.exec(body)?.[1]
					if (!foreground) continue
					const background = /background(?:-color)?\s*:\s*var\([^,]+,\s*(#[0-9a-f]{3,6})\)/i.exec(body)?.[1] ?? surface
					checked += 1
					const ratio = contrast(foreground, background)
					if (ratio < 4.5) {
						violations.push(`${file}: ${foreground} on ${background} = ${ratio.toFixed(2)}:1`)
					}
				}
			}

			expect(checked, 'no declared text colour was checked').toBeGreaterThan(0)
			expect(violations).toEqual([])
		})
	})
})
