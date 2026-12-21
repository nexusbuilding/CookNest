<template>
	<div class="cn-page cn-settings">
		<header class="cn-page-header">
			<div>
				<span class="cn-eyebrow">{{ tr('Settings') }}</span>
				<h1>{{ tr('Personal settings') }}</h1>
				<p>{{ tr('Everything here is optional. CookNest works without AI or OCR.') }}</p>
			</div>
			<NcButton variant="primary" :disabled="saving || !settings" @click="save">
				<template #icon><Check :size="20" /></template>
				{{ tr('Save') }}
			</NcButton>
		</header>

		<NcLoadingIcon v-if="!settings" :size="44" />
		<template v-else>
			<section class="cn-card cn-settings__panel">
				<h2>{{ tr('General') }}</h2>
				<NcSelect v-model="measurement" :options="measurementOptions" :input-label="tr('Measurement system')" :clearable="false" />
				<NcTextField v-model="settings.attachmentsFolder as string" :label="tr('Folder for photos in your Files')" />
			</section>

			<section class="cn-card cn-settings__panel">
				<h2>{{ tr('AI assistance') }}</h2>
				<p class="cn-muted">{{ tr('Used to improve imports and to suggest meal plans. Recipe data is only sent to the provider you choose.') }}</p>
				<NcSelect v-model="aiProvider" :options="aiOptions" :input-label="tr('Provider')" :clearable="false" />
				<template v-if="settings.aiProvider !== 'disabled' && settings.aiProvider !== 'nextcloud'">
					<NcTextField v-model="settings.aiEndpoint as string" :label="tr('Endpoint URL (optional)')" />
					<NcTextField v-model="settings.aiModel as string" :label="tr('Model')" />
					<NcPasswordField v-model="aiKey" :label="settings.hasAiApiKey ? tr('API key (saved – leave empty to keep)') : tr('API key')" />
				</template>
				<template v-if="settings.aiProvider !== 'disabled'">
					<NcTextField v-model="aiTimeout" type="number" min="10" max="900" :label="tr('Maximum waiting time for an answer (seconds)')" />
					<p v-if="settings.aiProvider === 'ollama'" class="cn-muted">{{ tr('Ollama: use the address of the Ollama server, e.g. http://192.168.1.20:11434. If the server is in your local network, an administrator must allow local addresses once: occ config:system:set allow_local_remote_servers --value=true --type=boolean') }}</p>
				</template>
			</section>

			<section class="cn-card cn-settings__panel">
				<h2>{{ tr('Web search for the kitchen assistant') }}</h2>
				<p class="cn-muted">{{ tr('Lets the assistant look for recipes on the internet, for example for the ingredients you still have. Only the search words are sent to the search service.') }}</p>
				<NcSelect v-model="webProvider" :options="webOptions" :input-label="tr('Search service')" :clearable="false" />
				<template v-if="settings.webSearchProvider === 'searxng'">
					<NcTextField v-model="settings.webSearchEndpoint as string" :label="tr('SearXNG address')" placeholder="https://search.example.org" />
					<p class="cn-muted">{{ tr('Your own SearXNG instance. The JSON output format must be enabled in its settings.yml (search → formats: html, json).') }}</p>
				</template>
				<template v-if="settings.webSearchProvider === 'brave'">
					<NcPasswordField v-model="webKey" :label="settings.hasWebSearchApiKey ? tr('API key (saved – leave empty to keep)') : tr('Brave Search API key')" />
					<p class="cn-muted">{{ tr('Get a key at api-dashboard.search.brave.com. The free plan is enough for personal use.') }}</p>
				</template>
			</section>

			<section class="cn-card cn-settings__panel">
				<h2>{{ tr('Text recognition (OCR)') }}</h2>
				<p class="cn-muted">{{ tr('Reads recipes from photos and scanned PDFs. Local mode needs tesseract and pdftotext on the server.') }}</p>
				<NcSelect v-model="ocrProvider" :options="ocrOptions" :input-label="tr('Provider')" :clearable="false" />
				<template v-if="settings.ocrProvider === 'local'">
					<NcTextField v-model="settings.ocrLanguage as string" :label="tr('Languages (e.g. deu+eng)')" />
					<NcTextField v-model="settings.tesseractPath as string" :label="tr('tesseract command')" />
					<NcTextField v-model="settings.pdfToTextPath as string" :label="tr('pdftotext command')" />
				</template>
				<template v-if="settings.ocrProvider === 'external'">
					<NcTextField v-model="settings.ocrEndpoint as string" :label="tr('Endpoint URL')" />
					<NcPasswordField v-model="ocrKey" :label="settings.hasOcrApiKey ? tr('API key (saved – leave empty to keep)') : tr('API key')" />
				</template>
			</section>

			<section class="cn-card cn-settings__panel">
				<h2>{{ tr('Mobile apps & API') }}</h2>
				<p class="cn-muted">{{ tr('Native apps connect via the CookNest API. Create an app password under Personal settings → Security and use it together with this address:') }}</p>
				<code class="cn-settings__code">{{ apiBase }}</code>
			</section>
		</template>
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateOcsUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import Check from 'vue-material-design-icons/Check.vue'
import { api } from '../api'
import { tr } from '../utils/format'

