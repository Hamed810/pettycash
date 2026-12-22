// Permanent browser regression assertion: application-wide localization failure.
// This test detects when localization keys are rendered untranslated (raw keys visible),
// which indicates a catalog loading/registration failure like the post-merge regression.
import { test, expect } from '@playwright/test'

test('pettycash UI renders translated text, not raw localization keys', async ({ page }) => {
	const errors: string[] = []
	page.on('console', (msg) => {
		if (msg.type() === 'error') errors.push(msg.text())
	})

	await page.goto('/apps/pettycash/', { waitUntil: 'networkidle' })
	await page.waitForTimeout(2000)

	const bodyText = await page.textContent('body')

	// Representative keys that would be visible if l10n registration failed.
	// These must never appear as raw text in the rendered UI.
	const rawKeys = [
		'navigation.dashboard',
		'sheets.title',
		'workspace.tabTransactions',
		'reviews.sheetQueue.title',
		'financeHolders.title',
		'transactions.transactionInformation',
		'settingsAdmin.title',
		'settingsAdmin.forbidden',
		'settingsAdmin.initializing',
	]

	for (const key of rawKeys) {
		expect(bodyText).not.toContain(key, `Raw localization key '${key}' is visible — l10n registration failed`)
	}

	// Translated labels must be present (proves l10n is working, not just that keys are absent).
	expect(bodyText).toContain('Dashboard')
	expect(bodyText).toContain('Sheets')

	// No JavaScript errors related to l10n loading or registration.
	const l10nErrors = errors.filter(
		(e) => e.includes('OC.L10N') || e.includes('l10n') || e.includes('pettycash')
	)
	expect(l10nErrors).toEqual([])
})
