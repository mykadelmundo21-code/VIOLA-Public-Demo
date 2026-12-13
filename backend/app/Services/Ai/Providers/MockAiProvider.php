<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\DTOs\AiResponse;

class MockAiProvider implements AiProviderInterface
{
    public function getName(): string
    {
        return 'mock';
    }

    public function enhance(AiEnhanceRequest $request): AiResponse
    {
        $prefix = (string) config('ai.providers.mock.prefix', '[Enhanced Draft]: ');
        $cleanDraft = trim($request->draft);

        $enhancedText = match ($request->contextType) {
            'intervention_reason' => 'The student was recommended for this intervention to address underlying behavioral concerns constructively, foster self-accountability, and ensure compliance with institutional policies.',
            'intervention_notes' => 'The student participated in the guidance session and reflected on the incident. Key expectations and actionable commitments were established for ongoing monitoring and personal development.',
            default => $cleanDraft,
        };

        return new AiResponse(
            text: $request->contextType === 'incident_report'
                ? $enhancedText
                : $prefix.$enhancedText,
            provider: $this->getName(),
            model: 'mock-model-v1',
            promptTokens: 50,
            completionTokens: 60,
            finishReason: 'STOP',
        );
    }
}
