<script setup lang="ts">
import { computed } from 'vue'
import { t } from '@nextcloud/l10n'
import type { Money } from '@/types/api'
import { formatMoney } from '@/utils/money'

const props = withDefaults(
	defineProps<{
		balance: Money
		minorUnit: number
		/**
		 * Finance Holder Management surfaces render the authoritative signed value
		 * (real minus sign, red text) without the explanatory owed label. Other
		 * surfaces keep the default owed-label presentation.
		 */
		signed?: boolean
	}>(),
	{ signed: false }
)

const negative = computed(() => props.balance.amountMinor < 0)
</script>

<template>
	<span
		v-if="props.signed"
		:data-testid="negative ? 'balance-negative' : 'balance'"
		:class="{ 'balance--negative': negative }"
		:aria-label="formatMoney(balance)"
	>
		{{ formatMoney(balance) }}
	</span>
	<span
		v-else
		:data-testid="negative ? 'balance-owed' : 'balance'"
		:class="{ 'balance--owed': negative }"
		:aria-label="
			negative
				? t('pettycash', 'financeBalance.owedLabel')
				: formatMoney(balance)
		"
	>
		<template v-if="negative">
			{{ formatMoney({ ...props.balance, amountMinor: Math.abs(props.balance.amountMinor) }) }}
			<span class="balance__owed-label">{{ t('pettycash', 'financeBalance.owedLabel') }}</span>
		</template>
		<template v-else>
			{{ formatMoney(props.balance) }}
		</template>
	</span>
</template>

<style scoped>
.balance--negative,
.balance--owed {
	color: var(--color-error-text);
}

.balance__owed-label {
	display: block;
	font-size: 0.75em;
	opacity: 0.75;
}
</style>
