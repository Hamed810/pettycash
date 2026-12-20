import { ocs, mutate, commandId } from './http'
import type {
	CostCenter,
	CostCenterWrite,
	Currency,
	CurrencyWrite,
	ExpenseType,
	ExpenseTypeWrite,
	FinanceAssignment,
	FinanceAssignmentWrite,
	Page,
	CommandOptions,
	ConfigurationAuditEntry,
	ConfigurationOverview
} from '../types/api'

export interface ConfigurationListParams {
	page?: number
	pageSize?: number
}

function pageQuery(page: number, pageSize: number): string {
	const query = new URLSearchParams()
	query.set('page', String(page))
	query.set('pageSize', String(pageSize))
	return query.toString()
}

/**
 * The cost centers within the caller's view scope.
 *
 * Only active ones are requested, because a transaction is submitted against the cost center that is
 * in force on its expense date; an inactive center must not be offered. The scope is the server's
 * to decide, so nothing about the caller's role is sent.
 */
export async function listCostCenters(params: ConfigurationListParams = {}): Promise<Page<CostCenter>> {
	const { page = 1, pageSize = 100 } = params
	return ocs<Page<CostCenter>>(`/configuration/cost-centers?${pageQuery(page, pageSize)}&active=true`)
}

/**
 * The expense types, restricted to the active ones.
 *
 * `GET /configuration/expense-types` declares only `page` and `pageSize`, so the `active` filter is
 * applied to the returned page rather than asked for. FR-023 requires "one *active* expense type" at
 * submission, so a deactivated type must not be selectable.
 */
export async function listActiveExpenseTypes(params: ConfigurationListParams = {}): Promise<Page<ExpenseType>> {
	const { page = 1, pageSize = 100 } = params
	const response = await ocs<Page<ExpenseType>>(`/configuration/expense-types?${pageQuery(page, pageSize)}`)
	return { ...response, items: response.items.filter((type) => type.active) }
}

/**
 * T088: the administrator's write surface for reference data, one function per endpoint.
 *
 * Each create takes the contract's `*Write` shape and each update takes it plus the
 * optimistic-lock version the server requires — the same `mutate()` + `CommandOptions` shape
 * `sheetsApi.updateSheet()` uses, so a stale write is refused as a conflict the caller recovers
 * from by reloading rather than applied to a row that moved on.
 *
 * `CurrencyId` is the code itself (T081), cost centers and finance assignments are addressed by
 * public UUID, and expense types by title — three different identity rules the server owns, so the
 * functions take the identifier each endpoint declares rather than normalising them.
 */
export async function listCurrencies(params: ConfigurationListParams = {}): Promise<Page<Currency>> {
	const { page = 1, pageSize = 100 } = params
	return ocs<Page<Currency>>(`/configuration/currencies?${pageQuery(page, pageSize)}`)
}

export async function createCurrency(data: CurrencyWrite, options: CommandOptions = {}): Promise<Currency> {
	return mutate<Currency>('/configuration/currencies', 'POST', data, options.commandId ?? commandId())
}

export async function updateCurrency(
	code: string,
	data: CurrencyWrite,
	expectedVersion: number,
	options: CommandOptions = {}
): Promise<Currency> {
	return mutate<Currency>(
		`/configuration/currencies/${encodeURIComponent(code)}`,
		'PATCH',
		{ ...data, expectedVersion },
		options.commandId ?? commandId()
	)
}

export async function createCostCenter(data: CostCenterWrite, options: CommandOptions = {}): Promise<CostCenter> {
	return mutate<CostCenter>('/configuration/cost-centers', 'POST', data, options.commandId ?? commandId())
}

export async function updateCostCenter(
	costCenterId: string,
	data: CostCenterWrite,
	expectedVersion: number,
	options: CommandOptions = {}
): Promise<CostCenter> {
	return mutate<CostCenter>(
		`/configuration/cost-centers/${encodeURIComponent(costCenterId)}`,
		'PATCH',
		{ ...data, expectedVersion },
		options.commandId ?? commandId()
	)
}

