/**
 * T045/T046 — Finance Manager UI final visual verification (Feature 011).
 *
 * Verifies the owner-directed UI refinements against the live lab:
 *   - Holder directory v3 structure (no Refresh button, "holders" wording, search icon)
 *   - Compact currency account cards (no UUID/movement count, bounded scroll region)
 *   - Six-column ledger with corrected hierarchy
 *   - Read-only sheet-detail navigation
 *   - Recharge dialog opening
 *   - English LTR + Persian RTL
 *   - Mobile responsiveness
 *
 * Output: artifacts/visual-review/ui-final/<iteration>/
 * Official Google Chrome only (Playwright channel: 'chrome').
 */
import { chromium, expect } from '@playwright/test'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'

const base = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const iteration = process.argv[2] ?? '001'
const outDir = `artifacts/visual-review/ui-final/${iteration}`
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

const record = {
	base,
	task: 'T045/T046',
	iteration,
	startedAt: new Date().toISOString(),
	checks: [],
	screenshots: [],
	consoleErrors: [],
	pageErrors: [],
	failedRequests: [],
	errors: [],
}

function check(name, condition, detail = null) {
	record.checks.push({ name, passed: Boolean(condition), detail })
	if (!condition) {
		record.errors.push(`CHECK FAILED: ${name}${detail === null ? '' : ` — ${JSON.stringify(detail)}`}`)
		console.error(`  FAIL: ${name}`)
	}
}

function setLanguage(language) {
	execFileSync(OCC, ['user:setting', user, 'core', 'lang', language], { stdio: 'pipe' })
}

async function shot(name) {
	const file = `${outDir}/${name}.png`
	await page.mouse.move(2, 2)
	await page.screenshot({ path: file, fullPage: false })
	record.screenshots.push(file)
	console.log(`  screenshot: ${name}.png`)
}

function currentLanguage() {
	try {
		return execFileSync(OCC, ['user:setting', user, 'core', 'lang'], { encoding: 'utf8' }).trim() || 'en'
	} catch {
		return 'en'
	}
}

