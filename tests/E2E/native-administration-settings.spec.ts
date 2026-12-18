import { test, expect } from '@playwright/test'
import { recordResponses } from './record-responses'

/** Feature 014 A: existing dedicated platform administrator and purchaser; no mutation or fixture reset. */
test('native entry opens all seven sections and preserves the existing configuration and funding links', async ({ browser }, testInfo) => {
	const context = await browser.newContext({
		storageState: 'test-results/.auth/e2e-admin-storage-state.json',
		baseURL: testInfo.project.use.baseURL,
		viewport: { width: 390, height: 844 },
	})
	try {
		const page = await context.newPage()
		recordResponses(page)
		await page.goto('/apps/pettycash/#/admin/configuration')
		await expect(page).toHaveURL(/\/settings\/admin\/pettycash(?:[?#].*)?$/)
		const workspace = page.locator('[data-test="settings-workspace"]')
		await expect(workspace).toBeVisible()
		// The native entry must be reachable through the registered host navigation, not just its URL.
		await expect(page.locator('a[href$="/settings/admin/pettycash"]').first()).toBeAttached()
		const sections = workspace.locator('[data-settings-section]')
		await expect(sections).toHaveCount(7)
		await expect(workspace.locator('[aria-current="page"]')).toHaveAttribute('data-settings-section', 'overview')
		for (const name of ['cost-centers', 'finance-managers', 'expense-types', 'currencies', 'accounts', 'audit', 'overview']) {
			const button = workspace.locator(`[data-settings-section="${name}"]`)
			await button.press('Enter')
			await expect(button).toHaveAttribute('aria-current', 'page')
			await expect(workspace.locator('#pettycash-admin-section-heading')).toBeFocused()
			await expect(workspace.locator('[data-settings-state="pending"]')).toBeVisible()
		}
		const overflow = await workspace.evaluate(el => el.scrollWidth - el.clientWidth)
		expect(overflow).toBeLessThanOrEqual(1)
		await page.screenshot({ path: testInfo.outputPath('native-settings-390.png'), fullPage: true })
		await page.setViewportSize({ width: 1440, height: 900 })
		await page.screenshot({ path: testInfo.outputPath('native-settings-desktop.png'), fullPage: true })
		await expect(workspace.locator('[data-test="settings-legacy-link"]')).toHaveAttribute('href', /#\/admin\/configuration\?legacy=1$/)
		await workspace.locator('[data-test="settings-funding-link"]').click()
		await expect(page).toHaveURL(/#\/admin\/funding$/)
	} finally { await context.close() }
})

test('purchaser cannot mount the native workspace or the legacy configuration view', async ({ page }) => {
	recordResponses(page)
	await page.goto('/apps/pettycash/#/admin/configuration?legacy=1')
	await expect(page.locator('[data-settings-state="forbidden"]')).toBeVisible()
	await expect(page.locator('[data-test="configuration-view"]')).toHaveCount(0)
	const response = await page.goto('/settings/admin/pettycash')
	expect(response?.status()).toBe(403)
	await expect(page.locator('[data-test="settings-workspace"]')).toHaveCount(0)
	await expect(page.locator('#pettycash-admin-settings')).toHaveCount(0)
})
