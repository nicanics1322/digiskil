<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';

$faqs = mysqli_query($conn,
    "SELECT question, answer FROM faqs WHERE status = 'published' ORDER BY display_order ASC, faq_id ASC"
)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Help / FAQs - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <h1>Help / FAQs</h1>
    <p class="welcome-text">Answers to common questions.</p>

    <div class="dashboard-panel">
        <?php if (count($faqs) === 0): ?>
            <p class="empty-note">No FAQs have been published yet. Check back soon.</p>
        <?php else: ?>
            <?php foreach ($faqs as $faq): ?>
                <div style="margin-bottom:18px; padding-bottom:18px; border-bottom:1px solid #e2e8f0;">
                    <h2 style="margin-bottom:6px;"><?php echo htmlspecialchars($faq['question']); ?></h2>
                    <p style="white-space:pre-wrap; color:#334155;"><?php echo htmlspecialchars($faq['answer']); ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>