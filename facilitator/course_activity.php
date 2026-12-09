<?php
require_once '../includes/auth_check.php';
if (!in_array(current_user_role(), ['admin', 'facilitator'], true)) {
    require_role('admin');
}
require_once '../includes/db_connect.php';
require_once '../includes/notifications.php';
date_default_timezone_set('Asia/Manila');
notification_ensure_course_history_schema($conn);
$module_id = (int) ($_GET['module_id'] ?? 0);
$course = null;
if ($module_id) {
    $stmt = mysqli_prepare($conn, 'SELECT module_id, title FROM modules WHERE module_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $module_id); mysqli_stmt_execute($stmt); $course = mysqli_stmt_get_result($stmt)->fetch_assoc(); mysqli_stmt_close($stmt);
}
if (!$course) { redirect_to('courses.php'); }
$groups = [
    'all'       => ['All activities', null],
    'course'    => ['Course information', "item_type = 'course'"],
    'skill'     => ['Competencies', "item_type = 'skill'"],
    'lesson'    => ['Lessons', "item_type = 'lesson'"],
    'quiz'      => ['Quizzes', "item_type IN ('quiz','question')"],
    'material'  => ['Learning materials', "item_type = 'material'"],
    'publishing'=> ['Publishing status', "item_type = 'publishing'"],
];
$filter = $_GET['filter'] ?? 'all';
if (!isset($groups[$filter])) $filter = 'all';
$sql = 'SELECT activity_id, actor_name, actor_username, actor_role, action, item_type, item_title, previous_value, new_value, details, created_at FROM course_activity_logs WHERE module_id = ?';
if ($groups[$filter][1]) $sql .= ' AND ' . $groups[$filter][1];
$sql .= ' ORDER BY created_at DESC, activity_id DESC LIMIT 500';
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $module_id);
mysqli_stmt_execute($stmt); $rows = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC); mysqli_stmt_close($stmt);
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Course Activity - DigiSkil Admin</title><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/admin.css"><style>
.course-activity-back { display:inline-flex; align-items:center; gap:6px; margin-bottom:12px; color:#0284c7; font-size:14px; font-weight:600; text-decoration:none; }
.course-activity-back:hover { color:#0369a1; text-decoration:underline; }
</style></head><body>
<?php include '_sidebar.php'; ?><div class="dashboard-header"><a class="course-activity-back" href="courses.php" aria-label="Back to Courses">&larr; Back to Courses</a><h1>Course Activity History</h1><p><?php echo htmlspecialchars($course['title']); ?> · stored update history</p></div>
<div class="dashboard-panel"><form method="get" style="display:flex;gap:12px;align-items:end;margin-bottom:18px"><input type="hidden" name="module_id" value="<?php echo $module_id; ?>"><div><label>Filter</label><select name="filter" onchange="this.form.submit()"><?php foreach ($groups as $key => $g): ?><option value="<?php echo $key; ?>" <?php echo $filter === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($g[0]); ?></option><?php endforeach; ?></select></div><button type="submit">Apply</button></form>
<div class="report-table-scroll"><table class="admin-table"><thead><tr><th>Date &amp; Time</th><th>Action</th><th>Content</th><th>Performed By</th><th>Role</th><th>Details</th></tr></thead><tbody><?php if (!$rows): ?><tr><td colspan="6">No activity recorded yet.</td></tr><?php endif; ?><?php foreach ($rows as $row): ?><tr><td><?php echo date('M j, Y g:i A', strtotime($row['created_at'])); ?></td><td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $row['action'])) . ' ' . ($row['item_type'] === 'publishing' ? 'course' : ['skill' => 'competency']
[$row['item_type']] ?? $row['item_type'])); ?></td><td><?php echo htmlspecialchars($row['item_title'] ?: '—'); ?></td><td><?php echo htmlspecialchars($row['actor_name']); ?><?php if ($row['actor_username']): ?><div class="row-note"><?php echo htmlspecialchars($row['actor_username']); ?></div><?php endif; ?></td><td><?php echo htmlspecialchars(ucfirst($row['actor_role'] ?: '—')); ?></td><td><?php echo htmlspecialchars($row['details'] ?: ''); ?><?php if ($row['previous_value'] || $row['new_value']): ?><div class="row-note">Previous: <?php echo htmlspecialchars($row['previous_value'] ?: '—'); ?> · New: <?php echo htmlspecialchars($row['new_value'] ?: '—'); ?></div><?php endif; 
?></td></tr><?php endforeach; ?></tbody></table></div></div><?php include '_footer.php'; ?></body></html>
