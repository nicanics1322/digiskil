<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS activity_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    full_name VARCHAR(150) NOT NULL,
    role VARCHAR(20) NULL,
    action VARCHAR(150) NOT NULL,
    details TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id),
    INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear_logs') {
    mysqli_query($conn, "TRUNCATE TABLE activity_logs");
    log_activity($conn, 'Cleared activity logs');
    redirect_to('activity_logs.php?cleared=1');
}

// ==================================================================
// FILTERS
// ==================================================================
$q = trim($_GET['q'] ?? '');
$role_filter = $_GET['role'] ?? 'all';
$date_from = trim($_GET['from'] ?? '');
$date_to = trim($_GET['to'] ?? '');

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = "(full_name LIKE ? OR action LIKE ? OR details LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like]);
    $types .= 'sss';
}
if (in_array($role_filter, ['admin', 'facilitator', 'learner'], true)) {
    $where[] = "role = ?";
    $params[] = $role_filter;
    $types .= 's';
}
if ($date_from !== '') {
    $where[] = "created_at >= ?";
    $params[] = $date_from . ' 00:00:00';
    $types .= 's';
}
if ($date_to !== '') {
    $where[] = "created_at <= ?";
    $params[] = $date_to . ' 23:59:59';
    $types .= 's';
}

$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

// ==================================================================
// PAGINATION
// ==================================================================
$per_page = 40;
$page = max(1, (int) ($_GET['page'] ?? 1));

$count_sql = "SELECT COUNT(*) AS total FROM activity_logs $where_sql";
$stmt = mysqli_prepare($conn, $count_sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$total_rows = (int) mysqli_stmt_get_result($stmt)->fetch_assoc()['total'];
mysqli_stmt_close($stmt);

$total_pages = max(1, (int) ceil($total_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$list_sql = "SELECT log_id, full_name, role, action, details, created_at
             FROM activity_logs
             $where_sql
             ORDER BY created_at DESC
             LIMIT $per_page OFFSET $offset";
$stmt = mysqli_prepare($conn, $list_sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$logs = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

$today_count = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM activity_logs WHERE DATE(created_at) = CURDATE()"))['total'];

function role_badge_class($role) {
    switch ($role) {
        case 'admin': return 'badge-published';
        case 'facilitator': return 'badge-draft';
        case 'learner': return 'badge-archived';
        default: return 'badge-archived';
    }
}

function build_query($overrides) {
    $params = array_merge($_GET, $overrides);
    return htmlspecialchars('activity_logs.php?' . http_build_query($params));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Activity Logs - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>Activity Logs</h1>
        <p>A record of logins and admin actions taken across the system.</p>
    </div>

    <?php if (isset($_GET['cleared'])): ?>
        <div class="success-box">Activity log cleared.</div>
    <?php endif; ?>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_rows; ?></span>
            <span class="stat-label">Total Entries</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $today_count; ?></span>
            <span class="stat-label">Logged Today</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="GET" action="activity_logs.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
            <div style="flex:1; min-width:200px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Name, action, or details"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <div style="min-width:160px;">
                <label>Role</label>
                <select name="role">
                    <option value="all" <?php echo $role_filter === 'all' ? 'selected' : ''; ?>>All roles</option>
                    <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                    <option value="facilitator" <?php echo $role_filter === 'facilitator' ? 'selected' : ''; ?>>Facilitator</option>
                    <option value="learner" <?php echo $role_filter === 'learner' ? 'selected' : ''; ?>>Learner</option>
                </select>
            </div>
            <div style="min-width:150px;">
                <label>From</label>
                <input type="text" name="from" placeholder="YYYY-MM-DD" value="<?php echo htmlspecialchars($date_from); ?>">
            </div>
            <div style="min-width:150px;">
                <label>To</label>
                <input type="text" name="to" placeholder="YYYY-MM-DD" value="<?php echo htmlspecialchars($date_to); ?>">
            </div>
            <button type="submit">Filter</button>
            <?php if ($q !== '' || $role_filter !== 'all' || $date_from !== '' || $date_to !== ''): ?>
                <a href="activity_logs.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>
            Log Entries
            <?php if ($total_rows > 0): ?>
                <form method="POST" action="activity_logs.php" style="display:inline; float:right;"
                      onsubmit="return confirm('Clear the entire activity log? This cannot be undone.');">
                    <input type="hidden" name="action" value="clear_logs">
                    <button type="submit" style="background:#dc2626; padding:6px 14px; font-size:13.5px; margin-top:0;">Clear Log</button>
                </form>
            <?php endif; ?>
        </h2>
        <?php if (count($logs) > 0): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>When</th>
                        <th>Who</th>
                        <th>Role</th>
                        <th>Action</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo date('M d, Y g:i A', strtotime($log['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars($log['full_name']); ?></td>
                        <td>
                            <?php if ($log['role']): ?>
                                <span class="badge <?php echo role_badge_class($log['role']); ?>"><?php echo ucfirst($log['role']); ?></span>
                            <?php else: ?>
                                <span class="empty-note">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($log['action']); ?></td>
                        <td style="color:#64748b;"><?php echo htmlspecialchars($log['details'] ?: '—'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1): ?>
                <div style="margin-top:18px; display:flex; gap:14px; align-items:center; justify-content:center; font-size:14.5px;">
                    <?php if ($page > 1): ?>
                        <a href="<?php echo build_query(['page' => $page - 1]); ?>">&laquo; Previous</a>
                    <?php endif; ?>
                    <span style="color:#64748b;">Page <?php echo $page; ?> of <?php echo $total_pages; ?></span>
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo build_query(['page' => $page + 1]); ?>">Next &raquo;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p class="empty-note">No activity recorded yet.</p>
        <?php endif; ?>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>