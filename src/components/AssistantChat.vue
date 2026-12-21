<template>
	<div class="cn-chat" :class="{ 'cn-chat--compact': compact }">
		<div v-if="aiEnabled === false" class="cn-chat__setup">
			<CreationOutline :size="40" />
			<h3>{{ tr('The kitchen assistant needs an AI provider') }}</h3>
			<p class="cn-muted">{{ tr('Choose Nextcloud Assistant, OpenAI, Anthropic, Gemini or a local model like Ollama in the settings.') }}</p>
			<NcButton variant="primary" :to="{ name: 'settings' }">{{ tr('Open settings') }}</NcButton>
		</div>
		<template v-else>
			<div ref="scroller" class="cn-chat__messages" aria-live="polite">
				<div v-if="messages.length === 0" class="cn-chat__intro">
					<span class="cn-chat__avatar"><CreationOutline :size="22" /></span>
					<p>{{ recipeTitle ? tr('Questions about “{title}”? Ask me about substitutions, quantities, techniques or what to serve with it.', { title: recipeTitle }) : tr('Hi! Tell me what you have in the fridge, what you feel like, or ask any cooking question. I know your recipes.') }}</p>
				</div>
				<div v-for="(m, i) in messages" :key="i" class="cn-msg" :class="`cn-msg--${m.role}`">
					<span v-if="m.role === 'assistant'" class="cn-chat__avatar"><CreationOutline :size="18" /></span>
					<div class="cn-msg__bubble">
						<p v-for="(para, pi) in paragraphs(m.text)" :key="pi" :class="{ bullet: para.startsWith('- ') }">{{ para.startsWith('- ') ? para.slice(2) : para }}</p>
						<div v-if="m.recommendations?.length" class="cn-msg__recs">
							<RouterLink v-for="rec in m.recommendations" :key="rec.recipe.id" class="cn-rec" :to="{ name: 'recipe', params: { id: rec.recipe.id } }">
								<img v-if="mediaUrl(rec.recipe.imagePath)" :src="mediaUrl(rec.recipe.imagePath)!" alt="">
								<span v-else class="cn-placeholder-image">{{ rec.recipe.title.charAt(0) }}</span>
								<span class="cn-rec__text">
									<strong>{{ rec.recipe.title }}</strong>
									<small v-if="rec.reason">{{ rec.reason }}</small>
								</span>
							</RouterLink>
						</div>
					</div>
				</div>
				<div v-if="busy" class="cn-msg cn-msg--assistant">
					<span class="cn-chat__avatar"><CreationOutline :size="18" /></span>
					<div class="cn-msg__bubble cn-typing" :aria-label="tr('Thinking …')"><span /><span /><span /></div>
				</div>
				<p v-if="error" class="cn-chat__error">{{ error }}</p>
			</div>

			<div v-if="messages.length === 0" class="cn-chat__suggestions">
				<button v-for="s in suggestions" :key="s" class="cn-chip" @click="send(s)">{{ s }}</button>
			</div>

			<form class="cn-chat__input" @submit.prevent="send()">
				<textarea ref="inputEl" v-model="draft" rows="1" :placeholder="tr('Ask the kitchen assistant …')" :aria-label="tr('Your question')" @keydown.enter.exact.prevent="send()" @input="grow" />
				<NcButton v-if="messages.length" variant="tertiary" :aria-label="tr('New conversation')" :title="tr('New conversation')" @click="reset">
					<template #icon><Broom :size="20" /></template>
				</NcButton>
				<NcButton type="submit" variant="primary" :disabled="busy || !draft.trim()" :aria-label="tr('Send')">
					<template #icon><Send :size="20" /></template>
				</NcButton>
			</form>
		</template>
	</div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import Broom from 'vue-material-design-icons/Broom.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import Send from 'vue-material-design-icons/Send.vue'
import { api, mediaUrl } from '../api'
import type { AssistantAnswer } from '../types'
import { tr } from '../utils/format'

interface ChatMessage { role: 'user' | 'assistant', text: string, recommendations?: AssistantAnswer['recommendations'] }

const props = defineProps<{ recipeId?: number, recipeTitle?: string, compact?: boolean, initialQuestion?: string }>()

const storageKey = computed(() => `cooknest:assistant:${props.recipeId ?? 'general'}`)
const messages = ref<ChatMessage[]>([])
const draft = ref('')
const busy = ref(false)
const error = ref('')
const aiEnabled = ref<boolean | null>(null)
const scroller = ref<HTMLElement | null>(null)
const inputEl = ref<HTMLTextAreaElement | null>(null)

const suggestions = computed(() => props.recipeId
	? [tr('What can I use instead of …?'), tr('How do I make this for 6 people?'), tr('What goes well with it?'), tr('Can I prepare this in advance?')]
	: [tr('What can I cook with zucchini and feta?'), tr('Something quick and vegetarian for tonight'), tr('Which of my recipes are good for guests?'), tr('Ideas for a cozy Sunday dinner')])

const paragraphs = (text: string) => text.split(/\n+/).map(p => p.trim()).filter(Boolean)

function persist() {
	sessionStorage.setItem(storageKey.value, JSON.stringify(messages.value.slice(-30)))
}

async function scrollDown() {
	await nextTick()
	scroller.value?.scrollTo({ top: scroller.value.scrollHeight, behavior: 'smooth' })
}

