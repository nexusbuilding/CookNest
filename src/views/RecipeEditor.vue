<template>
	<div class="cn-page cn-editor">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ id ? tr('Edit recipe') : tr('New recipe') }}</span>
				<h1>{{ form.title || tr('Untitled recipe') }}</h1>
			</div>
			<div class="cn-editor__top-actions">
				<NcButton variant="tertiary" @click="cancel">{{ tr('Cancel') }}</NcButton>
				<NcButton variant="primary" :disabled="saving || !form.title.trim()" @click="save">
					<template #icon><NcLoadingIcon v-if="saving" :size="20" /><Check v-else :size="20" /></template>
					{{ tr('Save') }}
				</NcButton>
			</div>
		</header>

		<NcNoteCard v-if="importNotice" type="info">{{ importNotice }}</NcNoteCard>
		<NcLoadingIcon v-if="loading" :size="44" />
		<form v-else class="cn-editor__grid" @submit.prevent="save">
			<section class="cn-card cn-editor__panel">
				<h2>{{ tr('Basics') }}</h2>
				<NcTextField v-model="form.title" :label="tr('Title')" required />
				<NcTextField v-model="subtitle" :label="tr('Subtitle')" />
				<NcTextArea v-model="description" :label="tr('Short description')" resize="vertical" />
				<div class="cn-editor__image">
					<div class="cn-editor__preview">
						<img v-if="previewUrl" :src="previewUrl" alt="">
						<div v-else class="cn-placeholder-image"><ImagePlus :size="36" /></div>
					</div>
					<div class="cn-editor__image-actions">
						<NcButton variant="secondary" @click="fileInput?.click()">
							<template #icon><Upload :size="20" /></template>
							{{ tr('Upload photo') }}
						</NcButton>
						<input ref="fileInput" type="file" accept="image/*" hidden @change="pickFile">
						<NcTextField v-model="imageUrl" :label="tr('… or image URL')" />
					</div>
				</div>
			</section>

			<section class="cn-card cn-editor__panel">
				<h2>{{ tr('Time & servings') }}</h2>
				<div class="cn-editor__row">
					<NcTextField v-model="servings" type="number" min="1" :label="tr('Servings')" />
					<NcTextField v-model="prep" type="number" min="0" :label="tr('Prep (min)')" />
					<NcTextField v-model="cook" type="number" min="0" :label="tr('Cook (min)')" />
					<NcTextField v-model="rest" type="number" min="0" :label="tr('Rest (min)')" />
				</div>
				<div class="cn-editor__row">
					<NcTextField v-model="cuisine" :label="tr('Cuisine')" />
					<NcTextField v-model="calories" type="number" min="0" :label="tr('Calories per serving')" />
				</div>
				<div class="cn-editor__difficulty" role="radiogroup" :aria-label="tr('Difficulty')">
					<span class="cn-muted">{{ tr('Difficulty') }}</span>
					<button v-for="d in difficulties" :key="d.id" type="button" class="cn-chip" :class="{ active: form.difficulty === d.id }" @click="form.difficulty = form.difficulty === d.id ? null : d.id">{{ d.label }}</button>
				</div>
				<h2>{{ tr('Organisation') }}</h2>
				<NcSelect v-model="categories" :options="taxonomy.categories" multiple taggable push-tags :input-label="tr('Categories')" :placeholder="tr('e.g. Pasta, Dessert')" />
				<NcSelect v-model="tags" :options="taxonomy.tags" multiple taggable push-tags :input-label="tr('Tags')" :placeholder="tr('e.g. vegetarian, quick')" />
				<NcSelect v-model="tools" :options="taxonomy.tools" multiple taggable push-tags :input-label="tr('Equipment')" :placeholder="tr('e.g. Oven, Blender')" />
			</section>

			<section class="cn-card cn-editor__panel cn-editor__wide">
				<h2>
					{{ tr('Ingredients') }}
					<NcButton variant="tertiary" @click="showPaste = !showPaste">{{ tr('Paste as text') }}</NcButton>
				</h2>
				<div v-if="showPaste" class="cn-editor__paste">
					<NcTextArea v-model="pasteText" :label="tr('One ingredient per line, e.g. “200 g flour”')" resize="vertical" rows="6" />
					<NcButton variant="secondary" @click="applyPaste">{{ tr('Add ingredients') }}</NcButton>
				</div>
				<ul class="cn-editor__list">
					<li v-for="(ing, i) in form.ingredients" :key="i" class="cn-editor__ingredient">
						<NcTextField v-model="ing.quantity as string" :label="tr('Qty')" />
						<NcTextField v-model="ing.unit as string" :label="tr('Unit')" />
						<NcTextField v-model="ing.name" :label="tr('Ingredient')" />
						<NcTextField v-model="ing.notes as string" :label="tr('Note')" />
						<div class="cn-editor__row-actions">
							<NcButton variant="tertiary" :aria-label="tr('Move up')" :disabled="i === 0" @click="move(form.ingredients, i, -1)"><template #icon><ChevronUp :size="20" /></template></NcButton>
							<NcButton variant="tertiary" :aria-label="tr('Remove')" @click="form.ingredients.splice(i, 1)"><template #icon><Close :size="20" /></template></NcButton>
						</div>
					</li>
				</ul>
				<NcButton variant="secondary" @click="form.ingredients.push({ name: '', quantity: '', unit: '', notes: '' })">
					<template #icon><Plus :size="20" /></template>
					{{ tr('Add ingredient') }}
				</NcButton>
			</section>

			<section class="cn-card cn-editor__panel cn-editor__wide">
				<h2>{{ tr('Preparation') }}</h2>
				<ol class="cn-editor__list">
					<li v-for="(step, i) in form.steps" :key="i" class="cn-editor__step">
						<span class="cn-editor__num">{{ i + 1 }}</span>
						<NcTextArea v-model="step.text" :label="tr('Step {n}', { n: i + 1 })" resize="vertical" />
						<div class="cn-editor__step-meta">
							<NcTextField :model-value="step.timerSeconds ? String(Math.round(step.timerSeconds / 60)) : ''" type="number" min="0" :label="tr('Timer (min)')" @update:model-value="v => step.timerSeconds = Number(v) > 0 ? Number(v) * 60 : null" />
							<NcTextField :model-value="step.temperature != null ? String(step.temperature) : ''" type="number" :label="tr('Temp. (°C)')" @update:model-value="v => step.temperature = v === '' ? null : Number(v)" />
							<NcButton variant="tertiary" :aria-label="tr('Move up')" :disabled="i === 0" @click="move(form.steps, i, -1)"><template #icon><ChevronUp :size="20" /></template></NcButton>
							<NcButton variant="tertiary" :aria-label="tr('Remove')" @click="form.steps.splice(i, 1)"><template #icon><Close :size="20" /></template></NcButton>
						</div>
					</li>
				</ol>
				<NcButton variant="secondary" @click="form.steps.push({ text: '' })">
					<template #icon><Plus :size="20" /></template>
					{{ tr('Add step') }}
				</NcButton>
			</section>

			<section class="cn-card cn-editor__panel cn-editor__wide">
				<h2>{{ tr('Notes & source') }}</h2>
				<NcTextArea v-model="notes" :label="tr('Notes, tips, variations')" resize="vertical" />
				<div class="cn-editor__row">
					<NcTextField v-model="sourceName" :label="tr('Source name')" />
					<NcTextField v-model="sourceUrl" type="url" :label="tr('Source URL')" />
				</div>
			</section>
		</form>
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import Check from 'vue-material-design-icons/Check.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import Close from 'vue-material-design-icons/Close.vue'
import ImagePlus from 'vue-material-design-icons/ImagePlus.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import { api, ApiError, mediaUrl } from '../api'
import type { NamedEntity, Recipe } from '../types'
import { tr } from '../utils/format'
import { parseIngredientLine, takeImportDraft } from '../utils/draft'

