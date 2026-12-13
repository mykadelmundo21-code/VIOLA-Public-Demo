<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\DTOs\AiResponse;
use App\Services\Ai\PromptBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class OpenAiProvider implements AiProviderInterface
{
    public function __construct(
        protected PromptBuilder $promptBuilder,
    ) {}

    public function getName(): string
    {
        return 'openai';
    }

    public function enhance(AiEnhanceRequest $request): AiResponse
    {
        $apiKey = config('ai.providers.openai.api_key');
        $model = config('ai.providers.openai.model');
        $baseUrl = rtrim((string) config('ai.providers.openai.base_url', 'https://api.openai.com/v1'), '/');
        $timeout = (int) config('ai.providers.openai.timeout', 20);

        if (empty($apiKey)) {
            throw new RuntimeException('OpenAI API key is not configured. Please set OPENAI_API_KEY in your .env file.');
        }

        if (empty($model)) {
            throw new RuntimeException('OpenAI model is not configured. Please set OPENAI_MODEL in your .env file.');
        }

        $systemInstruction = $this->promptBuilder->getSystemInstruction();
        $userPrompt = $this->promptBuilder->buildPrompt($request);

        $temperature = $request->temperature ?? (float) config('ai.defaults.temperature', 0.3);
        $maxTokens = $request->maxTokens ?? (int) config('ai.defaults.max_tokens', 1024);

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];

        $response = Http::timeout($timeout)
            ->withToken($apiKey)
            ->post("{$baseUrl}/chat/completions", $payload);

        if ($response->failed()) {
            Log::error('OpenAI API request failed', [
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new RuntimeException("OpenAI API request failed with status {$response->status()}.");
        }

        $data = $response->json();
        $text = $data['choices'][0]['message']['content'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('OpenAI returned an empty or invalid response.');
        }

        $promptTokens = $data['usage']['prompt_tokens'] ?? null;
        $completionTokens = $data['usage']['completion_tokens'] ?? null;
        $finishReason = $data['choices'][0]['finish_reason'] ?? null;

        return new AiResponse(
            text: trim($text),
            provider: $this->getName(),
            model: (string) $model,
            promptTokens: $promptTokens ? (int) $promptTokens : null,
            completionTokens: $completionTokens ? (int) $completionTokens : null,
            finishReason: $finishReason ? (string) $finishReason : null,
        );
    }
}
