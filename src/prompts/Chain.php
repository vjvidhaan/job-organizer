<?php
/**
 * Chain — multi-step prompt chaining.
 *
 * The core extraction is a single call per item (classify + extract together,
 * which is cheaper and just as accurate with a good prompt). This class adds
 * the OPTIONAL second step: an AI-written narrative summary over the already-
 * structured items and the hard numbers from the Aggregator.
 *
 * If the AI step fails or is unavailable, the deterministic Aggregator
 * narrative is used, so a summary is always produced.
 */
class Chain
{
    private BaseLLM $llm;

    public function __construct(?BaseLLM $llm = null)
    {
        $this->llm = $llm ?: ModelFactory::create();
    }

    /**
     * Enrich a summary with an AI narrative. Returns the summary array with
     * added keys: narrative (overwritten if AI succeeds), highlights,
     * open_issues, next_actions.
     */
    public function narrate(array $summary, array $items): array
    {
        // Local model: keep the deterministic narrative, add simple highlights.
        if (!$this->llm->isRemote()) {
            $summary['highlights']   = $this->localHighlights($summary);
            $summary['next_actions'] = $this->localNextActions($items);
            return $summary;
        }

        try {
            $prompt = Templates::summaryPrompt($items, $summary['job'] ?? []);
            $raw = $this->llm->complete(
                'You summarize construction jobs. Return ONLY valid JSON.',
                $prompt,
                ['max_tokens' => 700]
            );
            $data = ResponseParser::extractJson($raw);
            if (is_array($data)) {
                if (!empty($data['narrative']))    $summary['narrative']    = (string)$data['narrative'];
                $summary['highlights']   = self::strList($data['highlights']   ?? $this->localHighlights($summary));
                $summary['open_issues']  = self::strList($data['open_issues']  ?? $summary['open_issues'] ?? []);
                $summary['next_actions'] = self::strList($data['next_actions'] ?? $this->localNextActions($items));
                return $summary;
            }
        } catch (\Throwable $e) {
            Logger::warning('Summary narration failed, using deterministic narrative', ['err' => $e->getMessage()]);
        }

        $summary['highlights']   = $this->localHighlights($summary);
        $summary['next_actions'] = $this->localNextActions($items);
        return $summary;
    }

    private function localHighlights(array $s): array
    {
        $h = [];
        if (($s['total_spend'] ?? 0) > 0) $h[] = 'Total recorded spend: $' . number_format($s['total_spend'], 2);
        if (($s['total_labor_hours'] ?? 0) > 0) $h[] = number_format($s['total_labor_hours'], 1) . ' labor hours logged';
        if (!empty($s['phases_touched'])) $h[] = count($s['phases_touched']) . ' trade phase(s): ' . implode(', ', array_map(fn($p) => str_replace('_', ' ', $p), $s['phases_touched']));
        if (!empty($s['category_counts'][0])) $h[] = 'Most common update: ' . $s['category_counts'][0]['label'] . ' (' . $s['category_counts'][0]['count'] . ')';
        return $h;
    }

    private function localNextActions(array $items): array
    {
        // Single source of truth lives in the Aggregator so the DB seed, the
        // API and the UI all derive the same checklist.
        return Aggregator::nextActions($items);
    }

    private static function strList($v): array
    {
        if (is_string($v)) $v = [$v];
        if (!is_array($v)) return [];
        $out = [];
        foreach ($v as $x) if (is_scalar($x) && trim((string)$x) !== '') $out[] = trim((string)$x);
        return array_values(array_unique($out));
    }
}