function grow() {
	const el = inputEl.value
	if (!el) return
	el.style.height = 'auto'
	el.style.height = `${Math.min(el.scrollHeight, 160)}px`
}

async function send(text?: string) {
	const question = (text ?? draft.value).trim()
	if (!question || busy.value) return
	const history = messages.value.slice(-8).map(m => ({ role: m.role, text: m.text }))
	messages.value.push({ role: 'user', text: question })
	draft.value = ''
	error.value = ''
	busy.value = true
	grow()
	scrollDown()
	try {
		const res = await api.assistant(question, history, props.recipeId)
		messages.value.push({ role: 'assistant', text: res.answer || tr('Sorry, I have no answer to that.'), recommendations: res.recommendations })
		persist()
	} catch (e) {
		error.value = (e as Error).message
	} finally {
		busy.value = false
		scrollDown()
	}
}

function reset() {
	messages.value = []
	sessionStorage.removeItem(storageKey.value)
}

watch(storageKey, () => {
	messages.value = JSON.parse(sessionStorage.getItem(storageKey.value) ?? '[]')
}, { immediate: true })

onMounted(async () => {
	try {
		const { settings } = await api.settings()
		aiEnabled.value = settings.aiProvider !== 'disabled'
	} catch {
		aiEnabled.value = true
	}
	scrollDown()
	if (aiEnabled.value && props.initialQuestion) send(props.initialQuestion)
})
</script>

<style scoped lang="scss">
.cn-chat {
	display: flex;
	flex-direction: column;
	height: 100%;
	min-height: 0;

	&__messages {
		flex: 1;
		overflow-y: auto;
		display: flex;
		flex-direction: column;
		gap: 14px;
		padding: 8px 4px 16px;
	}

	&__intro {
		display: flex;
		gap: 12px;
		align-items: flex-start;
		padding: 14px 16px;
		border-radius: var(--cn-radius);
		background: var(--cn-accent-soft);

		p { margin: 0; line-height: 1.55; }
	}

	&__avatar {
		flex: none;
		width: 34px;
		height: 34px;
		border-radius: 50%;
		display: grid;
		place-items: center;
		color: #fff;
		background: linear-gradient(135deg, #e07a4f, #b8432e);
	}

	&__suggestions {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
		padding: 4px 0 12px;

		.cn-chip { font-weight: 500; }
	}

	&__input {
		display: flex;
		gap: 8px;
		align-items: flex-end;
		padding: 8px;
		border: 2px solid var(--color-border-dark);
		border-radius: 22px;
		background: var(--color-main-background);

		&:focus-within { border-color: var(--cn-accent); }

		textarea {
			flex: 1;
			resize: none;
			border: none !important;
			box-shadow: none !important;
			outline: none !important;
			margin: 0;
			padding: 8px 10px;
			min-height: 40px;
			max-height: 160px;
			background: transparent;
			font-size: 15px;
			line-height: 1.4;
		}
	}

	&__setup {
		margin: auto;
		max-width: 420px;
		text-align: center;
		display: flex;
		flex-direction: column;
		align-items: center;
		gap: 10px;
		color: var(--cn-accent);
		padding: 24px;

		h3 { color: var(--color-main-text); font-weight: 800; margin: 0; }
		p { margin: 0; }
	}

	&__error { color: var(--color-error); padding: 0 8px; }
}

.cn-msg {
	display: flex;
	gap: 10px;
	align-items: flex-end;

	&--user {
		justify-content: flex-end;

		.cn-msg__bubble {
			background: var(--cn-accent);
			color: #fff;
			border-bottom-right-radius: 6px;
		}
	}

	&--assistant .cn-msg__bubble {
		background: var(--color-background-dark);
		border-bottom-left-radius: 6px;
	}

	&__bubble {
		max-width: min(640px, 85%);
		padding: 10px 14px;
		border-radius: 18px;
		line-height: 1.55;

		p { margin: 0 0 6px; white-space: pre-line; }
		p:last-child { margin-bottom: 0; }
		p.bullet { padding-left: 16px; position: relative; }
		p.bullet::before { content: '•'; position: absolute; left: 2px; color: var(--cn-accent); font-weight: 800; }
	}

	&__recs {
		display: grid;
		gap: 8px;
		margin-top: 10px;
	}
}

.cn-rec {
	display: flex;
	gap: 10px;
	align-items: center;
	padding: 8px;
	border-radius: 14px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: var(--cn-shadow);

	&:hover { box-shadow: var(--cn-shadow-hover); }

	img, .cn-placeholder-image { width: 52px; height: 52px; border-radius: 10px; object-fit: cover; flex: none; }

	&__text {
		display: flex;
		flex-direction: column;
		min-width: 0;

		small { color: var(--color-text-maxcontrast); line-height: 1.35; }
	}
}

.cn-typing {
	display: inline-flex;
	gap: 5px;
	padding: 14px 16px;

	span {
		width: 7px; height: 7px; border-radius: 50%;
		background: var(--color-text-maxcontrast);
		animation: cn-blink 1.2s infinite ease-in-out;
	}

	span:nth-child(2) { animation-delay: .15s; }
	span:nth-child(3) { animation-delay: .3s; }
}

@keyframes cn-blink { 0%, 80%, 100% { opacity: .25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-3px); } }
</style>
