<template>
	<NcDialog :name="tr('Add to shopping list')" size="small" @closing="$emit('close')">
		<p class="cn-muted">{{ tr('Ingredients for {servings} servings will be added.', { servings }) }}</p>
		<ul class="cn-lists">
			<li v-for="list in lists" :key="list.id">
				<NcButton wide variant="secondary" :disabled="busy" @click="addTo(list.id)">{{ list.name }}</NcButton>
			</li>
		</ul>
		<form class="cn-lists__new" @submit.prevent="createList">
			<NcTextField v-model="newName" :label="tr('New list')" />
			<NcButton type="submit" variant="primary" :disabled="busy || !newName.trim()">{{ tr('Create') }}</NcButton>
		</form>
	</NcDialog>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { api } from '../api'
import type { ShoppingList } from '../types'
import { tr } from '../utils/format'

const props = defineProps<{ recipeIds: number[], servings: number }>()
const emit = defineEmits<{ close: [], added: [list: ShoppingList] }>()

const lists = ref<ShoppingList[]>([])
const busy = ref(false)
const newName = ref(tr('Weekly shopping'))
const selections = () => props.recipeIds.map(recipeId => ({ recipeId, servings: props.servings }))

onMounted(async () => {
	lists.value = (await api.shoppingLists()).filter(l => l.status !== 'archived')
})

async function addTo(id: number) {
	busy.value = true
	try {
		const list = await api.addRecipesToList(id, selections())
		showSuccess(tr('Added to “{name}”', { name: list.name }))
		emit('added', list)
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}

async function createList() {
	busy.value = true
	try {
		const list = await api.createShoppingList(newName.value.trim(), selections())
		showSuccess(tr('Added to “{name}”', { name: list.name }))
		emit('added', list)
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}
</script>

<style scoped>
.cn-lists { display: flex; flex-direction: column; gap: 8px; margin: 12px 0; }
.cn-lists__new { display: flex; gap: 8px; align-items: flex-end; margin-bottom: 12px; }
</style>
