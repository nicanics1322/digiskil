<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/enrollment.php';

enrollment_ensure_schema($conn);

function report_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function report_stmt_rows($conn, $sql, $types = '', $params = []) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        return [];
    }
    $result = mysqli_stmt_get_result($stmt);
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);
    return $rows;
}

function report_scalar($conn, $sql, $types = '', $params = []) {
    $rows = report_stmt_rows($conn, $sql, $types, $params);
    return $rows ? (int) ($rows[0]['total'] ?? 0) : 0;
}

function report_date_value($value) {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return null;
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value ? $value : null;
}

function report_add_date_filter(&$where, &$types, &$params, $field, $filter) {
    if ($filter['start'] && $filter['end']) {
        $where[] = "$field >= ? AND $field < ?";
        $types .= 'ss';
        $params[] = $filter['start'] . ' 00:00:00';
        $params[] = $filter['end'] . ' 00:00:00';
    } elseif ($filter['year'] && $filter['month']) {
        $where[] = "YEAR($field) = ? AND MONTH($field) = ?";
        $types .= 'ii';
        $params[] = $filter['year'];
        $params[] = $filter['month'];
    } elseif ($filter['year']) {
        $where[] = "YEAR($field) = ?";
        $types .= 'i';
        $params[] = $filter['year'];
    } elseif ($filter['month']) {
        $where[] = "MONTH($field) = ?";
        $types .= 'i';
        $params[] = $filter['month'];
    }
}

$report_types = [
    'overview' => 'Overview', 'learners' => 'Learners', 'facilitators' => 'Facilitators',
    'courses' => 'Courses', 'enrollments' => 'Enrollments', 'completion' => 'Course Completion',
    'assessments' => 'Assessment Results', 'certificates' => 'Certificates', 'activity' => 'Activity/Registration'
];
$report_type = $_GET['report_type'] ?? 'overview';
if (!isset($report_types[$report_type])) $report_type = 'overview';
$start_date = report_date_value(trim($_GET['start_date'] ?? ''));
$end_date = report_date_value(trim($_GET['end_date'] ?? ''));
$error_message = '';

if (($start_date && !$end_date) || (!$start_date && $end_date)) {
    $error_message = 'Choose both a start date and an end date for a custom range.';
    $filter = ['year' => null, 'month' => null, 'start' => null, 'end' => null];
} elseif ($start_date && $end_date && $end_date < $start_date) {
    $error_message = 'The end date cannot be earlier than the start date.';
    $filter = ['year' => null, 'month' => null, 'start' => null, 'end' => null];
} elseif ($start_date && $end_date) {
    $next = (new DateTime($end_date))->modify('+1 day')->format('Y-m-d');
    $filter = ['year' => null, 'month' => null, 'start' => $start_date, 'end' => $next];
} else {
    $filter = ['year' => null, 'month' => null, 'start' => null, 'end' => null];
}

// Common filtered counts. These are database-level filters, not client-side table filters.
$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'created_at', $filter);
$learner_where = $where ? ' AND ' . implode(' AND ', $where) : '';
$total_learners = report_scalar($conn, "SELECT COUNT(*) total FROM users WHERE role='learner'$learner_where", $types, $params);
$total_facilitators = report_scalar($conn, "SELECT COUNT(*) total FROM users WHERE role='facilitator'$learner_where", $types, $params);

$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'issued_at', $filter);
$certificate_where = $where ? ' AND ' . implode(' AND ', $where) : '';
$total_certificates = report_scalar($conn, "SELECT COUNT(*) total FROM certificates WHERE 1=1$certificate_where", $types, $params);

// Current-state course count is intentionally labelled current; it is not a registration count.
$total_published_courses = report_scalar($conn, "SELECT COUNT(*) total FROM modules WHERE status='published'");

$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'enrolled_at', $filter);
$enroll_filter = $where ? ' AND ' . implode(' AND ', $where) : '';
$enroll_types = $types; $enroll_params = $params;
$total_enrollments = report_scalar($conn, "SELECT COUNT(*) total FROM enrollments WHERE 1=1$enroll_filter", $types, $params);

$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'completed_at', $filter);
$completed_filter = $where ? ' AND ' . implode(' AND ', $where) : '';
$completed_types = $types; $completed_params = $params;
$total_completed = report_scalar($conn, "SELECT COUNT(*) total FROM learner_module_progress WHERE status='completed'$completed_filter", $types, $params);
$overall_completion = $total_enrollments > 0 ? round(($total_completed / $total_enrollments) * 100) : 0;

