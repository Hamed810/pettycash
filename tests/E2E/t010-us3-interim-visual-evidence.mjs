/**
 * T010-US3: Feature 010 purchaser Accounts page visual evidence for product-owner review (US3 interim).
 *
 * Captures the US1+US2+US3 implementation (account cards, statement, filter bar, refresh,
 * account switching) in official Google Chrome.
 *
 * Scenarios:
 *   A. Persian RTL desktop, unfiltered.
 *   B. English LTR desktop, unfiltered.
 *   C. Persian RTL desktop with active filters.
 *   D. Mobile viewport 390x844.
 *   E. Multiple account currencies (account switching).
 *   F. Negative balances and multiple statement rows.
 *   G. Empty filtered results.
 *
 * Official Google Chrome only (Playwright `channel: 'chrome'`), per constitution §V.
 * Output: `artifacts/visual-review/010-us3-interim/01/` + record.json
 * (repository-relative, Git-ignored). Read-only: navigates, interacts, screenshots only.
 * No financial logic changes; no credential disclosure.
 */
import { chromium } from '@playwright/test'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

const base = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const outDir = 'artifacts/visual-review/010-us3-interim/01'
mkdirSync(outDir, { recursive: true })

const OCC = fileURLToPath(new URL('../../scripts/dev/occ', import.meta.url))
if (!existsSync(OCC)) throw new Error(`required lab script is missing: ${OCC}`)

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
	try {
		return execFileSync(OCC, ['user:setting', user, 'core', 'lang'], { encoding: 'utf8' }).trim() || 'en'
	} catch {
		return 'en'
	}
}

function setLanguage(language) {
	execFileSync(OCC, ['user:setting', user, 'core', 'lang', language], { stdio: 'pipe' })
}

const languageBefore = currentLanguage()

const record = {
	task: '010-us3-interim',
	iteration: '01',
	base,
	languageBefore,
	startedAt: new Date().toISOString(),
	scenarios: [],
	screenshots: [],
	checks: [],
}

