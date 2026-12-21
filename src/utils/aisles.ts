import { tr } from './format'

/**
 * Rough supermarket aisle for an ingredient name, used to group shopping
 * lists when the backend has no category. German and English keywords.
 */
const AISLES: Array<[string, RegExp]> = [
	['Fruit & vegetables', /(apfel|äpfel|banane|zitrone|limette|orange|beere|erdbeer|tomate|gurke|paprika|zwiebel|knoblauch|kartoffel|karotte|möhre|salat|spinat|spargel|zucchini|aubergine|pilz|champignon|shiitake|lauch|sellerie|kohl|brokkoli|blumenkohl|ingwer|chili|kräuter|petersilie|basilikum|minze|schnittlauch|koriander|avocado|mango|kürbis|rucola|apple|banana|lemon|lime|berry|tomato|cucumber|pepper|onion|garlic|potato|carrot|lettuce|spinach|mushroom|leek|herb|parsley|basil|mint)/i],
	['Pantry', /(nudel|spaghetti|pasta|reis|linsen|bohnen|kichererbsen|haferflocken|dose|tomatenmark|passata|kokosmilch|nüsse|mandel|honig|ramen|noodle|rice|lentil|bean|chickpea|oat|canned|coconut|nut|almond|honey)/i],
	['Dairy & eggs', /(milch|sahne|butter|joghurt|quark|käse|parmesan|pecorino|mozzarella|feta|frischkäse|schmand|crème|ei\b|eier|eigelb|eiweiß|milk|cream|yog|cheese|egg)/i],
	['Meat & fish', /(fleisch|hähnchen|huhn|pute|rind|schwein|hack|speck|schinken|guanciale|wurst|lachs|thunfisch|garnele|fisch|chicken|beef|pork|bacon|ham|salmon|tuna|shrimp|fish)/i],
	['Bread & bakery', /(brot|brötchen|toast|baguette|tortilla|bread|bun)/i],
	['Baking', /(mehl|zucker|backpulver|hefe|vanille|kakao|schokolade|speisestärke|flour|sugar|yeast|baking|cocoa|chocolate)/i],
	['Spices & oils', /(salz|pfeffer|gewürz|curry|paprikapulver|kreuzkümmel|zimt|muskat|oregano|thymian|rosmarin|öl|essig|senf|sojasauce|miso|brühe|salt|spice|cumin|cinnamon|oil|vinegar|mustard|soy|stock|broth)/i],
	['Drinks', /(wasser|saft|wein|bier|kaffee|tee|water|juice|wine|beer|coffee|tea)/i],
	['Frozen', /(tiefkühl|tk-|gefroren|frozen)/i],
]

export function aisleFor(name: string): string {
	for (const [aisle, pattern] of AISLES) {
		if (pattern.test(name)) return tr(aisle)
	}
	return tr('Other')
}