// Registration rows use daily grouping for a selected month/date and monthly grouping otherwise.
$registration_daily = false;
if ($filter['start'] && $filter['end']) {
    $days = (new DateTime($filter['start']))->diff(new DateTime($filter['end']))->days;
    $registration_daily = $days <= 31;
} elseif ($filter['year'] && $filter['month']) {
    $registration_daily = true;
}
$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'u.created_at', $filter);
$reg_where = $where ? ' AND ' . implode(' AND ', $where) : '';
$group_format = $registration_daily ? '%Y-%m-%d' : '%Y-%m';
$registration_rows = report_stmt_rows($conn, "SELECT DATE_FORMAT(u.created_at, ?) period_key, u.role, COUNT(*) total
    FROM users u WHERE u.role IN ('learner','facilitator')$reg_where
    GROUP BY period_key, u.role ORDER BY period_key", 's' . $types, array_merge([$group_format], $params));
$registration_map = [];
foreach ($registration_rows as $r) $registration_map[$r['period_key']][$r['role']] = (int) $r['total'];
$registration_periods = [];
if ($registration_daily && $filter['start'] && $filter['end']) {
    $cursor = new DateTime($filter['start']); $last = new DateTime($filter['end']); $last->modify('-1 day');
    while ($cursor <= $last) { $key = $cursor->format('Y-m-d'); $registration_periods[$key] = ['label' => $cursor->format('M j, Y'), 'learner' => $registration_map[$key]['learner'] ?? 0, 'facilitator' => $registration_map[$key]['facilitator'] ?? 0]; $cursor->modify('+1 day'); }
} else {
    foreach ($registration_map as $key => $r) $registration_periods[$key] = ['label' => date('M Y', strtotime($key . '-01')), 'learner' => $r['learner'] ?? 0, 'facilitator' => $r['facilitator'] ?? 0];
}

// Course completion summary: enrollments are the denominator; module completion is the completed state.
$course_rows = report_stmt_rows($conn, "SELECT m.module_id, m.title, m.status,
    (SELECT COUNT(*) FROM enrollments e WHERE e.module_id=m.module_id$enroll_filter) enrolled,
    (SELECT COUNT(*) FROM learner_module_progress p WHERE p.module_id=m.module_id AND p.status='completed'$completed_filter) completed,
    (SELECT COUNT(*) FROM learner_module_progress p WHERE p.module_id=m.module_id AND p.status='in_progress') in_progress
    FROM modules m ORDER BY m.display_order ASC, m.created_at DESC", $enroll_types . $completed_types, array_merge($enroll_params, $completed_params));
foreach ($course_rows as &$course) {
    $course['enrolled'] = (int) $course['enrolled']; $course['completed'] = (int) $course['completed']; $course['in_progress'] = (int) $course['in_progress'];
    $course['rate'] = $course['enrolled'] > 0 ? round(($course['completed'] / $course['enrolled']) * 100) : 0;
}
unset($course);

// Assessment results use actual assessment_attempts fields. No fake metrics are introduced.
$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'aa.attempted_at', $filter);
$assessment_filter = $where ? ' AND ' . implode(' AND ', $where) : '';
$assessment_rows = report_stmt_rows($conn, "SELECT a.title assessment_title, COUNT(aa.attempt_id) attempts,
    COALESCE(SUM(CASE WHEN aa.passed=1 THEN 1 ELSE 0 END),0) passed,
    COALESCE(SUM(CASE WHEN aa.passed=1 THEN 0 ELSE 1 END),0) failed,
    ROUND(AVG(aa.score),1) average_score
    FROM assessment_attempts aa JOIN assessments a ON a.assessment_id=aa.assessment_id
    WHERE 1=1$assessment_filter GROUP BY a.assessment_id,a.title ORDER BY a.title", $types, $params);

$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'c.issued_at', $filter);
$cert_filter = $where ? ' AND ' . implode(' AND ', $where) : '';
$certificate_rows = report_stmt_rows($conn, "SELECT c.certificate_code,u.full_name,comp.title competency_title,m.title module_title,c.issued_at
    FROM certificates c JOIN users u ON u.user_id=c.learner_id JOIN competencies comp ON comp.competency_id=c.competency_id JOIN modules m ON m.module_id=comp.module_id
    WHERE 1=1$cert_filter ORDER BY c.issued_at DESC", $types, $params);

$where = []; $types = ''; $params = [];
report_add_date_filter($where, $types, $params, 'created_at', $filter);
$activity_filter = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$activity_rows = report_stmt_rows($conn, "SELECT full_name,role,action,details,created_at FROM activity_logs$activity_filter ORDER BY created_at DESC LIMIT 100", $types, $params);

$period_status = 'All available records';
if ($filter['start'] && $filter['end']) {
    $period_start_label = date('F j, Y', strtotime($filter['start']));
    $period_end_label = date('F j, Y', strtotime($filter['end'] . ' -1 day'));
    $period_status = $period_start_label === $period_end_label ? $period_start_label : $period_start_label . ' – ' . $period_end_label;
}
$generated_at = date('F j, Y g:i A');

// Filtered CSV export uses the same values and queries as the on-screen report.
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'kompyutech_' . $report_type . '_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['KOMPYUTECH ADMINISTRATIVE REPORT']);
    fputcsv($out, ['Report Type', $report_types[$report_type], 'Reporting Period', $period_status, 'Generated', $generated_at]);
    fputcsv($out, []);
    fputcsv($out, ['Summary Metric', 'Value']);
    fputcsv($out, ['Learner registrations', $total_learners]);
    fputcsv($out, ['Facilitator registrations', $total_facilitators]);
    fputcsv($out, ['Published courses (current)', $total_published_courses]);
    fputcsv($out, ['Certificates issued', $total_certificates]);
    fputcsv($out, ['Completion rate', $overall_completion . '%']);
    fputcsv($out, []);
    fputcsv($out, ['Registrations']); fputcsv($out, ['Period','Learners','Facilitators']);
    foreach ($registration_periods as $row) fputcsv($out, [$row['label'],$row['learner'],$row['facilitator']]);
    fputcsv($out, []); fputcsv($out, ['Course Completion']); fputcsv($out, ['Course','Enrolled','Completed','In Progress','Completion Rate']);
    foreach ($course_rows as $row) fputcsv($out, [$row['title'],$row['enrolled'],$row['completed'],$row['in_progress'],$row['rate'].'%']);
    fputcsv($out, []); fputcsv($out, ['Assessment Results']); fputcsv($out, ['Assessment','Attempts','Passed','Failed','Average Score']);
    foreach ($assessment_rows as $row) fputcsv($out, [$row['assessment_title'],$row['attempts'],$row['passed'],$row['failed'],$row['average_score'] ?? '']);
    fputcsv($out, []); fputcsv($out, ['Certificates']); fputcsv($out, ['Certificate','Learner','Course','Date Issued']);
    foreach ($certificate_rows as $row) fputcsv($out, [$row['certificate_code'],$row['full_name'],$row['module_title'],$row['issued_at']]);
    fclose($out);
    log_activity($conn, 'Exported report', ucfirst($report_type) . ' CSV for ' . $period_status);
    exit;
}

$query_without_export = $_GET; unset($query_without_export['export']);
$export_url = 'reports.php?' . http_build_query(array_merge($query_without_export, ['export' => 'csv']));
$reset_url = 'reports.php';
$show_registration = in_array($report_type, ['overview', 'learners', 'facilitators', 'activity'], true);
$show_completion = in_array($report_type, ['overview', 'courses', 'enrollments', 'completion'], true);
$show_assessment = in_array($report_type, ['overview', 'assessments'], true);
$show_certificates = in_array($report_type, ['overview', 'certificates'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Kompyutech</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<?php include '_sidebar.php'; ?>
<div class="dashboard-header">
    <h1>Reports</h1>
    <p>Build a report from the records and period you need, then export the same filtered data.</p>
</div>

<div class="report-filter-panel dashboard-panel">
    <div class="report-panel-heading"><div><h2>Report Filters</h2><p>Choose a category and reporting period.</p></div><details class="report-export-menu"><summary>Export Report <span aria-hidden="true">▾</span></summary><div class="report-export-options"><a href="<?php echo report_h($export_url); ?>">Export CSV</a><a href="#" onclick="window.print(); return false;">Print Report</a></div></details></div>
    <?php if ($error_message): ?><div class="report-error" role="alert"><?php echo report_h($error_message); ?></div><?php endif; ?>
    <form method="get" action="reports.php" class="report-filters-form">
        <label>Report Type<select name="report_type"><option value="overview">Overview</option><?php foreach ($report_types as $key => $label): if ($key !== 'overview'): ?><option value="<?php echo $key; ?>" <?php echo $report_type === $key ? 'selected' : ''; ?>><?php echo report_h($label); ?></option><?php endif; endforeach; ?></select></label>
        <label>Start Date<input type="date" name="start_date" value="<?php echo report_h($start_date); ?>"></label>
        <label>End Date<input type="date" name="end_date" value="<?php echo report_h($end_date); ?>"></label>
        <div class="report-filter-actions"><button class="report-apply-button" type="submit">Apply Filters</button><a class="report-reset-button" href="<?php echo $reset_url; ?>">Reset</a></div>
    </form>
    <div class="report-status"><div><strong>Showing report for:</strong> <?php echo report_h($period_status); ?></div><div><strong>Generated:</strong> <?php echo report_h(date('F j, Y', strtotime($generated_at))); ?> at <?php echo report_h(date('g:i A')); ?></div></div>
</div>

<div class="stat-grid">
    <div class="stat-card"><span class="stat-number"><?php echo $total_learners; ?></span><span class="stat-label">Learner Registrations</span></div>
    <div class="stat-card"><span class="stat-number"><?php echo $total_facilitators; ?></span><span class="stat-label">Facilitator Registrations</span></div>
    <div class="stat-card"><span class="stat-number"><?php echo $total_enrollments; ?></span><span class="stat-label">Course Enrollments</span></div>
    <div class="stat-card"><span class="stat-number"><?php echo $total_published_courses; ?></span><span class="stat-label">Published Courses (Current)</span></div>
    <div class="stat-card"><span class="stat-number"><?php echo $total_certificates; ?></span><span class="stat-label">Certificates Issued</span></div>
    <div class="stat-card"><span class="stat-number"><?php echo $overall_completion; ?>%</span><span class="stat-label">Completion Rate</span></div>
</div>

<?php if ($show_registration): ?><div class="dashboard-panel report-section"><h2>Registrations<?php echo $registration_daily ? ' — Daily' : ' — Monthly'; ?></h2>
<?php if (!$registration_periods): ?><p class="empty-note">No learner or facilitator registrations found for the selected period.</p><?php else: ?><div class="report-table-scroll"><table class="admin-table"><thead><tr><th><?php echo $registration_daily ? 'Date' : 'Month'; ?></th><th>Learners</th><th>Facilitators</th></tr></thead><tbody><?php foreach ($registration_periods as $row): ?><tr><td><?php echo report_h($row['label']); ?></td><td><?php echo $row['learner']; ?></td><td><?php echo $row['facilitator']; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>

<?php if ($show_completion): ?><div class="dashboard-panel report-section"><h2>Course Completion Summary</h2>
<?php if (!$course_rows): ?><p class="empty-note">No course completion records found.</p><?php else: ?><div class="report-table-scroll"><table class="admin-table"><thead><tr><th>Course</th><th>Enrolled</th><th>Completed</th><th>In Progress</th><th>Completion Rate</th></tr></thead><tbody><?php foreach ($course_rows as $course): ?><tr><td><?php echo report_h($course['title']); ?></td><td><?php echo $course['enrolled']; ?></td><td><?php echo $course['completed']; ?></td><td><?php echo $course['in_progress']; ?></td><td><?php echo $course['rate']; ?>%</td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>

<?php if ($show_assessment || $show_certificates): ?><div class="report-two-column">
<?php if ($show_assessment): ?>
<div class="dashboard-panel report-section"><h2>Assessment Results</h2><?php if (!$assessment_rows): ?><p class="empty-note">No assessment attempts found for the selected period.</p><?php else: ?><div class="report-table-scroll"><table class="admin-table"><thead><tr><th>Assessment</th><th>Attempts</th><th>Passed</th><th>Failed</th><th>Average</th></tr></thead><tbody><?php foreach ($assessment_rows as $row): ?><tr><td><?php echo report_h($row['assessment_title']); ?></td><td><?php echo (int)$row['attempts']; ?></td><td><?php echo (int)$row['passed']; ?></td><td><?php echo (int)$row['failed']; ?></td><td><?php echo $row['average_score'] === null ? '—' : report_h($row['average_score']) . '%'; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>
<?php if ($show_certificates): ?>
<div class="dashboard-panel report-section"><h2>Certificates Issued</h2><?php if (!$certificate_rows): ?><p class="empty-note">No certificates were issued during this period.</p><?php else: ?><div class="report-table-scroll"><table class="admin-table"><thead><tr><th>Certificate</th><th>Learner</th><th>Course</th><th>Date Issued</th></tr></thead><tbody><?php foreach ($certificate_rows as $row): ?><tr><td><?php echo report_h($row['certificate_code']); ?></td><td><?php echo report_h($row['full_name']); ?></td><td><?php echo report_h($row['module_title']); ?></td><td><?php echo report_h(date('M j, Y', strtotime($row['issued_at']))); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php endif; ?>
</div>
<?php endif; ?>

<?php if ($report_type === 'activity' || $report_type === 'overview'): ?><div class="dashboard-panel report-section"><h2>Recent Activity</h2><?php if (!$activity_rows): ?><p class="empty-note">No activity was recorded for the selected period.</p><?php else: ?><div class="report-table-scroll"><table class="admin-table"><thead><tr><th>When</th><th>Who</th><th>Role</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach ($activity_rows as $row): ?><tr><td><?php echo report_h(date('M j, Y g:i A', strtotime($row['created_at']))); ?></td><td><?php echo report_h($row['full_name']); ?></td><td><?php echo report_h(ucfirst($row['role'] ?: '')); ?></td><td><?php echo report_h($row['action']); ?></td><td><?php echo report_h($row['details'] ?: ''); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div><?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>
