<template>
	<Teleport to="body">
	<div class="cn-cook" @keydown="onKey" tabindex="-1" ref="rootEl" @touchstart.passive="touchStart" @touchend.passive="touchEnd">
		<header class="cn-cook__bar">
			<NcButton variant="tertiary" :aria-label="tr('Leave cook mode')" @click="leave">
				<template #icon><Close :size="22" /></template>
			</NcButton>
			<div class="cn-cook__title">
				<span class="cn-eyebrow">{{ tr('Cook mode') }}</span>
				<strong>{{ recipe?.title }}</strong>
			</div>
			<NcButton :variant="showAssistant ? 'primary' : 'secondary'" @click="showAssistant = !showAssistant; showIngredients = false">
				<template #icon><CreationOutline :size="20" /></template>
				<span class="cn-hide-small">{{ tr('Assistant') }}</span>
			</NcButton>
			<NcButton :variant="showIngredients ? 'primary' : 'secondary'" @click="showIngredients = !showIngredients; showAssistant = false">
				<template #icon><FormatListChecks :size="20" /></template>
				<span class="cn-hide-small">{{ tr('Ingredients') }}</span>
			</NcButton>
		</header>
		<div class="cn-cook__progress" role="progressbar" :aria-valuenow="current + 1" :aria-valuemin="1" :aria-valuemax="total">
			<span :style="{ width: `${progress}%` }" />
		</div>

		<NcLoadingIcon v-if="!recipe" :size="48" class="cn-cook__loading" />
		<main v-else class="cn-cook__main" :class="{ 'with-drawer': showAssistant || showIngredients }">
			<div v-if="!finished" :key="current" class="cn-cook__step">
				<span class="cn-cook__count">{{ tr('Step {n} of {total}', { n: current + 1, total }) }}</span>
				<p class="cn-cook__text">{{ step?.text }}</p>
				<div class="cn-cook__extras">
					<span v-if="step?.temperature" class="cn-chip cn-chip--accent"><Fire :size="16" /> {{ step.temperature }} {{ step.temperatureUnit ?? '°C' }}</span>
					<NcButton v-if="step?.timerSeconds" variant="secondary" @click="startTimer(current, step.timerSeconds!)">
						<template #icon><TimerOutline :size="20" /></template>
						{{ tr('Start timer ({time})', { time: formatClock(step.timerSeconds) }) }}
					</NcButton>
					<NcButton v-else variant="tertiary" @click="customTimer">
						<template #icon><TimerOutline :size="20" /></template>
						{{ tr('Set timer') }}
					</NcButton>
				</div>
				<p v-if="step?.notes" class="cn-muted cn-cook__notes">{{ step.notes }}</p>
				<ul v-if="stepIngredients.length" class="cn-cook__used">
					<li v-for="(ing, i) in stepIngredients" :key="i" class="cn-chip">{{ ing.quantity }} {{ unitLabel(ing.unit) }} {{ ing.name }}</li>
				</ul>
			</div>
			<div v-else class="cn-cook__done">
				<ChefHat :size="64" />
				<h2>{{ tr('All done!') }}</h2>
				<p class="cn-muted">{{ tr('Enjoy your meal.') }}</p>
				<NcButton variant="primary" :disabled="markedCooked" @click="markCooked">
					<template #icon><Check :size="20" /></template>
					{{ markedCooked ? tr('Marked as cooked') : tr('Mark as cooked') }}
				</NcButton>
			</div>
		</main>

		<aside v-if="showIngredients && recipe" class="cn-cook__drawer">
			<h3>{{ tr('Ingredients') }}</h3>
			<ul>
				<li v-for="(ing, i) in recipe.ingredients" :key="i" :class="{ done: done.has(i) }" @click="done.has(i) ? done.delete(i) : done.add(i)">
					<b>{{ ing.quantity }} {{ unitLabel(ing.unit) }}</b> {{ ing.name }}
				</li>
			</ul>
		</aside>

		<aside v-if="showAssistant && recipe" class="cn-cook__drawer cn-cook__drawer--chat">
			<AssistantChat :recipe-id="id" :recipe-title="recipe.title" compact />
		</aside>

		<div v-if="timers.length" class="cn-cook__timers">
			<div v-for="timer in timers" :key="timer.id" class="cn-timer" :class="{ ringing: timer.remaining <= 0 }">
				<span class="cn-timer__label">{{ timer.label }}</span>
				<span class="cn-timer__time">{{ timer.remaining > 0 ? formatClock(timer.remaining) : tr('Done!') }}</span>
				<button v-if="timer.remaining > 0" :aria-label="timer.running ? tr('Pause') : tr('Resume')" @click="timer.running = !timer.running">
					<Pause v-if="timer.running" :size="18" /><Play v-else :size="18" />
				</button>
				<button :aria-label="tr('Remove timer')" @click="removeTimer(timer.id)"><Close :size="18" /></button>
			</div>
		</div>

		<footer class="cn-cook__nav">
			<NcButton variant="secondary" :disabled="current === 0 && !finished" @click="prev">
				<template #icon><ChevronLeft :size="24" /></template>
				{{ tr('Back') }}
			</NcButton>
			<NcButton v-if="!finished" variant="primary" @click="next">
				{{ current + 1 === total ? tr('Finish') : tr('Next') }}
				<template #icon><ChevronRight :size="24" /></template>
			</NcButton>
		</footer>
	</div>
	</Teleport>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import Check from 'vue-material-design-icons/Check.vue'
