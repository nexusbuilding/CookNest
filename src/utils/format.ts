import { getCanonicalLocale, n, t } from '@nextcloud/l10n'
import type { Ingredient } from '../types'

export const locale = getCanonicalLocale()

export const tr = (text: string, vars?: Record<string, string | number>): string => t('cooknest', text, vars)

export function formatMinutes(minutes?: number | null): string {
	const total = Math.max(0, Math.round(minutes ?? 0))
	if (total === 0) return '–'
	const h = Math.floor(total / 60)
	const m = total % 60
	if (h === 0) return tr('{m} min', { m })
	return m === 0 ? tr('{h} h', { h }) : tr('{h} h {m} min', { h, m })
}

export function formatClock(seconds: number): string {
	const s = Math.max(0, Math.round(seconds))
	const h = Math.floor(s / 3600)
	const m = Math.floor((s % 3600) / 60)
	const sec = s % 60
	const pad = (v: number) => String(v).padStart(2, '0')
	return h > 0 ? `${h}:${pad(m)}:${pad(sec)}` : `${pad(m)}:${pad(sec)}`
}

const FRACTIONS: Array<[number, string]> = [[0.125, '⅛'], [0.25, '¼'], [0.333, '⅓'], [0.5, '½'], [0.667, '⅔'], [0.75, '¾']]

/** Pretty-prints a quantity, using kitchen fractions where they read naturally. */
export function formatAmount(value: number): string {
	if (!Number.isFinite(value) || value <= 0) return ''
	const whole = Math.floor(value)
	const rest = value - whole
	if (value < 20) {
		for (const [fraction, glyph] of FRACTIONS) {
			if (Math.abs(rest - fraction) < 0.04) return whole > 0 ? `${whole} ${glyph}` : glyph
		}
		if (rest < 0.04) return String(whole)
		if (rest > 0.96) return String(whole + 1)
	}
	const rounded = value >= 100 ? Math.round(value) : value >= 10 ? Math.round(value * 2) / 2 : Math.round(value * 10) / 10
	return rounded.toLocaleString(locale, { maximumFractionDigits: 1 })
}

/** Returns the displayed quantity for an ingredient scaled by `factor`. */
export function scaledQuantity(ingredient: Ingredient, factor: number): string {
	if (ingredient.amount != null && ingredient.amount > 0) {
		return formatAmount(ingredient.amount * factor)
	}
	return factor === 1 ? (ingredient.quantity ?? '') : (ingredient.quantity ? `${ingredient.quantity} (×${formatAmount(factor)})` : '')
}

export function isoDate(date: Date): string {
	const y = date.getFullYear()
	const m = String(date.getMonth() + 1).padStart(2, '0')
	const d = String(date.getDate()).padStart(2, '0')
	return `${y}-${m}-${d}`
}

export function startOfWeek(date: Date): Date {
	const d = new Date(date.getFullYear(), date.getMonth(), date.getDate())
	const day = (d.getDay() + 6) % 7
	d.setDate(d.getDate() - day)
	return d
}

export function addDays(date: Date, days: number): Date {
	const d = new Date(date)
	d.setDate(d.getDate() + days)
	return d
}

export const mealSlots = ['breakfast', 'lunch', 'dinner', 'snack'] as const

export function slotLabel(slot: string): string {
	return ({ breakfast: tr('Breakfast'), lunch: tr('Lunch'), dinner: tr('Dinner'), snack: tr('Snack') } as Record<string, string>)[slot] ?? slot
}

export function greeting(): string {
	const h = new Date().getHours()
	if (h < 11) return tr('Good morning')
	if (h < 17) return tr('Good afternoon')
	return tr('Good evening')
}

export function plural(count: number, one: string, many: string): string {
	return n('cooknest', one, many, count, { count })
}

/** Display form of a stored unit; "to taste" is already expressed by the quantity ("n. B."). */
export function unitLabel(unit?: string | null): string {
	return !unit || unit === 'to_taste' ? '' : unit
}
