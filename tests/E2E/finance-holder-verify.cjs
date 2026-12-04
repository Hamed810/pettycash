const { chromium } = require('@playwright/test')
const path = require('node:path')
const fs = require('node:fs')

const BASE_URL = 'http://localhost:8081'
const USER = 'officer-a'
const PASSWORD = 'password'
const SCREENSHOT_DIR = path.resolve(process.cwd(), 'artifacts/visual-review/finance-holder-demo')

fs.mkdirSync(SCREENSHOT_DIR, { recursive: true })

async function signIn(page) {
	await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', USER)
	await page.fill('input[name="password"]', PASSWORD)
	await Promise.all([
		page.waitForLoadState('networkidle'),
		page.click('button[type="submit"]'),
	])
	if (new URL(page.url()).pathname.startsWith('/login')) {
		throw new Error(`Login failed: still on ${page.url()}`)
	}
}

async function main() {
	// Official Google Chrome only — channel: 'chrome'
	const browser = await chromium.launch({ channel: 'chrome' })
	try {
		const context = await browser.newContext()
		const page = await context.newPage()

		// 1. Sign in
		await signIn(page)

		// 2. Navigate to Finance Holders page
		await page.goto(`${BASE_URL}/apps/pettycash/#/finance/holders`, {
			waitUntil: 'networkidle',
		})
		await page.waitForSelector('[data-testid="holder-directory"]', {
			state: 'visible',
			timeout: 15000,
		})

		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '01-holders-directory.png'),
			fullPage: true,
		})

		// 3. Click each holder and capture account screenshots
		const holders = [
			'demo-holder-01',
			'demo-holder-02',
			'demo-holder-03',
			'demo-holder-04',
			'demo-holder-05',
			'demo-holder-06',
		]

		for (const holderUid of holders) {
			await page.locator(`[data-testid="holder-${holderUid}"]`).click()
			await page.waitForSelector('[data-testid="holder-account-list"]', {
				state: 'visible',
				timeout: 10000,
			})
			await page.waitForSelector('[data-testid="accounts-loading"]', {
				state: 'hidden',
				timeout: 10000,
			})
			await page.screenshot({
				path: path.join(SCREENSHOT_DIR, `02-holder-${holderUid}-accounts.png`),
				fullPage: true,
			})
			// Close the modal by clicking the scrim before the next iteration
			const scrim = page.locator('[data-testid="holder-account-modal-scrim"]')
			if (await scrim.isVisible()) {
				await scrim.click()
				await page.waitForSelector('[data-testid="holder-account-modal"]', {
					state: 'hidden',
					timeout: 5000,
				})
			}
		}

		// 4. Navigate to completed sheets
		await page.goto(`${BASE_URL}/apps/pettycash/#/finance/completed-sheets`, {
			waitUntil: 'networkidle',
		})
		await page.waitForSelector('[data-testid="completed-sheets-view"]', {
			state: 'visible',
			timeout: 15000,
		})
		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '03-completed-sheets.png'),
			fullPage: true,
		})

		// 5. Open sheet detail for sheet01a (Q4 Office Supplies)
		const sheet01aId = 'f0110000-0000-4000-8000-000000000401'
		await page.goto(
			`${BASE_URL}/apps/pettycash/#/finance/completed-sheets/${sheet01aId}`,
			{ waitUntil: 'networkidle' }
		)
		await page.waitForSelector('[data-testid="completed-sheet-detail"]', {
			state: 'visible',
			timeout: 15000,
		})
		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '04-sheet-detail-q4-office-supplies.png'),
			fullPage: true,
		})

		// 6. Open sheet detail for sheet01b (Q4 Mixed Review)
		const sheet01bId = 'f0110000-0000-4000-8000-000000000402'
		await page.goto(
			`${BASE_URL}/apps/pettycash/#/finance/completed-sheets/${sheet01bId}`,
			{ waitUntil: 'networkidle' }
		)
		await page.waitForSelector('[data-testid="completed-sheet-detail"]', {
			state: 'visible',
			timeout: 15000,
		})
		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '05-sheet-detail-q4-mixed-review.png'),
			fullPage: true,
		})

		// 7. Open sheet detail for sheet01c (Q4 Full Rejection)
		const sheet01cId = 'f0110000-0000-4000-8000-000000000403'
		await page.goto(
			`${BASE_URL}/apps/pettycash/#/finance/completed-sheets/${sheet01cId}`,
			{ waitUntil: 'networkidle' }
		)
		await page.waitForSelector('[data-testid="completed-sheet-detail"]', {
			state: 'visible',
			timeout: 15000,
		})
		await page.screenshot({
			path: path.join(SCREENSHOT_DIR, '06-sheet-detail-q4-full-rejection.png'),
			fullPage: true,
		})

		console.log('Browser verification complete. Screenshots saved to:', SCREENSHOT_DIR)
	} finally {
		await browser.close()
	}
}

main().catch((err) => {
	console.error('Browser verification failed:', err)
	process.exit(1)
})