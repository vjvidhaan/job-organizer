<?php
/**
 * organize.php — stateless "try it now": organize pasted text WITHOUT saving.
 * Same pipeline as ingest, but nothing is written to the DB. Great for the
 * homepage demo box.
 *
 *   POST api/organize.php  { "stream": "..." }
 */
require_once __DIR__ . '/bootstrap.php';
require_access();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') fail('POST required', 405);

$body   = json_body();
$stream = trim((string)($body['stream'] ?? ''));
$images = read_images($body);
if ($stream === '' && !$images) fail('empty stream — paste text or add a photo');
if (mb_strlen($stream) > 20000) fail('input too large (max 20000 chars)');

$engine  = new InferenceEngine();
$result  = $engine->organizeStream($stream, ['name' => 'Preview'], $images);
$summary = (new Chain())->narrate($result['summary'], $result['items']);

send_json([
    'ok'        => true,
    'provider'  => $engine->providerName(),
    'demo_mode' => (ModelFactory::effectiveProvider() === 'local'),
    'items'     => $result['items'],
    'summary'   => $summary,
]);
