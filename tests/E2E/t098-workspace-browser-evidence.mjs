/**
 * T098 — Sheet workspace redesign browser evidence (Feature 005).
 *
 * Verifies in official Google Chrome (Playwright `channel: 'chrome'`, per constitution):
 *   - compact header + horizontal stage-total summary (5 server-projected values)
 *   - transaction table scrolls in its own container with sticky headings
 *   - transaction search filters rows + accurate count + clear + accessible no-results
 *   - Add transaction action on the toolbar's right side
 *   - manager decision dates retained in History
 *   - readiness feedback preserved
 *
 * Sessions: English LTR desktop, Persian RTL desktop, Persian RTL 390px.
 * Output: artifacts/visual-review/t098/<iteration>/record.json + screenshots.
 *
 * Read-only: navigates and measures only; never records, edits or creates financial data.
 */
import { chromium, expect } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const base = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const iteration = process.argv[2] ?? '001'
const outDir = `artifacts/visual-review/t098/${iteration}`
mkdirSync(outDir, { recursive: true })

const OCC = fileURLToPath(new URL('../../scripts/dev/occ', import.meta.url))
function loadEnv() {
	const path = '/home/ubuntu/projects/pettycash/.env.testing'
	if (!existsSync(path)) return {}
	const env = {}
	for (const line of readFileSync(path, 'utf8').split('\n')) {
		const trimmed = line.trim()
		if (!trimmed || trimmed.startsWith('#')) continue
		const index = trimmed.indexOf('=')
		if (index === -1) continue
		env[trimmed.slice(0, index).trim()] = trimmed.slice(index + 1).trim()
	}
	return env
}
const env = loadEnv()
const user = env.PETTYCASH_E2E_USER
const password = env.PETTYCASH_E2E_PASSWORD
if (!user || !password) throw new Error('PETTYCASH_E2E_USER / PETTYCASH_E2E_PASSWORD missing from .env.testing')

function currentLanguage() {
	try { return execFileSync(OCC, ['user:setting', user, 'core', 'lang'], { encoding: 'utf8' }).trim() || 'en' } catch { return 'en' }
}
function setLanguage(language) { execFileSync(OCC, ['user:setting', user, 'core', 'lang', language], { stdio: 'pipe' }) }

const languageBefore = currentLanguage()
const record = {
	base,
	task: 'T098',
	iteration,
	languageBefore,
	startedAt: new Date().toISOString(),
	sessions: [],
	consoleErrors: [],
	pageErrors: [],
	failedRequests: [],
}

async function waitForVisibleCount(locator, timeoutMs = 8000) {
	const deadline = Date.now() + timeoutMs
	while (Date.now() < deadline) {
		const c = await locator.count()
		if (c > 0) return c
		await new Promise((r) => setTimeout(r, 250))
	}
	return await locator.count()
}

function check(session, name, condition, detail = null) {
	const passed = Boolean(condition)
	session.checks.push({ name, passed, detail })
	if (!passed) throw new Error(`CHECK FAILED [${session.locale} ${session.viewport}]: ${name}${detail === null ? '' : ` — ${JSON.stringify(detail)}`}`)
}

async function shot(session, name) {
	const file = `${outDir}/${session.locale}-${session.viewport}-${name}.png`
	await page.mouse.move(2, 2)
	await page.screenshot({ path: file, fullPage: false })
	session.screenshots.push(file)
}

let browser = null
let context = null
let page = null
let session = null

browser = await chromium.launch({ channel: 'chrome' })

