<template>
	<NcDialog :name="title" size="normal" @closing="$emit('close')">
		<NcTextField v-model="query" :label="tr('Search recipes …')" trailing-button-icon="close" :show-trailing-button="query !== ''" @trailing-button-click="query = ''" />
		<ul class="cn-picker">
			<li v-for="recipe in filtered" :key="recipe.id">
				<button @click="$emit('pick', recipe)">
					<img v-if="mediaUrl(recipe.imagePath)" :src="mediaUrl(recipe.imagePath)!" alt="">
					<span v-else class="cn-placeholder-image">{{ recipe.title.charAt(0) }}</span>
					<span class="cn-picker__text">
						<strong>{{ recipe.title }}</strong>
						<small class="cn-muted">{{ formatMinutes(recipe.totalTime) }}</small>
					</span>
				</button>
			</li>
			<li v-if="!loading && filtered.length === 0" class="cn-muted cn-picker__empty">{{ tr('No recipes found') }}</li>
		</ul>
	</NcDialog>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { api, mediaUrl } from '../api'
import type { Recipe } from '../types'
import { formatMinutes, tr } from '../utils/format'

defineProps<{ title: string }>()
defineEmits<{ pick: [recipe: Recipe], close: [] }>()

const recipes = ref<Recipe[]>([])
const loading = ref(true)
const query = ref('')
const filtered = computed(() => {
	const q = query.value.trim().toLowerCase()
	return q ? recipes.value.filter(r => r.title.toLowerCase().includes(q)) : recipes.value
})

onMounted(async () => {
	try {
		recipes.value = await api.recipes({ sort: 'title', direction: 'ASC', limit: 500 })
	} finally {
		loading.value = false
	}
})
</script>

<style scoped lang="scss">
.cn-picker {
	margin: 12px 0;
	max-height: 55vh;
	overflow: auto;

	button {
		display: flex;
		align-items: center;
		gap: 12px;
		width: 100%;
		margin: 0;
		padding: 8px;
		border: none;
		background: none;
		border-radius: var(--cn-radius-sm);
		text-align: start;
		cursor: pointer;

		&:hover, &:focus-visible {
			background: var(--color-background-hover);
		}
	}

	img, .cn-placeholder-image {
		width: 48px;
		height: 48px;
		border-radius: 10px;
		object-fit: cover;
		flex: none;
	}

	&__text {
		display: flex;
		flex-direction: column;
	}

	&__empty {
		padding: 16px;
		text-align: center;
	}
}
</style>
