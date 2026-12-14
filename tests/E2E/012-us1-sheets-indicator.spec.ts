// Revised US1 — Sheets-based returned-transaction identification (T068/T069 evidence).
//
// The standalone Returns Queue is out of scope. This spec verifies the minimal
// sheet-level indicator in the existing purchaser Sheets list: it appears only for a
// sheet containing a transaction awaiting purchaser correction, carries an accessible
// name (not colour alone), survives the existing Status filter, disappears after the
// correction is resubmitted, and preserves English LTR / Persian RTL at 1201px and 390px.

import { test, expect, type Page } from '@playwright/test'
import {
	assertNoHorizontalScroll,
	correctAndResubmit,
	createSheet,
	decide,
	hardNavigate,
	restoreEnglish,
	setDarkTheme,
	setLanguage,
	shot,
	submitSheet,
} from './012-helpers'

function identityFor(page: Page, sheetId: string) {
	return page.locator(`[data-sheet-open="${sheetId}"]:visible`).first()
		.locator('xpath=ancestor::div[contains(@class, "sheet-identity__text")][1]')
}

async function openSheets(page: Page): Promise<void> {
	await hardNavigate(page, '/apps/pettycash/#/sheets')
	await expect(page.locator('[data-test="sheet-list-view"]')).toBeVisible()
	await expect(page.locator('[data-test="sheet-list-view"]')).not.toHaveAttribute('aria-busy', 'true')
}

test.describe.configure({ mode: 'serial' })

test.describe('Revised US1 — Sheets returned-transaction indicator', () => {
	test.afterAll(async () => {
		await restoreEnglish()
	})

	test('indicator distinguishes returned from non-returned sheets and clears after resubmit', async ({ page }) => {
		await setLanguage('en')
		const title = `US1 indicator ${Date.now()}`
		const fixture = await createSheet(page, title, ['US1 returned transaction'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'US1 return reason')
		// A second sheet with no returned transaction: the indicator must not be shown.
		const draft = await createSheet(page, `US1 draft ${Date.now()}`, ['US1 draft transaction'])

		await openSheets(page)
		const identity = identityFor(page, fixture.sheetId)
		await expect(identity).toBeVisible({ timeout: 20000 })
		const indicator = identity.locator('[data-test="sheet-list-returned-indicator"]')
		await expect(indicator).toBeVisible()
		await expect(indicator).toHaveAttribute('aria-label', /returned/i)
		await expect(indicator).toContainText(/returned/i)
		await expect(identityFor(page, draft.sheetId).locator('[data-test="sheet-list-returned-indicator"]')).toHaveCount(0)

		await shot(page, '012-us1', 'sheets-returned-indicator-desktop-en')

		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 55000,
			description: 'US1 corrected transaction',
		})
		await openSheets(page)
		await expect(identityFor(page, fixture.sheetId).locator('[data-test="sheet-list-returned-indicator"]')).toHaveCount(0)
	})

	test('existing Status filter remains keyboard-operable and the toolbar fits 1201px and 390px', async ({ page }) => {
		await setLanguage('en')
		await page.setViewportSize({ width: 1201, height: 900 })
		const title = `US1 1201 ${Date.now()}`
		const fixture = await createSheet(page, title, ['US1 toolbar transaction'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'US1 toolbar return')
		const draft = await createSheet(page, `US1 toolbar draft ${Date.now()}`, ['US1 toolbar draft'])

		await openSheets(page)
		await assertNoHorizontalScroll(page)

		// The existing Status filter remains functional alongside the indicator. A returned
		// transaction restarts at Cost Center, so the sheet is currently in that stage; filtering
		// must keep it (and its indicator) and hide an OPEN sheet.
		const status = page.locator('[data-test="sheet-filter-status"] input')
		await status.focus()
		await page.keyboard.press('Enter')
		await page.keyboard.type('Cost center')
		await page.keyboard.press('Enter')
		await expect(identityFor(page, fixture.sheetId)).toBeVisible({ timeout: 20000 })
		await expect(identityFor(page, fixture.sheetId).locator('[data-test="sheet-list-returned-indicator"]')).toBeVisible()
		await expect(page.locator(`[data-sheet-open="${draft.sheetId}"]:visible`)).toHaveCount(0)
		await page.locator('[data-test="sheet-filter-reset"]').click()
		await expect(identityFor(page, draft.sheetId)).toBeVisible({ timeout: 20000 })

		const opener = page.locator(`[data-sheet-open="${fixture.sheetId}"]:visible`).first()
		await opener.focus()
		await expect(opener).toBeFocused()
		const focusStyle = await opener.evaluate((element) => {
			const style = window.getComputedStyle(element)
			return { outlineStyle: style.outlineStyle, boxShadow: style.boxShadow }
		})
		expect(focusStyle.outlineStyle !== 'none' || focusStyle.boxShadow !== 'none').toBe(true)
		await shot(page, '012-us1', 'sheets-toolbar-1201-en')

		await page.setViewportSize({ width: 390, height: 844 })
		await assertNoHorizontalScroll(page)
		await shot(page, '012-us1', 'sheets-toolbar-390-en')
	})

	test('Persian RTL at 390px and 1201px, dark theme, no horizontal overflow', async ({ page }) => {
		await setLanguage('fa')
		await page.setViewportSize({ width: 390, height: 844 })
		const title = `US1 fa ${Date.now()}`
		const fixture = await createSheet(page, title, ['US1 Persian transaction'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'برگشت برای اصلاح')

		await openSheets(page)
		await expect(page.locator('[data-test="sheet-list-view"]')).toHaveAttribute('dir', 'rtl')
		const indicator = identityFor(page, fixture.sheetId).locator('[data-test="sheet-list-returned-indicator"]')
		await expect(indicator).toBeVisible({ timeout: 20000 })
		await assertNoHorizontalScroll(page)

		await setDarkTheme(page)
		await assertNoHorizontalScroll(page)
		await shot(page, '012-us1', 'sheets-indicator-mobile-fa-390-dark')

		await page.setViewportSize({ width: 1201, height: 900 })
		await assertNoHorizontalScroll(page)
		await shot(page, '012-us1', 'sheets-indicator-desktop-fa-1201-dark')
	})
})
