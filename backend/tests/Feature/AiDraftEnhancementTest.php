<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\DTOs\AiEnhanceRequest;
use App\Services\Ai\PromptBuilder;
use App\Services\Ai\TextSanitizer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiDraftEnhancementTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.enabled' => true,
            'ai.default' => 'mock',
        ]);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student was seen running in hallway.',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnauthorized();
    }

    public function test_parent_user_is_forbidden(): void
    {
        $parent = User::factory()->create([
            'role' => 'parent',
        ]);

        $response = $this->actingAs($parent)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student was seen running in hallway.',
            'context_type' => 'incident_report',
        ]);

        $response->assertForbidden();
    }

    public function test_teacher_can_enhance_draft_with_mock_provider(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'caught smoking e-cigarette behind building',
            'context_type' => 'incident_report',
            'metadata' => [
                'violation_type' => 'E-cigarettes and Cigarettes',
                'location' => 'Behind Building B',
                'date' => '2026-10-11',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'mock')
            ->assertJsonPath('data.original_draft', 'caught smoking e-cigarette behind building')
            ->assertJsonPath('data.enhanced_text', 'caught smoking e-cigarette behind building');

        $this->assertNotEmpty($response->json('data.enhanced_text'));
    }

    public function test_guidance_user_can_enhance_incident_report(): void
    {
        $guidance = User::factory()->create([
            'role' => 'guidance',
        ]);

        $response = $this->actingAs($guidance)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student was seen running in hallway.',
            'context_type' => 'incident_report',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'mock');
    }

    public function test_guidance_assistant_can_enhance_incident_report(): void
    {
        $assistant = User::factory()->create([
            'role' => 'guidance_assistant',
        ]);

        $response = $this->actingAs($assistant)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student was seen running in hallway.',
            'context_type' => 'incident_report',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'mock');
    }

    public function test_incident_prompt_preserves_supplied_facts_without_expanding_fragments(): void
    {
        $builder = app(PromptBuilder::class);
        $request = new AiEnhanceRequest(
            draft: 'Student was upset',
            contextType: 'incident_report',
        );

        $systemInstruction = $builder->getSystemInstruction();
        $userPrompt = $builder->buildPrompt($request);

        $this->assertStringContainsString(
            'Retain every supplied fact and detail, in the same meaning and sequence.',
            $systemInstruction
        );
        $this->assertStringContainsString(
            'If the input contains [[STUDENT_NAME]], preserve it exactly.',
            $systemInstruction
        );
        $this->assertStringContainsString(
            'Preserve names and pronouns already present in the draft',
            $systemInstruction
        );
        $this->assertStringContainsString(
            'return the original draft unchanged',
            $userPrompt
        );
        $this->assertStringContainsString(
            'edit "kristopher b. adan punch his classmate" to "Kristopher B. Adan punched his classmate."',
            $userPrompt
        );
    }

    public function test_intervention_prompts_preserve_supplied_details_while_copyediting(): void
    {
        $builder = app(PromptBuilder::class);

        $reasonPrompt = $builder->buildPrompt(new AiEnhanceRequest(
            draft: 'kristopher b adan need guidance session for repeated defiance',
            contextType: 'intervention_reason',
        ));
        $notesPrompt = $builder->buildPrompt(new AiEnhanceRequest(
            draft: 'kristopher b adan agreed to improve attendance and report daily',
            contextType: 'intervention_notes',
        ));

        $this->assertStringContainsString(
            'for capitalization, spelling, grammar, punctuation, and clarity.',
            $reasonPrompt
        );
        $this->assertStringContainsString(
            'Preserve every detail, fact, claim, and its meaning and sequence; do not omit or change anything supplied.',
            $reasonPrompt
        );
        $this->assertStringContainsString(
            'for capitalization, spelling, grammar, punctuation, and clarity.',
            $notesPrompt
        );
        $this->assertStringContainsString(
            'Preserve every detail, fact, observation, dialogue, commitment, and its meaning and sequence; do not omit or change anything supplied.',
            $notesPrompt
        );
    }

    public function test_incident_enhancement_rejects_random_letters(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'dgfh ggfnf vhingk',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['draft']);
    }

    public function test_guidance_can_enhance_intervention_reason_and_notes(): void
    {
        $guidance = User::factory()->create([
            'role' => 'guidance',
        ]);

        $reasonResponse = $this->actingAs($guidance)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Needs guidance session for repeated defiance',
            'context_type' => 'intervention_reason',
            'metadata' => [
                'intervention_type' => 'Counseling',
            ],
        ]);

        $reasonResponse->assertOk()
            ->assertJsonPath('status', 'success');

        $notesResponse = $this->actingAs($guidance)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student agreed to improve attendance and report daily',
            'context_type' => 'intervention_notes',
            'metadata' => [
                'intervention_type' => 'Behavioral Monitoring',
            ],
        ]);

        $notesResponse->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_guidance_assistant_can_enhance_intervention_reason_and_notes(): void
    {
        $assistant = User::factory()->create([
            'role' => 'guidance_assistant',
        ]);

        $reasonResponse = $this->actingAs($assistant)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Needs guidance session for repeated defiance',
            'context_type' => 'intervention_reason',
            'metadata' => [
                'intervention_type' => 'Counseling',
            ],
        ]);

        $reasonResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'mock');

        $notesResponse = $this->actingAs($assistant)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Student agreed to improve attendance and report daily',
            'context_type' => 'intervention_notes',
            'metadata' => [
                'intervention_type' => 'Behavioral Monitoring',
            ],
        ]);

        $notesResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'mock');
    }

    public function test_validation_rejects_draft_that_is_too_short(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'hi',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['draft']);
    }

    public function test_validation_rejects_invalid_context_type(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'Valid incident draft text.',
            'context_type' => 'unsupported_type',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['context_type']);
    }

    public function test_text_sanitizer_redacts_lrn_and_student_terms(): void
    {
        $sanitizer = app(TextSanitizer::class);

        $rawText = 'Juan Dela Cruz with LRN 123456789012 from Grade 10 Sampaguita was in a fight.';
        $sanitized = $sanitizer->sanitizeDraft($rawText, ['Juan Dela Cruz']);

        $this->assertStringNotContainsString('Juan Dela Cruz', $sanitized);
        $this->assertStringNotContainsString('123456789012', $sanitized);
        $this->assertStringContainsString('the student', $sanitized);
        $this->assertStringContainsString('[LRN Redacted]', $sanitized);
        $this->assertStringContainsString('[class level]', $sanitized);
    }

    public function test_gemini_provider_handles_successful_api_response(): void
    {
        config([
            'ai.default' => 'gemini',
            'ai.providers.gemini.api_key' => 'fake-gemini-key',
            'ai.providers.gemini.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'The student had prohibited items in the hallway.'],
                            ],
                        ],
                        'finishReason' => 'STOP',
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 120,
                    'candidatesTokenCount' => 35,
                ],
            ], 200),
        ]);

        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'student had forbidden stuff in hallway',
            'context_type' => 'incident_report',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.provider', 'gemini')
            ->assertJsonPath('data.model', 'gemini-2.5-flash')
            ->assertJsonPath('data.enhanced_text', 'The student had prohibited items in the hallway.')
            ->assertJsonPath('data.tokens.prompt', 120)
            ->assertJsonPath('data.tokens.completion', 35);
    }

    public function test_gemini_provider_does_not_expose_configuration_details_when_config_is_blank(): void
    {
        config([
            'ai.default' => 'gemini',
            'ai.providers.gemini.api_key' => null,
            'ai.providers.gemini.model' => null,
        ]);

        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'student was loud during class',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath(
                'message',
                'AI enhancement is temporarily unavailable. Please try again later.'
            );

        $this->assertStringNotContainsString(
            'GEMINI_API_KEY',
            (string) $response->json('message')
        );
    }

    public function test_provider_error_response_is_not_returned_to_the_client(): void
    {
        config([
            'ai.default' => 'gemini',
            'ai.providers.gemini.api_key' => 'fake-gemini-key',
            'ai.providers.gemini.model' => 'gemini-2.5-flash',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => [
                    'message' => 'sensitive-provider-detail',
                ],
            ], 500),
        ]);

        $teacher = User::factory()->create(['role' => 'teacher']);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'A valid incident draft.',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'AI enhancement is temporarily unavailable. Please try again later.'
            );
        $this->assertStringNotContainsString(
            'sensitive-provider-detail',
            $response->getContent()
        );
    }

    public function test_ai_disabled_switch_blocks_enhancement(): void
    {
        config([
            'ai.enabled' => false,
            'ai.default' => 'mock',
        ]);

        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/ai/enhance-draft', [
            'draft' => 'student was loud during class',
            'context_type' => 'incident_report',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath(
                'message',
                'AI enhancement is temporarily unavailable. Please try again later.'
            );
    }
}
