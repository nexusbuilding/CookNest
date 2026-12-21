<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use OCA\CookNest\Service\AI\AiJsonParser;
use OCA\CookNest\Service\AI\AiPromptFactory;
use OCA\CookNest\Service\Import\IngredientParser;
use OCA\CookNest\Service\Import\FacebookDescriptionExtractor;
use OCA\CookNest\Service\Import\JsonLdRecipeExtractor;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\Import\TextRecipeParser;
use OCA\CookNest\Service\Import\YoutubeImporter;
use OCA\CookNest\Service\Ocr\NativePdfTextExtractor;
use OCA\CookNest\Service\TextNormalizer;
use OCA\CookNest\Service\DifficultyNormalizer;

$checks = 0;

$expect = static function (bool $condition, string $message) use (&$checks): void {
    ++$checks;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$expectSame = static function (mixed $expected, mixed $actual, string $message) use ($expect): void {
    $expect($expected === $actual, $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
};

$expectNear = static function (float $expected, ?float $actual, float $delta, string $message) use ($expect): void {
    $expect($actual !== null && abs($expected - $actual) <= $delta, $message . ' (expected ' . $expected . ', got ' . var_export($actual, true) . ')');
};

$text = new TextNormalizer();
$difficulty = new DifficultyNormalizer();
$ingredientParser = new IngredientParser($text);
$normalizer = new RecipeNormalizer($ingredientParser, $text, $difficulty);
$recipeParser = new TextRecipeParser($ingredientParser, $normalizer, $text);

$expectNear(2.5, $text->parseQuantity('2 1/2'), 0.0001, 'Mixed ASCII fraction');
$expectNear(1.5, $text->parseQuantity('1½'), 0.0001, 'Attached Unicode fraction');
$expectSame('Hauptgericht vegetarisch', $text->capitalizeLabel('hauptgericht vegetarisch'), 'Taxonomy label capitalization');
$expectSame('Überbacken', $text->capitalizeLabel('überbacken'), 'Taxonomy label Unicode capitalization');
$expectNear(2.5, $text->parseQuantity('2 ½'), 0.0001, 'Spaced Unicode fraction');
$expectSame(90, $text->parseDuration('PT1H30M'), 'ISO 8601 duration');
$expectSame(105, $text->parseDuration('1 Stunde und 45 Minuten'), 'German duration');
$expectSame('1', $difficulty->normalize('Sehr einfach'), 'Very easy difficulty');
$expectSame('1', $difficulty->normalize('kinderleicht'), 'Low difficulty');
$expectSame('2', $difficulty->normalize('Einfach'), 'Easy difficulty');
$expectSame('3', $difficulty->normalize('mittel'), 'Medium difficulty');
$expectSame('4', $difficulty->normalize('Schwer'), 'Difficult difficulty');
$expectSame('5', $difficulty->normalize('Sehr schwer'), 'Very difficult difficulty');
$refinementPrompt = (new AiPromptFactory())->refinement(['title' => 'Nudeln', 'ingredients' => [['name' => 'Nudeln']], 'steps' => []], 'de');
$expect(str_contains($refinementPrompt, '"steps"'), 'AI refinement schema includes procedure proposal');
$expect(str_contains($refinementPrompt, 'has no non-empty procedure'), 'AI refinement limits procedure generation to missing procedures');
$importRefinementPrompt = (new AiPromptFactory())->importRefinement(['recipe' => ['title' => 'Imported recipe', 'ingredients' => [['name' => 'Feta']], 'steps' => [['text' => 'Servieren']]], 'source' => 'Nährwerte: 391 kcal. Ruhezeit: 30 Minuten.'], 'de', ['tags' => [['name' => 'Ausgewogen']], 'categories' => [['name' => 'Vorspeise']]]);
$expect(str_contains($importRefinementPrompt, 'ALREADY EXTRACTED INGREDIENTS'), 'Import refinement receives the extracted ingredients');
$expect(str_contains($importRefinementPrompt, 'Vorspeise'), 'Import refinement receives the existing taxonomy');
$expect(str_contains($importRefinementPrompt, '391 kcal'), 'Import refinement receives nutritional source context');
$expect(str_contains($importRefinementPrompt, 'do NOT output them'), 'Import refinement does not regenerate ingredients and steps');
$expect(str_contains($importRefinementPrompt, 'single best category'), 'AI import asks for the best fitting category');
$expect(str_contains($importRefinementPrompt, 'short name of the finished dish'), 'AI import asks for a concise dish title');
$expect(str_contains($importRefinementPrompt, 'Hungarian chimney cake'), 'AI import asks for a discursive description');
$expect(str_contains($importRefinementPrompt, 'prepTime, restTime, cookTime'), 'AI import asks for times');
$fullImportPrompt = (new AiPromptFactory())->recipe('Karottensticks', 'de', ['categories' => [['name' => 'Beilage']]]);
$expect(str_contains($fullImportPrompt, 'macro summaries'), 'Full AI extraction excludes nutrition summaries from ingredients');
$expect(str_contains($fullImportPrompt, '"ingredients"'), 'Full AI extraction requests structured ingredients');
$assistantPrompt = (new AiPromptFactory())->assistant('Ich habe noch Reis und Eier', [], 'de', [], null, [['index' => 1, 'url' => 'https://example.test/r', 'title' => 'Gebratener Reis', 'ingredients' => ['200 g Reis']]], true);
$expect(str_contains($assistantPrompt, 'generatedRecipe is REQUIRED'), 'Assistant prompt requires a created dish on request');
$expect(str_contains($assistantPrompt, 'WEB RESULTS'), 'Assistant prompt receives web results');
$expect(str_contains($assistantPrompt, 'cookbook is still empty'), 'Assistant works with an empty cookbook');
$plainPrompt = (new AiPromptFactory())->assistant('Was koche ich heute?', [['id' => 1, 'title' => 'Suppe']], 'de');
$expect(!str_contains($plainPrompt, 'WEB RESULTS') && !str_contains($plainPrompt, 'REQUIRED'), 'Assistant prompt stays lean without web search');
$assistantService = (new \ReflectionClass(\OCA\CookNest\Service\AI\CookbookAssistantService::class))->newInstanceWithoutConstructor();
(new \ReflectionProperty($assistantService, 'normalizer'))->setValue($assistantService, $normalizer);
$generated = (new \ReflectionMethod($assistantService, 'generatedRecipe'))->invoke($assistantService, ['title' => 'Reispfanne mit Ei', 'servings' => 2, 'prepTime' => 10, 'cookTime' => 15, 'difficulty' => 2, 'ingredients' => ['200 g Reis', '3 Eier', 'n. B. Salz'], 'steps' => [['text' => 'Reis kochen.', 'timerMinutes' => 12], ['text' => 'Eier unterrühren.']], 'missing' => ['Frühlingszwiebeln']], 'de');
$expectSame('Reispfanne mit Ei', $generated['title'] ?? null, 'Generated recipe title');
$expectSame(3, count($generated['ingredients'] ?? []), 'Generated recipe ingredients are parsed');
$expectSame('g', $generated['ingredients'][0]['unit'] ?? null, 'Generated recipe ingredient unit');
$expectSame(720, $generated['steps'][0]['timerSeconds'] ?? null, 'Generated recipe step timer');
$expectSame(25, $generated['totalTime'] ?? null, 'Generated recipe total time');
$expectSame(['Frühlingszwiebeln'], $generated['missing'] ?? null, 'Generated recipe keeps missing ingredients');
$expectSame(null, (new \ReflectionMethod($assistantService, 'generatedRecipe'))->invoke($assistantService, ['title' => 'Leer', 'ingredients' => [], 'steps' => []], 'de'), 'Empty generated recipes are dropped');
$query = (new \ReflectionMethod($assistantService, 'searchQuery'))->invoke($assistantService, 'Ich habe noch Reis, Paprika und Eier. Was kann ich kochen?', 'de');
$expectSame('Rezept Reis, Paprika Eier', $query, 'Web search query keeps the ingredients');
$importManager = (new \ReflectionClass(\OCA\CookNest\Service\Import\ImportManager::class))->newInstanceWithoutConstructor();
$mergedImport = (new \ReflectionMethod($importManager, 'mergeExtracted'))->invoke($importManager,
    ['title' => 'Karottensticks', 'ingredients' => [['name' => 'Karotten', 'quantity' => '5']], 'steps' => [['text' => 'Im Ofen backen.']]],
    ['title' => 'Vorschau', 'sourceUrl' => 'https://example.com/recipe', 'ingredients' => [['name' => 'Makros für das ganze Rezept']], 'steps' => [['text' => 'Extrahierter Text.']]]);
$expectSame('Karotten', $mergedImport['ingredients'][0]['name'], 'AI ingredients replace a non-empty parser preview');
$expectSame('Im Ofen backen.', $mergedImport['steps'][0]['text'], 'AI steps replace a non-empty parser preview');
$expectSame('https://example.com/recipe', $mergedImport['sourceUrl'], 'Import retains source metadata absent from AI output');
$youtubeImporter = (new \ReflectionClass(YoutubeImporter::class))->newInstanceWithoutConstructor();
$youtubeWatchUrl = new \ReflectionMethod($youtubeImporter, 'watchUrl');
$expectSame('https://www.youtube.com/watch?v=PpXjmGU63lg', $youtubeWatchUrl->invoke($youtubeImporter, 'https://youtube.com/shorts/PpXjmGU63lg?is=SGv_fz4pi6TEhQSu'), 'YouTube Shorts retry uses canonical watch page');
$youtubeDescription = new \ReflectionMethod($youtubeImporter, 'description');
$expectSame("Karotten\nIm Ofen backen", $youtubeDescription->invoke($youtubeImporter, '<script>{"shortDescription" : "Karotten\\nIm Ofen backen"}</script>'), 'YouTube description accepts spaced JSON fields');
$expectSame('Zutaten: Karotten', $youtubeDescription->invoke($youtubeImporter, '<meta property="og:description" content="Zutaten: Karotten">'), 'YouTube description accepts recipe metadata');
$expectSame('', $youtubeDescription->invoke($youtubeImporter, '<meta property="og:description" content="Watch videos on YouTube">'), 'YouTube ignores generic metadata');

$ingredient = $ingredientParser->parse('2 ½ Tassen Mehl, gesiebt');
$expectSame('Mehl', $ingredient['name'], 'Ingredient name');
$expectSame('Tasse', $ingredient['unit'], 'Ingredient unit normalization');
$expectNear(2.5, $ingredient['amount'], 0.0001, 'Ingredient amount');
$expectSame('gesiebt', $ingredient['notes'], 'Ingredient notes');

$recipeText = <<<'TEXT'
Gemüselasagne
Ein herzhafter Auflauf für den Sonntag.
Portionen: 4
Vorbereitungszeit: 20 Minuten
Kochzeit: 45 Minuten
Schwierigkeit: mittel

Zutaten:
- 250 g Lasagneplatten
- 500 g Gemüsesoße
- 200 ml Béchamelsoße

Utensilien:
Auflaufform, Topf

Zubereitung:
1. Gemüsesoße und Béchamel erwärmen.
2. Schichten und im Ofen backen.
TEXT;

$recipe = $recipeParser->parse($recipeText, ['language' => 'de']);
$expectSame('Gemüselasagne', $recipe['title'], 'Recipe title');
$expectSame(4, $recipe['servings'], 'Recipe servings');
$expectSame(20, $recipe['prepTime'], 'Recipe preparation time');
$expectSame(45, $recipe['cookTime'], 'Recipe cooking time');
$expectSame(65, $recipe['totalTime'], 'Recipe total time fallback');
$expectSame('3', $recipe['difficulty'], 'Recipe difficulty normalization');
$expectSame(null, $recipe['description'], 'Recipe description is empty without a specific field');
$expectSame(3, count($recipe['ingredients']), 'Recipe ingredient count');
$expectSame(2, count($recipe['steps']), 'Recipe step count');
$expectSame(2, count($recipe['tools']), 'Recipe tool count');

$html = <<<'HTML'
<!doctype html><html><head>
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Recipe",
  "name": "Schnelles Brot",
  "image": "/images/brot.jpg",
  "recipeYield": "6 Portionen",
  "prepTime": "PT15M",
  "cookTime": "PT35M",
  "recipeIngredient": ["500 g Mehl", "300 ml Wasser"],
  "recipeInstructions": [
    {"@type": "HowToStep", "text": "Alle Zutaten verkneten."},
    {"@type": "HowToStep", "text": "Goldbraun backen."}
  ]
}
</script>
</head><body></body></html>
HTML;

$structured = (new JsonLdRecipeExtractor())->extract($html);
$expect(is_array($structured), 'Schema.org recipe extraction');
$normalized = $normalizer->normalize($structured ?? [], 'https://example.test/rezepte/brot');
$expectSame('Schnelles Brot', $normalized['title'], 'JSON-LD title');
$expectSame('https://example.test/images/brot.jpg', $normalized['imagePath'], 'Relative image URL resolution');
$expectSame(6, $normalized['servings'], 'JSON-LD servings');
$expectSame(50, $normalized['totalTime'], 'JSON-LD total time fallback');
$expectSame(2, count($normalized['ingredients']), 'JSON-LD ingredients');
$expectSame(2, count($normalized['steps']), 'JSON-LD steps');

$facebookSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:title" content="Cremige Nudeln">
<meta property="og:description" content="Cremige Nudeln&#10;&#10;Zutaten:&#10;- 320 g Nudeln&#10;- 200 ml Sahne&#10;&#10;Zubereitung:&#10;1. Nudeln kochen.&#10;2. Mit der Sahne verrühren.">
<meta property="og:image" content="https://cdn.example.test/pasta.jpg">
</head></html>
HTML);
$expectSame('Cremige Nudeln', $facebookSource['title'], 'Facebook title extraction');
$expectSame('https://cdn.example.test/pasta.jpg', $facebookSource['image'], 'Facebook image extraction');
$facebookRecipe = $recipeParser->parse($facebookSource['title'] . "\n\n" . $facebookSource['description'], ['title' => $facebookSource['title'], 'language' => 'de']);
$expectSame(2, count($facebookRecipe['ingredients']), 'Facebook description ingredients');
$expectSame(2, count($facebookRecipe['steps']), 'Facebook description steps');

$instagramSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:title" content="hobbykoch on Instagram: &quot;Nudelauflauf&quot;">
<meta property="og:description" content="Nudelauflauf&#10;&#10;Zutaten:&#10;- 320 g Nudeln&#10;- 200 g Mozzarella&#10;&#10;Zubereitung:&#10;1. Nudeln kochen.&#10;2. Im Ofen überbacken.">
<meta property="og:image" content="https://cdn.example.test/nudelauflauf.jpg">
</head></html>
HTML);
$expectSame('https://cdn.example.test/nudelauflauf.jpg', $instagramSource['image'], 'Instagram cover extraction');
$instagramRecipe = $recipeParser->parse($instagramSource['description'], ['language' => 'de']);
$expectSame(2, count($instagramRecipe['ingredients']), 'Instagram caption ingredients');
$expectSame(2, count($instagramRecipe['steps']), 'Instagram caption steps');
$longSocialTitle = str_repeat('Nudelauflauf mit Käse ', 30);
$longTitleRecipe = $recipeParser->parse('Zutaten: 200 g Nudeln', ['title' => $longSocialTitle]);
$expect(mb_strlen($longTitleRecipe['title']) <= 255, 'Long social title fits recipe validation');
$expectSame($longTitleRecipe['title'], (new \OCA\CookNest\Service\RecipeValidator($text, $difficulty))->validate($longTitleRecipe)['title'], 'Long social title passes recipe validation');
$joinedProcedure = str_repeat('Jede Karotte in Stifte schneiden und auf das Backpapier legen. ', 6);
$joinedRecipe = $recipeParser->parse("Karottensticks\nZutaten:\n2 Karotten\n{$joinedProcedure}", ['language' => 'de']);
$expectSame(1, count($joinedRecipe['ingredients']), 'Long joined procedure is not stored as an ingredient');
$expect(str_contains($joinedRecipe['steps'][0]['text'] ?? '', 'Jede Karotte in Stifte'), 'Joined procedure remains available as a step');
$longIngredientRejected = false;
try {
    (new \OCA\CookNest\Service\RecipeValidator($text, $difficulty))->validate(['title' => 'Karotten', 'ingredients' => [['name' => $joinedProcedure]]]);
} catch (\OCA\CookNest\Exception\ValidationException $e) {
    $longIngredientRejected = isset($e->getErrors()['ingredients']);
}
$expect($longIngredientRejected, 'Oversized ingredient names are rejected before database insertion');
$emojiIngredient = $ingredientParser->parse('🧅 1 rote Zwiebel');
$expectSame('rote Zwiebel', $emojiIngredient['name'], 'Emoji-prefixed Instagram ingredient name');
$expectNear(1.0, $emojiIngredient['amount'], 0.0001, 'Emoji-prefixed Instagram ingredient quantity');

