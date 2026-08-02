<?php
/**
 * Aggregator — turns a set of structured items into a tidy job summary and a
 * chronological timeline. This is the "build a tidy timeline or summary of the
 * job" half of Option C. Deterministic (no AI needed) so it is always reliable;
 * the optional AI narrative is added by Chain.php on top of these hard numbers.
 */
class Aggregator
{
    public static function summarize(array $items, array $jobMeta = []): array
    {
        $spendByCategory = [];
        $materialsTally  = [];
        $phases          = [];
        $openIssues      = [];
        $safetyFlags     = [];
        $reviewCount     = 0;
        $totalSpend      = 0.0;
        $totalLabor      = 0.0;
        $dates           = [];

        foreach ($items as $it) {
            $cat = $it['category'] ?? 'other';

            if (($it['amount'] ?? null) !== null) {
                $totalSpend += (float)$it['amount'];
                $spendByCategory[$cat] = ($spendByCategory[$cat] ?? 0) + (float)$it['amount'];
            }
            if (($it['labor_hours'] ?? null) !== null) {
                $totalLabor += (float)$it['labor_hours'];
            }
            foreach (($it['materials'] ?? []) as $m) {
                $materialsTally[$m] = ($materialsTally[$m] ?? 0) + 1;
            }
            if (!empty($it['phase'])) $phases[$it['phase']] = true;
            if (!empty($it['occurred_at'])) $dates[] = $it['occurred_at'];

            if (in_array($cat, ['issue_or_delay'], true)) {
                $openIssues[] = $it['title'] ?: $it['summary'];
            }
            if (in_array($cat, ['safety_incident'], true) || in_array('safety_review', $it['flags'] ?? [], true)) {
                $safetyFlags[] = $it['title'] ?: $it['summary'];
            }
            if (!empty($it['_meta']['needs_review']) || Compliance::needsReview($it)) {
                $reviewCount++;
            }
        }

        sort($dates);
        arsort($materialsTally);

        return [
            'job'              => $jobMeta,
            'item_count'       => count($items),
            'total_spend'      => round($totalSpend, 2),
            'currency'         => Config::pipeline()['currency_default'] ?? 'USD',
            'total_labor_hours'=> round($totalLabor, 2),
            'spend_by_category'=> self::labeledSpend($spendByCategory),
            'category_counts'  => self::categoryCounts($items),
            'materials_tally'  => $materialsTally,
            'phases_touched'   => array_keys($phases),
            'date_range'       => [
                'start' => $dates[0] ?? null,
                'end'   => end($dates) ?: null,
            ],
            'open_issues'      => array_values(array_filter($openIssues)),
            'safety_flags'     => array_values(array_filter($safetyFlags)),
            'needs_review'     => $reviewCount,
            'timeline'         => self::timeline($items),
            'next_actions'     => self::nextActions($items),
            'narrative'        => self::fallbackNarrative($items, $totalSpend, $totalLabor, $phases, $openIssues, $safetyFlags),
        ];
    }

    /**
     * Derive the "next actions" checklist from the items: any follow-up actions
     * the extractor found, plus the actions implied by safety / missing-money
     * flags. Deterministic so it works with or without the AI. Chain.php may
     * replace this with a richer AI-written list when a cloud model is active.
     */
    public static function nextActions(array $items): array
    {
        $actions = [];
        foreach ($items as $it) {
            foreach (($it['follow_up_actions'] ?? []) as $a) {
                if (is_scalar($a) && trim((string)$a) !== '') $actions[] = trim((string)$a);
            }
            $title = $it['title'] ?? ($it['summary'] ?? 'item');
            if (in_array('safety_review', $it['flags'] ?? [], true)) $actions[] = 'Review safety item: ' . $title;
            if (in_array('missing_amount', $it['flags'] ?? [], true)) $actions[] = 'Add the missing cost for: ' . $title;
        }
        return array_values(array_slice(array_unique(array_filter($actions)), 0, 12));
    }

    /** Chronological timeline. Undated items sink to the bottom, in input order. */
    public static function timeline(array $items): array
    {
        $withDate = [];
        $noDate   = [];
        foreach ($items as $it) {
            $row = [
                'date'     => $it['occurred_at'] ?? null,
                'category' => $it['category'] ?? 'other',
                'title'    => $it['title'] ?? '',
                'summary'  => $it['summary'] ?? '',
                'amount'   => $it['amount'] ?? null,
                'flags'    => $it['flags'] ?? [],
            ];
            if (!empty($it['occurred_at'])) $withDate[] = $row; else $noDate[] = $row;
        }
        usort($withDate, fn($a, $b) => strcmp($a['date'], $b['date']));
        return array_merge($withDate, $noDate);
    }

    private static function labeledSpend(array $spend): array
    {
        $out = [];
        arsort($spend);
        foreach ($spend as $cat => $amt) {
            $out[] = ['category' => $cat, 'label' => Schema::label($cat), 'amount' => round($amt, 2)];
        }
        return $out;
    }

    private static function categoryCounts(array $items): array
    {
        $counts = [];
        foreach ($items as $it) {
            $c = $it['category'] ?? 'other';
            $counts[$c] = ($counts[$c] ?? 0) + 1;
        }
        arsort($counts);
        $out = [];
        foreach ($counts as $c => $n) $out[] = ['category' => $c, 'label' => Schema::label($c), 'count' => $n];
        return $out;
    }

    private static function fallbackNarrative(array $items, float $spend, float $labor, array $phases, array $issues, array $safety): string
    {
        $n = count($items);
        if ($n === 0) return 'No items to summarize yet.';
        $phaseList = $phases ? implode(', ', array_map(fn($p) => str_replace('_', ' ', $p), array_keys($phases))) : 'general work';
        $parts = [];
        $parts[] = "Organized {$n} job update" . ($n === 1 ? '' : 's') . " covering {$phaseList}.";
        if ($spend > 0) $parts[] = 'Recorded spend of $' . number_format($spend, 2) . '.';
        if ($labor > 0) $parts[] = number_format($labor, 1) . ' labor hours logged.';
        if ($issues)   $parts[] = count($issues) . ' open issue' . (count($issues) === 1 ? '' : 's') . ' flagged.';
        if ($safety)   $parts[] = '⚠ ' . count($safety) . ' safety item' . (count($safety) === 1 ? '' : 's') . ' need human review.';
        return implode(' ', $parts);
    }
}