import ChefHat from 'vue-material-design-icons/ChefHat.vue'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import Close from 'vue-material-design-icons/Close.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import Fire from 'vue-material-design-icons/Fire.vue'
import FormatListChecks from 'vue-material-design-icons/FormatListChecks.vue'
import Pause from 'vue-material-design-icons/Pause.vue'
import Play from 'vue-material-design-icons/Play.vue'
import TimerOutline from 'vue-material-design-icons/TimerOutline.vue'
import AssistantChat from '../components/AssistantChat.vue'
import { api } from '../api'
import type { Recipe } from '../types'
import { formatClock, tr, unitLabel } from '../utils/format'

interface Timer { id: number, label: string, remaining: number, running: boolean, notified: boolean }

const props = defineProps<{ id: number }>()
const router = useRouter()
const rootEl = ref<HTMLElement | null>(null)

const recipe = ref<Recipe | null>(null)
const current = ref(0)
const finished = ref(false)
const showIngredients = ref(false)
const showAssistant = ref(false)
const markedCooked = ref(false)
const done = reactive(new Set<number>())
const timers = ref<Timer[]>([])
let timerSeq = 0
let ticker = 0
let wakeLock: { release: () => Promise<void> } | null = null

const total = computed(() => Math.max(1, recipe.value?.steps.length ?? 1))
const step = computed(() => recipe.value?.steps[current.value])
const progress = computed(() => finished.value ? 100 : ((current.value + 1) / total.value) * 100)
/** Ingredients whose name appears in the current step text. */
const stepIngredients = computed(() => {
	const text = (step.value?.text ?? '').toLowerCase()
	return (recipe.value?.ingredients ?? []).filter(i => i.name.length > 2 && text.includes(i.name.toLowerCase()))
})

function next() {
	if (current.value + 1 >= total.value) finished.value = true
	else current.value++
}
function prev() {
	if (finished.value) finished.value = false
	else if (current.value > 0) current.value--
}
function leave() {
	router.push({ name: 'recipe', params: { id: props.id } })
}
function onKey(e: KeyboardEvent) {
	if ((e.target as HTMLElement)?.closest('textarea, input')) return
	if (e.key === 'ArrowRight' || e.key === ' ') { e.preventDefault(); next() }
	if (e.key === 'ArrowLeft') prev()
	if (e.key === 'Escape') leave()
}

let touchX = 0
const touchStart = (e: TouchEvent) => { touchX = e.changedTouches[0].clientX }
const touchEnd = (e: TouchEvent) => {
	const dx = e.changedTouches[0].clientX - touchX
	if (Math.abs(dx) > 70) dx < 0 ? next() : prev()
}

function startTimer(stepIndex: number, seconds: number) {
	timers.value.push({ id: ++timerSeq, label: tr('Step {n}', { n: stepIndex + 1 }), remaining: seconds, running: true, notified: false })
}
function customTimer() {
	const value = window.prompt(tr('Timer in minutes'), '10')
	const minutes = Number(value?.replace(',', '.'))
	if (minutes > 0) startTimer(current.value, Math.round(minutes * 60))
}
const removeTimer = (id: number) => { timers.value = timers.value.filter(t => t.id !== id) }

function ring(timer: Timer) {
	timer.notified = true
	navigator.vibrate?.([300, 150, 300, 150, 300])
	try {
		const ctx = new AudioContext()
		for (let i = 0; i < 3; i++) {
			const osc = ctx.createOscillator()
			const gain = ctx.createGain()
			osc.frequency.value = 880
			gain.gain.setValueAtTime(0.25, ctx.currentTime + i * 0.4)
			gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.4 + 0.3)
			osc.connect(gain).connect(ctx.destination)
			osc.start(ctx.currentTime + i * 0.4)
			osc.stop(ctx.currentTime + i * 0.4 + 0.3)
		}
	} catch { /* audio not available */ }
	if ('Notification' in window && Notification.permission === 'granted') {
		new Notification('CookNest', { body: tr('{label}: timer finished', { label: timer.label }) })
	}
}

async function markCooked() {
	await api.markCooked(props.id)
	markedCooked.value = true
}

