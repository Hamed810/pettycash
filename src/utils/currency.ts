import { activeLanguage } from '@/utils/locale'

/**
 * Currency display names and units, localised to the active language.
 *
 * The account API returns only the ISO 4217 code (`IRR`, `USD`, `EUR`). The v3 prototype shows
 * the code beside a localised currency name and a localised unit after the balance, so those two
 * display strings are resolved here from the code. Codes without an entry fall back to the code
 * itself for both name and unit.
 */
const CURRENCY_NAMES: Record<string, Record<string, string>> = {
	IRR: { en: 'Iranian Rial', fa: 'ریال ایران' },
	USD: { en: 'US Dollar', fa: 'دلار آمریکا' },
	EUR: { en: 'Euro', fa: 'یورو' },
}

const CURRENCY_UNITS: Record<string, Record<string, string>> = {
	IRR: { en: 'Rial', fa: 'ریال' },
	USD: { en: 'Dollar', fa: 'دلار' },
	EUR: { en: 'Euro', fa: 'یورو' },
}

function languageKey(): 'en' | 'fa' {
	const language = activeLanguage()
	return language.startsWith('fa') ? 'fa' : 'en'
}

/** Localised display name for a currency code (e.g. "US Dollar" / "دلار آمریکا"). */
export function currencyName(code: string): string {
	return CURRENCY_NAMES[code]?.[languageKey()] ?? code
}

/** Localised unit shown after a balance (e.g. "Dollar" / "دلار"). */
export function currencyUnit(code: string): string {
	return CURRENCY_UNITS[code]?.[languageKey()] ?? code
}
