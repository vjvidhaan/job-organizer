<?php
/**
 * bootstrap.php — shared setup for every API endpoint.
 * Loads config + pipeline classes, sets JSON headers, handles CORS/auth,
 * and provides tiny helpers for reading input and sending responses.
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once APP_ROOT . '/src/support/Compliance.php';
require_once APP_ROOT . '/src/inference/InferenceEngine.php';
require_once APP_ROOT . '/src/prompts/Chain.php';
require_once APP_ROOT . '/api/Db.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Same-origin app; allow simple preflight for flexibility.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-Access-Code');
    http_response_code(204);
    exit;
}

function require_access(): void
{
    $code = Env::get('APP_ACCESS_CODE');
    if (!$code) return; // auth disabled
    $given = $_SERVER['HTTP_X_ACCESS_CODE'] ?? ($_GET['code'] ?? ($_POST['code'] ?? ''));
    if (!hash_equals((string)$code, (string)$given)) {
        send_json(['ok' => false, 'error' => 'unauthorized'], 401);
    }
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return $_POST ?: [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Sanitize an uploaded image list from the request body. Each entry may be
 * { name, mime, data(base64), caption }. Enforces allowed types, a per-image
 * size cap and a max count so a bad request can't blow up memory.
 */
function read_images(array $body): array
{
    $raw = $body['images'] ?? [];
    if (!is_array($raw)) return [];
    $allowed = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp'];
    $out = [];
    foreach ($raw as $img) {
        if (!is_array($img)) continue;
        $data = (string)($img['data'] ?? '');
        // accept a full data URL or a bare base64 string
        if (strpos($data, 'base64,') !== false) $data = substr($data, strpos($data, 'base64,') + 7);
        $data = trim($data);
        $mime = strtolower((string)($img['mime'] ?? 'image/png'));
        if ($mime === 'image/jpg') $mime = 'image/jpeg';
        if ($data === '' || !in_array($mime, $allowed, true)) continue;
        if (strlen($data) > 9000000) continue; // ~6.5 MB decoded, skip oversized
        $out[] = [
            'name'    => substr((string)($img['name'] ?? 'photo'), 0, 120),
            'mime'    => $mime,
            'data'    => $data,
            'caption' => substr(trim((string)($img['caption'] ?? '')), 0, 2000),
        ];
        if (count($out) >= 8) break; // cap
    }
    return $out;
}

function send_json($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $msg, int $status = 400): void
{
    send_json(['ok' => false, 'error' => $msg], $status);
}

set_exception_handler(function ($e) {
    Logger::error('Unhandled API exception', ['err' => $e->getMessage()]);
    $debug = Env::bool('APP_DEBUG', false);
    send_json(['ok' => false, 'error' => $debug ? $e->getMessage() : 'server error'], 500);
});
