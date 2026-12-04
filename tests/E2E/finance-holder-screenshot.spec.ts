import { test, expect } from '@playwright/test'

/**
 * T046 / Section 14 — Visual & financial evidence screenshots (Chrome).
 *
 * Authenticated as `pettycash-e2e` (global FINANCE role) via the `globalSetup` storage state.
 * Read-only navigation only: holder directory, account lists, ledgers, completed-sheet detail
 * (via direct URL), evidence preview. No data is mutated.
 *
 * The completed detail is the shared review `SheetDetailsModal`; screenshots for the reopened
 * shared-modal fix live under `artifacts/visual-review/finance-holder-shared-sheet-modal/`.
 */
const SCREEN_DIR = 'artifacts/visual-review/finance-holder-shared-sheet-modal'

async function goToHolders(page) {
	await page.goto('/apps/pettycash/#/finance/holders', { waitUntil: 'networkidle' })
	await expect(page.locator('[data-testid="holder-directory"]')).toBeVisible()
	await expect(page.locator('[data-testid="holders-loading"]')).not.toBeVisible()
}

async function selectHolder(page, uid) {
	await page.locator(`[data-testid="holder-${uid}"]`).click()
	await expect(page.locator('[data-testid="holder-account-list"]')).toBeVisible()
	await expect(page.locator('[data-testid="accounts-loading"]')).not.toBeVisible()
	await expect(page.locator('[data-testid="accounts-table"]')).toBeVisible()
}

async function selectAccount(page, publicId) {
	await page.locator(`[id="account-${publicId}"]`).click()
	await expect(page.locator('[data-testid="account-ledger-table"]')).toBeVisible()
	await expect(page.locator('[data-testid="ledger-loading"]')).not.toBeVisible()
}

const SHEET_01A = 'f0110000-0000-4000-8000-000000000401' // Q4 Office Supplies, multiple approved txns

test.describe('Section 14 visual evidence (finance-holder-shared-sheet-modal)', () => {
	test('holder directory + holder-01 accounts + IRR ledger', async ({ page }) => {
		await goToHolders(page)
		await page.screenshot({ path: `${SCREEN_DIR}/01-holder-directory.png`, fullPage: true })

		await selectHolder(page, 'demo-holder-01')
		await page.screenshot({ path: `${SCREEN_DIR}/02-holder-01-account-list.png`, fullPage: true })

		await selectAccount(page, 'f0110000-0000-4000-8000-000000000301')
		await page.screenshot({ path: `${SCREEN_DIR}/03-holder-01-ir-ledger.png`, fullPage: true })
	})

	test('holder-02 multi-currency', async ({ page }) => {
		await goToHolders(page)
		await selectHolder(page, 'demo-holder-02')
		await page.screenshot({ path: `${SCREEN_DIR}/07-holder-02-multi-currency.png`, fullPage: true })
	})

	test('holder-03 negative balance', async ({ page }) => {
		await goToHolders(page)
		await selectHolder(page, 'demo-holder-03')
		await page.screenshot({ path: `${SCREEN_DIR}/08-holder-03-negative-balance.png`, fullPage: true })
	})

	test('holder-04 zero balance', async ({ page }) => {
		await goToHolders(page)
		await selectHolder(page, 'demo-holder-04')
		await page.screenshot({ path: `${SCREEN_DIR}/09-holder-04-zero-balance.png`, fullPage: true })
	})

	test('holder-05 without IRR account', async ({ page }) => {
		await goToHolders(page)
		await selectHolder(page, 'demo-holder-05')
		await page.screenshot({ path: `${SCREEN_DIR}/10-holder-05-without-irr.png`, fullPage: true })
	})

	test('completed-sheet detail via direct URL + evidence', async ({ page }) => {
		await page.goto(`/apps/pettycash/#/finance/completed-sheets/${SHEET_01A}`, {
			waitUntil: 'networkidle'
		})
		const detail = page.locator('[data-testid="sheet-details-modal"]')
		await expect(detail).toBeVisible({ timeout: 15000 })
		await page.screenshot({ path: `${SCREEN_DIR}/04-shared-sheet-detail-dialog.png`, fullPage: true })

		// The shared card expands to the shared inline detail; evidence lives there.
		const firstCard = page.locator('[data-testid^="transaction-review-card-"]').first()
		await firstCard.locator('[data-testid="transaction-card-title"]').click()
		await expect(firstCard.locator('[data-testid="transaction-expanded-detail"]')).toBeVisible()

		const evidenceBtns = firstCard.locator('[data-testid^="inline-attachment-"]')
		if ((await evidenceBtns.count()) > 0) {
			await evidenceBtns.first().click()
			await expect(page.locator('[data-test="evidence-preview"]')).toBeVisible({ timeout: 10000 })
			// Wait for the resolved document surface, not the loading placeholder.
			await expect(
				page.locator('[data-test="evidence-preview-pdf"], [data-test="evidence-preview-image"], [data-test="evidence-preview-text"]').first()
			).toBeVisible({ timeout: 10000 })
			await page.screenshot({ path: `${SCREEN_DIR}/05-evidence-preview.png`, fullPage: true })
			await page.locator('[data-test="close-evidence-preview"]').click()
			await expect(page.locator('[data-test="evidence-preview"]')).not.toBeVisible()
		}

		await page.locator('[data-testid="sheet-details-modal-close"]').click()
		await expect(detail).not.toBeVisible()
		await page.screenshot({ path: `${SCREEN_DIR}/06-back-to-list.png`, fullPage: true })
	})
})
