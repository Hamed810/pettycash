import { test, expect, type Page } from '@playwright/test'

/**
 * T046 / Section 6 — Finance Holder browser sheet-detail + recharge journey (Chrome).
 *
 * Verifies the actual browser interaction against the live lab as `pettycash-e2e`
 * (effective FINANCE role assignment), navigating the demonstration holder data.
 *
 * Journey per the bug-test mission:
 *   1. Sign in
 *   2. Open Finance Holders directory
 *   3. Open Demo Holder 01
 *   4. Select the IRR account -> verify the ledger is visible
 *   5. Open Recharge -> enter amount -> reach review step
 *   6. Cancel without posting
 *   7. Verify the original ledger remains interactive (account card clickable)
 *   8. Open a completed mixed-decision sheet
 *   9. Verify the new read-only transaction presentation
 *   10. Inspect actual decisions and settlement information
 *   11. Open representative evidence where available
 *   12. Close the detail and return to the original ledger
 *
 * Uses stable data-testid selectors matching the shared review `SheetDetailsModal` and
 * `TransactionReviewCard` (no obsolete `.completed-sheet-detail__cell--*` classes, no forced
 * clicks, no store mutation).
 *
 * Run:
 *   PETTYCASH_E2E_USER=pettycash-e2e PETTYCASH_E2E_PASSWORD='...' npx playwright test \
 *     --project=chrome-desktop tests/E2E/finance-holder-browser-verify.spec.ts
 */
const HOLDER_UID = 'demo-holder-01'
const HOLDER_ACCOUNT = 'f0110000-0000-4000-8000-000000000301' // demo-holder-01 IRR

async function signIn(page: Page, user: string, password: string): Promise<void> {
	await page.goto('/login', { waitUntil: 'networkidle' })
	await page.fill('input[name="user"]', user)
	await page.fill('input[name="password"]', password)
	await Promise.all([
		page.waitForLoadState('networkidle'),
		page.click('button[type="submit"]'),
	])
	if (new URL(page.url()).pathname.startsWith('/login')) {
		throw new Error(`Sign-in as ${user} failed; still on ${page.url()}`)
	}
	const res = await page.goto('/apps/pettycash/', { waitUntil: 'domcontentloaded' })
	expect(res?.status()).toBe(200)
}

async function goToHolders(page: Page): Promise<void> {
	await page.goto('/apps/pettycash/#/finance/holders', { waitUntil: 'networkidle' })
	await expect(page.locator('[data-testid="holder-directory"]')).toBeVisible()
	await expect(page.locator('[data-testid="holders-loading"]')).not.toBeVisible()
}

async function selectHolder(page: Page): Promise<void> {
	await page.locator(`[data-testid="holder-${HOLDER_UID}"]`).click()
	await expect(page.locator('[data-testid="holder-account-modal"]')).toBeVisible()
	await expect(page.locator('[data-testid="accounts-loading"]')).not.toBeVisible()
	await expect(page.locator('[data-testid="accounts-table"]')).toBeVisible()
}

async function selectAccount(page: Page): Promise<void> {
	await page.locator(`[id="account-${HOLDER_ACCOUNT}"]`).click()
	await expect(page.locator('[data-testid="holder-account-modal"]')).toBeVisible()
	await expect(page.locator('[data-testid="account-ledger-table"]')).toBeVisible()
	await expect(page.locator('[data-testid="ledger-loading"]')).not.toBeVisible()
	await expect(page.locator('[data-testid="ledger-table"] tbody tr').first()).toBeVisible()
}

