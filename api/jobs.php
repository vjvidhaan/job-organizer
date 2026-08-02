<?php
/**
 * jobs.php — list / get / delete jobs.
 *   GET  api/jobs.php              -> list all jobs (with counts + spend)
 *   GET  api/jobs.php?id=1         -> one job + its items + computed summary
 *   DELETE api/jobs.php?id=1       -> delete a job and its items
 */
require_once __DIR__ . '/bootstrap.php';
require_access();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) fail('missing id');
    Db::deleteJob($id);
    send_json(['ok' => true, 'deleted' => $id]);
}

if ($method !== 'GET') fail('method not allowed', 405);

$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $job = Db::getJob($id);
    if (!$job) fail('job not found', 404);
    $items = Db::items($id);
    $summary = Aggregator::summarize($items, [
        'id' => $id, 'name' => $job['name'], 'client' => $job['client'], 'address' => $job['address'],
    ]);
    // add AI/deterministic narrative highlights & next actions
    $summary = (new Chain())->narrate($summary, $items);

    // persist the next-action checklist and return it with its checked state
    $actions = Db::syncActions($id, $summary['next_actions'] ?? []);

    send_json(['ok' => true, 'job' => $job, 'items' => $items, 'summary' => $summary, 'actions' => $actions]);
}

send_json(['ok' => true, 'jobs' => Db::listJobs(), 'action_stats' => Db::actionStats()]);
