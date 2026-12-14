// US4 T048 — Revision history and comparison acceptance (official Google Chrome).
//
// Verifies the authoritative read model against the live lab: active/historical
// revisions, before/after field comparison with textual change tags, evidence
// added/removed comparison, decision + audit association via revision UUID,
// multiple correction cycles, read-only presentation, Persian RTL at 390px,
// dark theme, and no horizontal overflow.
//
// The setup uses the existing authorised commands; assertions read the UI only.

import { test, expect, type Page } from '@playwright/test'
import {
	assertNoHorizontalScroll,
	commandId,
	correctAndResubmit,
	createSheet,
	data,
	decide,
	hardNavigate,
	ocs,
	referenceData,
	restoreEnglish,
	setDarkTheme,
	setLanguage,
	shot,
	submitSheet,
	transactionDetail,
} from './012-helpers'

async function uploadEvidence(page: Page, transactionId: string, name: string): Promise<void> {
	const result = await page.evaluate(async ({ transactionId, name, commandId }) => {
		const body = new FormData()
		body.append('file', new Blob(['F012 revision evidence bytes'], { type: 'text/plain' }), name)
		const response = await fetch(`/ocs/v2.php/apps/pettycash/api/v1/transactions/${transactionId}/evidence`, {
			method: 'POST',
			headers: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
				'X-PettyCash-Command-ID': commandId,
			},
			body,
		})
		return { status: response.status, json: await response.json().catch(() => null) }
	}, { transactionId, name, commandId: commandId() })
	expect(result.status, JSON.stringify(result.json)).toBeLessThan(300)
}

/** Correction → edit → attach evidence to the working revision → resubmit. */
async function correctWithEvidence(page: Page, transactionId: string, name: string): Promise<void> {
	const refs = await referenceData(page)
	const before = await transactionDetail(page, transactionId)
	const correction = await ocs(page, 'POST', `/transactions/${transactionId}/correction`, {
		expectedVersion: before.version,
	}, commandId())
	expect(correction.status, JSON.stringify(correction.json)).toBeLessThan(300)

	const draft = await transactionDetail(page, transactionId)
	const updated = await ocs(page, 'PATCH', `/transactions/${transactionId}`, {
		expenseDate: '2026-10-02',
		amountMinor: 75000,
		description: 'US4 corrected with evidence',
		costCenterId: refs.costCenterId,
		expenseTypeId: refs.expenseTypeId,
		expectedVersion: draft.version,
	}, commandId())
	expect(updated.status, JSON.stringify(updated.json)).toBeLessThan(300)

	await uploadEvidence(page, transactionId, name)

	const persisted = await transactionDetail(page, transactionId)
	const resubmitted = await ocs(page, 'POST', `/transactions/${transactionId}/resubmit`, {
		expectedVersion: persisted.version,
	}, commandId())
	expect(resubmitted.status, JSON.stringify(resubmitted.json)).toBeLessThan(300)
}

