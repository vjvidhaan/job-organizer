<?php
/**
 * LocalLLM — deterministic, no-API fallback ("local/self-hosted models" slot).
 *
 * When no API key is configured, the pipeline still produces valid structured
 * output using retrieval-based category voting + regex/keyword extraction.
 * It returns the SAME JSON contract as the cloud models, so the rest of the
 * app is unchanged. Quality is lower than Claude — that gap is exactly what
 * the Week-4 accuracy test measures.
 */
class LocalLLM extends BaseLLM
{
    public function isRemote(): bool { return false; }
    public function modelName(): string { return 'rule-based-v1 (local)'; }

    /**
     * Ignores the natural-language prompts and works from opts['raw_item'] and
     * opts['vote'] (a Retriever vote) supplied by the InferenceEngine.
     */
    public function complete(string $system, string $user, array $opts = []): string
    {
        $item = trim($opts['raw_item'] ?? $this->unwrap($user));
        $vote = $opts['vote'] ?? ['category' => 'other', 'confidence' => 0.0];

        $out = Schema::blankItem();
        $lower = strtolower($item);

        // --- category (retrieval vote, then keyword overrides) -------------
        $out['category'] = $vote['category'] ?? 'other';
        $out['category_confidence'] = (float)($vote['confidence'] ?? 0.0);
        $override = $this->keywordCategory($lower);
        if ($override) {
            $out['category'] = $override;
            $out['category_confidence'] = max($out['category_confidence'], 0.7);
        }

        // --- money ----------------------------------------------------------
        $out['amount'] = Preprocessor::parseAmount($item);
        $out['currency'] = 'USD';

        // --- date -----------------------------------------------------------
        $out['occurred_at'] = $this->findDate($item);

        // --- vendor ---------------------------------------------------------
        $out['vendor'] = $this->findVendor($item);

        // --- labor hours ----------------------------------------------------
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:hrs?|hours?)\b/i', $item, $m)) {
            $out['labor_hours'] = (float)$m[1];
        }

        // --- phase ----------------------------------------------------------
        foreach (Schema::phases() as $ph) {
            $needle = str_replace('_', ' ', $ph);
            if ($needle !== 'general' && strpos($lower, $needle) !== false) {
                $out['phase'] = $ph;
                break;
            }
        }

        // --- materials (light keyword net) ----------------------------------
        $mats = ['drywall', 'lumber', 'plywood', 'paint', 'concrete', 'rebar',
                 'insulation', 'tile', 'shingles', 'pvc', 'copper', 'screws',
                 'nails', 'studs', 'cabinets', 'flooring', 'grout', 'wire'];
        foreach ($mats as $mt) if (strpos($lower, $mt) !== false) $out['materials'][] = $mt;
        $out['materials'] = array_values(array_unique($out['materials']));

        // --- people / workers (simple cue-based capture) --------------------
        $out['people'] = $this->findNames($item);
        if (in_array($out['category'], ['labor_log', 'progress_update'], true)) {
            $out['workers'] = $out['people'];
        }

        // --- title & summary ------------------------------------------------
        $words = Tokenizer::words($item);
        $out['title'] = trim(implode(' ', array_slice($words, 0, 8)));
        $firstSentence = preg_split('/(?<=[.!?])\s/', $item)[0] ?? $item;
        $out['summary'] = Tokenizer::trimToTokens($firstSentence, 40);

        // --- tags -----------------------------------------------------------
        $out['tags'] = array_slice(array_values(array_unique(array_merge(
            $out['materials'],
            $out['phase'] ? [$out['phase']] : []
        ))), 0, 6);

        // --- flags & compliance (mirror the guardrails) ---------------------
        $flags = [];
        if ($out['category_confidence'] < 0.45) $flags[] = 'low_confidence';
        if (in_array($out['category'], ['material_purchase', 'change_order'], true) && $out['amount'] === null) {
            $flags[] = 'missing_amount';
        }
        if ($out['category'] === 'safety_incident') {
            $flags[] = 'safety_review';
            $out['compliance_notes'] = 'Possible safety event — route to a human for OSHA/insurance review.';
        }
        if ($out['category'] === 'permit_or_compliance') {
            $out['compliance_notes'] = 'Permit/compliance item — verify against local building authority.';
        }
        if (preg_match('/\b(\d{3}[-.\s]\d{3}[-.\s]\d{4}|\d{3}-\d{2}-\d{4}|\d{13,16})\b/', $item)) {
            $flags[] = 'possible_pii';
        }
        $out['flags'] = array_values(array_unique($flags));

        return json_encode($out, JSON_UNESCAPED_SLASHES);
    }

    private function unwrap(string $user): string
    {
        if (preg_match('/ITEM:\s*"""\s*(.+?)\s*"""/s', $user, $m)) return trim($m[1]);
        return $user;
    }

    private function keywordCategory(string $lower): ?string
    {
        $rules = [
            'safety_incident'      => ['injur', 'cut his', 'cut her', 'hurt', 'accident', 'near miss', 'fell', 'osha', 'first aid', 'urgent care', 'hospital'],
            'inspection'           => ['inspection', 'inspector', 'passed', 'failed inspection', 'signed the card'],
            'permit_or_compliance' => ['permit', 'code compliance', 'variance', 'zoning', 'lien'],
            'change_order'         => ['change order', 'wants to add', 'upgrade to', 'approved upgrading', 'extra cost', 'add a'],
            'delivery'             => ['delivery', 'delivered', 'dropped off', 'arrived', 'dumpster'],
            'material_purchase'    => ['receipt', 'bought', 'purchased', 'picked up', 'invoice for', 'home depot', 'lowes', 'lowe\'s', 'sherwin', 'ferguson'],
            'schedule_change'      => ['reschedul', 'pushing', 'moving', 'delayed to', 'postpon', 'rain', 'move to'],
            'labor_log'            => ['labor hours', 'crew of', 'on site', 'worked', 'hrs', 'hours', 'timesheet'],
            'client_communication' => ['client', 'homeowner', 'owner', 'texted', 'emailed', 'called', 'call with'],
            'photo_documentation'  => ['photo', 'picture', 'pic of', 'before pictures', 'after pictures'],
            'issue_or_delay'       => ['problem', 'issue', 'rot', 'wrong', 'leak', 'mistake', 'delay', 'behind schedule'],
        ];
        foreach ($rules as $cat => $needles) {
            foreach ($needles as $n) if (strpos($lower, $n) !== false) return $cat;
        }
        return null;
    }

    private function findDate(string $item): ?string
    {
        // ISO
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $item, $m)) return $m[1];
        // M/D or M/D/YY(YY)
        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})(?:[\/\-](\d{2,4}))?\b/', $item, $m)) {
            $y = $m[3] ?? date('Y');
            if (strlen($y) === 2) $y = '20' . $y;
            return sprintf('%04d-%02d-%02d', (int)$y, (int)$m[1], (int)$m[2]);
        }
        // Month name
        if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+(\d{1,2})(?:,?\s*(\d{4}))?/i', $item, $m)) {
            $ts = strtotime($m[0]);
            if ($ts) return date('Y-m-d', $ts);
        }
        return null;
    }

    private function findVendor(string $item): ?string
    {
        $known = ['Home Depot', 'Lowes', "Lowe's", 'Sherwin Williams', 'Sherwin-Williams',
                  'Ferguson', 'ABC Supply', 'Ace Hardware', 'Menards', 'Grainger', '84 Lumber'];
        foreach ($known as $v) {
            if (stripos($item, $v) !== false) return $v;
        }
        if (preg_match('/\b(?:from|at)\s+([A-Z][A-Za-z&\'\.]+(?:\s[A-Z][A-Za-z&\'\.]+){0,2})/', $item, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    private function findNames(string $item): array
    {
        // capture capitalized tokens that are not at sentence start and not common words
        $names = [];
        if (preg_match_all('/(?<![.!?]\s)(?<!^)\b([A-Z][a-z]{2,})\b/m', $item, $m)) {
            $common = ['Home', 'Depot', 'Sherwin', 'Williams', 'Ferguson', 'Supply',
                       'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday',
                       'Sunday', 'The', 'This', 'They', 'Client', 'Owner', 'Building', 'PVC'];
            foreach ($m[1] as $tok) {
                if (!in_array($tok, $common, true)) $names[] = $tok;
            }
        }
        return array_values(array_slice(array_unique($names), 0, 5));
    }
}
