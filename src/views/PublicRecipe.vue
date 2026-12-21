<template>
	<div class="cn-page cn-public">
		<form v-if="needsPassword" class="cn-card cn-public__password" @submit.prevent="load">
			<h1>{{ tr('This recipe is protected') }}</h1>
			<NcPasswordField v-model="password" :label="tr('Password')" />
			<NcButton type="submit" variant="primary">{{ tr('Open recipe') }}</NcButton>
			<p v-if="error" class="cn-public__error">{{ error }}</p>
		</form>
		<p v-else-if="error" class="cn-public__error">{{ error }}</p>
		<article v-else-if="recipe" class="cn-public__recipe">
			<img v-if="recipe.imagePath" :src="recipe.imagePath" :alt="recipe.title" class="cn-public__image">
			<span class="cn-eyebrow">CookNest</span>
			<h1>{{ recipe.title }}</h1>
			<p v-if="recipe.description">{{ recipe.description }}</p>
			<p class="cn-muted">{{ plural(recipe.servings, '%n serving', '%n servings') }} · {{ formatMinutes(recipe.totalTime) }}</p>
			<div class="cn-public__cols">
				<section>
					<h2>{{ tr('Ingredients') }}</h2>
					<ul><li v-for="(ing, i) in recipe.ingredients" :key="i"><b>{{ ing.quantity }} {{ unitLabel(ing.unit) }}</b> {{ ing.name }}</li></ul>
				</section>
				<section>
					<h2>{{ tr('Preparation') }}</h2>
					<ol><li v-for="(step, i) in recipe.steps" :key="i">{{ step.text }}</li></ol>
				</section>
			</div>
		</article>
		<NcLoadingIcon v-else :size="44" />
	</div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import type { Recipe } from '../types'
import { formatMinutes, plural, tr, unitLabel } from '../utils/format'

const props = defineProps<{ token: string }>()
const recipe = ref<Recipe | null>(null)
const needsPassword = ref(false)
const password = ref('')
const error = ref('')

async function load() {
	error.value = ''
	try {
		const { data } = await axios.post(generateUrl('/apps/cooknest/public/{token}/data', { token: props.token }), { password: password.value })
		recipe.value = data.recipe
		needsPassword.value = false
	} catch (e) {
		const status = (e as { response?: { status: number, data?: { error?: string } } }).response
		if (status?.status === 403) {
			needsPassword.value = true
			if (password.value) error.value = tr('Wrong password')
		} else {
			error.value = status?.data?.error ?? tr('The recipe could not be loaded')
		}
	}
}

onMounted(load)
</script>

<style scoped lang="scss">
.cn-public {
	max-width: 960px;

	&__password { max-width: 420px; margin: 10vh auto; padding: 24px; display: flex; flex-direction: column; gap: 12px; h1 { font-size: 22px; font-weight: 800; } }
	&__error { color: var(--color-error); }
	&__image { width: 100%; max-height: 420px; object-fit: cover; border-radius: var(--cn-radius); margin-bottom: 20px; }
	&__recipe h1 { font-size: 38px; font-weight: 800; margin: 4px 0 10px; }
	&__cols { display: grid; grid-template-columns: 1fr 1.5fr; gap: 32px; margin-top: 24px; @media (max-width: 700px) { grid-template-columns: 1fr; } }
	h2 { font-size: 20px; font-weight: 800; margin-bottom: 8px; }
	li { padding: 6px 0; border-bottom: 1px dashed var(--color-border); }
	ol { list-style: decimal; padding-inline-start: 20px; }
}
</style>
