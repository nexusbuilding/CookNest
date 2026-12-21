<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ValidationException;
use OCA\CookNest\Service\RecipeService;
use OCA\CookNest\Service\UserContext;

final class CookbookAssistantService {
    public function __construct(private AiProviderRegistry $ai, private RecipeService $recipes, private UserContext $userContext) {
    }

    /**
     * @param list<mixed> $history previous turns [{role: user|assistant, text}]
     * @return array<string, mixed>
     */
    public function answer(string $question, string $language, array $history = [], ?int $recipeId = null): array {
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
        if ($catalog === []) {
            throw new ValidationException('Add a recipe before using the cookbook assistant');
        }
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
        $result = $this->ai->answer($this->userContext->userId(), $question, $catalog, $language, $turns, $focus);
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
        return ['answer' => mb_substr(trim((string)($result['answer'] ?? '')), 0, 4000), 'recommendations' => $recommendations];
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
