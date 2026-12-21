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
						<p v-for="(para, pi) in paragraphs(m.text)" :key="pi" :class="{ bullet: para.bullet }"><template v-for="(seg, si) in para.parts" :key="si"><strong v-if="seg.bold">{{ seg.text }}</strong><template v-else>{{ seg.text }}</template></template></p>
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
						<div v-if="m.webRecommendations?.length" class="cn-msg__recs">
							<p class="cn-msg__label"><Earth :size="16" /> {{ tr('Found on the web') }}</p>
							<div v-for="rec in m.webRecommendations" :key="rec.result.url" class="cn-rec cn-rec--web">
								<img v-if="rec.result.image" :src="rec.result.image" alt="" loading="lazy" referrerpolicy="no-referrer">
								<span v-else class="cn-placeholder-image">{{ rec.result.title.charAt(0) }}</span>
								<span class="cn-rec__text">
									<strong>{{ rec.result.title }}</strong>
									<small class="cn-rec__site">{{ rec.result.site }}<template v-if="rec.result.totalTime"> · {{ formatMinutes(rec.result.totalTime) }}</template></small>
									<small v-if="rec.reason">{{ rec.reason }}</small>
								</span>
								<span class="cn-rec__actions">
									<NcButton variant="secondary" size="small" :to="{ name: 'import', query: { url: rec.result.url } }">
										<template #icon><Download :size="18" /></template>
										{{ tr('Import') }}
									</NcButton>
									<NcButton variant="tertiary" size="small" :href="rec.result.url" target="_blank" rel="noopener noreferrer" :aria-label="tr('Open website')" :title="tr('Open website')">
										<template #icon><OpenInNew :size="18" /></template>
									</NcButton>
								</span>
							</div>
						</div>
						<p v-else-if="m.webNote" class="cn-msg__note"><Earth :size="16" /> {{ m.webNote }}</p>
						<div v-if="m.generated" class="cn-gen">
							<div class="cn-gen__head">
								<ChefHat :size="22" />
								<div>
									<small>{{ tr('Created for you') }}</small>
									<strong>{{ m.generated.title }}</strong>
								</div>
							</div>
							<p v-if="m.generated.description" class="cn-gen__desc">{{ m.generated.description }}</p>
							<div class="cn-gen__facts">
								<span v-if="m.generated.totalTime"><ClockOutline :size="16" /> {{ formatMinutes(m.generated.totalTime) }}</span>
								<span><AccountGroupOutline :size="16" /> {{ plural(m.generated.servings || 1, '%n serving', '%n servings') }}</span>
							</div>
							<ul class="cn-gen__ingredients">
								<li v-for="(ing, ii) in m.generated.ingredients" :key="ii" :class="{ missing: isMissing(m.generated, ing.name) }">
									<span class="qty">{{ ingredientAmount(ing) }}</span> {{ ing.name }}
								</li>
							</ul>
							<p v-if="m.generated.missing?.length" class="cn-gen__missing">{{ tr('Still needed: {list}', { list: m.generated.missing.join(', ') }) }}</p>
							<details class="cn-gen__steps">
								<summary>{{ plural(m.generated.steps.length, 'Show %n step', 'Show %n steps') }}</summary>
								<ol><li v-for="(st, si) in m.generated.steps" :key="si">{{ st.text }}</li></ol>
							</details>
							<div class="cn-gen__actions">
								<NcButton v-if="m.savedId" variant="secondary" :to="{ name: 'recipe', params: { id: m.savedId } }">
									<template #icon><OpenInNew :size="18" /></template>
									{{ tr('Open recipe') }}
								</NcButton>
								<NcButton v-else variant="primary" :disabled="savingIndex === i" @click="saveGenerated(i)">
									<template #icon><ContentSaveOutline :size="18" /></template>
									{{ tr('Save as recipe') }}
								</NcButton>
								<NcButton variant="tertiary" @click="editGenerated(m.generated)">
									<template #icon><Pencil :size="18" /></template>
									{{ tr('Edit first') }}
								</NcButton>
							</div>
						</div>
					</div>
				</div>
				<div v-if="busy" class="cn-msg cn-msg--assistant">
					<span class="cn-chat__avatar"><CreationOutline :size="18" /></span>
					<div class="cn-msg__bubble cn-typing" :aria-label="tr('Thinking …')"><span /><span /><span /><small v-if="busyLabel">{{ busyLabel }}</small></div>
				</div>
				<div v-if="error" class="cn-chat__error" role="alert">
					<AlertCircleOutline :size="22" />
					<div>
						<strong>{{ tr('That did not work') }}</strong>
						<p>{{ error }}</p>
						<div class="cn-chat__error-actions">
							<NcButton v-if="lastQuestion" variant="secondary" size="small" @click="retry">
								<template #icon><Refresh :size="18" /></template>
								{{ tr('Try again') }}
							</NcButton>
							<NcButton variant="tertiary" size="small" :to="{ name: 'settings' }">
								<template #icon><CogOutline :size="18" /></template>
								{{ tr('Open settings') }}
							</NcButton>
						</div>
					</div>
				</div>
			</div>

			<div v-if="messages.length === 0" class="cn-chat__suggestions">
				<button v-for="s in suggestions" :key="s" class="cn-chip" @click="send(s)">{{ s }}</button>
			</div>

			<div class="cn-chat__modes">
				<button type="button" class="cn-toggle" :class="{ active: useWeb }" :aria-pressed="useWeb" :title="webSearchAvailable ? tr('Also search recipe websites for this question') : tr('Set up a web search in the settings first')" @click="toggleWeb">
					<Earth :size="16" /> {{ tr('Search the web') }}
				</button>
				<button type="button" class="cn-toggle" :class="{ active: createDish }" :aria-pressed="createDish" :title="tr('The assistant invents a dish from the ingredients you have')" @click="createDish = !createDish">
					<LightbulbOnOutline :size="16" /> {{ tr('Invent a dish') }}
				</button>
				<RouterLink v-if="webHint" class="cn-chat__hint" :to="{ name: 'settings' }">{{ tr('Web search is not set up yet. Open settings') }}</RouterLink>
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
import { useRouter } from 'vue-router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import Broom from 'vue-material-design-icons/Broom.vue'
import ChefHat from 'vue-material-design-icons/ChefHat.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import ContentSaveOutline from 'vue-material-design-icons/ContentSaveOutline.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Earth from 'vue-material-design-icons/Earth.vue'
import LightbulbOnOutline from 'vue-material-design-icons/LightbulbOnOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Send from 'vue-material-design-icons/Send.vue'
import { api, mediaUrl } from '../api'
import type { AssistantAnswer, GeneratedRecipe, Ingredient, StoredChatMessage } from '../types'
import { storeImportDraft } from '../utils/draft'
import { formatAmount, formatMinutes, plural, tr, unitLabel } from '../utils/format'

