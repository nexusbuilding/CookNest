<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\Import;

use OCA\CookNest\Exception\ImportException;

final class UrlImporter implements ImporterInterface {
    public function __construct(private UrlFetcher $fetcher, private HtmlImporter $html, private JsonImporter $json, private TextImporter $text, private YoutubeImporter $youtube, private FacebookImporter $facebook, private InstagramImporter $instagram) {
    }

    public function supports(string $kind): bool {
        return $kind === 'url';
    }

    public function import(array $payload): ImportResult {
        $url = trim((string)($payload['url'] ?? ''));
        if ($url === '') {
            throw new ImportException('No URL was provided');
        }
        if ($this->youtube->supports($url)) {
            return $this->youtube->import($payload);
        }
        if ($this->facebook->supports($url)) {
            return $this->facebook->import($payload);
        }
        if ($this->instagram->supports($url)) {
            return $this->instagram->import($payload);
        }
        $download = $this->fetcher->fetch($url, (int)($payload['maxBytes'] ?? 3000000));
        $context = array_merge($payload, ['sourceUrl' => $download['finalUrl']]);
        if (str_contains($download['contentType'], 'json')) {
            $context['text'] = $download['body'];
            $result = $this->json->import($context);
            return new ImportResult($result->recipe, $result->sourceText, 'url-' . $result->strategy, $result->warnings);
        }
        if (str_contains($download['contentType'], 'html') || preg_match('/<html|<script|<article/i', $download['body']) === 1) {
            $context['html'] = $download['body'];
            $result = $this->html->import($context);
            return new ImportResult($result->recipe, $result->sourceText, 'url-' . $result->strategy, $result->warnings);
        }
        $context['text'] = $download['body'];
        $result = $this->text->import($context);
        return new ImportResult($result->recipe, $result->sourceText, 'url-' . $result->strategy, $result->warnings);
    }
}
