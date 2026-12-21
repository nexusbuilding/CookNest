import type { Ingredient, Recipe } from '../types'

const KEY = 'cooknest:import-draft'

export function storeImportDraft(recipe: Recipe): void {
	sessionStorage.setItem(KEY, JSON.stringify(recipe))
}

export function takeImportDraft(): Recipe | null {
	const raw = sessionStorage.getItem(KEY)
	sessionStorage.removeItem(KEY)
	if (!raw) return null
	try {
		const recipe = JSON.parse(raw) as Recipe
		delete recipe.id
		return recipe
	} catch {
		return null
	}
}

const UNITS = ['g', 'kg', 'mg', 'ml', 'l', 'cl', 'dl', 'el', 'tl', 'tbsp', 'tsp', 'cup', 'cups', 'oz', 'lb', 'prise', 'prisen', 'pinch', 'stk', 'stück', 'bund', 'dose', 'dosen', 'pck', 'pck.', 'packung', 'becher', 'zehe', 'zehen', 'scheibe', 'scheiben', 'msp', 'msp.', 'el.', 'tl.']

/** Splits "200 g Mehl, gesiebt" into quantity, unit, name and note. */
export function parseIngredientLine(line: string): Ingredient {
	const clean = line.replace(/^[-*•\u2022]\s*/, '').trim()
	const match = /^((?:\d+[.,]?\d*\s*(?:[-–/]\s*\d+[.,]?\d*)?)|[½¼¾⅓⅔⅛])\s*(.*)$/.exec(clean)
	let quantity = ''
	let rest = clean
	if (match) {
		quantity = match[1].trim()
		rest = match[2]
	}
	let unit = ''
	const [first, ...others] = rest.split(/\s+/)
	if (first && UNITS.includes(first.toLowerCase())) {
		unit = first
		rest = others.join(' ')
	}
	const [name, ...noteParts] = rest.split(',')
	return { name: name.trim(), quantity, unit, notes: noteParts.join(',').trim(), originalText: clean }
}
