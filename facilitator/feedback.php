<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

start_session_once();
if (empty($_SESSION['feedback_csrf'])) {
    $_SESSION['feedback_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['feedback_csrf'];

$errors = [];
$success_msg = '';
$valid_statuses = ['new', 'reviewed', 'resolved'];

// ---------- HANDLE SUBMIT (facilitator -> admin team) ----------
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
            try { notify_feedback_from_staff($conn, $new_feedback_id, $subject); } catch (Throwable $e) { /* saved either way */ }
            redirect_to('feedback.php?sent=1');
        } else {
            $errors[] = "Failed to submit feedback. Please try again.";
        }
        mysqli_stmt_close($stmt);
    }
}

// ---------- HANDLE STATUS CHANGE (learner feedback only) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_status') {
    $feedback_id = (int) ($_POST['feedback_id'] ?? 0);
    $new_status  = $_POST['status'] ?? '';
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $errors[] = "Your session check expired. Refresh the page and try again.";
    } elseif (!in_array($new_status, $valid_statuses, true)) {
        $errors[] = "Invalid status.";
    } else {
        $stmt = mysqli_prepare($conn,
            "UPDATE feedback f JOIN users u ON u.user_id = f.user_id
                SET f.status = ?
              WHERE f.feedback_id = ? AND u.role = 'learner'"
        );
        mysqli_stmt_bind_param($stmt, "si", $new_status, $feedback_id);
        mysqli_stmt_execute($stmt);
        $changed = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        if ($changed) {
            log_activity($conn, 'Marked feedback ' . $new_status, 'Feedback ID ' . $feedback_id);
            try { notify_feedback_status($conn, $feedback_id, $new_status); } catch (Throwable $e) { /* status is saved */ }
        }
        redirect_to("feedback.php?view=$feedback_id&updated=1");
    }
}

if (isset($_GET['sent'])) {
    $success_msg = "Thanks — your feedback has been submitted.";
}
if (isset($_GET['updated'])) {
    $success_msg = "Status updated.";
}

$status_badge_class = [
    'new'      => 'badge-draft',
    'reviewed' => 'badge-archived',
    'resolved' => 'badge-published',
];

// ======================================================================
// MODE: DETAIL VIEW of one learner's feedback  (?view=<feedback_id>)
// ======================================================================
$view_item = null;
if (isset($_GET['view'])) {
    $view_id = (int) $_GET['view'];
    $stmt = mysqli_prepare($conn,
        "SELECT f.*, u.full_name, u.username
           FROM feedback f
           JOIN users u ON u.user_id = f.user_id
          WHERE f.feedback_id = ? AND u.role = 'learner'"
    );
    mysqli_stmt_bind_param($stmt, "i", $view_id);
    mysqli_stmt_execute($stmt);
    $view_item = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$view_item) {
        redirect_to('feedback.php');
    }
}