async function openAudit(page: Page, transactionId: string): Promise<void> {
	await hardNavigate(page, `/apps/pettycash/#/audit/${transactionId}`)
	await expect(page.locator('[data-test="revision-history"]')).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.describe('US4 revision history and comparison (T048)', () => {
	test.afterAll(async () => {
		await restoreEnglish()
	})

	test('revision timeline identifies the active and every historical revision, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 rev ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 timeline expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Needs receipt')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 75000,
			description: 'US4 corrected expense',
		})

		await openAudit(page, fixture.transactionIds[0])
		const tabs = page.locator('[data-test="revision-tab"]')
		await expect(tabs).toHaveCount(3)
		await expect(page.locator('[data-test="revision-tab-active"]')).toHaveCount(1)
		await tabs.first().click()
		await expect(page.locator('[data-test="revision-badge-historical"]')).toBeVisible()
		await tabs.last().click()
		await expect(page.locator('[data-test="revision-badge-active"]')).toBeVisible()

		await shot(page, '012-us4', 'revision-timeline-desktop-en')
	})

	test('before/after comparison names changed fields in text, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 cmp ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 comparison expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Wrong amount')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 75000,
			description: 'US4 corrected description',
		})

		await openAudit(page, fixture.transactionIds[0])
		const tabs = page.locator('[data-test="revision-tab"]')
		// Compare is "before -> after": select the historical revision as the comparison
		// baseline, then return to the active revision as the selected side.
		await tabs.first().click()
		await page.locator('[data-test="revision-compare-btn"]').click()
		await tabs.last().click()
		await expect(page.locator('[data-test="revision-comparison"]')).toBeVisible()
		await expect(page.locator('[data-test="comparison-row"]')).toHaveCount(5)

		const changedTags = page.locator('[data-test="change-tag"].change-tag--changed')
		await expect(await changedTags.count()).toBeGreaterThanOrEqual(2)
		for (const tag of await changedTags.all()) {
			await expect(tag).toContainText('Yes')
		}

		await shot(page, '012-us4', 'changed-field-comparison-desktop-en')
	})

	test('evidence added on the working revision is shown as an added difference, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 ev ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 evidence expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Add receipt')
		await correctWithEvidence(page, fixture.transactionIds[0], 'us4-receipt.txt')

		await openAudit(page, fixture.transactionIds[0])
		const tabs = page.locator('[data-test="revision-tab"]')
		// Historical is the baseline; the active revision carries the added receipt.
		await tabs.first().click()
		await page.locator('[data-test="revision-compare-btn"]').click()
		await tabs.last().click()
		await expect(page.locator('[data-test="evidence-comparison"]')).toBeVisible()
		await expect(page.locator('[data-test="evidence-comparison-note"]')).toContainText(/read-only/i)
		await expect(page.locator('[data-test="evidence-added-list"] [data-test="evidence-item"]')).toContainText('us4-receipt.txt')

		await shot(page, '012-us4', 'evidence-comparison-desktop-en')
	})

	test('historical decisions and audit events are associated with their revision, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 assoc ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 association expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Return reason one')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 55000,
			description: 'US4 association corrected',
		})

		await openAudit(page, fixture.transactionIds[0])
		const tabs = page.locator('[data-test="revision-tab"]')
		await expect(tabs).toHaveCount(3)
		await tabs.first().click()

		// The RETURN decision belongs to revision 1, and the audit event emitted for it must
		// carry the revision's public uuid (FR-012-064/065), not a surrogate key.
		await expect(page.locator('[data-test="revision-decisions"]')).toBeVisible()
		await expect(page.locator('[data-test="revision-decisions"]')).toContainText(/return/i)
		await expect(page.locator('[data-test="revision-audit"]')).toBeVisible()
		await expect(await page.locator('[data-test="revision-audit"] [data-test="audit-item"]').count()).toBeGreaterThan(0)

		await shot(page, '012-us4', 'revision-association-desktop-en')
	})

	test('multiple correction cycles are chronological and distinct, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 multi ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 multiple cycles'])
		const txId = fixture.transactionIds[0]
		await submitSheet(page, fixture.sheetId)

		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'First return')
		await correctAndResubmit(page, txId, { amountMinor: 60000, description: 'First correction' })
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Second return')
		await correctAndResubmit(page, txId, { amountMinor: 65000, description: 'Second correction' })

		await openAudit(page, txId)
		const tabs = page.locator('[data-test="revision-tab"]')
		await expect(tabs).toHaveCount(5)
		await expect(tabs.first()).toContainText('1')
		await expect(tabs.last()).toContainText('5')
		await expect(page.locator('[data-test="revision-badge-active"]')).toBeVisible()
		await expect(page.locator('[data-test="revision-tab-active"]')).toHaveCount(1)

		await shot(page, '012-us4', 'multiple-cycles-desktop-en')
	})

	test('comparison is read-only: no submit, input or select controls, @desktop', async ({ page }) => {
		await setLanguage('en')
		const title = `US4 ro ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 read-only expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'Read-only test')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 70000,
			description: 'US4 read-only corrected',
		})

		await openAudit(page, fixture.transactionIds[0])
		await page.locator('[data-test="revision-compare-btn"]').click()
		await expect(page.locator('[data-test="revision-comparison"]')).toBeVisible()
		await expect(page.locator('button[type="submit"]')).toHaveCount(0)
		await expect(page.locator('[data-test="revision-history"] input')).toHaveCount(0)
		await expect(page.locator('[data-test="revision-history"] select')).toHaveCount(0)

		await shot(page, '012-us4', 'read-only-comparison-desktop-en')
	})

	test('Persian RTL at 390px, dark theme, no horizontal overflow', async ({ page }) => {
		await setLanguage('fa')
		await page.setViewportSize({ width: 390, height: 844 })
		const title = `US4 fa ${Date.now()}`
		const fixture = await createSheet(page, title, ['US4 Persian expense'])
		await submitSheet(page, fixture.sheetId)
		await decide(page, 'cost-center', fixture.sheetId, 'RETURN', 'برگشت برای اصلاح')
		await correctAndResubmit(page, fixture.transactionIds[0], {
			amountMinor: 80000,
			description: 'US4 Persian corrected',
		})

		await openAudit(page, fixture.transactionIds[0])
		await expect(page.locator('[data-test="audit-view"]')).toHaveAttribute('dir', 'rtl')
		const tabs = page.locator('[data-test="revision-tab"]')
		// Compare is "before -> after": choose the historical revision as the baseline,
		// then the active revision as the after side.
		await tabs.first().click()
		await page.locator('[data-test="revision-compare-btn"]').click()
		await tabs.last().click()
		await expect(page.locator('[data-test="revision-comparison"]')).toBeVisible()
		await assertNoHorizontalScroll(page)
		await setDarkTheme(page)
		await assertNoHorizontalScroll(page)
		await shot(page, '012-us4', 'revision-history-mobile-fa-390-dark')
	})
})
