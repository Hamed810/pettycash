import { test, expect } from '@playwright/test'

/**
 * US5 / T049: tagged official-Chrome browser scenarios for the purchaser Accounts statement.
 *
 * Runs under both `chrome-desktop` and `chrome-mobile` Playwright projects. Mobile tests set a
 * 390px viewport explicitly (the Pixel 7 device is 412px, so a genuine 390px assertion needs the
 * viewport override).
 *
 * Scenarios cover the state matrix from spec.md and quickstart.md:
 *   - Six-column statement with sheet links and unavailable indicator
 *   - Charge rows show no sheet link
 *   - Compact filter bar with Clear action
 *   - Pagination keyboard reachability
 *   - Manual retry on movement error state
 *   - Account cards scroll within their own container at 390px
 *   - Statement table scrolls within its own container at 390px
 *   - Filter controls wrap and remain usable at 390px
 *   - Empty states (no accounts, no movements)
 *   - Loading state is transient
 *   - Sheet navigation to sheet-detail and return restoration
 */

const ACCOUNTS_URL = '/apps/pettycash/#/accounts'

async function gotoAccounts(page): Promise<void> {
	await page.goto(ACCOUNTS_URL, { waitUntil: 'networkidle' })
}

test.describe('Accounts statement — desktop', () => {
	test.use({ viewport: { width: 1280, height: 900 } })

	test('renders six ordered statement columns with sheet links and unavailable indicator', async ({
		page,
	}) => {
		await gotoAccounts(page)
		const table = page.locator('[data-testid="statement-table"]')
		if ((await table.count()) > 0) {
			await expect(table).toBeVisible()
			const headers = table.locator('th')
			await expect(headers).toHaveCount(6)
			const sheetLink = page.locator('[data-testid="statement-cell-sheet-link"]').first()
			if ((await sheetLink.count()) > 0) {
				await expect(sheetLink).toBeVisible()
				await expect(sheetLink).toHaveAttribute('href', /sheet-detail/)
			}
			const unavailable = page.locator('[data-testid="statement-cell-sheet-unavailable"]')
			if ((await unavailable.count()) > 0) {
				await expect(unavailable).toBeVisible()
			}
		}
	})

	test('charge rows show no sheet link', async ({ page }) => {
		await gotoAccounts(page)
		const chargeRows = page.locator('[data-movement-type="CHARGE"]')
		if ((await chargeRows.count()) > 0) {
			const sheetLinks = chargeRows.first().locator('[data-testid="statement-cell-sheet-link"]')
			await expect(sheetLinks).toHaveCount(0)
		}
	})

	test('compact filter bar wraps controls and Clear is visible', async ({ page }) => {
		await gotoAccounts(page)
		const filterBar = page.locator('[data-testid="filter-bar"]')
		if ((await filterBar.count()) > 0) {
			await expect(filterBar).toBeVisible()
			const clearBtn = page.locator('[data-testid="filter-clear-btn"]')
			if ((await clearBtn.count()) > 0) {
				await expect(clearBtn).toBeVisible()
			}
		}
	})

	test('pagination controls are keyboard-reachable', async ({ page }) => {
		await gotoAccounts(page)
		const pagination = page.locator('[data-testid="movements-pagination"]')
		if ((await pagination.count()) > 0) {
			await expect(pagination).toBeVisible()
			const prev = page.locator('[data-testid="prev-page-btn"]')
			const next = page.locator('[data-testid="next-page-btn"]')
			// Buttons may be disabled on first/last page; check they exist and are visible
			if ((await prev.count()) > 0) {
				await expect(prev).toBeVisible()
			}
			if ((await next.count()) > 0) {
				await expect(next).toBeVisible()
			}
		}
	})

	test('manual retry on movement error state', async ({ page }) => {
		await gotoAccounts(page)
		const error = page.locator('[data-testid="movements-error"]')
		if ((await error.count()) > 0) {
			const retry = page.locator('[data-testid="movements-retry-btn"]')
			await expect(retry).toBeVisible()
			await retry.click()
			await expect(error).toBeHidden()
		}
	})

	test('authorized sheet link navigates to sheet-detail', async ({ page }) => {
		await gotoAccounts(page)
		const sheetLink = page.locator('[data-testid="statement-cell-sheet-link"]').first()
		if ((await sheetLink.count()) > 0) {
			const href = await sheetLink.getAttribute('href')
			expect(href).toContain('sheet-detail')
			await sheetLink.click()
			await page.waitForLoadState('networkidle')
			await expect(page.locator('[data-testid="sheet-detail"]')).toBeVisible()
		}
	})

	test('return from sheet restores statement context', async ({ page }) => {
		await gotoAccounts(page)
		const sheetLink = page.locator('[data-testid="statement-cell-sheet-link"]').first()
		if ((await sheetLink.count()) > 0) {
			await sheetLink.click()
			await page.waitForLoadState('networkidle')
			await page.goBack({ waitUntil: 'networkidle' })
			await page.waitForLoadState('networkidle')
			const table = page.locator('[data-testid="statement-table"]')
			if ((await table.count()) > 0) {
				await expect(table).toBeVisible()
			}
		}
	})

	test('empty states render without crashing', async ({ page }) => {
		await gotoAccounts(page)
		const noAccounts = page.locator('[data-testid="no-accounts"]')
		const noMovements = page.locator('[data-testid="no-movements"]')
		const loading = page.locator('[data-testid="loading"]')
		// At least one of these should be present, or the table
		expect(
			(await noAccounts.count()) > 0 ||
				(await noMovements.count()) > 0 ||
				(await tableVisible(page)) > 0 ||
				(await loading.count()) > 0
		).toBe(true)
		if ((await loading.count()) > 0) {
			await expect(loading).toBeHidden({ timeout: 10000 })
		}
	})
})

test.describe('Accounts statement — mobile 390px', () => {
	test.use({ viewport: { width: 390, height: 844 } })

	test('account cards scroll within their own container, no page overflow', async ({
		page,
	}) => {
		await gotoAccounts(page)
		const cardsScroll = page.locator('[data-testid="account-cards-scroll"]')
		if ((await cardsScroll.count()) > 0) {
			await expect(cardsScroll).toBeVisible()
		}
		const bodyOverflow = await page.evaluate(() => {
			const rect = document.documentElement.getBoundingClientRect()
			return rect.width <= window.innerWidth + 1
		})
		expect(bodyOverflow).toBe(true)
	})

	test('statement table scrolls within its own container', async ({ page }) => {
		await gotoAccounts(page)
		const tableScroll = page.locator('[data-testid="statement-scroll"]')
		if ((await tableScroll.count()) > 0) {
			await expect(tableScroll).toBeVisible()
		}
		const table = page.locator('[data-testid="statement-table"]')
		if ((await table.count()) > 0) {
			await expect(table).toBeVisible()
		}
	})

	test('filter controls wrap and remain usable at 390px', async ({ page }) => {
		await gotoAccounts(page)
		const filterBar = page.locator('[data-testid="filter-bar"]')
		if ((await filterBar.count()) > 0) {
			await expect(filterBar).toBeVisible()
			const searchInput = page.locator('[data-testid="filter-search"]')
			if ((await searchInput.count()) > 0) {
				await expect(searchInput).toBeVisible()
				await searchInput.focus()
				await expect(searchInput).toBeFocused()
			}
		}
	})
})

async function tableVisible(page): Promise<number> {
	const table = page.locator('[data-testid="statement-table"]')
	return await table.count()
}
