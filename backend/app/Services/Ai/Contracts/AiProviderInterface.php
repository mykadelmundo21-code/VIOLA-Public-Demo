<?php

namespace App\Services\Ai\Contracts;

use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\DTOs\AiResponse;

interface AiProviderInterface
{
    /**
     * Enhance the text based on the request specifications and context.
     */
    public function enhance(AiEnhanceRequest $request): AiResponse;

    /**
     * Get the unique name of the provider adapter.
     */
    public function getName(): string;
}