interface ChatMessage {
	id?: number
	role: 'user' | 'assistant'
	text: string
	recommendations?: AssistantAnswer['recommendations']
	webRecommendations?: AssistantAnswer['webRecommendations']
	webNote?: string
	generated?: GeneratedRecipe | null
	savedId?: number
}

const props = defineProps<{ recipeId?: number, recipeTitle?: string, compact?: boolean, initialQuestion?: string, chatId?: number | null }>()
const emit = defineEmits<{ (e: 'update:chatId', id: number | null): void, (e: 'changed'): void }>()

/** The conversation is stored on the server; recipe chats continue the latest chat about that recipe. */
const currentChat = ref<number | null>(props.chatId ?? null)
const loadingChat = ref(false)
const messages = ref<ChatMessage[]>([])
const draft = ref('')
const busy = ref(false)
const error = ref('')
const lastQuestion = ref('')
const aiEnabled = ref<boolean | null>(null)
const scroller = ref<HTMLElement | null>(null)
const inputEl = ref<HTMLTextAreaElement | null>(null)
const router = useRouter()
const webSearchAvailable = ref(false)
const useWeb = ref(localStorage.getItem('cooknest:assistant:web') === '1')
const createDish = ref(false)
const webHint = ref(false)
const savingIndex = ref<number | null>(null)
const busyLabel = ref('')

const suggestions = computed(() => props.recipeId
	? [tr('What can I use instead of …?'), tr('How do I make this for 6 people?'), tr('What goes well with it?'), tr('Can I prepare this in advance?')]
	: [tr('I still have rice, peppers and eggs. What can I cook?'), tr('What can I cook with zucchini and feta?'), tr('Something quick and vegetarian for tonight'), tr('Which of my recipes are good for guests?'), tr('Ideas for a cozy Sunday dinner')])

/** Splits an answer into paragraphs and bullet lines; **text** becomes bold. Rendered as text nodes, never as HTML. */
const paragraphs = (text: string) => text.split(/\n+/).map(p => p.trim()).filter(Boolean).map((line) => {
	const match = line.match(/^(?:[-*•]|\d+[.)])\s+(.*)$/)
	const body = match && !line.startsWith('**') ? match[1] : line
	const parts = body.split(/\*\*(.+?)\*\*/g).map((t, i) => ({ text: t, bold: i % 2 === 1 })).filter(seg => seg.text !== '')
	return { bullet: !!match && !line.startsWith('**'), parts }
})

