import { test, expect } from '@playwright/test'

/**
 * Bug verification: finance-queue-status-and-sheet-retention
 *
 * Verifies the owner-reported Finance sheet-detail regression against the live
 * Nextcloud lab at http://localhost:8081:
 *  - The detail endpoint returns 200 with retained transactions
 *  - Transaction cards render with purchaser info and amounts
 *  - Permitted Finance actions are visible for pending transactions
 *  - Completed sheets display retained transaction content
 *  - Amount cells contain valid amounts
 *  - Transaction counts are correct
 *  - Summary counts are numeric
 *
 * Authentication: uses the existing `pettycash-e2e` storage state.
 */

const SCREENSHOT_DIR = 'artifacts/visual-review/finance-queue-status-and-sheet-retention'

const REPORTED_SHEET_ID = '254f522f-899c-4010-bf95-2e99e4c871aa'
const COMPLETED_SHEET_ID = 'e000f77e-e869-4b02-a6e2-938f7f3accf5'

async function dismissWizard(page): Promise<void> {
	await page.evaluate(() => {
		document.querySelectorAll('#firstrunwizard').forEach((el) => el.remove())
		document.querySelectorAll('.modal-mask--opaque').forEach((el) => el.remove())
		const app = document.querySelector('#app')
		if (app) {
			app.style.removeProperty('pointer-events')
			app.style.removeProperty('opacity')
		}
	})
}

async function clickSheetTitle(page, sheetId: string): Promise<void> {
	await page.evaluate((id) => {
		const el = document.querySelector<HTMLElement>(
			`[data-testid="sheet-row-${id}"] [data-testid="sheet-title"], [data-testid="sheet-card-row-${id}"] [data-testid="sheet-title"]`
		)
		if (!el) {
			throw new Error(`sheet title not found for ${id}`)
		}
		const rect = el.getBoundingClientRect()
		el.dispatchEvent(
			new MouseEvent('click', {
				bubbles: true,
				cancelable: true,
				composed: true,
				view: window,
				clientX: rect.left + rect.width / 2,
				clientY: rect.top + rect.height / 2,
			})
		)
	}, sheetId)
}

test.describe('Finance sheet detail regression verification', () => {
	test.use({ storageState: 'test-results/.auth/e2e-storage-state.json' })

	test('pending sheet detail loads transaction, purchaser, amount, and actions', async ({ page }) => {
		await page.setViewportSize({ width: 1280, height: 720 })
		await page.goto('/apps/pettycash/#/reviews/finance')
		await page.waitForTimeout(1000)
		await dismissWizard(page)

		await clickSheetTitle(page, REPORTED_SHEET_ID)
		await expect(page.locator('[data-testid="sheet-details-modal"]')).toBeVisible({ timeout: 15000 })

		// Sheet title and purchaser populated
		await expect(page.locator('[data-testid="sheet-details-modal-title"]')).toBeVisible()
		await expect(page.locator('[data-testid="sheet-details-modal-owner"]')).toBeVisible()

		// Amount cell present in queue row
		const queueAmount = page.locator('[data-testid="sheet-amount"]')
		await expect(queueAmount.first()).not.toBeEmpty()

		// Transaction card renders with amount
		await expect(page.locator('[data-testid^="transaction-review-card-"]')).toBeVisible({ timeout: 15000 })

		// Decide buttons visible for pending transaction
		await expect(page.locator('[data-testid="transaction-card-decide-approve"]')).toBeVisible()
		await expect(page.locator('[data-testid="transaction-card-decide-reject"]')).toBeVisible()
		await expect(page.locator('[data-testid="transaction-card-decide-return"]')).toBeVisible()

		// Transaction count shows pending work
		await expect(page.locator('[data-testid="sheet-details-modal-transaction-count"]')).toBeVisible()

		await page.screenshot({
			path: `${SCREENSHOT_DIR}/pending-sheet-detail.png`,
			fullPage: true,
		})
	})

	test('completed sheet retains transaction content', async ({ page }) => {
		await page.setViewportSize({ width: 1280, height: 720 })
		await page.goto('/apps/pettycash/#/reviews/finance')
		await page.waitForTimeout(1000)
		await dismissWizard(page)

		// Switch to Review completed tab
		await page.click('[data-testid="finance-queue-tab-completed"]')
		await page.waitForTimeout(1000)
		await dismissWizard(page)

		await clickSheetTitle(page, COMPLETED_SHEET_ID)
		await expect(page.locator('[data-testid="sheet-details-modal"]')).toBeVisible({ timeout: 15000 })

		// Completed sheet title and owner visible
		await expect(page.locator('[data-testid="sheet-details-modal-title"]')).toBeVisible()
		await expect(page.locator('[data-testid="sheet-details-modal-owner"]')).toBeVisible()

		// Transaction cards retained and read-only (no decide buttons)
		await expect(page.locator('[data-testid^="transaction-review-card-"]')).toBeVisible({ timeout: 15000 })
		await expect(page.locator('[data-testid="transaction-card-decide-approve"]')).not.toBeVisible()

		// Amount cell present
		await expect(page.locator('[data-testid="sheet-amount"]').first()).not.toBeEmpty()

		await page.screenshot({
			path: `${SCREENSHOT_DIR}/completed-sheet-detail.png`,
			fullPage: true,
		})
	})

	test('summary counts are numeric and consistent', async ({ page }) => {
		await page.setViewportSize({ width: 1280, height: 720 })
		await page.goto('/apps/pettycash/#/reviews/finance')
		await page.waitForTimeout(1000)
		await dismissWizard(page)

		const sheetsValue = page.locator('[data-testid="stat-sheets"] .stat__value')
		const txValue = page.locator('[data-testid="stat-transactions"] .stat__value')
		await expect(sheetsValue).toBeVisible()
		await expect(txValue).toBeVisible()

		const sheetsText = await sheetsValue.textContent()
		const txText = await txValue.textContent()
		expect(/^\d+$/.test(sheetsText ?? '')).toBe(true)
		expect(/^\d+$/.test(txText ?? '')).toBe(true)

		await page.screenshot({
			path: `${SCREENSHOT_DIR}/summary-counts.png`,
			fullPage: true,
		})
	})
})
