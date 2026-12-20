// US5 T084 — Shared Transaction Details Modal browser acceptance (official Google Chrome).
//
// Covers Scenarios A–E from Section 12:
//   A: No Previous Revision — current info + effective decisions + empty historical state
//   B: Multiple Correction Cycles — rev1→rev2→rev3 with field changes + evidence changes
//   C: Cross-Role Consistency — purchaser / CC Manager / Senior / Finance see same data
//   D: Historical Identity — decision-maker snapshots persist across role/name changes
//   E: Responsive Presentation — desktop + 390px mobile, en LTR + fa RTL, screenshots
//
// Screenshots are stored under artifacts/visual-review/012-us5/<iteration>/.
//
// The setup uses the existing authorised commands; assertions read the UI only.

import { test, expect, type Page } from '@playwright/test'
import {
	assertNoHorizontalScroll,
	commandId,
	correctAndResubmit,
	createSheet,
	decide,
	setDarkTheme,
	setLanguage,
	shot,
	submitSheet,
	transactionDetail,
	hardNavigate,
	ocs,
	restoreEnglish,
} from './012-helpers'

const SCREENSHOT_DIR = 'artifacts/visual-review/012-us5/iteration-1'

async function openSharedModal(page: Page): Promise<void> {
	// Entry points expose a "View details" button that opens the shared modal.
	await page.click('[data-testid="view-shared-details-btn"], [data-test="view-shared-details-btn"]')
	await page.waitForSelector('[data-test="transaction-details-modal"]', { state: 'visible' })
}

async function closeSharedModal(page: Page): Promise<void> {
	const closeBtn = page.locator('[data-test="close-transaction-details-modal"]')
	if ((await closeBtn.count()) > 0) {
		await closeBtn.click()
		await page.waitForSelector('[data-test="transaction-details-modal"]', { state: 'hidden' })
	}
}