function webNoteFor(res: { webError?: string | null, webSearched?: boolean, webRecommendations?: unknown[] }): string {
	if (res.webError) return res.webError
	if (res.webSearched && !res.webRecommendations?.length) return tr('No matching recipes found on the web.')
	return ''
}

function fromStored(m: StoredChatMessage): ChatMessage {
	const p = m.payload ?? {}
	return {
		id: m.id,
		role: m.role,
		text: m.text,
		recommendations: p.recommendations,
		webRecommendations: p.webRecommendations,
		webNote: m.role === 'assistant' ? webNoteFor(p) : '',
		generated: p.generatedRecipe ?? null,
		savedId: p.savedId,
	}
}

async function loadChat(id: number | null) {
	error.value = ''
	if (id === null) {
		messages.value = []
		return
	}
	loadingChat.value = true
	try {
		const chat = await api.chat(id)
		messages.value = chat.messages.map(fromStored)
	} catch (e) {
		messages.value = []
		error.value = (e as Error).message
	} finally {
		loadingChat.value = false
		scrollDown()
	}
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

function toggleWeb() {
	if (!webSearchAvailable.value) {
		webHint.value = true
		return
	}
	useWeb.value = !useWeb.value
	localStorage.setItem('cooknest:assistant:web', useWeb.value ? '1' : '0')
}

const ingredientAmount = (ing: Ingredient) => ing.unit === 'to_taste' ? tr('to taste') : [ing.amount ? formatAmount(ing.amount) : (ing.quantity ?? ''), unitLabel(ing.unit)].join(' ').trim()

const isMissing = (recipe: GeneratedRecipe, name: string) => (recipe.missing ?? []).some(m => m.toLowerCase().includes(name.toLowerCase()) || name.toLowerCase().includes(m.toLowerCase()))

function cleanGenerated(recipe: GeneratedRecipe) {
	const { missing, ...rest } = recipe
	void missing
	return rest
}

async function saveGenerated(index: number) {
	const recipe = messages.value[index]?.generated
	if (!recipe) return
	savingIndex.value = index
	try {
		const saved = await api.createRecipe(cleanGenerated(recipe))
		const message = messages.value[index]
		message.savedId = saved.id
		if (currentChat.value && message.id) api.markChatRecipeSaved(currentChat.value, message.id, saved.id!).catch(() => {})
		showSuccess(tr('Recipe saved'))
	} catch (e) {
		showError((e as Error).message)
	} finally {
		savingIndex.value = null
	}
}

function editGenerated(recipe: GeneratedRecipe) {
	storeImportDraft(cleanGenerated(recipe))
	router.push({ name: 'recipe-new' })
}

async function send(text?: string) {
	const question = (text ?? draft.value).trim()
	if (!question || busy.value) return
	const history = messages.value.slice(-8).map(m => ({ role: m.role, text: m.text }))
	lastQuestion.value = question
	messages.value.push({ role: 'user', text: question })
	draft.value = ''
	error.value = ''
	busy.value = true
	grow()
	scrollDown()
	try {
		const web = useWeb.value && webSearchAvailable.value
		busyLabel.value = web ? tr('Searching recipe websites …') : ''
		const res = await api.assistant(question, history, props.recipeId, { web, create: createDish.value, chatId: currentChat.value })
		const webNote = webNoteFor(res)
		if (currentChat.value !== res.chatId) {
			currentChat.value = res.chatId
			emit('update:chatId', res.chatId)
		}
		emit('changed')
		messages.value.push({
			id: res.messageId,
			role: 'assistant',
			text: res.answer || tr('Sorry, I have no answer to that.'),
			recommendations: res.recommendations,
			webRecommendations: res.webRecommendations,
			webNote,
			generated: res.generatedRecipe ?? null,
		})
		createDish.value = false
	} catch (e) {
		error.value = (e as Error).message
	} finally {
		busy.value = false
		busyLabel.value = ''
		scrollDown()
	}
}

function retry() {
	const question = lastQuestion.value
	const last = messages.value[messages.value.length - 1]
	if (last?.role === 'user' && last.text === question) messages.value.pop()
	send(question)
}

function reset() {
	messages.value = []
	error.value = ''
	currentChat.value = null
	emit('update:chatId', null)
}

watch(() => props.chatId, (id) => {
	if ((id ?? null) === currentChat.value) return
	currentChat.value = id ?? null
	loadChat(currentChat.value)
})

onMounted(async () => {
	try {
		const { settings } = await api.settings()
		aiEnabled.value = settings.aiProvider !== 'disabled'
	} catch {
		aiEnabled.value = true
	}
	try {
		webSearchAvailable.value = (await api.assistantCapabilities()).webSearch
	} catch {
		webSearchAvailable.value = false
	}
	if (currentChat.value === null && props.recipeId) {
		try {
			const latest = (await api.chats(props.recipeId))[0]
			if (latest) {
				currentChat.value = latest.id
				emit('update:chatId', latest.id)
			}
		} catch {
			// Without saved chats the assistant simply starts fresh.
		}
	}
	await loadChat(currentChat.value)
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

	&__error {
		display: flex;
		gap: 12px;
		align-items: flex-start;
		margin: 0 4px;
		padding: 14px 16px;
		border-radius: var(--cn-radius);
		border: 1px solid var(--color-error);
		background: color-mix(in srgb, var(--color-error) 10%, var(--color-main-background));
		color: var(--color-main-text);

		> .material-design-icon { color: var(--color-error); flex: none; margin-top: 1px; }
		strong { display: block; margin-bottom: 4px; }
		p { margin: 0; line-height: 1.5; word-break: break-word; user-select: text; }
	}

	&__error-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }

	&__modes {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px;
		padding: 0 4px 8px;
	}

	&__hint {
		font-size: 13px;
		color: var(--cn-accent);
		text-decoration: underline;
	}
}

.cn-toggle {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	min-height: 32px;
	margin: 0;
	padding: 4px 12px;
	border-radius: 999px;
	border: 1px solid var(--color-border-dark);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;

	&.active {
		border-color: var(--cn-accent);
		background: var(--cn-accent-soft);
		color: var(--cn-accent);
	}
}

.cn-gen {
	margin-top: 12px;
	padding: 14px;
	border-radius: 16px;
	background: var(--color-main-background);
	box-shadow: var(--cn-shadow);
	border-top: 4px solid var(--cn-herb);

	&__head {
		display: flex;
		gap: 10px;
		align-items: center;
		color: var(--cn-herb);

		div { display: flex; flex-direction: column; }
		small { text-transform: uppercase; letter-spacing: .06em; font-size: 11px; font-weight: 700; }
		strong { color: var(--color-main-text); font-size: 17px; line-height: 1.3; }
	}

	&__desc { margin: 8px 0 0 !important; color: var(--color-text-maxcontrast); }

	&__facts {
		display: flex;
		gap: 14px;
		margin: 8px 0;
		font-size: 13px;
		color: var(--color-text-maxcontrast);

		span { display: inline-flex; align-items: center; gap: 4px; }
	}

	&__ingredients {
		margin: 6px 0;
		padding: 0;
		list-style: none;
		columns: 2 200px;
		column-gap: 18px;

		li { padding: 3px 0; break-inside: avoid; }
		li.missing { color: var(--cn-accent); }
		.qty { font-weight: 700; display: inline-block; min-width: 64px; }
	}

	&__missing {
		padding: 6px 10px;
		border-radius: 10px;
		background: var(--cn-accent-soft);
		color: var(--cn-accent);
		font-size: 13px;
		font-weight: 600;
	}

	&__steps {
		margin: 6px 0 10px;

		summary { cursor: pointer; font-weight: 600; color: var(--cn-accent); }
		ol { margin: 8px 0 0 20px; padding: 0; list-style: decimal; }
		li { margin: 4px 0; }
	}

	&__actions { display: flex; flex-wrap: wrap; gap: 8px; }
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

	&__label, &__note {
		display: flex;
		align-items: center;
		gap: 6px;
		margin: 8px 0 0 !important;
		font-size: 12px;
		font-weight: 700;
		text-transform: uppercase;
		letter-spacing: .05em;
		color: var(--color-text-maxcontrast);
	}

	&__note { text-transform: none; letter-spacing: 0; font-weight: 500; }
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

	&__site { font-weight: 600; }

	&__actions {
		margin-left: auto;
		display: flex;
		gap: 2px;
		align-items: center;
		flex: none;
	}

	&--web { align-items: center; }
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

	small { margin-left: 8px; color: var(--color-text-maxcontrast); }
}

@keyframes cn-blink { 0%, 80%, 100% { opacity: .25; transform: translateY(0); } 40% { opacity: 1; transform: translateY(-3px); } }
</style>
