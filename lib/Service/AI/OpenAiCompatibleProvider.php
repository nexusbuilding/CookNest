<?php

declare(strict_types=1);

namespace OCA\CookNest\Service\AI;

use OCA\CookNest\Exception\ImportException;
use OCP\Http\Client\IClientService;

final class OpenAiCompatibleProvider implements AiProviderInterface {
    private const PROVIDERS = ['openai', 'openrouter', 'ollama', 'localai', 'mistral', 'custom'];

    public function __construct(
        private IClientService $clients,
        private AiPromptFactory $prompts,
        private AiJsonParser $json,
        private HttpResponseDecoder $responses,
    ) {
    }

    public function supports(string $provider): bool {
        return in_array($provider, self::PROVIDERS, true);
    }

    public function extractRecipe(string $text, string $language, array $config): array {
        $provider = (string)($config['provider'] ?? 'openai');
        $endpoint = rtrim((string)($config['endpoint'] ?? ''), '/');
        if ($endpoint === '') {
            $endpoint = match ($provider) {
                'openai' => 'https://api.openai.com/v1',
                'openrouter' => 'https://openrouter.ai/api/v1',
                'ollama' => 'http://127.0.0.1:11434/v1',
                'localai' => 'http://127.0.0.1:8080/v1',
                'mistral' => 'https://api.mistral.ai/v1',
                default => throw new ImportException('An AI endpoint is required'),
            };
        }
        if ($provider === 'ollama' && preg_match('~/(?:v1|api/generate|api/chat)$~i', $endpoint) !== 1 && preg_match('~^https?://ollama\.com$~i', $endpoint) !== 1) {
            // "http://host:11434" is what people copy from Ollama; its OpenAI-compatible API lives under /v1.
            $endpoint .= '/v1';
        }
        $nativeOllama = $provider === 'ollama' && preg_match('~/api/generate$~i', $endpoint) === 1;
        if ($provider === 'ollama' && preg_match('~^https?://ollama\.com$~i', $endpoint) === 1) {
            $endpoint .= '/api/generate';
            $nativeOllama = true;
        }
        $model = trim((string)($config['model'] ?? ''));
        if ($model === '') {
            throw new ImportException('An AI model is required');
        }
        $headers = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
        $key = trim((string)($config['apiKey'] ?? ''));
        if ($key !== '') {
            $headers['Authorization'] = 'Bearer ' . $key;
        }
        if ($provider === 'openrouter') {
            $headers['X-Title'] = 'CookNest for Nextcloud';
        }
        $temperature = (float)str_replace(',', '.', (string)($config['temperature'] ?? 0.1));
        $prompt = isset($config['assistant']) && is_array($config['assistant'])
            ? $this->prompts->assistantFromConfig($config['assistant'], $language)
            : (isset($config['planner']) && is_array($config['planner'])
            ? $this->prompts->mealPlan($config['planner']['recipes'] ?? [], (string)($config['planner']['from'] ?? ''), (string)($config['planner']['to'] ?? ''), (array)($config['planner']['preferences'] ?? []))
            : (isset($config['importRefinement']) && is_array($config['importRefinement']) ? $this->prompts->importRefinement($config['importRefinement'], $language, (array)($config['taxonomy'] ?? [])) : (isset($config['refinement']) && is_array($config['refinement']) ? $this->prompts->refinement($config['refinement'], $language, (array)($config['taxonomy'] ?? [])) : $this->prompts->recipe($text, $language, (array)($config['taxonomy'] ?? [])))));
        $payload = $nativeOllama
            ? [
                'model' => $model,
                'prompt' => (isset($config['assistant']) ? '' : "You are a precise culinary data extraction engine.\n\n") . $prompt,
                'stream' => false,
                'think' => (bool)($config['useThinking'] ?? false),
                'format' => 'json',
                'keep_alive' => (string)($config['keepAlive'] ?? '1m'),
                // Ollama defaults to a 4k window and silently drops the start of longer prompts.
                // num_thread keeps CPU-only NAS hosts responsive: by default Ollama uses every core.
                'options' => ['temperature' => $temperature, 'num_ctx' => max(4096, (int)($config['contextSize'] ?? 8192)), 'num_thread' => max(1, (int)($config['threads'] ?? 4))],
            ]
            : [
                'model' => $model,
                'temperature' => $temperature,
                'messages' => [
                    ['role' => 'system', 'content' => isset($config['assistant']) ? 'You are a warm, knowledgeable kitchen assistant. You always give complete, concrete answers in one reply and return exactly the requested JSON object.' : 'You are a precise culinary data extraction engine.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ];
        if (!$nativeOllama && in_array($provider, ['openai', 'openrouter', 'mistral', 'ollama', 'localai'], true)) {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        $response = $this->clients->newClient()->post($nativeOllama ? $endpoint : $endpoint . '/chat/completions', [
            'headers' => $headers,
            'body' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'timeout' => (int)($config['timeout'] ?? 90),
        ]);
        $body = $this->responses->json($response, $this->serviceName($provider));
        $content = $nativeOllama
            ? ($body['response'] ?? null)
            : ($body['choices'][0]['message']['content'] ?? null);
        if (!is_string($content)) {
            throw (new ImportException('%s returned an unexpected response'))->withParams([$this->serviceName($provider)]);
        }
        return $this->json->parse($content);
    }

    private function serviceName(string $provider): string {
        return match ($provider) {
            'openai' => 'OpenAI',
            'openrouter' => 'OpenRouter',
            'ollama' => 'Ollama',
            'localai' => 'LocalAI',
            'mistral' => 'Mistral',
            default => 'The AI service',
        };
    }
}
