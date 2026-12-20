<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { t } from '@nextcloud/l10n'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import type { NcSelectUsersModel } from '@nextcloud/vue/components/NcSelectUsers'
import { searchUsers, type UserSuggestion } from '@/services/usersApi'

const props = defineProps<{
	modelValue: string | null
	placeholder?: string
	label?: string
	disabled?: boolean
	required?: boolean
}>()

const emit = defineEmits(['update:modelValue'])

const options = ref<UserSuggestion[]>([])
const loading = ref(false)
const noResults = ref(false)
const error = ref<string | null>(null)
// Resolved display identity for the currently bound user id, so an existing
// assignment (e.g. a cost center manager opened for editing) shows a readable
// name and avatar instead of a bare id.
const resolvedName = ref<string | null>(null)

const debounceTimer = ref<ReturnType<typeof setTimeout> | null>(null)

async function doSearch(term: string): Promise<void> {
	if (debounceTimer.value) clearTimeout(debounceTimer.value)
	debounceTimer.value = setTimeout(async () => {
		const trimmed = term.trim()
		error.value = null
		if (trimmed.length < 2) {
			options.value = []
			loading.value = false
			noResults.value = false
			return
		}
		loading.value = true
		noResults.value = false
		try {
			const results = await searchUsers(trimmed)
			options.value = results
			noResults.value = results.length === 0
		} catch {
			options.value = []
			noResults.value = false
			error.value = t('pettycash', 'settingsAdmin.error.userSearchFailed')
		} finally {
			loading.value = false
		}
	}, 250)
}

/**
 * Resolve the display name for a bound user id so a pre-existing selection
 * renders readably (manager / senior manager on an opened edit dialog).
 */
async function resolveSelected(uid: string): Promise<void> {
	if (!uid) {
		resolvedName.value = null
		return
	}
	try {
		const results = await searchUsers(uid)
		const match = results.find((u) => u.id === uid)
		resolvedName.value = match ? match.displayName : uid
	} catch {
		resolvedName.value = uid
	}
}

watch(
	() => props.modelValue,
	(uid) => void resolveSelected(uid ?? ''),
	{ immediate: true },
)

function onUserSelected(user: NcSelectUsersModel | NcSelectUsersModel[]): void {
	const selected = Array.isArray(user) ? user[0] : user
	if (!selected) return
	resolvedName.value = selected.displayName || selected.id
	emit('update:modelValue', selected.id)
}

const optionLabel = computed(() => props.label ?? t('pettycash', 'settingsAdmin.userPicker.label'))
const optionPlaceholder = computed(() => props.placeholder ?? t('pettycash', 'settingsAdmin.userPicker.placeholder'))

const selectedUser = computed((): NcSelectUsersModel | undefined => {
	if (!props.modelValue) return undefined
	return {
		id: props.modelValue,
		displayName: resolvedName.value ?? props.modelValue,
	}
})
</script>

<template>
	<NcSelectUsers
		:model-value="selectedUser"
		@update:model-value="onUserSelected($event)"
		:options="options"
		@search="doSearch($event)"
		:loading="loading"
		:placeholder="optionPlaceholder"
		:label="optionLabel"
		:disabled="props.disabled"
		:required="props.required"
	>
		<template #option="{ option }">
			<div class="pc-user-picker-option">
				<span class="pc-user-picker-name">{{ option.displayName }}</span>
				<span class="pc-user-picker-id">({{ option.id }})</span>
			</div>
		</template>
		<template #selected-option="{ selectedOption }">
			<div class="pc-user-picker-selected">
				<span class="pc-user-picker-name">{{ selectedOption.displayName }}</span>
			</div>
		</template>
		<template v-if="error && !loading" #empty>
			<div class="pc-user-picker-error">{{ error }}</div>
		</template>
		<template v-else-if="noResults && !loading" #empty>
			<div class="pc-user-picker-no-results">{{ t('pettycash', 'settingsAdmin.userPicker.noResults') }}</div>
		</template>
		<template v-else-if="loading" #empty>
			<div class="pc-user-picker-loading">{{ t('pettycash', 'settingsAdmin.userPicker.loading') }}</div>
		</template>
	</NcSelectUsers>
</template>

<style scoped>
.pc-user-picker-option {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 8px;
}

.pc-user-picker-name {
	font-weight: 500;
}

.pc-user-picker-id {
	font-size: 0.85rem;
	opacity: 0.7;
	font-family: monospace;
}

.pc-user-picker-selected {
	display: flex;
	gap: 8px;
	align-items: center;
}

.pc-user-picker-no-results,
.pc-user-picker-loading,
.pc-user-picker-error {
	padding: 12px;
	font-size: var(--font-size-floor);
	opacity: 0.8;
	text-align: center;
}

.pc-user-picker-error {
	color: var(--color-error-text, var(--color-error));
}
</style>
