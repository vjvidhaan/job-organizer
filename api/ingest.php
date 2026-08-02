<?php
/**
 * ingest.php — the core endpoint. Takes a messy job stream, runs the full
 * AI pipeline, stores the structured items under a job, and returns the
 * organized items + a computed summary/timeline.
 *
 *   POST api/ingest.php
 *   { "stream": "...", "job_name": "Maple St", "client": "...", "address": "...",
 *     "job_id": 3 (optional, append to existing job), "save": true }
 */
require_once __DIR__ . '/bootstrap.php';
require_access();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') fail('POST required', 405);

$body   = json_body();
$stream = trim((string)($body['stream'] ?? ''));
$save   = array_key_exists('save', $body) ? (bool)$body['save'] : true;
$images = read_images($body);

if ($stream === '' && !$images) fail('empty stream — paste text or add a photo');
if (mb_strlen($stream) > 20000) fail('input too large (max 20000 chars)');

$jobMeta = [
    'name'    => trim((string)($body['job_name'] ?? 'Untitled Job')),
    'client'  => trim((string)($body['client'] ?? '')) ?: null,
    'address' => trim((string)($body['address'] ?? '')) ?: null,
];

$engine = new InferenceEngine();
$result = $engine->organizeStream($stream, $jobMeta, $images);
$items  = $result['items'];

$summary = $result['summary'];
$summary = (new Chain())->narrate($summary, $items);

$jobId = null;
if ($save) {
    $jobId = (int)($body['job_id'] ?? 0);
    if ($jobId <= 0) {
        $jobId = Db::createJob($jobMeta['name'], $jobMeta['client'], $jobMeta['address']);
    }
    foreach ($items as $i => $item) {
        Db::addItem($jobId, $item, $item['source_index'] ?? $i);
    }
    // materialize the next-action checklist for the dashboard metric + tab
    Db::syncActions($jobId, $summary['next_actions'] ?? Aggregator::nextActions($items));
}

send_json([
    'ok'       => true,
    'job_id'   => $jobId,
    'saved'    => $save,
    'provider' => $engine->providerName(),
    'demo_mode'=> (ModelFactory::effectiveProvider() === 'local'),
    'items'    => $items,
    'summary'  => $summary,
]);
