<template>
	<div class="cn-page">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Import') }}</span>
				<h1>{{ tr('Bring in a recipe') }}</h1>
				<p>{{ tr('From a website, YouTube, Instagram, Facebook, plain text or a file. Nothing is saved before you review it.') }}</p>
			</div>
		</header>

		<div class="cn-import">
			<section class="cn-card cn-import__panel">
				<div class="cn-tabs" role="tablist">
					<button v-for="tab in tabs" :key="tab.id" role="tab" :aria-selected="mode === tab.id" class="cn-tabs__tab" :class="{ active: mode === tab.id }" @click="mode = tab.id">
						<component :is="tab.icon" :size="18" /> {{ tab.label }}
					</button>
				</div>

				<form class="cn-import__form" @submit.prevent="run">
					<template v-if="mode === 'url'">
						<NcTextField v-model="url" type="url" :label="tr('Link to the recipe')" placeholder="https://" />
						<p class="cn-muted cn-import__hint">{{ tr('Works with most recipe websites (schema.org), YouTube videos and public Instagram or Facebook posts.') }}</p>
					</template>
					<template v-else-if="mode === 'text'">
						<NcTextArea v-model="text" :label="tr('Paste the recipe text')" rows="12" resize="vertical" />
					</template>
					<template v-else>
						<label class="cn-drop" :class="{ over: dragOver }" @dragover.prevent="dragOver = true" @dragleave="dragOver = false" @drop.prevent="onDrop">
							<FileUpload :size="36" />
							<strong>{{ file ? file.name : tr('Drop a file here or click to choose') }}</strong>
							<span class="cn-muted">{{ tr('PDF, image (OCR), JSON, Markdown, HTML or text – including recipe.json files from the Nextcloud Cookbook app') }}</span>
							<input type="file" hidden accept=".pdf,.json,.md,.markdown,.txt,.html,.htm,image/*" @change="onPick">
						</label>
					</template>

					<NcCheckboxRadioSwitch v-model="useAi" type="switch">{{ tr('Improve result with AI (if configured)') }}</NcCheckboxRadioSwitch>

					<NcButton type="submit" variant="primary" :disabled="busy || !ready">
						<template #icon><NcLoadingIcon v-if="busy" :size="20" /><Magnify v-else :size="20" /></template>
						{{ busy ? tr('Reading recipe …') : tr('Preview') }}
					</NcButton>
				</form>
			</section>

			<section v-if="preview" class="cn-card cn-import__preview">
				<div class="cn-import__preview-head">
					<img v-if="mediaUrl(preview.recipe.imagePath)" :src="mediaUrl(preview.recipe.imagePath)!" alt="">
					<div>
						<span class="cn-eyebrow">{{ tr('Preview') }}</span>
						<h2>{{ preview.recipe.title || tr('Untitled recipe') }}</h2>
						<p class="cn-muted">
							{{ plural(preview.recipe.ingredients?.length ?? 0, '%n ingredient', '%n ingredients') }} ·
							{{ plural(preview.recipe.steps?.length ?? 0, '%n step', '%n steps') }} ·
							{{ formatMinutes((preview.recipe.prepTime ?? 0) + (preview.recipe.cookTime ?? 0) + (preview.recipe.restTime ?? 0)) }}
						</p>
					</div>
				</div>
				<NcNoteCard v-for="(w, i) in preview.warnings ?? []" :key="i" type="warning">{{ w }}</NcNoteCard>
				<NcNoteCard v-if="preview.duplicates?.length" type="info">
					{{ tr('Looks similar to:') }}
					<RouterLink v-for="d in preview.duplicates" :key="d.recipe.id" :to="{ name: 'recipe', params: { id: d.recipe.id } }" class="cn-dup">{{ d.recipe.title }}</RouterLink>
				</NcNoteCard>
				<div class="cn-import__cols">
					<ul>
						<li v-for="(ing, i) in preview.recipe.ingredients" :key="i"><b>{{ ing.quantity }} {{ unitLabel(ing.unit) }}</b> {{ ing.name }}</li>
					</ul>
					<ol>
						<li v-for="(step, i) in preview.recipe.steps" :key="i">{{ step.text }}</li>
					</ol>
				</div>
				<div class="cn-import__actions">
					<NcButton variant="secondary" @click="openEditor">
						<template #icon><Pencil :size="20" /></template>
						{{ tr('Review in editor') }}
					</NcButton>
					<NcButton variant="primary" :disabled="busy" @click="saveDirectly">
						<template #icon><Check :size="20" /></template>
						{{ tr('Save recipe') }}
					</NcButton>
				</div>
			</section>
		</div>
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import Check from 'vue-material-design-icons/Check.vue'
import FileUpload from 'vue-material-design-icons/FileUpload.vue'
import Link from 'vue-material-design-icons/Link.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import TextBox from 'vue-material-design-icons/TextBox.vue'
import { api, mediaUrl } from '../api'
import type { ImportPreview } from '../types'
import { storeImportDraft } from '../utils/draft'
import { formatMinutes, plural, tr, unitLabel } from '../utils/format'

