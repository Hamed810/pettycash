/**
 * Shared live-lab fixture helpers for Feature 012 browser acceptance.
 *
 * The app-local `vendor/symfony/console` currently shadows Nextcloud's own Console 6.4
 * and breaks `occ` (including `scripts/dev/occ user:setting ...`). Language switching
 * therefore uses Nextcloud's admin provisioning API, which changes the same
 * `core lang` user setting through an authorised HTTP surface. This is recorded as a
 * verification deviation; it is not a product change.
 */

import { expect, type Page } from '@playwright/test'
import { mkdirSync, readFileSync, existsSync } from 'node:fs'
import { join } from 'node:path'

const BASE_URL = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'

function envValue(key: string): string {
	const path = join(process.cwd(), '.env.testing')
	if (!existsSync(path)) throw new Error('.env.testing is missing')
	for (const line of readFileSync(path, 'utf8').split('\n')) {
		const trimmed = line.trim()
		if (trimmed === '' || trimmed.startsWith('#')) continue
		const separator = trimmed.indexOf('=')
		if (separator === -1) continue
		if (trimmed.slice(0, separator).trim() === key) {
			return trimmed.slice(separator + 1).trim().replace(/^["']|["']$/g, '')
		}
	}
	throw new Error(`${key} missing from .env.testing`)
}

/** Set the E2E principal's Nextcloud UI language through the admin provisioning API. */
export async function setLanguage(language: 'en' | 'fa'): Promise<void> {
	const user = envValue('PETTYCASH_E2E_USER')
	const admin = envValue('PETTYCASH_E2E_ADMIN_USER')
	const password = envValue('PETTYCASH_E2E_ADMIN_PASSWORD')
	const auth = Buffer.from(`${admin}:${password}`).toString('base64')
	const response = await fetch(`${BASE_URL}/ocs/v2.php/cloud/users/${encodeURIComponent(user)}`, {
		method: 'PUT',
		headers: {
			Authorization: `Basic ${auth}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
			'Content-Type': 'application/x-www-form-urlencoded',
		},
		body: new URLSearchParams({ key: 'language', value: language }),
	})
	expect(response.status, `setting language ${language} must succeed`).toBe(200)
}

/** Best-effort restoration so a failed run does not leave the shared principal in `fa`. */
export async function restoreEnglish(): Promise<void> {
	try {
		await setLanguage('en')
	} catch {
		// A failed restore is reported by the next run's explicit `setLanguage('en')`.
	}
}

export type OcsResult = { status: number, json: any }

/**
 * A relative `fetch` only works once the tab is on the app origin. The first OCS call in a
 * test can run before any navigation, so open the app shell first rather than letting the
 * request resolve against `about:blank`.
 */
async function ensureAppOrigin(page: Page): Promise<void> {
	try {
		if (new URL(page.url()).origin === new URL(BASE_URL).origin) return
	} catch {
		// `about:blank` and other non-URL pages fall through to the navigation below.
	}
	await page.goto('/apps/pettycash/#/sheets', { waitUntil: 'domcontentloaded' })
}

/** OCS request from the signed-in browser session, preserving its cookie and CSRF context. */
export async function ocs(page: Page, method: string, path: string, body?: unknown, commandId?: string): Promise<OcsResult> {
	await ensureAppOrigin(page)
	const headers: Record<string, string> = {
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
	if (method !== 'GET') headers['Content-Type'] = 'application/json'
	if (commandId !== undefined) headers['X-PettyCash-Command-ID'] = commandId
	const response = await page.request.fetch(`/ocs/v2.php/apps/pettycash/api/v1${path}`, {
		method,
		headers,
		data: body === undefined ? undefined : JSON.stringify(body),
	})
	const text = await response.text().catch(() => null)
	const json = text ? JSON.parse(text) : null
	return { status: response.status(), json, text }
}

export function data(result: OcsResult): any {
	return result.json?.ocs?.data
}

export function commandId(): string {
	return crypto.randomUUID()
}

export type ReferenceData = { costCenterId: string, expenseTypeId: string }

/** The established E2E cost centre and a non-receipt expense type. */
export async function referenceData(page: Page): Promise<ReferenceData> {
	const centres = await ocs(page, 'GET', '/configuration/cost-centers')
	expect(centres.status, JSON.stringify(centres.json)).toBe(200)
	const centre = (data(centres)?.items ?? []).find((item: any) => item.code === 'E2E-CC-1')
	expect(centre?.id, 'E2E-CC-1 cost centre must exist').toBeTruthy()

	const types = await ocs(page, 'GET', '/configuration/expense-types')
	expect(types.status, JSON.stringify(types.json)).toBe(200)
	const type = (data(types)?.items ?? []).find((item: any) => item.title === 'Contract Fixture Expense Type')
	expect(type?.id, 'a non-receipt expense type must exist').toBeTruthy()

	return { costCenterId: centre.id, expenseTypeId: type.id }
}

export type SheetFixture = { sheetId: string, transactionIds: string[], title: string }

/** Create a sheet and its transactions as the signed-in purchaser, without submitting it. */
export async function createSheet(
	page: Page,
	title: string,
	descriptions: string[],
	options: { receiptRequired?: boolean } = {}
): Promise<SheetFixture> {
	const refs = await referenceData(page)
	let expenseTypeId = refs.expenseTypeId
	if (options.receiptRequired === true) {
		const types = await ocs(page, 'GET', '/configuration/expense-types')
		const required = (data(types)?.items ?? []).find((item: any) => item.evidenceRequired === true)
		expect(required?.id, 'a receipt-required expense type must exist').toBeTruthy()
		expenseTypeId = required.id
	}

	const sheet = await ocs(page, 'POST', '/sheets', { title })
	expect(sheet.status, JSON.stringify(sheet.json)).toBeLessThan(300)
	const sheetData = data(sheet)
	expect(sheetData, 'sheet creation must return an OCS data envelope').toBeTruthy()
	const sheetId = sheetData?.id
	expect(sheetId, 'sheet creation must return an id').toBeTruthy()
	const sheetStatus = sheetData?.status
	expect(sheetStatus, 'sheet creation must return a status').toBeTruthy()
	expect(String(sheetStatus).toUpperCase(), 'sheet must be editable (OPEN) before adding transactions').toBe('OPEN')

	const transactionIds: string[] = []
	for (const description of descriptions) {
		const tx = await ocs(page, 'POST', `/sheets/${sheetId}/transactions`, {
			expenseDate: '2026-10-01',
			amountMinor: 50000,
			description,
			costCenterId: refs.costCenterId,
			expenseTypeId,
		}, commandId())
		expect(tx.status, JSON.stringify(tx.json)).toBeLessThan(300)
		const txData = data(tx)
		expect(txData, 'transaction creation must return an OCS data envelope').toBeTruthy()
		const txId = txData?.id
		expect(txId, 'transaction creation must return an id').toBeTruthy()
		transactionIds.push(txId)
	}

	return { sheetId, transactionIds, title }
}

export async function sheetDetail(page: Page, sheetId: string): Promise<any> {
	const response = await ocs(page, 'GET', `/sheets/${sheetId}`)
	expect(response.status, JSON.stringify(response.json)).toBe(200)
	return data(response)
}

export async function transactionDetail(page: Page, transactionId: string): Promise<any> {
	const response = await ocs(page, 'GET', `/transactions/${transactionId}`)
	expect(response.status, JSON.stringify(response.json)).toBe(200)
	return data(response)
}

export async function submitSheet(page: Page, sheetId: string): Promise<void> {
	const sheet = await sheetDetail(page, sheetId)
	const response = await ocs(page, 'POST', `/sheets/${sheetId}/submit`, { expectedVersion: sheet.version }, commandId())
	expect(response.status, JSON.stringify(response.json)).toBeLessThan(300)
}

/** Walk every queue page so shared-lab rows cannot hide ours. */
export async function findInQueue(page: Page, stage: string, sheetId: string, transactionId?: string): Promise<any> {
	for (let pageNumber = 1; pageNumber <= 20; pageNumber++) {
		const response = await ocs(page, 'GET', `/queues/${stage}?page=${pageNumber}&pageSize=100`)
		expect(response.status, JSON.stringify(response.json)).toBe(200)
		const items = data(response)?.items ?? []
		const found = items.find((item: any) => item.sheetId === sheetId
			&& (transactionId === undefined || item.id === transactionId))
		if (found) return found
		if (items.length < 100) break
	}
	throw new Error(`no ${stage}-queue transaction for sheet ${sheetId}${transactionId ? ` and transaction ${transactionId}` : ''}`)
}

export async function decide(
	page: Page,
	stage: string,
	sheetId: string,
	action: 'APPROVE' | 'REJECT' | 'RETURN',
	explanation: string,
	transactionId?: string
): Promise<void> {
	const queued = await findInQueue(page, stage, sheetId, transactionId)
	const detail = await transactionDetail(page, queued.id)
	const response = await ocs(page, 'POST', `/transactions/${queued.id}/decisions`, {
		decision: action,
		explanation,
		expectedVersion: detail.version,
	}, commandId())
	expect(response.status, `decision ${action} must succeed: ${JSON.stringify(response.json)}`).toBeLessThan(300)
}

/**
 * Create the working correction, edit it, and resubmit it.
 *
 * The correction endpoint creates the draft revision; the PATCH persists the edited values
 * into a new working revision; the resubmit activates it and restarts review at Cost Center.
 * Each step uses the version read immediately before it.
 */
export async function correctAndResubmit(
	page: Page,
	transactionId: string,
	changes: { amountMinor: number, description: string, expenseDate?: string }
): Promise<void> {
	const refs = await referenceData(page)
	const beforeCorrection = await transactionDetail(page, transactionId)
	const correction = await ocs(page, 'POST', `/transactions/${transactionId}/correction`, {
		expectedVersion: beforeCorrection.version,
	}, commandId())
	expect(correction.status, `correction must succeed: ${JSON.stringify(correction.json)}`).toBeLessThan(300)

	const draft = await transactionDetail(page, transactionId)
	const updated = await ocs(page, 'PATCH', `/transactions/${transactionId}`, {
		expenseDate: changes.expenseDate ?? draft.expenseDate ?? '2026-10-02',
		amountMinor: changes.amountMinor,
		description: changes.description,
		costCenterId: refs.costCenterId,
		expenseTypeId: refs.expenseTypeId,
		expectedVersion: draft.version,
	}, commandId())
	expect(updated.status, `correction update must succeed: ${JSON.stringify(updated.json)}`).toBeLessThan(300)

	const persisted = await transactionDetail(page, transactionId)
	const resubmitted = await ocs(page, 'POST', `/transactions/${transactionId}/resubmit`, {
		expectedVersion: persisted.version,
	}, commandId())
	expect(resubmitted.status, `resubmission must succeed: ${JSON.stringify(resubmitted.json)}`).toBeLessThan(300)
}

/** Upload an evidence file against a transaction from the signed-in browser session. */
export async function uploadEvidence(page: Page, transactionId: string, name: string): Promise<string> {
	const id = commandId()
	const response = await page.request.fetch(`/ocs/v2.php/apps/pettycash/api/v1/transactions/${transactionId}/evidence`, {
		method: 'POST',
		headers: {
			'OCS-APIRequest': 'true',
			'Accept': 'application/json',
			'X-PettyCash-Command-ID': id
		},
		multipart: {
			file: { name: `${name}.pdf`, mimeType: 'application/pdf', buffer: Buffer.from(`evidence content for ${name}`) }
		}
	})
	if (!response.ok()) {
		const text = await response.text().catch(() => null)
		throw new Error(`evidence upload (${name}) failed: ${response.status()} ${text ?? ''}`)
	}
	const json = await response.json().catch(() => null)
	return json?.ocs?.data?.id
}

/** Deactivate submitted evidence (sheet no longer open) from the signed-in browser session. */
export async function deactivateEvidence(page: Page, evidenceId: string): Promise<void> {
	const id = commandId()
	const response = await page.request.fetch(`/ocs/v2.php/apps/pettycash/api/v1/evidence/${evidenceId}`, {
		method: 'DELETE',
		headers: {
			'OCS-APIRequest': 'true',
			'Accept': 'application/json',
			'X-PettyCash-Command-ID': id
		}
	})
	if (!response.ok()) {
		const text = await response.text().catch(() => null)
		throw new Error(`evidence deactivation (${evidenceId}) failed: ${response.status()} ${text ?? ''}`)
	}
}

/** Open the sheet's review modal from the current stage queue. */
export async function openSheetInQueue(page: Page, stage: string, sheetId: string): Promise<void> {
	await hardNavigate(page, `/apps/pettycash/#/reviews/${stage}`)
	const row = page.locator(`[data-testid="sheet-row-${sheetId}"]:visible`)
	const card = page.locator(`[data-testid="sheet-card-row-${sheetId}"]:visible`)
	await expect(row.or(card).first(), `sheet ${sheetId} must be visible in the ${stage} queue`).toBeVisible({ timeout: 20000 })
	const target = (await row.count()) > 0 ? row.first() : card.first()
	await target.locator('[data-testid="sheet-title"]').click()
	await expect(page.locator('[data-testid="sheet-details-modal"]')).toBeVisible({ timeout: 20000 })
	const transactionTab = page.locator('[data-testid="sheet-details-modal-tab-transactions"]')
	if (await transactionTab.count() > 0) await transactionTab.click()
	await expect(page.locator('[data-testid="transaction-review-cards"]')).toBeVisible({ timeout: 20000 })
}

export function iterationDir(task: string): string {
	const dir = join(process.cwd(), 'artifacts', 'visual-review', task, '2026-12-11-acceptance')
	mkdirSync(dir, { recursive: true })
	return dir
}

export async function shot(page: Page, task: string, name: string): Promise<void> {
	await page.screenshot({ path: join(iterationDir(task), `${name}.png`), fullPage: false })
}

/**
 * A same-URL `goto` is a no-op for the SPA, and a hash-only change does not reload the document.
 * Acceptance flows mutate data and switch the Nextcloud UI language behind the page's back, so
 * every navigation that must observe those changes reloads the document.
 */
export async function hardNavigate(page: Page, url: string): Promise<void> {
	await page.goto(url, { waitUntil: 'domcontentloaded' })
	await page.reload({ waitUntil: 'networkidle' })
}

/** No part of the app may be wider than the viewport (FR-012-011/FR-071). */
export async function assertNoHorizontalScroll(page: Page): Promise<void> {
	const overflow = await page.evaluate(() => {
		const viewport = window.innerWidth
		const candidates: Array<[string, number]> = [
			['documentElement', document.documentElement.scrollWidth],
			['body', document.body.scrollWidth],
		]
		const app = document.querySelector('#pettycash-app')
		if (app) candidates.push(['#pettycash-app', app.scrollWidth])
		return candidates.filter(([, width]) => width > viewport + 1).map(([name, width]) => ({ name, width, viewport }))
	})
	expect(overflow).toEqual([])
}

/** Apply the approved Nextcloud dark theme at runtime, as the existing evidence runners do. */
export async function setDarkTheme(page: Page): Promise<void> {
	await page.evaluate(() => document.documentElement.setAttribute('data-theme-dark', 'true'))
}
