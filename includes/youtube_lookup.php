<?php
// JSON endpoint for the lesson form: GET youtube_lookup.php?url=<youtube link>
// Staff only (admin / facilitator). Throttled so a stuck page cannot burn the daily YouTube quota.
require_once __DIR__ . '/functions.php';
start_session_once();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function yt_json($status, array $payload) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

$role = $_SESSION['user_role'] ?? null;
if (!isset($_SESSION['user_id']) || !in_array($role, ['admin', 'facilitator'], true)) {
    yt_json(403, ['ok' => false, 'code' => 'forbidden', 'message' => 'Only admins and facilitators can check videos.']);
}
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') === 'cross-site') {
    yt_json(403, ['ok' => false, 'code' => 'forbidden', 'message' => 'Cross-site requests are not allowed.']);
}

// At most 30 checks per minute per login session.
$now = time();
$hits = array_values(array_filter((array) ($_SESSION['yt_lookup_hits'] ?? []), function ($t) use ($now) { return $t > $now - 60; }));
if (count($hits) >= 30) {
    session_write_close();
    yt_json(429, ['ok' => false, 'code' => 'throttled', 'message' => 'Too many checks. Wait a moment and try again.']);
}
$hits[] = $now;
$_SESSION['yt_lookup_hits'] = $hits;
session_write_close();

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/youtube_api.php';

$id = youtube_extract_id($_GET['url'] ?? '');
if (!$id) {
    yt_json(200, ['ok' => false, 'code' => 'bad_url', 'message' => 'That does not look like a YouTube video link.']);
}
yt_json(200, youtube_lookup($conn, $id, isset($_GET['refresh'])));