/**
 * T010: Feature 010 purchaser Accounts page visual evidence for product-owner review.
 *
 * Captures the current US1+US2 implementation (account summary cards + read-only statement)
 * before US3 (filters) begins. No filters or new functionality are exercised here; no financial
 * logic is touched.
 *
 * Scenarios:
 *   1. English LTR desktop (light)
 *   2. Persian RTL desktop (dark)
 *   3. English LTR mobile 390x844 (light)
 *   4. Account with multiple movement rows (English LTR desktop)
 *
 * Official Google Chrome only (Playwright `channel: 'chrome'`), per constitution §V.
 * Output: `artifacts/visual-review/010-purchaser-accounts/<iteration>/` + record.json
 * (repository-relative, Git-ignored). Read-only: navigates and screenshots only.
 */
import { chromium } from '@playwright/test'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

const base = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const iteration = process.argv[2] ?? '001'
const outDir = `artifacts/visual-review/010-purchaser-accounts/${iteration}`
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
	task: '010-purchaser-accounts',
	iteration,
	base,
	languageBefore,
	startedAt: new Date().toISOString(),
	scenarios: [],
	screenshots: [],
}

async function newSession(options) {
	const context = await browser.newContext(options)
	const page = await context.newPage()
	page.on('pageerror', (error) => record.scenarios[record.scenarios.length - 1].pageErrors.push(error.message))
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

let browser = null

try {
	browser = await chromium.launch({ channel: 'chrome' })

	// ---- 1. English LTR desktop (light) ----
	setLanguage('en')
	let page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const s1 = { name: 'english-ltr-desktop', locale: 'en', direction: 'ltr', viewport: '1280x800', theme: 'light', pageErrors: [] }
	record.scenarios.push(s1)
	await openAccounts(page)
	await shot(page, '01-english-ltr-desktop')
	s1.file = '01-english-ltr-desktop.png'
	await contextClose(page.context())

	// ---- 2. Persian RTL desktop (dark) ----
	setLanguage('fa')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'fa-IR', colorScheme: 'dark' })
	const s2 = { name: 'persian-rtl-desktop', locale: 'fa', direction: 'rtl', viewport: '1280x800', theme: 'dark', pageErrors: [] }
	record.scenarios.push(s2)
	await openAccounts(page)
	await shot(page, '02-persian-rtl-desktop')
	s2.file = '02-persian-rtl-desktop.png'
	await contextClose(page.context())

	// ---- 3. English LTR mobile 390x844 (light) ----
	setLanguage('en')
	page = await newSession({ viewport: { width: 390, height: 844 }, locale: 'en-US', isMobile: true, hasTouch: true, colorScheme: 'light' })
	const s3 = { name: 'english-ltr-mobile-390', locale: 'en', direction: 'ltr', viewport: '390x844', theme: 'light', pageErrors: [] }
	record.scenarios.push(s3)
	await openAccounts(page)
	await shot(page, '03-english-ltr-mobile-390px')
	s3.file = '03-english-ltr-mobile-390px.png'
	await contextClose(page.context())

	// ---- 4. Account with multiple movement rows (English LTR desktop) ----
	setLanguage('en')
	page = await newSession({ viewport: { width: 1280, height: 800 }, locale: 'en-US', colorScheme: 'light' })
	const s4 = { name: 'account-multiple-movements', locale: 'en', direction: 'ltr', viewport: '1280x800', theme: 'light', pageErrors: [] }
	record.scenarios.push(s4)
	await openAccounts(page)
	const statement = page.locator('[data-testid="statement-table"]')
	await expectVisible(statement)
	const rowCount = await page.locator('[data-testid^="statement-row-"]').count()
	s4.movementRows = rowCount
	await shot(page, '04-account-multiple-movements')
	s4.file = '04-account-multiple-movements.png'
	await contextClose(page.context())

	record.finishedAt = new Date().toISOString()
	writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2))
	console.log(`OK: ${record.scenarios.length} scenarios, ${record.screenshots.length} screenshots -> ${outDir}`)
	for (const s of record.scenarios) {
		console.log(`  ${s.file}: ${s.locale} ${s.direction} ${s.viewport} ${s.theme} rows=${s.movementRows ?? 'n/a'}`)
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
async function expectVisible(locator) {
	await locator.waitFor({ state: 'visible', timeout: 20000 })
}
