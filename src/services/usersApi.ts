import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'
import type { AxiosRequestConfig } from 'axios'

export interface UserSuggestion {
	id: string
	displayName: string
	email?: string | null
}

function userSearchConfig(searchTerm: string): AxiosRequestConfig {
	return {
		url: generateOcsUrl('/cloud/users'),
		params: { search: searchTerm },
		headers: { 'OCS-APIRequest': 'true' },
	}
}

/**
 * Search Nextcloud users by display name or user ID.
 *
 * Calls Nextcloud's OCS users endpoint (`GET /ocs/v2.php/cloud/users?search=`)
 * which is the same backend used by the core sharing UI. Authorization is
 * enforced by Nextcloud itself — only users the caller is allowed to see are
 * returned.
 */
export async function searchUsers(searchTerm: string): Promise<UserSuggestion[]> {
	if (!searchTerm || searchTerm.trim() === '') return []
	const response = await axios.request(userSearchConfig(searchTerm.trim()))
	const data = response?.data
	const users = data?.ocs?.data?.users
	if (!Array.isArray(users)) return []
	return users.map((u: { id: string; displayName: string }) => ({
		id: u.id,
		displayName: u.displayName ?? u.id,
	}))
}
