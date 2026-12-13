<?php

namespace App\Services\Ai\DTOs;

class AiEnhanceRequest
{
    /**
     * @param  string  $draft  The raw draft text from the user.
     * @param  string  $contextType  e.g., 'incident_report', 'intervention_reason', 'intervention_notes'
     * @param  array<string, mixed>  $contextData  Operational context without any student PII.
     * @param  float|null  $temperature  Sampling temperature (defaults to config if null).
     * @param  int|null  $maxTokens  Max output tokens (defaults to config if null).
     */
    public function __construct(
        public readonly string $draft,
        public readonly string $contextType,
        public readonly array $contextData = [],
        public readonly ?float $temperature = null,
        public readonly ?int $maxTokens = null,
    ) {}
}
