<?php

declare(strict_types=1);

namespace OCA\CookNest\Service;

final class TextNormalizer {
    private const FRACTIONS = [
        '¼' => 0.25,
        '½' => 0.5,
        '¾' => 0.75,
        '⅓' => 1 / 3,
        '⅔' => 2 / 3,
        '⅛' => 0.125,
        '⅜' => 0.375,
        '⅝' => 0.625,
        '⅞' => 0.875,
    ];

    /** @var array<string, string> */
    private const UNIT_ALIASES = [
        'g' => 'g', 'gr' => 'g', 'gramm' => 'g', 'gram' => 'g', 'grams' => 'g',
        'kg' => 'kg', 'kilo' => 'kg', 'kilogramm' => 'kg', 'kilogram' => 'kg', 'kilograms' => 'kg',
        'mg' => 'mg',
        'ml' => 'ml', 'milliliter' => 'ml', 'millilitre' => 'ml',
        'cl' => 'cl', 'dl' => 'dl',
        'l' => 'l', 'lt' => 'l', 'liter' => 'l', 'litre' => 'l', 'liters' => 'l',
        'tl' => 'TL', 'teeloffel' => 'TL', 'teeloeffel' => 'TL', 'tsp' => 'TL', 'teaspoon' => 'TL', 'teaspoons' => 'TL',
        'el' => 'EL', 'essloffel' => 'EL', 'essloeffel' => 'EL', 'tbsp' => 'EL', 'tablespoon' => 'EL', 'tablespoons' => 'EL',
        'tasse' => 'Tasse', 'tassen' => 'Tasse', 'cup' => 'Tasse', 'cups' => 'Tasse',
        'oz' => 'oz', 'ounce' => 'oz', 'ounces' => 'oz',
        'lb' => 'lb', 'lbs' => 'lb', 'pound' => 'lb', 'pounds' => 'lb',
        'stk' => 'Stk.', 'stuck' => 'Stk.', 'stueck' => 'Stk.', 'pc' => 'Stk.', 'pcs' => 'Stk.', 'piece' => 'Stk.', 'pieces' => 'Stk.',
        'zehe' => 'Zehe', 'zehen' => 'Zehe', 'clove' => 'Zehe', 'cloves' => 'Zehe',
        'prise' => 'Prise', 'prisen' => 'Prise', 'pinch' => 'Prise',
        'msp' => 'Msp.', 'messerspitze' => 'Msp.',
        'bund' => 'Bund', 'bunch' => 'Bund',
        'dose' => 'Dose', 'dosen' => 'Dose', 'can' => 'Dose', 'cans' => 'Dose',
        'pck' => 'Pck.', 'packung' => 'Pck.', 'packchen' => 'Pck.', 'paeckchen' => 'Pck.', 'package' => 'Pck.',
        'scheibe' => 'Scheibe', 'scheiben' => 'Scheibe', 'slice' => 'Scheibe', 'slices' => 'Scheibe',
        'n b' => 'to_taste', 'nach belieben' => 'to_taste', 'nach geschmack' => 'to_taste', 'to taste' => 'to_taste',
    ];


    public function normalizeName(string $value): string {
        $value = trim(mb_strtolower($value));
        $value = str_replace(['’', '`'], "'", $value);
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($transliterated) && $transliterated !== '') {
            $value = $transliterated;
        }
        $value = preg_replace('/[^a-z0-9]+/i', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    public function capitalizeLabel(string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        preg_match('/^./us', $value, $match);
        $first = $match[0] ?? $value[0];
        $upper = function_exists('mb_strtoupper') ? mb_strtoupper($first) : strtoupper(strtr($first, ['à' => 'À', 'è' => 'È', 'é' => 'É', 'ì' => 'Ì', 'ò' => 'Ò', 'ù' => 'Ù']));
        return $upper . substr($value, strlen($first));
    }

    public function normalizeUnit(?string $unit): ?string {
        if ($unit === null || trim($unit) === '') {
            return null;
        }
        $normalized = $this->normalizeName($unit);
        return self::UNIT_ALIASES[$normalized] ?? trim($unit);
    }

    public function parseQuantity(?string $quantity): ?float {
        if ($quantity === null) {
            return null;
        }
        $quantity = trim(str_replace(',', '.', $quantity));
        if ($quantity === '') {
            return null;
        }

        $unicodeTotal = 0.0;
        foreach (self::FRACTIONS as $symbol => $value) {
            if (str_contains($quantity, $symbol)) {
                $unicodeTotal += $value;
                $quantity = str_replace($symbol, '', $quantity);
            }
        }

        $quantity = trim($quantity);
        if ($quantity === '') {
            return $unicodeTotal > 0 ? $unicodeTotal : null;
        }

        $parts = preg_split('/\s+/', $quantity) ?: [];
        $total = $unicodeTotal;
        foreach ($parts as $part) {
            if (preg_match('/^(-?\d+)\/(\d+)$/', $part, $match) === 1 && (int)$match[2] !== 0) {
                $total += (int)$match[1] / (int)$match[2];
            } elseif (is_numeric($part)) {
                $total += (float)$part;
            }
        }

        return $total === 0.0 && !preg_match('/\b0(?:\.0+)?\b/', $quantity) ? null : $total;
    }

    public function parseDuration(mixed $value): int {
        if (is_int($value) || is_float($value)) {
            return max(0, (int)round((float)$value));
        }
        if (!is_string($value) || trim($value) === '') {
            return 0;
        }
        $value = trim($value);
        if (preg_match('/^P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/i', $value, $m) === 1) {
            return ((int)($m[1] ?? 0) * 1440) + ((int)($m[2] ?? 0) * 60) + (int)($m[3] ?? 0) + (int)ceil(((int)($m[4] ?? 0)) / 60);
        }
        $minutes = 0;
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(d|day|days|tag|tage|tagen|h|hr|hour|hours|std|stunde|stunden|min|mins|minute|minutes|minuten|s|sec|sek|second|seconds|sekunde|sekunden)/i', $value, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $number = (float)str_replace(',', '.', $match[1]);
                $unit = mb_strtolower($match[2]);
                $minutes += match ($unit) {
                    'd', 'day', 'days', 'tag', 'tage', 'tagen' => (int)round($number * 1440),
                    'h', 'hr', 'hour', 'hours', 'std', 'stunde', 'stunden' => (int)round($number * 60),
                    's', 'sec', 'sek', 'second', 'seconds', 'sekunde', 'sekunden' => (int)ceil($number / 60),
                    default => (int)round($number),
                };
            }
            return max(0, $minutes);
        }
        return is_numeric($value) ? max(0, (int)round((float)$value)) : 0;
    }

    public function slug(string $value): string {
        $slug = str_replace(' ', '-', $this->normalizeName($value));
        return trim($slug, '-') ?: 'recipe';
    }

    /** @return list<string> */
    public function normalizeStringList(mixed $values): array {
        if (is_string($values)) {
            $values = preg_split('/[,;\n]+/', $values) ?: [];
        }
        if (!is_array($values)) {
            return [];
        }
        $result = [];
        $seen = [];
        foreach ($values as $value) {
            if (is_array($value)) {
                $value = $value['name'] ?? '';
            }
            if (!is_scalar($value)) {
                continue;
            }
            $label = trim((string)$value);
            $key = $this->normalizeName($label);
            if ($label !== '' && $key !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $result[] = $label;
            }
        }
        return $result;
    }

    public function compactText(string $value): string {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[ \t]+/', ' ', $value) ?? $value;
        return trim(preg_replace('/\n{3,}/', "\n\n", $value) ?? $value);
    }
}
