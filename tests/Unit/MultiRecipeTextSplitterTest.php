<?php

declare(strict_types=1);

namespace OCA\CookNest\Tests\Unit;

use OCA\CookNest\Service\Import\IngredientParser;
use OCA\CookNest\Service\Import\ImportResult;
use OCA\CookNest\Service\Import\MultiRecipeTextSplitter;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\Import\TextRecipeParser;
use OCA\CookNest\Service\DifficultyNormalizer;
use OCA\CookNest\Service\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class MultiRecipeTextSplitterTest extends TestCase {
    public function testSplitsMealPlanRecipesIntoIndependentPreviews(): void {
        $text = new TextNormalizer();
        $ingredients = new IngredientParser($text);
        $parser = new TextRecipeParser($ingredients, new RecipeNormalizer($ingredients, $text, new DifficultyNormalizer()), $text);
        $splitter = new MultiRecipeTextSplitter($parser, $text);
        $source = "Frühstück: Apfel-Porridge\n50 g Haferflocken\n1 Apfel\n> Haferflocken kochen und den Apfel dazugeben.\n\nMittagessen: Kichererbsensuppe\n200 g Kichererbsen\n1 Karotte\n> Kichererbsen mit der Karotte kochen.\n\nAbendessen: Gemüsereis\n80 g Reis\n100 g Zucchini\n> Reis und Zucchini garen.";
        $initial = new ImportResult($parser->parse($source, ['language' => 'de']), $source, 'document-text-extraction');

        $results = $splitter->split($initial, 'file', ['language' => 'de']);

        self::assertCount(3, $results);
        self::assertSame('Apfel-Porridge', $results[0]->recipe['title']);
        self::assertSame('breakfast', $results[0]->recipe['mealType']);
        self::assertCount(2, $results[1]->recipe['ingredients']);
        self::assertCount(1, $results[2]->recipe['steps']);
    }
}