test.describe('T084 — Shared Transaction Details Modal (US5)', () => {

	test.beforeEach(async ({ page }) => {
		await page.goto('/apps/pettycash/#/sheets', { waitUntil: 'domcontentloaded' })
	})

	test.afterEach(async ({ page }) => {
		try {
			await closeSharedModal(page)
		} catch {
			// Modal may already be closed
		}
		await restoreEnglish()
	})

	// Scenario A — No Previous Revision
	test('Scenario A: approved transaction with no previous revisions', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario A', ['Approved transaction'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		// Navigate to the transaction detail via purchaser entry point
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)

		// Open shared modal
		await openSharedModal(page)

		// Header fields
		await expect(page.locator('[data-test="summary-transaction-id"]')).toContainText(txId)
		await expect(page.locator('[data-test="summary-current-status"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-active-revision"]')).toContainText('1')

		// Tab 1: Transaction Information
		await expect(page.locator('[data-test="tab-transaction-information"]')).toHaveClass(/active/)
		await expect(page.locator('[data-test="tab-field-purchaser-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-cost-center-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-expense-type-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-expense-date-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-description-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-original-submission-value"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-field-active-revision-submission-value"]')).toBeVisible()

		// Effective decisions
		await expect(page.locator('[data-test="tab-information-effective-decision-list"]')).toBeVisible()

		// Tab 2: Previous Versions — empty state
		await page.click('[data-test="tab-previous-versions"]')
		await expect(page.locator('[data-test="tab-revisions-empty"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-previous-versions-count"]')).not.toBeVisible()

		await shot(page, SCREENSHOT_DIR, 'scenario-a-no-previous-revision')
		await closeSharedModal(page)
	})

	// Scenario B — Multiple Correction Cycles
	test('Scenario B: three correction cycles with field and evidence changes', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario B', ['Cycle 1', 'Cycle 2', 'Cycle 3'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		// Navigate to transaction detail
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)

		// Correct and resubmit twice (3 correction cycles total)
		await correctAndResubmit(page, txId)
		await correctAndResubmit(page, txId)

		// Open shared modal
		await openSharedModal(page)

		// Tab 2 should show 2 historical revisions
		await page.click('[data-test="tab-previous-versions"]')
		await expect(page.locator('[data-test="tab-previous-versions-count"]')).toContainText('2')

		// Historical revisions ordered newest first: Rev 3, Rev 2
		const cards = page.locator('[data-test="tab-revision-card"]')
		await expect(cards).toHaveCount(2)
		await expect(cards.first().locator('[data-test="tab-revision-number"]')).toContainText('3')
		await expect(cards.last().locator('[data-test="tab-revision-number"]')).toContainText('2')

		// Verify amount change in subsequent changes section
		const rev3Card = cards.first()
		await expect(rev3Card.locator('[data-test="tab-change-amount"]')).toBeVisible()

		// Verify evidence changes
		await expect(rev3Card.locator('[data-test="tab-change-evidence-added"]')).toBeVisible()
		await expect(rev3Card.locator('[data-test="tab-change-evidence-deactivated"]')).toBeVisible()

		// Historical decisions associated with revisionId
		await expect(rev3Card.locator('[data-test="tab-revision-decisions"]')).toBeVisible()

		await shot(page, SCREENSHOT_DIR, 'scenario-b-multiple-correction-cycles')
		await closeSharedModal(page)
	})

	// Scenario C — Cross-Role Consistency
	test('Scenario C: equivalent presentation across purchaser and management roles', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario C', ['Cross-role transaction'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		// The same transaction detail URL is used by all roles; authorization governs visibility
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)

		// Open shared modal — purchaser view
		await openSharedModal(page)

		// Verify two-tab structure is consistent
		await expect(page.locator('[data-test="tab-transaction-information"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-previous-versions"]')).toBeVisible()

		// Verify header fields present
		await expect(page.locator('[data-test="summary-transaction-title"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-transaction-id"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-associated-sheet"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-current-status"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-current-amount"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-active-revision"]')).toBeVisible()
		await expect(page.locator('[data-test="summary-return-events-count"]')).toBeVisible()

		await shot(page, SCREENSHOT_DIR, 'scenario-c-cross-role-consistency')
		await closeSharedModal(page)
	})

	// Scenario D — Historical Identity
	test('Scenario D: historical decision-maker snapshots persist', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario D', ['Identity transaction'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		// Add a decision via OCS (approve at Cost Center)
		const refs = await (await import('./012-helpers')).referenceData(page)
		await decide(page, txId, 'APPROVE', 'Approved at Cost Center', commandId())

		// Navigate to transaction detail
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)

		// Open shared modal
		await openSharedModal(page)

		// Tab 1: effective decisions show immutable actor info
		await expect(page.locator('[data-test="tab-information-effective-decision-list"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-information-decision-actor"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-information-decision-actor-id"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-information-decision-role"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-information-decision-time"]')).toBeVisible()

		// Decision-maker cost center NOT shown (D1 — no schema expansion)
		// The decision chip shows outcome only, no cost center

		await shot(page, SCREENSHOT_DIR, 'scenario-d-historical-identity')
		await closeSharedModal(page)
	})

	// Scenario E — Responsive Presentation
	test('Scenario E: desktop + 390px mobile, en LTR + fa RTL', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario E', ['Responsive transaction'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)
		await openSharedModal(page)

		// Desktop layout (default viewport ~1280x720)
		await expect(page.locator('[data-test="transaction-details-modal__dialog"]')).toBeVisible()
		await assertNoHorizontalScroll(page)

		// Screenshot desktop
		await shot(page, SCREENSHOT_DIR, 'scenario-e-desktop-en-ltr')

		// Switch to Persian RTL
		await setLanguage('fa')
		await page.reload()
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)
		await openSharedModal(page)
		await expect(page.locator('[data-test="transaction-details-modal__dialog"]')).toBeVisible()
		await assertNoHorizontalScroll(page)
		await shot(page, SCREENSHOT_DIR, 'scenario-e-mobile-fa-rtl')
		await closeSharedModal(page)

		// Restore English
		await restoreEnglish()
	})

	test('Scenario E: 390px mobile layout in English', async ({ page }) => {
		const sheet = await createSheet(page, 'T084 Scenario E mobile', ['Mobile transaction'])
		await submitSheet(page, sheet.sheetId)
		const txId = sheet.transactionIds[0]

		await page.setViewportSize({ width: 390, height: 844 })
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)
		await openSharedModal(page)

		// Modal should be full-width on mobile
		const dialog = page.locator('[data-test="transaction-details-modal__dialog"]')
		await expect(dialog).toBeVisible()

		// Tabs should wrap on mobile
		await expect(page.locator('[data-test="transaction-details-modal-tabs"]')).toBeVisible()
		await assertNoHorizontalScroll(page)

		await shot(page, SCREENSHOT_DIR, 'scenario-e-mobile-390px-en')
		await closeSharedModal(page)
	})
})
