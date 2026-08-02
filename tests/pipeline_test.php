<?php
/**
 * pipeline_test.php — smoke + contract tests for the Job Organizer pipeline.
 * Runs entirely offline with the local rule-based engine. No API key needed.
 *
 *   php tests/pipeline_test.php
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/src/support/Compliance.php';
require_once APP_ROOT . '/src/inference/InferenceEngine.php';
require_once APP_ROOT . '/data/samples/SampleData.php';

$pass = 0; $fail = 0;
function check($name, $cond) {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ✓ {$name}\n"; }
    else       { $fail++; echo "  ✗ {$name}\n"; }
}

echo "Job Organizer — pipeline tests\n";
echo "Provider under test: local rule-based\n\n";

$engine = new InferenceEngine(new LocalLLM(['model' => 'rule-based-v1']));

echo "[1] Single item extraction\n";
$r = $engine->organizeItem('Home Depot 6/11 receipt $1,284.50 - 18 base cabinets and hardware.');
$item = $r['item'];
check('returns ok', $r['ok'] === true);
check('category = material_purchase', $item['category'] === 'material_purchase');
check('amount parsed = 1284.50', abs(($item['amount'] ?? 0) - 1284.50) < 0.01);
check('vendor detected = Home Depot', stripos((string)$item['vendor'], 'Home Depot') !== false);
check('has all schema keys', empty(array_diff(array_keys(Schema::blankItem()), array_keys($item))));

echo "\n[2] Guardrails — safety incident\n";
$r = $engine->organizeItem('Tony cut his hand on the tile saw, took him to urgent care.');
check('category = safety_incident', $r['item']['category'] === 'safety_incident');
check('flagged safety_review', in_array('safety_review', $r['item']['flags'], true));
check('needs review', $r['_meta']['needs_review'] === true);

echo "\n[3] Guardrails — never invent money\n";
$r = $engine->organizeItem('Client wants to add under-cabinet LED lighting, need to price it.');
check('amount is null (not invented)', $r['item']['amount'] === null);
check('flagged missing_amount', in_array('missing_amount', $r['item']['flags'], true));

echo "\n[4] Stream split + aggregate\n";
$streams = SampleData::rawStreams();
$stream = reset($streams);
$out = $engine->organizeStream($stream, ['name' => 'Test Job']);
check('multiple items extracted', count($out['items']) >= 5);
check('summary has timeline', isset($out['summary']['timeline']) && count($out['summary']['timeline']) === count($out['items']));
check('summary computes spend', is_numeric($out['summary']['total_spend']));

echo "\n[5] JSON parser repair\n";
$parsed = ResponseParser::extractJson("Here is the JSON:\n```json\n{\"category\":\"delivery\",\"amount\":50,}\n```\nHope that helps!");
check('extracts from fenced+trailing-comma', is_array($parsed) && $parsed['category'] === 'delivery');

echo "\n[6] Accuracy harness runs\n";
$key = SampleData::answerKey();
check('answer key has 10 items', count($key) === 10);
check('image answer key present', count(SampleData::imageAnswerKey()) >= 3);

echo "\n[7] Next actions derived from items\n";
$acts = Aggregator::nextActions([
    ['title' => 'Hand injury', 'flags' => ['safety_review'], 'follow_up_actions' => []],
    ['title' => 'LED add', 'flags' => ['missing_amount'], 'follow_up_actions' => ['Send the client a price']],
]);
check('includes follow-up action', in_array('Send the client a price', $acts, true));
check('includes safety action', (bool)preg_grep('/Review safety item/', $acts));
check('includes missing-cost action', (bool)preg_grep('/missing cost/', $acts));

echo "\n[8] Image item (offline stub, no vision)\n";
$r = $engine->organizeImage(['name' => 'site.jpg', 'mime' => 'image/jpeg', 'data' => base64_encode('notarealimage')]);
check('returns ok', !empty($r['ok']));
check('category = photo_documentation', $r['item']['category'] === 'photo_documentation');
check('flagged for human', in_array('needs_human', $r['item']['flags'], true));
$r2 = $engine->organizeImage(['name' => 'r.jpg', 'mime' => 'image/jpeg', 'data' => base64_encode('x'), 'caption' => 'Home Depot receipt $842.19']);
check('caption drives extraction (amount)', abs(($r2['item']['amount'] ?? 0) - 842.19) < 0.01);
check('tagged as photo', in_array('photo', $r2['item']['tags'] ?? [], true));

echo "\n[9] Date grounding (drop dates not written in the item)\n";
check('keeps a date written as 6/14', Compliance::dateIsGrounded('2024-06-14', 'inspection passed 6/14, signed card'));
check('keeps a date written as "June 14"', Compliance::dateIsGrounded('2024-06-14', 'passed on June 14 by inspector'));
check('rejects a date not in the text', !Compliance::dateIsGrounded('2024-06-14', 'poured the footings today'));
$grounded = Compliance::groundDate(['occurred_at' => '2024-06-14', 'flags' => [], 'compliance_notes' => null], 'poured the footings, no date here');
check('drops the ungrounded date', $grounded['occurred_at'] === null);
check('flags date_unverified', in_array('date_unverified', $grounded['flags'], true));
$kept = Compliance::groundDate(['occurred_at' => '2024-06-14', 'flags' => [], 'compliance_notes' => null], 'inspection 6/14 passed');
check('keeps the grounded date', $kept['occurred_at'] === '2024-06-14');

echo "\n----------------------------------------\n";
echo "PASS: {$pass}   FAIL: {$fail}\n";
exit($fail === 0 ? 0 : 1);
