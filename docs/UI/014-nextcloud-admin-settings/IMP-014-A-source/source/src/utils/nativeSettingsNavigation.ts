/** Read a server-rendered, same-origin navigation hint; never infer platform status from app roles. */
export function nativeSettingsUrl(): string | null {
	const value = document.getElementById('pettycash-app')?.dataset.nativeSettingsUrl
	if (!value) return null
	try {
		const url = new URL(value, window.location.href)
		return url.origin === window.location.origin && /^https?:$/.test(url.protocol) ? value : null
	} catch {
		return null
	}
}

export type LegacyAdminDestination = 'native' | 'legacy' | 'funding' | 'forbidden'

/** A presentation decision, never an authorization grant. OCS operations retain server checks. */
export function resolveLegacyAdminDestination(
	canAdminister: boolean,
	platformSettingsUrl: string | null,
	legacyRequested: boolean,
): LegacyAdminDestination {
	if (!canAdminister) return 'forbidden'
	if (!platformSettingsUrl) return 'funding'
	return legacyRequested ? 'legacy' : 'native'
}

export function openNativeSettings(url: string): void {
	// Replace the hash-route entry so Back does not immediately redirect again.
	window.location.replace(url)
}
