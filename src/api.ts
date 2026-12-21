import axios from '@nextcloud/axios'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import { tr } from './utils/format'
import type { AssistantAnswer, AssistantTurn, ChatSummary, StoredChatMessage, DashboardStats, ImportPreview, Meal, Recipe, ShoppingItem, ShoppingList, Taxonomy } from './types'

/** All JSON endpoints live under the versioned OCS API that mobile clients use as well. */
const base = generateOcsUrl('/apps/cooknest/api/v1')

type OcsEnvelope<T> = { ocs: { meta: unknown, data: T } }

export class ApiError extends Error {
	constructor(message: string, public status: number, public errors: Record<string, string> = {}) {
		super(message)
	}
}

function fallbackMessage(status: number): string {
	if (status === 0) return tr('No connection to your Nextcloud. Check your network connection and try again.')
	if (status === 502 || status === 503 || status === 504) return tr('The server took too long to answer (HTTP {status}). Slow local AI models may need a longer PHP and web server timeout.', { status })
	if (status === 401) return tr('You are no longer logged in. Please reload the page.')
	if (status === 413) return tr('The upload is too large for the server.')
	return tr('The request failed (HTTP {status}). Details are in the Nextcloud log.', { status })
}

async function call<T>(method: 'get' | 'post' | 'put' | 'delete', path: string, data?: unknown, params?: Record<string, unknown>): Promise<T> {
	try {
		const response = await axios.request<OcsEnvelope<T>>({
			method,
			url: base + path,
			data,
			params,
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		})
		return response.data.ocs.data
	} catch (error: unknown) {
		const res = (error as { response?: { status: number, data?: OcsEnvelope<{ error?: string, errors?: Record<string, string> }> } }).response
		const payload = res?.data?.ocs?.data
		throw new ApiError(payload?.error ?? fallbackMessage(res?.status ?? 0), res?.status ?? 0, payload?.errors ?? {})
	}
}

export const mediaUrl = (imagePath?: string | null): string | null => {
	if (!imagePath) return null
	const match = /^media:(\d+)$/.exec(imagePath)
	if (match) return generateUrl('/apps/cooknest/media/{id}', { id: match[1] })
	return /^https?:\/\//i.test(imagePath) ? imagePath : null
}

export const exportUrl = (id: number, format: string): string => generateUrl('/apps/cooknest/recipes/{id}/export/{format}', { id, format })

