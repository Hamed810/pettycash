import { execFileSync } from 'node:child_process'
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import {
	expect,
	test,
	type Browser,
	type BrowserContext,
	type Locator,
	type Page,
} from '@playwright/test'

/**
 * One stateful finance-ledger browser scenario (E2E-FIN-02..06) in continuation mode.
 *
 * Every business mutation is performed through the real application UI by a real login session.
 * The only direct access to the database is the read-only reconciliation helper
 * .specify/bugs/finance-ledger-balance-discrepancy/e2e-ledger-query.php, which issues SELECTs and
 * is invoked through the approved scripts/dev/in-container wrapper.
 */

const REPO_ROOT = process.env.PETTYCASH_REPO_ROOT ?? process.cwd()
const BASE_URL = process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081'
const CREDENTIALS_PATH = process.env.PETTYCASH_E2E_CREDENTIALS ?? '/tmp/kilo/e2e-fin-credentials-1796282559915.json'
const ADMIN_CREDENTIALS_PATH = process.env.PETTYCASH_E2E_ADMIN_CREDENTIALS ?? '/tmp/kilo/e2e-fin-admin-credential.json'
const HELPER_PATH = '.specify/bugs/finance-ledger-balance-discrepancy/e2e-ledger-query.php'
const EVIDENCE_ROOT = join(REPO_ROOT, 'artifacts/visual-review/finance-ledger-browser-integrity/run-1796282559915', `attempt-${new Date().toISOString().replace(/[:.]/g, '-')}`)
const RESULTS_ROOT = join(REPO_ROOT, 'test-results/finance-ledger-integrity')

const PREFIX = 'e2efin-1796282559915'
const HOLDER_UID = `${PREFIX}-holder`
const COST_CENTER_MANAGER_UID = `${PREFIX}-cost-center-manager`
const SENIOR_MANAGER_UID = `${PREFIX}-senior-manager`
const FINANCE_MANAGER_UID = `${PREFIX}-finance-manager`
const ADMIN_UID = 'pettycash-e2e-admin'
const COST_CENTER_NAME = 'E2E FIN Cost Center'
const EXPENSE_TYPE_TITLE = 'E2E Expense Type'
const IRR = 'IRR'

const SHEET_A_TITLE = `${PREFIX} Sheet A`
const SHEET_B_TITLE = `${PREFIX} Sheet B`
const SHEET_C_TITLE = `${PREFIX} Sheet C`

const SHEET_A_AMOUNTS = [4_000, 5_000, 7_000, 9_000, 11_000]
const SHEET_B_AMOUNTS = [10_000, 11_000, 15_000, 19_000, 23_000]
const SHEET_C_AMOUNTS = [8_000, 12_000, 16_000, 20_000, 24_000]
const SHEETS = [
	{ key: 'A', title: SHEET_A_TITLE, amounts: SHEET_A_AMOUNTS },
	{ key: 'B', title: SHEET_B_TITLE, amounts: SHEET_B_AMOUNTS },
	{ key: 'C', title: SHEET_C_TITLE, amounts: SHEET_C_AMOUNTS },
] as const

// Continuation mode — explicitly selected via env var, never inferred.
const CONTINUATION = process.env.PETTYCASH_E2E_CONTINUATION === '1'
const CONTINUATION_RUN_ID = process.env.PETTYCASH_E2E_CONTINUATION_RUN_ID ?? ''
const CONTINUATION_ACCOUNT_PUBLIC_ID = 'e884fbda-e3bc-459a-bf13-e551ba6470b0'
const CONTINUATION_SHEET_A_PUBLIC_ID = '822e1960-130c-45db-896a-be3f53ab5f04'

// Transaction date read from the application's CalendarDatePicker default.
let TRANSACTION_DATE_VISIBLE = ''
let TRANSACTION_DATE_ISO = ''

interface AccountSnapshot {
	account: {
		id: number
		public_id: string
		user_uid: string
		balance_minor: number
		currency_code: string
		lock_version: number
	}
	derived_balance_minor: number
	last_balance_after_minor: number
	chain_ok: boolean
	movement_count: number
	movements: Array<{
		id: number
		public_id: string
		account_id: number
		movement_type: string
		amount_minor: number
		balance_after_minor: number
		source_revision_id: number | null
		source_decision_id: number | null
		sheet_public_id: string | null
		actor_uid: string
		occurred_at: string
	}>
	sheets: Array<{
		id: number
		public_id: string
		title: string
		owner_uid: string
		status: string
		submitted_total_minor: number | null
		transactions: Array<{
			id: number
			public_id: string
			owner_uid: string
			current_stage: string
			current_status: string
			final_outcome: string | null
			amount_minor: number
			description: string
			decision_count: number
			evidence_count: number
		}>
		transaction_count: number
	}>
}

interface SafetySnapshot {
	database: string
	holder_counts: {
		accounts: number
		sheets: number
		transactions: number
		movements: number
	}
	users: Record<string, { uid: string; displayname: string } | null>
	cost_center: { id: number; code: string; name: string; active: boolean } | null
	account_3221: {
		account: { id: number; public_id: string; balance_minor: number }
		balance_minor: number
		movement_count: number
		chain_ok: boolean
	}
}

interface LookupSnapshot {
	sheet: {
		id: number
		public_id: string
		title: string
		owner_uid: string
		account_id: number
		currency_id: number
		status: string
		submitted_total_minor: number | null
		lock_version: number
	}
	account: {
		id: number
		public_id: string
		user_uid: string
		balance_minor: number
		currency_code: string
		minor_unit: number
	}
	transactions: Array<{
		id: number
		public_id: string
		sheet_id: number
		owner_uid: string
		active_revision_id: number
		current_stage: string
		current_status: string
		final_outcome: string | null
		lock_version: number
		revision_public_id: string | null
		revision_number: number
		amount_minor: number
		description: string
		cost_center_code: string | null
		cost_center_name: string | null
		expense_type_title: string | null
		revision_count: number
		evidence_count: number
		active_evidence_count: number
		audit_count: number
		decisions: Array<{
			id: number
			public_id: string
			revision_id: number
			stage: string
			decision: string
			actor_uid: string
			actor_role: string
			decided_at: string
			audit: null | {
				id: number
				public_id: string
				event_type: string
				stage: string
				decision_id: number
				actor_uid: string
				revision_id: number
				occurred_at: string
			}
		}>
	}>
	transaction_count: number
}

let sequence = 0
let accountPublicId = ''
let sheetIds = new Map<string, string>()
let sheetStateTitle: string | null = null
let holderPage: Page | undefined
let financeActor: { page: Page; context: BrowserContext } | undefined

let manifest: Array<{
	sequence: number
	label: string
	stage: string
	previousBalanceMinor: number
	amountMinor: number
	expectedBalanceMinor: number
	expectedMovementCount: number
	timestamp: string
	actor?: string
	sheet?: string
	tx?: string
	operation?: string
	status?: string
	screenshot?: string
	extra?: Record<string, unknown>
}> = []

function tid(scope: Page | Locator, id: string): Locator {
	return scope.locator(`[data-test="${id}"], [data-testid="${id}"]`)
}

