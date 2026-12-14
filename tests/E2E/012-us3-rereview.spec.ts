// US3 T040 — Reviewer re-review acceptance (official Google Chrome).
//
// Verifies the minimal additive returned/corrected presentation inside the existing
// Cost Center, Senior, and Finance review surfaces: corrected badge + revision chip,
// preserved workflow status, the All/Initial/Corrected partition, authorised return
// context, cross-stage identification (FR-012-052), Persian RTL at 390px, dark theme,
// keyboard operation, and no horizontal overflow.
//
// Data setup goes through the existing OCS commands (correction/resubmit), while every
// acceptance assertion reads the reviewer UI. This keeps the spec about reviewer
// presentation rather than re-testing the purchaser correction journey owned by T030.

import { test, expect } from '@playwright/test'
import {
	assertNoHorizontalScroll,
	correctAndResubmit,
	createSheet,
	decide,
	openSheetInQueue,
	restoreEnglish,
	setDarkTheme,
	setLanguage,
	shot,
	submitSheet,
	transactionDetail,
} from './012-helpers'

test.describe.configure({ mode: 'serial' })

test.describe('US3 reviewer re-review (T040)', () => {
	test.afterAll(async () => {
		await restoreEnglish()
	})

	test('corrected badge, revision chip and preserved status in Cost Center review, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US3 badge ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 initial expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Needs itemised receipt')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 55000,
			description: 'T040 corrected expense',
		})

		await openSheetInQueue(page, 'cost-center', fixture.sheetId)
		const card = page.locator(`[data-testid="transaction-review-card-${fixture.transactionIds[0]}"]`)
		await expect(card).toBeVisible()
		await expect(card.locator('[data-testid="transaction-card-corrected-badge"]')).toBeVisible()
		await expect(card.locator('[data-testid="transaction-card-revision-chip"]')).toBeVisible()
		await expect(card.locator('[data-testid="transaction-card-revision-chip"]')).toContainText('3')
		// The correction is supplementary: the workflow status remains its own badge.
		await expect(card.locator('[data-testid="transaction-card-status"]')).toBeVisible()

		await shot(page, '012-us3', 'cost-center-corrected-desktop-en')
	})

	test('All / Initial / Corrected partition is disjoint and complete, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US3 filters ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 initial one', 'T040 initial two'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Fix description', fixture.transactionIds[0])
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 50000,
			description: 'T040 corrected description',
		})

		await openSheetInQueue(page, 'cost-center', fixture.sheetId)
		const cards = page.locator('[data-testid="transaction-review-cards"] li')

		await page.locator('[data-testid="sheet-details-modal-filter-all"]').click()
		await expect(cards).toHaveCount(2)

		await page.locator('[data-testid="sheet-details-modal-filter-initial"]').click()
		await expect(cards).toHaveCount(1)
		await expect(cards.first().locator('[data-testid="transaction-card-corrected-badge"]')).toHaveCount(0)

		const correctedFilter = page.locator('[data-testid="sheet-details-modal-filter-corrected"]')
		// Move focus by keyboard so `:focus-visible` is genuinely exercised, not simulated
		// by a programmatic focus that would not display the keyboard ring.
		await page.keyboard.press('Tab')
		await expect(correctedFilter).toBeFocused()
		const focusStyle = await correctedFilter.evaluate((element) => {
			const style = window.getComputedStyle(element)
			return { outlineStyle: style.outlineStyle, boxShadow: style.boxShadow }
		})
		expect(focusStyle.outlineStyle !== 'none' || focusStyle.boxShadow !== 'none').toBe(true)

		await correctedFilter.click()
		await expect(cards).toHaveCount(1)
		await expect(cards.first().locator('[data-testid="transaction-card-corrected-badge"]')).toBeVisible()

		await shot(page, '012-us3', 'filters-corrected-desktop-en')
	})

	test('return context shows stage, reviewer, reason, timestamp and returned revision', async ({ page }) => {
		await setLanguage('en')
		const title = `US3 returnctx ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 return context'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Missing sponsor memo')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 60000,
			description: 'T040 return context corrected',
		})

		await openSheetInQueue(page, 'cost-center', fixture.sheetId)
		const card = page.locator(`[data-testid="transaction-review-card-${fixture.transactionIds[0]}"]`)
		await card.locator('[data-testid="transaction-card-title"]').click()
		await expect(page.locator('[data-testid="inline-section-return-context"]')).toBeVisible()

		await expect(page.locator('[data-testid="inline-field-returning-stage"]')).toContainText(/Cost Center/i)
		await expect(page.locator('[data-testid="inline-field-returning-reviewer"]')).toContainText('PettyCash E2E')
		await expect(page.locator('[data-testid="inline-field-return-reason"]')).toContainText('Missing sponsor memo')
		await expect(page.locator('[data-testid="inline-field-returned-at"]')).not.toBeEmpty()
		await expect(page.locator('[data-testid="inline-field-active-revision"]')).toContainText('3')

		// Historical presentation is read-only: no decision action lives inside the context.
		await expect(page.locator('[data-testid="inline-section-return-context"] button')).toHaveCount(0)

		await shot(page, '012-us3', 'return-context-desktop-en')
	})

	test('a Senior return is identified in Cost Center review (FR-012-052), @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US3 cross-role ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 cross-role expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'APPROVE', 'Cost centre approves')
		await decide(page, 'senior', fixture.sheetId, 'RETURN', 'Senior requests clarification')
		const returningRole = await transactionDetail(page, fixture.transactionIds[0])
		expect(returningRole.latestDecision?.stage).toBe('SENIOR')

		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 65000,
			description: 'T040 cross-role corrected',
		})

		await openSheetInQueue(page, 'cost-center', fixture.sheetId)
		const card = page.locator(`[data-testid="transaction-review-card-${fixture.transactionIds[0]}"]`)
		await expect(card.locator('[data-testid="transaction-card-corrected-badge"]')).toBeVisible()
		await expect(card.locator('[data-testid="transaction-card-revision-chip"]')).toBeVisible()
		// The return came from a different stage, and the current-stage reviewer must be able
		// to identify that (FR-012-052) from the preserved return context.
		await card.locator('[data-testid="transaction-card-title"]').click()
		await expect(page.locator('[data-testid="inline-section-return-context"]')).toBeVisible()
		await expect(page.locator('[data-testid="inline-field-returning-stage"]')).toContainText(/Senior Manager/i)
		await expect(page.locator('[data-testid="inline-field-return-reason"]')).toContainText('Senior requests clarification')

		await shot(page, '012-us3', 'cross-role-senior-return-desktop-en')
	})

	test('a Finance return is identified in Finance review, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US3 finance ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 finance expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'APPROVE', 'Cost centre approves')
		await decide(page, 'senior', fixture.sheetId, 'APPROVE', 'Senior approves')
		await decide(page, 'finance', fixture.sheetId, 'RETURN', 'Funding line is wrong')
		const returned = await transactionDetail(page, fixture.transactionIds[0])
		expect(returned.latestDecision?.stage).toBe('FINANCE')

		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 70000,
			description: 'T040 finance corrected',
		})
		await decide(page, 'cost-center', fixture.sheetId, 'APPROVE', 'Cost centre re-approves')
		await decide(page, 'senior', fixture.sheetId, 'APPROVE', 'Senior re-approves')

		await openSheetInQueue(page, 'finance', fixture.sheetId)
		const card = page.locator(`[data-testid="transaction-review-card-${fixture.transactionIds[0]}"]`)
		await expect(card.locator('[data-testid="transaction-card-corrected-badge"]')).toBeVisible()
		await expect(card.locator('[data-testid="transaction-card-revision-chip"]')).toBeVisible()

		await shot(page, '012-us3', 'finance-corrected-desktop-en')
	})

	test('Persian RTL at 390px, dark theme, no horizontal overflow', async ({ page }) => {
		await setLanguage('fa')
		await page.setViewportSize({ width: 390, height: 844 })
		const title = `US3 rtl ${Date.now()}`
		const fixture = await createSheet(page, title, ['T040 rtl expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'توضیح فاقد است')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 50000,
			description: 'T040 rtl corrected',
		})

		await openSheetInQueue(page, 'cost-center', fixture.sheetId)
		await expect(page.locator('[data-testid="cost-center-queue"]')).toHaveAttribute('dir', 'rtl')
		await expect(page.locator('[data-testid="sheet-details-modal"]')).toHaveAttribute('dir', 'rtl')

		const correctedFilter = page.locator('[data-testid="sheet-details-modal-filter-corrected"]')
		await expect(correctedFilter).toBeVisible()
		await correctedFilter.click()
		const card = page.locator(`[data-testid="transaction-review-card-${fixture.transactionIds[0]}"]`)
		await expect(card.locator('[data-testid="transaction-card-corrected-badge"]')).toBeVisible()
		await assertNoHorizontalScroll(page)

		await setDarkTheme(page)
		await assertNoHorizontalScroll(page)
		await shot(page, '012-us3', 'corrected-mobile-fa-390-dark')
	})
})
