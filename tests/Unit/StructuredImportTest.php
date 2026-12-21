<?php

declare(strict_types=1);

namespace OCA\CookNest\Tests\Unit;

use OCA\CookNest\Service\AI\AiJsonParser;
use OCA\CookNest\Service\Import\IngredientParser;
use OCA\CookNest\Service\Import\JsonLdRecipeExtractor;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\DifficultyNormalizer;
use OCA\CookNest\Service\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class StructuredImportTest extends TestCase {
    public function testJsonLdAndAiJson(): void {
        $html = '<script type="application/ld+json">{"@type":"Recipe","name":"Pane","image":"/pane.jpg","recipeIngredient":["500 g farina"]}</script>';
        $data = (new JsonLdRecipeExtractor())->extract($html);
        self::assertIsArray($data);
        $text = new TextNormalizer();
        $recipe = (new RecipeNormalizer(new IngredientParser($text), $text, new DifficultyNormalizer()))->normalize($data, 'https://example.test/r/pane');
        self::assertSame('Pane', $recipe['title']);
        self::assertSame('https://example.test/pane.jpg', $recipe['imagePath']);

        $ai = (new AiJsonParser())->parse("```json\n{\"title\":\"Torta\"}\n```");
        self::assertSame('Torta', $ai['title']);
    }
}
