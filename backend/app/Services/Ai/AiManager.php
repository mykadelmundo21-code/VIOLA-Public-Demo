<?php

namespace App\Services\Ai;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\DTOs\AiResponse;
use App\Services\Ai\Providers\GeminiProvider;
use App\Services\Ai\Providers\MockAiProvider;
use App\Services\Ai\Providers\OpenAiProvider;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use RuntimeException;

class AiManager
{
    /**
     * Cache of resolved driver instances.
     *
     * @var array<string, AiProviderInterface>
     */
    protected array $drivers = [];

    public function __construct(
        protected Container $container,
        protected TextSanitizer $sanitizer,
    ) {}

    /**
     * Check if AI services are globally enabled.
     */
    public function isEnabled(): bool
    {
        return (bool) config('ai.enabled', true);
    }

    /**
     * Resolve a driver instance by name or default.
     */
    public function driver(?string $driver = null): AiProviderInterface
    {
        $name = $driver ?: (string) config('ai.default', 'gemini');

        if (isset($this->drivers[$name])) {
            return $this->drivers[$name];
        }

        $instance = match ($name) {
            'gemini' => $this->container->make(GeminiProvider::class),
            'openai' => $this->container->make(OpenAiProvider::class),
            'mock' => $this->container->make(MockAiProvider::class),
            default => throw new InvalidArgumentException("Unsupported AI provider driver: [{$name}]"),
        };

        return $this->drivers[$name] = $instance;
    }

    /**
     * Process an enhancement request with automatic PII sanitization.
     *
     * @param  array<string, mixed>  $contextData
     * @param  array<int, string>  $redactTerms
     */
    public function enhance(
        string $rawDraft,
        string $contextType,
        array $contextData = [],
        array $redactTerms = [],
        ?string $driver = null,
    ): AiResponse {
        if (! $this->isEnabled()) {
            throw new RuntimeException('AI text enhancement service is currently disabled.');
        }

        // 1. Sanitize the draft to scrub any student names or LRNs
        $cleanDraft = $this->sanitizer->sanitizeDraft($rawDraft, $redactTerms);

        // 2. Filter context dictionary to eliminate any accidental PII keys
        $cleanContext = $this->sanitizer->sanitizeContext($contextData);

        // 3. Formulate DTO
        $requestDto = new AiEnhanceRequest(
            draft: $cleanDraft,
            contextType: $contextType,
            contextData: $cleanContext,
        );

        // 4. Delegate to provider adapter
        return $this->driver($driver)->enhance($requestDto);
    }
}
