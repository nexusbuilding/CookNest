import { createRouter, createWebHashHistory } from 'vue-router'

export default createRouter({
	history: createWebHashHistory(),
	scrollBehavior: () => ({ top: 0 }),
	routes: [
		{ path: '/', name: 'home', component: () => import('./views/Dashboard.vue') },
		{ path: '/recipes', name: 'recipes', component: () => import('./views/RecipeList.vue') },
		{ path: '/favorites', name: 'favorites', component: () => import('./views/RecipeList.vue'), props: { favoritesOnly: true } },
		{ path: '/recipes/new', name: 'recipe-new', component: () => import('./views/RecipeEditor.vue') },
		{ path: '/recipes/:id(\\d+)', name: 'recipe', component: () => import('./views/RecipeDetail.vue'), props: r => ({ id: Number(r.params.id) }) },
		{ path: '/recipes/:id(\\d+)/edit', name: 'recipe-edit', component: () => import('./views/RecipeEditor.vue'), props: r => ({ id: Number(r.params.id) }) },
		{ path: '/recipes/:id(\\d+)/cook', name: 'cook', component: () => import('./views/CookMode.vue'), props: r => ({ id: Number(r.params.id) }) },
		{ path: '/import', name: 'import', component: () => import('./views/ImportView.vue') },
		{ path: '/assistant', name: 'assistant', component: () => import('./views/AssistantView.vue') },
		{ path: '/planner', name: 'planner', component: () => import('./views/PlannerView.vue') },
		{ path: '/shopping', name: 'shopping', component: () => import('./views/ShoppingView.vue') },
		{ path: '/shopping/:id(\\d+)', name: 'shopping-list', component: () => import('./views/ShoppingView.vue'), props: r => ({ id: Number(r.params.id) }) },
		{ path: '/settings', name: 'settings', component: () => import('./views/SettingsView.vue') },
		{ path: '/:pathMatch(.*)*', redirect: '/' },
	],
})
