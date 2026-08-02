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
        $review = ['safety_review', 'needs_human', 'missing_amount', 'low_confidence', 'possible_pii', 'date_unverified'];
        return (bool) array_intersect($review, $item['flags'] ?? []);
    }

    /**
     * Date grounding — only trust a date that is actually written in the item's
     * own text. A model will happily carry a date down from the line above, or
     * invent a year for a bare "7/27". We verify the extracted date appears in
     * the source and drop it (with a warning) if it does not.
     *
     * Ported from the team's Python sibling project (src/dates.py): two prompt
     * rewrites there could not stop date inheritance, but a small code check
     * fixed it — a rule the pipeline enforces beats a rule the model must recall.
     */
    public static function groundDate(array $item, string $sourceText): array
    {
        $iso = $item['occurred_at'] ?? null;
        if (!$iso || trim($sourceText) === '') return $item;
        if (self::dateIsGrounded($iso, $sourceText)) return $item;

        $item['occurred_at'] = null;
        $flags = $item['flags'] ?? [];
        if (!in_array('date_unverified', $flags, true)) $flags[] = 'date_unverified';
        $item['flags'] = array_values(array_unique($flags));
        $item['compliance_notes'] = $item['compliance_notes']
            ?: "Dropped a date ({$iso}) that is not written in this item — most likely copied from another line or invented. Verify before use.";
        return $item;
    }

    /** True when an ISO date appears in text in any common written form. */
    public static function dateIsGrounded(string $iso, string $text): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m)) return false;
        $month = (int) $m[2];
        $day   = (int) $m[3];
        $t = strtolower($text);

        if (strpos($t, strtolower($iso)) !== false) return true;                       // 2024-06-14
        if (preg_match('#\b0?' . $month . '\s*[/\-.]\s*0?' . $day . '\b#', $t)) return true; // 6/14, 06-14, 6.14

        $months = ['january','february','march','april','may','june','july',
                   'august','september','october','november','december'];
        $name  = $months[$month - 1];
        $word  = '(?:' . $name . '|' . substr($name, 0, 3) . ')\.?';
        if (preg_match('/\b' . $word . '\s+0?' . $day . '\b/', $t)) return true;         // June 14
        if (preg_match('/\b0?' . $day . '(?:st|nd|rd|th)?\s+(?:of\s+)?' . $word . '/', $t)) return true; // 14 June
        return false;
    }
}
