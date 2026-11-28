import type { Router } from 'vue-router'

/**
 * UI-PUR-010: the Accounts page remembers the context a sheet visit came from.
 *
 * ## The rule, stated once
 *
 * Leaving Accounts for a sheet and coming back must return the reader to the same place — same
 * account, same filters, same page, same scroll — while a *fresh* visit to Accounts (from the
 * dashboard, the sidebar, a reload) starts clean: first account, no filters, page 1. "Back"
 * therefore has to be distinguished from "arrived", and that distinction is a navigation fact, not
 * something a component can infer from its own state.
 *
 * ## Why the router records it
 *
 * Accounts is remounted on return (the detail view replaces it), so anything it remembers in
 * component state is gone. The decision depends on the pair (destination, source), which only the
 * router sees: `to.name === 'accounts'` arriving from `sheet-detail` is a return; every other
 * arrival is fresh. A `beforeEach` hook records that one boolean, and Accounts reads it in
 * `onMounted`. The hook is installed from `createAppRouter()`, not in the view, so a route change
 * cannot silently stop recording it.
 *
 * ## Why the statement is refetched rather than cached
 *
 * A "restored" statement that shows the rows the browser happened to keep would show amounts that
 * are minutes old — and this screen is where a purchaser reconciles their ledger. The account,
 * filters, and page are restored; the rows are always the server's current ones.
 */

/** The routes a reader can reach from Accounts and reasonably expect to return from. */
export const STATEMENT_CONTEXT_ROUTES = new Set(['sheet-detail'])

/** `true` when the current navigation into Accounts is a return from a sheet surface. */
let returning = false

/** The origin of the current sheet-detail visit: `'accounts'` when entered from Accounts, otherwise `null`. */
let sheetDetailOrigin: 'accounts' | null = null

/** The scroll offset captured when the reader left Accounts for a sheet. */
let scrollOffset = 0

/** The selected account id captured when the reader left Accounts for a sheet. */
let capturedAccountId: string | null = null

/** The movement filters captured when the reader left Accounts for a sheet. */
let capturedFilters: Record<string, string | undefined> = {}

/** The movement page captured when the reader left Accounts for a sheet. */
let capturedPage = 1

/**
 * Records, for the lifetime of the router, whether an arrival at Accounts is a return.
 *
 * The guard never redirects or cancels: it only records the pair. Navigation behaviour is unchanged.
 */
export function installStatementReturnTracking(router: Router): void {
	router.beforeEach((to, from) => {
		returning =
			to.name === 'accounts' &&
			typeof from.name === 'string' &&
			STATEMENT_CONTEXT_ROUTES.has(from.name)

		// Record the origin of a sheet-detail visit so workspace close can return
		// to the correct entry point. Only set on entry from a different route so
		// internal sheet-detail navigation (e.g. transaction surface) does not reset it.
		if (to.name === 'sheet-detail' && from.name !== 'sheet-detail') {
			sheetDetailOrigin = from.name === 'accounts' ? 'accounts' : null
		}
	})
}

/** Whether Accounts was entered from a sheet surface (restore) or from anywhere else (fresh). */
export function isReturningToStatement(): boolean {
	return returning
}

/** Whether the current sheet-detail visit was entered from Accounts. */
export function isSheetDetailFromAccounts(): boolean {
	return sheetDetailOrigin === 'accounts'
}

/** Captures the context the reader leaves Accounts with. */
export function rememberStatementContext(context: {
	accountId: string | null
	filters: Record<string, string | undefined>
	page: number
	scrollOffset: number
}): void {
	capturedAccountId = context.accountId
	capturedFilters = { ...context.filters }
	capturedPage = context.page
	scrollOffset = Number.isFinite(context.scrollOffset) && context.scrollOffset > 0 ? Math.round(context.scrollOffset) : 0
}

/** Consumes the captured context: a return restores once, and a second mount does not replay it. */
export function takeStatementContext(): {
	accountId: string | null
	filters: Record<string, string | undefined>
	page: number
	scrollOffset: number
} {
	const value = {
		accountId: capturedAccountId,
		filters: { ...capturedFilters },
		page: capturedPage,
		scrollOffset,
	}
	capturedAccountId = null
	capturedFilters = {}
	capturedPage = 1
	scrollOffset = 0
	return value
}

/** Forgets everything this module remembers. */
export function resetStatementSession(): void {
	returning = false
	sheetDetailOrigin = null
	capturedAccountId = null
	capturedFilters = {}
	capturedPage = 1
	scrollOffset = 0
}