export const api = {
	stats: () => call<DashboardStats>('get', '/stats'),

	recipes: (params: Record<string, unknown> = {}) => call<{ recipes: Recipe[] }>('get', '/recipes', undefined, params).then(r => r.recipes),
	recipe: (id: number) => call<{ recipe: Recipe }>('get', `/recipes/${id}`).then(r => r.recipe),
	createRecipe: (recipe: Recipe) => call<{ recipe: Recipe }>('post', '/recipes', { recipe }).then(r => r.recipe),
	updateRecipe: (id: number, recipe: Partial<Recipe>) => call<{ recipe: Recipe }>('put', `/recipes/${id}`, { recipe }).then(r => r.recipe),
	deleteRecipe: (id: number) => call('delete', `/recipes/${id}`),
	setFavorite: (id: number, favorite: boolean) => call('post', `/recipes/${id}/favorite`, { favorite }),
	markCooked: (id: number) => call('post', `/recipes/${id}/cooked`),
	uploadMedia: (id: number, file: File, kind = 'image') => {
		const form = new FormData()
		form.append('file', file)
		form.append('kind', kind)
		return call<{ media: unknown }>('post', `/recipes/${id}/media`, form)
	},

	taxonomy: () => call<Taxonomy>('get', '/taxonomy'),

	importPreview: (kind: string, payload: Record<string, unknown>, useAi = false) => call<ImportPreview>('post', '/import/preview', { kind, payload, useAi }),
	importFile: (file: File, language: string, useAi = false) => {
		const form = new FormData()
		form.append('file', file)
		form.append('language', language)
		form.append('useAi', useAi ? '1' : '0')
		return call<ImportPreview>('post', '/import/file', form)
	},

	meals: (from: string, to: string) => call<{ meals: Meal[] }>('get', '/planner', undefined, { from, to }).then(r => r.meals),
	createMeal: (meal: Partial<Meal>) => call<{ meal: Meal }>('post', '/planner', { meal }).then(r => r.meal),
	updateMeal: (id: number, meal: Partial<Meal>) => call<{ meal: Meal }>('put', `/planner/${id}`, { meal }).then(r => r.meal),
	deleteMeal: (id: number) => call('delete', `/planner/${id}`),

	shoppingLists: () => call<{ lists: ShoppingList[] }>('get', '/shopping').then(r => r.lists),
	shoppingList: (id: number) => call<{ list: ShoppingList }>('get', `/shopping/${id}`).then(r => r.list),
	createShoppingList: (name: string, recipes: Array<{ recipeId: number, servings: number }> = []) => call<{ list: ShoppingList }>('post', '/shopping', { name, recipes }).then(r => r.list),
	addRecipesToList: (id: number, recipes: Array<{ recipeId: number, servings: number }>) => call<{ list: ShoppingList }>('post', `/shopping/${id}/recipes`, { recipes }).then(r => r.list),
	addShoppingItem: (id: number, item: Partial<ShoppingItem>) => call<{ item: ShoppingItem }>('post', `/shopping/${id}/items`, { item }).then(r => r.item),
	updateShoppingItem: (listId: number, itemId: number, item: Partial<ShoppingItem>) => call<{ item: ShoppingItem }>('put', `/shopping/${listId}/items/${itemId}`, { item }).then(r => r.item),
	deleteShoppingList: (id: number) => call('delete', `/shopping/${id}`),

	assistant: (question: string, history: AssistantTurn[] = [], recipeId?: number, options: { web?: boolean, create?: boolean, chatId?: number | null } = {}) => call<{ response: AssistantAnswer }>('post', '/assistant/chat', {
		question,
		history,
		recipeId,
		web: options.web ?? false,
		create: options.create ?? false,
		chatId: options.chatId ?? undefined,
		language: (document.documentElement.lang || 'de').slice(0, 2),
	}).then(r => r.response),

	chats: (recipeId?: number) => call<{ chats: ChatSummary[] }>('get', '/assistant/chats', undefined, recipeId ? { recipeId } : undefined).then(r => r.chats),
	chat: (id: number) => call<{ chat: ChatSummary & { messages: StoredChatMessage[] } }>('get', `/assistant/chats/${id}`).then(r => r.chat),
	renameChat: (id: number, title: string) => call<{ chat: ChatSummary }>('put', `/assistant/chats/${id}`, { title }).then(r => r.chat),
	deleteChat: (id: number) => call('delete', `/assistant/chats/${id}`),
	markChatRecipeSaved: (chatId: number, messageId: number, recipeId: number) => call('post', `/assistant/chats/${chatId}/messages/${messageId}/saved`, { recipeId }),
	assistantCapabilities: () => call<{ capabilities: { webSearch: boolean } }>('get', '/assistant/capabilities').then(r => r.capabilities),

	testAi: () => call<{ test: { provider: string, model: string, seconds: number, answer: string } }>('post', '/settings/test-ai', { language: (document.documentElement.lang || 'de').slice(0, 2) }).then(r => r.test),
	testWebSearch: () => call<{ test: { provider: string, seconds: number, results: number, recipes: number, example: string | null } }>('post', '/settings/test-web-search', { language: (document.documentElement.lang || 'de').slice(0, 2) }).then(r => r.test),

	settings: () => call<{ settings: Record<string, unknown> }>('get', '/settings'),
	saveSettings: (settings: Record<string, unknown>) => call<{ settings: Record<string, unknown> }>('put', '/settings', { settings }),
}
