<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
enrollment_ensure_schema($conn);
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';

$learner_id = (int) $_SESSION['user_id'];

// ==================== 1. COURSES + PER-MODULE COMPETENCY COUNTS ====================
$courses_stmt = mysqli_prepare($conn,
    "SELECT m.module_id, m.title,
            COUNT(c.competency_id) AS total_comp,
            SUM(CASE WHEN lcp.status = 'mastered' THEN 1 ELSE 0 END) AS mastered_comp,
            SUM(CASE WHEN lcp.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_comp
     FROM modules m
     LEFT JOIN competencies c ON c.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})
     GROUP BY m.module_id
     ORDER BY m.display_order ASC, m.created_at DESC"
);
mysqli_stmt_bind_param($courses_stmt, "i", $learner_id);
mysqli_stmt_execute($courses_stmt);
$module_rows = mysqli_fetch_all(mysqli_stmt_get_result($courses_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($courses_stmt);

$total_modules      = count($module_rows);
$completed_modules  = 0;
$total_competencies = 0;
$mastered_total     = 0;
$in_progress_total  = 0;

foreach ($module_rows as &$row) {
    $completion = learner_course_completion($conn, $learner_id, (int) $row['module_id']);
    $t  = (int) $completion['total_competencies'];
    $m  = (int) $completion['completed_competencies'];
    $ip = (int) $row['in_progress_comp'];

    $total_competencies += $t;
    $mastered_total     += $m;
    $in_progress_total  += $ip;

    $row['pct'] = (int) $completion['percentage'];
    if ($completion['completed']) {
        $row['status'] = 'completed';
    } elseif ($m > 0 || $ip > 0) {
        $row['status'] = 'in_progress';
    } else {
        $row['status'] = 'not_started';
    }
}
unset($row);

$overall_pct       = $total_competencies > 0 ? (int) round(($mastered_total / $total_competencies) * 100) : 0;
$not_started_total = max(0, $total_competencies - $mastered_total - $in_progress_total);

// ==================== 2. LESSONS COMPLETED / REMAINING ====================
$lesson_total_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM lessons l
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})"
));
$lesson_total = (int) ($lesson_total_row['total'] ?? 0);

$lesson_done_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM learner_lesson_progress llp
     JOIN lessons l ON llp.lesson_id = l.lesson_id
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id}) AND llp.learner_id = $learner_id"
));
$lesson_done      = (int) ($lesson_done_row['total'] ?? 0);
$lesson_remaining = max(0, $lesson_total - $lesson_done);

// ==================== 3. PER-MODULE COMPETENCY CHECKLIST ====================
// One query per module (there are only ever a handful of published modules,
// so this stays cheap) rather than one big query + grouping in PHP —
// keeps each module's checklist trivially easy to read off.
$competency_stmt = mysqli_prepare($conn,
    "SELECT c.competency_id, c.title, lcp.status
     FROM competencies c
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE c.module_id = ?
     ORDER BY c.display_order ASC"
);
foreach ($module_rows as &$row) {
    $module_id = (int) $row['module_id'];
    mysqli_stmt_bind_param($competency_stmt, "ii", $learner_id, $module_id);
    mysqli_stmt_execute($competency_stmt);
    $row['competencies'] = mysqli_fetch_all(mysqli_stmt_get_result($competency_stmt), MYSQLI_ASSOC);
}
unset($row);
mysqli_stmt_close($competency_stmt);

// Open the course the learner is mid-way through by default; if nothing is
// in progress, open the first not-yet-started one so it's clear what's next.
$default_open_id = null;
foreach ($module_rows as $mod) {
    if ($mod['status'] === 'in_progress') { $default_open_id = $mod['module_id']; break; }
}
if ($default_open_id === null) {
    foreach ($module_rows as $mod) {
        if ($mod['status'] === 'not_started') { $default_open_id = $mod['module_id']; break; }
    }
}
if ($default_open_id === null && count($module_rows) > 0) {
    $default_open_id = $module_rows[0]['module_id'];
}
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
    <title>My Progress - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>My Progress</h1>
        <p>How far you've come across every course.</p>
    </div>

    <!-- ================= OVERALL PROGRESS ================= -->
    <div class="dashboard-stats">
        <div class="stat-card">
            <div class="stat-card-label">Course Progress</div>
            <div class="stat-card-value"><?php echo $overall_pct; ?>%</div>
            <div class="course-progress-track" style="margin-top:10px;">
                <div class="course-progress-fill" style="width: <?php echo $overall_pct; ?>%;"></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Lessons Completed</div>
            <div class="stat-card-value"><?php echo $lesson_done; ?> / <?php echo $lesson_total; ?></div>
            <div class="stat-card-sub"><?php echo $lesson_remaining; ?> lesson<?php echo $lesson_remaining == 1 ? '' : 's'; ?> remaining</div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Competencies Achieved</div>
            <div class="stat-card-value"><?php echo $mastered_total; ?> / <?php echo $total_competencies; ?></div>
            <div class="stat-card-sub"><?php echo max(0, $total_competencies - $mastered_total); ?> to go</div>
        </div>
    </div>


    <!-- ================= PER-COURSE BREAKDOWN ================= -->
    <?php if ($total_modules === 0): ?>
        <div class="dashboard-section">
            <p class="no-competencies">You are not enrolled in any course yet. Go to <a href="modules.php">My Courses</a> to enroll, or ask your facilitator to enroll you.</p>
        </div>
    <?php else: ?>
        <?php foreach ($module_rows as $mod): ?>
            <details class="resource-group course-progress-group" id="course-<?php echo $mod['module_id']; ?>" <?php echo $mod['module_id'] == $default_open_id ? 'open' : ''; ?>>
                <summary class="resource-group-summary">
                    <span class="resource-group-title"><?php echo htmlspecialchars($mod['title']); ?></span>
                    <span class="progress-pct-badge"><?php echo $mod['pct']; ?>%</span>
                </summary>
                <div class="course-progress-group-body">
                    <div class="course-progress-track" style="margin-bottom:16px;">
                        <div class="course-progress-fill" style="width: <?php echo $mod['pct']; ?>%;"></div>
                    </div>

                    <?php if (count($mod['competencies']) === 0): ?>
                        <p class="no-competencies">No skills added to this course yet.</p>
                    <?php else: ?>
                        <div class="course-checklist flush">
                            <?php foreach ($mod['competencies'] as $c):
                                $st = $c['status'] ?? null;
                                if ($st === 'mastered') { $mark = '&#10003;'; $mark_class = 'done'; }
                                elseif ($st === 'in_progress') { $mark = '&rarr;'; $mark_class = 'current'; }
                                else { $mark = '&#9675;'; $mark_class = 'todo'; }
                            ?>
                                <a class="checklist-row <?php echo $mark_class; ?>" href="lesson.php?competency_id=<?php echo $c['competency_id']; ?>">
                                    <span class="checklist-mark"><?php echo $mark; ?></span>
                                    <span class="checklist-title"><?php echo htmlspecialchars($c['title']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>
