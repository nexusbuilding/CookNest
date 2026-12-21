<template>
	<div class="cn-page cn-detail">
		<NcLoadingIcon v-if="!recipe" :size="44" class="cn-loading" />
		<template v-else>
			<header class="cn-detail__hero">
				<div class="cn-detail__image">
					<img v-if="image" :src="image" :alt="recipe.title">
					<div v-else class="cn-placeholder-image">{{ recipe.title.charAt(0).toUpperCase() }}</div>
				</div>
				<div class="cn-detail__intro">
					<div class="cn-detail__chips">
						<span v-for="c in recipe.categories" :key="c.name" class="cn-chip cn-chip--accent">{{ c.name }}</span>
						<span v-if="recipe.cuisine" class="cn-chip">{{ recipe.cuisine }}</span>
						<span v-if="recipe.difficulty" class="cn-chip">{{ difficultyLabel(recipe.difficulty) }}</span>
					</div>
					<h1>{{ recipe.title }}</h1>
					<p v-if="recipe.subtitle" class="cn-detail__subtitle">{{ recipe.subtitle }}</p>
					<p v-if="recipe.description" class="cn-detail__desc">{{ recipe.description }}</p>
					<div class="cn-detail__facts">
						<div v-if="recipe.prepTime" class="cn-fact"><span class="cn-fact__label">{{ tr('Prep') }}</span><span class="cn-fact__value">{{ formatMinutes(recipe.prepTime) }}</span></div>
						<div v-if="recipe.cookTime" class="cn-fact"><span class="cn-fact__label">{{ tr('Cook') }}</span><span class="cn-fact__value">{{ formatMinutes(recipe.cookTime) }}</span></div>
						<div v-if="recipe.restTime" class="cn-fact"><span class="cn-fact__label">{{ tr('Rest') }}</span><span class="cn-fact__value">{{ formatMinutes(recipe.restTime) }}</span></div>
						<div class="cn-fact"><span class="cn-fact__label">{{ tr('Total') }}</span><span class="cn-fact__value">{{ formatMinutes(recipe.totalTime) }}</span></div>
						<div v-if="recipe.calories" class="cn-fact"><span class="cn-fact__label">{{ tr('Calories') }}</span><span class="cn-fact__value">{{ recipe.calories }} kcal</span></div>
						<div v-if="recipe.cookCount" class="cn-fact"><span class="cn-fact__label">{{ tr('Cooked') }}</span><span class="cn-fact__value">{{ recipe.cookCount }}×</span></div>
					</div>
					<div class="cn-detail__actions cn-no-print">
						<NcButton variant="primary" :to="{ name: 'cook', params: { id } }">
							<template #icon><ChefHat :size="20" /></template>
							{{ tr('Start cooking') }}
						</NcButton>
						<NcButton variant="secondary" :aria-label="recipe.favorite ? tr('Remove from favorites') : tr('Add to favorites')" @click="toggleFavorite">
							<template #icon><Heart v-if="recipe.favorite" :size="20" class="cn-heart" /><HeartOutline v-else :size="20" /></template>
						</NcButton>
						<NcButton variant="secondary" @click="showList = true">
							<template #icon><CartPlus :size="20" /></template>
							{{ tr('Shopping list') }}
						</NcButton>
						<NcButton variant="secondary" @click="showPlan = true">
							<template #icon><CalendarPlus :size="20" /></template>
							{{ tr('Plan') }}
						</NcButton>
						<NcButton variant="secondary" @click="showAssistant = true">
							<template #icon><CreationOutline :size="20" /></template>
							{{ tr('Ask') }}
						</NcButton>
						<NcActions :aria-label="tr('More actions')">
							<NcActionRouter :to="{ name: 'recipe-edit', params: { id } }">
								<template #icon><Pencil :size="20" /></template>
								{{ tr('Edit') }}
							</NcActionRouter>
							<NcActionButton @click="cooked">
								<template #icon><Check :size="20" /></template>
								{{ tr('Mark as cooked') }}
							</NcActionButton>
							<NcActionButton @click="print">
								<template #icon><Printer :size="20" /></template>
								{{ tr('Print') }}
							</NcActionButton>
							<NcActionLink :href="exportUrl(id, 'markdown')">
								<template #icon><DownloadOutline :size="20" /></template>
								{{ tr('Export as Markdown') }}
							</NcActionLink>
							<NcActionLink :href="exportUrl(id, 'json')">
								<template #icon><DownloadOutline :size="20" /></template>
								{{ tr('Export as JSON-LD') }}
							</NcActionLink>
							<NcActionButton @click="remove">
								<template #icon><TrashCanOutline :size="20" /></template>
								{{ tr('Delete') }}
							</NcActionButton>
						</NcActions>
					</div>
				</div>
			</header>

			<div class="cn-detail__body">
				<aside class="cn-ingredients cn-card">
					<div class="cn-ingredients__head">
						<h2>{{ tr('Ingredients') }}</h2>
						<div class="cn-stepper" role="group" :aria-label="tr('Servings')">
							<button :aria-label="tr('Fewer servings')" :disabled="servings <= 1" @click="servings--"><Minus :size="16" /></button>
							<span>{{ plural(servings, '%n serving', '%n servings') }}</span>
							<button :aria-label="tr('More servings')" @click="servings++"><Plus :size="16" /></button>
						</div>
					</div>
					<template v-for="(group, gi) in ingredientGroups" :key="gi">
						<h3 v-if="group.name" class="cn-ingredients__group">{{ group.name }}</h3>
						<ul>
							<li v-for="(ing, i) in group.items" :key="i" :class="{ done: checked.has(ing) }" @click="toggle(ing)">
								<span class="cn-check" aria-hidden="true"><Check v-if="checked.has(ing)" :size="14" /></span>
								<span class="cn-ingredients__qty">{{ scaledQuantity(ing, factor) }} {{ unitLabel(ing.unit) }}</span>
								<span class="cn-ingredients__name">
									{{ ing.name }}<span v-if="ing.optional" class="cn-muted"> ({{ tr('optional') }})</span>
									<small v-if="ing.notes" class="cn-muted">{{ ing.notes }}</small>
									<small v-for="(alt, ai) in ing.alternatives ?? []" :key="ai" class="cn-alt">{{ tr('or') }} {{ [alt.quantity, unitLabel(alt.unit), alt.name].filter(Boolean).join(' ') }}</small>
								</span>
							</li>
						</ul>
					</template>
					<div v-if="recipe.tools.length" class="cn-tools">
						<h3>{{ tr('Equipment') }}</h3>
						<div class="cn-detail__chips"><span v-for="tool in recipe.tools" :key="tool.name" class="cn-chip">{{ tool.name }}</span></div>
					</div>
				</aside>

				<section class="cn-steps">
					<h2>{{ tr('Preparation') }}</h2>
					<ol>
						<li v-for="(step, i) in recipe.steps" :key="i">
							<span class="cn-steps__num">{{ i + 1 }}</span>
							<div>
								<p>{{ step.text }}</p>
								<div class="cn-detail__chips">
									<span v-if="step.timerSeconds" class="cn-chip cn-chip--herb"><TimerOutline :size="14" /> {{ formatMinutes(step.timerSeconds / 60) }}</span>
									<span v-if="step.temperature" class="cn-chip cn-chip--accent"><Fire :size="14" /> {{ step.temperature }} {{ step.temperatureUnit ?? '°C' }}</span>
								</div>
								<p v-if="step.notes" class="cn-muted">{{ step.notes }}</p>
							</div>
						</li>
					</ol>
					<div v-if="recipe.notes" class="cn-notes cn-card">
						<h3>{{ tr('Notes') }}</h3>
						<p>{{ recipe.notes }}</p>
					</div>
					<div class="cn-meta">
						<div v-if="recipe.tags.length" class="cn-detail__chips">
							<RouterLink v-for="tag in recipe.tags" :key="tag.name" class="cn-chip" :to="{ name: 'recipes', query: { tag: tag.name } }">#{{ tag.name }}</RouterLink>
						</div>
						<p v-if="safeSource" class="cn-muted">
							{{ tr('Source') }}: <a :href="safeSource" target="_blank" rel="noopener noreferrer">{{ recipe.sourceName || hostname }}</a>
						</p>
					</div>
				</section>
			</div>
		</template>

		<AddToListDialog v-if="showList && recipe" :recipe-ids="[id]" :servings="servings" @close="showList = false" @added="showList = false" />
		<NcDialog v-if="showAssistant && recipe" :name="tr('Kitchen assistant')" size="normal" @closing="showAssistant = false">
			<div class="cn-detail__assistant">
				<AssistantChat :recipe-id="id" :recipe-title="recipe.title" compact />
			</div>
		</NcDialog>
		<PlanDialog v-if="showPlan && recipe" :recipe-id="id" :servings="servings" @close="showPlan = false" @added="showPlan = false" />
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActionRouter from '@nextcloud/vue/components/NcActionRouter'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import CalendarPlus from 'vue-material-design-icons/CalendarPlus.vue'
import CartPlus from 'vue-material-design-icons/CartPlus.vue'
import Check from 'vue-material-design-icons/Check.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import ChefHat from 'vue-material-design-icons/ChefHat.vue'
import DownloadOutline from 'vue-material-design-icons/DownloadOutline.vue'
import Fire from 'vue-material-design-icons/Fire.vue'
import Heart from 'vue-material-design-icons/Heart.vue'
import HeartOutline from 'vue-material-design-icons/HeartOutline.vue'
import Minus from 'vue-material-design-icons/Minus.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Printer from 'vue-material-design-icons/Printer.vue'
import TimerOutline from 'vue-material-design-icons/TimerOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import AddToListDialog from '../components/AddToListDialog.vue'
import AssistantChat from '../components/AssistantChat.vue'
import PlanDialog from '../components/PlanDialog.vue'
import { api, exportUrl, mediaUrl } from '../api'
import type { Ingredient, Recipe } from '../types'
import { formatMinutes, plural, scaledQuantity, tr, unitLabel } from '../utils/format'

