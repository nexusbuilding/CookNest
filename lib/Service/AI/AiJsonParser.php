<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ImportException;

final class AiJsonParser {
    /** @return array<string, mixed> */
    public function parse(string $text): array {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text) ?? $text;
        $text = preg_replace('/\s*```$/', '', $text) ?? $text;
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end >= $start) {
            $text = substr($text, $start, $end - $start + 1);
        }
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new ImportException('The AI answered, but not with valid JSON. Please try again; small models sometimes fail at this and a larger model helps.', $e);
        }
        if (!is_array($decoded)) {
            throw new ImportException('The AI answered with data CookNest cannot use. Please try again or choose another model.');
        }
        return $decoded;
    }
}
