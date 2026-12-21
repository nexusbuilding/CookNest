<template>
	<RouterLink class="cn-recipe-card" :to="{ name: 'recipe', params: { id: recipe.id } }">
		<div class="cn-recipe-card__media">
			<img v-if="image" :src="image" :alt="recipe.title" loading="lazy">
			<div v-else class="cn-placeholder-image cn-recipe-card__placeholder">
				{{ initial }}
			</div>
			<span v-if="(recipe.totalTime ?? 0) > 0" class="cn-recipe-card__time">
				<ClockOutline :size="14" /> {{ formatMinutes(recipe.totalTime) }}
			</span>
			<button class="cn-recipe-card__fav"
				:class="{ active: favorite }"
				:aria-label="favorite ? tr('Remove from favorites') : tr('Add to favorites')"
				@click.prevent.stop="toggleFavorite">
				<Heart v-if="favorite" :size="18" />
				<HeartOutline v-else :size="18" />
			</button>
		</div>
		<div class="cn-recipe-card__body">
			<span v-if="label" class="cn-eyebrow">{{ label }}</span>
			<h3>{{ recipe.title }}</h3>
			<p v-if="recipe.description" class="cn-recipe-card__desc">{{ recipe.description }}</p>
		</div>
	</RouterLink>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Heart from 'vue-material-design-icons/Heart.vue'
import HeartOutline from 'vue-material-design-icons/HeartOutline.vue'
import { api, mediaUrl } from '../api'
import type { Recipe } from '../types'
import { formatMinutes, tr } from '../utils/format'

const props = defineProps<{ recipe: Recipe }>()
const emit = defineEmits<{ favorite: [value: boolean] }>()

const favorite = ref(!!props.recipe.favorite)
const image = computed(() => mediaUrl(props.recipe.imagePath))
const initial = computed(() => props.recipe.title.trim().charAt(0).toUpperCase() || '?')
const label = computed(() => props.recipe.categories?.[0]?.name ?? props.recipe.cuisine ?? props.recipe.course ?? '')

async function toggleFavorite() {
	favorite.value = !favorite.value
	try {
		await api.setFavorite(props.recipe.id!, favorite.value)
		emit('favorite', favorite.value)
	} catch {
		favorite.value = !favorite.value
	}
}
</script>

<style scoped lang="scss">
.cn-recipe-card {
	display: flex;
	flex-direction: column;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--cn-radius);
	overflow: hidden;
	box-shadow: var(--cn-shadow);
	color: inherit;
	transition: transform .18s ease, box-shadow .18s ease;

	&:hover, &:focus-visible {
		transform: translateY(-3px);
		box-shadow: var(--cn-shadow-hover);
	}

	&__media {
		position: relative;
		aspect-ratio: 4 / 3;
		overflow: hidden;

		img {
			width: 100%;
			height: 100%;
			object-fit: cover;
			transition: transform .4s ease;
		}
	}

	&:hover &__media img {
		transform: scale(1.04);
	}

	&__placeholder {
		width: 100%;
		height: 100%;
		font-size: 56px;
	}

	&__time {
		position: absolute;
		left: 12px;
		bottom: 12px;
		display: inline-flex;
		align-items: center;
		gap: 4px;
		padding: 3px 10px;
		border-radius: 999px;
		background: rgba(20, 16, 12, .72);
		color: #fff;
		font-size: 12px;
		font-weight: 600;
		backdrop-filter: blur(4px);
	}

	&__fav {
		position: absolute;
		top: 10px;
		right: 10px;
		width: 36px;
		height: 36px;
		min-height: 0;
		padding: 0;
		margin: 0;
		display: grid;
		place-items: center;
		border-radius: 50%;
		border: none;
		background: rgba(255, 255, 255, .88);
		color: #6b6460;
		cursor: pointer;

		&.active {
			color: #e0435b;
		}
	}

	&__body {
		padding: 14px 16px 18px;

		h3 {
			margin: 4px 0 0;
			font-size: 17px;
			font-weight: 700;
			line-height: 1.3;
		}
	}

	&__desc {
		margin: 6px 0 0;
		color: var(--color-text-maxcontrast);
		font-size: 14px;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
	}
}
</style>
