<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ImportException;
use OCA\CookNest\Exception\CookNestException;
use OCA\CookNest\Service\ErrorMessages;
use OCA\CookNest\Service\SettingsService;

final class AiProviderRegistry {
    /** @var list<AiProviderInterface> */
    private array $providers;

    public function __construct(
        NextcloudTaskProvider $nextcloud,
        OpenAiCompatibleProvider $openAi,
        AnthropicProvider $anthropic,
        GeminiProvider $gemini,
        private SettingsService $settings,
        private ErrorMessages $errors,
    ) {
        $this->providers = [$nextcloud, $openAi, $anthropic, $gemini];
    }

    /** @return array<string, mixed> */
    public function extract(string $userId, string $text, string $language, ?string $providerOverride = null, array $taxonomy = [], int $minTimeout = 0): array {
        $config = $this->settings->ai($userId);
        $config['timeout'] = max((int)($config['timeout'] ?? 90), $minTimeout);
        $providerId = $providerOverride !== null && $providerOverride !== '' ? $providerOverride : (string)$config['provider'];
        if ($providerId === 'disabled') {
            throw new ImportException('AI extraction is disabled');
        }
        $config['provider'] = $providerId;
        $config['userId'] = $userId;
        $config['taxonomy'] = $taxonomy;
        foreach ($this->providers as $provider) {
            if ($provider->supports($providerId)) {
                return $this->run($provider, $config, $text, $language);
            }
        }
        throw (new ImportException('Unsupported AI provider: %s'))->withParams([$providerId]);
    }

    /** @param list<array<string, mixed>> $recipes @param array<string, mixed> $preferences @return array<string, mixed> */
    public function plan(string $userId, array $recipes, string $from, string $to, array $preferences): array {
        $config = $this->settings->ai($userId);
        $providerId = (string)$config['provider'];
        if ($providerId === 'disabled') {
            throw new ImportException('AI meal planning is disabled');
        }
        $config['userId'] = $userId;
        foreach ($this->providers as $provider) {
            if ($provider->supports($providerId)) {
                $config['planner'] = ['recipes' => $recipes, 'from' => $from, 'to' => $to, 'preferences' => $preferences];
                return $this->run($provider, $config, '', 'de');
            }
        }
        throw (new ImportException('Unsupported AI provider: %s'))->withParams([$providerId]);
    }

    /** @param array<string, mixed> $recipe @return array<string, mixed> */
    public function refine(string $userId, array $recipe, string $language, array $taxonomy = [], ?string $providerOverride = null): array {
        $config = $this->settings->ai($userId);
        $providerId = $providerOverride !== null && $providerOverride !== '' ? $providerOverride : (string)$config['provider'];
        if ($providerId === 'disabled') {
            throw new ImportException('AI refinement is disabled');
        }
        $config['provider'] = $providerId;
        $config['userId'] = $userId;
        $config['refinement'] = $recipe;
        $config['taxonomy'] = $taxonomy;
        foreach ($this->providers as $provider) {
            if ($provider->supports($providerId)) {
                return $this->run($provider, $config, '', $language);
            }
        }
        throw (new ImportException('Unsupported AI provider: %s'))->withParams([$providerId]);
    }

    /** @param array<string, mixed> $recipe @return array<string, mixed> */
    public function refineImport(string $userId, array $recipe, string $language, array $taxonomy = [], ?string $providerOverride = null, ?string $source = null, int $minTimeout = 0): array {
        $config = $this->settings->ai($userId);
        $config['timeout'] = max((int)($config['timeout'] ?? 90), $minTimeout);
        $providerId = $providerOverride !== null && $providerOverride !== '' ? $providerOverride : (string)$config['provider'];
        if ($providerId === 'disabled') {
            throw new ImportException('AI refinement is disabled');
        }
        $config['provider'] = $providerId;
        $config['userId'] = $userId;
        $config['importRefinement'] = ['recipe' => $recipe, 'source' => mb_substr(trim((string)$source), 0, 120000)];
        $config['taxonomy'] = $taxonomy;
        foreach ($this->providers as $provider) {
            if ($provider->supports($providerId)) {
                return $this->run($provider, $config, '', $language);
            }
        }
        throw (new ImportException('Unsupported AI provider: %s'))->withParams([$providerId]);
    }

    /**
     * @param list<array<string, mixed>> $recipes
     * @param list<array{role:string,text:string}> $history
     * @param array<string, mixed>|null $focus
     * @param array{web?:list<array<string,mixed>>,create?:bool} $extra web search results and intent hints
     * @return array<string, mixed>
     */
    public function answer(string $userId, string $question, array $recipes, string $language, array $history = [], ?array $focus = null, array $extra = []): array {
        $config = $this->settings->ai($userId);
        $providerId = (string)$config['provider'];
        if ($providerId === 'disabled') {
            throw new ImportException('The cookbook assistant requires an enabled AI provider');
        }
        $config['userId'] = $userId;
        $config['assistant'] = ['question' => $question, 'recipes' => $recipes, 'history' => $history, 'focus' => $focus, 'web' => $extra['web'] ?? null, 'create' => (bool)($extra['create'] ?? false)];
        foreach ($this->providers as $provider) {
            if ($provider->supports($providerId)) {
                return $this->run($provider, $config, '', $language);
            }
        }
        throw (new ImportException('Unsupported AI provider: %s'))->withParams([$providerId]);
    }

    /**
     * Calls the provider and turns network or HTTP failures into explanations
     * that name the configured service and address.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function run(AiProviderInterface $provider, array $config, string $text, string $language): array {
        if (function_exists('set_time_limit')) {
            // Local models can be slow; PHP must not abort before the configured AI timeout.
            @set_time_limit(max(120, (int)($config['timeout'] ?? 90) + 60));
        }
        try {
            return $provider->extractRecipe($text, $language, $config);
        } catch (CookNestException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $explained = $this->errors->explain($e, $this->serviceName((string)($config['provider'] ?? '')));
            throw $explained ?? $e;
        }
    }

    private function serviceName(string $provider): string {
        return match ($provider) {
            'nextcloud' => 'Nextcloud Assistant',
            'openai' => 'OpenAI',
            'openrouter' => 'OpenRouter',
            'ollama' => 'Ollama',
            'localai' => 'LocalAI',
            'mistral' => 'Mistral',
            'anthropic' => 'Anthropic',
            'gemini' => 'Google Gemini',
            default => 'The AI service',
        };
    }
}
