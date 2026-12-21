<template>
	<div class="cn-page cn-assistant">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Kitchen assistant') }}</span>
				<h1>{{ tr('What shall we cook?') }}</h1>
				<p>{{ tr('Your AI sous-chef knows your recipes and helps with ideas, leftovers and cooking questions.') }}</p>
			</div>
		</header>
		<div class="cn-assistant__layout">
			<aside class="cn-card cn-assistant__chats" :aria-label="tr('Saved chats')">
				<NcButton variant="primary" wide @click="selectChat(null)">
					<template #icon><Plus :size="20" /></template>
					{{ tr('New chat') }}
				</NcButton>
				<p v-if="!chats.length" class="cn-muted cn-assistant__empty">{{ tr('Your chats are saved here automatically.') }}</p>
				<ul v-else>
					<li v-for="c in chats" :key="c.id" :class="{ active: c.id === chatId }">
						<button class="cn-assistant__chat" :title="c.title" @click="selectChat(c.id)">
							<ChatOutline :size="18" />
							<span>
								<strong>{{ c.title }}</strong>
								<small>{{ when(c.updatedAt) }}</small>
							</span>
						</button>
						<NcButton variant="tertiary" size="small" :aria-label="tr('Delete chat')" :title="tr('Delete chat')" @click="remove(c)">
							<template #icon><DeleteOutline :size="18" /></template>
						</NcButton>
					</li>
				</ul>
			</aside>
			<div class="cn-card cn-assistant__panel">
				<AssistantChat v-model:chat-id="chatId" :initial-question="initialQuestion" @changed="refresh" />
			</div>
		</div>
	</div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import ChatOutline from 'vue-material-design-icons/ChatOutline.vue'
import DeleteOutline from 'vue-material-design-icons/DeleteOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import AssistantChat from '../components/AssistantChat.vue'
import { api } from '../api'
import type { ChatSummary } from '../types'
import { locale, tr } from '../utils/format'

const route = useRoute()
const router = useRouter()
const initialQuestion = typeof route.query.q === 'string' ? route.query.q : undefined
const chatId = ref<number | null>(typeof route.query.chat === 'string' && /^\d+$/.test(route.query.chat) ? Number(route.query.chat) : null)
const chats = ref<ChatSummary[]>([])

async function refresh() {
	try {
		chats.value = await api.chats()
	} catch {
		chats.value = []
	}
}

function selectChat(id: number | null) {
	chatId.value = id
}

async function remove(chat: ChatSummary) {
	if (!window.confirm(tr('Delete the chat “{title}”?', { title: chat.title }))) return
	try {
		await api.deleteChat(chat.id)
		if (chatId.value === chat.id) chatId.value = null
		await refresh()
	} catch (e) {
		showError((e as Error).message)
	}
}

function when(timestamp: number): string {
	const date = new Date(timestamp * 1000)
	const today = new Date()
	if (date.toDateString() === today.toDateString()) {
		return date.toLocaleTimeString(locale, { hour: '2-digit', minute: '2-digit' })
	}
	return date.toLocaleDateString(locale, { day: 'numeric', month: 'short', year: date.getFullYear() === today.getFullYear() ? undefined : 'numeric' })
}

watch(chatId, (id) => {
	const query = { ...route.query }
	delete query.q
	if (id) query.chat = String(id)
	else delete query.chat
	router.replace({ query })
})

onMounted(refresh)
</script>

<style scoped lang="scss">
.cn-assistant {
	max-width: 1200px;
	height: 100%;
	display: flex;
	flex-direction: column;

	&__layout {
		flex: 1;
		display: grid;
		grid-template-columns: 280px minmax(0, 1fr);
		gap: 16px;
		min-height: 420px;
		height: calc(100vh - 290px);
	}

	&__chats {
		padding: 12px;
		display: flex;
		flex-direction: column;
		gap: 10px;
		min-height: 0;

		ul {
			margin: 0;
			padding: 0;
			list-style: none;
			overflow-y: auto;
			display: flex;
			flex-direction: column;
			gap: 2px;
		}

		li {
			display: flex;
			align-items: center;
			border-radius: 12px;

			&:hover, &.active { background: var(--color-background-hover); }
			&.active { box-shadow: inset 3px 0 0 var(--cn-accent); }
			&:not(:hover):not(.active) :deep(.button-vue) { opacity: 0; }
		}
	}

	&__empty { padding: 4px 6px; margin: 0; font-size: 13px; }

	&__chat {
		flex: 1;
		min-width: 0;
		display: flex;
		gap: 10px;
		align-items: flex-start;
		margin: 0;
		padding: 8px 6px 8px 10px;
		border: none;
		background: none;
		text-align: start;
		cursor: pointer;
		color: var(--color-main-text);

		.material-design-icon { color: var(--cn-accent); margin-top: 2px; flex: none; }

		span { display: flex; flex-direction: column; min-width: 0; }
		strong { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
		small { color: var(--color-text-maxcontrast); font-size: 12px; }
	}

	&__panel {
		padding: 16px;
		display: flex;
		flex-direction: column;
		min-height: 0;
	}

	@media (max-width: 900px) {
		&__layout {
			grid-template-columns: 1fr;
			grid-template-rows: auto minmax(420px, 1fr);
			height: auto;
		}

		&__chats ul { max-height: 180px; }
	}
}
</style>
