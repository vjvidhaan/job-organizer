<?php
/**
 * actions.php — the next-action checklist.
 *   GET  api/actions.php?job_id=1   -> a job's actions + its completion ratio
 *   POST api/actions.php            -> toggle one action's done state
 *        { "id": 12, "done": true }
 */
require_once __DIR__ . '/bootstrap.php';
require_access();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $jobId = (int)($_GET['job_id'] ?? 0);
    if ($jobId <= 0) fail('missing job_id');
    $actions = Db::listActions($jobId);
    $done = 0;
    foreach ($actions as $a) if ($a['done']) $done++;
    send_json(['ok' => true, 'actions' => $actions, 'done' => $done, 'total' => count($actions)]);
}

if ($method !== 'POST') fail('method not allowed', 405);

$body = json_body();
$id   = (int)($body['id'] ?? 0);
if ($id <= 0) fail('missing action id');
$done = array_key_exists('done', $body) ? (bool)$body['done'] : true;

$res = Db::setActionDone($id, $done);
if ($res === null) fail('action not found', 404);

send_json(['ok' => true, 'id' => $id, 'done' => $done, 'stats' => Db::actionStats()]);