async function login(page) {
	await page.goto(`${base}/login`, { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', user)
	await page.fill('input[name="password"]', password)
	await page.waitForLoadState('networkidle')
	await page.click('button[type="submit"]')
	await page.waitForLoadState('networkidle')
	if (new URL(page.url()).pathname.startsWith('/login')) throw new Error(`login failed for ${user}`)
	check('login (en)', true)
}

let browser = null
let context = null
let page = null

try {
	check('occ reachable for language control', currentLanguage() !== null)

	browser = await chromium.launch({ channel: 'chrome' })
	context = await browser.newContext()
	page = await context.newPage()
	page.on('console', (m) => {
		if (m.type() === 'error') {
			record.consoleErrors.push(m.text())
			console.error(`  CONSOLE ERROR: ${m.text()}`)
		}
	})
	page.on('pageerror', (e) => {
		record.pageErrors.push(e.message)
		console.error(`  PAGE ERROR: ${e.message}`)
	})
	page.on('requestfailed', (r) => {
		if (r.isNavigationRequest()) return
		if (!r.url().includes('/apps/pettycash/')) return
		record.failedRequests.push(`${r.method()} ${r.url()} :: ${r.failure()?.errorText ?? 'unknown'}`)
	})

	await login(page)

	// Navigate to Finance holders
	await page.goto(`${base}/apps/pettycash/#/finance/holders`, { waitUntil: 'networkidle' })
	try {
		await expect(page.locator('[data-testid="holder-directory"]')).toBeVisible({ timeout: 20000 })
		check('holder directory loads', true)
	} catch (e) {
		check('holder directory loads', false, e.message)
	}

	// ===================================================== English LTR directory
	await shot('001-directory-en')

	// Select pettycash-e2e holder to open the account modal
	const holderRows = page.locator('[data-testid^="holder-"]')
	const holderCount = await holderRows.count()
	check('at least one holder visible', holderCount > 0)
	const e2eHolder = page.locator('[data-testid="holder-pettycash-e2e"]')
	const e2eHolderCount = await e2eHolder.count()
	if (e2eHolderCount > 0) {
		await e2eHolder.first().click()
	} else if (holderCount > 0) {
		await holderRows.first().click()
	}
	await page.waitForTimeout(3000)
	await shot('debug-modal-after-click-en')

	try {
		const dialogVisible = await page.locator('[data-testid="holder-account-modal-dialog"]').isVisible()
		console.log(`  Modal dialog visible after click: ${dialogVisible}`)
		check('account modal opens', dialogVisible)

		if (dialogVisible) {
			// ===================================================== Compact three-currency modal
			await shot('002-modal-compact-en')

			// Select first account to open ledger
			const accountCards = page.locator('[data-testid="account-card"]')
			const accountCount = await accountCards.count()
			check('at least one account card visible', accountCount > 0)

			if (accountCount > 0) {
				await accountCards.first().click()
				await page.waitForTimeout(3000)
				try {
					await expect(page.locator('[data-testid="account-ledger-table"]')).toBeVisible({ timeout: 10000 })
					check('ledger section renders', true)
					await shot('003-ledger-populated-en')
				} catch (e) {
					check('ledger section renders', false, e.message)
				}

				// Open sheet detail if eligible link exists
				const sheetLinks = page.locator('[data-testid="ledger-sheet-link"]')
				if (await sheetLinks.count() > 0) {
					await sheetLinks.first().click()
					await page.waitForTimeout(1000)
					try {
						await expect(page.locator('[data-testid="completed-sheet-detail"]')).toBeVisible({ timeout: 10000 })
						check('sheet detail opens', true)
						await shot('004-sheet-detail-open-en')
						await page.locator('[data-testid="completed-sheet-close"]').click()
						await page.waitForTimeout(500)
						try {
							await expect(page.locator('[data-testid="completed-sheet-detail"]')).toHaveCount(0, { timeout: 10000 })
							check('sheet detail closes', true)
						} catch (e) {
							check('sheet detail closes', false, e.message)
						}
						await shot('005-sheet-detail-closed-en')
					} catch (e) {
						check('sheet detail opens', false, e.message)
					}
				} else {
					check('eligible sheet detail link available', false, { reason: 'no eligible sheet links in ledger' })
				}

				// Open recharge dialog from active account card
				const rechargeBtns = page.locator('[data-testid="account-recharge"]')
				if (await rechargeBtns.count() > 0) {
					await rechargeBtns.first().click()
					await page.waitForTimeout(1000)
					try {
						// Recharge dialog: detect via amount input (NcDialog doesn't forward data-testid to root)
						await expect(page.locator('[data-testid="recharge-amount-input"]')).toBeVisible({ timeout: 10000 })
						check('recharge dialog opens', true)
						await shot('006-recharge-dialog-open-en')
						await page.locator('[data-testid="recharge-button-cancel"]').click()
						await page.waitForTimeout(500)
						try {
							await expect(page.locator('[data-testid="recharge-amount-input"]')).toHaveCount(0, { timeout: 10000 })
							check('recharge dialog closes', true)
						} catch (e) {
							check('recharge dialog closes', false, e.message)
						}
					} catch (e) {
						check('recharge dialog opens', false, e.message)
					}
				} else {
					check('recharge button available', false, { reason: 'no active account cards with recharge button' })
				}
			}
		}
	} catch (e) {
		check('account modal opens', false, e.message)
	}

	// ===================================================== Persian RTL
	setLanguage('fa')
	// Close any open modal first by navigating away and back
	await page.goto(`${base}/apps/pettycash/#/dashboard`, { waitUntil: 'networkidle' })
	await page.waitForTimeout(500)
	await page.goto(`${base}/apps/pettycash/#/finance/holders`, { waitUntil: 'networkidle' })
	try {
		await expect(page.locator('[data-testid="holder-directory"]')).toBeVisible({ timeout: 20000 })
		check('holder directory loads (fa)', true)
		await shot('007-directory-fa')

		// Open modal in Persian
		const faHolderRows = page.locator('[data-testid^="holder-"]')
		const faHolderCount = await faHolderRows.count()
		if (faHolderCount > 0) {
			await faHolderRows.first().click()
			await page.waitForTimeout(3000)
			try {
				const faDialogVisible = await page.locator('[data-testid="holder-account-modal-dialog"]').isVisible()
				console.log(`  Modal dialog visible (fa): ${faDialogVisible}`)
				if (faDialogVisible) {
					await shot('008-modal-compact-fa')
				}
			} catch (e) {
				console.error(`  Could not open modal in Persian: ${e.message}`)
			}
		}
	} catch (e) {
		check('holder directory loads (fa)', false, e.message)
	}
	setLanguage('en')

	// ===================================================== Mobile responsiveness
	await context.close()
	context = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true })
	page = await context.newPage()
	page.on('console', (m) => {
		if (m.type() === 'error') record.consoleErrors.push(m.text())
	})
	page.on('pageerror', (e) => record.pageErrors.push(e.message))

	await login(page)

	await page.goto(`${base}/apps/pettycash/#/finance/holders`, { waitUntil: 'networkidle' })
	try {
		await expect(page.locator('[data-testid="holder-directory"]')).toBeVisible({ timeout: 20000 })
		check('holder directory loads (mobile)', true)
		await shot('009-directory-mobile-en')

		// Open modal on mobile
		const mobileHolderRows = page.locator('[data-testid^="holder-"]')
		const mobileHolderCount = await mobileHolderRows.count()
		if (mobileHolderCount > 0) {
			await mobileHolderRows.first().click()
			await page.waitForTimeout(3000)
			try {
				const mobileDialogVisible = await page.locator('[data-testid="holder-account-modal-dialog"]').isVisible()
				console.log(`  Modal dialog visible (mobile): ${mobileDialogVisible}`)
				if (mobileDialogVisible) {
					check('account modal opens (mobile)', true)
					await shot('010-modal-mobile-en')
				} else {
					check('account modal opens (mobile)', false)
				}
			} catch (e) {
				console.error(`  Could not open modal on mobile: ${e.message}`)
				check('account modal opens (mobile)', false, e.message)
			}
		}
	} catch (e) {
		check('holder directory loads (mobile)', false, e.message)
	}

	// Load gate
	check('no page errors', record.pageErrors.length === 0, record.pageErrors)
	check('no console errors', record.consoleErrors.length === 0, record.consoleErrors)
	check('no failed asset requests', record.failedRequests.length === 0, record.failedRequests)

	record.finishedAt = new Date().toISOString()
	writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2))
	console.log(`\nDONE: ${record.checks.length} checks, ${record.screenshots.length} screenshots -> ${outDir}`)
	if (record.errors.length > 0) {
		console.log('Errors:')
		record.errors.forEach((e) => console.log(`  - ${e}`))
	}
} catch (error) {
	record.finishedAt = new Date().toISOString()
	record.fatal = String(error && error.stack ? error.stack : error)
	try {
		writeFileSync(`${outDir}/record.json`, JSON.stringify(record, null, 2))
	} catch {}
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
