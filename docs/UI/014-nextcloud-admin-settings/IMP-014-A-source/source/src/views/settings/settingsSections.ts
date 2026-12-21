/** Canonical order from the approved Revision 5 workspace. */
export const SETTINGS_SECTIONS = [
	'overview',
	'cost-centers',
	'finance-managers',
	'expense-types',
	'currencies',
	'accounts',
	'audit',
] as const

export type SettingsSection = typeof SETTINGS_SECTIONS[number]
export type SettingsSectionState = 'pending' | 'loading' | 'empty' | 'error' | 'forbidden'
