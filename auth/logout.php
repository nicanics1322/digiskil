<?php
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
start_session_once();

if (isset($_SESSION['user_id'])) {
    log_activity($conn, 'Logged out');
}

// Clear all session data
$_SESSION = [];
session_destroy();

redirect_to('login.php');
?>