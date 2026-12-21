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
$expectSame('Primo piatto', $text->capitalizeLabel('primo piatto'), 'Taxonomy label capitalization');
$expectSame('Èstate', $text->capitalizeLabel('èstate'), 'Taxonomy label Unicode capitalization');
$expectNear(2.5, $text->parseQuantity('2 ½'), 0.0001, 'Spaced Unicode fraction');
$expectSame(90, $text->parseDuration('PT1H30M'), 'ISO 8601 duration');
$expectSame(105, $text->parseDuration('1 ora e 45 minuti'), 'Italian duration');
$expectSame('1', $difficulty->normalize('Facilissima'), 'Very easy difficulty');
$expectSame('1', $difficulty->normalize('Bassa'), 'Low difficulty');
$expectSame('2', $difficulty->normalize('Facile'), 'Easy difficulty');
$expectSame('3', $difficulty->normalize('media'), 'Medium difficulty');
$expectSame('4', $difficulty->normalize('Difficile'), 'Difficult difficulty');
$expectSame('5', $difficulty->normalize('Molto difficile'), 'Very difficult difficulty');
$refinementPrompt = (new AiPromptFactory())->refinement(['title' => 'Pasta', 'ingredients' => [['name' => 'Pasta']], 'steps' => []], 'it');
$expect(str_contains($refinementPrompt, '"steps"'), 'AI refinement schema includes procedure proposal');
$expect(str_contains($refinementPrompt, 'has no non-empty procedure'), 'AI refinement limits procedure generation to missing procedures');
$importRefinementPrompt = (new AiPromptFactory())->importRefinement(['recipe' => ['title' => 'Imported recipe', 'ingredients' => [['name' => 'Feta']], 'steps' => [['text' => 'Servire']]], 'source' => 'Valori nutrizionali: 391 kcal. Riposo: 30 minuti.'], 'it', ['tags' => [['name' => 'Bilanciato']], 'categories' => [['name' => 'Antipasti']]]);
$expect(str_contains($importRefinementPrompt, 'ALREADY EXTRACTED INGREDIENTS'), 'Import refinement receives the extracted ingredients');
$expect(str_contains($importRefinementPrompt, 'Antipasti'), 'Import refinement receives the existing taxonomy');
$expect(str_contains($importRefinementPrompt, '391 kcal'), 'Import refinement receives nutritional source context');
$expect(str_contains($importRefinementPrompt, 'do NOT output them'), 'Import refinement does not regenerate ingredients and steps');
$expect(str_contains($importRefinementPrompt, 'single best category'), 'AI import asks for the best fitting category');
$expect(str_contains($importRefinementPrompt, 'short name of the finished dish'), 'AI import asks for a concise dish title');
$expect(str_contains($importRefinementPrompt, 'Hungarian chimney cake'), 'AI import asks for a discursive description');
$expect(str_contains($importRefinementPrompt, 'prepTime, restTime, cookTime'), 'AI import asks for times');
$fullImportPrompt = (new AiPromptFactory())->recipe('Bastoncini di carote', 'it', ['categories' => [['name' => 'Contorni']]]);
$expect(str_contains($fullImportPrompt, 'macro summaries'), 'Full AI extraction excludes nutrition summaries from ingredients');
$expect(str_contains($fullImportPrompt, '"ingredients"'), 'Full AI extraction requests structured ingredients');
$importManager = (new \ReflectionClass(\OCA\CookNest\Service\Import\ImportManager::class))->newInstanceWithoutConstructor();
$mergedImport = (new \ReflectionMethod($importManager, 'mergeExtracted'))->invoke($importManager,
    ['title' => 'Bastoncini di carote', 'ingredients' => [['name' => 'carote', 'quantity' => '5']], 'steps' => [['text' => 'Cuocere in forno.']]],
    ['title' => 'Anteprima', 'sourceUrl' => 'https://example.com/recipe', 'ingredients' => [['name' => 'macros per tutta la ricetta']], 'steps' => [['text' => 'Testo estratto.']]]);
$expectSame('carote', $mergedImport['ingredients'][0]['name'], 'AI ingredients replace a non-empty parser preview');
$expectSame('Cuocere in forno.', $mergedImport['steps'][0]['text'], 'AI steps replace a non-empty parser preview');
$expectSame('https://example.com/recipe', $mergedImport['sourceUrl'], 'Import retains source metadata absent from AI output');
$youtubeImporter = (new \ReflectionClass(YoutubeImporter::class))->newInstanceWithoutConstructor();
$youtubeWatchUrl = new \ReflectionMethod($youtubeImporter, 'watchUrl');
$expectSame('https://www.youtube.com/watch?v=PpXjmGU63lg', $youtubeWatchUrl->invoke($youtubeImporter, 'https://youtube.com/shorts/PpXjmGU63lg?is=SGv_fz4pi6TEhQSu'), 'YouTube Shorts retry uses canonical watch page');
$youtubeDescription = new \ReflectionMethod($youtubeImporter, 'description');
$expectSame("Carote\nCuocere in forno", $youtubeDescription->invoke($youtubeImporter, '<script>{"shortDescription" : "Carote\\nCuocere in forno"}</script>'), 'YouTube description accepts spaced JSON fields');
$expectSame('Ingredienti: carote', $youtubeDescription->invoke($youtubeImporter, '<meta property="og:description" content="Ingredienti: carote">'), 'YouTube description accepts recipe metadata');
$expectSame('', $youtubeDescription->invoke($youtubeImporter, '<meta property="og:description" content="Watch videos on YouTube">'), 'YouTube ignores generic metadata');