async function dismissWizard(page: Page): Promise<void> {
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

test.describe('Finance Holder browser sheet-detail + recharge journey (T046)', () => {
	test.use({ storageState: { cookies: [], origins: [] } })

	test('holder directory -> IRR account ledger -> recharge open/cancel -> settled sheet detail -> back', async ({ page }) => {
		// Desktop uses a fixed viewport; mobile projects (Pixel 7) keep their device metrics.
		if (test.info().project.name === 'chrome-desktop') {
			await page.setViewportSize({ width: 1280, height: 720 })
		}
		const dir = `artifacts/visual-review/finance-holder-shared-sheet-modal/${test.info().project.name === 'chrome-mobile' ? 'mobile' : 'desktop'}`

		const user = process.env.PETTYCASH_E2E_USER ?? 'pettycash-e2e'
		const password = process.env.PETTYCASH_E2E_PASSWORD ?? ''
		await signIn(page, user, password)

		// Strictly read-only journey: every PettyCash OCS write is recorded and must stay empty.
		const mutationRequests: string[] = []
		page.on('request', (request) => {
			const method = request.method()
			if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) return
			if (!request.url().includes('/ocs/v2.php/apps/pettycash/')) return
			mutationRequests.push(`${method} ${request.url()}`)
		})

		// 1-2. Open Finance Holders directory, then Demo Holder 01.
		await goToHolders(page)
		await dismissWizard(page)
		await page.screenshot({ path: `${dir}/01-holder-directory.png`, fullPage: true })
		await expect(page.locator(`[data-testid="holder-${HOLDER_UID}"]`)).toBeVisible()

		// 3-4. Select Demo Holder 01, then its IRR account; verify the ledger is visible.
		await selectHolder(page)
		await page.screenshot({ path: `${dir}/02-holder-account-list.png`, fullPage: true })
		await selectAccount(page)
		await page.screenshot({ path: `${dir}/03-account-ledger.png`, fullPage: true })

		// Account selection works while recharge is closed (recharge layer must not intercept).
		const ledger = page.locator('[data-testid="account-ledger-table"]')
		await expect(ledger).toBeVisible()

		// 5. Open Recharge.
		const rechargeBtn = page.locator('[data-testid="account-recharge"]').first()
		await expect(rechargeBtn).toBeVisible()
		await rechargeBtn.click()
		await expect(page.locator('[data-testid="recharge-dialog"]')).toBeVisible()
		await expect(page.locator('[data-testid="recharge-step-amount"]')).toBeVisible()
		await expect(page.locator('[data-testid="recharge-amount-input"]')).toBeVisible()
		await page.screenshot({ path: `${dir}/04-recharge-opened.png`, fullPage: true })

		// 6. Enter an amount and reach the review step.
		const amountInput = page.locator('[data-testid="recharge-amount-input"]')
		await amountInput.fill('10')
		// Drive Vue's @input handler explicitly so the draft amount parses and canConfirm flips.
		await amountInput.dispatchEvent('input')
		await page.waitForTimeout(100)
		await expect(page.locator('[data-testid="recharge-button-review"]')).toBeEnabled()
		await page.locator('[data-testid="recharge-button-review"]').click()
		await expect(page.locator('[data-testid="recharge-step-review"]')).toBeVisible()
		await page.screenshot({ path: `${dir}/05-recharge-review.png`, fullPage: true })

		// 7. Cancel without posting.
		await page.locator('[data-testid="recharge-button-cancel"]').first().click()
		await expect(page.locator('[data-testid="recharge-dialog"]')).not.toBeVisible()
		await page.screenshot({ path: `${dir}/06-recharge-cancelled.png`, fullPage: true })

		// 8. Original ledger remains interactive: account card still clickable.
		await expect(ledger).toBeVisible()
		const accountCard = page.locator(`[id="account-${HOLDER_ACCOUNT}"]`)
		await expect(accountCard).toBeVisible()
		await accountCard.click()
		await expect(ledger).toBeVisible()
		await page.screenshot({ path: `${dir}/07-ledger-still-interactive.png`, fullPage: true })

		// 9. Open a completed mixed-decision sheet from the ledger.
		const sheetLinks = page.locator('[data-testid="ledger-sheet-link"]')
		await expect(sheetLinks.first()).toBeVisible({ timeout: 10000 })
		await sheetLinks.first().click()
		const detail = page.locator('[data-testid="sheet-details-modal"]')
		await expect(detail).toBeVisible({ timeout: 10000 })
		// The holder modal and its ledger stay mounted behind the shared sheet modal.
		await expect(page.locator('[data-testid="holder-account-modal"]')).toBeVisible()
		await expect(ledger).toBeVisible()
		const sharedZ = await detail.evaluate((element) => Number(getComputedStyle(element).zIndex))
		const holderZ = await page.locator('[data-testid="holder-account-modal"]')
			.evaluate((element) => Number(getComputedStyle(element).zIndex))
		expect(sharedZ).toBeGreaterThan(holderZ)
		await page.screenshot({ path: `${dir}/08-sheet-detail-opened.png`, fullPage: true })

		// 10. Verify the actual shared review cards, not an independent completed-sheet layout.
		await expect(page.locator('[data-testid="sheet-details-modal"] .transaction-review-card').first()).toBeVisible()
		const txCards = page.locator('[data-testid^="transaction-review-card-"]')
		expect(await txCards.count()).toBeGreaterThanOrEqual(2)
		await expect(page.locator('[data-testid="transaction-card-status"]')
			.filter({ hasText: /completed approved/i }).first()).toBeVisible()
		await expect(page.locator('[data-testid="transaction-card-status"]')
			.filter({ hasText: /completed rejected/i }).first()).toBeVisible()

		// 11. Expand one transaction and inspect the three canonical decisions.
		const firstCard = txCards.first()
		await firstCard.locator('[data-testid="transaction-card-title"]').click()
		await expect(firstCard.locator('[data-testid="transaction-expanded-detail"]')).toBeVisible()
		await expect(firstCard.locator('[data-testid="inline-decisions-cost-center"]')).toBeVisible()
		await expect(firstCard.locator('[data-testid="inline-decisions-senior"]')).toBeVisible()
		await expect(firstCard.locator('[data-testid="inline-decisions-finance"]')).toBeVisible()
		// Strictly read-only: no decide bar exists inside the inline detail.
		await expect(firstCard.locator('[data-testid^="inline-decide-"]')).toHaveCount(0)
		await page.screenshot({ path: `${dir}/09-expanded-decisions.png`, fullPage: true })

		// Overview carries the sheet aggregate posted amount and posting count once.
		await page.locator('[data-testid="sheet-details-modal-tab-overview"]').click()
		await expect(page.locator('[data-testid="completed-sheet-posted-amount"]')).toBeVisible()
		await expect(page.locator('[data-testid="completed-sheet-posting-count"]')).toBeVisible()
		await page.screenshot({ path: `${dir}/10-overview.png`, fullPage: true })

		// Approvals reuses the shared summary; history renders the established honest unavailable state.
		await page.locator('[data-testid="sheet-details-modal-tab-approvals"]').click()
		await expect(page.locator('[data-testid="sheet-approvals-summary"]')).toBeVisible()
		await page.screenshot({ path: `${dir}/10b-approvals.png`, fullPage: true })
		await page.locator('[data-testid="sheet-details-modal-tab-history"]').click()
		await expect(page.locator('[data-testid="completed-sheet-tab-history-empty"]')).toBeVisible()
		await page.screenshot({ path: `${dir}/10c-history.png`, fullPage: true })

		// 12. Open representative evidence where available from the shared inline detail.
		await page.locator('[data-testid="sheet-details-modal-tab-transactions"]').click()
		const evidenceBtns = firstCard.locator('[data-testid^="inline-attachment-"]')
		const evidenceCount = await evidenceBtns.count()
		if (evidenceCount > 0) {
			await evidenceBtns.first().click()
			const preview = page.locator('[data-test="evidence-preview"]')
			await expect(preview).toBeVisible({ timeout: 10000 })
			await page.screenshot({ path: `${dir}/11-evidence-preview.png`, fullPage: true })
			await page.locator('[data-test="close-evidence-preview"]').click()
			await expect(preview).not.toBeVisible()
		}

		// 13. Close the detail and return to the original ledger with focus restored.
		await page.locator('[data-testid="sheet-details-modal-close"]').click()
		await expect(detail).not.toBeVisible()
		await expect(ledger).toBeVisible()
		await expect(sheetLinks.first()).toBeFocused()
		await page.screenshot({ path: `${dir}/12-back-to-ledger.png`, fullPage: true })

		// No approve/reject/return/edit/submit request was issued anywhere in this journey.
		expect(mutationRequests).toEqual([])
	})
})
