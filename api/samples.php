<?php
/** samples.php — return the built-in messy sample streams for the demo. */
require_once __DIR__ . '/bootstrap.php';

$out = [];
foreach (SampleData::rawStreams() as $name => $text) {
    $out[] = ['name' => $name, 'stream' => $text];
}
send_json(['ok' => true, 'samples' => $out]);