type Option = { id: string, label: string }
const settings = ref<Record<string, unknown> | null>(null)
const saving = ref(false)
const aiKey = ref('')
const ocrKey = ref('')
const webKey = ref('')
const apiBase = window.location.origin + generateOcsUrl('/apps/cooknest/api/v1')

const measurementOptions: Option[] = [{ id: 'metric', label: tr('Metric (g, ml)') }, { id: 'imperial', label: tr('Imperial (oz, cups)') }]
const aiOptions: Option[] = [
	{ id: 'disabled', label: tr('Off') },
	{ id: 'nextcloud', label: tr('Nextcloud Assistant') },
	{ id: 'openai', label: 'OpenAI' },
	{ id: 'anthropic', label: 'Anthropic (Claude)' },
	{ id: 'gemini', label: 'Google Gemini' },
	{ id: 'mistral', label: 'Mistral' },
	{ id: 'openrouter', label: 'OpenRouter' },
	{ id: 'ollama', label: 'Ollama' },
	{ id: 'localai', label: 'LocalAI' },
	{ id: 'custom', label: tr('Other OpenAI-compatible') },
]
const webOptions: Option[] = [{ id: 'disabled', label: tr('Off') }, { id: 'searxng', label: tr('SearXNG (self-hosted)') }, { id: 'brave', label: 'Brave Search API' }]
const ocrOptions: Option[] = [{ id: 'disabled', label: tr('Off') }, { id: 'local', label: tr('Local (tesseract / pdftotext)') }, { id: 'external', label: tr('External service') }]

const bind = (key: string, options: Option[]) => computed({
	get: () => options.find(o => o.id === settings.value?.[key]) ?? options[0],
	set: (o: Option) => { if (settings.value) settings.value[key] = o.id },
})
const measurement = bind('measurementSystem', measurementOptions)
const aiProvider = bind('aiProvider', aiOptions)
const ocrProvider = bind('ocrProvider', ocrOptions)
const aiTimeout = computed({
	get: () => String(settings.value?.aiTimeout ?? 90),
	set: (v: string) => { if (settings.value) settings.value.aiTimeout = Math.max(10, Math.min(900, Number(v) || 90)) },
})
const webProvider = bind('webSearchProvider', webOptions)

async function save() {
	if (!settings.value) return
	saving.value = true
	const payload: Record<string, unknown> = { ...settings.value }
	for (const key of Object.keys(payload)) if (key.startsWith('has')) delete payload[key]
	if (aiKey.value) payload.aiApiKey = aiKey.value
	if (ocrKey.value) payload.ocrApiKey = ocrKey.value
	if (webKey.value) payload.webSearchApiKey = webKey.value
	try {
		settings.value = (await api.saveSettings(payload)).settings
		aiKey.value = ocrKey.value = webKey.value = ''
		showSuccess(tr('Settings saved'))
	} catch (e) {
		showError((e as Error).message)
	} finally {
		saving.value = false
	}
}

onMounted(async () => {
	settings.value = (await api.settings()).settings
})
</script>

<style scoped lang="scss">
.cn-settings {
	max-width: 820px;

	&__panel {
		padding: 20px;
		margin-bottom: 18px;
		display: flex;
		flex-direction: column;
		gap: 12px;

		h2 { font-size: 18px; font-weight: 800; margin: 0; }
		p { margin: 0; }
	}

	&__code {
		display: block;
		padding: 10px 14px;
		border-radius: var(--cn-radius-sm);
		background: var(--color-background-dark);
		user-select: all;
		word-break: break-all;
	}
}
</style>
