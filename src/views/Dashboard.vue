<template>
	<div class="cn-page">
		<header class="cn-hero cn-card">
			<div class="cn-hero__text">
				<span class="cn-eyebrow">{{ todayLabel }}</span>
				<h1>{{ greeting() }}{{ userName ? `, ${userName}` : '' }}</h1>
				<p class="cn-muted">{{ tr('What would you like to cook today?') }}</p>
				<form class="cn-hero__ask" @submit.prevent="ask">
					<CreationOutline :size="20" />
					<input v-model="question" type="text" :placeholder="tr('Ask the kitchen assistant, e.g. “What can I make with leftover rice?”')" :aria-label="tr('Ask the kitchen assistant')">
					<NcButton type="submit" variant="primary" :disabled="!question.trim()" :aria-label="tr('Send')"><template #icon><Send :size="18" /></template></NcButton>
				</form>
				<div class="cn-hero__actions">
					<NcButton variant="primary" :disabled="!stats?.recipeCount" @click="surprise">
						<template #icon><Dice5 :size="20" /></template>
						{{ tr('Surprise me') }}
					</NcButton>
					<NcButton variant="secondary" :to="{ name: 'import' }">
						<template #icon><DownloadOutline :size="20" /></template>
						{{ tr('Import recipe') }}
					</NcButton>
				</div>
			</div>
			<div class="cn-hero__today">
				<h2>{{ tr('Planned for today') }}</h2>
				<ul v-if="todayMeals.length">
					<li v-for="meal in todayMeals" :key="meal.id">
						<RouterLink :to="{ name: 'recipe', params: { id: meal.recipeId } }">
							<span class="cn-chip cn-chip--herb">{{ slotLabel(meal.slot) }}</span>
							<span>{{ meal.recipeTitle }}</span>
						</RouterLink>
					</li>
				</ul>
				<p v-else class="cn-muted">
					{{ tr('Nothing planned yet.') }}
					<RouterLink :to="{ name: 'planner' }" class="cn-link">{{ tr('Open meal planner') }}</RouterLink>
				</p>
			</div>
		</header>

		<NcLoadingIcon v-if="loading" :size="44" class="cn-loading" />
		<template v-else-if="stats">
			<div class="cn-stats">
				<div class="cn-stat cn-card">
					<BookOpenPageVariant :size="22" />
					<strong>{{ stats.recipeCount }}</strong><span>{{ tr('Recipes') }}</span>
				</div>
				<div class="cn-stat cn-card">
					<Heart :size="22" />
					<strong>{{ stats.favoriteCount }}</strong><span>{{ tr('Favorites') }}</span>
				</div>
				<div class="cn-stat cn-card">
					<ChefHat :size="22" />
					<strong>{{ stats.cookCount }}</strong><span>{{ tr('Times cooked') }}</span>
				</div>
				<div class="cn-stat cn-card">
					<ClockOutline :size="22" />
					<strong>{{ formatMinutes(stats.averageTotalTime) }}</strong><span>{{ tr('Average time') }}</span>
				</div>
			</div>

			<NcEmptyContent v-if="stats.recipeCount === 0" :name="tr('Your cookbook is still empty')" :description="tr('Create your first recipe or import one from a website.')">
				<template #icon><ChefHat /></template>
				<template #action>
					<NcButton variant="primary" :to="{ name: 'recipe-new' }">{{ tr('New recipe') }}</NcButton>
				</template>
			</NcEmptyContent>

			<section v-if="stats.recentRecipes.length" class="cn-section">
				<h2>
					{{ tr('Recently updated') }}
					<NcButton variant="tertiary" :to="{ name: 'recipes' }">{{ tr('Show all') }}</NcButton>
				</h2>
				<div class="cn-grid">
					<RecipeCard v-for="recipe in stats.recentRecipes" :key="recipe.id" :recipe="recipe" />
				</div>
			</section>

			<div class="cn-columns">
				<section v-if="stats.topCategories.length" class="cn-section">
					<h2>{{ tr('Categories') }}</h2>
					<div class="cn-chips">
						<RouterLink v-for="c in stats.topCategories" :key="c.name" class="cn-chip" :to="{ name: 'recipes', query: { category: c.name } }">
							{{ c.name }} <b>{{ c.count }}</b>
						</RouterLink>
					</div>
				</section>
				<section v-if="stats.topTags.length" class="cn-section">
					<h2>{{ tr('Tags') }}</h2>
					<div class="cn-chips">
						<RouterLink v-for="tag in stats.topTags" :key="tag.name" class="cn-chip" :to="{ name: 'recipes', query: { tag: tag.name } }">
							#{{ tag.name }} <b>{{ tag.count }}</b>
						</RouterLink>
					</div>
				</section>
			</div>
		</template>
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { getCurrentUser } from '@nextcloud/auth'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import BookOpenPageVariant from 'vue-material-design-icons/BookOpenPageVariant.vue'
import ChefHat from 'vue-material-design-icons/ChefHat.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import Send from 'vue-material-design-icons/Send.vue'
import Dice5 from 'vue-material-design-icons/Dice5.vue'
import DownloadOutline from 'vue-material-design-icons/DownloadOutline.vue'
import Heart from 'vue-material-design-icons/Heart.vue'
import RecipeCard from '../components/RecipeCard.vue'
import { api } from '../api'
import type { DashboardStats, Meal } from '../types'
import { formatMinutes, greeting, isoDate, slotLabel, locale, tr } from '../utils/format'