const props = defineProps<{ id: number }>()
const router = useRouter()

const recipe = ref<Recipe | null>(null)
const servings = ref(1)
const checked = reactive(new Set<Ingredient>())
const showList = ref(false)
const showPlan = ref(false)
const showAssistant = ref(false)

const image = computed(() => mediaUrl(recipe.value?.imagePath))
const factor = computed(() => servings.value / Math.max(1, recipe.value?.servings ?? 1))
const safeSource = computed(() => /^https?:\/\//i.test(recipe.value?.sourceUrl ?? '') ? recipe.value!.sourceUrl! : '')
const hostname = computed(() => { try { return new URL(safeSource.value).hostname } catch { return '' } })
const ingredientGroups = computed(() => {
	const groups: Array<{ name: string, items: Ingredient[] }> = []
	for (const ing of recipe.value?.ingredients ?? []) {
		const name = ing.group ?? ''
		let group = groups.find(g => g.name === name)
		if (!group) groups.push(group = { name, items: [] })
		group.items.push(ing)
	}
	return groups
})

onMounted(async () => {
	try {
		recipe.value = await api.recipe(props.id)
		servings.value = recipe.value.servings || 1
		document.title = `${recipe.value.title} – CookNest`
	} catch (e) {
		showError((e as Error).message)
		router.replace({ name: 'recipes' })
	}
})

const difficultyLabel = (d: string) => ({ 1: tr('Very easy'), 2: tr('Easy'), 3: tr('Medium'), 4: tr('Hard'), 5: tr('Expert') } as Record<string, string>)[d] ?? d
const toggle = (ing: Ingredient) => checked.has(ing) ? checked.delete(ing) : checked.add(ing)

async function toggleFavorite() {
	if (!recipe.value) return
	recipe.value.favorite = !recipe.value.favorite
	await api.setFavorite(props.id, recipe.value.favorite)
}

async function cooked() {
	await api.markCooked(props.id)
	if (recipe.value) recipe.value.cookCount = (recipe.value.cookCount ?? 0) + 1
	showSuccess(tr('Enjoy your meal!'))
}

const print = () => window.print()

async function remove() {
	if (!window.confirm(tr('Delete “{title}” permanently?', { title: recipe.value?.title ?? '' }))) return
	await api.deleteRecipe(props.id)
	showSuccess(tr('Recipe deleted'))
	router.push({ name: 'recipes' })
}
</script>

<style scoped lang="scss">
.cn-loading { margin: 64px auto; }

.cn-detail__hero {
	display: grid;
	grid-template-columns: minmax(280px, 1fr) 1.15fr;
	gap: clamp(20px, 3vw, 40px);
	align-items: center;
	margin-left: 44px;

	@media (min-width: 1024px) { margin-left: 0; }
	@media (max-width: 860px) { grid-template-columns: 1fr; margin-left: 0; }
}

.cn-detail__image {
	aspect-ratio: 4 / 3;
	border-radius: calc(var(--cn-radius) + 6px);
	overflow: hidden;
	box-shadow: var(--cn-shadow-hover);

	img, .cn-placeholder-image { width: 100%; height: 100%; object-fit: cover; font-size: 96px; }
}

.cn-detail__intro h1 {
	font-size: clamp(30px, 4vw, 46px);
	font-weight: 800;
	line-height: 1.08;
	margin: 12px 0 8px;
}

.cn-detail__subtitle { font-size: 18px; color: var(--color-text-maxcontrast); margin: 0 0 8px; }
.cn-detail__desc { font-size: 16px; line-height: 1.6; margin: 0; }

.cn-detail__chips { display: flex; flex-wrap: wrap; gap: 6px; }

.cn-detail__facts {
	display: flex;
	flex-wrap: wrap;
	gap: 10px 28px;
	margin: 22px 0;
	padding: 14px 0;
	border-top: 1px solid var(--color-border);
	border-bottom: 1px solid var(--color-border);

	.cn-fact { display: flex; flex-direction: column; }
	.cn-fact__label { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--color-text-maxcontrast); }
	.cn-fact__value { font-size: 18px; font-weight: 700; margin-top: 2px; }
}

