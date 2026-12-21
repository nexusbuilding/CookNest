<template>
	<div class="cn-page cn-planner">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Meal planner') }}</span>
				<h1>{{ weekTitle }}</h1>
				<p>{{ tr('Drag meals to move them between days.') }}</p>
			</div>
			<div class="cn-planner__nav">
				<NcButton variant="secondary" :aria-label="tr('Previous week')" @click="shift(-7)"><template #icon><ChevronLeft :size="20" /></template></NcButton>
				<NcButton variant="secondary" @click="goToday">{{ tr('This week') }}</NcButton>
				<NcButton variant="secondary" :aria-label="tr('Next week')" @click="shift(7)"><template #icon><ChevronRight :size="20" /></template></NcButton>
				<NcButton variant="primary" :disabled="meals.length === 0 || busy" @click="weekShopping">
					<template #icon><CartPlus :size="20" /></template>
					{{ tr('Shopping list for this week') }}
				</NcButton>
			</div>
		</header>

		<div class="cn-week cn-card">
			<div class="cn-week__head" aria-hidden="true">
				<span />
				<span v-for="slot in mealSlots" :key="slot">{{ slotLabel(slot) }}</span>
			</div>
			<section v-for="day in days" :key="day.iso" class="cn-day" :class="{ today: day.iso === todayIso }">
				<header class="cn-day__head">
					<span class="cn-day__weekday">{{ day.weekday }}</span>
					<span class="cn-day__date">{{ day.label }}</span>
				</header>
				<div v-for="slot in mealSlots" :key="slot"
					class="cn-slot"
					:class="{ over: dropTarget === `${day.iso}|${slot}` }"
					@dragover.prevent="dropTarget = `${day.iso}|${slot}`"
					@dragleave="dropTarget = ''"
					@drop.prevent="drop(day.iso, slot)">
					<span class="cn-slot__label">{{ slotLabel(slot) }}</span>
					<article v-for="meal in mealsFor(day.iso, slot)" :key="meal.id"
						class="cn-meal"
						draggable="true"
						@dragstart="dragged = meal">
						<img v-if="mediaUrl(meal.imagePath)" :src="mediaUrl(meal.imagePath)!" alt="">
						<RouterLink :to="{ name: 'recipe', params: { id: meal.recipeId } }" class="cn-meal__title">{{ meal.recipeTitle }}</RouterLink>
						<button class="cn-meal__remove" :aria-label="tr('Remove')" @click="remove(meal)"><Close :size="14" /></button>
					</article>
					<button class="cn-slot__add" :aria-label="tr('Add meal')" @click="pickFor = { date: day.iso, slot }"><Plus :size="16" /></button>
				</div>
			</section>
		</div>

		<RecipePicker v-if="pickFor" :title="tr('Choose a recipe')" @close="pickFor = null" @pick="add" />
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import CartPlus from 'vue-material-design-icons/CartPlus.vue'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import Close from 'vue-material-design-icons/Close.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import RecipePicker from '../components/RecipePicker.vue'
import { api, mediaUrl } from '../api'
import type { Meal, Recipe } from '../types'
import { addDays, isoDate, mealSlots, slotLabel, startOfWeek, locale, tr } from '../utils/format'

const router = useRouter()
const weekStart = ref(startOfWeek(new Date()))
const meals = ref<Meal[]>([])
const dragged = ref<Meal | null>(null)
const dropTarget = ref('')
const pickFor = ref<{ date: string, slot: string } | null>(null)
const busy = ref(false)
const todayIso = isoDate(new Date())

const days = computed(() => Array.from({ length: 7 }, (_, i) => {
	const d = addDays(weekStart.value, i)
	return { iso: isoDate(d), weekday: d.toLocaleDateString(locale, { weekday: 'long' }), label: d.toLocaleDateString(locale, { day: 'numeric', month: 'short' }) }
}))
const weekTitle = computed(() => {
	const end = addDays(weekStart.value, 6)
	const fmt = (d: Date) => d.toLocaleDateString(locale, { day: 'numeric', month: 'long' })
	return `${fmt(weekStart.value)} – ${fmt(end)}`
})

const mealsFor = (date: string, slot: string) => meals.value.filter(m => m.date === date && m.slot === slot)

