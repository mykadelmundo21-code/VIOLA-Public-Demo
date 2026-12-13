<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\DTOs\AiResponse;
use App\Services\Ai\PromptBuilder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GeminiProvider implements AiProviderInterface
{
    public function __construct(
        protected PromptBuilder $promptBuilder,
    ) {}

    public function getName(): string
    {
        return 'gemini';
    }

    public function enhance(AiEnhanceRequest $request): AiResponse
    {
        $apiKey = config('ai.providers.gemini.api_key');
        $model = config('ai.providers.gemini.model');
        $baseUrl = rtrim((string) config('ai.providers.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = (int) config('ai.providers.gemini.timeout', 20);

        if (empty($apiKey)) {
            throw new RuntimeException('Gemini API key is not configured. Please set GEMINI_API_KEY in your .env file.');
        }

        if (empty($model)) {
            throw new RuntimeException('Gemini model is not configured. Please set GEMINI_MODEL in your .env file.');
        }

        $systemInstruction = $this->promptBuilder->getSystemInstruction();
        $userPrompt = $this->promptBuilder->buildPrompt($request);

        $temperature = $request->temperature ?? (float) config('ai.defaults.temperature', 0.3);
        $maxTokens = $request->maxTokens ?? (int) config('ai.defaults.max_tokens', 1024);

        $payload = [
            'system_instruction' => [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $userPrompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        $endpoint = "{$baseUrl}/models/{$model}:generateContent?key={$apiKey}";

        $response = Http::timeout($timeout)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->post($endpoint, $payload);

        if ($response->failed()) {
            Log::error('Gemini API request failed', [
                'status' => $response->status(),
                'model' => $model,
            ]);

            throw new RuntimeException("Gemini API request failed with status {$response->status()}.");
        }

        $data = $response->json();
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Gemini returned an empty or invalid response.');
        }

        $promptTokens = $data['usageMetadata']['promptTokenCount'] ?? null;
        $completionTokens = $data['usageMetadata']['candidatesTokenCount'] ?? null;
        $finishReason = $data['candidates'][0]['finishReason'] ?? null;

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
