<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ValidationException;
use OCA\CookNest\Service\Import\RecipeNormalizer;
use OCA\CookNest\Service\RecipeService;
use OCA\CookNest\Service\UserContext;
use OCA\CookNest\Service\WebRecipeSearchService;
use Psr\Log\LoggerInterface;

final class CookbookAssistantService {
    public function __construct(
        private AiProviderRegistry $ai,
        private RecipeService $recipes,
        private UserContext $userContext,
        private WebRecipeSearchService $web,
        private RecipeNormalizer $normalizer,
        private LoggerInterface $logger,
        private \OCA\CookNest\Service\ErrorMessages $errors,
    ) {
    }

    /** @return array{webSearch:bool} */
    public function capabilities(): array {
        return ['webSearch' => $this->web->isConfigured($this->userContext->userId())];
    }

    /**
     * @param list<mixed> $history previous turns [{role: user|assistant, text}]
     * @param bool $searchWeb look for matching recipes on the internet first
     * @param bool $create the user wants a newly created dish from their ingredients
     * @return array<string, mixed>
     */
    public function answer(string $question, string $language, array $history = [], ?int $recipeId = null, bool $searchWeb = false, bool $create = false): array {
        $question = trim($question);
        if ($question === '') {
            throw new ValidationException('Ask a question about your cookbook');
        }
        if (mb_strlen($question) > 1000) {
            throw new ValidationException('The question is too long');
        }
        $recipes = $this->recipes->list(['sort' => 'updated_at', 'direction' => 'DESC'], 50);
        $images = [];
        $catalog = array_map(function (array $recipe) use (&$images): array {
            $detail = $this->recipes->get((int)$recipe['id']);
            $images[(int)$detail['id']] = $detail['imagePath'] ?? null;
            return $this->catalogEntry($detail);
        }, $recipes);
        $focus = null;
        if ($recipeId !== null && $recipeId > 0) {
            $focus = $this->focusEntry($this->recipes->get($recipeId));
        }
        $turns = [];
        foreach (array_slice($history, -8) as $turn) {
            if (is_array($turn) && trim((string)($turn['text'] ?? '')) !== '') {
                $turns[] = ['role' => ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user', 'text' => mb_substr((string)$turn['text'], 0, 1500)];
            }
        }
        $userId = $this->userContext->userId();
        $web = null;
        $webError = null;
        if ($searchWeb) {
            if (!$this->web->isConfigured($userId)) {
                $webError = $this->errors->message(new ValidationException('Web search is not set up yet. Choose SearXNG or Brave Search in the CookNest settings.'));
            } else {
                try {
                    $web = $this->web->search($userId, $this->searchQuery($question, $language), $language);
                } catch (\Throwable $e) {
                    $this->logger->warning('CookNest web recipe search failed: ' . $e->getMessage(), ['app' => 'cooknest']);
                    $webError = $this->errors->message($e, 'The web search');
                    $web = [];
                }
            }
        }
        $result = $this->ai->answer($userId, $question, $catalog, $language, $turns, $focus, [
            'web' => $web === null ? null : array_map(static fn (array $item): array => array_diff_key($item, ['image' => true]), $web),
            'create' => $create,
        ]);
        $byId = [];
        foreach ($catalog as $recipe) {
            $byId[(int)$recipe['id']] = $recipe;
        }
        $recommendations = [];
        foreach (is_array($result['recommendations'] ?? null) ? $result['recommendations'] : [] as $item) {
            $id = (int)(is_array($item) ? ($item['recipeId'] ?? 0) : 0);
            if ($id > 0 && isset($byId[$id]) && count($recommendations) < 8) {
                $recommendations[] = ['recipe' => $byId[$id] + ['imagePath' => $images[$id] ?? null], 'reason' => mb_substr(trim((string)($item['reason'] ?? '')), 0, 300)];
            }
        }
        $webRecommendations = [];
        $webByIndex = [];
        foreach ($web ?? [] as $item) {
            $webByIndex[(int)$item['index']] = $item;
        }
        foreach (is_array($result['webRecommendations'] ?? null) ? $result['webRecommendations'] : [] as $item) {
            $index = (int)(is_array($item) ? ($item['index'] ?? 0) : 0);
            if (isset($webByIndex[$index]) && count($webRecommendations) < 5) {
                $webRecommendations[] = ['result' => $webByIndex[$index], 'reason' => mb_substr(trim((string)($item['reason'] ?? '')), 0, 300)];
                unset($webByIndex[$index]);
            }
        }

        return [
            'answer' => mb_substr(trim((string)($result['answer'] ?? '')), 0, 4000),
            'recommendations' => $recommendations,
            'webRecommendations' => $webRecommendations,
            'webSearched' => $web !== null,
            'webError' => $webError,
            'generatedRecipe' => $this->generatedRecipe($result['generatedRecipe'] ?? null, $language),
        ];
    }

    /**
     * Turns the model's draft into a regular, editable recipe structure.
     *
     * @return array<string, mixed>|null
     */
    private function generatedRecipe(mixed $draft, string $language): ?array {
        if (!is_array($draft) || trim((string)($draft['title'] ?? '')) === '') {
            return null;
        }
        $ingredients = array_values(array_filter(array_map(
            static fn (mixed $line): string => is_array($line) ? trim(implode(' ', array_map('strval', array_filter([$line['quantity'] ?? null, $line['unit'] ?? null, $line['name'] ?? null])))) : trim((string)$line),
            is_array($draft['ingredients'] ?? null) ? array_slice($draft['ingredients'], 0, 40) : [],
        )));
        $steps = [];
        foreach (is_array($draft['steps'] ?? null) ? array_slice($draft['steps'], 0, 30) : [] as $step) {
            $text = trim((string)(is_array($step) ? ($step['text'] ?? '') : $step));
            if ($text === '') {
                continue;
            }
            $minutes = is_array($step) && is_numeric($step['timerMinutes'] ?? null) ? (int)$step['timerMinutes'] : 0;
            $steps[] = ['text' => mb_substr($text, 0, 2000), 'timerSeconds' => $minutes > 0 ? min($minutes, 1440) * 60 : null];
        }
        if ($ingredients === [] || $steps === []) {
            return null;
        }
        $recipe = $this->normalizer->normalize([
            'title' => mb_substr(trim((string)$draft['title']), 0, 200),
            'description' => mb_substr(trim((string)($draft['description'] ?? '')), 0, 1000),
            'language' => $language,
            'servings' => max(1, min(50, (int)($draft['servings'] ?? 2))),
            'prepTime' => max(0, (int)($draft['prepTime'] ?? 0)),
            'cookTime' => max(0, (int)($draft['cookTime'] ?? 0)),
            'difficulty' => is_numeric($draft['difficulty'] ?? null) ? (string)max(1, min(5, (int)$draft['difficulty'])) : null,
            'ingredients' => $ingredients,
            'steps' => $steps,
            'tags' => array_values(array_filter(array_map(static fn (mixed $tag): string => mb_substr(trim((string)$tag), 0, 60), is_array($draft['tags'] ?? null) ? array_slice($draft['tags'], 0, 6) : []))),
        ], null);
        $recipe['sourceName'] = 'CookNest Kochassistent';
        $recipe['status'] = 'published';
        $recipe['missing'] = array_values(array_filter(array_map(static fn (mixed $item): string => mb_substr(trim((string)$item), 0, 120), is_array($draft['missing'] ?? null) ? array_slice($draft['missing'], 0, 12) : [])));
        return $recipe;
    }

    private function searchQuery(string $question, string $language): string {
        $word = str_starts_with($language, 'de') ? 'Rezept' : 'recipe';
        $query = preg_replace('/\b(?:ich habe|habe ich|noch|was kann ich|daraus|kochen|machen|bitte|im internet|such(?:e|en)?|finde?|mir|mit|und|ein|eine|einen|rezept(?:e)?|i have|what can i|cook|make|please|search|find|the|a|with|and)\b|[?!.:]/iu', ' ', $question) ?? $question;
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        return $word . ' ' . ($query !== '' ? mb_substr($query, 0, 150) : mb_substr($question, 0, 150));
    }

    /** @param array<string, mixed> $recipe @return array<string, mixed> */
    private function focusEntry(array $recipe): array {
        return [
            'id' => (int)$recipe['id'],
            'title' => (string)$recipe['title'],
            'description' => (string)($recipe['description'] ?? ''),
            'servings' => (int)($recipe['servings'] ?? 0),
            'prepTime' => (int)($recipe['prepTime'] ?? 0),
            'cookTime' => (int)($recipe['cookTime'] ?? 0),
            'ingredients' => array_map(static fn (array $item): string => trim(implode(' ', array_filter([(string)($item['quantity'] ?? ''), (string)($item['unit'] ?? ''), (string)($item['name'] ?? ''), ($item['notes'] ?? '') !== '' && ($item['notes'] ?? null) !== null ? '(' . $item['notes'] . ')' : '']))), is_array($recipe['ingredients'] ?? null) ? $recipe['ingredients'] : []),
            'steps' => array_map(static fn (array $step): string => (string)($step['text'] ?? ''), is_array($recipe['steps'] ?? null) ? $recipe['steps'] : []),
            'notes' => (string)($recipe['notes'] ?? ''),
        ];
    }

    /** @param array<string, mixed> $recipe @return array<string, mixed> */
    private function catalogEntry(array $recipe): array {
        return [
            'id' => (int)$recipe['id'], 'title' => (string)$recipe['title'], 'description' => (string)($recipe['description'] ?? ''),
            'ingredients' => array_map(static fn (array $item): string => (string)($item['name'] ?? ''), is_array($recipe['ingredients'] ?? null) ? $recipe['ingredients'] : []),
            'categories' => array_map(static fn (array $item): string => (string)($item['name'] ?? ''), is_array($recipe['categories'] ?? null) ? $recipe['categories'] : []),
            'tags' => array_map(static fn (array $item): string => (string)($item['name'] ?? ''), is_array($recipe['tags'] ?? null) ? $recipe['tags'] : []),
            'totalTime' => (int)($recipe['totalTime'] ?? 0), 'servings' => (int)($recipe['servings'] ?? 0), 'difficulty' => $recipe['difficulty'] ?? null,
        ];
    }
}