const router = useRouter()
const stats = ref<DashboardStats | null>(null)
const todayMeals = ref<Meal[]>([])
const loading = ref(true)
const question = ref('')
const ask = () => router.push({ name: 'assistant', query: { q: question.value.trim() } })
const userName = getCurrentUser()?.displayName?.split(' ')[0] ?? ''
const todayLabel = computed(() => new Date().toLocaleDateString(locale, { weekday: 'long', day: 'numeric', month: 'long' }))

onMounted(async () => {
	const today = isoDate(new Date())
	try {
		const [s, meals] = await Promise.all([api.stats(), api.meals(today, today).catch(() => [])])
		stats.value = s
		todayMeals.value = meals
	} finally {
		loading.value = false
	}
})

async function surprise() {
	const recipes = await api.recipes({ limit: 500 })
	if (recipes.length === 0) return
	const pick = recipes[Math.floor(Math.random() * recipes.length)]
	router.push({ name: 'recipe', params: { id: pick.id } })
}
</script>

<style scoped lang="scss">
.cn-hero {
	display: grid;
	grid-template-columns: 1.4fr 1fr;
	gap: 24px;
	padding: clamp(20px, 3vw, 36px);
	margin-left: 44px;
	background:
		radial-gradient(ellipse at 0% 0%, var(--cn-accent-soft), transparent 55%),
		radial-gradient(ellipse at 100% 100%, var(--cn-herb-soft), transparent 55%),
		var(--color-main-background);

	@media (min-width: 1024px) { margin-left: 0; }
	@media (max-width: 800px) { grid-template-columns: 1fr; }

	h1 {
		font-size: clamp(28px, 3.4vw, 40px);
		font-weight: 800;
		margin: 6px 0 4px;
		line-height: 1.1;
	}

	&__ask {
		display: flex;
		align-items: center;
		gap: 8px;
		margin-top: 18px;
		padding: 4px 4px 4px 14px;
		border-radius: 999px;
		background: var(--color-main-background);
		border: 2px solid var(--color-border-dark);
		color: var(--cn-accent);
		max-width: 560px;

		&:focus-within { border-color: var(--cn-accent); }

		input {
			flex: 1;
			border: none !important;
			box-shadow: none !important;
			outline: none !important;
			background: transparent;
			margin: 0;
			font-size: 15px;
			min-width: 0;
		}
	}

	&__actions {
		display: flex;
		gap: 10px;
		flex-wrap: wrap;
		margin-top: 18px;
	}

	&__today {
		background: color-mix(in srgb, var(--color-main-background) 75%, transparent);
		border-radius: var(--cn-radius-sm);
		padding: 16px 18px;

		h2 { font-size: 15px; font-weight: 700; margin: 0 0 10px; }
		ul { display: flex; flex-direction: column; gap: 8px; }
		a { display: flex; align-items: center; gap: 10px; }
	}
}

.cn-link { color: var(--cn-accent); font-weight: 600; }

.cn-stats {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
	gap: 16px;
	margin-top: 24px;
}

.cn-stat {
	display: grid;
	grid-template-columns: auto 1fr;
	grid-template-rows: auto auto;
	column-gap: 12px;
	align-items: center;
	padding: 16px 18px;

	:deep(.material-design-icon) {
		grid-row: span 2;
		color: var(--cn-accent);
		background: var(--cn-accent-soft);
		border-radius: 12px;
		width: 44px;
		height: 44px;
	}

	strong { font-size: 24px; font-weight: 800; line-height: 1.1; }
	span { color: var(--color-text-maxcontrast); font-size: 13px; }
}

.cn-columns {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
	gap: 0 32px;
}

.cn-chips {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;

	b { color: var(--cn-accent); }
}

.cn-loading { margin: 48px auto; }
</style>