async function load() {
	meals.value = await api.meals(days.value[0].iso, days.value[6].iso)
}
function shift(n: number) { weekStart.value = addDays(weekStart.value, n); load() }
function goToday() { weekStart.value = startOfWeek(new Date()); load() }

async function drop(date: string, slot: string) {
	dropTarget.value = ''
	const meal = dragged.value
	dragged.value = null
	if (!meal || (meal.date === date && meal.slot === slot)) return
	const before = { date: meal.date, slot: meal.slot }
	Object.assign(meal, { date, slot })
	try {
		await api.updateMeal(meal.id, { recipeId: meal.recipeId, date, slot, servings: meal.servings })
	} catch (e) {
		Object.assign(meal, before)
		showError((e as Error).message)
	}
}

async function add(recipe: Recipe) {
	const target = pickFor.value!
	pickFor.value = null
	try {
		await api.createMeal({ recipeId: recipe.id!, date: target.date, slot: target.slot, servings: recipe.servings || 2 })
		await load()
	} catch (e) {
		showError((e as Error).message)
	}
}

async function remove(meal: Meal) {
	meals.value = meals.value.filter(m => m.id !== meal.id)
	await api.deleteMeal(meal.id).catch(() => load())
}

async function weekShopping() {
	busy.value = true
	try {
		const list = await api.createShoppingList(tr('Week of {date}', { date: days.value[0].label }), meals.value.map(m => ({ recipeId: m.recipeId, servings: m.servings })))
		showSuccess(tr('Shopping list created'))
		router.push({ name: 'shopping-list', params: { id: list.id } })
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}

onMounted(load)
</script>

<style scoped lang="scss">
.cn-planner__nav { display: flex; gap: 8px; flex-wrap: wrap; }

.cn-week {
	padding: 8px;

	&__head, .cn-day {
		display: grid;
		grid-template-columns: 130px repeat(4, minmax(0, 1fr));
		gap: 8px;
	}

	&__head {
		padding: 6px 0 2px;

		span { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; font-weight: 700; color: var(--color-text-maxcontrast); padding-left: 8px; }
	}

	@media (max-width: 900px) {
		&__head { display: none; }
		.cn-day { grid-template-columns: 1fr 1fr; }
		.cn-day__head { grid-column: 1 / -1; flex-direction: row; gap: 8px; align-items: baseline; }
	}
}

.cn-day {
	padding: 6px 0;
	border-top: 1px solid var(--color-border);

	&.today .cn-day__head { background: var(--cn-accent-soft); }

	&__head { display: flex; flex-direction: column; justify-content: center; padding: 6px 10px; border-radius: var(--cn-radius-sm); }
	&__weekday { font-weight: 800; text-transform: capitalize; }
	&__date { font-size: 13px; color: var(--color-text-maxcontrast); }
	&.today &__weekday { color: var(--cn-accent); }
}

.cn-slot {
	position: relative;
	min-height: 52px;
	padding-right: 30px;
	padding: 6px;
	border-radius: var(--cn-radius-sm);
	background: var(--color-background-hover);
	display: flex;
	flex-direction: column;
	gap: 6px;
	transition: background .15s;

	&.over { background: var(--cn-accent-soft); outline: 2px dashed var(--cn-accent); }

	&__label { display: none; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--color-text-maxcontrast); font-weight: 700; @media (max-width: 900px) { display: block; } }

	&__add {
		position: absolute;
		bottom: 4px;
		right: 4px;
		width: 24px; height: 24px; min-height: 0; padding: 0; margin: 0;
		border: none; border-radius: 50%;
		display: grid; place-items: center;
		background: transparent; color: var(--color-text-maxcontrast);
		cursor: pointer; opacity: .6;

		&:hover, &:focus-visible { opacity: 1; background: var(--color-main-background); color: var(--cn-accent); }
	}
}

.cn-meal {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 6px;
	border-radius: 10px;
	background: var(--color-main-background);
	box-shadow: var(--cn-shadow);
	cursor: grab;

	img { width: 34px; height: 34px; border-radius: 8px; object-fit: cover; flex: none; }

	&__title { flex: 1; font-size: 13px; font-weight: 600; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }

	&__remove {
		width: 22px; height: 22px; min-height: 0; padding: 0; margin: 0;
		border: none; border-radius: 50%; background: transparent;
		display: grid; place-items: center; cursor: pointer; opacity: .5;

		&:hover { opacity: 1; color: var(--color-error); }
	}
}
</style>
