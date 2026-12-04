import { defineConfig, devices } from '@playwright/test'

/**
 * Isolated configuration for the finance-ledger browser-integrity mission.
 *
 * Deliberately has no globalSetup and no shared storage state: this run is one
 * stateful business scenario and each actor signs in through the real Nextcloud
 * login form in its own browser context. The scenario is not retried because a
 * retry would create a second set of financial records.
 */
export default defineConfig({
	testDir: 'tests/E2E',
	testMatch: 'finance-ledger-browser-integrity.spec.ts',
	fullyParallel: false,
	workers: 1,
	retries: 0,
	timeout: 45 * 60_000,
	reporter: [['list']],
	use: {
		baseURL: process.env.PETTYCASH_BASE_URL ?? 'http://localhost:8081',
		// No trace/video: the scenario handles credentials and financial records, and
		// failure evidence is captured explicitly as screenshots plus the manifest.
		trace: 'off',
		video: 'off',
		screenshot: 'off',
		storageState: { cookies: [], origins: [] },
	},
	projects: [
		{
			name: 'chrome-desktop',
			use: {
				...devices['Desktop Chrome'],
				browserName: 'chromium',
				channel: 'chrome',
				viewport: { width: 1440, height: 900 },
			},
		},
	],
})
