<template>
	<div class="cn-page cn-shopping">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Shopping lists') }}</span>
				<h1>{{ list ? list.name : tr('Shopping lists') }}</h1>
				<p v-if="list">{{ tr('{checked} of {total} done', { checked: checkedCount, total: list.items?.length ?? 0 }) }}</p>
			</div>
			<div v-if="list" class="cn-shopping__head-actions">
				<NcButton variant="secondary" :to="{ name: 'shopping' }">
					<template #icon><ArrowLeft :size="20" /></template>
					{{ tr('All lists') }}
				</NcButton>
				<NcActions :aria-label="tr('More actions')">
					<NcActionButton @click="hideChecked = !hideChecked">
						<template #icon><Check :size="20" /></template>
						{{ hideChecked ? tr('Show checked items') : tr('Hide checked items') }}
					</NcActionButton>
					<NcActionButton @click="removeList(list.id)">
						<template #icon><TrashCanOutline :size="20" /></template>
						{{ tr('Delete list') }}
					</NcActionButton>
				</NcActions>
			</div>
		</header>

		<!-- Overview of all lists -->
		<template v-if="!id">
			<form class="cn-card cn-shopping__new" @submit.prevent="createList">
				<NcTextField v-model="newListName" :label="tr('New list name')" />
				<NcButton type="submit" variant="primary" :disabled="!newListName.trim()">
					<template #icon><Plus :size="20" /></template>
					{{ tr('Create') }}
				</NcButton>
			</form>
			<NcEmptyContent v-if="lists.length === 0" :name="tr('No shopping lists yet')" :description="tr('Create one here or add a recipe from its page.')">
				<template #icon><CartOutline /></template>
			</NcEmptyContent>
			<div class="cn-grid">
				<RouterLink v-for="l in lists" :key="l.id" class="cn-card cn-listcard" :to="{ name: 'shopping-list', params: { id: l.id } }">
					<CartOutline :size="28" />
					<strong>{{ l.name }}</strong>
					<span class="cn-muted">{{ tr('{checked} of {total} done', { checked: l.checkedCount ?? 0, total: l.itemCount ?? 0 }) }}</span>
					<span class="cn-bar"><span :style="{ width: `${l.itemCount ? ((l.checkedCount ?? 0) / l.itemCount) * 100 : 0}%` }" /></span>
				</RouterLink>
			</div>
		</template>

		<!-- One list -->
		<template v-else-if="list">
			<div class="cn-bar cn-bar--big"><span :style="{ width: `${progress}%` }" /></div>
			<form class="cn-card cn-shopping__add" @submit.prevent="addItem">
				<NcTextField v-model="newItem" :label="tr('Add item, e.g. “2 l milk”')" />
				<NcButton type="submit" variant="primary" :disabled="!newItem.trim()" :aria-label="tr('Add')"><template #icon><Plus :size="20" /></template></NcButton>
			</form>
			<section v-for="group in groups" :key="group.name" class="cn-card cn-group">
				<h2>{{ group.name }}</h2>
				<ul>
					<li v-for="item in group.items" :key="item.id" :class="{ checked: item.checked }">
						<label>
							<input type="checkbox" :checked="item.checked" @change="toggle(item)">
							<span class="cn-box"><Check v-if="item.checked" :size="14" /></span>
							<span class="cn-item__name">{{ item.name }}</span>
							<span class="cn-item__qty">{{ [item.quantity, unitLabel(item.unit)].filter(Boolean).join(' ') }}</span>
						</label>
					</li>
				</ul>
			</section>
		</template>
		<NcLoadingIcon v-else :size="44" />
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showError } from '@nextcloud/dialogs'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import CartOutline from 'vue-material-design-icons/CartOutline.vue'
import Check from 'vue-material-design-icons/Check.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { api } from '../api'
import type { ShoppingItem, ShoppingList } from '../types'
import { aisleFor } from '../utils/aisles'
import { parseIngredientLine } from '../utils/draft'
import { tr, unitLabel } from '../utils/format'

