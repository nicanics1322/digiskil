<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
$notif_role = 'learner';
require_once '../includes/notifications_actions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css">
</head>
<body>
<?php include '_header.php'; ?>
    <div class="dashboard-panel">
        <?php include '../includes/notifications_page.php'; ?>
    </div>
<?php include '_footer.php'; ?>
</body>
</html>