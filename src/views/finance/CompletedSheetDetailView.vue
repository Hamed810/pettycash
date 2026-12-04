<template>
	<div class="completed-sheet-detail-view" :dir="direction" data-testid="completed-sheet-detail-view">
		<CompletedSheetDetail
			:sheet-id="route.params.sheetId as string"
			@close="onClose"
		/>
	</div>
</template>

<script setup lang="ts">
import { direction } from '@/utils/direction'
import { useRoute, useRouter } from 'vue-router'
import CompletedSheetDetail from '@/components/finance/CompletedSheetDetail.vue'

const route = useRoute()
const router = useRouter()

function onClose(): void {
	void router.push({ name: 'finance-completed-sheets' })
}
</script>

<style scoped>
.completed-sheet-detail-view {
	padding: 16px;
}
</style>
