<?php
require_once '../includes/auth_check.php';
require_once '../includes/db_connect.php';
require_role('facilitator');
$notif_role = 'facilitator';
require_once '../includes/notifications_actions.php';
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><title>Notifications - DigiSkil</title>
<link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/admin.css">
</head><body>
<?php include '_sidebar.php'; ?>
<div class="dashboard-header"><h1>Notifications</h1><p>Course updates and publishing activity relevant to your account.</p></div>
<div class="dashboard-panel">
<?php include '../includes/notifications_page.php'; ?>
</div>
<?php include '_footer.php'; ?>
</body></html>