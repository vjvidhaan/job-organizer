<?php
/** status.php — health & configuration snapshot for the UI header/banner. */
require_once __DIR__ . '/bootstrap.php';

$provider = ModelFactory::effectiveProvider();
$configured = Config::activeProvider();

// Open the DB so Db::driver() reflects the real, connected driver (and so the
// tables/seed exist before the UI makes its first data call).
try { Db::pdo(); } catch (\Throwable $e) { /* surfaced by data endpoints */ }

send_json([
    'ok'              => true,
    'app'             => 'Job Organizer',
    'configured_provider' => $configured,
    'effective_provider'  => $provider,   // may be "local" if no key set
    'ai_ready'        => Config::aiReady(),
    'demo_mode'       => ($provider === 'local'),
    'db_driver'       => Db::driver(),
    'categories'      => Schema::categories(),
    'guardrails'      => Schema::guardrails(),
]);
