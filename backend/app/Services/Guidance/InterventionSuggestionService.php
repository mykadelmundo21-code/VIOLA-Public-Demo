<?php

namespace App\Services\Guidance;

use App\Models\Violation;

class InterventionSuggestionService
{
    /**
     * Return a non-binding intervention suggestion for a violation.
     *
     * @return array{type: string, basis: string, reason: string}
     */
    public function forViolation(
        Violation $violation,
        int $relatedViolationCount = 1
    ): array {
        $type = trim((string) $violation->violationType?->name);
        $category = strtolower(trim((string) $violation->violationType?->category));
        $details = strtolower(trim($type.' '.(string) $violation->other_violation));

        if (
            $category === 'bullying'
            || $this->containsAny($details, ['bullying', 'cyberbullying', 'harassment'])
        ) {
            return [
                'type' => 'Counseling',
                'basis' => 'handbook',
                'reason' => "Counseling can help the learner process the effects of bullying and support emotional well-being. Guidance should consider the learner's role and needs before deciding.",
            ];
        }

        if (
            $relatedViolationCount > 1
            && in_array($category, ['first level', 'school policy', 'other'], true)
        ) {
            return [
                'type' => 'Behavioral Monitoring',
                'basis' => 'best_fit',
                'reason' => 'Behavioral Monitoring may help track recurring conduct, identify patterns, and review whether support is working. Guidance should coordinate appropriate check-ins and reassess the plan.',
            ];
        }

        if ($this->containsAny($details, [
            'tardiness',
            'tardy',
            'absence',
            'absences',
            'cutting class',
            'skipping class',
            'truancy',
        ])) {
            return [
                'type' => 'Counseling',
                'basis' => 'handbook',
                'reason' => 'Counseling may help identify factors contributing to repeated tardiness or absences and plan support. Confirm prior teacher interventions before considering this suggestion.',
            ];
        }

        if ($this->containsAny($details, [
            'homicide',
            'murder',
            'sexual exploitation',
            'sexual assault',
            'rape',
            'prohibited drugs',
            'deadly weapons',
            'hazing',
            'bomb threat',
        ])) {
            return [
                'type' => 'Referral',
                'basis' => 'best_fit',
                'reason' => "A referral may connect the learner with specialized support if the concern is beyond the school's capacity. Guidance must assess the case and determine whether referral is appropriate.",
            ];
        }

        if ($this->containsAny($details, [
            'physical injuries',
            'injury',
            'assault',
            'punching',
            'pinching',
            'fighting',
        ])) {
            return [
                'type' => 'Health Services',
                'basis' => 'best_fit',
                'reason' => "Health Services may help assess or address health needs related to reported physical harm. Guidance should verify the learner's needs before deciding.",
            ];
        }

        if ($this->containsAny($details, [
            'vandalism',
            'theft',
            'stealing',
            'grabbing other learners',
            'extortion',
        ])) {
            return [
                'type' => 'Restorative Action',
                'basis' => 'best_fit',
                'reason' => 'Restorative Action may help address the impact of property-related harm and support accountability. Guidance should consider the circumstances and the needs of those involved.',
            ];
        }

        if ($this->containsAny($details, [
            'cheating',
            'dishonesty',
            'profanit',
            'false information',
        ])) {
            return [
                'type' => 'Life Skills and Values Formation',
                'basis' => 'best_fit',
                'reason' => 'Life Skills and Values Formation may help strengthen decision-making, honesty, and responsible choices related to this concern. Guidance makes the final decision.',
            ];
        }

        if ($category === 'third level') {
            return [
                'type' => 'Referral',
                'basis' => 'best_fit',
                'reason' => 'This serious concern may require specialized support or coordination beyond the school. Guidance must review the case and decide whether a referral is appropriate.',
            ];
        }

        if ($category === 'second level') {
            return [
                'type' => 'Counseling',
                'basis' => 'best_fit',
                'reason' => 'Counseling may help explore the factors behind this concern and support positive behavioral change. Guidance should assess the case before deciding.',
            ];
        }

        return [
            'type' => 'Behavior Management',
            'basis' => 'best_fit',
            'reason' => 'Behavior Management may help address this conduct through positive, non-violent strategies and clear expectations. Guidance should review the case before deciding.',
        ];
    }

    /**
     * @param  list<string>  $needles
     */
    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }

        return false;
    }
}