const props = defineProps<{ id?: number }>()
const router = useRouter()

const lists = ref<ShoppingList[]>([])
const list = ref<ShoppingList | null>(null)
const newListName = ref('')
const newItem = ref('')
const hideChecked = ref(false)

const checkedCount = computed(() => list.value?.items?.filter(i => i.checked).length ?? 0)
const progress = computed(() => list.value?.items?.length ? (checkedCount.value / list.value.items.length) * 100 : 0)
const groups = computed(() => {
	const map = new Map<string, ShoppingItem[]>()
	for (const item of list.value?.items ?? []) {
		if (hideChecked.value && item.checked) continue
		const key = item.category || aisleFor(item.name)
		map.set(key, [...(map.get(key) ?? []), item])
	}
	const order = (name: string) => name === tr('Other') ? 1 : 0
	return [...map.entries()].sort((a, b) => order(a[0]) - order(b[0])).map(([name, items]) => ({ name, items: items.sort((a, b) => Number(a.checked) - Number(b.checked)) }))
})

async function toggle(item: ShoppingItem) {
	item.checked = !item.checked
	try {
		await api.updateShoppingItem(list.value!.id, item.id, { checked: item.checked })
	} catch (e) {
		item.checked = !item.checked
		showError((e as Error).message)
	}
}

async function addItem() {
	const parsed = parseIngredientLine(newItem.value)
	const item = await api.addShoppingItem(list.value!.id, { name: parsed.name, quantity: parsed.quantity || null, unit: parsed.unit || null })
	list.value!.items = [...(list.value!.items ?? []), item]
	newItem.value = ''
}

async function createList() {
	const created = await api.createShoppingList(newListName.value.trim())
	router.push({ name: 'shopping-list', params: { id: created.id } })
}

async function removeList(id: number) {
	if (!window.confirm(tr('Delete this shopping list?'))) return
	await api.deleteShoppingList(id)
	router.push({ name: 'shopping' })
}

onMounted(async () => {
	if (props.id) list.value = await api.shoppingList(props.id)
	else lists.value = await api.shoppingLists()
})
</script>

<style scoped lang="scss">
.cn-shopping {
	max-width: 900px;

	&__head-actions { display: flex; gap: 8px; align-items: center; }
	&__new, &__add { display: flex; gap: 10px; align-items: flex-end; padding: 14px 16px; margin-bottom: 20px; }
}

.cn-listcard {
	display: flex;
	flex-direction: column;
	gap: 6px;
	padding: 18px;
	color: inherit;

	:deep(.material-design-icon) { color: var(--cn-accent); align-self: flex-start; }
	strong { font-size: 17px; }
	&:hover { box-shadow: var(--cn-shadow-hover); }
}

.cn-bar {
	display: block;
	height: 6px;
	border-radius: 999px;
	background: var(--color-background-dark);
	overflow: hidden;

	> span { display: block; height: 100%; background: var(--cn-herb); transition: width .3s; }
	&--big { height: 8px; margin-bottom: 20px; }
}

.cn-group {
	padding: 14px 18px;
	margin-bottom: 14px;

	h2 { font-size: 14px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: var(--cn-accent); margin: 0 0 6px; }

	li label {
		display: grid;
		grid-template-columns: 24px 1fr auto;
		gap: 12px;
		align-items: center;
		padding: 10px 4px;
		border-bottom: 1px solid var(--color-border);
		cursor: pointer;

		input { position: absolute; opacity: 0; pointer-events: none; }
	}

	li:last-child label { border-bottom: none; }
	li.checked .cn-item__name, li.checked .cn-item__qty { text-decoration: line-through; opacity: .5; }
}

.cn-box {
	width: 22px; height: 22px; border-radius: 7px;
	border: 2px solid var(--color-border-dark);
	display: grid; place-items: center;

	.checked & { background: var(--cn-herb); border-color: var(--cn-herb); color: #fff; }
}

.cn-item__qty { color: var(--color-text-maxcontrast); font-weight: 600; white-space: nowrap; }
</style>