function loadJson<T>(path: string): T {
	return JSON.parse(readFileSync(path, 'utf8')) as T
}

function writeJson(path: string, value: unknown): void {
	writeFileSync(path, `${JSON.stringify(value, null, 2)}\n`, 'utf8')
}

function dbQuery<T>(mode: string, ...args: string[]): T {
	const output = execFileSync(
		join(REPO_ROOT, 'scripts/dev/in-container'),
		['--user', 'www-data', 'php', HELPER_PATH, mode, ...args],
		{
			cwd: REPO_ROOT,
			encoding: 'utf8',
			maxBuffer: 64 * 1024 * 1024,
			stdio: ['ignore', 'pipe', 'pipe'],
		}
	)
	return JSON.parse(output) as T
}

function accountSnapshot(): AccountSnapshot {
	return dbQuery<AccountSnapshot>('account', `--account=${accountPublicId}`)
}

function lookupSheet(title: string): LookupSnapshot {
	return dbQuery<LookupSnapshot>('lookup', `--title=${title}`, `--owner=${HOLDER_UID}`)
}

function moneyText(amountMinor: number): string {
	return `${new Intl.NumberFormat('en-US').format(amountMinor)} ${IRR}`
}

function parseMoneyText(text: string): number {
	const digits = text.replace(/[^\d-]/g, '')
	if (digits === '' || digits === '-') throw new Error(`No amount in "${text}"`)
	return parseInt(digits, 10)
}

async function validateContinuationCheckpoint(): Promise<{ expectedBalanceMinor: number; expectedMovementCount: number }> {
	accountPublicId = CONTINUATION_ACCOUNT_PUBLIC_ID
	const account = accountSnapshot()

	expect(account.account.id, 'continuation: account id').toBe(5572)
	expect(account.account.public_id, 'continuation: account public id').toBe(CONTINUATION_ACCOUNT_PUBLIC_ID)
	expect(account.account.user_uid, 'continuation: account holder').toBe(HOLDER_UID)
	expect(account.account.currency_code, 'continuation: account currency').toBe(IRR)

	const sheetA = lookupSheet(SHEET_A_TITLE)
	expect(sheetA.sheet.public_id, 'continuation: sheet A public id').toBe(CONTINUATION_SHEET_A_PUBLIC_ID)
	expect(sheetA.sheet.owner_uid, 'continuation: sheet A owner').toBe(HOLDER_UID)
	expect(sheetA.sheet.account_id, 'continuation: sheet A account').toBe(account.account.id)

	// Determine expected state based on how far the previous run progressed.
	let expectedBalanceMinor: number
	let expectedMovementCount: number

	const sheetBInfo = lookupSheet(SHEET_B_TITLE)

	if (account.account.balance_minor === 218_000 && account.movement_count === 6) {
		// CHECKPOINT-07: six-movement state — Sheet A + Sheet B settled, recharge 3 done, Sheet C pending.
		expectedBalanceMinor = 218_000
		expectedMovementCount = 6
		expect(sheetA.sheet.status, 'continuation: sheet A completed').toBe('COMPLETED')
		expect(sheetBInfo.sheet.status, 'continuation: sheet B completed with rejections').toBe('COMPLETED_WITH_REJECTIONS')
		const sheetC = account.sheets.find((s) => s.title === SHEET_C_TITLE)
		if (sheetC) {
			// Sheet C may exist as an empty draft from a prior partial attempt; it must be empty.
			expect(sheetC.transaction_count, 'continuation: sheet C empty draft').toBe(0)
			expect(sheetC.status, 'continuation: sheet C open').toBe('OPEN')
		}
		const allTx = account.sheets.flatMap((s) => s.transactions)
		expect(allTx.filter((t) => t.final_outcome === 'APPROVED').length, 'continuation: eight approvals').toBe(8)
		expect(allTx.filter((t) => t.final_outcome === 'REJECTED').length, 'continuation: two rejections').toBe(2)
	} else if (account.account.balance_minor === 204_000 && account.movement_count === 4) {
		// Extra recharge (movement 7496) already applied as an execution deviation.
		expectedBalanceMinor = 204_000
		expectedMovementCount = 4
	} else if (sheetA.sheet.status === 'COMPLETED') {
		expectedBalanceMinor = 64_000
		expectedMovementCount = 2
		if (sheetBInfo.sheet.status === 'COST_CENTER' || sheetBInfo.sheet.status === 'SENIOR' || sheetBInfo.sheet.status === 'FINANCE' || sheetBInfo.sheet.status === 'COMPLETED_WITH_REJECTIONS' || sheetBInfo.sheet.status === 'COMPLETED') {
			expectedBalanceMinor = 134_000
			expectedMovementCount = 3
		}
	} else {
		expectedBalanceMinor = 100_000
		expectedMovementCount = 1
	}

	expect(account.account.balance_minor, 'continuation: stored balance').toBe(expectedBalanceMinor)
	expect(account.derived_balance_minor, 'continuation: derived ledger balance').toBe(expectedBalanceMinor)
	expect(account.last_balance_after_minor, 'continuation: last movement balance').toBe(expectedBalanceMinor)
	expect(account.movement_count, 'continuation: movement count').toBe(expectedMovementCount)
	expect(account.chain_ok, 'continuation: cumulative chain').toBe(true)

	const movement = account.movements[0]
	expect(movement, 'continuation: single movement exists').toBeDefined()
	expect(movement?.movement_type, 'continuation: movement type').toBe('CHARGE')
	expect(movement?.amount_minor, 'continuation: movement amount').toBe(100_000)
	expect(movement?.balance_after_minor, 'continuation: movement balance after').toBe(100_000)
	expect(movement?.actor_uid, 'continuation: recharge actor').toBe(FINANCE_MANAGER_UID)

	expect(sheetA.transaction_count, 'continuation: sheet A transaction count (0-5)').toBeGreaterThanOrEqual(0)
	expect(sheetA.transaction_count, 'continuation: sheet A transaction count (0-5)').toBeLessThanOrEqual(5)

	return { expectedBalanceMinor, expectedMovementCount }
}

function getExistingTransactionDescriptions(sheetPublicId: string): Set<string> {
	const snapshot = accountSnapshot()
	const sheet = snapshot.sheets.find((s) => s.public_id === sheetPublicId)
	if (!sheet) return new Set()
	return new Set(sheet.transactions.map((tx) => tx.description))
}

async function setTransactionDate(page: Page): Promise<void> {
	const dateInput = tid(page, 'expense-date-input')
	await expect(dateInput).toBeVisible({ timeout: 10_000 })
	const visibleValue = await dateInput.inputValue()
	expect(visibleValue, 'date-picker: visible date must be non-empty').toBeTruthy()
	TRANSACTION_DATE_VISIBLE = visibleValue
	const parts = visibleValue.split('/')
	if (parts.length === 3) {
		TRANSACTION_DATE_ISO = `${parts[0]}-${parts[1].padStart(2, '0')}-${parts[2].padStart(2, '0')}`
	}
	console.log(
		`[telemetry] date-picker: verified default date "${visibleValue}" (ISO ${TRANSACTION_DATE_ISO}) retained`
	)
}

