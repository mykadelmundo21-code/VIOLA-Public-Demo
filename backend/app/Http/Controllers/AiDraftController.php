<?php

namespace App\Http\Controllers;

use App\Http\Requests\AiEnhanceDraftRequest;
use App\Services\Ai\AiManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiDraftController extends Controller
{
    public function __construct(
        protected AiManager $aiManager,
    ) {}

    /**
     * Enhance a draft text using the configured AI provider.
     */
    public function enhanceDraft(AiEnhanceDraftRequest $request): JsonResponse
    {
        $draft = (string) $request->validated('draft');
        $contextType = (string) $request->validated('context_type');
        $metadata = (array) $request->validated('metadata', []);
        $redactTerms = (array) $request->validated('redact_terms', []);

        try {
            $response = $this->aiManager->enhance(
                rawDraft: $draft,
                contextType: $contextType,
                contextData: $metadata,
                redactTerms: $redactTerms,
            );

            return response()->json([
                'status' => 'success',
                'data' => [
                    'enhanced_text' => $response->text,
                    'original_draft' => $draft,
                    'provider' => $response->provider,
                    'model' => $response->model,
                    'tokens' => [
                        'prompt' => $response->promptTokens,
                        'completion' => $response->completionTokens,
                    ],
                ],
            ]);
        } catch (Throwable $e) {
            Log::warning('AI draft enhancement failed', [
                'user_id' => $request->user()?->id,
                'role' => $request->user()?->role,
                'context_type' => $contextType,
                'exception_class' => $e::class,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'AI enhancement is temporarily unavailable. Please try again later.',
            ], 422);
        }
    }
}
