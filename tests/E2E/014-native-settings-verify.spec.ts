import { test, expect, type Page } from '@playwright/test'

test.use({ storageState: 'test-results/.auth/e2e-admin-storage-state.json' })

const SECTIONS = [
	{ id: 'overview', label: 'Overview', testId: 'configuration-overview' },
	{ id: 'cost-centers', label: 'Cost Centers', testId: 'cost-center-directory' },
	{ id: 'finance-managers', label: 'Finance Managers', testId: 'finance-assignment-directory' },
	{ id: 'expense-types', label: 'Expense Types', testId: 'expense-type-directory' },
	{ id: 'currencies', label: 'Currencies', testId: 'currency-directory' },
	{ id: 'accounts', label: 'Petty Cash Accounts', testId: 'account-holder-directory' },
	{ id: 'audit', label: 'Configuration Audit', testId: 'configuration-audit-workspace' },
]

async function navigateToSection(page: Page, sectionId: string) {
	await page.goto('/settings/admin', { waitUntil: 'networkidle' })
	const entry = page.locator('a, button').filter({ hasText: /Petty Cash/i })
	await expect(entry.first()).toBeVisible({ timeout: 10000 })
	await entry.first().click()
	await expect(page.locator('#pettycash-admin-settings')).toBeVisible({ timeout: 10000 })
	const sectionButton = page.locator(`[data-settings-section="${sectionId}"]`)
	await expect(sectionButton).toBeVisible({ timeout: 10000 })
	await sectionButton.click()
}

async function ocsRequest(page: Page, method: string, path: string, body?: unknown) {
	const headers: Record<string, string> = {
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
		'Content-Type': 'application/json',
	}
	const response = await page.request.fetch(`/ocs/v2.php/apps/pettycash/api/v1${path}`, {
		method,
		headers,
		body: body === undefined ? undefined : JSON.stringify(body),
	})
	const json = await response.json().catch(() => null)
	return { status: response.status(), json }
}

test('native administration: Petty Cash entry appears in settings sidebar', async ({ page }) => {
	await page.goto('/settings/admin', { waitUntil: 'networkidle' })
	const pettyCashEntry = page.locator('a, button').filter({ hasText: /Petty Cash/i })
	await expect(pettyCashEntry.first()).toBeVisible({ timeout: 10000 })
	await pettyCashEntry.first().click()
	await expect(page.locator('#pettycash-admin-settings')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-test="pettycash-native-forbidden"]')).not.toBeVisible()
})

test('native administration: all seven sections load without errors', async ({ page }) => {
	await navigateToSection(page, 'overview')
	for (const section of SECTIONS) {
		const sectionButton = page.locator(`[data-settings-section="${section.id}"]`)
		await expect(sectionButton).toBeVisible({ timeout: 10000 })
		await sectionButton.click()

		const sectionEl = page.locator(`[data-test="${section.testId}"]`)
		await expect(sectionEl).toBeVisible({ timeout: 15000 })

		// No forbidden state
		await expect(page.locator('[data-test="pettycash-native-forbidden"]')).not.toBeVisible()

		// No unexpected-error state
		const errorText = page.locator('text=pettycash.error.unexpected')
		await expect(errorText).toHaveCount(0)

		// No raw localization keys visible
		const rawKeys = page.locator('text=settingsAdmin.empty, text=settingsAdmin.error, text=settingsAdmin.loading')
		await expect(rawKeys).toHaveCount(0)

		// Loading should complete
		const loading = page.locator('[data-testid$="-loading"]')
		await expect(loading).toHaveCount(0)

		await page.screenshot({
			path: `artifacts/visual-review/014-runtime-fix/014-${section.id}.png`,
			fullPage: true,
		})
	}
})

test('native administration: API endpoints return successful responses', async ({ page }) => {
	for (const section of SECTIONS) {
		let path: string
		switch (section.id) {
			case 'overview': path = '/configuration/overview'; break
			case 'audit': path = '/configuration/audit'; break
			case 'cost-centers': path = '/configuration/cost-centers'; break
			case 'expense-types': path = '/configuration/expense-types'; break
			case 'currencies': path = '/configuration/currencies'; break
			case 'finance-managers': path = '/configuration/finance-assignments'; break
			case 'accounts': path = '/configuration/accounts'; break
			default: continue
		}

		const res = await ocsRequest(page, 'GET', path)
		expect(res.status, `GET ${path} must succeed`).toBeLessThan(300)
		expect(res.json, `${path} must have a body`).not.toBeNull()
	}
})

