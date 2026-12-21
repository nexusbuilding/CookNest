<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\Import;

use OCA\CookNest\BackgroundJob\ProcessImportJob;
use OCA\CookNest\Db\ImportRepository;
use OCA\CookNest\Db\TaxonomyRepository;
use OCA\CookNest\Exception\ImportException;
use OCA\CookNest\Service\AI\AiProviderRegistry;
use OCA\CookNest\Service\DuplicateService;
use OCA\CookNest\Service\RecipeValidator;
use OCA\CookNest\Service\SettingsService;
use OCP\BackgroundJob\IJobList;

final class ImportManager {
    // Slow local models (e.g. Ollama on CPU) need far more than the interactive timeout.
    private const BACKGROUND_AI_TIMEOUT = 900;

    /** @var list<ImporterInterface> */
    private array $importers;

    public function __construct(
        TextImporter $text,
        UrlImporter $url,
        HtmlImporter $html,
        MarkdownImporter $markdown,
        JsonImporter $json,
        FileImporter $file,
        private MultiRecipeTextSplitter $multiRecipe,
        private AiProviderRegistry $ai,
        private RecipeNormalizer $normalizer,
        private RecipeValidator $validator,
        private DuplicateService $duplicates,
        private SettingsService $settings,
        private TaxonomyRepository $taxonomy,
        private ImportRepository $jobs,
        private IJobList $jobList,
    ) {
        $this->importers = [$url, $html, $markdown, $json, $file, $text];
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function preview(string $userId, string $kind, array $payload, bool $useAi = false, ?string $provider = null, bool $includeDuplicates = true): array {
        $payload['userId'] = $userId;
        $settings = $this->settings->get($userId);
        $payload['maxBytes'] ??= $settings['maxImportBytes'];
        $result = $this->importer($kind)->import($payload);
        $candidates = $this->multiRecipe->split($result, $kind, $payload);
        $previews = [];
        foreach ($candidates as $index => $candidate) {
            // A multi-recipe document can generate many previews. Looking up every
            // saved recipe for each one turns a single upload into thousands of DB reads.
            // Keep the duplicate hint for the primary preview and let the remaining
            // recipes render without delaying the request.
            // AI refinement is a network request that may take up to the provider timeout.
            // Apply it once for a multi-recipe source instead of serially blocking every preview.
            $previews[] = $this->previewResult($userId, $candidate, $payload, $useAi && (count($candidates) === 1 || $index === 0), $provider, $includeDuplicates && $index === 0);
        }
        $primary = $previews[0];
        $primary['previews'] = $previews;
        return $primary;
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function previewResult(string $userId, ImportResult $result, array $payload, bool $useAi, ?string $provider, bool $includeDuplicates): array {
        $recipe = $result->recipe;
        $strategy = $result->strategy;
        $warnings = $result->warnings;
        $taxonomy = $this->importTaxonomy($userId);

        if ($useAi && !$this->hasSocialRecipeEvidence($result)) {
            $warnings[] = 'AI refinement was skipped because the social post does not expose enough recipe data. Add the ingredients or instructions as text to import it safely.';
        } elseif ($useAi) {
            try {
                $recipe = $this->extractWithAi($userId, $recipe, $result->sourceText, (string)($payload['language'] ?? $recipe['language'] ?? 'en'), $provider, $taxonomy, 0);
                $strategy .= '+ai';
            } catch (\Throwable $e) {
                $warnings[] = $this->errorText($e);
            }
        }

        $recipe = $this->taxonomy->canonicalizeRecipeClassifications($recipe, $taxonomy);
        $recipe = $this->validator->validate($recipe);
        return [
            'recipe' => $recipe,
            'strategy' => $strategy,
            'warnings' => array_values(array_unique($warnings)),
            'refinementSource' => mb_substr($result->sourceText, 0, 120000),
            // Duplicate lookup relies on the active web session. Background jobs
            // run without one, so they intentionally defer this optional hint.
            'duplicates' => $includeDuplicates ? $this->duplicates->find($recipe) : [],
        ];
    }

    /** @param array<string, mixed> $recipe @param array<string, mixed> $taxonomy @return array<string, mixed> */
    private function extractWithAi(string $userId, array $recipe, string $sourceText, string $language, ?string $provider, array $taxonomy, int $minTimeout): array {
        $sourceText = mb_substr(trim($sourceText), 0, 120000);
        $preview = array_intersect_key($recipe, array_flip(['title', 'description', 'sourceName', 'sourceUrl', 'cuisine', 'mealType', 'cookingMethod', 'categories', 'tags']));
        $previewJson = json_encode($preview, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $aiSource = "DETERMINISTIC PREVIEW (tentative; review and correct every field, especially the title and classifications):\n{$previewJson}\n\nORIGINAL SOURCE:\n{$sourceText}";
        $attempts = 0;
        while (true) {
            try {
                $ai = $this->ai->extract($userId, $aiSource, $language, $provider, $taxonomy, $minTimeout);
                $ai = $this->normalizer->normalize($ai, isset($recipe['sourceUrl']) ? (string)$recipe['sourceUrl'] : null);
                foreach (['ingredients', 'steps'] as $field) {
                    if (($recipe[$field] ?? []) !== [] && ($ai[$field] ?? []) === []) {
                        throw (new ImportException('AI extraction did not return structured %s'))->withParams([$field]);
                    }
                }
                break;
            } catch (ImportException $e) {
                // Small local models occasionally emit incomplete or broken JSON.
                if (++$attempts >= 2 || (!str_contains($e->getMessage(), 'valid JSON') && !str_contains($e->getMessage(), 'did not return structured'))) {
                    throw $e;
                }
            }
        }
        $ai = $this->taxonomy->restrictRecipeClassifications($ai, $taxonomy);
        return $this->mergeExtracted($ai, $recipe);
    }

    /** @param array<string, mixed> $ai @param array<string, mixed> $fallback @return array<string, mixed> */
    private function mergeExtracted(array $ai, array $fallback): array {
        $title = trim((string)($ai['title'] ?? ''));
        if (!$this->usableTitle($title)) {
            $ai['title'] = $fallback['title'] ?? 'Importiertes Rezept';
        }
        foreach ($fallback as $field => $value) {
            if (!array_key_exists($field, $ai) || $ai[$field] === null || $ai[$field] === '' || $ai[$field] === [] || $ai[$field] === 0) {
                $ai[$field] = $value;
            }
        }
        return $ai;
    }

    /** @param array<string, mixed> $recipe @return array<string, mixed> */
    public function refinePreview(string $userId, array $recipe, string $language, ?string $provider, ?string $source = null, bool $background = false): array {
        if ($recipe === []) {
            throw new ImportException('No recipe preview was provided');
        }
        $taxonomy = $this->importTaxonomy($userId);
        $minTimeout = $background ? self::BACKGROUND_AI_TIMEOUT : 0;
        $sourceText = trim((string)$source);
        if ($sourceText === '') {
            $sourceText = $this->recipeAsSource($recipe);
        }
        $merged = $this->extractWithAi($userId, $recipe, $sourceText, $language, $provider, $taxonomy, $minTimeout);
        return $this->validator->validate($this->taxonomy->canonicalizeRecipeClassifications($merged, $taxonomy));
    }

    /** @param array<string, mixed> $recipe */
    private function recipeAsSource(array $recipe): string {
        $lines = [(string)($recipe['title'] ?? '')];
        foreach ((array)($recipe['ingredients'] ?? []) as $item) {
            $lines[] = is_array($item) ? trim((string)($item['originalText'] ?? $item['name'] ?? '')) : (string)$item;
        }
        foreach ((array)($recipe['steps'] ?? []) as $step) {
            $lines[] = is_array($step) ? (string)($step['text'] ?? '') : (string)$step;
        }
        return implode("\n", array_filter($lines, static fn (string $line): bool => trim($line) !== ''));
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function enqueue(string $userId, string $kind, array $payload, bool $useAi = false, ?string $provider = null, bool $schedule = true): array {
        if ($kind === 'file') {
            throw new ImportException('File imports must be processed synchronously');
        }
        $sourceRef = isset($payload['url']) ? (string)$payload['url'] : null;
        $job = $this->jobs->createJob($userId, $kind, $sourceRef, $useAi, $provider, $payload);
        if ($schedule) {
            $this->jobList->add(ProcessImportJob::class, ['jobId' => $job['id']]);
        }
        return $job;
    }

    /** @param list<array<string, mixed>> $previews @return array<string, mixed> */
    public function enqueueRefinement(string $userId, array $previews, string $language, ?string $provider): array {
        $previews = array_values(array_filter($previews, static fn (mixed $preview): bool => is_array($preview) && is_array($preview['recipe'] ?? null)));
        if ($previews === []) {
            throw new ImportException('No recipe previews were provided for AI refinement');
        }
        $firstRecipe = $previews[0]['recipe'];
        $sourceRef = isset($firstRecipe['sourceUrl']) ? (string)$firstRecipe['sourceUrl'] : (string)($firstRecipe['title'] ?? 'Recipe refinement');
        $job = $this->jobs->createJob($userId, 'refinement', $sourceRef, true, $provider, ['previews' => $previews, 'language' => $language]);
        $this->jobList->add(ProcessImportJob::class, ['jobId' => $job['id']]);
        return $job;
    }

    /** @return array<string, mixed> */
    public function processJob(int $jobId): array {
        $job = $this->jobs->getJob($jobId);
        if ($job === null) {
            throw new ImportException('Import job not found');
        }
        if ($job['status'] === 'complete' && is_array($job['result'])) {
            return $job['result'];
        }
        $this->jobs->markRunning($jobId, $job['kind'] === 'refinement' ? 'Preparing AI refinement' : 'Preparing import');
        try {
            $result = $job['kind'] === 'refinement'
                ? $this->processRefinementJob($jobId, $job)
                : $this->preview($job['userId'], $job['kind'], $job['payload'], $job['useAi'], $job['provider'], false);
            $this->jobs->markComplete($jobId, $result);
            return $result;
        } catch (\Throwable $e) {
            $this->jobs->markFailed($jobId, $this->errorText($e));
            throw $e;
        }
    }

    /** @return list<array<string, mixed>> */
    public function history(string $userId, int $limit = 50): array {
        return $this->jobs->listForUser($userId, $limit);
    }

    /** @return array<string, mixed> */
    public function job(string $userId, int $id): array {
        return $this->jobs->getJob($id, $userId) ?? throw new ImportException('Import job not found');
    }

    /** @return array<string, mixed> */
    public function processForUser(string $userId, int $id): array {
        $this->job($userId, $id);
        return $this->processJob($id);
    }

    public function deleteForUser(string $userId, int $id): void {
        $this->job($userId, $id);
        $this->jobs->deleteForUser($id, $userId);
    }

    /** @param array<string, mixed> $job @return array<string, mixed> */
    private function processRefinementJob(int $jobId, array $job): array {
        $previews = array_values(array_filter((array)($job['payload']['previews'] ?? []), static fn (mixed $preview): bool => is_array($preview) && is_array($preview['recipe'] ?? null)));
        if ($previews === []) {
            throw new ImportException('No recipe previews were provided for AI refinement');
        }
        $language = (string)($job['payload']['language'] ?? 'en');
        $total = count($previews);
        foreach ($previews as $index => $preview) {
            $position = $index + 1;
            $progress = 10 + (int)floor(($index / $total) * 80);
            $this->jobs->updateProgress($jobId, "Refining recipe {$position} of {$total}", $progress);
            try {
                $previews[$index]['recipe'] = $this->refinePreview((string)$job['userId'], $preview['recipe'], $language, is_string($job['provider'] ?? null) ? $job['provider'] : null, is_string($preview['refinementSource'] ?? null) ? $preview['refinementSource'] : null, true);
                $previews[$index]['strategy'] = (string)($preview['strategy'] ?? 'import') . '+ai';
            } catch (\Throwable $e) {
                $warnings = (array)($preview['warnings'] ?? []);
                $warnings[] = $this->errorText($e);
                $previews[$index]['warnings'] = array_values(array_unique($warnings));
            }
            unset($previews[$index]['refinementSource']);
            $this->jobs->updateProgress($jobId, "Validated recipe {$position} of {$total}", 10 + (int)floor(($position / $total) * 80));
        }
        $this->jobs->updateProgress($jobId, 'Finalizing AI refinement', 95);
        $primary = $previews[0];
        $primary['previews'] = $previews;
        return $primary;
    }

    private function importer(string $kind): ImporterInterface {
        foreach ($this->importers as $importer) {
            if ($importer->supports($kind)) {
                return $importer;
            }
        }
        throw (new ImportException('Unsupported import type: %s'))->withParams([$kind]);
    }

    /** @param array<string, mixed> $primary @param array<string, mixed> $fallback @return array<string, mixed> */
    private function merge(array $primary, array $fallback): array {
        foreach ($fallback as $key => $value) {
            if (!array_key_exists($key, $primary) || $primary[$key] === null || $primary[$key] === '' || $primary[$key] === [] || $primary[$key] === 0) {
                $primary[$key] = $value;
            }
        }
        foreach (['ingredients', 'steps', 'tools', 'tags', 'categories'] as $key) {
            if (($primary[$key] ?? []) === [] && ($fallback[$key] ?? []) !== []) {
                $primary[$key] = $fallback[$key];
            }
        }
        return $primary;
    }

    private function hasSocialRecipeEvidence(ImportResult $result): bool {
        if (!in_array($result->strategy, ['instagram-caption', 'facebook-description'], true)) {
            return true;
        }

        $ingredients = (array)($result->recipe['ingredients'] ?? []);
        $steps = (array)($result->recipe['steps'] ?? []);
        return count($ingredients) >= 2 || (count($ingredients) >= 1 && count($steps) >= 1);
    }

    /** @return array<string, mixed> */
    private function importTaxonomy(string $userId): array {
        $taxonomy = $this->taxonomy->listForUser($userId);
        if (($taxonomy['categories'] ?? []) === []) {
            $taxonomy['categories'] = array_map(static fn (string $name): array => ['name' => $name], ['Vorspeise', 'Hauptgericht', 'Beilage', 'Salat', 'Suppe', 'Dessert', 'Backen', 'Getränk']);
        }
        return $taxonomy;
    }

    private function usableTitle(string $title): bool {
        $title = trim($title);
        return $title !== '' && mb_strtolower($title) !== 'imported recipe' && mb_strlen($title) <= 120
            && preg_match('/\b(?:zutaten|ingredients|zubereitung|anleitung|instructions|directions)\b[^:\n]{0,80}:/iu', $title) !== 1;
    }

    private function errorText(\Throwable $e): string {
        return \OCP\Server::get(\OCA\CookNest\Service\ErrorMessages::class)->message($e, 'The AI service');
    }
}