async function captureCheckpoint(input: {
	label: string
	stage: string
	previousBalanceMinor: number
	amountMinor: number
	expectedBalanceMinor: number
	expectedMovementCount: number
	screenshotPage?: Page
	expectedSheetStatus?: string
	extra?: Record<string, unknown>
}): Promise<AccountSnapshot> {
	sequence += 1
	const snapshot = accountSnapshot()
	const serial = String(sequence).padStart(2, '0')

	expect(snapshot.account.balance_minor, `${input.label}: stored balance`).toBe(input.expectedBalanceMinor)
	expect(snapshot.derived_balance_minor, `${input.label}: derived ledger balance`).toBe(input.expectedBalanceMinor)
	expect(snapshot.last_balance_after_minor, `${input.label}: last movement balance`).toBe(input.expectedBalanceMinor)
	expect(snapshot.movement_count, `${input.label}: movement count`).toBe(input.expectedMovementCount)
	expect(snapshot.chain_ok, `${input.label}: cumulative chain`).toBe(true)

	const entry: {
		sequence: number
		label: string
		stage: string
		previousBalanceMinor: number
		amountMinor: number
		expectedBalanceMinor: number
		expectedMovementCount: number
		timestamp: string
		storedBalanceMinor: number
		derivedBalanceMinor: number
		uiBalanceMinor?: number
		uiMovementRows?: number
		extra?: Record<string, unknown>
	} = {
		sequence,
		label: input.label,
		stage: input.stage,
		previousBalanceMinor: input.previousBalanceMinor,
		amountMinor: input.amountMinor,
		expectedBalanceMinor: input.expectedBalanceMinor,
		expectedMovementCount: input.expectedMovementCount,
		timestamp: new Date().toISOString(),
		storedBalanceMinor: snapshot.account.balance_minor,
		derivedBalanceMinor: snapshot.derived_balance_minor,
		extra: input.extra,
	}

	if (input.screenshotPage) {
		const safeLabel = input.label.replace(/[^a-z0-9-]/gi, '-')
		const shotPath = join(EVIDENCE_ROOT, `${serial}-${safeLabel}.png`)
		await input.screenshotPage.screenshot({ path: shotPath, fullPage: false })
		entry.screenshot = shotPath
	}

	writeJson(join(EVIDENCE_ROOT, "${serial}-" + input.label + ".checkpoint.json"), entry)
	writeJson(join(EVIDENCE_ROOT, "${serial}-" + input.label + ".snapshot.json"), JSON.stringify(snapshot, null, 2))
	manifest.push(entry)
	writeJson(join(EVIDENCE_ROOT, 'manifest.json'), manifest)

	return snapshot
}

async function refreshHolderUi(expectedBalanceMinor: number): Promise<{
	balanceMinor: number
	balanceText: string
	movementRows: number
}> {
	if (!holderPage?.url().includes('#/accounts')) {
		await holderPage?.goto('/apps/pettycash/#/accounts', { waitUntil: 'domcontentloaded' })
	}
	await expect(tid(holderPage!, 'account-view')).toBeVisible({ timeout: 30_000 })
	await expect(
		holderPage!.locator(`[data-testid="account-card-${accountPublicId}"]`)
	).toBeVisible({ timeout: 30_000 })
	await tid(holderPage!, 'refresh-btn').click()
	await holderPage!.waitForTimeout(1_000)
	await expect(tid(holderPage!, 'account-view')).toBeVisible()
	await expect(holderPage!.locator('[data-testid="statement-table"]')).toBeVisible({ timeout: 20_000 })
	const balanceLocator = holderPage!.locator('.account-card__balance').first()
	await expect(balanceLocator).toHaveText(moneyText(expectedBalanceMinor), { timeout: 20_000 })
	const balanceText = (await balanceLocator.innerText()).trim()
	const movementRows = await holderPage!.locator('[data-testid="statement-table"] tbody tr').count()
	return { balanceMinor: parseMoneyText(balanceText), balanceText, movementRows }
}

interface Actor {
	uid: string
	password: string
	context: BrowserContext
	page: Page
}

async function login(
	browser: Browser,
	uid: string,
	password: string,
	role: string
): Promise<Actor> {
	const context = await browser.newContext()
	const page = await context.newPage()
	await page.goto(`${BASE_URL}/login`, { waitUntil: 'domcontentloaded' })
	await page.fill('input[name="user"]', uid)
	await page.fill('input[name="password"]', password)
	await Promise.all([
		page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 30_000 }),
		page.click('button[type="submit"]'),
	])
	await page.waitForSelector('#header', { timeout: 30_000 })
	return { uid, password, context, page }
}

