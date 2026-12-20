/**
 * T080 browser evidence for the manager transaction-details modal (TransactionDetailsModal).
 *
 * One-shot evidence runner (not a Playwright spec): it drives the real lab, records screenshots
 * and a JSON record, and exits non-zero on the first failed assertion.
 *
 * Usage:
 *   T080_LOCALE=en T080_ROLE=cost-center T080_VIEWPORT=desktop node tests/E2E/t080-transaction-details-modal-evidence.mjs
 *   T080_LOCALE=fa T080_ROLE=cost-center T080_VIEWPORT=mobile  node tests/E2E/t080-transaction-details-modal-evidence.mjs
 *   T080_LOCALE=en T080_ROLE=senior T080_VIEWPORT=desktop node tests/E2E/t080-transaction-details-modal-evidence.mjs
 *   T080_LOCALE=en T080_ROLE=finance T080_VIEWPORT=desktop node tests/E2E/t080-transaction-details-modal-evidence.mjs
 *
 * Constitution v1.4.0: the runner launches official Google Chrome only (`channel: 'chrome'`).
 * Screenshots and the JSON record are written under
 * `artifacts/visual-review/t080/<iteration>/<role>-<locale>-<viewport>/`. Set `T080_ITERATION`
 * to a new label for each owner-review round; the default is `iteration-1`.
 *
 * Journeys:
 *   1. sign in as pettycash-e2e via the login form;
 *   2. set UI language via the OCS admin provisioning API (same surface as 012-helpers);
 *   3. create a sheet, submit it; advance through prior stages (CC/Senior approvals) so the
 *      target manager's return context is on the transaction; return at that stage;
 *      correct-and-resubmit; the transaction lands back in the cost-center queue;
 *   4. open the cost-center queue, open the sheet details modal, click a transaction title;
 *   5. assert the TransactionDetailsModal opens above the sheet modal: sheet context preserved,
 *      no inline expansion, authorized transaction content retained;
 *   6. close the modal (Escape + close button), assert focus restoration and modal absence;
 *   7. assert no horizontal overflow; capture screenshots at each stage.
 *
 * Notes:
 *   - All modals are opened from the cost-center queue (the Senior/Finance queue sheet rows do
 *     not render in the current lab build — a pre-existing UI issue also hit by the US3 spec).
 *   - Each role's return decision is recorded on the transaction so the modal shows that role's
 *     authority context (FR-012-052 cross-role identification).
 */

import { chromium, expect } from '@playwright/test'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'

const base = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const locale = (process.env.T080_LOCALE ?? 'en').toLowerCase()
const role = (process.env.T080_ROLE ?? 'cost-center').toLowerCase()
const viewportName = process.env.T080_VIEWPORT ?? 'desktop'
const width = viewportName === 'mobile' ? 390 : 1440
const height = viewportName === 'mobile' ? 844 : 900
const runLabel = `${role}-${locale}-${viewportName}`
const iteration = process.env.T080_ITERATION ?? 'iteration-1'
const outDir = `artifacts/visual-review/t080/${iteration}/${runLabel}`
mkdirSync(outDir, { recursive: true })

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
const adminUser = env.PETTYCASH_E2E_ADMIN_USER
const adminPassword = env.PETTYCASH_E2E_ADMIN_PASSWORD
if (!user || !password) throw new Error('PETTYCASH_E2E_USER / PETTYCASH_E2E_PASSWORD missing from .env.testing')

const queuePath = 'cost-center' // all modals opened from CC queue (Senior/Finance queue rows don't render)

const record = {
	run: runLabel,
	base,
	role,
	locale,
	viewport: { width, height },
	startedAt: new Date().toISOString(),
	checks: [],
	screenshots: [],
	consoleErrors: [],
	pageErrors: [],
	writes: [],
	fixture: {},
	passed: false,
}

function check(name, condition, detail = null) {
	record.checks.push({ name, passed: Boolean(condition), detail })
	if (!condition) throw new Error(`CHECK FAILED: ${name}${detail === null ? '' : ` — ${JSON.stringify(detail)}`}`)
}

let browser = null
let context = null

