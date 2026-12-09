<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

// ---------- HANDLE STATUS CHANGE ----------
if (isset($_GET['set_status']) && isset($_GET['id']) && in_array($_GET['set_status'], ['new', 'reviewed', 'resolved'], true)) {
    $feedback_id = (int) $_GET['id'];
    $new_status = $_GET['set_status'];
    $stmt = mysqli_prepare($conn, "UPDATE feedback SET status = ? WHERE feedback_id = ?");
    mysqli_stmt_bind_param($stmt, "si", $new_status, $feedback_id);
    mysqli_stmt_execute($stmt);
    $changed = mysqli_stmt_affected_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    if ($changed) {
        log_activity($conn, 'Marked feedback ' . $new_status, 'Feedback ID ' . $feedback_id);
        try { notify_feedback_status($conn, $feedback_id, $new_status); } catch (Throwable $e) { /* status is saved */ }
    }
    redirect_to("feedback.php?view=$feedback_id");
}

// ---------- HANDLE DELETE ----------
if (isset($_GET['delete']) && isset($_GET['id'])) {
    $feedback_id = (int) $_GET['id'];
    $gone = mysqli_fetch_assoc(mysqli_query($conn, "SELECT subject FROM feedback WHERE feedback_id = $feedback_id"));
    $stmt = mysqli_prepare($conn, "DELETE FROM feedback WHERE feedback_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $feedback_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    if ($gone) log_activity($conn, 'Deleted feedback', '"' . $gone['subject'] . '" (ID ' . $feedback_id . ')');
    redirect_to('feedback.php');
}

$status_badge_class = [
    'new'      => 'badge-draft',
    'reviewed' => 'badge-archived',
    'resolved' => 'badge-published',
];

// ======================================================================
// MODE: DETAIL VIEW  (?view=<feedback_id>)
// ======================================================================
if (isset($_GET['view'])) {
    $view_id = (int) $_GET['view'];
    $item = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT f.*, u.full_name, u.username, u.role AS submitter_role
         FROM feedback f
         JOIN users u ON f.user_id = u.user_id
         WHERE f.feedback_id = $view_id"
    ));
    if (!$item) {
        redirect_to('feedback.php');
    }
}

// ======================================================================
// MODE: LIST
// ======================================================================
else {
    $status_filter = $_GET['status'] ?? 'all';
    $where = "1=1";
    if (in_array($status_filter, ['new', 'reviewed', 'resolved'], true)) {
        $where = "f.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
    }

    $feedback_list = mysqli_query($conn,
        "SELECT f.feedback_id, f.subject, f.status, f.created_at, u.full_name, u.role AS submitter_role
         FROM feedback f
         JOIN users u ON f.user_id = u.user_id
         WHERE $where
         ORDER BY f.created_at DESC"
    )->fetch_all(MYSQLI_ASSOC);

    $new_count = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM feedback WHERE status = 'new'"))['total'];
    $total_count = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM feedback"))['total'];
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

<?php if (isset($_GET['view'])): ?>

    <p class="breadcrumb">
        <a href="feedback.php">Feedback</a> &raquo; <?php echo htmlspecialchars($item['subject']); ?>
    </p>

    <div class="dashboard-panel">
        <h2>
            <?php echo htmlspecialchars($item['subject']); ?>
            <span class="badge <?php echo $status_badge_class[$item['status']]; ?>" style="margin-left:8px;">
                <?php echo ucfirst($item['status']); ?>
            </span>
        </h2>
        <p><strong>From:</strong> <?php echo htmlspecialchars($item['full_name']); ?> (<?php echo ucfirst($item['submitter_role']); ?>)</p>
        <p><strong>Submitted:</strong> <?php echo date('M d, Y g:i A', strtotime($item['created_at'])); ?></p>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin-top:14px; white-space:pre-wrap;">
            <?php echo htmlspecialchars($item['message']); ?>
        </div>

        <div class="action-links" style="margin-top:18px;">
            <?php if ($item['status'] !== 'reviewed'): ?>
                <a href="feedback.php?set_status=reviewed&id=<?php echo $item['feedback_id']; ?>">Mark Reviewed</a>
            <?php endif; ?>
            <?php if ($item['status'] !== 'resolved'): ?>
                <a href="feedback.php?set_status=resolved&id=<?php echo $item['feedback_id']; ?>">Mark Resolved</a>
            <?php endif; ?>
            <?php if ($item['status'] !== 'new'): ?>
                <a href="feedback.php?set_status=new&id=<?php echo $item['feedback_id']; ?>">Reopen</a>
            <?php endif; ?>
            <a href="feedback.php?delete=1&id=<?php echo $item['feedback_id']; ?>"
               class="delete-link"
               onclick="return confirm('Delete this feedback entry?');">Delete</a>
        </div>
    </div>

<?php else: ?>

    <h1>Feedback</h1>
    <p class="welcome-text">Suggestions and concerns submitted by learners and facilitators.</p>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_count; ?></span>
            <span class="stat-label">Total Feedback</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $new_count; ?></span>
            <span class="stat-label">Awaiting Review</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="GET" action="feedback.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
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
    </div>

    <div class="dashboard-panel">
        <h2>Submissions (<?php echo count($feedback_list); ?>)</h2>
        <?php if (count($feedback_list) === 0): ?>
            <p class="empty-note">
                No feedback submitted yet. Once learners or facilitators have a way to submit it, entries will show up here.
            </p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>From</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($feedback_list as $f): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($f['subject']); ?></strong></td>
                        <td><?php echo htmlspecialchars($f['full_name']); ?> <span style="color:#94a3b8; font-size:13px;">(<?php echo ucfirst($f['submitter_role']); ?>)</span></td>
                        <td>
                            <span class="badge <?php echo $status_badge_class[$f['status']]; ?>">
                                <?php echo ucfirst($f['status']); ?>
                            </span>
                        </td>
                        <td><?php echo date('M d, Y', strtotime($f['created_at'])); ?></td>
                        <td class="action-links">
                            <a href="feedback.php?view=<?php echo $f['feedback_id']; ?>">View</a>
                        </td>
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