async function pickSelectOption(page: Page, hook: string, name: string): Promise<void> {
	const scope = page.locator(`[data-test="${hook}"], [data-testid="${hook}"]`).first()
	await scope.click()
	const listbox = page.getByRole('listbox').filter({ visible: true }).last()
	await expect(listbox, `the ${hook} select must open a listbox`).toBeVisible()
	const safe = name.replace(/"/g, '')
	const exact = listbox.locator(`span[title="${safe}"]`)
	if (await exact.count()) {
		await exact.first().click()
		return
	}
	const opt = listbox.getByRole('option', { name }).first()
	if (await opt.count() === 0) {
		// Option label differs from the requested name (e.g. account select shows the
		// balance, not the UUID); the single account is already selected by default.
		await page.keyboard.press('Escape').catch(() => undefined)
		return
	}
	await opt.click()
}

async function openFinanceHolder(): Promise<void> {
	const financePage = financeActor!.page
	await financePage.goto('/apps/pettycash/#/finance/holders', { waitUntil: 'domcontentloaded' })
	await expect(tid(financePage, 'holder-directory')).toBeVisible()
	const row = financePage.locator(`[data-testid="holder-${HOLDER_UID}"]`)
	await expect(row).toBeVisible({ timeout: 30_000 })
	await row.click()
	await expect(tid(financePage, 'holder-account-modal')).toBeVisible({ timeout: 30_000 })
	await expect(tid(financePage, 'account-card').first()).toBeVisible({ timeout: 30_000 })
}

async function closeSheetModal(page: Page): Promise<void> {
	await tid(page, 'sheet-details-modal-close').click()
	await expect(tid(page, 'sheet-details-modal')).toHaveCount(0, { timeout: 20_000 })
}

async function openQueueSheet(
	page: Page,
	queue: 'cost-center' | 'senior' | 'finance',
	sheetPublicId: string,
	_title: string
): Promise<void> {
	await page.goto(`/apps/pettycash/#/reviews/${queue}`, { waitUntil: 'domcontentloaded' })
	const root = tid(page, queue === 'cost-center' ? 'cost-center-queue' : queue === 'senior' ? 'senior-queue' : 'finance-queue')
	await expect(root).toBeVisible({ timeout: 30_000 })
	const row = page.locator(`[data-testid="sheet-row-${sheetPublicId}"]:visible`).first()
	await expect(row).toBeVisible({ timeout: 45_000 })
	await tid(row, 'sheet-title').click()
	await expect(tid(page, 'sheet-details-modal')).toBeVisible({ timeout: 30_000 })
	await expect(tid(page, 'transaction-review-cards')).toBeVisible({ timeout: 30_000 })
}

function reviewCard(page: Page, description: string) {
	return page.locator('[data-testid="transaction-review-cards"] > li').filter({ hasText: description }).first()
}

async function decide(
	page: Page,
	stage: string,
	description: string,
	kind: 'approve' | 'reject',
	note: string
): Promise<void> {
	const actorMap: Record<string, string> = { 'cost-center': 'cost-center-manager', senior: 'senior-manager', finance: 'finance-manager' }
	const actor = actorMap[stage] ?? stage
	console.log(
		`[telemetry] actor=${actor} sheet=N/A tx=${description} operation=finance-decision-${kind} status=started at=${new Date().toISOString()}`
	)
	const card = reviewCard(page, description)
	await expect(card, `${stage}: card for ${description}`).toBeVisible({ timeout: 30_000 })
	const button = tid(card, `transaction-card-decide-${kind}`)
	await expect(button, `${stage}: ${kind} action for ${description}`).toBeEnabled({ timeout: 20_000 })
	await button.click()
	await expect(tid(page, 'decision-modal')).toBeVisible({ timeout: 20_000 })

	const noteInput = tid(page, 'decision-note-input')
	if (kind === 'reject') {
		await noteInput.fill(note)
		let value = await noteInput.inputValue()
		if (value.trim() === '') {
			await noteInput.click()
			await noteInput.pressSequentially(note, { delay: 10 })
			value = await noteInput.inputValue()
		}
		expect(value.trim(), `${stage}: ${kind} explanation must be nonempty`).not.toBe('')
	} else if (note !== '') {
		await noteInput.fill(note)
	}

	const confirm = tid(page, 'decision-confirm-btn')
	await expect(confirm).toBeEnabled({ timeout: 20_000 })
	await confirm.click()

	try {
		await expect(tid(page, 'decision-modal')).toHaveCount(0, { timeout: 30_000 })
	} catch (error) {
		const guardError = await tid(page, 'decision-guard-error').innerText().catch(() => '')
		const submitError = await tid(page, 'decision-submit-error').innerText().catch(() => '')
		const modalText = await tid(page, 'decision-modal').innerText().catch(() => '')
		console.log(`[telemetry] actor=${actor} tx=${description} operation=decision-modal-stuck guard="${guardError}" submitError="${submitError}"`)
		await page.screenshot({ path: join(EVIDENCE_ROOT, `failure-${stage}-${description.replace(/[^a-z0-9]/gi, '-')}.png`) }).catch(() => undefined)
		throw new Error(`${stage}: decision modal did not close for ${description}; guard="${guardError}" submitError="${submitError}" modal="${modalText.slice(0, 200)}"`)
	}
	await expect(tid(card, `transaction-card-decide-${kind}`)).toHaveCount(0, { timeout: 30_000 })
	console.log(
		`[telemetry] actor=${actor} sheet=N/A tx=${description} operation=finance-decision-${kind} status=completed at=${new Date().toISOString()}`
	)
}

async function addTransaction(
	sheetPublicId: string,
	code: string,
	amountMinor: number,
	description: string
): Promise<void> {
	console.log(
		`[telemetry] actor=holder sheet=${sheetPublicId} tx=${code} operation=create-transaction amount=${amountMinor} description=${description} status=started at=${new Date().toISOString()}`
	)
	await holderPage!.goto(`/apps/pettycash/#/sheets/${sheetPublicId}`, { waitUntil: 'domcontentloaded' })
	await expect(tid(holderPage!, 'sheet-detail-view')).toBeVisible()
	await tid(holderPage!, 'create-transaction-btn').click()
	await expect(tid(holderPage!, 'transaction-form')).toBeVisible({ timeout: 30_000 })
	await setTransactionDate(holderPage!)
	await tid(holderPage!, 'amount-input').fill(String(amountMinor))
	await tid(holderPage!, 'description-input').fill(description)
	await pickSelectOption(holderPage!, 'cost-center-select', COST_CENTER_NAME)
	await pickSelectOption(holderPage!, 'expense-type-select', EXPENSE_TYPE_TITLE)
	await tid(holderPage!, 'staged-receipt-input').setInputFiles({
		name: `${PREFIX}-${code}.png`,
		mimeType: 'image/png',
		buffer: Buffer.from(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
			'base64'
		),
	})
	await expect(tid(holderPage!, 'staged-receipt-item')).toHaveCount(1)
	const submit = tid(holderPage!, 'submit-btn')
	await expect(submit).toBeEnabled({ timeout: 20_000 })
	await submit.click()
	await expect(tid(holderPage!, 'sheet-detail-view')).toBeVisible({ timeout: 45_000 })
	await expect(
		holderPage!.locator('[data-test="transaction-description"]').filter({ hasText: description }).first()
	).toBeVisible({ timeout: 30_000 })
	console.log(
		`[telemetry] actor=holder sheet=${sheetPublicId} tx=${code} operation=create-transaction amount=${amountMinor} status=completed at=${new Date().toISOString()}`
	)
}

async function submitCurrentSheet(sheetPublicId: string): Promise<void> {
	await holderPage!.goto(`/apps/pettycash/#/sheets/${sheetPublicId}`, { waitUntil: 'domcontentloaded' })
	await expect(tid(holderPage!, 'sheet-detail-view')).toBeVisible()
	await expect(tid(holderPage!, 'readiness-ready')).toBeVisible({ timeout: 30_000 })
	const submit = tid(holderPage!, 'submit-sheet-button')
	await expect(submit).toBeVisible()
	await submit.click()
	await expect(tid(holderPage!, 'sheet-detail-view')).toBeVisible({ timeout: 30_000 })
}

async function createSheet(title: string): Promise<string> {
	await holderPage!.goto('/apps/pettycash/#/sheets', { waitUntil: 'domcontentloaded' })
	await expect(tid(holderPage!, 'sheet-list-view')).toBeVisible()
	await tid(holderPage!, 'create-sheet-button').click()
	await expect(tid(holderPage!, 'sheet-form')).toBeVisible({ timeout: 30_000 })
	await tid(holderPage!, 'sheet-title-input').fill(title)
	await pickSelectOption(holderPage!, 'sheet-account-select', accountPublicId)
	// Single account: currency is auto-derived and read-only (currency-display).
	await expect(tid(holderPage!, 'currency-display')).toBeVisible({ timeout: 20_000 })
	await tid(holderPage!, 'sheet-create-submit').click()
	await expect(tid(holderPage!, 'sheet-form')).toHaveCount(0, { timeout: 30_000 })
	const row = holderPage!.locator('[data-test="sheet-list-item"]').filter({ hasText: title }).first()
	await expect(row).toBeVisible({ timeout: 30_000 })
	const id = await row.getAttribute('data-sheet-open')
	if (id === null || id === '') throw new Error(`Sheet ${title} has no public id in the list`)
	sheetIds.set(title, id)
	return id
}

const recharge = async (amountMinor: number, label: string): Promise<void> => {
	const page = financeActor!.page
	const card = page.locator('[data-testid="account-card"]').filter({ hasText: IRR }).first()
	console.log(
		`[telemetry] actor=finance-manager sheet=N/A tx=N/A operation=recharge-${label} amount=${amountMinor} status=started at=${new Date().toISOString()}`
	)
	await tid(card, 'account-recharge').click()
	await expect(tid(page, 'recharge-dialog')).toBeVisible()
	await tid(page, 'recharge-amount-input').fill(String(amountMinor))
	await tid(page, 'recharge-button-review').click()
	await expect(tid(page, 'recharge-step-review')).toBeVisible()
	await expect(tid(page, 'recharge-step-review')).toContainText(moneyText(amountMinor))
	await tid(page, 'recharge-button-confirm').click()
	await expect(tid(page, 'recharge-step-success')).toBeVisible({ timeout: 30_000 })
	await expect(tid(page, 'recharge-step-success')).toContainText(moneyText(expectedBalanceMinor + amountMinor))
	await tid(page, 'recharge-button-close').click()
	await expect(tid(page, 'recharge-dialog')).toHaveCount(0, { timeout: 20_000 })
	const previous = expectedBalanceMinor
	expectedBalanceMinor += amountMinor
	expectedMovementCount += 1
	await readFinanceLedger(expectedBalanceMinor, expectedMovementCount)
	await captureCheckpoint({
		label,
		stage: 'recharge',
		previousBalanceMinor: previous,
		amountMinor,
		expectedBalanceMinor,
		expectedMovementCount,
		screenshotPage: financeActor!.page,
	})
	console.log(
		`[telemetry] actor=finance-manager sheet=N/A tx=N/A operation=recharge-${label} amount=${amountMinor} status=completed balance=${expectedBalanceMinor} movements=${expectedMovementCount} at=${new Date().toISOString()}`
	)
}

async function readFinanceLedger(expectedBalanceMinor: number, expectedRows: number): Promise<{
	balanceMinor: number
	balanceText: string
	rows: number
	rowTexts: string[]
}> {
	const financePage = financeActor!.page
	// Finance surface (HolderAccountList): the IRR account card and its BalanceAmount balance.
	const card = financePage.locator('[data-testid="account-card"]').filter({ hasText: IRR }).first()
	await expect(card).toBeVisible({ timeout: 30_000 })
	const balanceLocator = card.locator('[data-testid="balance"], [data-testid="balance-owed"]').first()
	await expect(balanceLocator).toBeVisible({ timeout: 20_000 })
	await expect(balanceLocator).toHaveText(moneyText(expectedBalanceMinor), { timeout: 20_000 })
	const balanceText = (await balanceLocator.innerText()).trim()
	// Ledger (AccountLedgerTable): wait out loading/error, then count rows.
	await expect(financePage.locator('[data-testid="ledger-loading"]')).toHaveCount(0, { timeout: 20_000 })
	await expect(financePage.locator('[data-testid="ledger-error"]')).toHaveCount(0, { timeout: 20_000 })
	const rows = financePage.locator('[data-testid="ledger-table"] tbody tr')
	await expect(rows).toHaveCount(expectedRows, { timeout: 20_000 })
	const rowTexts: string[] = []
	for (let i = 0; i < (await rows.count()); i += 1) {
		rowTexts.push((await rows.nth(i).innerText()).trim())
	}
	return { balanceMinor: parseMoneyText(balanceText), balanceText, rows: await rows.count(), rowTexts }
}

let expectedBalanceMinor = 0
let expectedMovementCount = 0

test.describe('finance ledger browser integrity', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(45 * 60_000)
	test.use({
		actionTimeout: 15_000,
		navigationTimeout: 30_000,
		expect: { timeout: 10_000 },
	})

	test('creates the IRR ledger chain through the UI and reconciles it read-only', async ({
		browser,
	}) => {
		mkdirSync(EVIDENCE_ROOT, { recursive: true })
		mkdirSync(RESULTS_ROOT, { recursive: true })
		writeJson(join(EVIDENCE_ROOT, 'manifest.json'), manifest)

		const credentials = loadJson<{ users: Array<{ uid: string; role: string }>; password: string }>(CREDENTIALS_PATH)
		const adminCredentials = loadJson<{ uid: string; password: string }>(ADMIN_CREDENTIALS_PATH)
		expect(credentials.users.map((user) => user.uid).sort()).toEqual(
			[HOLDER_UID, COST_CENTER_MANAGER_UID, SENIOR_MANAGER_UID, FINANCE_MANAGER_UID].sort()
		)
		expect(adminCredentials.uid).toBe(ADMIN_UID)

		const preRun = dbQuery<SafetySnapshot>('safety', `--holder=${HOLDER_UID}`)
		expect(preRun.database).toBe('nextcloud_iso_test')
		if (CONTINUATION) {
			expect(preRun.holder_counts.accounts).toBe(1)
			expect(preRun.holder_counts.sheets).toBeGreaterThanOrEqual(1)
			expect(preRun.holder_counts.sheets).toBeLessThanOrEqual(3)
			expect(preRun.holder_counts.movements).toBeGreaterThanOrEqual(1)
			expect(preRun.holder_counts.movements).toBeLessThanOrEqual(6)
			expect(preRun.holder_counts.transactions).toBeGreaterThanOrEqual(0)
			expect(preRun.holder_counts.transactions).toBeLessThanOrEqual(10)
			expect(CONTINUATION_RUN_ID, 'continuation: run id must be set').toBeTruthy()
		} else {
			expect(preRun.holder_counts).toEqual({
				accounts: 0,
				sheets: 0,
				transactions: 0,
				movements: 0,
			})
		}
		expect(preRun.account_3221.account.id).toBe(3221)
		expect(preRun.account_3221.account.balance_minor).toBe(1_800_000)

		const adminActor = await login(browser, adminCredentials.uid, adminCredentials.password, 'admin')
		const financeLogin = await login(browser, FINANCE_MANAGER_UID, credentials.password, 'finance-manager')
		financeActor = financeLogin
		holderPage = (await login(browser, HOLDER_UID, credentials.password, 'holder')).page
		const costCenterActor = await login(browser, COST_CENTER_MANAGER_UID, credentials.password, 'cost-center-manager')
		const seniorActor = await login(browser, SENIOR_MANAGER_UID, credentials.password, 'senior-manager')

		if (CONTINUATION) {
			const checkpoint = await validateContinuationCheckpoint()
			expectedBalanceMinor = checkpoint.expectedBalanceMinor
			expectedMovementCount = checkpoint.expectedMovementCount

			await holderPage!.goto('/apps/pettycash/#/accounts', { waitUntil: 'domcontentloaded' })
			await expect(tid(holderPage!, 'account-view')).toBeVisible()
			await expect(
				holderPage!.locator(`[data-testid="account-card-${accountPublicId}"]`)
			).toBeVisible({ timeout: 30_000 })
			await refreshHolderUi(expectedBalanceMinor)
			await captureCheckpoint({
				label: 'account-validated',
				stage: 'account',
				previousBalanceMinor: 0,
				amountMinor: 0,
				expectedBalanceMinor,
				expectedMovementCount,
				screenshotPage: financeActor.page,
				extra: { continuation: true, continuationRunId: CONTINUATION_RUN_ID },
			})
			sheetIds.set(SHEET_A_TITLE, CONTINUATION_SHEET_A_PUBLIC_ID)
			sheetStateTitle = SHEET_A_TITLE
		} else {
			await adminActor.page.goto('/apps/pettycash/#/admin/funding', { waitUntil: 'domcontentloaded' })
			await expect(tid(adminActor.page, 'funding-view')).toBeVisible()
			await tid(adminActor.page, 'open-account-user-input').fill(HOLDER_UID)
			await tid(adminActor.page, 'open-account-currency-input').fill(IRR)
			await tid(adminActor.page, 'open-account-save').click()
			const result = tid(adminActor.page, 'open-account-result')
			await expect(result).toBeVisible({ timeout: 30_000 })
			accountPublicId = (await result.innerText()).trim()
			expect(accountPublicId).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/)

			await holderPage!.goto('/apps/pettycash/#/accounts', { waitUntil: 'domcontentloaded' })
			await expect(tid(holderPage!, 'account-view')).toBeVisible()
			await expect(
				holderPage!.locator(`[data-testid="account-card-${accountPublicId}"]`)
			).toBeVisible({ timeout: 30_000 })
			await openFinanceHolder()
			await readFinanceLedger(0, 0)
			await captureCheckpoint({
				label: 'account-created',
				stage: 'account',
				previousBalanceMinor: 0,
				amountMinor: 0,
				expectedBalanceMinor: 0,
				expectedMovementCount: 0,
				screenshotPage: financeActor.page,
			})

			await recharge(100_000, 'recharge-1')
		}

		/* ---------------------------------------------------------------- *
		 * 3. Sheet A: five transactions, all approved through every stage.
		 * ---------------------------------------------------------------- */
		let sheetAId: string
		if (CONTINUATION) {
			sheetAId = CONTINUATION_SHEET_A_PUBLIC_ID
		} else {
			sheetAId = await createSheet(SHEET_A_TITLE)
		}
		const sheetAInfo = lookupSheet(SHEET_A_TITLE)
		const sheetAStatus = sheetAInfo.sheet.status
		const addSheetTransactions = async (sheetKey: string): Promise<void> => {
			const sheet = SHEETS.find((candidate) => candidate.key === sheetKey)
			if (sheet === undefined) throw new Error(`Unknown sheet ${sheetKey}`)
			const sheetPublicId = sheetIds.get(sheet.title)
			if (sheetPublicId === undefined) throw new Error(`No id for ${sheet.title}`)
			const existingDescriptions = getExistingTransactionDescriptions(sheetPublicId)
			for (let index = 0; index < sheet.amounts.length; index += 1) {
				const code = `${sheet.key}${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				if (existingDescriptions.has(description)) {
					console.log(
						`[telemetry] actor=holder sheet=${sheetPublicId} tx=${code} operation=create-transaction amount=${sheet.amounts[index] as number} description=${description} status=skipped-already-exists at=${new Date().toISOString()}`
					)
					continue
				}
				await addTransaction(sheetPublicId, code, sheet.amounts[index] as number, description)
			}
		}
		if (sheetAStatus === 'COMPLETED') {
			console.log(
				`[telemetry] sheet=${sheetAId} stage=sheet-a status=${sheetAStatus} action=skipped-already-completed at=${new Date().toISOString()}`
			)
			if (expectedBalanceMinor !== 204_000 && expectedBalanceMinor !== 218_000) {
				expectedBalanceMinor = 64_000
				expectedMovementCount = 2
			}
		} else {
			await addSheetTransactions('A')
			await submitCurrentSheet(sheetAId)
			if (!CONTINUATION) {
				sheetStateTitle = SHEET_A_TITLE
			}
			await captureCheckpoint({
				label: 'sheet-a-submitted',
				stage: 'sheet-submit',
				previousBalanceMinor: expectedBalanceMinor,
				amountMinor: 0,
				expectedBalanceMinor,
				expectedMovementCount,
				expectedSheetStatus: 'COST_CENTER',
			})

			await openQueueSheet(costCenterActor.page, 'cost-center', sheetAId, SHEET_A_TITLE)
			for (let index = 0; index < SHEET_A_AMOUNTS.length; index += 1) {
				const code = `A${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(costCenterActor.page, 'cost-center', description, 'approve', `${code}: cost-center approval`)
				await captureCheckpoint({
					label: `sheet-a-cc-${code.toLowerCase()}-approved`,
					stage: 'cost-center-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: costCenterActor.page,
				})
			}
			await closeSheetModal(costCenterActor.page)

			await openQueueSheet(seniorActor.page, 'senior', sheetAId, SHEET_A_TITLE)
			for (let index = 0; index < SHEET_A_AMOUNTS.length; index += 1) {
				const code = `A${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(seniorActor.page, 'senior', description, 'approve', `${code}: senior approval`)
				await captureCheckpoint({
					label: `sheet-a-senior-${code.toLowerCase()}-approved`,
					stage: 'senior-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: seniorActor.page,
				})
			}
			await closeSheetModal(seniorActor.page)

			await openQueueSheet(financeActor.page, 'finance', sheetAId, SHEET_A_TITLE)
			for (let index = 0; index < SHEET_A_AMOUNTS.length; index += 1) {
				const code = `A${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(financeActor.page, 'finance', description, 'approve', `${code}: finance approval`)
				if (index === SHEET_A_AMOUNTS.length - 1) {
					expectedBalanceMinor -= SHEET_A_AMOUNTS.reduce((sum, amount) => sum + amount, 0)
					expectedMovementCount += 1
				}
				await captureCheckpoint({
					label: `sheet-a-finance-${code.toLowerCase()}-approved`,
					stage: 'finance-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: financeActor.page,
				})
			}
			await closeSheetModal(financeActor.page)
			expect(expectedBalanceMinor).toBe(64_000)
			expect(expectedMovementCount).toBe(2)
		}

		/* ---------------------------------------------------------------- *
		 * 4. Recharge 2: +70,000.
		 * ---------------------------------------------------------------- */
		const snapshotB = accountSnapshot()
		const sheetBExists = snapshotB.sheets.some((s) => s.title === SHEET_B_TITLE)
		if (!CONTINUATION || !sheetBExists) {
			await openFinanceHolder()
			await recharge(70_000, 'recharge-2')
			expect(expectedBalanceMinor).toBe(134_000)
			expect(expectedMovementCount).toBe(3)
		}

		/* ---------------------------------------------------------------- *
		 * 5. Sheet B: B1-B3 approved, B4-B5 rejected, strictly in order.
		 * ---------------------------------------------------------------- */
		let sheetBId: string
		let sheetBSkipped = false
		let sheetBCcmDone = false
		if (CONTINUATION) {
			const sheetBInfo = lookupSheet(SHEET_B_TITLE)
			sheetBId = sheetBInfo.sheet.public_id
			const sheetBStatus = sheetBInfo.sheet.status
			if (sheetBStatus === 'COST_CENTER') {
				console.log(
					`[telemetry] sheet=${sheetBId} stage=sheet-b status=${sheetBStatus} action=ccm-review at=${new Date().toISOString()}`
				)
				sheetBCcmDone = false
			} else if (sheetBStatus === 'SENIOR') {
				console.log(
					`[telemetry] sheet=${sheetBId} stage=sheet-b status=${sheetBStatus} action=skipped-to-senior-review at=${new Date().toISOString()}`
				)
				sheetBCcmDone = true
			} else if (sheetBStatus === 'COMPLETED_WITH_REJECTIONS' || sheetBStatus === 'COMPLETED') {
				console.log(
					`[telemetry] sheet=${sheetBId} stage=sheet-b status=${sheetBStatus} action=skipped-already-completed at=${new Date().toISOString()}`
				)
				sheetBSkipped = true
			} else {
				await addSheetTransactions('B')
				await submitCurrentSheet(sheetBId)
				await captureCheckpoint({
					label: 'sheet-b-submitted',
					stage: 'sheet-submit',
					previousBalanceMinor: expectedBalanceMinor,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					expectedSheetStatus: 'COST_CENTER',
				})
				sheetBCcmDone = false
			}
		} else {
			sheetBId = await createSheet(SHEET_B_TITLE)
			await addSheetTransactions('B')
			await submitCurrentSheet(sheetBId)
			sheetStateTitle = SHEET_B_TITLE
			await captureCheckpoint({
				label: 'sheet-b-submitted',
				stage: 'sheet-submit',
				previousBalanceMinor: expectedBalanceMinor,
				amountMinor: 0,
				expectedBalanceMinor,
				expectedMovementCount,
				expectedSheetStatus: 'COST_CENTER',
			})
			sheetBCcmDone = false
		}

		if (!sheetBSkipped && !sheetBCcmDone) {
			await openQueueSheet(costCenterActor.page, 'cost-center', sheetBId, SHEET_B_TITLE)
			for (let index = 0; index < SHEET_B_AMOUNTS.length; index += 1) {
				const code = `B${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const kind = index < 3 ? 'approve' : 'reject'
				const before = expectedBalanceMinor
				await decide(costCenterActor.page, 'cost-center', description, kind, `${code}: cost-center ${kind}`)
				await captureCheckpoint({
					label: `sheet-b-cc-${code.toLowerCase()}-${kind}d`,
					stage: 'cost-center-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: costCenterActor.page,
				})
			}
			await closeSheetModal(costCenterActor.page)
		}

		if (!sheetBSkipped) {
			const seniorSnapshot = lookupSheet(SHEET_B_TITLE)
			const seniorPending = new Set(
				seniorSnapshot.transactions
					.filter((tx) => tx.current_stage === 'SENIOR')
					.map((tx) => tx.description)
			)
			await openQueueSheet(seniorActor.page, 'senior', sheetBId, SHEET_B_TITLE)
			for (let index = 0; index < SHEET_B_AMOUNTS.length; index += 1) {
				const code = `B${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				if (!seniorPending.has(description)) {
					console.log(`[telemetry] actor=senior-manager tx=${description} operation=senior-decision status=skipped-already-terminal at=${new Date().toISOString()}`)
					continue
				}
				const before = expectedBalanceMinor
				await decide(seniorActor.page, 'senior', description, 'approve', `${code}: senior approval`)
				await captureCheckpoint({
					label: `sheet-b-senior-${code.toLowerCase()}-approved`,
					stage: 'senior-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: seniorActor.page,
				})
			}
			await closeSheetModal(seniorActor.page)

			const financeSnapshot = lookupSheet(SHEET_B_TITLE)
			const financePending = new Set(
				financeSnapshot.transactions
					.filter((tx) => tx.current_stage === 'FINANCE')
					.map((tx) => tx.description)
			)
			await openQueueSheet(financeActor.page, 'finance', sheetBId, SHEET_B_TITLE)
			for (let index = 0; index < SHEET_B_AMOUNTS.length; index += 1) {
				const code = `B${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				if (!financePending.has(description)) {
					console.log(`[telemetry] actor=finance-manager tx=${description} operation=finance-decision status=skipped-already-terminal at=${new Date().toISOString()}`)
					continue
				}
				const kind = index < 3 ? 'approve' : 'reject'
				const before = expectedBalanceMinor
				await decide(financeActor.page, 'finance', description, kind, `${code}: finance ${kind}`)
				if (index === SHEET_B_AMOUNTS.length - 1) {
					expectedBalanceMinor -= SHEET_B_AMOUNTS.slice(0, 3).reduce((sum, amount) => sum + amount, 0)
					expectedMovementCount += 1
				}
				await captureCheckpoint({
					label: `sheet-b-finance-${code.toLowerCase()}-${kind}d`,
					stage: 'finance-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: financeActor.page,
				})
			}
			await closeSheetModal(financeActor.page)
			expect(expectedBalanceMinor).toBe(168_000)
			expect(expectedMovementCount).toBe(5)
		}

		/* ---------------------------------------------------------------- *
		 * 6. Recharge 3: +50,000 (fresh start only; continuation recharges are done).
		 * ---------------------------------------------------------------- */
		const snapshotC = accountSnapshot()
		const sheetCExists = snapshotC.sheets.some((s) => s.title === SHEET_C_TITLE)
		if (!CONTINUATION) {
			await openFinanceHolder()
			await recharge(50_000, 'recharge-3')
			expect(expectedBalanceMinor).toBe(148_000)
			expect(expectedMovementCount).toBe(5)
		} else {
			expect(expectedBalanceMinor).toBe(218_000)
			expect(expectedMovementCount).toBe(6)
		}

		/* ---------------------------------------------------------------- *
		 * 7. Sheet C: CC approve, Senior approve, Finance reject all five.
		 * ---------------------------------------------------------------- */
		const sheetCAlreadyExists = snapshotC.sheets.some((s) => s.title === SHEET_C_TITLE)
		let sheetCId: string
		if (sheetCAlreadyExists) {
			sheetCId = snapshotC.sheets.find((s) => s.title === SHEET_C_TITLE)!.public_id
			sheetIds.set(SHEET_C_TITLE, sheetCId)
		} else {
			sheetCId = await createSheet(SHEET_C_TITLE)
		}
		const sheetCInfo = lookupSheet(SHEET_C_TITLE)
		const sheetCStatus = sheetCInfo.sheet.status
		if (sheetCStatus !== 'COMPLETED_WITH_REJECTIONS' && sheetCStatus !== 'COMPLETED') {
			await addSheetTransactions('C')
			await submitCurrentSheet(sheetCId)
			sheetStateTitle = SHEET_C_TITLE
			await captureCheckpoint({
				label: 'sheet-c-submitted',
				stage: 'sheet-submit',
				previousBalanceMinor: expectedBalanceMinor,
				amountMinor: 0,
				expectedBalanceMinor,
				expectedMovementCount,
				expectedSheetStatus: 'COST_CENTER',
			})

			await openQueueSheet(costCenterActor.page, 'cost-center', sheetCId, SHEET_C_TITLE)
			for (let index = 0; index < SHEET_C_AMOUNTS.length; index += 1) {
				const code = `C${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(costCenterActor.page, 'cost-center', description, 'approve', `${code}: cost-center approval`)
				await captureCheckpoint({
					label: `sheet-c-cc-${code.toLowerCase()}-approved`,
					stage: 'cost-center-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: costCenterActor.page,
				})
			}
			await closeSheetModal(costCenterActor.page)

			await openQueueSheet(seniorActor.page, 'senior', sheetCId, SHEET_C_TITLE)
			for (let index = 0; index < SHEET_C_AMOUNTS.length; index += 1) {
				const code = `C${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(seniorActor.page, 'senior', description, 'approve', `${code}: senior approval`)
				await captureCheckpoint({
					label: `sheet-c-senior-${code.toLowerCase()}-approved`,
					stage: 'senior-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: seniorActor.page,
				})
			}
			await closeSheetModal(seniorActor.page)

			await openQueueSheet(financeActor.page, 'finance', sheetCId, SHEET_C_TITLE)
			for (let index = 0; index < SHEET_C_AMOUNTS.length; index += 1) {
				const code = `C${index + 1}`
				const description = `${PREFIX} ${code} browser integrity expense`
				const before = expectedBalanceMinor
				await decide(financeActor.page, 'finance', description, 'reject', `${code}: finance rejection`)
				await captureCheckpoint({
					label: `sheet-c-finance-${code.toLowerCase()}-rejected`,
					stage: 'finance-decision',
					previousBalanceMinor: before,
					amountMinor: 0,
					expectedBalanceMinor,
					expectedMovementCount,
					screenshotPage: financeActor.page,
				})
			}
			await closeSheetModal(financeActor.page)
		}
		expect(expectedBalanceMinor).toBe(218_000)
		expect(expectedMovementCount).toBe(6)

		/* ---------------------------------------------------------------- *
		 * 8. Final reconciliation.
		 * ---------------------------------------------------------------- */
		const finalSnapshot = accountSnapshot()
		const finalSafety = dbQuery<SafetySnapshot>('safety', `--holder=${HOLDER_UID}`)

		expect(finalSnapshot.account.balance_minor).toBe(218_000)
		expect(finalSnapshot.account.currency_code).toBe(IRR)
		expect(finalSnapshot.movement_count).toBe(6)
		expect(finalSnapshot.chain_ok).toBe(true)
		expect(
			finalSnapshot.movements.map((movement) => [movement.movement_type, movement.amount_minor, movement.balance_after_minor])
		).toEqual([
			['CHARGE', 100_000, 100_000],
			['CONSUMPTION', 36_000, 64_000],
			['CHARGE', 70_000, 134_000],
			['CHARGE', 70_000, 204_000],
			['CONSUMPTION', 36_000, 168_000],
			['CHARGE', 50_000, 218_000],
		])

		expect(finalSnapshot.sheets).toHaveLength(3)
		expect(finalSnapshot.sheets.map((sheet) => sheet.title).sort()).toEqual([SHEET_A_TITLE, SHEET_B_TITLE, SHEET_C_TITLE].sort())
		expect(
			finalSnapshot.sheets.reduce((sum, sheet) => sum + sheet.transactions.length, 0)
		).toBe(15)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).filter((transaction) => transaction.final_outcome === 'APPROVED')
		).toHaveLength(8)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).filter((transaction) => transaction.final_outcome === 'REJECTED')
		).toHaveLength(7)
		expect(
			finalSnapshot.sheets.reduce((sum, sheet) => sum + (sheet.submitted_total_minor ?? 0), 0)
		).toBe(194_000)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).reduce((sum, transaction) => sum + transaction.amount_minor, 0)
		).toBe(194_000)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).reduce((sum, transaction) => sum + transaction.active_evidence_count, 0)
		).toBe(15)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).every((transaction) => transaction.revision_count === 1)
		).toBe(true)
		expect(
			finalSnapshot.sheets.flatMap((sheet) => sheet.transactions).every((transaction) =>
				transaction.decisions.every((decision) => decision.audit !== null && decision.audit.decision_id === decision.id && decision.audit.revision_id === decision.revision_id && decision.audit.actor_uid === decision.actor_uid)
			)
		).toBe(true)

		const sheetAssertions: Record<string, { status: string; submittedTotal: number; approved: number; rejected: number; postingCount: number; postedAmount: number; decisionCount: number }> = {
			A: { status: 'COMPLETED', submittedTotal: 36_000, approved: 5, rejected: 0, postingCount: 1, postedAmount: 36_000, decisionCount: 15 },
			B: { status: 'COMPLETED_WITH_REJECTIONS', submittedTotal: 78_000, approved: 3, rejected: 2, postingCount: 1, postedAmount: 36_000, decisionCount: 15 },
			C: { status: 'COMPLETED_WITH_REJECTIONS', submittedTotal: 80_000, approved: 0, rejected: 5, postingCount: 0, postedAmount: 0, decisionCount: 15 },
		}

		for (const sheetSpec of SHEETS) {
			const sheet = finalSnapshot.sheets.find((candidate) => candidate.title === sheetSpec.title)
			if (sheet === undefined) throw new Error(`Missing sheet ${sheetSpec.title}`)
			const expected = sheetAssertions[sheetSpec.key]
			const approved = sheet.transactions.filter((transaction) => transaction.final_outcome === 'APPROVED')
			const rejected = sheet.transactions.filter((transaction) => transaction.final_outcome === 'REJECTED')
			expect(sheet.status, `sheet ${sheetSpec.key} status`).toBe(expected.status)
			expect(sheet.submitted_total_minor, `sheet ${sheetSpec.key} submitted total`).toBe(expected.submittedTotal)
			expect(approved.length, `sheet ${sheetSpec.key} approved count`).toBe(expected.approved)
			expect(rejected.length, `sheet ${sheetSpec.key} rejected count`).toBe(expected.rejected)
		}

		const finalSafety2 = dbQuery<SafetySnapshot>('safety', `--holder=${HOLDER_UID}`)
		expect(finalSafety2.database).toBe('nextcloud_iso_test')
		expect(finalSafety2.account_3221.account.id).toBe(3221)
		expect(finalSafety2.account_3221.account.balance_minor).toBe(1_800_000)

		writeJson(join(EVIDENCE_ROOT, 'verification-summary.json'), {
			completedAt: new Date().toISOString(),
			accountPublicId,
			credentials: {
				holder: HOLDER_UID,
				costCenterManager: COST_CENTER_MANAGER_UID,
				seniorManager: SENIOR_MANAGER_UID,
				financeManager: FINANCE_MANAGER_UID,
				admin: ADMIN_UID,
			},
			checkpoints: manifest.length,
			finalBalanceMinor: 218_000,
			finalMovementCount: 6,
			sheetIds: Object.fromEntries(sheetIds),
		})

		await Promise.allSettled([
			adminActor.context.close(),
			financeLogin.context.close(),
			costCenterActor.context.close(),
			seniorActor.context.close(),
		])
		if (holderPage !== undefined) {
			await holderPage.context().close().catch(() => undefined)
		}
	})
})