.cn-detail__assistant { height: min(70vh, 640px); display: flex; flex-direction: column; padding-bottom: 12px; }

.cn-detail__actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.cn-heart { color: #e0435b; }

.cn-detail__body {
	display: grid;
	grid-template-columns: minmax(280px, 380px) 1fr;
	gap: clamp(20px, 3vw, 40px);
	margin-top: 40px;
	align-items: start;

	@media (max-width: 860px) { grid-template-columns: 1fr; }

	h2 { font-size: 22px; font-weight: 800; margin: 0; }
}

.cn-ingredients {
	padding: 20px;
	position: sticky;
	top: 12px;

	@media (max-width: 860px) { position: static; }

	&__head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
	&__group { font-size: 14px; font-weight: 700; margin: 14px 0 4px; color: var(--cn-accent); }

	li {
		display: grid;
		grid-template-columns: 22px minmax(64px, auto) 1fr;
		gap: 10px;
		align-items: start;
		padding: 9px 4px;
		border-bottom: 1px dashed var(--color-border);
		cursor: pointer;
		border-radius: 8px;

		&:hover { background: var(--color-background-hover); }
		&.done .cn-ingredients__name, &.done .cn-ingredients__qty { text-decoration: line-through; opacity: .5; }
	}

	&__qty { font-weight: 700; white-space: nowrap; }
	&__name { display: flex; flex-direction: column; }
}

.cn-check {
	width: 20px;
	height: 20px;
	border-radius: 6px;
	border: 2px solid var(--color-border-dark);
	display: grid;
	place-items: center;
	margin-top: 1px;

	.done & { background: var(--cn-herb); border-color: var(--cn-herb); color: #fff; }
}

.cn-alt { color: var(--cn-herb); }

.cn-stepper {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	background: var(--color-background-dark);
	border-radius: 999px;
	padding: 3px;

	button {
		width: 30px; height: 30px; min-height: 0; margin: 0; padding: 0;
		border-radius: 50%; border: none;
		background: var(--color-main-background);
		display: grid; place-items: center; cursor: pointer;
	}

	span { padding: 0 8px; font-weight: 600; font-size: 14px; }
}

.cn-tools { margin-top: 18px; h3 { font-size: 15px; font-weight: 700; margin: 0 0 8px; } }

.cn-steps {
	ol { margin-top: 12px; }

	li {
		display: grid;
		grid-template-columns: 40px 1fr;
		gap: 14px;
		padding: 16px 0;
		border-bottom: 1px solid var(--color-border);

		p { font-size: 16px; line-height: 1.65; margin: 0 0 8px; }
	}

	&__num {
		width: 36px; height: 36px; border-radius: 50%;
		display: grid; place-items: center;
		background: var(--cn-accent-soft); color: var(--cn-accent);
		font-weight: 800;
	}
}

.cn-notes { padding: 16px 20px; margin-top: 24px; h3 { margin: 0 0 6px; font-weight: 700; } p { white-space: pre-line; margin: 0; } }
.cn-meta { margin-top: 20px; display: flex; flex-direction: column; gap: 10px; a { color: var(--cn-accent); } }
</style>
