<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\Import;

use OCA\CookNest\Service\TextNormalizer;

final class IngredientParser {
    private const UNITS = [
        'kg', 'g', 'gr', 'mg', 'l', 'lt', 'dl', 'cl', 'ml', 'oz', 'lb', 'lbs',
        'cup', 'cups', 'tasse', 'tassen', 'tbsp', 'tablespoon', 'tablespoons', 'el', 'essl', 'esslöffel',
        'tsp', 'teaspoon', 'teaspoons', 'tl', 'teel', 'teelöffel', 'pc', 'piece', 'pieces', 'stk', 'stk.', 'stück',
        'clove', 'cloves', 'zehe', 'zehen', 'pinch', 'prise', 'prisen', 'msp', 'msp.', 'bunch', 'bund',
        'slice', 'slices', 'scheibe', 'scheiben', 'can', 'cans', 'dose', 'dosen', 'package', 'packung', 'pck', 'pck.', 'päckchen', 'becher',
    ];


    public function __construct(private TextNormalizer $normalizer) {
    }

    /** @return array<string, mixed> */
    public function parse(string $line, int $sortOrder = 0): array {
        $original = $this->withoutLeadingMarkers($line);
        $line = $original;
        $optional = preg_match('/\b(optional|nach belieben|wahlweise)\b/i', $line) === 1;
        $group = null;

        if (preg_match('/^(?:n\.?\s*b\.?|nach belieben|nach geschmack|to taste)\s+(.+)$/iu', $line, $m) === 1) {
            return $this->build($m[1], 'n. B.', null, 'to_taste', null, $optional, $group, $original, $sortOrder);
        }

        $fractionChars = '¼½¾⅓⅔⅛⅜⅝⅞';
        $quantityPattern = '(?:\d+\s*[' . $fractionChars . ']|\d+(?:[.,]\d+)?(?:\s+\d+\/\d+)?|\d+\/\d+|[' . $fractionChars . '])(?:\s*(?:-|–|—|a|to)\s*(?:\d+(?:[.,]\d+)?|\d+\/\d+|[' . $fractionChars . ']))?';
        $unitPattern = implode('|', array_map(static fn (string $unit): string => preg_quote($unit, '/'), self::UNITS));
        $quantity = null;
        $unit = null;
        $name = $line;

        if (preg_match('/^(' . $quantityPattern . ')\s*(?:x\s*)?(?:(' . $unitPattern . ')\.?\b)?\s*(?:di\s+|of\s+)?(.+)$/iu', $line, $m) === 1) {
            $quantity = trim($m[1]);
            $unit = isset($m[2]) && $m[2] !== '' ? $this->normalizer->normalizeUnit($m[2]) : null;
            $name = trim($m[3]);
        } elseif (preg_match('/^(' . $unitPattern . ')\.?\s+(?:di\s+|of\s+)?(.+)$/iu', $line, $m) === 1) {
            $unit = $this->normalizer->normalizeUnit($m[1]);
            $name = trim($m[2]);
        } elseif (preg_match('/^(.+?)\s+(' . $quantityPattern . ')\s+(' . $unitPattern . ')\.?\b(?:\s+(.+))?$/iu', $line, $m) === 1) {
            $name = trim($m[1]);
            $quantity = trim($m[2]);
            $unit = $this->normalizer->normalizeUnit($m[3]);
            $notes = isset($m[4]) && trim($m[4]) !== '' ? trim($m[4]) : null;
        }

        $notes ??= null;
        if ($notes === null && preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/u', $name, $m) === 1) {
            $name = trim($m[1]);
            $notes = trim($m[2]);
        } elseif ($notes === null && preg_match('/^(.+?),\s*(.+)$/u', $name, $m) === 1 && mb_strlen($m[2]) < 100) {
            $name = trim($m[1]);
            $notes = trim($m[2]);
        }
        $name = preg_replace('/\b(optional|nach belieben|wahlweise)\b/iu', '', $name) ?? $name;
        $name = trim($name, " \t\n\r\0\x0B,;-");

        return $this->build($name, $quantity, $this->normalizer->parseQuantity($quantity), $unit, $notes, $optional, $group, $original, $sortOrder);
    }

    public function looksLikeIngredient(string $line): bool {
        $line = $this->withoutLeadingMarkers($line);
        if ($line === '' || mb_strlen($line) > 240) {
            return false;
        }
        if (preg_match('/^(?:\d+(?:[.,]\d+)?|\d+\/\d+|[¼½¾⅓⅔⅛⅜⅝⅞]|n\.?\s*b\.?|nach belieben|nach geschmack|to taste)\b/iu', $line) === 1) {
            return true;
        }
        if (preg_match('/^\d+\s*(?:kg|g|gr|mg|ml|cl|dl|l|cup|cups|tbsp|tsp|el|tl|essl(?:öffel)?|teel(?:öffel)?|tassen?|gramm|liter|oz|lb|stk|stück|zehen?|prisen?|bund|dosen?|scheiben?|pck|päckchen|becher)\b/iu', $line) === 1) {
            return true;
        }
        return preg_match('/\b(?:kg|g|gr|mg|ml|cl|dl|l|cup|cups|tbsp|tsp|el|tl|essl(?:öffel)?|teel(?:öffel)?|tassen?|gramm|liter|oz|lb|stk|stück|zehen?|prisen?|bund|dosen?|scheiben?|pck|päckchen|becher)\b/iu', $line) === 1;
    }

    private function withoutLeadingMarkers(string $line): string {
        $line = trim($line);
        // Captions commonly use food emoji as bullets (for example "🧅 1 cipolla").
        // Keep letters, numbers and fraction characters while removing presentation-only prefixes.
        return trim(preg_replace('/^[^\p{L}\p{N}¼½¾⅓⅔⅛⅜⅝⅞]+/u', '', $line) ?? $line);
    }

    /** @return array<string, mixed> */
    private function build(string $name, ?string $quantity, ?float $amount, ?string $unit, ?string $notes, bool $optional, ?string $group, string $original, int $sortOrder): array {
        return [
            'name' => trim($name),
            'originalText' => $original,
            'quantity' => $quantity,
            'amount' => $amount,
            'unit' => $unit,
            'notes' => $notes,
            'optional' => $optional,
            'group' => $group,
            'category' => null,
            'allergens' => [],
            'substitutes' => [],
            'sortOrder' => $sortOrder,
        ];
    }
}
