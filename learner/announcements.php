<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/announcement_audience.php';
announcement_ensure_schema($conn);

// ==================== FETCH ALL ANNOUNCEMENTS FOR LEARNERS ====================
$announcements = mysqli_query($conn,
    "SELECT a.*, u.full_name AS author_name
     FROM announcements a
     JOIN users u ON a.created_by = u.user_id
     WHERE " . announcement_learner_filter_sql($_SESSION['user_id']) . "
     ORDER BY a.is_pinned DESC, a.created_at DESC"
);
$announcements_list = $announcements ? mysqli_fetch_all($announcements, MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="theme-color" content="#1264a3">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="DigiSkil">
    <link rel="manifest" href="../manifest.webmanifest">
    <link rel="apple-touch-icon" href="../assets/img/digiskil-offline-icon-192.png">
    <link rel="stylesheet" href="../assets/css/pwa.css?v=<?php echo filemtime('../assets/css/pwa.css'); ?>">

    <meta charset="UTF-8">
    <title>Announcements - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>Announcements</h1>
        <p>News and updates from your facilitators.</p>
    </div>

    <div class="dashboard-section">
        <?php if (count($announcements_list) === 0): ?>
            <p class="no-competencies">No announcements yet. Check back soon.</p>
        <?php else: ?>
            <?php foreach ($announcements_list as $a): ?>
                <div class="announcement-item">
                    <div class="announcement-item-top">
                        <span class="announcement-title"><?php echo htmlspecialchars($a['title']); ?></span>
                        <?php if ($a['is_pinned']): ?><span class="announcement-pin">Pinned</span><?php endif; ?>
                    </div>
                    <div class="announcement-message"><?php echo nl2br(htmlspecialchars($a['message'])); ?></div>
                    <div class="announcement-meta">
                        <?php echo htmlspecialchars($a['author_name']); ?> &middot; <?php echo date('M j, Y', strtotime($a['created_at'])); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>