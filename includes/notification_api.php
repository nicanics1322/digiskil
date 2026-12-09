<?php
// JSON endpoint behind the notification bell. Every query is scoped to the
// logged-in user's own user_id, so nobody can read or change another user's rows.
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/notifications.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
notifications_ensure_schema($conn);
start_session_once();
$user_id = (int) ($_SESSION['user_id'] ?? 0);
$role = (string) ($_SESSION['user_role'] ?? '');
$action = $_REQUEST['action'] ?? 'list';

if (!$user_id) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required']);
    exit;
}

// Changes must be POST (never triggered by a plain link or image tag).
$mutating = in_array($action, ['read', 'read_all', 'delete'], true);
if ($mutating && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

if ($action === 'read') {
    $id = (int) ($_POST['notification_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
} elseif ($action === 'read_all') {
    $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
} elseif ($action === 'delete') {
    $id = (int) ($_POST['notification_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "DELETE FROM notifications WHERE notification_id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

$count_stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total, COALESCE(MAX(notification_id), 0) AS latest FROM notifications WHERE user_id = ? AND is_read = 0");
mysqli_stmt_bind_param($count_stmt, 'i', $user_id);
mysqli_stmt_execute($count_stmt);
$c = mysqli_stmt_get_result($count_stmt)->fetch_assoc();
mysqli_stmt_close($count_stmt);

$out = ['ok' => true, 'unread' => (int) $c['total'], 'latest_unread_id' => (int) $c['latest'], 'role' => $role];

// Polling clients send the last state they saw; skip the list when nothing changed.
$since = isset($_GET['since']) ? (int) $_GET['since'] : -1;
$sig = (int) $c['total'] . ':' . (int) $c['latest'];
if ($action === 'list' && isset($_GET['sig']) && $_GET['sig'] === $sig) {
    $out['unchanged'] = true;
    $out['sig'] = $sig;
    echo json_encode($out);
    exit;
}
$out['sig'] = $sig;

$list_stmt = mysqli_prepare($conn,
    "SELECT notification_id, module_id, title, message, notification_type, related_url,
            actor_name, actor_role, is_read, created_at
       FROM notifications
      WHERE user_id = ?
      ORDER BY created_at DESC, notification_id DESC
      LIMIT 20");
mysqli_stmt_bind_param($list_stmt, 'i', $user_id);
mysqli_stmt_execute($list_stmt);
$items = mysqli_stmt_get_result($list_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($list_stmt);
foreach ($items as &$it) {
    // Learners never receive who did what, even if an old row carries it.
    if ($role === 'learner') { $it['actor_name'] = null; $it['actor_role'] = null; }
    $it['created_label'] = date('M j, Y g:i A', strtotime($it['created_at']));
}
unset($it);
$out['items'] = $items;
echo json_encode($out);