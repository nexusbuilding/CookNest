<?php

declare(strict_types=1);

namespace OCA\CookNest\Tests\Unit;

use OCA\CookNest\Service\Import\IngredientParser;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\Import\TextRecipeParser;
use OCA\CookNest\Service\DifficultyNormalizer;
use OCA\CookNest\Service\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class TextRecipeParserTest extends TestCase {
    public function testStructuredGermanText(): void {
        $text = new TextNormalizer();
        $ingredients = new IngredientParser($text);
        $parser = new TextRecipeParser($ingredients, new RecipeNormalizer($ingredients, $text, new DifficultyNormalizer()), $text);
        $recipe = $parser->parse("Nudeln mit Tomatensoße\nPortionen: 2\nVorbereitungszeit: 10 Minuten\nSchwierigkeit: einfach\nZutaten:\n200 g Nudeln\n150 g Tomaten\nZubereitung:\n1. Nudeln kochen.\n2. Mit der Tomatensoße vermischen.", ['language' => 'de']);
        self::assertSame('Nudeln mit Tomatensoße', $recipe['title']);
        self::assertSame(2, $recipe['servings']);
        self::assertSame(10, $recipe['prepTime']);
        self::assertSame('2', $recipe['difficulty']);
        self::assertNull($recipe['description']);
        self::assertCount(2, $recipe['ingredients']);
        self::assertCount(2, $recipe['steps']);
    }
}
