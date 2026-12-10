<?php
// cloud/send_changes.php — returns records changed on the cloud since a given timestamp
ob_start();
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    ob_end_clean();
    exit;
}

require __DIR__ . '/../dbconn.php';
// ─── API KEY ────────────────────────────────────────────────────────────────
$SHARED_API_KEY = 'ce6d7ea92a3106b91db7cb46cc5946d80eac3cb3fc9fb869e20715117446b7ec';
$incoming       = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');

if (!hash_equals($SHARED_API_KEY, $incoming)) {
    http_response_code(401);
    ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Invalid API key']);
    exit;
}

// ─── Read request body ──────────────────────────────────────────────────────
$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);
if (!is_array($body)) $body = [];

// ─── PING ───────────────────────────────────────────────────────────────────
if (isset($_GET['ping']) || !empty($body['ping'])) {
    ob_end_clean();
    echo json_encode(['ok' => true, 'message' => 'pong', 'time' => date('c')]);
    exit;
}

if (empty($body)) {
    http_response_code(400);
    ob_end_clean();
    echo json_encode(['ok' => false, 'message' => 'Invalid JSON']);
    exit;
}

// ─── Configuration ──────────────────────────────────────────────────────────
// Only these tables are downloadable from cloud → local.
// They must match the tables the local `download_worker.php` expects.
$DOWNLOADABLE = [
    'products',
    'new_user',
    'payment_methods',
];

// Per-table "changed since" column. Used to detect records modified after
// the local POS's last download timestamp for that table.
$RECENCY_COLUMN = [
    'products'        => 'date_added',   // if you add updated_at later, switch to that
    'new_user'        => 'created_at',
    'payment_methods' => 'updated_at',   // payment_methods already has updated_at
];

$changedSince = $body['changed_since'] ?? [];  // e.g. ['products' => '2026-10-29 08:00:00', ...]
$requestedTypes = $body['tables'] ?? $DOWNLOADABLE;

$result = [
    'ok'      => true,
    'timestamp' => date('Y-m-d H:i:s'),
    'counts'  => [],
    'data'    => [],
];

foreach ($requestedTypes as $table) {
    if (!in_array($table, $DOWNLOADABLE, true)) continue;
    if (!isset($RECENCY_COLUMN[$table])) continue;

    $col = $RECENCY_COLUMN[$table];
    $since = $changedSince[$table] ?? '';
    if ($since === '') {
        // First-time sync: pull everything from the beginning
        $since = '1970-01-01 00:00:00';
    }
    $esc = $conn->real_escape_string($since);

    // Exclude password from user download
    $cols = ($table === 'new_user')
        ? 'id, username, fullname, type, email, created_at'
        : '*';

    $rows = [];
    $sql  = "SELECT {$cols} FROM `{$table}` WHERE `{$col}` > '{$esc}' ORDER BY id ASC LIMIT 5000";
    $res  = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) $rows[] = $row;
    } else {
        error_log("send_changes: {$table} query failed: " . $conn->error);
    }

    $result['counts'][$table] = count($rows);
    $result['data'][$table]   = $rows;
}

// Clean output buffer
$buffer = ob_get_clean();
if (!empty($buffer)) {
    error_log('send_changes.php discarded output: ' . substr($buffer, 0, 500));
}

echo json_encode($result);