$youtubeCaptionRecipe = $recipeParser->parse('🧾 Zutaten für ~1 Portion: 🍠 100g Rote Bete; 🧀 150g Feta 🔄 150g Feta Light; 🫒 +20g Olivenöl 🔄 1 EL (~10g); 🍯 15g Honig 🧂 nach Belieben Balsamico, Salz und Schnittlauch. 👨‍🍳 Zubereitung: - Rote Bete gut waschen und schälen; - mit dem Hobel dünn schneiden; 🔥 Nährwerte - pro Portion: ~391kcal. ⚠️ Hinweise: ideal vor dem Training. #mittagessen #diät', ['language' => 'de', 'title' => '9. November 2026']);
$expectSame('Rote Bete mit Feta', $youtubeCaptionRecipe['title'], 'YouTube social caption fallback title');
$expectSame(9, count($youtubeCaptionRecipe['ingredients']), 'YouTube social caption ingredients (to-taste list split)');
$expectNear(100.0, $youtubeCaptionRecipe['ingredients'][0]['amount'], 0.0001, 'YouTube social caption beetroot quantity');
$expectNear(150.0, $youtubeCaptionRecipe['ingredients'][1]['amount'], 0.0001, 'YouTube social caption feta quantity');
$expectNear(20.0, $youtubeCaptionRecipe['ingredients'][3]['amount'], 0.0001, 'YouTube social caption oil quantity');
$expectNear(15.0, $youtubeCaptionRecipe['ingredients'][5]['amount'], 0.0001, 'YouTube social caption honey quantity');
$expectSame(2, count($youtubeCaptionRecipe['steps']), 'YouTube social caption steps');

$instagramCanonicalSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:description" content="Zwiebelchips&#10;&#10;1 rote Zwiebel&#10;50 g Bergkäse gerieben&#10;2 EL Parmesan&#10;&#10;Bei 180&#176; 20 Minuten im Ofen backen.">
</head><body><script>window.__data={"text":"Fremdes Rezept mit einer viel l&#228;ngeren Zutatenliste als im gew&#252;nschten Reel"};</script></body></html>
HTML);
$expect(str_contains($instagramCanonicalSource['description'], 'Zwiebelchips'), 'Instagram canonical metadata extraction');
$expect(!str_contains($instagramCanonicalSource['description'], 'Fremdes Rezept'), 'Instagram ignores unrelated preloaded post text');

$ai = (new AiJsonParser())->parse("```json\n{\"title\":\"Kuchen\",\"ingredients\":[]}\n```");
$expectSame('Kuchen', $ai['title'], 'AI fenced JSON parsing');

$pdfPath = tempnam(sys_get_temp_dir(), 'cooknest-pdf-');
$pdfStream = "BT\n/F1 12 Tf\n72 720 Td\n(Nudeln mit Tomaten) Tj\n0 -20 Td\n(Zutaten: 200 g Nudeln) Tj\n0 -20 Td\n(Zubereitung: kochen und anrichten.) Tj\nET";
$objects = [
    "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
    "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
    "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj\n",
    "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
    "5 0 obj\n<< /Length " . strlen($pdfStream) . " >>\nstream\n" . $pdfStream . "\nendstream\nendobj\n",
];
$pdf = "%PDF-1.4\n";
$offsets = [];
foreach ($objects as $object) {
    $offsets[] = strlen($pdf);
    $pdf .= $object;
}
$xrefOffset = strlen($pdf);
$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
foreach ($offsets as $offset) {
    $pdf .= sprintf('%010d 00000 n ', $offset) . "\n";
}
$pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
file_put_contents($pdfPath, $pdf);
$pdfText = (new NativePdfTextExtractor())->extract($pdfPath);
unlink($pdfPath);
$expect(str_contains($pdfText, 'Nudeln mit Tomaten'), 'Embedded PDF text extraction');
$expect(str_contains($pdfText, 'Zubereitung: kochen und anrichten.'), 'Embedded PDF procedure extraction');

fwrite(STDOUT, "CookNest smoke tests passed: {$checks} checks.\n");