const props = defineProps<{ id?: number }>()
const router = useRouter()

const emptyRecipe = (): Recipe => ({ title: '', servings: 4, prepTime: 0, cookTime: 0, restTime: 0, ingredients: [{ name: '', quantity: '', unit: '', notes: '' }], steps: [{ text: '' }], tools: [], tags: [], categories: [], language: document.documentElement.lang || 'en', status: 'published' })

const form = reactive<Recipe>(emptyRecipe())
const loading = ref(!!props.id)
const saving = ref(false)
const importNotice = ref('')
const showPaste = ref(false)
const pasteText = ref('')
const fileInput = ref<HTMLInputElement | null>(null)
const pendingFile = ref<File | null>(null)
const localPreview = ref('')
const taxonomy = reactive<{ categories: string[], tags: string[], tools: string[] }>({ categories: [], tags: [], tools: [] })
const difficulties = [{ id: '2', label: tr('Easy') }, { id: '3', label: tr('Medium') }, { id: '4', label: tr('Hard') }]

// Text-field proxies for nullable / numeric fields.
const str = (key: keyof Recipe) => computed({ get: () => (form[key] as string | null) ?? '', set: (v: string) => { (form as Record<string, unknown>)[key] = v } })
const num = (key: keyof Recipe) => computed({ get: () => String(form[key] ?? ''), set: (v: string) => { (form as Record<string, unknown>)[key] = v === '' ? null : Number(v) } })
const subtitle = str('subtitle')
const description = str('description')
const cuisine = str('cuisine')
const notes = str('notes')
const sourceName = str('sourceName')
const sourceUrl = str('sourceUrl')
const servings = num('servings')
const prep = num('prepTime')
const cook = num('cookTime')
const rest = num('restTime')
const calories = num('calories')
const imageUrl = computed({
	get: () => (/^https?:\/\//.test(form.imagePath ?? '') ? form.imagePath! : ''),
	set: (v: string) => { form.imagePath = v || null },
})
const names = (key: 'categories' | 'tags' | 'tools') => computed({
	get: () => form[key].map(e => e.name),
	set: (v: string[]) => { form[key] = v.map(name => ({ name })) },
})
const categories = names('categories')
const tags = names('tags')
const tools = names('tools')
const previewUrl = computed(() => localPreview.value || mediaUrl(form.imagePath))

/** Text fields need strings, the API may return null. */
function normalize() {
	form.ingredients = (form.ingredients ?? []).map(i => ({ ...i, name: i.name ?? '', quantity: i.quantity ?? '', unit: i.unit ?? '', notes: i.notes ?? '' }))
	form.steps = (form.steps ?? []).map(s => ({ ...s, text: s.text ?? '' }))
	for (const key of ['tags', 'categories', 'tools'] as const) form[key] = form[key] ?? []
}

function move<T>(list: T[], index: number, delta: number) {
	const [item] = list.splice(index, 1)
	list.splice(index + delta, 0, item)
}

function applyPaste() {
	const parsed = pasteText.value.split('\n').map(l => l.trim()).filter(Boolean).map(parseIngredientLine)
	form.ingredients = [...form.ingredients.filter(i => i.name.trim()), ...parsed]
	pasteText.value = ''
	showPaste.value = false
}

function pickFile(e: Event) {
	const file = (e.target as HTMLInputElement).files?.[0]
	if (!file) return
	pendingFile.value = file
	localPreview.value = URL.createObjectURL(file)
}

function cancel() {
	props.id ? router.push({ name: 'recipe', params: { id: props.id } }) : router.push({ name: 'recipes' })
}

async function save() {
	if (!form.title.trim()) return
	saving.value = true
	const payload: Recipe = {
		...form,
		ingredients: form.ingredients.filter(i => i.name.trim()).map(i => ({ ...i, amount: undefined })),
		steps: form.steps.filter(s => s.text.trim()),
	}
	try {
		const saved = props.id ? await api.updateRecipe(props.id, payload) : await api.createRecipe(payload)
		if (pendingFile.value && saved.id) {
			await api.uploadMedia(saved.id, pendingFile.value, 'image')
		}
		showSuccess(tr('Recipe saved'))
		router.push({ name: 'recipe', params: { id: saved.id } })
	} catch (e) {
		const err = e as ApiError
		showError(Object.values(err.errors ?? {}).join(' ') || err.message)
	} finally {
		saving.value = false
	}
}

onMounted(async () => {
	api.taxonomy().then(t => {
		for (const key of ['categories', 'tags', 'tools'] as const) {
			taxonomy[key] = ((t[key] ?? []) as Array<NamedEntity | string>).map(e => typeof e === 'string' ? e : e.name)
		}
	}).catch(() => {})
	if (props.id) {
		try {
			Object.assign(form, await api.recipe(props.id))
			normalize()
			if (form.ingredients.length === 0) form.ingredients.push({ name: '' })
			if (form.steps.length === 0) form.steps.push({ text: '' })
		} finally {
			loading.value = false
		}
		return
	}
	const draft = takeImportDraft()
	if (draft) {
		Object.assign(form, emptyRecipe(), draft)
		normalize()
		importNotice.value = tr('Imported draft – check everything, then save.')
	}
})
</script>

<style scoped lang="scss">
.cn-editor {
	&__top-actions { display: flex; gap: 8px; }

	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
		gap: 20px;

		@media (max-width: 480px) { grid-template-columns: 1fr; }
	}

	&__wide { grid-column: 1 / -1; }

	&__panel {
		padding: 20px;
		display: flex;
		flex-direction: column;
		gap: 12px;

		h2 { font-size: 18px; font-weight: 800; margin: 4px 0; display: flex; justify-content: space-between; align-items: center; }
	}

	&__row {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
		gap: 12px;
		align-items: end;
	}

	&__difficulty { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }

	&__image { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
	&__image-actions { flex: 1; display: flex; flex-direction: column; gap: 10px; min-width: 200px; }

	&__preview {
		width: 140px;
		aspect-ratio: 4 / 3;
		border-radius: var(--cn-radius-sm);
		overflow: hidden;

		img, .cn-placeholder-image { width: 100%; height: 100%; object-fit: cover; }
	}

	&__paste { display: flex; flex-direction: column; gap: 8px; align-items: flex-start; }

	&__list { display: flex; flex-direction: column; gap: 10px; }

	&__ingredient {
		display: grid;
		grid-template-columns: 90px 100px 2fr 1.4fr auto;
		gap: 8px;
		align-items: end;

		@media (max-width: 760px) { grid-template-columns: 1fr 1fr; }
	}

	&__row-actions { display: flex; }

	&__step {
		display: grid;
		grid-template-columns: 36px 1fr;
		gap: 4px 12px;
	}

	&__num {
		width: 32px; height: 32px; margin-top: 10px; border-radius: 50%;
		display: grid; place-items: center;
		background: var(--cn-accent-soft); color: var(--cn-accent); font-weight: 800;
	}

	&__step-meta {
		grid-column: 2;
		display: flex;
		gap: 8px;
		align-items: end;
		flex-wrap: wrap;

		> :deep(.input-field) { max-width: 150px; }
	}
}
</style>
