<?php
/**
 * Compliance — enforces the construction-industry guardrails in code,
 * independently of what the model returns. Belt-and-suspenders: even a
 * perfectly-worded prompt can be ignored by a model, so we re-check here.
 */
class Compliance
{
    /** Apply hard rules to a normalized item; returns the adjusted item. */
    public static function enforce(array $item, string $rawExcerpt): array
    {
        $lower = strtolower($rawExcerpt);
        $flags = $item['flags'] ?? [];

        // 1) Safety language forces a safety flag regardless of category.
        $safetyWords = ['injur', 'hurt', 'accident', 'near miss', 'osha', 'hospital',
                        'first aid', 'urgent care', 'bleeding', 'fell off', 'shock'];
        foreach ($safetyWords as $w) {
            if (strpos($lower, $w) !== false) {
                if ($item['category'] === 'other' || $item['category'] === 'progress_update') {
                    $item['category'] = 'safety_incident';
                }
                if (!in_array('safety_review', $flags, true)) $flags[] = 'safety_review';
                $item['compliance_notes'] = $item['compliance_notes']
                    ?: 'Safety-related language detected. Requires human OSHA/insurance review before action.';
                break;
            }
        }

        // 2) Money category with no amount -> missing_amount (never fabricate).
        if (in_array($item['category'], ['material_purchase', 'change_order'], true)
            && $item['amount'] === null
            && !in_array('missing_amount', $flags, true)) {
            $flags[] = 'missing_amount';
        }

        // 3) Low confidence -> flag for human.
        if (($item['category_confidence'] ?? 0) < 0.45 && !in_array('low_confidence', $flags, true)) {
            $flags[] = 'low_confidence';
        }

        // 4) PII scrub in the summary (defense in depth).
        if (preg_match('/\b(\d{3}[-.\s]\d{3}[-.\s]\d{4}|\d{3}-\d{2}-\d{4}|\b\d{13,16}\b)/', $rawExcerpt)) {
            if (!in_array('possible_pii', $flags, true)) $flags[] = 'possible_pii';
            $item['summary'] = preg_replace('/\b(\d{3}[-.\s]\d{3}[-.\s]\d{4}|\d{3}-\d{2}-\d{4}|\b\d{13,16}\b)/', '[redacted]', $item['summary']);
        }

        $item['flags'] = array_values(array_unique($flags));
        return $item;
    }

    /** True if an item should be surfaced to a human before it is trusted. */
    public static function needsReview(array $item): bool
    {
        $review = ['safety_review', 'needs_human', 'missing_amount', 'low_confidence', 'possible_pii'];
        return (bool) array_intersect($review, $item['flags'] ?? []);
    }
}
