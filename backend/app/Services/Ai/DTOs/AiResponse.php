<?php

namespace App\Services\Ai\DTOs;

class AiResponse
{
    /**
     * @param  string  $text  The polished/enhanced text from the AI provider.
     * @param  string  $provider  The provider used (e.g. 'gemini', 'openai').
     * @param  string  $model  The model name used.
     * @param  int|null  $promptTokens  Number of tokens in prompt (if available).
     * @param  int|null  $completionTokens  Number of tokens in completion (if available).
     * @param  string|null  $finishReason  Finish reason (e.g. 'STOP').
     */
    public function __construct(
        public readonly string $text,
        public readonly string $provider,
        public readonly string $model,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?string $finishReason = null,
    ) {}

    /**
     * Convert DTO to array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enhanced_text' => $this->text,
            'provider' => $this->provider,
            'model' => $this->model,
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'finish_reason' => $this->finishReason,
        ];
    }
}
