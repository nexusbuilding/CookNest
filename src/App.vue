<template>
	<NcContent app-name="cooknest">
		<NcAppNavigation :aria-label="tr('CookNest navigation')">
			<template #search>
				<NcAppNavigationSearch v-model="search" :label="tr('Search recipes …')" @keyup.enter="runSearch" />
			</template>
			<template #list>
				<div class="cn-nav-new">
					<NcButton variant="primary" wide :to="{ name: 'recipe-new' }">
						<template #icon><Plus :size="20" /></template>
						{{ tr('New recipe') }}
					</NcButton>
				</div>
				<NcAppNavigationItem :name="tr('Overview')" :to="{ name: 'home' }" :exact="true">
					<template #icon><Home :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="tr('All recipes')" :to="{ name: 'recipes' }">
					<template #icon><BookOpenPageVariant :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="tr('Favorites')" :to="{ name: 'favorites' }">
					<template #icon><Heart :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="tr('Kitchen assistant')" :to="{ name: 'assistant' }">
					<template #icon><CreationOutline :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="tr('Import')" :to="{ name: 'import' }">
					<template #icon><DownloadOutline :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationCaption :name="tr('Plan & shop')" />
				<NcAppNavigationItem :name="tr('Meal planner')" :to="{ name: 'planner' }">
					<template #icon><CalendarWeek :size="20" /></template>
				</NcAppNavigationItem>
				<NcAppNavigationItem :name="tr('Shopping lists')" :to="{ name: 'shopping' }">
					<template #icon><CartOutline :size="20" /></template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="app-navigation-entry__settings">
					<NcAppNavigationItem :name="tr('Settings')" :to="{ name: 'settings' }">
						<template #icon><Cog :size="20" /></template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>
		<NcAppContent>
			<RouterView v-slot="{ Component, route }">
				<component :is="Component" :key="route.fullPath" />
			</RouterView>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationCaption from '@nextcloud/vue/components/NcAppNavigationCaption'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppNavigationSearch from '@nextcloud/vue/components/NcAppNavigationSearch'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import BookOpenPageVariant from 'vue-material-design-icons/BookOpenPageVariant.vue'
import CalendarWeek from 'vue-material-design-icons/CalendarWeek.vue'
import CartOutline from 'vue-material-design-icons/CartOutline.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import CreationOutline from 'vue-material-design-icons/CreationOutline.vue'
import DownloadOutline from 'vue-material-design-icons/DownloadOutline.vue'
import Heart from 'vue-material-design-icons/Heart.vue'
import Home from 'vue-material-design-icons/Home.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import { tr } from './utils/format'

const router = useRouter()
const search = ref('')
const runSearch = () => router.push({ name: 'recipes', query: search.value ? { q: search.value } : {} })
</script>

<style scoped>
.cn-nav-new {
	padding: 6px 4px 12px;
}
</style>
