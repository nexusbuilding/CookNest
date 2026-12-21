export interface NamedEntity { id?: number, name: string, color?: string | null }

export interface IngredientAlternative { name: string, quantity?: string | null, unit?: string | null, notes?: string | null }

export interface Ingredient {
	id?: number
	name: string
	originalText?: string | null
	quantity?: string | null
	amount?: number | null
	unit?: string | null
	notes?: string | null
	optional?: boolean
	group?: string | null
	category?: string | null
	allergens?: string[]
	alternatives?: IngredientAlternative[]
}

export interface RecipeStep {
	id?: number
	text: string
	timerSeconds?: number | null
	temperature?: number | null
	temperatureUnit?: string | null
	notes?: string | null
}

export interface RecipeMedia { id?: number, kind: string, path: string, mime?: string | null, altText?: string | null }

export interface Recipe {
	id?: number
	title: string
	subtitle?: string | null
	description?: string | null
	language?: string
	author?: string | null
	sourceName?: string | null
	sourceUrl?: string | null
	status?: string
	visibility?: string
	favorite?: boolean
	servings: number
	yieldText?: string | null
	prepTime: number
	restTime: number
	cookTime: number
	totalTime?: number
	difficulty?: string | null
	cuisine?: string | null
	course?: string | null
	mealType?: string | null
	cookingMethod?: string | null
	season?: string | null
	calories?: number | null
	notes?: string | null
	imagePath?: string | null
	cookCount?: number
	lastCooked?: number | null
	createdAt?: number
	updatedAt?: number
	ingredients: Ingredient[]
	steps: RecipeStep[]
	tools: NamedEntity[]
	tags: NamedEntity[]
	categories: NamedEntity[]
	media?: RecipeMedia[]
}

export interface Meal { id: number, recipeId: number, recipeTitle: string, imagePath?: string | null, date: string, slot: string, servings: number, notes?: string | null }

export interface ShoppingItem { id: number, name: string, quantity?: string | null, unit?: string | null, category?: string | null, checked: boolean, notes?: string | null }
export interface ShoppingList { id: number, name: string, status: string, items?: ShoppingItem[], itemCount?: number, checkedCount?: number, createdAt: number, updatedAt: number }

export interface ImportPreview { recipe: Recipe, strategy?: string, warnings?: string[], duplicates?: Array<{ recipe: Recipe, score: number }> }

export interface DashboardStats {
	recipeCount: number
	favoriteCount: number
	cookCount: number
	averageTotalTime: number
	topTags: Array<{ name: string, count: number }>
	topCategories: Array<{ name: string, count: number }>
	topIngredients: Array<{ name: string, count: number }>
	recentRecipes: Recipe[]
}

export type Taxonomy = Record<string, NamedEntity[] | string[]>

export interface AssistantTurn { role: 'user' | 'assistant', text: string }
export interface WebRecipe { index: number, url: string, title: string, site: string, image: string | null, description: string, ingredients: string[], totalTime: number, servings: number }
export type GeneratedRecipe = Recipe & { missing?: string[] }
export interface ChatSummary { id: number, title: string, recipeId: number | null, createdAt: number, updatedAt: number }
export interface StoredChatMessage {
	id: number
	role: 'user' | 'assistant'
	text: string
	payload: Partial<Pick<AssistantAnswer, 'recommendations' | 'webRecommendations' | 'webSearched' | 'webError' | 'generatedRecipe'>> & { savedId?: number }
	createdAt: number
}
export interface AssistantAnswer {
	answer: string
	recommendations: Array<{ recipe: Recipe & { id: number }, reason: string }>
	webRecommendations?: Array<{ result: WebRecipe, reason: string }>
	webSearched?: boolean
	webError?: string | null
	generatedRecipe?: GeneratedRecipe | null
	chatId: number
	messageId: number
}
