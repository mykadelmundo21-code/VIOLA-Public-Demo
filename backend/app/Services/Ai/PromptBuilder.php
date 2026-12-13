<?php

namespace App\Services\Ai;

use App\Services\Ai\DTOs\AiEnhanceRequest;

class PromptBuilder
{
    /**
     * Return the system instruction for the AI model.
     */
    public function getSystemInstruction(): string
    {
        return <<<'INSTRUCTION'
You are an expert school discipline and guidance documentation assistant for educational institutions.
Your only role is to copyedit text the user already supplied. Improve grammar, spelling, punctuation, and readability without creating or expanding the underlying record.

CRITICAL GUIDELINES:
1. NO INVENTED PERSONAL DATA: Never invent or infer names, Learner Reference Numbers (LRNs), grade levels, or sections. Preserve names and pronouns already present in the draft; correct only their capitalization or punctuation. Do not replace supplied names or pronouns with neutral labels.
2. OBJECTIVE & FACTUAL TONE: Adhere strictly to child protection and educational standards. Use factual, calm, non-judgmental language. Avoid emotional adjectives, inflammatory rhetoric, or speculative conclusions.
3. PRESERVE ORIGINAL CONTENT: Retain every supplied fact and detail, in the same meaning and sequence. Do not omit, strengthen, weaken, or reinterpret a claim.
4. NO NEW INFORMATION: Never add events, actions, people, objects, evidence, dates, locations, causes, intent, dialogue, consequences, or conclusions. Never use case metadata to fill gaps.
5. DO NOT WRITE A NARRATIVE: Do not turn a short phrase or fragment into a fuller incident story. Do not infer missing details or describe what may have happened.
6. UNCLEAR OR INCOMPLETE INPUT: If correcting the text would require guessing or adding a fact, return the original draft unchanged.
7. INTERVENTION TEXT: For intervention reasons and notes, only edit the supplied text. Do not invent a rationale, observations, dialogue, commitments, or recommendations.
8. PLACEHOLDER: If the input contains [[STUDENT_NAME]], preserve it exactly. Never add this placeholder if it is absent from the input.
9. COHERENT FORMAT: Output ONLY the edited text. Do not add an introduction, explanation, sign-off, or Markdown formatting.
INSTRUCTION;
    }

    /**
     * Build the structured user prompt based on context type and available metadata.
     */
    public function buildPrompt(AiEnhanceRequest $request): string
    {
        $contextLines = [];

        foreach ($request->contextData as $key => $value) {
            $formattedKey = ucwords(str_replace('_', ' ', $key));
            $contextLines[] = "- {$formattedKey}: {$value}";
        }

        $contextBlock = ! empty($contextLines)
            ? "RELEVANT CASE CONTEXT:\n" . implode("\n", $contextLines) . "\n\n"
            : '';

        $typeSpecificInstructions = match ($request->contextType) {
            'intervention_reason' => <<<'TXT'
TASK: Edit the supplied "Reason for Intervention" for capitalization, spelling, grammar, punctuation, and clarity. Preserve every detail, fact, claim, and its meaning and sequence; do not omit or change anything supplied. Do not create or expand a rationale, goals, risks, or claims not already stated in the draft. If a safe edit would require guessing, return the draft unchanged.
TXT,

            'intervention_notes' => <<<'TXT'
TASK: Edit the supplied "Guidance Intervention Notes" for capitalization, spelling, grammar, punctuation, and clarity. Preserve every detail, fact, observation, dialogue, commitment, and its meaning and sequence; do not omit or change anything supplied. Do not add observations, dialogue, commitments, action items, or recommendations that are not already stated in the draft. If a safe edit would require guessing, return the draft unchanged.
TXT,

            default => <<<'TXT'
TASK: Edit the incident draft for capitalization, spelling, grammar, punctuation, and clarity. Preserve every detail the user supplied, including names, pronouns, and who did what; do not remove or change any facts, meaning, sequence, or uncertainty. For example, edit "kristopher b. adan punch his classmate" to "Kristopher B. Adan punched his classmate." Do not invent or infer an incident, people, actions, objects, location, date, cause, intent, evidence, or outcome. Do not turn a fragment into a fuller incident story. If a safe edit is not possible without guessing, return the original draft unchanged.
TXT,
        };

        return <<<PROMPT
{$contextBlock}{$typeSpecificInstructions}

ORIGINAL DRAFT TO ENHANCE:
"""
{$request->draft}
"""
PROMPT;
    }
}
