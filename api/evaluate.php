<?php
/**
 * evaluate.php — accuracy test against the hand-written answer key.
 *
 * Runs every answer-key item through the pipeline and scores it field-by-field
 * against the expected values. Always scores the local rule-based baseline; if
 * a cloud provider is configured it scores that too, giving a real before/after
 * comparison for the demo.
 *
 *   GET api/evaluate.php
 */
require_once __DIR__ . '/bootstrap.php';
require_access();

require_once APP_ROOT . '/src/core/LocalLLM.php';

/** Score one predicted item's fields against the expected values. */
function score_fields(array $item, array $exp, int &$checked, int &$correct): array
{
    $fieldResults = [];
    foreach ($exp as $field => $want) {
        $checked++;
        $ok = false;
        if ($field === 'flag') {
            $ok = in_array($want, $item['flags'] ?? [], true);
        } elseif ($field === 'amount') {
            $ok = ($item['amount'] !== null) && abs((float)$item['amount'] - (float)$want) < 0.01;
        } elseif ($field === 'vendor') {
            $ok = $item['vendor'] && stripos((string)$item['vendor'], (string)$want) !== false;
        } else {
            $ok = (string)($item[$field] ?? '') === (string)$want;
        }
        if ($ok) $correct++;
        $fieldResults[$field] = ['want' => $want, 'got' => $item[$field] ?? ($field === 'flag' ? ($item['flags'] ?? []) : null), 'ok' => $ok];
    }
    return $fieldResults;
}

function score_engine(InferenceEngine $engine, array $key): array
{
    $checked = 0; $correct = 0; $rows = [];
    foreach ($key as $entry) {
        $res  = $engine->organizeItem($entry['raw']);
        $item = $res['item'] ?? Schema::blankItem();
        $rows[] = [
            'raw'      => $entry['raw'],
            'category' => $item['category'],
            'fields'   => score_fields($item, $entry['expect'], $checked, $correct),
        ];
    }
    return ['checked' => $checked, 'correct' => $correct,
            'accuracy' => $checked ? round(100 * $correct / $checked, 1) : 0.0, 'rows' => $rows];
}

/** Score the image answer key by reading each photo file and running vision. */
function score_images(InferenceEngine $engine, array $key): array
{
    $checked = 0; $correct = 0; $rows = [];
    foreach ($key as $entry) {
        $path = Config::path($entry['file']);
        $data = is_file($path) ? base64_encode((string)file_get_contents($path)) : '';
        $res  = $engine->organizeImage(['name' => basename($entry['file']), 'mime' => $entry['mime'] ?? 'image/png', 'data' => $data]);
        $item = $res['item'] ?? Schema::blankItem();
        $rows[] = [
            'label'    => $entry['label'],
            'file'     => $entry['file'],
            'category' => $item['category'],
            'fields'   => score_fields($item, $entry['expect'], $checked, $correct),
        ];
    }
    return ['checked' => $checked, 'correct' => $correct,
            'accuracy' => $checked ? round(100 * $correct / $checked, 1) : 0.0, 'rows' => $rows];
}

$key      = SampleData::answerKey();
$imageKey = SampleData::imageAnswerKey();

// Baseline: local rule-based model.
$localEngine = new InferenceEngine(new LocalLLM(['model' => 'rule-based-v1']));
$results = ['local' => score_engine($localEngine, $key)];

// Active cloud provider (if any) for the before/after story.
$imageResults = [];
$imageScored  = false;
$active = ModelFactory::effectiveProvider();
if ($active !== 'local') {
    $cloudEngine = new InferenceEngine(ModelFactory::create($active));
    $results[$active] = score_engine($cloudEngine, $key);
    if ($cloudEngine->supportsVision()) {
        $imageResults[$active] = score_images($cloudEngine, $imageKey);
        $imageScored = true;
    }
}

// The image key shown to the UI even in demo mode (photos + expected answers).
$imageKeyPublic = array_map(fn($e) => ['file' => $e['file'], 'label' => $e['label'], 'expect' => $e['expect']], $imageKey);

send_json([
    'ok'            => true,
    'item_count'    => count($key),
    'results'       => $results,
    'image_key'     => $imageKeyPublic,
    'image_results' => $imageResults,
    'image_scored'  => $imageScored,
    'note'          => 'Field-by-field accuracy vs a hand-written answer key. "local" is the no-API baseline; the image set is scored only when a vision model (Claude) is configured.',
]);