export async function listExpenseTypes(params: ConfigurationListParams = {}): Promise<Page<ExpenseType>> {
	const { page = 1, pageSize = 100 } = params
	return ocs<Page<ExpenseType>>(`/configuration/expense-types?${pageQuery(page, pageSize)}`)
}

export async function createExpenseType(data: ExpenseTypeWrite, options: CommandOptions = {}): Promise<ExpenseType> {
	return mutate<ExpenseType>('/configuration/expense-types', 'POST', data, options.commandId ?? commandId())
}

export async function updateExpenseType(
	title: string,
	data: ExpenseTypeWrite,
	expectedVersion: number,
	options: CommandOptions = {}
): Promise<ExpenseType> {
	return mutate<ExpenseType>(
		`/configuration/expense-types/${encodeURIComponent(title)}`,
		'PATCH',
		{ ...data, expectedVersion },
		options.commandId ?? commandId()
	)
}

export async function listFinanceAssignments(params: ConfigurationListParams = {}): Promise<FinanceAssignment[]> {
	const { page = 1, pageSize = 100 } = params
	return ocs<FinanceAssignment[]>(`/configuration/finance-assignments?${pageQuery(page, pageSize)}`)
}

/**
 * Administrator-scoped account directory for native settings.
 *
 * Lists every petty-cash account in the system, unlike `listAccounts()` which returns only the
 * caller's own accounts. Intended for the Feature 014 native settings "Petty Cash Accounts"
 * section, which is an administrator configuration read.
 */
export interface AccountDirectoryItem {
	id: string
	holder: string
	currency: string
	currencyName: string
	balance: number
	minorUnit: number
	active: boolean
	version: number
	createdAt: string | null
}

export interface AccountDirectoryPage {
	items: AccountDirectoryItem[]
	page: number
	pageSize: number
	total: number
}

export interface AccountDirectoryParams {
	page?: number
	pageSize?: number
	search?: string
	currency?: string
	status?: 'all' | 'active' | 'inactive'
}

export async function listAccountDirectory(params: AccountDirectoryParams = {}): Promise<AccountDirectoryPage> {
	const { page = 1, pageSize = 25, search, currency, status } = params
	const query = new URLSearchParams()
	query.set('page', String(page))
	query.set('pageSize', String(pageSize))
	if (search !== undefined && search !== '') query.set('search', search)
	if (currency !== undefined && currency !== '' && currency !== 'all') query.set('currency', currency)
	if (status !== undefined && status !== 'all') query.set('status', status)
	return ocs<AccountDirectoryPage>(`/configuration/accounts?${query.toString()}`)
}

export async function createFinanceAssignment(
	data: FinanceAssignmentWrite,
	options: CommandOptions = {}
): Promise<FinanceAssignment> {
	return mutate<FinanceAssignment>(
		'/configuration/finance-assignments',
		'POST',
		data,
		options.commandId ?? commandId()
	)
}

export async function listConfigurationAudit(params: {
	dateFrom?: string
	dateTo?: string
	entityType?: string
	actor?: string
	operation?: string
	search?: string
	page?: number
	pageSize?: number
} = {}): Promise<Page<ConfigurationAuditEntry>> {
	const query = new URLSearchParams()
	if (params.dateFrom) query.set('dateFrom', params.dateFrom)
	if (params.dateTo) query.set('dateTo', params.dateTo)
	if (params.entityType) query.set('entityType', params.entityType)
	if (params.actor) query.set('actor', params.actor)
	if (params.operation) query.set('operation', params.operation)
	if (params.search) query.set('search', params.search)
	if (params.page !== undefined) query.set('page', String(params.page))
	if (params.pageSize !== undefined) query.set('pageSize', String(params.pageSize))
	return ocs<Page<ConfigurationAuditEntry>>(`/configuration/audit?${query.toString()}`)
}

export async function loadConfigurationOverview(): Promise<ConfigurationOverview> {
	return ocs<ConfigurationOverview>('/configuration/overview')
}
