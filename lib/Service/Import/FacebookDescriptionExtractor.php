<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\Import;

/** Extracts the publicly exposed caption of a Facebook post or reel. */
final class FacebookDescriptionExtractor {
    /** @return array{title:string,description:string,image:?string} */
    public function extract(string $html): array {
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new \DOMXPath($dom);

        $title = $this->meta($xpath, 'property', 'og:title') ?? $this->meta($xpath, 'name', 'title') ?? '';
        $image = $this->meta($xpath, 'property', 'og:image') ?? $this->meta($xpath, 'property', 'og:image:url');
        $metadataCandidates = array_filter([
            $this->meta($xpath, 'property', 'og:description'),
            $this->meta($xpath, 'name', 'description'),
        ]);
        // Social pages include JSON for several unrelated posts in the initial
        // payload. Their longest `text` field can belong to a different reel.
        // Open Graph metadata is the canonical preview for the requested URL.
        $candidates = $metadataCandidates;
        if ($candidates === []) {
            preg_match_all('/"(?:message|caption|description|text)"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/su', $html, $matches);
            foreach ($matches[1] ?? [] as $encoded) {
                $decoded = json_decode('"' . $encoded . '"', true);
                if (is_string($decoded) && trim($decoded) !== '') {
                    $candidates[] = trim($decoded);
                }
            }
        }
        $description = '';
        foreach (array_unique($candidates) as $candidate) {
            if (!is_string($candidate) || trim($candidate) === '') {
                continue;
            }
            if ($description === '' || $this->score($candidate) > $this->score($description)) {
                $description = trim(html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return ['title' => $title, 'description' => $description, 'image' => $image];
    }

    /**
     * Social pages expose the same caption in og:title and og:description. Keep a single copy,
     * otherwise ingredients and steps are parsed (and later sent to the AI) twice.
     *
     * @return array{title:string,text:string}
     */
    public function compose(string $title, string $description): array {
        $title = trim($title);
        $description = trim($description);
        $description = preg_replace('/^[\d.,\sKkMm]+(?:likes?|mi piace)\b[^:]{0,250}:\s*["“]/iu', '', $description) ?? $description;
        $description = trim(preg_replace('/["”]\.?\s*$/u', '', $description) ?? $description);
        if ($title === '') {
            return ['title' => '', 'text' => $description];
        }
        $key = static fn (string $value): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value)) ?? '');
        $titleKey = $key($title);
        $descriptionKey = $key($description);
        $probe = mb_substr($titleKey, 0, 40);
        $descriptionProbe = mb_substr($descriptionKey, 0, 40);
        $same = mb_strlen($titleKey) > 120
            || ($probe !== '' && str_contains($descriptionKey, $probe))
            || ($descriptionProbe !== '' && str_contains($titleKey, $descriptionProbe));
        if ($same) {
            return ['title' => '', 'text' => mb_strlen($title) > mb_strlen($description) ? $title : $description];
        }
        return ['title' => $title, 'text' => $title . "\n\n" . $description];
    }

    private function meta(\DOMXPath $xpath, string $attribute, string $value): ?string {
        $node = $xpath->query('//meta[translate(@' . $attribute . ',"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="' . mb_strtolower($value) . '"]/@content')->item(0);
        $content = trim((string)($node?->nodeValue ?? ''));
        return $content === '' ? null : $content;
    }

    private function score(string $value): int {
        $score = mb_strlen($value);
        foreach (['ingredienti', 'ingredients', 'procedimento', 'preparazione', 'istruzioni', 'instructions'] as $marker) {
            if (mb_stripos($value, $marker) !== false) {
                $score += 1000;
            }
        }
        return $score;
    }
}