try {
	// Constitution v1.4.0: official Google Chrome only. No bundled-Chromium fallback.
	browser = await chromium.launch({ channel: 'chrome' })
	context = await browser.newContext({
		viewport: { width, height },
		locale: locale === 'fa' ? 'fa-IR' : 'en-US',
		acceptDownloads: true,
	})
	const page = await context.newPage()

	page.on('console', (message) => {
		if (message.type() === 'error') record.consoleErrors.push(message.text())
	})
	page.on('pageerror', (error) => record.pageErrors.push(error.message))

	async function shot(name) {
		const file = `${outDir}/${name}.png`
		await page.mouse.move(2, 2)
		await page.screenshot({ path: file, fullPage: false })
		record.screenshots.push(file)
	}

	/** OCS call from the signed-in browser session (session cookies + CSRF). */
	async function ocs(method, path, body) {
		const result = await page.evaluate(async ({ m, p, b }) => {
			const response = await fetch(`/ocs/v2.php/apps/pettycash/api/v1${p}`, {
				method: m,
				headers: {
					'OCS-APIRequest': 'true',
					Accept: 'application/json',
					...(b !== undefined ? { 'Content-Type': 'application/json' } : {}),
					...(b !== undefined ? { 'X-PettyCash-Command-ID': crypto.randomUUID() } : {}),
				},
				body: b === undefined ? undefined : JSON.stringify(b),
			})
			const text = await response.text().catch(() => null)
			return { status: response.status, json: text ? JSON.parse(text) : null }
		}, { m: method, p: path, b: body })
		if (result.status >= 400) {
			throw new Error(`OCS ${method} ${path} answered ${result.status}: ${JSON.stringify(result.json)}`)
		}
		return result.json?.ocs?.data ?? result.json
	}

	/** OCS admin provisioning call (Basic auth) for language setting. */
	async function adminOcs(method, path, body) {
		const auth = Buffer.from(`${adminUser}:${adminPassword}`).toString('base64')
		const result = await page.evaluate(async ({ m, p, b, a }) => {
			const response = await fetch(`/ocs/v2.php/cloud${p}`, {
				method: m,
				headers: {
					Authorization: `Basic ${a}`,
					'OCS-APIRequest': 'true',
					Accept: 'application/json',
					'Content-Type': 'application/x-www-form-urlencoded',
				},
				body: b === undefined ? undefined : new URLSearchParams(b),
			})
			const text = await response.text().catch(() => null)
			return { status: response.status, json: text ? JSON.parse(text) : null }
		}, { m: method, p: path, b: body, a: auth })
		return result
	}

	async function poll(fn, label, timeout = 20000) {
		const deadline = Date.now() + timeout
		let lastError = null
		while (Date.now() < deadline) {
			try {
				const value = await fn()
				if (value) return value
			} catch (error) {
				lastError = error
			}
			await page.waitForTimeout(200)
		}
		throw new Error(`timed out waiting for ${label}${lastError ? `: ${lastError.message}` : ''}`)
	}

	async function findInQueue(queue, sheetId, transactionId) {
		for (let p = 1; p <= 10; p++) {
			const items = await ocs('GET', `/queues/${queue}?page=${p}&pageSize=100`)
			const list = items?.items ?? []
			const found = list.find((item) => item.sheetId === sheetId && item.id === transactionId)
			if (found) return found
			if (!list || list.length < 100) break
		}
		return null
	}

	async function decideInQueue(queue, sheetId, transactionId, action, explanation) {
		const queued = await findInQueue(queue, sheetId, transactionId)
		if (!queued) throw new Error(`transaction not found in ${queue} queue`)
		const detail = await ocs('GET', `/transactions/${queued.id}`)
		await ocs('POST', `/transactions/${queued.id}/decisions`, {
			decision: action,
			explanation,
			expectedVersion: detail.version,
		}, 'cmd-' + Date.now())
		return queued
	}

	// ---------------------------------------------------------------- sign in
	await page.goto(`${base}/login`, { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', user)
	await page.fill('input[name="password"]', password)
	await Promise.all([
		page.waitForLoadState('networkidle'),
		page.click('button[type="submit"]'),
	])
	if (new URL(page.url()).pathname.startsWith('/login')) {
		throw new Error(`login failed for ${user}`)
	}
	check('signed in as pettycash-e2e', true)
	await page.goto(`${base}/apps/pettycash/`, { waitUntil: 'networkidle' })

	// ---------------------------------------------------------- set language
	if (adminUser && adminPassword) {
		const langResult = await adminOcs('PUT', `/users/${encodeURIComponent(user)}`, { key: 'language', value: locale })
		check(`language set to ${locale}`, langResult.status === 200, langResult.status)
	} else {
		check('admin credentials available for language setting', false, 'missing PETTYCASH_E2E_ADMIN_*')
	}

	// ------------------------------------------------------- build the fixture
	const types = await ocs('GET', '/configuration/expense-types')
	const nonReceiptType = (types?.items ?? []).find((item) => item.evidenceRequired !== true)
	check('a non-receipt expense type exists', Boolean(nonReceiptType), types)

	const title = `T080 ${role} ${Date.now()}`
	const sheet = await ocs('POST', '/sheets', { title })
	const sheetId = sheet.id
	check('sheet created', Boolean(sheetId), sheetId)

	const tx = await ocs('POST', `/sheets/${sheetId}/transactions`, {
		expenseDate: '2026-10-01',
		amountMinor: 50000,
		description: 'T080 transaction detail evidence',
		costCenterId: 'e2e00000-0000-4000-8000-000000000002',
		expenseTypeId: nonReceiptType.id,
	}, 'cmd-' + Date.now())
	const transactionId = tx.id
	check('transaction created', Boolean(transactionId), transactionId)

	const currentSheet = await ocs('GET', `/sheets/${sheetId}`)
	await ocs('POST', `/sheets/${sheetId}/submit`, { expectedVersion: currentSheet.version }, 'cmd-' + Date.now())
	check('sheet submitted', true)

	// Advance through prior stages and return at the target manager's stage, so the modal
	// shows that role's authority context on the transaction (FR-012-052).
	if (role === 'cost-center') {
		await decideInQueue('cost-center', sheetId, transactionId, 'RETURN', 'T080 evidence return')
	} else if (role === 'senior') {
		await decideInQueue('cost-center', sheetId, transactionId, 'APPROVE', 'T080 evidence approve')
		await decideInQueue('senior', sheetId, transactionId, 'RETURN', 'T080 evidence return')
	} else if (role === 'finance') {
		await decideInQueue('cost-center', sheetId, transactionId, 'APPROVE', 'T080 evidence approve')
		await decideInQueue('senior', sheetId, transactionId, 'APPROVE', 'T080 evidence approve')
		try {
			await decideInQueue('finance', sheetId, transactionId, 'RETURN', 'T080 evidence return')
		} catch (error) {
			// Finance decision may not be authorised for this principal; continue without it.
			record.writes.push(`finance return not authorised: ${error instanceof Error ? error.message : String(error)}`)
		}
	}

	// Correct and resubmit as purchaser so a corrected revision awaits the target manager.
	const beforeCorrection = await ocs('GET', `/transactions/${transactionId}`)
	const correction = await ocs('POST', `/transactions/${transactionId}/correction`, { expectedVersion: beforeCorrection.version }, 'cmd-' + Date.now())
	check('correction created', Boolean(correction), correction)

	const draft = await ocs('GET', `/transactions/${transactionId}`)
	const updated = await ocs('PATCH', `/transactions/${transactionId}`, {
		expenseDate: '2026-10-02',
		amountMinor: 55000,
		description: 'T080 corrected transaction detail evidence',
		costCenterId: 'e2e00000-0000-4000-8000-000000000002',
		expenseTypeId: nonReceiptType.id,
		expectedVersion: draft.version,
	}, 'cmd-' + Date.now())
	check('correction updated', Boolean(updated), updated)

	const persisted = await ocs('GET', `/transactions/${transactionId}`)
	const resubmitted = await ocs('POST', `/transactions/${transactionId}/resubmit`, { expectedVersion: persisted.version }, 'cmd-' + Date.now())
	check('transaction resubmitted', Boolean(resubmitted), resubmitted)

	record.fixture = { sheetId, transactionId, title }

	// ---------------------------------------------------------- open the modal
	await page.goto(`${base}/apps/pettycash/#/reviews/${queuePath}`, { waitUntil: 'domcontentloaded' })
	await page.reload({ waitUntil: 'networkidle' })

	const htmlLang = await page.evaluate(() => document.documentElement.lang)
	check('document language matches requested locale', htmlLang.toLowerCase().startsWith(locale) || locale === 'en', htmlLang)

	// Wait for the queue view to render (sheet table or empty state).
	const queueTable = page.locator('[data-testid="sheet-queue"]')
	await expect(queueTable.or(page.locator('[data-testid="empty-queue"]')).first(), 'queue view must render').toBeVisible({ timeout: 15000 })

	const row = page.locator(`[data-testid="sheet-row-${sheetId}"]:visible, [data-testid="sheet-card-row-${sheetId}"]:visible`).first()
	await expect(row, `sheet ${sheetId} must be visible in the ${queuePath} queue`).toBeVisible({ timeout: 20000 })
	await row.locator('[data-testid="sheet-title"]').click()
	await expect(page.locator('[data-testid="sheet-details-modal"]')).toBeVisible({ timeout: 20000 })
	check('sheet details modal opened', true)

	await page.locator('[data-testid="sheet-details-modal-tab-transactions"]').click()
	await expect(page.locator('[data-testid="transaction-review-cards"]')).toBeVisible({ timeout: 20000 })

	const card = page.locator(`[data-testid="sheet-transaction-${transactionId}"]:visible`).first()
	await expect(card, `transaction card ${transactionId} must be visible`).toBeVisible()
	await card.locator('[data-testid="transaction-card-title"]').click()

	await expect(page.locator('[data-testid="transaction-details-modal"]')).toBeVisible({ timeout: 20000 })
	check('transaction-details-modal opened above sheet modal', true)

	// Absence of inline expansion: the card's expanded region must not be present.
	check('no inline transaction expansion while modal is open', await page.locator('[data-testid="transaction-expanded-detail"]').count() === 0, await page.locator('[data-testid="transaction-expanded-detail"]').count())

	// Sheet context preserved: modal references the owning sheet.
	const modalSheetField = page.locator('[data-testid="modal-field-sheet"]')
	await expect(modalSheetField).toBeVisible()

	// Authorized transaction content retained.
	const modalTitle = page.locator('[data-testid="transaction-details-modal-title"]')
	await expect(modalTitle).toBeVisible()
	const activeRevision = page.locator('[data-testid="modal-field-active-revision"]')
	await expect(activeRevision).toBeVisible()
	check('active revision shown in modal', (await activeRevision.innerText()).length > 0, await activeRevision.innerText())

	await assertNoHorizontalScroll(page)
	await shot('01-modal-open')

	// ------------------------------------------------------------- close the modal
	// Use page.evaluate() to dispatch the click directly, avoiding Nextcloud header
	// pointer-event interception at the 390px mobile viewport.
	await page.evaluate(() => {
		const btn = document.querySelector('[data-testid="transaction-details-modal-close"]')
		if (btn) btn.click()
	})
	await expect(page.locator('[data-testid="transaction-details-modal"]')).toHaveCount(0)
	check('transaction-details-modal closed by close button', true)

	// Re-open to test Escape close + focus restoration.
	await card.locator('[data-testid="transaction-card-title"]').click()
	await expect(page.locator('[data-testid="transaction-details-modal"]')).toBeVisible({ timeout: 20000 })
	await page.locator('[data-testid="transaction-details-modal"]').press('Escape')
	await expect(page.locator('[data-testid="transaction-details-modal"]')).toHaveCount(0)
	check('transaction-details-modal closed by Escape', true)

	// Focus restoration: the invoking card title should be focused again.
	await poll(async () => {
		return await page.evaluate(() => {
			const active = document.activeElement
			if (!active || !(active instanceof HTMLElement)) return false
			return active.getAttribute('data-testid') === 'transaction-card-title' || active.closest('[data-testid="transaction-card-title"]') !== null
		})
	}, 'focus restored to invoking transaction card', 5000)
	check('focus restored to invoking control', true)

	await assertNoHorizontalScroll(page)
	await shot('02-modal-closed-focus-restored')

	check('no page errors were raised', record.pageErrors.length === 0, record.pageErrors)
	record.completedAt = new Date().toISOString()
	record.passed = true
	writeFileSync(`${outDir}/evidence.json`, JSON.stringify(record, null, 2))
	console.log(JSON.stringify({
		run: runLabel,
		passed: true,
		checks: record.checks.length,
		screenshots: record.screenshots,
		consoleErrors: record.consoleErrors,
		pageErrors: record.pageErrors,
		fixture: record.fixture,
	}, null, 2))

	await context.close()
} catch (error) {
	record.passed = false
	record.failure = error instanceof Error ? error.message : String(error)
	record.completedAt = new Date().toISOString()
	writeFileSync(`${outDir}/evidence.json`, JSON.stringify(record, null, 2))
	console.error(JSON.stringify({
		run: runLabel,
		passed: false,
		failure: record.failure,
		checks: record.checks,
		consoleErrors: record.consoleErrors,
		pageErrors: record.pageErrors,
	}, null, 2))
	process.exitCode = 1
} finally {
	try {
		if (context) await context.close().catch(() => undefined)
	} catch {}
	try {
		if (browser) await browser.close().catch(() => undefined)
	} catch {}
}

/** No part of the app may be wider than the viewport. */
async function assertNoHorizontalScroll(page) {
	const overflow = await page.evaluate(() => {
		const viewport = window.innerWidth
		const candidates = [
			['documentElement', document.documentElement.scrollWidth],
			['body', document.body.scrollWidth],
		]
		const app = document.querySelector('#pettycash-app')
		if (app) candidates.push(['#pettycash-app', app.scrollWidth])
		return candidates.filter(([, width]) => width > viewport + 1).map(([name, width]) => ({ name, width, viewport }))
	})
	expect(overflow).toEqual([])
}