$ingredient = $ingredientParser->parse('2 ½ tazze farina, setacciata');
$expectSame('farina', $ingredient['name'], 'Ingredient name');
$expectSame('cup', $ingredient['unit'], 'Ingredient unit normalization');
$expectNear(2.5, $ingredient['amount'], 0.0001, 'Ingredient amount');
$expectSame('setacciata', $ingredient['notes'], 'Ingredient notes');

$recipeText = <<<'TEXT'
Lasagne al forno
Una ricetta classica italiana, ricca e adatta al pranzo della domenica.
Porzioni: 4
Tempo di preparazione: 20 minuti
Tempo di cottura: 45 minuti
Difficoltà: media

Ingredienti:
- 250 g sfoglie per lasagne
- 500 g ragù
- 200 ml besciamella

Strumenti:
teglia, pentola

Procedimento:
1. Scaldare il ragù e la besciamella.
2. Assemblare gli strati e cuocere in forno.
TEXT;

$recipe = $recipeParser->parse($recipeText, ['language' => 'it']);
$expectSame('Lasagne al forno', $recipe['title'], 'Recipe title');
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
  "name": "Pane veloce",
  "image": "/images/pane.jpg",
  "recipeYield": "6 porzioni",
  "prepTime": "PT15M",
  "cookTime": "PT35M",
  "recipeIngredient": ["500 g farina", "300 ml acqua"],
  "recipeInstructions": [
    {"@type": "HowToStep", "text": "Impastare gli ingredienti."},
    {"@type": "HowToStep", "text": "Cuocere fino a doratura."}
  ]
}
</script>
</head><body></body></html>
HTML;

$structured = (new JsonLdRecipeExtractor())->extract($html);
$expect(is_array($structured), 'Schema.org recipe extraction');
$normalized = $normalizer->normalize($structured ?? [], 'https://example.test/ricette/pane');
$expectSame('Pane veloce', $normalized['title'], 'JSON-LD title');
$expectSame('https://example.test/images/pane.jpg', $normalized['imagePath'], 'Relative image URL resolution');
$expectSame(6, $normalized['servings'], 'JSON-LD servings');
$expectSame(50, $normalized['totalTime'], 'JSON-LD total time fallback');
$expectSame(2, count($normalized['ingredients']), 'JSON-LD ingredients');
$expectSame(2, count($normalized['steps']), 'JSON-LD steps');

$facebookSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:title" content="Pasta cremosa">
<meta property="og:description" content="Pasta cremosa&#10;&#10;Ingredienti:&#10;- 320 g pasta&#10;- 200 ml panna&#10;&#10;Procedimento:&#10;1. Cuocere la pasta.&#10;2. Mantecare con la panna.">
<meta property="og:image" content="https://cdn.example.test/pasta.jpg">
</head></html>
HTML);
$expectSame('Pasta cremosa', $facebookSource['title'], 'Facebook title extraction');
$expectSame('https://cdn.example.test/pasta.jpg', $facebookSource['image'], 'Facebook image extraction');
$facebookRecipe = $recipeParser->parse($facebookSource['title'] . "\n\n" . $facebookSource['description'], ['title' => $facebookSource['title'], 'language' => 'it']);
$expectSame(2, count($facebookRecipe['ingredients']), 'Facebook description ingredients');
$expectSame(2, count($facebookRecipe['steps']), 'Facebook description steps');

$instagramSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:title" content="cuocodicasa on Instagram: &quot;Pasta al forno&quot;">
<meta property="og:description" content="Pasta al forno&#10;&#10;Ingredienti:&#10;- 320 g pasta&#10;- 200 g mozzarella&#10;&#10;Procedimento:&#10;1. Cuocere la pasta.&#10;2. Gratinarla in forno.">
<meta property="og:image" content="https://cdn.example.test/pasta-al-forno.jpg">
</head></html>
HTML);
$expectSame('https://cdn.example.test/pasta-al-forno.jpg', $instagramSource['image'], 'Instagram cover extraction');
$instagramRecipe = $recipeParser->parse($instagramSource['description'], ['language' => 'it']);
$expectSame(2, count($instagramRecipe['ingredients']), 'Instagram caption ingredients');
$expectSame(2, count($instagramRecipe['steps']), 'Instagram caption steps');
$longSocialTitle = str_repeat('Pasta al forno ', 30);
$longTitleRecipe = $recipeParser->parse('Ingredienti: 200 g pasta', ['title' => $longSocialTitle]);
$expect(mb_strlen($longTitleRecipe['title']) <= 255, 'Long social title fits recipe validation');
$expectSame($longTitleRecipe['title'], (new \OCA\CookNest\Service\RecipeValidator($text, $difficulty))->validate($longTitleRecipe)['title'], 'Long social title passes recipe validation');
$joinedProcedure = str_repeat('Taglia ogni carota e disponi i bastoncini sulla carta forno. ', 6);
$joinedRecipe = $recipeParser->parse("Bastoncini di carote\nIngredienti:\n2 carote\n{$joinedProcedure}", ['language' => 'it']);
$expectSame(1, count($joinedRecipe['ingredients']), 'Long joined procedure is not stored as an ingredient');
$expect(str_contains($joinedRecipe['steps'][0]['text'] ?? '', 'Taglia ogni carota'), 'Joined procedure remains available as a step');
$longIngredientRejected = false;
try {
    (new \OCA\CookNest\Service\RecipeValidator($text, $difficulty))->validate(['title' => 'Carote', 'ingredients' => [['name' => $joinedProcedure]]]);
} catch (\OCA\CookNest\Exception\ValidationException $e) {
    $longIngredientRejected = isset($e->getErrors()['ingredients']);
}
$expect($longIngredientRejected, 'Oversized ingredient names are rejected before database insertion');
$emojiIngredient = $ingredientParser->parse('🧅 1 cipolla dolce');
$expectSame('cipolla dolce', $emojiIngredient['name'], 'Emoji-prefixed Instagram ingredient name');
$expectNear(1.0, $emojiIngredient['amount'], 0.0001, 'Emoji-prefixed Instagram ingredient quantity');

$youtubeCaptionRecipe = $recipeParser->parse('🧾 Ingredienti per ~1 porzione: 🍠 100g Barbabietola; 🧀 150g Feta 🔄 150g Feta Light; 🫒 +20g Olio e.v.o. 🔄 1 cucchiaio (~10g); 🍯 15g Miele 🧂 q.b. aceto balsamico, sale ed erba cipollina. 👨‍🍳 Preparazione: - lava bene e sbuccia una barbabietola; - affettala finemente con una mandolina; 🔥 Valori nutrizionali - per UNA porzione: ~391kcal. ⚠️ Considerazioni: ottima prima dell’allenamento. #pranzo #dieta', ['language' => 'it', 'title' => '9 novembre 2026']);
$expectSame('Barbabietola e Feta', $youtubeCaptionRecipe['title'], 'YouTube social caption fallback title');
$expectSame(9, count($youtubeCaptionRecipe['ingredients']), 'YouTube social caption ingredients (q.b. list split)');
$expectNear(100.0, $youtubeCaptionRecipe['ingredients'][0]['amount'], 0.0001, 'YouTube social caption beetroot quantity');
$expectNear(150.0, $youtubeCaptionRecipe['ingredients'][1]['amount'], 0.0001, 'YouTube social caption feta quantity');
$expectNear(20.0, $youtubeCaptionRecipe['ingredients'][3]['amount'], 0.0001, 'YouTube social caption oil quantity');
$expectNear(15.0, $youtubeCaptionRecipe['ingredients'][5]['amount'], 0.0001, 'YouTube social caption honey quantity');
$expectSame(2, count($youtubeCaptionRecipe['steps']), 'YouTube social caption steps');

$instagramCanonicalSource = (new FacebookDescriptionExtractor())->extract(<<<'HTML'
<!doctype html><html><head>
<meta property="og:description" content="Chips di cipolla&#10;&#10;1 cipolla dolce&#10;50 g provolone grattugiato&#10;2 cucchiai di parmigiano&#10;&#10;Cuocere in forno a 180&#176; per 20 minuti.">
</head><body><script>window.__data={"text":"Ricetta non pertinente con una lista di ingredienti molto pi&#249; lunga del reel richiesto"};</script></body></html>
HTML);
$expect(str_contains($instagramCanonicalSource['description'], 'Chips di cipolla'), 'Instagram canonical metadata extraction');
$expect(!str_contains($instagramCanonicalSource['description'], 'non pertinente'), 'Instagram ignores unrelated preloaded post text');

$ai = (new AiJsonParser())->parse("```json\n{\"title\":\"Torta\",\"ingredients\":[]}\n```");
$expectSame('Torta', $ai['title'], 'AI fenced JSON parsing');

$pdfPath = tempnam(sys_get_temp_dir(), 'cooknest-pdf-');
$pdfStream = "BT\n/F1 12 Tf\n72 720 Td\n(Pasta al pomodoro) Tj\n0 -20 Td\n(Ingredienti: 200 g pasta) Tj\n0 -20 Td\n(Procedimento: cuoci e condisci.) Tj\nET";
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
$expect(str_contains($pdfText, 'Pasta al pomodoro'), 'Embedded PDF text extraction');
$expect(str_contains($pdfText, 'Procedimento: cuoci e condisci.'), 'Embedded PDF procedure extraction');

fwrite(STDOUT, "CookNest smoke tests passed: {$checks} checks.\n");