async function requestWakeLock() {
	try {
		const nav = navigator as Navigator & { wakeLock?: { request: (type: 'screen') => Promise<{ release: () => Promise<void> }> } }
		wakeLock = await nav.wakeLock?.request('screen') ?? null
	} catch { wakeLock = null }
}
const onVisibility = () => { if (document.visibilityState === 'visible') requestWakeLock() }

onMounted(async () => {
	recipe.value = await api.recipe(props.id)
	rootEl.value?.focus()
	requestWakeLock()
	document.addEventListener('visibilitychange', onVisibility)
	if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission().catch(() => {})
	ticker = window.setInterval(() => {
		for (const timer of timers.value) {
			if (!timer.running || timer.remaining <= 0) continue
			timer.remaining--
			if (timer.remaining <= 0 && !timer.notified) ring(timer)
		}
	}, 1000)
})

onBeforeUnmount(() => {
	window.clearInterval(ticker)
	document.removeEventListener('visibilitychange', onVisibility)
	wakeLock?.release().catch(() => {})
})
</script>

<style scoped lang="scss">
.cn-cook {
	position: fixed;
	inset: 0;
	z-index: 10000;
	display: grid;
	grid-template-rows: auto auto 1fr auto;
	background: var(--color-main-background);
	outline: none;

	&__bar {
		display: flex;
		align-items: center;
		gap: 12px;
		padding: 10px 16px;
	}

	&__title {
		flex: 1;
		display: flex;
		flex-direction: column;
		min-width: 0;

		strong { font-size: 17px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
	}

	&__progress {
		height: 4px;
		background: var(--color-background-dark);

		span { display: block; height: 100%; background: var(--cn-accent); transition: width .3s ease; }
	}

	&__loading { margin: auto; }

	&__main {
		overflow: auto;
		display: flex;
		align-items: center;
		justify-content: center;
		padding: 24px clamp(20px, 6vw, 96px);
	}

	&__main.with-drawer {
		@media (min-width: 1000px) { padding-right: 480px; }
	}

	&__step {
		max-width: 900px;
		width: 100%;
		animation: cn-fade .25s ease;
	}

	&__count {
		font-weight: 700;
		color: var(--cn-accent);
		text-transform: uppercase;
		letter-spacing: .08em;
		font-size: 14px;
	}

	&__text {
		font-size: clamp(22px, 3.2vw, 36px);
		line-height: 1.45;
		font-weight: 500;
		margin: 14px 0 24px;
	}

	&__extras { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
	&__notes { margin-top: 16px; font-size: 16px; }
	&__used { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }

	&__done {
		text-align: center;
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: 8px;
		color: var(--cn-accent);

		h2 { font-size: 34px; font-weight: 800; color: var(--color-main-text); margin: 0; }
	}

	&__drawer {
		position: absolute;
		top: 70px;
		right: 16px;
		width: min(360px, calc(100vw - 32px));
		max-height: calc(100vh - 170px);
		overflow: auto;
		padding: 16px 18px;
		background: var(--color-main-background);
		border: 1px solid var(--color-border);
		border-radius: var(--cn-radius);
		box-shadow: var(--cn-shadow-hover);

		h3 { margin: 0 0 8px; font-weight: 700; }
		&--chat { width: min(440px, calc(100vw - 32px)); height: calc(100vh - 170px); display: flex; flex-direction: column; padding: 12px; }

		li { padding: 8px 4px; border-bottom: 1px dashed var(--color-border); cursor: pointer; }
		li.done { text-decoration: line-through; opacity: .5; }
	}

	&__timers {
		position: absolute;
		left: 16px;
		bottom: 84px;
		display: flex;
		flex-direction: column;
		gap: 8px;
	}

	&__nav {
		display: flex;
		justify-content: space-between;
		padding: 14px 16px calc(14px + env(safe-area-inset-bottom));
		border-top: 1px solid var(--color-border);
	}
}

.cn-timer {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 8px 10px 8px 16px;
	border-radius: 999px;
	background: var(--color-main-text);
	color: var(--color-main-background);
	box-shadow: var(--cn-shadow-hover);

	&.ringing { background: var(--cn-accent); color: #fff; animation: cn-pulse 1s infinite; }
	&__label { font-size: 13px; opacity: .8; }
	&__time { font-variant-numeric: tabular-nums; font-weight: 800; font-size: 18px; }

	button {
		width: 30px; height: 30px; min-height: 0; padding: 0; margin: 0;
		border: none; border-radius: 50%;
		background: rgba(255, 255, 255, .18); color: inherit;
		display: grid; place-items: center; cursor: pointer;
	}
}

.cn-hide-small { @media (max-width: 600px) { display: none; } }

@keyframes cn-fade { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
@keyframes cn-pulse { 50% { transform: scale(1.05); } }
</style>
