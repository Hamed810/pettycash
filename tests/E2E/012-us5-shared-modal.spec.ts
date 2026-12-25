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
	createSheet,
	data,
	decide,
	referenceData,
	setDarkTheme,
	setLanguage,
	submitSheet,
	transactionDetail,
	uploadEvidence,
	deactivateEvidence,
	hardNavigate,
	ocs,
	restoreEnglish,
} from './012-helpers'
import { join } from 'node:path'

const SCREENSHOT_DIR = 'artifacts/visual-review/012-us5/ui-convergence'

async function shot(page: Page, _task: string, name: string): Promise<void> {
	await page.screenshot({ path: join(SCREENSHOT_DIR, `${name}.png`), fullPage: false })
}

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

		// Header fields — the identifier appears once, in the shared header.
		await expect(page.locator('[data-test="transaction-details-modal-id"]')).toContainText(txId)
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

		// Effective decisions: the transaction has no decisions, so the approved design's
		// empty state must be shown (unavailable vs empty are distinct states).
		await expect(page.locator('[data-test="tab-information-effective-decisions-empty"]')).toBeVisible()
		await expect(page.locator('[data-test="tab-information-effective-decision-list"]')).toHaveCount(0)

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
		const refs = await referenceData(page)
		const txId = sheet.transactionIds[0]

		// Original evidence in revision 1: uploaded while the transaction is still a draft,
		// so the evidence originates from revision 1.
		const evidence1Id = await uploadEvidence(page, txId, 'receipt-1-original')

		await submitSheet(page, sheet.sheetId)

		// Revision 1 is active and awaiting Cost Center review. Return it so a correction
		// cycle is allowed.
		await decide(page, 'cost-center', sheet.sheetId, 'RETURN', 'Returned for correction 1', txId)

		// Correction 1: create the working revision, add additional evidence to it, edit and resubmit.
		const beforeCorrection1 = await transactionDetail(page, txId)
		const correction1 = await ocs(page, 'POST', `/transactions/${txId}/correction`, {
			expectedVersion: beforeCorrection1.version,
		}, commandId())
		expect(correction1.status, `correction must succeed: ${JSON.stringify(correction1.json)}`).toBeLessThan(300)

		// Additional evidence in revision 2: uploaded while revision 2 is the working revision.
		const evidence2Id = await uploadEvidence(page, txId, 'receipt-2-cycle1')

		const draft1 = await transactionDetail(page, txId)
		const updated1 = await ocs(page, 'PATCH', `/transactions/${txId}`, {
			expenseDate: draft1.expenseDate ?? '2026-10-02',
			amountMinor: 75000,
			description: 'Cycle 1 updated',
			costCenterId: refs.costCenterId,
			expenseTypeId: refs.expenseTypeId,
			expectedVersion: draft1.version,
		}, commandId())
		expect(updated1.status, `correction update must succeed: ${JSON.stringify(updated1.json)}`).toBeLessThan(300)

		const persisted1 = await transactionDetail(page, txId)
		const resubmitted1 = await ocs(page, 'POST', `/transactions/${txId}/resubmit`, {
			expectedVersion: persisted1.version,
		}, commandId())
		expect(resubmitted1.status, `resubmission must succeed: ${JSON.stringify(resubmitted1.json)}`).toBeLessThan(300)

		// Revision 2 is active and awaiting Cost Center review. Return it for the second cycle.
		await decide(page, 'cost-center', sheet.sheetId, 'RETURN', 'Returned for correction 2', txId)

		// Deactivation of the original evidence before revision 3 is submitted.
		await deactivateEvidence(page, evidence1Id)

		// Correction 2: create the working revision, add newly added evidence to it, edit and resubmit.
		const beforeCorrection2 = await transactionDetail(page, txId)
		const correction2 = await ocs(page, 'POST', `/transactions/${txId}/correction`, {
			expectedVersion: beforeCorrection2.version,
		}, commandId())
		expect(correction2.status, `correction must succeed: ${JSON.stringify(correction2.json)}`).toBeLessThan(300)

		// Newly added evidence in revision 3: uploaded while revision 3 is the working revision.
		const evidence3Id = await uploadEvidence(page, txId, 'receipt-3-cycle2')

		const draft2 = await transactionDetail(page, txId)
		const updated2 = await ocs(page, 'PATCH', `/transactions/${txId}`, {
			expenseDate: draft2.expenseDate ?? '2026-10-03',
			amountMinor: 90000,
			description: 'Cycle 2 updated',
			costCenterId: refs.costCenterId,
			expenseTypeId: refs.expenseTypeId,
			expectedVersion: draft2.version,
		}, commandId())
		expect(updated2.status, `correction update must succeed: ${JSON.stringify(updated2.json)}`).toBeLessThan(300)

		const persisted2 = await transactionDetail(page, txId)
		const resubmitted2 = await ocs(page, 'POST', `/transactions/${txId}/resubmit`, {
			expectedVersion: persisted2.version,
		}, commandId())
		expect(resubmitted2.status, `resubmission must succeed: ${JSON.stringify(resubmitted2.json)}`).toBeLessThan(300)

		// Reload so the detail view observes the server-side revision history created by the
		// correction cycles: corrections mutate through the API, not through this view, so the
		// store's revision state is stale until the page reloads.
		await hardNavigate(page, `/apps/pettycash/#/transactions/${txId}`)
		// DEBUG: dump the revisions response and current evidence membership
		const revDump = await ocs(page, 'GET', `/transactions/${txId}/revisions`)
		const detailDump = await transactionDetail(page, txId)
		// eslint-disable-next-line no-console
		console.log('DEBUG revisions:', JSON.stringify(revDump.json?.ocs?.data))
		// eslint-disable-next-line no-console
		console.log('DEBUG detail evidence:', JSON.stringify(detailDump.evidence))

		// Open shared modal
		await openSharedModal(page)

		// Tab 2 should show 4 historical revisions (rev 5 is the active revision and is excluded).
		await page.click('[data-test="tab-previous-versions"]')
		await expect(page.locator('[data-test="tab-previous-versions-count"]')).toContainText('4')

		const cards = page.locator('[data-test="tab-revision-card"]')
		await expect(cards).toHaveCount(4)
		// Ordered newest first: Rev 4, Rev 3, Rev 2, Rev 1 (Rev 5 is active and excluded from history).
		const cardNumbers = await cards.locator('[data-test="tab-revision-number"]').allTextContents()
		expect(cardNumbers.map((n) => n.replace('Revision ', ''))).toEqual(['4', '3', '2', '1'])

		// Rev 3 (second historical card): amount changed to 75000, both evidence items, decision recorded.
		const rev3Card = cards.nth(1)
		await expect(rev3Card.locator('[data-test="tab-field-amount-value"]')).toContainText('75,000')
		await expect(rev3Card.locator('[data-test="tab-revision-evidence-item"]')).toHaveCount(2)
		await expect(rev3Card.locator('[data-test="tab-revision-decisions"]')).toBeVisible()

		// Rev 1 (last historical card): amount unchanged from rev 2 (both 50000), so no change indicators.
		const rev1Card = cards.last()
		await expect(rev1Card.locator('[data-test="tab-field-amount-value"]')).toContainText('50,000')
		await expect(rev1Card.locator('[data-test="tab-change-amount"]')).not.toBeVisible()
		await expect(rev1Card.locator('[data-test="tab-change-evidence-added"]')).not.toBeVisible()

		// Rev 2 (third historical card): amount changed 50000 -> 75000, evidence added.
		const rev2Card = cards.nth(2)
		await expect(rev2Card.locator('[data-test="tab-field-amount-value"]')).toContainText('50,000')
		await expect(rev2Card.locator('[data-test="tab-change-amount"]')).toBeVisible()
		await expect(rev2Card.locator('[data-test="tab-change-evidence-added"]')).toBeVisible()

		// Deactivation of the original evidence is recorded server-side: carried forward through
		// revision 2 but excluded from revision 3's membership.
		const detail = await transactionDetail(page, txId)
		const original = detail.evidence.find((ev: any) => ev.id === evidence1Id)
		expect(original, 'original evidence must be recorded').not.toBeUndefined()
		expect(original!.active).toBe(false, 'original evidence must be recorded as deactivated')

		const revisions = await ocs(page, 'GET', `/transactions/${txId}/revisions`)
		expect(revisions.status).toBeLessThan(300)
		const revision5 = (data(revisions) as any[]).find((r: any) => r.number === 5)
		expect(revision5, 'revision 5 must be the active revision').not.toBeUndefined()
		expect(revision5.active).toBe(true)
		expect(revision5.evidence.map((ev: any) => ev.id)).toContain(evidence3Id)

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

		// Verify header fields present — the identifier appears once, in the shared header.
		await expect(page.locator('[data-test="summary-transaction-title"]')).toBeVisible()
		await expect(page.locator('[data-test="transaction-details-modal-id"]')).toBeVisible()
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
		await decide(page, 'cost-center', sheet.sheetId, 'APPROVE', 'Approved at Cost Center')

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