// ======================================================================
// MODE: INBOX + my own feedback
// ======================================================================
if (!$view_item) {
    // Learner feedback inbox
    $status_filter = $_GET['status'] ?? 'all';
    $where = "u.role = 'learner'";
    if (in_array($status_filter, $valid_statuses, true)) {
        $where .= " AND f.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
    }
    $learner_feedback = mysqli_query($conn,
        "SELECT f.feedback_id, f.subject, f.status, f.created_at, u.full_name
           FROM feedback f
           JOIN users u ON u.user_id = f.user_id
          WHERE $where
          ORDER BY (f.status = 'new') DESC, f.created_at DESC"
    )->fetch_all(MYSQLI_ASSOC);

    $new_count = (int) mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM feedback f JOIN users u ON u.user_id = f.user_id
          WHERE u.role = 'learner' AND f.status = 'new'"))['total'];
    $total_count = (int) mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM feedback f JOIN users u ON u.user_id = f.user_id
          WHERE u.role = 'learner'"))['total'];

    // My own submissions to the admin team
    $my_stmt = mysqli_prepare($conn,
        "SELECT feedback_id, subject, status, created_at FROM feedback WHERE user_id = ? ORDER BY created_at DESC"
    );
    mysqli_stmt_bind_param($my_stmt, "i", $_SESSION['user_id']);
    mysqli_stmt_execute($my_stmt);
    $my_feedback = mysqli_stmt_get_result($my_stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($my_stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Feedback - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

<?php if ($view_item): ?>

    <p class="breadcrumb">
        <a href="feedback.php">Feedback</a> &raquo; <?php echo htmlspecialchars($view_item['subject']); ?>
    </p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo '<li>' . htmlspecialchars($e) . '</li>'; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo htmlspecialchars($success_msg); ?></div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <h2>
            <?php echo htmlspecialchars($view_item['subject']); ?>
            <span class="badge <?php echo $status_badge_class[$view_item['status']]; ?>" style="margin-left:8px;">
                <?php echo ucfirst($view_item['status']); ?>
            </span>
        </h2>
        <p><strong>From:</strong> <?php echo htmlspecialchars($view_item['full_name']); ?> (Learner)</p>
        <p><strong>Submitted:</strong> <?php echo date('M d, Y g:i A', strtotime($view_item['created_at'])); ?></p>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-top:14px; white-space:pre-wrap;"><?php echo htmlspecialchars($view_item['message']); ?></div>

        <div style="margin-top:18px; display:flex; gap:10px; flex-wrap:wrap;">
            <?php foreach (['reviewed' => 'Mark Reviewed', 'resolved' => 'Mark Resolved', 'new' => 'Reopen'] as $st => $label): ?>
                <?php if ($view_item['status'] !== $st): ?>
                <form method="POST" action="feedback.php" style="margin:0;">
                    <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="feedback_id" value="<?php echo (int) $view_item['feedback_id']; ?>">
                    <input type="hidden" name="status" value="<?php echo $st; ?>">
                    <button type="submit" class="btn-secondary" style="margin:0;"><?php echo $label; ?></button>
                </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>

<?php else: ?>

    <h1>Feedback</h1>
    <p class="welcome-text">Suggestions and concerns sent in by learners, plus a way to send your own to the admin team.</p>

    <?php if (!empty($errors)): ?>
        <div class="error-box">
            <ul><?php foreach ($errors as $e) echo '<li>' . htmlspecialchars($e) . '</li>'; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($success_msg): ?>
        <div class="success-box"><?php echo htmlspecialchars($success_msg); ?></div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_count; ?></span>
            <span class="stat-label">Learner Feedback</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $new_count; ?></span>
            <span class="stat-label">Awaiting Review</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Learner Feedback (<?php echo count($learner_feedback); ?>)</h2>
        <form method="GET" action="feedback.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-bottom:12px;">
            <div style="min-width:200px;">
                <label>Status</label>
                <select name="status" onchange="this.form.submit()">
                    <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="new" <?php echo $status_filter === 'new' ? 'selected' : ''; ?>>New</option>
                    <option value="reviewed" <?php echo $status_filter === 'reviewed' ? 'selected' : ''; ?>>Reviewed</option>
                    <option value="resolved" <?php echo $status_filter === 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                </select>
            </div>
            <noscript><button type="submit">Filter</button></noscript>
        </form>

        <?php if (count($learner_feedback) === 0): ?>
            <p class="empty-note">No learner feedback<?php echo $status_filter !== 'all' ? ' with that status' : ' yet'; ?>.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>From</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($learner_feedback as $f): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($f['subject']); ?></strong></td>
                        <td><?php echo htmlspecialchars($f['full_name']); ?></td>
                        <td>
                            <span class="badge <?php echo $status_badge_class[$f['status']]; ?>">
                                <?php echo ucfirst($f['status']); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($f['created_at'])); ?></td>
                        <td class="action-links">
                            <a href="feedback.php?view=<?php echo (int) $f['feedback_id']; ?>">View</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Send Feedback to the Admin Team</h2>
        <form method="POST" action="feedback.php" class="stacked-form">
            <input type="hidden" name="action" value="submit">

            <label>Subject</label>
            <input type="text" name="subject" required
                   placeholder="e.g., Suggestion for the Email Basics quiz"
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

<?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>