const router = useRouter()
const route = useRoute()
const tabs = [
	{ id: 'url', label: tr('Link'), icon: Link },
	{ id: 'text', label: tr('Text'), icon: TextBox },
	{ id: 'file', label: tr('File'), icon: FileUpload },
] as const
const mode = ref<'url' | 'text' | 'file'>('url')
const url = ref('')
const text = ref('')
const file = ref<File | null>(null)
const dragOver = ref(false)
const useAi = ref(false)
const busy = ref(false)
const preview = ref<ImportPreview | null>(null)
const language = (document.documentElement.lang || 'en').slice(0, 2)

const ready = computed(() => mode.value === 'url' ? /^https?:\/\/\S+$/.test(url.value.trim()) : mode.value === 'text' ? text.value.trim().length > 10 : !!file.value)

const onPick = (e: Event) => { file.value = (e.target as HTMLInputElement).files?.[0] ?? null }
const onDrop = (e: DragEvent) => { dragOver.value = false; file.value = e.dataTransfer?.files?.[0] ?? null }

onMounted(() => {
	const linked = typeof route.query.url === 'string' ? route.query.url : ''
	if (/^https?:\/\/\S+$/.test(linked)) {
		mode.value = 'url'
		url.value = linked
		run()
	}
})

async function run() {
	busy.value = true
	preview.value = null
	try {
		if (mode.value === 'file' && file.value) {
			preview.value = await api.importFile(file.value, language, useAi.value)
		} else if (mode.value === 'url') {
			preview.value = await api.importPreview('url', { url: url.value.trim(), language }, useAi.value)
		} else {
			preview.value = await api.importPreview('text', { text: text.value, language }, useAi.value)
		}
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}

function openEditor() {
	if (!preview.value) return
	storeImportDraft(preview.value.recipe)
	router.push({ name: 'recipe-new' })
}

async function saveDirectly() {
	if (!preview.value) return
	busy.value = true
	try {
		const saved = await api.createRecipe({ ...preview.value.recipe, status: 'published' })
		showSuccess(tr('Recipe saved'))
		router.push({ name: 'recipe', params: { id: saved.id } })
	} catch (e) {
		showError((e as Error).message)
	} finally {
		busy.value = false
	}
}
</script>

<style scoped lang="scss">
.cn-import {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
	gap: 20px;
	align-items: start;

	@media (max-width: 480px) { grid-template-columns: 1fr; }

	&__panel, &__preview { padding: 20px; }
	&__form { display: flex; flex-direction: column; gap: 14px; margin-top: 16px; align-items: stretch; }
	&__hint { font-size: 13px; margin: 0; }

	&__preview-head {
		display: flex;
		gap: 16px;
		align-items: center;
		margin-bottom: 12px;

		img { width: 120px; aspect-ratio: 4 / 3; object-fit: cover; border-radius: var(--cn-radius-sm); }
		h2 { margin: 2px 0; font-size: 22px; font-weight: 800; }
	}

	&__cols {
		display: grid;
		grid-template-columns: 1fr 1.4fr;
		gap: 20px;
		max-height: 420px;
		overflow: auto;
		margin: 12px 0;

		li { padding: 4px 0; }
		ol { list-style: decimal; padding-inline-start: 20px; }
	}

	&__actions { display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
}

.cn-tabs {
	display: inline-flex;
	gap: 4px;
	padding: 4px;
	border-radius: 999px;
	background: var(--color-background-dark);

	&__tab {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		border: none;
		margin: 0;
		min-height: 0;
		padding: 8px 16px;
		border-radius: 999px;
		background: transparent;
		cursor: pointer;
		font-weight: 600;

		&.active { background: var(--color-main-background); box-shadow: var(--cn-shadow); color: var(--cn-accent); }
	}
}

.cn-drop {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 8px;
	padding: 32px 16px;
	text-align: center;
	border: 2px dashed var(--color-border-dark);
	border-radius: var(--cn-radius);
	cursor: pointer;
	color: var(--cn-accent);

	strong { color: var(--color-main-text); }
	&.over, &:hover { background: var(--cn-accent-soft); border-color: var(--cn-accent); }
}

.cn-dup { margin-inline-start: 6px; font-weight: 600; text-decoration: underline; }
</style>
