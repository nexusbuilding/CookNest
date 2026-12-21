<template>
	<div class="cn-page">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Cookbook') }}</span>
				<h1>{{ favoritesOnly ? tr('Favorites') : tr('All recipes') }}</h1>
				<p v-if="!loading">{{ plural(recipes.length, '%n recipe', '%n recipes') }}</p>
			</div>
			<NcButton variant="primary" :to="{ name: 'recipe-new' }">
				<template #icon><Plus :size="20" /></template>
				{{ tr('New recipe') }}
			</NcButton>
		</header>

		<div class="cn-toolbar cn-card">
			<NcTextField v-model="search" class="cn-toolbar__search" :label="tr('Search by title, ingredient or tag')" trailing-button-icon="close" :show-trailing-button="search !== ''" @trailing-button-click="search = ''">
				<template #icon><Magnify :size="20" /></template>
			</NcTextField>
			<div class="cn-toolbar__row">
				<div class="cn-toolbar__group" role="group" :aria-label="tr('Time')">
					<button v-for="option in timeOptions" :key="option.value" class="cn-chip" :class="{ active: maxTime === option.value }" @click="maxTime = maxTime === option.value ? 0 : option.value">
						<ClockOutline :size="14" /> {{ option.label }}
					</button>
				</div>
				<NcSelect v-model="sort" class="cn-toolbar__sort" :options="sortOptions" :clearable="false" :input-label="tr('Sort')" label-outside :aria-label-combobox="tr('Sort')" />
			</div>
			<div v-if="categories.length" class="cn-toolbar__group">
				<button v-for="name in categories" :key="name" class="cn-chip" :class="{ active: selectedCategory === name }" @click="selectedCategory = selectedCategory === name ? '' : name">
					{{ name }}
				</button>
			</div>
			<div v-if="selectedTag" class="cn-toolbar__group">
				<button class="cn-chip active" @click="selectedTag = ''">#{{ selectedTag }} <Close :size="14" /></button>
			</div>
		</div>

		<NcLoadingIcon v-if="loading" :size="44" class="cn-loading" />
		<NcEmptyContent v-else-if="recipes.length === 0" :name="tr('No recipes found')" :description="favoritesOnly ? tr('Mark recipes with the heart to find them here.') : tr('Try another search or create a new recipe.')">
			<template #icon><BookOpenPageVariant /></template>
		</NcEmptyContent>
		<div v-else class="cn-grid">
			<RecipeCard v-for="recipe in recipes" :key="recipe.id" :recipe="recipe" @favorite="v => onFavorite(recipe.id!, v)" />
		</div>
	</div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import BookOpenPageVariant from 'vue-material-design-icons/BookOpenPageVariant.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import RecipeCard from '../components/RecipeCard.vue'
import { api } from '../api'
import type { NamedEntity, Recipe } from '../types'
import { plural, tr } from '../utils/format'

const props = defineProps<{ favoritesOnly?: boolean }>()
const route = useRoute()

const recipes = ref<Recipe[]>([])
const categories = ref<string[]>([])
const loading = ref(true)
const search = ref(String(route.query.q ?? ''))
const selectedCategory = ref(String(route.query.category ?? ''))
const selectedTag = ref(String(route.query.tag ?? ''))
const maxTime = ref(0)

const timeOptions = [
	{ value: 15, label: tr('≤ 15 min') },
	{ value: 30, label: tr('≤ 30 min') },
	{ value: 60, label: tr('≤ 1 h') },
]
const sortOptions = [
	{ id: 'updated_at', label: tr('Recently updated'), direction: 'DESC' },
	{ id: 'created_at', label: tr('Newest'), direction: 'DESC' },
	{ id: 'title', label: tr('A – Z'), direction: 'ASC' },
	{ id: 'total_time', label: tr('Quickest'), direction: 'ASC' },
	{ id: 'cook_count', label: tr('Most cooked'), direction: 'DESC' },
]
const sort = ref(sortOptions[0])

let timer = 0
async function load() {
	loading.value = true
	try {
		recipes.value = await api.recipes({
			search: search.value,
			categories: selectedCategory.value || undefined,
			tags: selectedTag.value || undefined,
			maxTime: maxTime.value || undefined,
			favorite: props.favoritesOnly ? 'true' : undefined,
			sort: sort.value.id,
			direction: sort.value.direction,
			limit: 500,
		})
	} finally {
		loading.value = false
	}
}

function onFavorite(id: number, value: boolean) {
	if (props.favoritesOnly && !value) {
		recipes.value = recipes.value.filter(r => r.id !== id)
	}
}

watch(search, () => {
	window.clearTimeout(timer)
	timer = window.setTimeout(load, 300)
})
watch([selectedCategory, selectedTag, maxTime, sort], load)

onMounted(async () => {
	load()
	const taxonomy = await api.taxonomy().catch(() => null)
	const cats = (taxonomy?.categories ?? []) as Array<NamedEntity | string>
	categories.value = cats.map(c => typeof c === 'string' ? c : c.name).sort((a, b) => a.localeCompare(b))
})
</script>

<style scoped lang="scss">
.cn-toolbar {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px;
	margin-bottom: 24px;

	&__row {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 12px;
		flex-wrap: wrap;
	}

	&__group {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
	}

	&__sort {
		min-width: 220px;
	}
}

.cn-loading { margin: 48px auto; }
</style>
