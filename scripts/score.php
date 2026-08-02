<?php
/**
 * score.php — command-line accuracy scorer.
 *
 * Runs the hand-written answer key (data/samples/SampleData.php) through the
 * pipeline and prints a field-by-field accuracy number plus the list of misses,
 * so the number can be re-run after any prompt/code change instead of eyeballed.
 * Mirrors the team's Python sibling scorer (src/score.py) on the PHP side.
 *
 *   php scripts/score.php            # scores the local rule-based baseline
 *   php scripts/score.php --claude   # also scores the active cloud provider
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/src/support/Compliance.php';
require_once APP_ROOT . '/src/inference/InferenceEngine.php';
require_once APP_ROOT . '/src/core/LocalLLM.php';
require_once APP_ROOT . '/data/samples/SampleData.php';

function score(InferenceEngine $engine, array $key): array
{
    $checked = 0; $correct = 0; $misses = [];
    foreach ($key as $entry) {
        $item = ($engine->organizeItem($entry['raw'])['item']) ?? Schema::blankItem();
        foreach ($entry['expect'] as $field => $want) {
            $checked++;
            if ($field === 'flag')        $ok = in_array($want, $item['flags'] ?? [], true);
            elseif ($field === 'amount')  $ok = $item['amount'] !== null && abs((float)$item['amount'] - (float)$want) < 0.01;
            elseif ($field === 'vendor')  $ok = $item['vendor'] && stripos((string)$item['vendor'], (string)$want) !== false;
            else                          $ok = (string)($item[$field] ?? '') === (string)$want;

            if ($ok) { $correct++; }
            else {
                $got = $field === 'flag' ? json_encode($item['flags'] ?? []) : ($item[$field] ?? 'null');
                $misses[] = sprintf('  - [%s] %s: expected %s, got %s',
                    substr($entry['raw'], 0, 40), $field, json_encode($want), json_encode($got));
            }
        }
    }
    $pct = $checked ? round(100 * $correct / $checked, 1) : 0.0;
    return ['checked' => $checked, 'correct' => $correct, 'accuracy' => $pct, 'misses' => $misses];
}

$key = SampleData::answerKey();

$engines = ['local (rule-based baseline)' => new InferenceEngine(new LocalLLM(['model' => 'rule-based-v1']))];
if (in_array('--claude', $argv, true) || in_array('--cloud', $argv, true)) {
    $active = ModelFactory::effectiveProvider();
    if ($active !== 'local') $engines[$active] = new InferenceEngine(ModelFactory::create($active));
    else fwrite(STDERR, "No cloud provider active (set ANTHROPIC_API_KEY) — scoring local only.\n");
}

echo "Job Organizer — accuracy (answer key: " . count($key) . " items, field by field)\n";
foreach ($engines as $label => $engine) {
    $r = score($engine, $key);
    echo "\n== {$label} ==\n";
    echo "Field accuracy: {$r['correct']}/{$r['checked']} ({$r['accuracy']}%)\n";
    if ($r['misses']) { echo "Misses:\n" . implode("\n", $r['misses']) . "\n"; }
    else { echo "No misses.\n"; }
}
