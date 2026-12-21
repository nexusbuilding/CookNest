<template>
	<NcDialog :name="tr('Add to meal plan')" size="small" @closing="$emit('close')">
		<form class="cn-plan-form" @submit.prevent="save">
			<NcDateTimePickerNative id="cn-plan-date" v-model="date" type="date" :label="tr('Day')" />
			<div class="cn-plan-form__slots" role="radiogroup" :aria-label="tr('Meal')">
				<button v-for="s in mealSlots" :key="s" type="button" class="cn-chip" :class="{ active: slot === s }" @click="slot = s">{{ slotLabel(s) }}</button>
			</div>
			<NcTextField v-model="servingsText" type="number" min="1" :label="tr('Servings')" />
			<NcButton type="submit" variant="primary" wide :disabled="busy">{{ tr('Add to plan') }}</NcButton>
		</form>
	</NcDialog>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { api } from '../api'
import { isoDate, mealSlots, slotLabel, tr } from '../utils/format'

const props = defineProps<{ recipeId: number, servings: number }>()
const emit = defineEmits<{ close: [], added: [] }>()

const date = ref(new Date())
const slot = ref<string>(new Date().getHours() < 14 ? 'lunch' : 'dinner')
const servingsText = ref(String(props.servings))
const busy = ref(false)

async function save() {
	busy.value = true
	try {
		await api.createMeal({ recipeId: props.recipeId, date: isoDate(date.value), slot: slot.value, servings: Math.max(1, Number(servingsText.value) || 1) })
		showSuccess(tr('Added to the meal plan'))
		emit('added')
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.cn-plan-form { display: flex; flex-direction: column; gap: 14px; padding-bottom: 12px; }
.cn-plan-form__slots { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
