<?php

namespace App\Http\Requests;

use App\Rules\CoherentNarrative;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AiEnhanceDraftRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        // Only staff roles responsible for incident and intervention drafting can use AI
        return in_array($user->role, [
            'teacher',
            'guidance',
            'guidance_assistant',
            'admin',
        ], true);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $draftRules = ['required', 'string', 'min:3', 'max:3000'];

        if ($this->input('context_type') === 'incident_report') {
            $draftRules[] = new CoherentNarrative;
        }

        return [
            'draft' => $draftRules,
            'context_type' => ['required', 'string', 'in:incident_report,intervention_reason,intervention_notes'],
            'metadata' => ['sometimes', 'array'],
            'metadata.violation_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'metadata.violation_category' => ['sometimes', 'nullable', 'string', 'max:255'],
            'metadata.location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'metadata.date' => ['sometimes', 'nullable', 'string', 'max:50'],
            'metadata.intervention_type' => ['sometimes', 'nullable', 'string', 'max:255'],
            'metadata.intervention_status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'redact_terms' => ['sometimes', 'array'],
            'redact_terms.*' => ['string', 'max:255'],
        ];
    }

    /**
     * Get custom error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'draft.required' => 'Please provide a draft text to enhance.',
            'draft.min' => 'Draft is too short to enhance. Please write at least 3 characters.',
            'draft.max' => 'Draft cannot exceed 3,000 characters.',
            'context_type.in' => 'Invalid context type provided for AI enhancement.',
        ];
    }
}