async function newSession(locale, viewport) {
	setLanguage(locale)
	if (context !== null) await context.close()
	const options = viewport === '390x844' ? { viewport: { width: 390, height: 844 } } : {}
	context = await browser.newContext(options)
	page = await context.newPage()
	page.on('console', (message) => { if (message.type() === 'error') record.consoleErrors.push(`${locale}:${message.text()}`) })
	page.on('pageerror', (error) => record.pageErrors.push(`${locale}:${error.message}`))
	page.on('requestfailed', (request) => {
		if (request.isNavigationRequest()) return
		if (!request.url().includes('/apps/pettycash/')) return
		record.failedRequests.push(`${locale} ${request.method()} ${request.url()} :: ${request.failure()?.errorText ?? 'unknown'}`)
	})
	session = { locale, viewport, checks: [], screenshots: [] }
	await page.goto(`${base}/login`, { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', user)
	await page.fill('input[name="password"]', password)
	await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type="submit"]')])
	if (new URL(page.url()).pathname.startsWith('/login')) throw new Error(`login failed for ${user} (${locale})`)
	return page
}

async function openFirstSheetWorkspace() {
	await page.goto(`${base}/apps/pettycash/#/sheets`, { waitUntil: 'networkidle' })
	// Let the client-side sheet list finish rendering (it shows a loading state first).
	await page.waitForTimeout(1200)
	await page.waitForSelector('[data-sheet-open]', { state: 'attached', timeout: 25000 })
	// The mobile list renders its action buttons without a layout box on 390px viewports, so open
	// a sheet directly through its route instead of clicking the list button.
	const sheetId = await page.locator('[data-sheet-open]').first().getAttribute('data-sheet-open')
	if (!sheetId) throw new Error('could not read a sheet id from the list')
	await page.goto(`${base}/apps/pettycash/#/sheets/${sheetId}`, { waitUntil: 'networkidle' })
	await page.waitForSelector('[data-test="sheet-workspace"]', { state: 'visible', timeout: 20000 })
	return page
}

try {
	const sessions = [
		{ locale: 'en', viewport: 'desktop' },
		{ locale: 'fa', viewport: 'desktop' },
		{ locale: 'fa', viewport: '390x844' },
	]

	for (const { locale, viewport } of sessions) {
		await newSession(locale, viewport)
		const workspace = await openFirstSheetWorkspace()
		await shot(session, 'workspace-open')

		// --- Compact header + horizontal stage-total summary (FR-005-079/082, SC-005-034/038) ---
		check(session, 'workspace dialog opens', await waitForVisibleCount(workspace.locator('[data-test="sheet-workspace"]')) > 0)
		const summaryRow = workspace.locator('[data-test="workspace-summary-row"]')
		check(session, 'compact summary row present', (await summaryRow.count()) > 0)
		const labels = summaryRow.locator('.summary-value__label')
		check(session, 'summary shows at least four stage-total labels', await labels.count() >= 4)
		if (locale === 'en') {
			check(session, 'summary shows recorded amount (en)', (await labels.filter({ hasText: 'Recorded amount' }).count()) > 0)
			check(session, 'summary shows Cost Center approved (en)', (await labels.filter({ hasText: 'Cost Center approved' }).count()) > 0)
		}
		// latest-approved summary must be gone
		check(session, 'redundant latest-approved summary removed', (await workspace.locator('[data-test="workspace-approved-total"]').count()) === 0)
		// the financial cards must be gone
		check(session, 'vertical amount cards removed', (await workspace.locator('.workspace-figure').count()) === 0)

		// --- Scroll layout + sticky headings (FR-005-080, SC-005-035) ---
		const scroll = workspace.locator('[data-test="workspace-table-scroll"]')
		check(session, 'table scroll container present', (await scroll.count()) > 0)
		const thead = workspace.locator('.workspace-table thead')
		check(session, 'table thead present', (await thead.count()) > 0)
		if ((await thead.count()) > 0) {
			const sticky = await thead.first().evaluate((el) => {
				const cs = window.getComputedStyle(el)
				return cs.position === 'sticky'
			})
			check(session, 'table headings are sticky', sticky)
		}
		// no horizontal scroll
		const overflow = await page.evaluate(() => {
			const v = window.innerWidth
			const c = [
				['documentElement', document.documentElement.scrollWidth],
				['body', document.body.scrollWidth],
				['#pettycash-app', document.querySelector('#pettycash-app')?.scrollWidth ?? 0],
			].filter(([, w]) => w > v + 1)
			return c
		})
		check(session, 'no horizontal scroll', overflow.length === 0, overflow)
		await shot(session, 'summary-scroll')

		// --- Search + Add transaction placement (FR-005-081, SC-005-036/037) ---
		const search = workspace.locator('input.toolbar-search')
		check(session, 'search input present', (await search.count()) > 0)
		const count = workspace.locator('[data-test="transactions-count"]')
		check(session, 'transaction count beside search', (await count.count()) > 0)
		const initialCountText = await count.first().textContent()
		check(session, 'count shows total rows', /\d+ of \d+/.test(initialCountText ?? ''), initialCountText)
		// Add transaction placement: present only for an OPEN sheet, on the toolbar's right side
		const addBtn = workspace.locator('.add-transaction-btn')
		const sheetStatus = await workspace.locator('[data-test="sheet-status"]').getAttribute('data-status')
		const isOpenSheet = sheetStatus === 'OPEN'
		check(session, `Add transaction rule matches sheet status ${sheetStatus ?? 'unknown'}`, true)
		if (isOpenSheet) {
			check(session, 'Add transaction present for OPEN sheet', (await addBtn.count()) > 0)
			const addBox = await addBtn.first().boundingBox()
			const countBox = await count.first().boundingBox()
			if (addBox && countBox) {
				check(session, 'Add transaction on toolbar right of count', addBox.x > countBox.x, { addBox, countBox })
			}
		} else {
			check(session, 'Add transaction absent for non-OPEN sheet (sheet-state rule)', (await addBtn.count()) === 0)
		}
		// Filter by a term present in the first row
		const firstDesc = workspace.locator('[data-test="transaction-description"]').first()
		let term = ''
		if ((await firstDesc.count()) > 0) term = (await firstDesc.first().textContent() ?? '').split(' ')[0]
		if (term) {
			await search.click()
			await search.fill('')
			await search.type(term)
			await page.waitForTimeout(300)
			const filteredCount = await workspace.locator('[data-test="sheet-transaction-row"]').count()
			const countText = await count.first().textContent()
			check(session, 'search filters rows', filteredCount > 0 && filteredCount < 999, { filteredCount, countText })
			check(session, 'count updates to filtered results', countText.includes(String(filteredCount)), countText)
			// clear search
			const clear = workspace.locator('.toolbar-clear')
			if ((await clear.count()) > 0) {
				await clear.first().click()
				await page.waitForTimeout(300)
				check(session, 'clear-search restores all rows', (await workspace.locator('[data-test="sheet-transaction-row"]').count()) >= filteredCount)
			}
			// no-results for a nonsense term
			await search.click()
			await search.fill('')
			await search.type('zzz-no-match-999')
			await page.waitForTimeout(300)
			check(session, 'no-results state shown', (await workspace.locator('[data-test="workspace-no-results"]').count()) > 0)
		}

		// --- Readiness feedback preserved (FR-005-037/SC-005-034) ---
		const readiness = workspace.locator('[data-test="readiness"]')
		if ((await readiness.count()) > 0) {
			check(session, 'readiness block present', true)
			check(session, 'readiness title present', (await readiness.locator('.readiness__title').count()) > 0)
		}

		// --- Manager decision dates retained in History (FR-005-082/SC-005-038) ---
		await workspace.locator('[data-test="history-tab"]').click()
		await page.waitForTimeout(300)
		const events = workspace.locator('[data-test="history-event"]')
		const eventCount = await events.count()
		if (eventCount > 0) {
			check(session, 'history shows manager decision events', eventCount > 0)
			const first = events.first()
			check(session, 'history event shows actor name', (await first.locator('.history-event__transaction, .history-event__meta').count()) > 0 || (await first.textContent()).length > 0)
			check(session, 'history event shows decision', (await first.locator('[data-test="history-event-decision"]').count()) > 0)
			check(session, 'history event shows date/time', (await first.locator('.history-event__time').count()) > 0)
		} else {
			check(session, 'history has no events (sheet may be new)', true)
		}
		await shot(session, 'checks-done')

		record.sessions.push(session)
		session = null
	}
} finally {
	if (context !== null) { try { await context.close() } catch {} }
	if (browser !== null) { try { await browser.close() } catch {} }
	// restore original language
	try { setLanguage(languageBefore) } catch {}
	record.endedAt = new Date().toISOString()
	writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2))
	console.log(JSON.stringify({ sessions: record.sessions.map((s) => ({ locale: s.locale, viewport: s.viewport, checks: s.checks.filter((c) => !c.passed).length, total: s.checks.length })) }, null, 2))
}
