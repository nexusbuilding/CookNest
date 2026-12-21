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
        $html = '<script type="application/ld+json">{"@type":"Recipe","name":"Brot","image":"/brot.jpg","recipeIngredient":["500 g Mehl"]}</script>';
        $data = (new JsonLdRecipeExtractor())->extract($html);
        self::assertIsArray($data);
        $text = new TextNormalizer();
        $recipe = (new RecipeNormalizer(new IngredientParser($text), $text, new DifficultyNormalizer()))->normalize($data, 'https://example.test/r/brot');
        self::assertSame('Brot', $recipe['title']);
        self::assertSame('https://example.test/brot.jpg', $recipe['imagePath']);

        $ai = (new AiJsonParser())->parse("```json\n{\"title\":\"Kuchen\"}\n```");
        self::assertSame('Kuchen', $ai['title']);
    }
}
