<template>
	<div class="compact-sheet-identity" :dir="direction">
		<div class="compact-sheet-identity__text">
			<NcButton
				class="compact-sheet-identity__title"
				variant="tertiary"
				:title="title"
				:aria-label="title"
				data-testid="sheet-title"
				@click="onTitleClick"
			>
				{{ title }}
			</NcButton>
			<div class="compact-sheet-identity__id">
				<NcIconSvgWrapper
					:path="mdiWalletOutline"
					:size="15"
					aria-hidden="true"
					class="compact-sheet-identity__id-icon sheet-row__icon"
				/>
				<CompactIdentifier :value="reference" data-testid="sheet-reference" />
				<span v-if="meta" class="compact-sheet-identity__meta">· {{ meta }}</span>
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import { direction } from '@/utils/direction'
import { mdiWalletOutline } from '@mdi/js'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import CompactIdentifier from '@/components/review/CompactIdentifier.vue'

interface Props {
	title: string
	reference: string
	meta?: string
	onTitleClick: () => void
}

defineProps<Props>()
</script>

<style scoped>
.compact-sheet-identity {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	gap: 0.5rem;
	min-inline-size: 0;
	width: 100%;
}

.compact-sheet-identity__text {
	display: flex;
	flex-direction: column;
	flex: 1 1 auto;
	min-inline-size: 0;
	gap: 2px;
}

.compact-sheet-identity__title {
	min-block-size: 0;
	padding: 0;
	min-inline-size: 0;
	color: var(--color-main-text);
	font-weight: 700;
	text-align: start;
	line-height: 1.25;
	max-inline-size: 100%;
}

.compact-sheet-identity__title :deep(.button-vue__wrapper) {
	min-inline-size: 0;
	line-height: 1.25;
}

.compact-sheet-identity__title :deep(.button-vue__text) {
	font-weight: 700;
	line-height: 1.25;
	min-inline-size: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.compact-sheet-identity__id {
	display: flex;
	align-items: center;
	gap: 0.3rem;
	max-inline-size: 100%;
	overflow: hidden;
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
	line-height: 1.2;
	font-size: var(--font-size-floor);
	min-block-size: 0;
}

.compact-sheet-identity__id-icon {
	flex: 0 0 auto;
	color: var(--color-text-maxcontrast);
	opacity: 0.85;

	/* Core's `.icon-vue` floor is 34px (touch target); the 15px glyph must not inflate the row. */
	min-inline-size: 15px;
	min-block-size: 15px;
	inline-size: 15px;
	block-size: 15px;
}

.compact-sheet-identity__id .compact-identifier {
	color: var(--color-text-maxcontrast);
	line-height: 1.2;
}

.compact-sheet-identity__id .compact-identifier__value {
	overflow: hidden;
	text-overflow: ellipsis;
	max-inline-size: 100%;
	white-space: nowrap;
}

.compact-sheet-identity__meta {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-floor);
	white-space: nowrap;
}
</style>
