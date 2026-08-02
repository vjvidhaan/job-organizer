<?php
/**
 * seed.php — (re)seed the database with the curated sample jobs.
 * Run:  php scripts/seed.php [--reset]
 *
 * The app auto-seeds on first load, so this is only needed to reseed or to
 * seed a MySQL database from the command line during setup.
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/src/support/Compliance.php';
require_once APP_ROOT . '/api/Db.php';

$reset = in_array('--reset', $argv, true);
$pdo = Db::pdo();

if ($reset) {
    $pdo->exec('DELETE FROM items');
    $pdo->exec('DELETE FROM actions');
    $pdo->exec('DELETE FROM jobs');
    echo "Cleared existing data.\n";
}

$existing = (int) $pdo->query('SELECT COUNT(*) AS c FROM jobs')->fetch()['c'];
if ($existing > 0 && !$reset) {
    echo "Database already has {$existing} job(s). Use --reset to reseed.\n";
    exit(0);
}

foreach (SampleData::seedJobs() as $job) {
    $id = Db::createJob($job['name'], $job['client'] ?? null, $job['address'] ?? null, $job['status'] ?? 'in_progress');
    foreach ($job['items'] as $i => $item) Db::addItem($id, $item, $i);
    Db::syncActions($id, Aggregator::nextActions($job['items']));
    echo "Seeded '{$job['name']}' ({$id}) with " . count($job['items']) . " items.\n";
}
echo "Done. Driver: " . Db::driver() . "\n";