test('native administration: non-admin cannot access Petty Cash entry', async ({ browser }) => {
	const purchaserCtx = await browser.newContext({
		storageState: 'test-results/.auth/e2e-storage-state.json',
	})
	const purchaser = await purchaserCtx.newPage()
	try {
		await purchaser.goto('/settings/admin', { waitUntil: 'networkidle' })
		const pettyCashEntry = purchaser.locator('a, button').filter({ hasText: /Petty Cash/i })
		await expect(pettyCashEntry).toHaveCount(0)
	} finally {
		await purchaserCtx.close()
	}
})

test('native administration: direct unauthorized API access is rejected', async ({ browser }) => {
	const purchaserCtx = await browser.newContext({
		storageState: 'test-results/.auth/e2e-storage-state.json',
	})
	const purchaser = await purchaserCtx.newPage()
	try {
		const res = await ocsRequest(purchaser, 'GET', '/configuration/overview')
		expect(res.status, 'purchaser must be refused').toBeGreaterThanOrEqual(400)
	} finally {
		await purchaserCtx.close()
	}
})

test('native administration: cost center create modal opens and submits', async ({ page }) => {
	await navigateToSection(page, 'cost-centers')

	// Click Create button
	await page.locator('[data-testid="cost-center-create"]').click()

	// Modal should open
	await page.waitForTimeout(500)
	await expect(page.locator('[data-testid="cost-center-dialog-code"]')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-testid="cost-center-dialog-name"]')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-testid="cost-center-dialog-save"]')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-testid="cost-center-dialog-cancel"]')).toBeVisible({ timeout: 10000 })

	// Fill in the form
	await page.locator('[data-testid="cost-center-dialog-code"]').fill('CC-E2E')
	await page.locator('[data-testid="cost-center-dialog-name"]').fill('E2E Test Cost Center')

	// Select a manager via user picker
	const managerPicker = page.locator('[data-testid="cost-center-dialog-manager"]')
	await managerPicker.click()
	await page.waitForTimeout(500)

	// Type in the user picker search
	const searchInput = page.locator('.nc-select-users input').first()
	await searchInput.fill('pettycash')
	await page.waitForTimeout(1000)

	// Click Save
	await page.locator('[data-testid="cost-center-dialog-save"]').click()

	// Modal should close
	await expect(page.locator('[data-testid="cost-center-dialog-code"]')).not.toBeVisible({ timeout: 5000 })

	// Directory should refresh and show the new cost center
	await expect(page.locator('.pc-cost-center-code').first()).toContainText('E2E', { timeout: 10000 })
})

test('native administration: expense type create modal opens and submits', async ({ page }) => {
	await navigateToSection(page, 'expense-types')

	// Click Create button
	await page.locator('[data-testid="expense-type-create"]').click()

	// Modal should open
	await page.waitForTimeout(500)
	await expect(page.locator('[data-testid="expense-type-dialog-title"]')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-testid="expense-type-dialog-save"]')).toBeVisible({ timeout: 10000 })

	// Fill in the form
	await page.locator('[data-testid="expense-type-dialog-title"]').fill('E2E Expense Type')
	await page.locator('[data-testid="expense-type-dialog-changeReason"]').fill('E2E test creation')

	// Click Save
	await page.locator('[data-testid="expense-type-dialog-save"]').click()

	// Modal should close
	await expect(page.locator('[data-testid="expense-type-dialog-title"]')).not.toBeVisible({ timeout: 5000 })

	// Directory should refresh
	await expect(page.locator('.pc-expense-type-title')).toContainText(['E2E Expense Type'], { timeout: 10000 })
})

test('native administration: currency create modal opens and submits', async ({ page }) => {
	await navigateToSection(page, 'currencies')

	// Click Create button
	await page.locator('[data-testid="currency-create"]').click()

	// Modal should open
	await page.waitForTimeout(500)
	await expect(page.locator('[data-testid="currency-dialog-code"]')).toBeVisible({ timeout: 10000 })
	await expect(page.locator('[data-testid="currency-dialog-name"]')).toBeVisible({ timeout: 10000 })

	// Fill in the form
	await page.locator('[data-testid="currency-dialog-code"]').fill('XYZ')
	await page.locator('[data-testid="currency-dialog-name"]').fill('E2E Test Currency')

	// Click Save
	await page.locator('[data-testid="currency-dialog-save"]').click()

	// Modal should close (save was attempted)
	await expect(page.locator('[data-testid="currency-dialog-code"]')).not.toBeVisible({ timeout: 5000 })
})

