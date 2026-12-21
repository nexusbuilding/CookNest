<?php

declare(strict_types=1);

namespace OCA\CookNest\Tests\Unit;

use OCA\CookNest\Service\Import\IngredientParser;
use OCA\CookNest\Service\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class IngredientParserTest extends TestCase {
    public function testGermanIngredient(): void {
        $ingredient = (new IngredientParser(new TextNormalizer()))->parse('2 ½ Tassen Mehl, gesiebt');
        self::assertSame('Mehl', $ingredient['name']);
        self::assertSame('Tasse', $ingredient['unit']);
        self::assertEqualsWithDelta(2.5, $ingredient['amount'], 0.0001);
        self::assertSame('gesiebt', $ingredient['notes']);
    }

    public function testIngredientWithQuantityAfterName(): void {
        $ingredient = (new IngredientParser(new TextNormalizer()))->parse('Kabeljau 600 g gewässert und entsalzen');
        self::assertSame('Kabeljau', $ingredient['name']);
        self::assertSame('600', $ingredient['quantity']);
        self::assertSame('g', $ingredient['unit']);
        self::assertSame('gewässert und entsalzen', $ingredient['notes']);
    }
}
