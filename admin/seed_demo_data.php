<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';

// ==================================================================
// CSV EXPORT (runs before any HTML output)
// ==================================================================
if (isset($_GET['export']) && in_array($_GET['export'], ['learners', 'certificates', 'activity'], true)) {
    $type = $_GET['export'];

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="digiskil_' . $type . '_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');

    if ($type === 'learners') {
        fputcsv($out, ['Full Name', 'Username', 'Email', 'Phone', 'Community', 'Status', 'Registered']);
        $rows = mysqli_query($conn,
            "SELECT full_name, username, email, phone, community, account_status, created_at
             FROM users WHERE role = 'learner' ORDER BY created_at DESC"
        );
        while ($r = mysqli_fetch_assoc($rows)) {
            fputcsv($out, [
                $r['full_name'], $r['username'], $r['email'] ?: '', $r['phone'] ?: '',
                $r['community'] ?: '', ucfirst($r['account_status']), $r['created_at'],
            ]);
        }
    } elseif ($type === 'certificates') {
        fputcsv($out, ['Certificate Code', 'Learner', 'Skill', 'Course', 'Issued']);
        $rows = mysqli_query($conn,
            "SELECT c.certificate_code, u.full_name, comp.title AS competency_title, m.title AS module_title, c.issued_at
             FROM certificates c
             JOIN users u ON c.learner_id = u.user_id
             JOIN competencies comp ON c.competency_id = comp.competency_id
             JOIN modules m ON comp.module_id = m.module_id
             ORDER BY c.issued_at DESC"
        );
        while ($r = mysqli_fetch_assoc($rows)) {
            fputcsv($out, [
                $r['certificate_code'], $r['full_name'], $r['competency_title'], $r['module_title'], $r['issued_at'],
            ]);
        }
    } elseif ($type === 'activity') {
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
        fputcsv($out, ['When', 'Who', 'Role', 'Action', 'Details']);
        $rows = mysqli_query($conn, "SELECT full_name, role, action, details, created_at FROM activity_logs ORDER BY created_at DESC");
        while ($r = mysqli_fetch_assoc($rows)) {
            fputcsv($out, [$r['created_at'], $r['full_name'], ucfirst($r['role'] ?: ''), $r['action'], $r['details'] ?: '']);
        }
    }

    fclose($out);
    log_activity($conn, 'Exported report', ucfirst($type) . ' CSV');
    exit;
}

// ==================================================================
// OVERVIEW STATS
// ==================================================================
$total_learners = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'learner'"))['total'];

$total_facilitators = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'facilitator'"))['total'];

$new_learners_this_month = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users
     WHERE role = 'learner' AND MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())"))['total'];

$total_mastered_org = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

$total_certificates = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM certificates"))['total'];

$total_published_competencies = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published'"))['total'];

$overall_rate = ($total_learners > 0 && $total_published_competencies > 0)
    ? round(($total_mastered_org / ($total_learners * $total_published_competencies)) * 100)
    : 0;

$total_published_courses = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM modules WHERE status = 'published'"))['total'];

// ==================================================================
// REGISTRATIONS OVER THE LAST 6 MONTHS
// ==================================================================
$registration_rows = mysqli_query($conn,
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, role, COUNT(*) AS total
     FROM users
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
       AND role IN ('learner', 'facilitator')
     GROUP BY ym, role"
)->fetch_all(MYSQLI_ASSOC);

$months = [];
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-$i months"));
    $months[$key] = ['label' => date('M Y', strtotime("-$i months")), 'learner' => 0, 'facilitator' => 0];
}
foreach ($registration_rows as $r) {
    if (isset($months[$r['ym']])) {
        $months[$r['ym']][$r['role']] = (int) $r['total'];
    }
}

// ==================================================================
// COURSE COMPLETION SUMMARY
// ==================================================================
$course_rows = mysqli_query($conn,
    "SELECT m.module_id, m.title, m.status,
            COUNT(DISTINCT c.competency_id) AS competency_count,
            SUM(CASE WHEN lcp.status = 'mastered' THEN 1 ELSE 0 END) AS mastered_count
     FROM modules m
     LEFT JOIN competencies c ON c.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp ON lcp.competency_id = c.competency_id
     GROUP BY m.module_id
     ORDER BY m.display_order ASC, m.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

foreach ($course_rows as &$c) {
    $possible = $total_learners * max(1, (int) $c['competency_count']);
    $c['rate'] = $possible > 0 ? round(((int) $c['mastered_count'] / $possible) * 100) : 0;
}
unset($c);

// ==================================================================
// FEEDBACK SUMMARY
// ==================================================================
$feedback_total = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM feedback"))['total'];
$feedback_new = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM feedback WHERE status = 'new'"))['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Reports - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>Reports</h1>
        <p>A system-wide snapshot of learners, courses, and outcomes, with data you can export.</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_learners; ?></span>
            <span class="stat-label">Total Learners</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_facilitators; ?></span>
            <span class="stat-label">Facilitators</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $new_learners_this_month; ?></span>
            <span class="stat-label">New This Month</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_published_courses; ?></span>
            <span class="stat-label">Published Courses</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_certificates; ?></span>
            <span class="stat-label">Certificates Issued</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $overall_rate; ?>%</span>
            <span class="stat-label">Overall Completion</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Registrations — Last 6 Months</h2>
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Learners</th>
                    <th>Facilitators</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($months as $m): ?>
                <tr>
                    <td><?php echo $m['label']; ?></td>
                    <td><?php echo $m['learner']; ?></td>
                    <td><?php echo $m['facilitator']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Course Completion Summary</h2>
        <?php if (count($course_rows) > 0): ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Status</th>
                        <th>Competencies</th>
                        <th>Mastery Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($course_rows as $c): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($c['title']); ?></td>
                        <td><span class="badge badge-<?php echo $c['status']; ?>"><?php echo ucfirst($c['status']); ?></span></td>
                        <td><?php echo (int) $c['competency_count']; ?></td>
                        <td>
                            <div style="background:#e2e8f0; border-radius:6px; width:100px; height:10px; overflow:hidden; display:inline-block; vertical-align:middle;">
                                <div style="background:#0284c7; width:<?php echo $c['rate']; ?>%; height:100%;"></div>
                            </div>
                            <span style="margin-left:8px; font-size:13.5px; color:#64748b;"><?php echo $c['rate']; ?>%</span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="empty-note">No courses have been created yet.</p>
        <?php endif; ?>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Feedback</h2>
        <p><?php echo $feedback_new; ?> new out of <?php echo $feedback_total; ?> total feedback submissions.
           <a href="feedback.php">View Feedback</a></p>
    </div>

    <div class="dashboard-panel">
        <h2>Export Data</h2>
        <p class="welcome-text" style="margin-bottom:14px;">Download a CSV snapshot of a record set below.</p>
        <div class="action-links">
            <a href="reports.php?export=learners">Export Learners (CSV)</a>
            <a href="reports.php?export=certificates">Export Certificates (CSV)</a>
            <a href="reports.php?export=activity">Export Activity Log (CSV)</a>
        </div>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>