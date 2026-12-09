<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/offline_courses.php';
require_once '../includes/enrollment.php';
require_once '../includes/notifications.php';

offline_ensure_schema($conn);
enrollment_ensure_schema($conn);
$notice = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!offline_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session check expired. Refresh the page and try again.';
    } else {
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $stmt = mysqli_prepare($conn,
            "SELECT r.request_id, r.module_id, r.learner_id, r.status, m.title, m.status AS module_status
             FROM offline_course_requests r JOIN modules m ON m.module_id = r.module_id
             WHERE r.request_id = ?"
        );
        mysqli_stmt_bind_param($stmt, 'i', $requestId);
        mysqli_stmt_execute($stmt);
        $request = mysqli_stmt_get_result($stmt)->fetch_assoc();
        mysqli_stmt_close($stmt);

        // Only two things matter here: the course is published and the learner is still
        // enrolled. Course completeness was already enforced when the course was published,
        // so it is NOT checked again on this page.
        if (!$request || !in_array($action, ['approve', 'reject'], true)) {
            $error = 'That download request could not be found.';
        } elseif ($request['status'] !== 'pending') {
            $error = 'That request has already been reviewed.';
        } elseif ($action === 'approve' && $request['module_status'] !== 'published') {
            $error = 'Only a published course can be approved for offline download.';
        } elseif ($action === 'approve' && !is_enrolled($conn, (int) $request['learner_id'], (int) $request['module_id'])) {
            $error = 'This learner is no longer enrolled in the course, so the request cannot be approved.';
        } else {
            $newStatus = $action === 'approve' ? 'approved' : 'rejected';
            $reviewer = (int) $_SESSION['user_id'];
            $update = mysqli_prepare($conn,
                "UPDATE offline_course_requests
                 SET status = ?, reviewed_at = NOW(), reviewed_by = ?, reviewer_note = ?
                 WHERE request_id = ?"
            );
            $note = trim($_POST['reviewer_note'] ?? '');
            mysqli_stmt_bind_param($update, 'sisi', $newStatus, $reviewer, $note, $requestId);
            $ok = mysqli_stmt_execute($update);
            mysqli_stmt_close($update);
            if ($ok) {
                log_activity($conn, $action === 'approve' ? 'Approved offline course download' : 'Rejected offline course download',
                    $request['title'] . ' — request #' . $requestId);
                $notice = $action === 'approve' ? 'Download request approved.' : 'Download request rejected.';
                try {
                    $who = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = " . (int) $request['learner_id']));
                    notify_offline_decided($conn, (int) $request['learner_id'], (string) ($who['full_name'] ?? 'A learner'),
                        (int) $request['module_id'], $action === 'approve', $note);
                } catch (Throwable $e) { /* the decision is saved either way */ }
            } else {
                $error = 'The request could not be updated. Please try again.';
            }
        }
    }
}

