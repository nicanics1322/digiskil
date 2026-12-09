<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

$errors = [];
$success_msg = '';

// ---------- HANDLE SUBMIT ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit') {
    $subject = clean_input($_POST['subject']);
    $message = trim($_POST['message']);

    if (empty($subject)) {
        $errors[] = "Subject is required.";
    }
    if (empty($message)) {
        $errors[] = "Please describe your feedback or concern.";
    }

    if (empty($errors)) {
        $stmt = mysqli_prepare($conn,
            "INSERT INTO feedback (user_id, subject, message, status) VALUES (?, ?, ?, 'new')"
        );
        mysqli_stmt_bind_param($stmt, "iss", $_SESSION['user_id'], $subject, $message);
        if (mysqli_stmt_execute($stmt)) {
            $new_feedback_id = (int) mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            log_activity($conn, 'Submitted feedback', '"' . $subject . '"');

            // Let every active admin and facilitator know there is new feedback.
            // A notification problem must never block the learner's submission.
            try {
                $staff_rs = mysqli_query($conn,
                    "SELECT user_id FROM users
                      WHERE role IN ('admin','facilitator') AND account_status = 'active' AND status <> 'suspended'");
                if ($staff_rs) {
                    $note = $_SESSION['full_name'] . ' sent feedback: "' . mb_substr($subject, 0, 150) . '"';
                    foreach ($staff_rs->fetch_all(MYSQLI_ASSOC) as $staff) {
                        $sid = (int) $staff['user_id'];
                        create_notification($conn, $sid, 'New learner feedback', $note, 'feedback', null,
                            'feedback.php?view=' . $new_feedback_id, 'feedback_' . $new_feedback_id . '_' . $sid, true);
                    }
                }
            } catch (Throwable $e) {
                // ignore
            }

            redirect_to('feedback.php?sent=1');
        } else {
            $errors[] = "Failed to submit feedback. Please try again.";
        }
        mysqli_stmt_close($stmt);
    }
}

if (isset($_GET['sent'])) {
    $success_msg = "Thanks — your feedback has been submitted.";
}

$status_badge_class = [
    'new'      => 'badge-draft',
    'reviewed' => 'badge-archived',
    'resolved' => 'badge-published',
];

// ---------- MY SUBMITTED FEEDBACK ----------
$my_stmt = mysqli_prepare($conn,
    "SELECT feedback_id, subject, status, created_at FROM feedback WHERE user_id = ? ORDER BY created_at DESC"
);
mysqli_stmt_bind_param($my_stmt, "i", $_SESSION['user_id']);
mysqli_stmt_execute($my_stmt);
$my_feedback = mysqli_stmt_get_result($my_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($my_stmt);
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
    <title>Feedback - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>Feedback</h1>
        <p>Send a suggestion or concern to your facilitator and the admin team.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo "<li>$e</li>"; ?></ul>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo $success_msg; ?></div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Submit Feedback</h2>
        <form method="POST" action="feedback.php" class="stacked-form">
            <input type="hidden" name="action" value="submit">

            <label>Subject</label>
            <input type="text" name="subject" required
                   placeholder="e.g., I'm having trouble with the Email Basics quiz"
                   value="<?php echo isset($_POST['subject']) ? htmlspecialchars($_POST['subject']) : ''; ?>">

            <label>Message</label>
            <textarea name="message" rows="6" required
                      placeholder="Describe your suggestion, concern, or issue in detail."><?php echo isset($_POST['message']) ? htmlspecialchars($_POST['message']) : ''; ?></textarea>

            <button type="submit">Submit Feedback</button>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>My Submitted Feedback (<?php echo count($my_feedback); ?>)</h2>
        <?php if (count($my_feedback) === 0): ?>
            <p class="empty-note">You haven't submitted any feedback yet.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Status</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($my_feedback as $f): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($f['subject']); ?></td>
                        <td>
                            <span class="badge <?php echo $status_badge_class[$f['status']]; ?>">
                                <?php echo ucfirst($f['status']); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($f['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>