<?php

declare(strict_types=1);

namespace OCA\CookNest\Service;

use OCA\CookNest\Exception\ValidationException;
use OCA\CookNest\Service\Import\JsonLdRecipeExtractor;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\Import\UrlFetcher;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Finds recipes on the web for the kitchen assistant.
 *
 * A configured search engine (self-hosted SearXNG or the Brave Search API) returns
 * candidate pages; the best ones are downloaded and only pages with a schema.org
 * Recipe are kept, so the assistant reasons about real ingredient lists instead of
 * search snippets.
 */
final class WebRecipeSearchService {
    private const MAX_RESULTS = 8;
    private const MAX_PAGES = 4;

    public function __construct(
        private SettingsService $settings,
        private IClientService $clients,
        private UrlFetcher $fetcher,
        private JsonLdRecipeExtractor $jsonLd,
        private RecipeNormalizer $normalizer,
        private LoggerInterface $logger,
        private ErrorMessages $errors,
    ) {
    }

    public function isConfigured(string $userId): bool {
        $config = $this->settings->webSearch($userId);
        return match ($config['provider']) {
            'searxng' => $config['endpoint'] !== '',
            'brave' => $config['apiKey'] !== '',
            default => false,
        };
    }

    /**
     * @return list<array{index:int,url:string,title:string,site:string,image:?string,description:string,ingredients:list<string>,totalTime:int,servings:int}>
     */
    public function search(string $userId, string $query, string $language = 'de'): array {
        $config = $this->settings->webSearch($userId);
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        if ($query === '') {
            return [];
        }
        $query = mb_substr($query, 0, 200);
        $hits = match ($config['provider']) {
            'searxng' => $this->searxng($config['endpoint'], $query, $language),
            'brave' => $this->brave($config['apiKey'], $query, $language),
            default => throw new ValidationException('Web search is not configured'),
        };

        $recipes = [];
        $pages = 0;
        foreach ($hits as $hit) {
            if ($pages >= self::MAX_PAGES || count($recipes) >= 3) {
                break;
            }
            $pages++;
            try {
                $page = $this->fetcher->fetch($hit['url'], 2_500_000, 8);
                $structured = $this->jsonLd->extract($page['body']);
                if ($structured === null) {
                    continue;
                }
                $recipe = $this->normalizer->normalize($structured, $page['finalUrl']);
                $ingredients = array_values(array_filter(array_map(
                    static fn (array $item): string => trim(implode(' ', array_filter([(string)($item['quantity'] ?? ''), ($item['unit'] ?? '') === 'to_taste' ? '' : (string)($item['unit'] ?? ''), (string)($item['name'] ?? '')]))),
                    is_array($recipe['ingredients'] ?? null) ? $recipe['ingredients'] : [],
                )));
                if ($ingredients === []) {
                    continue;
                }
                $recipes[] = [
                    'index' => count($recipes) + 1,
                    'url' => $hit['url'],
                    'title' => mb_substr(trim((string)($recipe['title'] ?? $hit['title'])), 0, 200),
                    'site' => (string)(parse_url($hit['url'], PHP_URL_HOST) ?: ''),
                    'image' => is_string($recipe['imagePath'] ?? null) ? $recipe['imagePath'] : $hit['image'],
                    'description' => mb_substr(trim((string)($recipe['description'] ?? $hit['description'])), 0, 300),
                    'ingredients' => array_slice($ingredients, 0, 30),
                    'totalTime' => (int)($recipe['totalTime'] ?? 0),
                    'servings' => (int)($recipe['servings'] ?? 0),
                ];
            } catch (\Throwable $e) {
                $this->logger->debug('CookNest web recipe candidate skipped: ' . $e->getMessage(), ['app' => 'cooknest']);
            }
        }
        return $recipes;
    }