$rows = mysqli_query($conn,
    "SELECT r.request_id, r.module_id, r.learner_id, r.status, r.requested_at,
            r.reviewed_at, r.reviewer_note, u.full_name, u.email, m.title AS module_title,
            m.status AS module_status,
            (e.enrollment_id IS NOT NULL) AS is_enrolled
     FROM offline_course_requests r
     JOIN users u ON u.user_id = r.learner_id
     JOIN modules m ON m.module_id = r.module_id
     LEFT JOIN enrollments e ON e.module_id = r.module_id AND e.learner_id = r.learner_id
     ORDER BY FIELD(r.status, 'pending', 'approved', 'rejected'), r.requested_at DESC"
)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Offline Download Requests - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=offline-courses-20260929">
    <style>
        .offline-request-table { min-width: 920px; }
        .offline-status-pending { color: #9a4d00; font-weight: 700; }
        .offline-status-approved { color: #137547; font-weight: 700; }
        .offline-status-rejected { color: #b42318; font-weight: 700; }
        .offline-hint { display: block; margin-top: 6px; color: #64748b; font-size: 12px; }
        .offline-note-form { margin-top: 8px; display: grid; gap: 7px; min-width: 190px; }
        .offline-note-form input { width: 100%; box-sizing: border-box; }
        .offline-actions { display: flex; gap: 7px; flex-wrap: wrap; }
        .offline-actions button { margin: 0; padding: 8px 10px; }
        .offline-actions .reject { background: #f1f5f9; color: #283548; border: 1px solid #cbd5e1; }
        .offline-search { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin:0 0 18px; }
        .offline-search input { flex:1; min-width:220px; max-width:520px; padding:10px 12px; border:1px solid #cbd5e1; border-radius:8px; }
        .offline-search button { margin:0; }
        .offline-search .clear-search { color:#0369a1; font-weight:600; text-decoration:none; padding:8px 4px; }
        @media (max-width: 760px) { .offline-request-table { min-width: 760px; } }
    </style>
</head>
<body>
<?php include '_sidebar.php'; ?>
<div class="dashboard-header">
    <h1>Offline Course Download Requests</h1>
    <p>Review learner requests for offline access to published courses. Approve or reject each request, with an optional note for the learner.</p>
</div>
<?php if ($notice): ?><div class="success-box"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>
<?php if ($error): ?><div class="error-box"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<div class="dashboard-panel">
    <h2>Requests (<span id="offlineRequestCount"><?php echo count($rows); ?></span>)</h2>
    <div class="offline-search">
        <input type="search" id="offlineRequestSearch" placeholder="Search learner, email, course, or status" aria-label="Search offline course requests">
    </div>
    <?php if (!$rows): ?>
        <p class="empty-note">There are no offline download requests yet.</p>
    <?php else: ?>
        <div class="assessment-results-table-scroll" role="region" aria-label="Offline course requests" tabindex="0">
            <table class="admin-table offline-request-table">
                <thead><tr><th>Learner</th><th>Course</th><th>Requested</th><th>Status</th><th>Review</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row):
                    $canApprove = $row['module_status'] === 'published' && (int) $row['is_enrolled'] === 1;
                    $filterText = strtolower(implode(' ', [$row['full_name'], $row['email'] ?? '', $row['module_title'], $row['status']]));
                ?>
                    <tr data-search="<?php echo htmlspecialchars($filterText, ENT_QUOTES, 'UTF-8'); ?>">
                        <td><?php echo htmlspecialchars($row['full_name']); ?><br><small><?php echo htmlspecialchars($row['email'] ?? ''); ?></small></td>
                        <td><?php echo htmlspecialchars($row['module_title']); ?></td>
                        <td><?php echo htmlspecialchars($row['requested_at']); ?></td>
                        <td>
                            <strong class="offline-status-<?php echo htmlspecialchars($row['status']); ?>"><?php echo ucfirst(htmlspecialchars($row['status'])); ?></strong>
                            <?php if ($row['reviewer_note']): ?><small class="offline-hint">Note: <?php echo htmlspecialchars($row['reviewer_note']); ?></small><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($row['status'] === 'pending'): ?>
                                <form method="post" class="offline-note-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(offline_csrf_token()); ?>">
                                    <input type="hidden" name="request_id" value="<?php echo (int) $row['request_id']; ?>">
                                    <input type="text" name="reviewer_note" maxlength="500" placeholder="Optional note for learner">
                                    <div class="offline-actions">
                                        <button type="submit" name="action" value="approve" <?php echo $canApprove ? '' : 'disabled'; ?>>Approve</button>
                                        <button type="submit" name="action" value="reject" class="reject">Reject</button>
                                    </div>
                                    <?php if ($row['module_status'] !== 'published'): ?>
                                        <small class="offline-hint">This course is not published, so it cannot be approved.</small>
                                    <?php elseif ((int) $row['is_enrolled'] !== 1): ?>
                                        <small class="offline-hint">This learner is no longer enrolled in the course.</small>
                                    <?php endif; ?>
                                </form>
                            <?php elseif ($row['status'] === 'approved'): ?>
                                <span>Approved <?php echo htmlspecialchars($row['reviewed_at'] ?? ''); ?></span>
                            <?php else: ?>
                                <span>Rejected <?php echo htmlspecialchars($row['reviewed_at'] ?? ''); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="empty-note" id="offlineRequestNoResults" hidden>No offline download requests match your search.</p>
    <?php endif; ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('offlineRequestSearch');
    const rows = Array.from(document.querySelectorAll('.offline-request-table tbody tr'));
    const count = document.getElementById('offlineRequestCount');
    const noResults = document.getElementById('offlineRequestNoResults');
    if (!input || !count) return;

    function filterRequests() {
        const query = input.value.trim().toLowerCase();
        let visible = 0;
        rows.forEach(function (row) {
            const matches = (row.dataset.search || '').includes(query);
            row.hidden = !matches;
            if (matches) visible++;
        });
        count.textContent = visible;
        if (noResults) noResults.hidden = visible !== 0;
    }
    input.addEventListener('input', filterRequests);
});
</script>
<?php include '_footer.php'; ?>
</body>
</html>