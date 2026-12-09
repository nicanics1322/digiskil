<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';

$faqs = mysqli_query($conn,
    "SELECT question, answer FROM faqs WHERE status = 'published' ORDER BY display_order ASC, faq_id ASC"
)->fetch_all(MYSQLI_ASSOC);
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
    <title>Help / FAQs - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>Help / FAQs</h1>
        <p>Answers to common questions. Can't find yours? Send us feedback from the Feedback page.</p>
    </div>

    <?php if (count($faqs) === 0): ?>
        <div class="empty-state">
            <p>No FAQs have been published yet. Check back soon.</p>
        </div>
    <?php else: ?>
        <?php foreach ($faqs as $faq): ?>
        <div class="dashboard-panel" style="margin-bottom:16px;">
            <h2 style="margin-bottom:8px;"><?php echo htmlspecialchars($faq['question']); ?></h2>
            <p style="white-space:pre-wrap; color:#334155;"><?php echo htmlspecialchars($faq['answer']); ?></p>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>