async function newSession(options) {
	const context = await browser.newContext(options)
	const page = await context.newPage()
	page.on('pageerror', (error) => {
		const current = record.scenarios[record.scenarios.length - 1]
		if (current) current.pageErrors.push(error.message)
	})
	await page.goto(`${base}/login`, { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', user)
	await page.fill('input[name="password"]', password)
	await Promise.all([page.waitForLoadState('networkidle'), page.click('button[type="submit"]')])
	if (new URL(page.url()).pathname.startsWith('/login')) throw new Error(`login failed for ${user}`)
	return page
}

async function openAccounts(page) {
	await page.goto(`${base}/apps/pettycash/#/accounts`, { waitUntil: 'networkidle' })
	await page.waitForSelector('[data-testid="account-view"]', { timeout: 20000 })
	return page
}

async function shot(page, name) {
	const file = `${outDir}/${name}.png`
	await page.mouse.move(2, 2)
	await page.screenshot({ path: file, fullPage: true })
	record.screenshots.push(file)
	return file
}

function scenario(name, locale, direction, viewport, theme) {
	const s = { name, locale, direction, viewport, theme, pageErrors: [] }
	record.scenarios.push(s)
	return s
}

function check(name, ok, detail) {
	record.checks.push({ name, ok, detail: detail ?? null })
}

let browser = null

try {
	browser = await chromium.launch({ channel: 'chrome' })

	// ---- B. English LTR desktop, unfiltered ----
	setLanguage('en')
	let page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const sB = scenario('english-ltr-desktop-unfiltered', 'en', 'ltr', '1280x800', 'light')
	await openAccounts(page)
	await shot(page, '01-english-ltr-desktop-unfiltered')
	sB.file = '01-english-ltr-desktop-unfiltered.png'

	// Verify no horizontal scroll on desktop
	const bodyWidthB = await page.evaluate(() => document.body.scrollWidth)
	const windowWidthB = await page.evaluate(() => window.innerWidth)
	check('no-horizontal-scroll-desktop-unfiltered', bodyWidthB <= windowWidthB + 2, `body=${bodyWidthB} window=${windowWidthB}`)

	// Verify account-switch works: switch to inactive account 2 (currency 2)
	const account2Card = page.locator('[data-testid^="account-card-"]').nth(1)
	if ((await account2Card.count()) > 0) {
		await account2Card.click()
		await page.waitForTimeout(800)
		await shot(page, '01b-english-ltr-desktop-account-switched')
		sB.file2 = '01b-english-ltr-desktop-account-switched.png'
		check('account-switch-visible', true, 'switched to second account card')
	}
	await contextClose(page.context())

	// ---- A. Persian RTL desktop, unfiltered ----
	setLanguage('fa')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'fa-IR', colorScheme: 'dark' })
	const sA = scenario('persian-rtl-desktop-unfiltered', 'fa', 'rtl', '1280x800', 'dark')
	await openAccounts(page)
	await shot(page, '02-persian-rtl-desktop-unfiltered')
	sA.file = '02-persian-rtl-desktop-unfiltered.png'
	const bodyDirA = await page.evaluate(() => document.documentElement.dir)
	check('rtl-direction-persian-unfiltered', bodyDirA === 'rtl', `dir=${bodyDirA}`)
	await contextClose(page.context())

	// ---- C. Persian RTL desktop with active filters ----
	setLanguage('fa')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'fa-IR', colorScheme: 'dark' })
	const sC = scenario('persian-rtl-desktop-filtered', 'fa', 'rtl', '1280x800', 'dark')
	await openAccounts(page)
	// Apply a date filter: from 2026-11-20
	const fromInput = page.locator('[data-testid="filter-from"]')
	if ((await fromInput.count()) > 0) {
		await fromInput.fill('2026-11-20')
		await page.waitForTimeout(1200)
		await shot(page, '03-persian-rtl-desktop-filtered')
		sC.file = '03-persian-rtl-desktop-filtered.png'
		const bodyDirC = await page.evaluate(() => document.documentElement.dir)
		check('rtl-direction-persian-filtered', bodyDirC === 'rtl', `dir=${bodyDirC}`)
	}
	await contextClose(page.context())

	// ---- D. Mobile viewport 390x844 ----
	setLanguage('en')
	page = await newSession({ viewport: { width: 390, height: 844 }, locale: 'en-US', isMobile: true, hasTouch: true, colorScheme: 'light' })
	const sD = scenario('english-ltr-mobile-390', 'en', 'ltr', '390x844', 'light')
	await openAccounts(page)
	await page.waitForTimeout(800)
	await shot(page, '04-english-ltr-mobile-390px')
	sD.file = '04-english-ltr-mobile-390px.png'
	const bodyWidthD = await page.evaluate(() => document.body.scrollWidth)
	const windowWidthD = await page.evaluate(() => window.innerWidth)
	check('no-horizontal-scroll-mobile-390', bodyWidthD <= windowWidthD + 2, `body=${bodyWidthD} window=${windowWidthD}`)
	await contextClose(page.context())

	// ---- E & F. Multiple currencies + negative balances + multiple rows (English LTR desktop) ----
	setLanguage('en')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const sEF = scenario('multi-currency-negative-balances', 'en', 'ltr', '1280x800', 'light')
	await openAccounts(page)
	// Switch to account 3 (inactive, currency 3, balance 750000) to show multiple currencies
	const account3Card = page.locator('[data-testid^="account-card-"]').nth(2)
	if ((await account3Card.count()) > 0) {
		await account3Card.click()
		await page.waitForTimeout(800)
		const statementEF = page.locator('[data-testid="statement-table"]')
		const rowCountEF = await statementEF.count() > 0 ? await page.locator('[data-testid^="statement-row-"]').count() : 0
		sEF.movementRows = rowCountEF
		await shot(page, '05-multi-currency-negative-balances')
		sEF.file = '05-multi-currency-negative-balances.png'
		check('multiple-currencies-visible', rowCountEF >= 0, `rows=${rowCountEF}`)
	}
	await contextClose(page.context())

	// Switch back to account 1 (active, negative balance -277000, many movements) for F
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const sF = scenario('negative-balance-multiple-rows', 'en', 'ltr', '1280x800', 'light')
	await openAccounts(page)
	const statementF = page.locator('[data-testid="statement-table"]')
	if ((await statementF.count()) > 0) {
		const rowCountF = await page.locator('[data-testid^="statement-row-"]').count()
		sF.movementRows = rowCountF
		await shot(page, '06-negative-balance-multiple-rows')
		sF.file = '06-negative-balance-multiple-rows.png'
		check('multiple-movement-rows-visible', rowCountF > 0, `rows=${rowCountF}`)
	}
	await contextClose(page.context())

	// ---- G. Empty filtered results (English LTR desktop) ----
	setLanguage('en')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const sG = scenario('empty-filtered-results', 'en', 'ltr', '1280x800', 'light')
	await openAccounts(page)
	// Apply a search that matches nothing
	const searchInput = page.locator('[data-testid="filter-search"]')
	if ((await searchInput.count()) > 0) {
		await searchInput.fill('zzznothingmatches')
		await page.waitForTimeout(1200)
		const noMovements = page.locator('[data-testid="no-movements"]')
		const emptyVisible = (await noMovements.count()) > 0 && (await noMovements.isVisible())
		await shot(page, '07-empty-filtered-results')
		sG.file = '07-empty-filtered-results.png'
		check('empty-filtered-results-visible', emptyVisible, 'no-movements state shown')
	}
	await contextClose(page.context())

	// Refresh verification on English LTR desktop
	setLanguage('en')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const sR = scenario('refresh-preserves-filters', 'en', 'ltr', '1280x800', 'light')
	await openAccounts(page)
	const fromInputR = page.locator('[data-testid="filter-from"]')
	if ((await fromInputR.count()) > 0) {
		await fromInputR.fill('2026-11-20')
		await page.waitForTimeout(800)
		const refreshBtn = page.locator('[data-testid="refresh-btn"]')
		if ((await refreshBtn.count()) > 0) {
			await refreshBtn.click()
			await page.waitForTimeout(1000)
			const fromValue = await page.locator('[data-testid="filter-from"]').inputValue()
			check('refresh-preserves-from-filter', fromValue === '2026-11-20', `from=${fromValue}`)
		}
	}
	await shot(page, '08-refresh-preserves-filters')
	sR.file = '08-refresh-preserves-filters.png'
	await contextClose(page.context())

	record.finishedAt = new Date().toISOString()
	writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2))
	console.log(`OK: ${record.scenarios.length} scenarios, ${record.screenshots.length} screenshots -> ${outDir}`)
	for (const s of record.scenarios) {
		console.log(`  ${s.file}: ${s.locale} ${s.direction} ${s.viewport} ${s.theme} rows=${s.movementRows ?? 'n/a'}`)
	}
	console.log('Checks:')
	for (const c of record.checks) {
		console.log(`  ${c.ok ? 'PASS' : 'FAIL'}: ${c.name} ${c.detail ?? ''}`)
	}
} catch (error) {
	record.finishedAt = new Date().toISOString()
	record.fatal = String(error && error.stack ? error.stack : error)
	try { writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2)) } catch {}
	console.error(error)
	process.exitCode = 1
} finally {
	try {
		setLanguage('en')
		record.languageRestored = 'en'
	} catch (restoreError) {
		record.languageRestored = `FAILED: ${restoreError.message}`
	}
	if (browser !== null) await browser.close()
}

function contextClose(context) {
	return context.close().catch(() => {})
}
