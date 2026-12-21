<?php

declare(strict_types=1);

namespace OCA\CookNest\Service;

final class DifficultyNormalizer {
    public function normalize(mixed $value): ?string {
        $value = mb_strtolower(trim((string)$value));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^[1-5]$/', $value) === 1) {
            return $value;
        }

        $value = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $value);
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;
        $value = trim($value);

        return match (true) {
            preg_match('/\b(?:very|extremely)\s+(?:difficult|hard)|\b(?:expert|profi|meister)|\bsehr\s+(?:schwer|anspruchsvoll|schwierig)/u', $value) === 1 => '5',
            preg_match('/\b(?:very\s+easy|beginner|anfaenger)|\bsehr\s+(?:einfach|leicht)|\bkinderleicht/u', $value) === 1 => '1',
            preg_match('/\b(?:difficult|hard|advanced|schwer|anspruchsvoll|schwierig|fortgeschritten)/u', $value) === 1 => '4',
            preg_match('/\b(?:easy|simple|low|einfach|leicht)/u', $value) === 1 => '2',
            preg_match('/\b(?:medium|moderate|normal|intermediate|mittel|normal)/u', $value) === 1 => '3',
            default => null,
        };
    }
}
