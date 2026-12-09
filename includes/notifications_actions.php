<?php
// Handles the button clicks (mark read / mark all / clear / dismiss) on the View-All pages.
// Must be included BEFORE any HTML is printed, because it redirects afterwards.
require_once __DIR__ . '/notifications.php';
notifications_ensure_schema($conn);
start_session_once();
$user_id = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['notification_id'] ?? 0);
    $stmt = null;
    if ($action === 'read_all') {
        $stmt = mysqli_prepare($conn, 'UPDATE notifications SET is_read = 1 WHERE user_id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
    } elseif ($action === 'clear_read') {
        $stmt = mysqli_prepare($conn, 'DELETE FROM notifications WHERE user_id = ? AND is_read = 1');
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
    } elseif ($action === 'read' && $id) {
        $stmt = mysqli_prepare($conn, 'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
    } elseif ($action === 'delete' && $id) {
        $stmt = mysqli_prepare($conn, 'DELETE FROM notifications WHERE notification_id = ? AND user_id = ?');
        mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
    }
    if ($stmt) { mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
    header('Location: notifications.php' . (isset($_POST['filter']) && $_POST['filter'] === 'unread' ? '?filter=unread' : ''));
    exit;
}