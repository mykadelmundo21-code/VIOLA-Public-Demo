<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CoherentNarrative implements ValidationRule
{
    public const MESSAGE = 'Please enter a clear incident statement . Random or incomplete text cannot be enhanced or submitted.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->isCoherent($value)) {
            $fail(self::MESSAGE);
        }
    }

    private function isCoherent(string $value): bool
    {
        preg_match_all('/[\p{L}]+/u', $value, $matches);

        $words = $matches[0];
        $letterCount = array_sum(array_map(
            static fn (string $word): int => mb_strlen($word),
            $words
        ));
        $vowelWordCount = 0;

        foreach ($words as $word) {
            $hasVowel = preg_match('/[aeiouyáéíóúàèìòùü]/iu', $word) === 1;
            $isUppercaseAcronym = preg_match('/^[A-Z]{2,}$/D', $word) === 1;

            if ($hasVowel) {
                $vowelWordCount++;
            } elseif (mb_strlen($word) > 2 && ! $isUppercaseAcronym) {
                return false;
            }
        }

        return count($words) >= 3 && $letterCount >= 8 && $vowelWordCount >= 2;
    }
}
