<?php

namespace App\Services\Ai;

class TextSanitizer
{
    /**
     * Forbidden context keys that should NEVER be passed to AI prompt context.
     *
     * @var array<int, string>
     */
    private const FORBIDDEN_CONTEXT_KEYS = [
        'student_id',
        'student_name',
        'name',
        'lrn',
        'grade_level',
        'grade',
        'section',
        'school_year',
        'teacher_name',
        'adviser',
        'adviser_name',
        'email',
        'contact',
        'phone',
        'parent_name',
        'guardian_name',
    ];

    /**
     * Sanitize user draft text to strip PII and sensitive patterns.
     *
     * @param  array<int, string>  $specificTermsToRedact
     */
    public function sanitizeDraft(string $text, array $specificTermsToRedact = []): string
    {
        $sanitized = $text;

        // 1. Redact specific student / teacher terms provided
        foreach ($specificTermsToRedact as $term) {
            $trimmed = trim((string) $term);
            if (mb_strlen($trimmed) >= 2) {
                // Case-insensitive boundary match or literal replacement
                $escaped = preg_quote($trimmed, '/');
                $sanitized = preg_replace('/\b'.$escaped.'\b/iu', 'the student', $sanitized) ?? $sanitized;
            }
        }

        // 2. Redact 12-digit Learner Reference Numbers (LRN) common in DepEd
        $sanitized = preg_replace('/\b\d{12}\b/', '[LRN Redacted]', $sanitized) ?? $sanitized;

        // 3. Redact Grade and Section patterns (e.g., "Grade 10", "Grade 7-Sampaguita", "Gr. 9")
        $sanitized = preg_replace('/\b(Grade|Gr\.)\s*\d+([ -][A-Za-z0-9]+)?\b/i', '[class level]', $sanitized) ?? $sanitized;

        // 4. Redact Philippine mobile numbers (09xx, +639xx)
        $sanitized = preg_replace('/\b(\+?63|0)9\d{9}\b/', '[Contact Redacted]', $sanitized) ?? $sanitized;

        // 5. Redact email addresses
        $sanitized = preg_replace('/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/', '[Email Redacted]', $sanitized) ?? $sanitized;

        return trim($sanitized);
    }

    /**
     * Filter context array to ensure no student PII keys leak into context data.
     *
     * @param  array<string, mixed>  $contextData
     * @return array<string, mixed>
     */
    public function sanitizeContext(array $contextData): array
    {
        $clean = [];

        foreach ($contextData as $key => $value) {
            $normalizedKey = strtolower(str_replace(['-', ' '], '_', $key));

            if (in_array($normalizedKey, self::FORBIDDEN_CONTEXT_KEYS, true)) {
                continue;
            }

            if (is_scalar($value) && $value !== '') {
                $clean[$key] = is_string($value) ? trim($value) : $value;
            }
        }

        return $clean;
    }
}
