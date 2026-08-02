<?php
/**
 * cleanup.php — housekeeping: clear the response cache and rotate logs.
 * Run:  php scripts/cleanup.php
 */
require_once dirname(__DIR__) . '/config/config.php';

$cache = Config::path('data/cache');
$removed = 0;
foreach (glob($cache . '/item_*.json') ?: [] as $f) { @unlink($f); $removed++; }
echo "Removed {$removed} cached responses.\n";

$log = Config::path(Config::logging()['destination'] ?? 'data/cache/app.log');
if (is_file($log)) { @unlink($log); echo "Cleared log {$log}.\n"; }
echo "Cleanup complete.\n";