    /**
     * Checks the configured search service with a sample query.
     *
     * @return array{ok:bool,provider:string,seconds:float,results:int,recipes:int,example:?string}
     */
    public function test(string $userId, string $language = 'de'): array {
        $config = $this->settings->webSearch($userId);
        if (!$this->isConfigured($userId)) {
            throw new ValidationException('Web search is not set up yet. Choose SearXNG or Brave Search in the CookNest settings.');
        }
        $start = microtime(true);
        $query = str_starts_with($language, 'de') ? 'Rezept Pfannkuchen' : 'pancake recipe';
        $hits = $config['provider'] === 'brave' ? $this->brave($config['apiKey'], $query, $language) : $this->searxng($config['endpoint'], $query, $language);
        $recipes = $hits === [] ? [] : $this->search($userId, $query, $language);
        return [
            'ok' => true,
            'provider' => $config['provider'] === 'brave' ? 'Brave Search' : 'SearXNG',
            'seconds' => round(microtime(true) - $start, 1),
            'results' => count($hits),
            'recipes' => count($recipes),
            'example' => $recipes[0]['title'] ?? ($hits[0]['title'] ?? null),
        ];
    }

    /** @return list<array{url:string,title:string,description:string,image:?string}> */
    private function searxng(string $endpoint, string $query, string $language): array {
        $base = rtrim($endpoint, '/');
        if (!str_ends_with($base, '/search')) {
            $base .= '/search';
        }
        $payload = $this->getJson($base, ['q' => $query, 'format' => 'json', 'language' => $language, 'safesearch' => 1], []);
        return $this->hits($payload['results'] ?? [], static fn (array $item): array => [
            'url' => (string)($item['url'] ?? ''),
            'title' => (string)($item['title'] ?? ''),
            'description' => (string)($item['content'] ?? ''),
            'image' => is_string($item['img_src'] ?? null) && $item['img_src'] !== '' ? $item['img_src'] : (is_string($item['thumbnail'] ?? null) ? $item['thumbnail'] : null),
        ]);
    }

    /** @return list<array{url:string,title:string,description:string,image:?string}> */
    private function brave(string $apiKey, string $query, string $language): array {
        $payload = $this->getJson('https://api.search.brave.com/res/v1/web/search', [
            'q' => $query,
            'count' => self::MAX_RESULTS,
            'search_lang' => $language,
            'safesearch' => 'moderate',
        ], ['X-Subscription-Token' => $apiKey]);
        return $this->hits($payload['web']['results'] ?? [], static fn (array $item): array => [
            'url' => (string)($item['url'] ?? ''),
            'title' => strip_tags((string)($item['title'] ?? '')),
            'description' => strip_tags((string)($item['description'] ?? '')),
            'image' => is_string($item['thumbnail']['src'] ?? null) ? $item['thumbnail']['src'] : null,
        ]);
    }

    /** @param callable(array<string,mixed>):array{url:string,title:string,description:string,image:?string} $map @return list<array{url:string,title:string,description:string,image:?string}> */
    private function hits(mixed $items, callable $map): array {
        $hits = [];
        $seen = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $hit = $map($item);
            $scheme = mb_strtolower((string)parse_url($hit['url'], PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true) || isset($seen[$hit['url']]) || $this->isVideoOrSocial($hit['url'])) {
                continue;
            }
            $seen[$hit['url']] = true;
            $hits[] = $hit;
            if (count($hits) >= self::MAX_RESULTS) {
                break;
            }
        }
        return $hits;
    }

    private function isVideoOrSocial(string $url): bool {
        $host = mb_strtolower((string)parse_url($url, PHP_URL_HOST));
        foreach (['youtube.com', 'youtu.be', 'instagram.com', 'facebook.com', 'tiktok.com', 'pinterest.', 'reddit.com', 'x.com', 'twitter.com'] as $blocked) {
            if (str_contains($host, $blocked)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, scalar> $query @param array<string, string> $headers @return array<string, mixed> */
    private function getJson(string $endpoint, array $query, array $headers): array {
        try {
            $response = $this->clients->newClient()->get($endpoint, [
                'query' => $query,
                'headers' => array_merge(['Accept' => 'application/json', 'User-Agent' => 'CookNest/1.0 recipe search'], $headers),
                'timeout' => 15,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            throw $this->errors->explain($e, $this->settings->webSearchLabel($endpoint)) ?? $e;
        }
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw $this->errors->httpError($this->settings->webSearchLabel($endpoint), $response->getStatusCode(), $this->errors->detail((string)$response->getBody()));
        }
        $payload = json_decode((string)$response->getBody(), true);
        if (!is_array($payload)) {
            throw (new ValidationException('%s did not answer with JSON. For SearXNG, enable the json format in settings.yml.'))->withParams([$this->settings->webSearchLabel($endpoint)]);
        }
        return $payload;
    }
}