test('native administration: finance assignment create modal opens and submits', async ({ page }) => {
	await navigateToSection(page, 'finance-managers')

	// Click Create button
	await page.locator('[data-testid="finance-assignment-create"]').click()

	// Modal should open
	await expect(page.locator('[data-testid="finance-assignment-dialog-userId"]')).toBeVisible({ timeout: 5000 })
	await expect(page.locator('[data-testid="finance-assignment-dialog-save"]')).toBeVisible()

	// Select a user via user picker
	const userPicker = page.locator('[data-testid="finance-assignment-dialog-userId"]')
	await userPicker.click()
	await page.waitForTimeout(500)

	// Type in the user picker search
	const searchInput = page.locator('.nc-select-users input').first()
	await searchInput.fill('pettycash')
	await page.waitForTimeout(1000)

	// Fill in other fields
	await page.locator('[data-testid="finance-assignment-dialog-validFrom"]').fill('2026-01-01')
	await page.locator('[data-testid="finance-assignment-dialog-changeReason"]').fill('E2E test assignment')

	// Click Save
	await page.locator('[data-testid="finance-assignment-dialog-save"]').click()

	// Modal should close
	await expect(page.locator('[data-testid="finance-assignment-dialog-userId"]')).not.toBeVisible({ timeout: 5000 })

	// Directory should refresh
	await expect(page.locator('.pc-user-id')).toContainText(['pettycash'], { timeout: 10000 })
})

test('native administration: cancel does not persist changes', async ({ page }) => {
	await navigateToSection(page, 'expense-types')

	// Get initial count
	const initialTitles = await page.locator('.pc-expense-type-title').allTextContents()

	// Click Create button
	await page.locator('[data-testid="expense-type-create"]').click()

	// Fill in the form
	await page.locator('[data-testid="expense-type-dialog-title"]').fill('Should Not Be Saved')
	await page.locator('[data-testid="expense-type-dialog-changeReason"]').fill('Cancel test')

	// Click Cancel
	await page.locator('[data-testid="expense-type-dialog-cancel"]').click()

	// Modal should close
	await expect(page.locator('[data-testid="expense-type-dialog-title"]')).not.toBeVisible({ timeout: 5000 })

	// The cancelled item should NOT appear in the directory
	const titlesAfterCancel = await page.locator('.pc-expense-type-title').allTextContents()
	expect(titlesAfterCancel).not.toContain('Should Not Be Saved')
	expect(titlesAfterCancel.length).toBe(initialTitles.length)
})

test('native administration: Overview loads successfully', async ({ page }) => {
	await navigateToSection(page, 'overview')

	const sectionEl = page.locator('[data-test="configuration-overview"]')
	await expect(sectionEl).toBeVisible({ timeout: 15000 })

	// Should show metrics, not error
	const errorText = page.locator('text=pettycash.error.unexpected')
	await expect(errorText).toHaveCount(0)

	// Should have metric values
	const metrics = page.locator('[data-testid^="overview-"]')
	await expect(metrics.first()).toBeVisible({ timeout: 10000 })
})

test('native administration: Configuration Audit loads successfully', async ({ page }) => {
	await navigateToSection(page, 'audit')

	const sectionEl = page.locator('[data-test="configuration-audit-workspace"]')
	await expect(sectionEl).toBeVisible({ timeout: 15000 })

	// Should show records or empty state, not error
	const errorText = page.locator('text=pettycash.error.unexpected')
	await expect(errorText).toHaveCount(0)

	// Should have either the table or the empty state
	const table = page.locator('[data-test="audit-table"]')
	const empty = page.locator('[data-testid="audit-empty"]')
	await expect(table.or(empty)).toBeVisible({ timeout: 10000 })
})

test('legacy configuration page still loads for administrator', async ({ page }) => {
	await page.goto('/apps/pettycash/#/admin/configuration', { waitUntil: 'networkidle' })
	await expect(page.locator('[data-test="configuration-view"]')).toBeVisible({ timeout: 10000 })
})

test('funding page still loads for administrator', async ({ page }) => {
	await page.goto('/apps/pettycash/#/admin/funding', { waitUntil: 'networkidle' })
	await expect(page.locator('[data-test="funding-view"]')).toBeVisible({ timeout: 10000 })
})
