<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
enrollment_ensure_schema($conn);
require_once '../includes/functions.php';
require_once '../includes/course_completion.php';
require_once '../includes/announcement_audience.php';
announcement_ensure_schema($conn);

$learner_id = (int) $_SESSION['user_id'];

// ==================== 1. COURSES + OVERALL PROGRESS ====================
// One row per published module, with this learner's mastered/in-progress
// competency counts. Powers the stat cards, the My Courses preview, and
// the Competency Progress breakdown below — one query, reused three ways.
$courses_stmt = mysqli_prepare($conn,
    "SELECT m.module_id, m.title, m.description, m.image_url, m.difficulty_level,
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
        $completed_modules++;
        $row['status'] = 'completed';
    } elseif ($m > 0 || $ip > 0) {
        $row['status'] = 'in_progress';
    } else {
        $row['status'] = 'not_started';
    }
}
unset($row);

$overall_pct        = $total_competencies > 0 ? (int) round(($mastered_total / $total_competencies) * 100) : 0;
$remaining_modules   = $total_modules - $completed_modules;
$not_started_total   = max(0, $total_competencies - $mastered_total - $in_progress_total);

// My Courses preview: courses already in progress first, then not-started,
// completed ones last — the learner cares most about what's unfinished.
$status_rank = ['in_progress' => 0, 'not_started' => 1, 'completed' => 2];
$courses_preview = $module_rows;
usort($courses_preview, function ($a, $b) use ($status_rank) {
    return $status_rank[$a['status']] <=> $status_rank[$b['status']];
});
$courses_preview = array_slice($courses_preview, 0, 3);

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

// ==================== 3. COMPETENCY PROGRESS (skills currently in progress) ====================
$in_progress_skills_stmt = mysqli_prepare($conn,
    "SELECT c.title AS competency_title, m.title AS module_title
     FROM learner_competency_progress lcp
     JOIN competencies c ON lcp.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE lcp.learner_id = ? AND lcp.status = 'in_progress' AND m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})
     ORDER BY m.display_order ASC, c.display_order ASC
     LIMIT 3"
);
mysqli_stmt_bind_param($in_progress_skills_stmt, "i", $learner_id);
mysqli_stmt_execute($in_progress_skills_stmt);
$in_progress_skills = mysqli_fetch_all(mysqli_stmt_get_result($in_progress_skills_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($in_progress_skills_stmt);

// ==================== 4. ASSESSMENT STATUS ====================
$assess_total_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(DISTINCT a.competency_id) AS total
     FROM assessments a
     JOIN competencies c ON a.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})"
));
$assessment_total = (int) ($assess_total_row['total'] ?? 0);

$assess_passed_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(DISTINCT a.competency_id) AS total
     FROM assessments a
     JOIN competencies c ON a.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = $learner_id AND lcp.status = 'mastered'
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})"
));
$assessment_passed  = (int) ($assess_passed_row['total'] ?? 0);
$assessment_pending  = max(0, $assessment_total - $assessment_passed);

$pending_assessments_stmt = mysqli_prepare($conn,
    "SELECT c.competency_id, c.title AS competency_title, m.title AS module_title, lcp.status
     FROM assessments a
     JOIN competencies c ON a.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id}) AND (lcp.status IS NULL OR lcp.status <> 'mastered')
     GROUP BY c.competency_id, c.title, m.title, m.display_order, c.display_order, lcp.status
     ORDER BY CASE WHEN lcp.status = 'in_progress' THEN 0 ELSE 1 END, m.display_order ASC, c.display_order ASC
     LIMIT 3"
);
mysqli_stmt_bind_param($pending_assessments_stmt, "i", $learner_id);
mysqli_stmt_execute($pending_assessments_stmt);
$pending_assessments = mysqli_fetch_all(mysqli_stmt_get_result($pending_assessments_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($pending_assessments_stmt);

// ==================== 5. CERTIFICATES ====================
// Current learner awards are course-level. Legacy competency rows remain in
// the database for historical verification but are not shown as awards here.
$cert_course_count_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM module_certificates WHERE learner_id = $learner_id"
));
$certificate_total = (int) ($cert_course_count_row['total'] ?? 0);

$recent_certs_stmt = mysqli_prepare($conn,
    "SELECT mc.certificate_code, mc.issued_at, m.title AS title, 'course' AS kind
      FROM module_certificates mc
      JOIN modules m ON mc.module_id = m.module_id
      WHERE mc.learner_id = ?
     ORDER BY issued_at DESC
     LIMIT 3"
);
mysqli_stmt_bind_param($recent_certs_stmt, "i", $learner_id);
mysqli_stmt_execute($recent_certs_stmt);
$recent_certificates = mysqli_fetch_all(mysqli_stmt_get_result($recent_certs_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($recent_certs_stmt);

// ==================== 6. RECENT ACTIVITY ====================
$activity_stmt = mysqli_prepare($conn,
    "SELECT action, details, created_at
     FROM activity_logs
     WHERE user_id = ? AND action IN ('Completed lesson', 'Passed quiz', 'Attempted quiz', 'Skill certificate issued', 'Course certificate issued')
     ORDER BY created_at DESC
     LIMIT 6"
);
mysqli_stmt_bind_param($activity_stmt, "i", $learner_id);
mysqli_stmt_execute($activity_stmt);
$recent_activity = mysqli_fetch_all(mysqli_stmt_get_result($activity_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($activity_stmt);

$activity_icons = [
    'Completed lesson'          => ['fa-book-open', 'lesson'],
    'Passed quiz'                => ['fa-circle-check', 'passed'],
    'Attempted quiz'             => ['fa-circle-xmark', 'attempted'],
    'Skill certificate issued'   => ['fa-award', 'cert'],
    'Course certificate issued'  => ['fa-award', 'cert'],
];

// ==================== 7. CONTINUE LEARNING TARGET ====================
// Prefer a competency already in progress; otherwise the next not-started one, in course order.
$continue_stmt = mysqli_prepare($conn,
    "SELECT c.competency_id, c.title AS competency_title, m.title AS module_title, lcp.status
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id}) AND (lcp.status IS NULL OR lcp.status <> 'mastered')
     ORDER BY CASE WHEN lcp.status = 'in_progress' THEN 0 ELSE 1 END,
              m.display_order ASC, c.display_order ASC
     LIMIT 1"
);
mysqli_stmt_bind_param($continue_stmt, "i", $learner_id);
mysqli_stmt_execute($continue_stmt);
$continue_target = mysqli_fetch_assoc(mysqli_stmt_get_result($continue_stmt));
mysqli_stmt_close($continue_stmt);

// ---- 7b. Lesson-level progress within the continue target's competency ----
$continue_lesson_total = 0;
$continue_lesson_done  = 0;
if ($continue_target) {
    $ct_comp_id = (int) $continue_target['competency_id'];

    $ct_total_row = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM lessons WHERE competency_id = $ct_comp_id"
    ));
    $continue_lesson_total = (int) ($ct_total_row['total'] ?? 0);

    $ct_done_row = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total
         FROM learner_lesson_progress llp
         JOIN lessons l ON llp.lesson_id = l.lesson_id
         WHERE l.competency_id = $ct_comp_id AND llp.learner_id = $learner_id"
    ));
    $continue_lesson_done = (int) ($ct_done_row['total'] ?? 0);
}
$continue_lesson_pct = $continue_lesson_total > 0
    ? (int) round(($continue_lesson_done / $continue_lesson_total) * 100)
    : 0;

// ---- 7c. Competency checklist for the learner's current focus course ----
// Prefer the module the continue target belongs to; otherwise the first
// in-progress module; otherwise the first not-started one; otherwise the first module.
$focus_module = null;
if ($continue_target) {
    foreach ($module_rows as $m) {
        if ($m['title'] === $continue_target['module_title']) { $focus_module = $m; break; }
    }
}
if (!$focus_module) {
    foreach ($module_rows as $m) {
        if ($m['status'] === 'in_progress') { $focus_module = $m; break; }
    }
}
if (!$focus_module && count($module_rows) > 0) {
    $focus_module = $module_rows[0];
}

$focus_competencies = [];
if ($focus_module) {
    $fc_stmt = mysqli_prepare($conn,
        "SELECT c.competency_id, c.title, lcp.status
         FROM competencies c
         LEFT JOIN learner_competency_progress lcp
                ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
         WHERE c.module_id = ?
         ORDER BY c.display_order ASC"
    );
    $fc_module_id = (int) $focus_module['module_id'];
    mysqli_stmt_bind_param($fc_stmt, "ii", $learner_id, $fc_module_id);
    mysqli_stmt_execute($fc_stmt);
    $focus_competencies = mysqli_fetch_all(mysqli_stmt_get_result($fc_stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($fc_stmt);
}

// ==================== 8. ANNOUNCEMENTS FEED ====================
$announcements = mysqli_query($conn,
    "SELECT a.*, u.full_name AS author_name
     FROM announcements a
     JOIN users u ON a.created_by = u.user_id
     WHERE " . announcement_learner_filter_sql($learner_id) . "
     ORDER BY a.is_pinned DESC, a.created_at DESC
     LIMIT 5"
);
$announcements_list = $announcements ? mysqli_fetch_all($announcements, MYSQLI_ASSOC) : [];

// ==================== 9. RESOURCE CENTER ====================
// Dashboard only ever shows a short preview — the full, searchable list lives on resources.php.
$RESOURCE_PREVIEW_LIMIT = 5;

$resource_count_row = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM learning_materials lm
     JOIN lessons l ON lm.lesson_id = l.lesson_id
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})"
));
$resource_total = (int) ($resource_count_row['total'] ?? 0);

$resources = mysqli_query($conn,
    "SELECT lm.*, c.competency_id, c.title AS competency_title
     FROM learning_materials lm
     JOIN lessons l ON lm.lesson_id = l.lesson_id
     JOIN competencies c ON l.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published' AND m.module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = {$learner_id})
     ORDER BY lm.material_id DESC
     LIMIT $RESOURCE_PREVIEW_LIMIT"
);
$resources_list = $resources ? mysqli_fetch_all($resources, MYSQLI_ASSOC) : [];

// ==================== 10. QUICK ACTIONS TARGETS ====================
$continue_url = $continue_target
    ? 'lesson.php?competency_id=' . (int) $continue_target['competency_id']
    : 'modules.php';

// A short line under the welcome header that actually reflects where the learner is.
if ($total_competencies === 0) {
    $welcome_sub = "Your facilitator will let you know when new training is published.";
} elseif ($overall_pct >= 100) {
    $welcome_sub = "You've completed everything available right now — excellent work!";
} elseif ($mastered_total === 0 && $lesson_done === 0) {
    $welcome_sub = "Ready when you are — here's where to pick things up.";
} else {
    $welcome_sub = "Continue where you left off and build your digital skills.";
}

$first_name = trim(explode(' ', trim($_SESSION['full_name']))[0]);

// Certificate status label for the sidebar card (certificates are per course).
if ($total_modules > 0 && $completed_modules >= $total_modules) {
    $certificate_status = 'Complete';
    $certificate_status_note = 'All courses are done — every certificate is ready.';
} elseif ($certificate_total > 0) {
    $certificate_status = 'In Progress';
    $certificate_status_note = "You've earned {$certificate_total} of {$total_modules} course certificate(s). Finish your other courses to earn more.";
} elseif ($mastered_total > 0 || $in_progress_total > 0) {
    $certificate_status = 'In Progress';
    $certificate_status_note = 'Complete all required competencies, lessons, and assessments in a course to earn its certificate.';
} else {
    $certificate_status = 'Not Started';
    $certificate_status_note = 'Complete all required competencies, lessons, and assessments in a course to earn its certificate.';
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
    <title>Dashboard - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
    <style>
        body.learner-dashboard-page { background: #f1f5f9; }
        .learner-dashboard-page .learner-topbar { box-shadow: 0 2px 10px rgba(15,23,42,.035); }
        .learner-dashboard-page .learner-content { padding: 28px 34px 40px; }
        .learner-dashboard-shell { max-width: 1500px; margin: 0 auto; }
        .learner-dashboard-page .page-header h1 {
            margin: 0 0 5px;
            color: #0f172a;
            font-size: clamp(25px, 3vw, 32px);
            letter-spacing: -.035em;
            line-height: 1.15;
        }
        .learner-dashboard-page .page-header p { margin: 0 0 21px; color: #64748b; font-size: 14px; }
        .learner-dashboard-page .dashboard-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 19px; }
        .learner-dashboard-page .stat-card {
            padding: 17px 19px;
            border: 1px solid #e2e8f0;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15,23,42,.04);
        }
        .learner-dashboard-page .stat-card-label { color: #64748b; font-size: 11px; letter-spacing: .08em; }
        .learner-dashboard-page .stat-card-value { color: #0f172a; font-size: 26px; }
        .learner-dashboard-page .stat-card-sub { color: #64748b; }
        .learner-dashboard-page .course-progress-track { height: 7px; border-radius: 99px; background: #e0f2fe; }
        .learner-dashboard-page .course-progress-fill { border-radius: 99px; background: #0284c7; }
        .learner-dashboard-page .continue-card {
            position: relative;
            overflow: hidden;
            margin-bottom: 20px;
            padding: 25px 27px;
            border: 0;
            border-radius: 13px;
            background: linear-gradient(125deg, #0f172a 0%, #075985 58%, #0284c7 100%);
            box-shadow: 0 8px 20px rgba(2,132,199,.14);
        }
        .learner-dashboard-page .continue-card::after {
            position: absolute;
            top: -100px;
            right: -44px;
            width: 230px;
            height: 230px;
            border: 1px solid rgba(255,255,255,.16);
            border-radius: 50%;
            content: "";
            pointer-events: none;
        }
        .learner-dashboard-page .continue-card-label { position: relative; z-index: 1; color: #bae6fd; }
        .learner-dashboard-page .continue-card-title,
        .learner-dashboard-page .continue-card-sub,
        .learner-dashboard-page .continue-card-progress-row,
        .learner-dashboard-page .continue-card .btn-competency { position: relative; z-index: 1; }
        .learner-dashboard-page .continue-card-title { color: #fff; font-size: 21px; }
        .learner-dashboard-page .continue-card-sub,
        .learner-dashboard-page .continue-card-progress-label { color: #dbeafe; }
        .learner-dashboard-page .continue-card .btn-competency { color: #0369a1; font-weight: 700; }
        .learner-dashboard-page .dashboard-block-title { color: #0f172a; font-size: 17px; }
        .learner-dashboard-page .view-all-link {
            color: #0369a1;
            border-color: #dbeafe;
            border-radius: 8px;
            font-size: 12px;
        }
        .learner-dashboard-page .view-all-link:hover { background: #f0f9ff; border-color: #7dd3fc; }
        .learner-dashboard-page .course-checklist,
        .learner-dashboard-page .dashboard-section {
            border-color: #e2e8f0;
            border-radius: 13px;
            box-shadow: 0 3px 12px rgba(15,23,42,.04);
        }
        .learner-dashboard-page .checklist-row:hover,
        .learner-dashboard-page .mini-list-item-link:hover,
        .learner-dashboard-page .resource-item:hover { background: #f0f9ff; }
        .learner-dashboard-page .checklist-row.done .checklist-mark { color: #0284c7; }
        .learner-dashboard-page .dashboard-columns { grid-template-columns: minmax(0, 1.45fr) minmax(280px, .9fr); gap: 19px; }
        .learner-dashboard-page .dashboard-main,
        .learner-dashboard-page .dashboard-sidebar { gap: 19px; }
        .learner-dashboard-page .dashboard-section { padding: 20px 21px; }
        .learner-dashboard-page .dashboard-section.compact { padding: 17px 18px; }
        .learner-dashboard-page .dashboard-section h2 { color: #0f172a; font-size: 16px; }
        .learner-dashboard-page .dashboard-section.compact h2 { font-size: 15px; }
        .learner-dashboard-page .dashboard-section h2 i { color: #0284c7; }
        .learner-dashboard-page .dashboard-section-sub,
        .learner-dashboard-page .announcement-message { color: #64748b; }
        .learner-dashboard-page .announcement-pin { color: #0369a1; background: #f0f9ff; border-color: #bae6fd; }
        .learner-dashboard-page .cert-status-badge.done,
        .learner-dashboard-page .cert-status-badge.in-progress { color: #0369a1; background: #e0f2fe; }
        .learner-dashboard-page .activity-icon.passed,
        .learner-dashboard-page .activity-icon.cert,
        .learner-dashboard-page .activity-icon.attempted { color: #0369a1; background: #e0f2fe; }
        .learner-dashboard-page .activity-icon.lesson { color: #0284c7; background: #f0f9ff; }
        .learner-dashboard-page .dashboard-subheading { color: #64748b; }
        .learner-dashboard-page .dashboard-section a { color: #0369a1; }

        @media (max-width: 1000px) {
            .learner-dashboard-page .dashboard-columns { grid-template-columns: 1fr; }
            .learner-dashboard-page .dashboard-sidebar { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
        }
        @media (max-width: 700px) {
            .learner-dashboard-page .learner-content { padding: 20px; }
            .learner-dashboard-page .dashboard-stats { grid-template-columns: 1fr 1fr; }
            .learner-dashboard-page .dashboard-sidebar { grid-template-columns: 1fr; }
        }
        @media (max-width: 480px) {
            .learner-dashboard-page .learner-content { padding: 16px; }
            .learner-dashboard-page .stat-card { padding: 14px; }
            .learner-dashboard-page .continue-card { padding: 21px 18px; }
            .learner-dashboard-page .continue-card-progress-row { align-items: flex-start; flex-direction: column; }
            .learner-dashboard-page .continue-card-progress-label { white-space: normal; }
            .learner-dashboard-page .dashboard-section { padding: 16px; }
        }
    </style>
</head>
<body class="learner-dashboard-page">

<?php include '_header.php'; ?>

    <div class="learner-dashboard-shell">
    <div class="page-header">
        <h1>Welcome back, <?php echo htmlspecialchars($first_name); ?></h1>
        <p><?php echo htmlspecialchars($welcome_sub); ?></p>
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

    <!-- ================= CONTINUE LEARNING ================= -->
    <?php if ($continue_target): ?>
        <div class="continue-card">
            <div class="continue-card-label"><?php echo $continue_target['status'] === 'in_progress' ? 'Continue Learning' : 'Next Up'; ?></div>
            <div class="continue-card-title"><?php echo htmlspecialchars($continue_target['competency_title']); ?></div>
            <div class="continue-card-sub"><?php echo htmlspecialchars($continue_target['module_title']); ?></div>
            <?php if ($continue_lesson_total > 0): ?>
                <div class="continue-card-progress-row">
                    <div class="continue-card-track">
                        <div class="continue-card-fill" style="width: <?php echo $continue_lesson_pct; ?>%;"></div>
                    </div>
                    <span class="continue-card-progress-label"><?php echo $continue_lesson_done; ?> of <?php echo $continue_lesson_total; ?> lessons &middot; <?php echo $continue_lesson_pct; ?>%</span>
                </div>
            <?php endif; ?>
            <a href="lesson.php?competency_id=<?php echo $continue_target['competency_id']; ?>" class="btn-competency start">
                <?php echo $continue_target['status'] === 'in_progress' ? 'Continue Lesson' : 'Start Lesson'; ?>
            </a>
        </div>
    <?php elseif ($total_competencies > 0): ?>
        <div class="continue-card">
            <div class="continue-card-label">All Caught Up</div>
            <div class="continue-card-title">You've mastered every available skill!</div>
            <div class="continue-card-sub">Check back soon for new courses, or explore what you've completed.</div>
            <a href="modules.php" class="btn-competency start">View My Courses</a>
        </div>
    <?php else: ?>
        <div class="continue-card">
            <div class="continue-card-label">Getting Started</div>
            <div class="continue-card-title">No courses are available yet</div>
            <div class="continue-card-sub">Your facilitator will let you know when new training is published.</div>
        </div>
    <?php endif; ?>

    <!-- ================= MY COURSE / COMPETENCY CHECKLIST ================= -->
    <?php if ($focus_module): ?>
        <div class="dashboard-section-head" style="margin-bottom:12px;">
            <h2 class="dashboard-block-title">My Course &mdash; <?php echo htmlspecialchars($focus_module['title']); ?></h2>
            <a href="modules.php" class="view-all-link">View all courses</a>
        </div>
        <div class="course-checklist">
            <?php foreach ($focus_competencies as $fc):
                $st = $fc['status'] ?? null;
                if ($st === 'mastered') { $mark = '&#10003;'; $mark_class = 'done'; }
                elseif ($st === 'in_progress') { $mark = '&rarr;'; $mark_class = 'current'; }
                else { $mark = '&#9675;'; $mark_class = 'todo'; }
            ?>
                <a class="checklist-row <?php echo $mark_class; ?>" href="lesson.php?competency_id=<?php echo $fc['competency_id']; ?>">
                    <span class="checklist-mark"><?php echo $mark; ?></span>
                    <span class="checklist-title"><?php echo htmlspecialchars($fc['title']); ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ================= MAIN + SIDEBAR ================= -->
    <div class="dashboard-columns">

      <div class="dashboard-main">

        <div class="dashboard-section">
            <h2>Recent Activity</h2>

            <?php if (count($recent_activity) === 0): ?>
                <p class="no-competencies">Nothing yet — complete a lesson to see it here.</p>
            <?php else: ?>
                <?php foreach ($recent_activity as $log):
                    [$icon, $tone] = $activity_icons[$log['action']] ?? ['fa-circle-dot', 'lesson'];
                ?>
                    <div class="activity-item">
                        <span class="activity-icon <?php echo $tone; ?>"><i class="fa-solid <?php echo $icon; ?>"></i></span>
                        <span>
                            <div class="activity-title"><?php echo htmlspecialchars($log['action']); ?></div>
                            <?php if (!empty($log['details'])): ?>
                                <div class="activity-sub"><?php echo htmlspecialchars($log['details']); ?></div>
                            <?php endif; ?>
                            <div class="activity-meta"><?php echo date('M j, g:ia', strtotime($log['created_at'])); ?></div>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

      </div>

      <div class="dashboard-sidebar">

        <div class="dashboard-section compact" id="assessments">
            <h2>Upcoming Assessment</h2>
            <?php if (count($pending_assessments) === 0): ?>
                <p class="no-competencies">No assessments pending right now.</p>
            <?php else: ?>
                <?php $next_pa = $pending_assessments[0]; ?>
                <div class="upcoming-item">
                    <div class="activity-title">Competency Check</div>
                    <div class="activity-sub"><?php echo htmlspecialchars($next_pa['competency_title']); ?></div>
                    <div class="activity-meta"><?php echo htmlspecialchars($next_pa['module_title']); ?></div>
                </div>
                <?php if (count($pending_assessments) > 1): ?>
                    <div class="dashboard-subheading">Also pending</div>
                    <?php foreach (array_slice($pending_assessments, 1) as $pa): ?>
                        <a class="mini-list-item mini-list-item-link" href="lesson.php?competency_id=<?php echo $pa['competency_id']; ?>">
                            <div>
                                <div class="activity-title"><?php echo htmlspecialchars($pa['competency_title']); ?></div>
                                <div class="activity-sub"><?php echo htmlspecialchars($pa['module_title']); ?></div>
                            </div>
                            <i class="fa-solid fa-chevron-right"></i>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="dashboard-section compact" id="announcements">
            <div class="dashboard-section-head">
                <h2>Announcements</h2>
                <?php if (count($announcements_list) > 0): ?>
                    <a href="announcements.php" class="view-all-link">View all</a>
                <?php endif; ?>
            </div>
            <?php if (count($announcements_list) === 0): ?>
                <p class="no-competencies">No announcements yet.</p>
            <?php else: ?>
                <?php foreach (array_slice($announcements_list, 0, 3) as $a): ?>
                    <div class="announcement-item">
                        <div class="announcement-item-top">
                            <span class="announcement-title"><?php echo htmlspecialchars($a['title']); ?></span>
                            <?php if ($a['is_pinned']): ?><span class="announcement-pin">Pinned</span><?php endif; ?>
                        </div>
                        <div class="announcement-message"><?php echo htmlspecialchars($a['message']); ?></div>
                        <div class="announcement-meta">
                            <?php echo htmlspecialchars($a['author_name']); ?> &middot; <?php echo date('M j, Y', strtotime($a['created_at'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="dashboard-section compact">
            <div class="dashboard-section-head">
                <h2>Certificate Status</h2>
                <?php if ($certificate_total > 0): ?>
                    <a href="certificates.php" class="view-all-link">View all (<?php echo $certificate_total; ?>)</a>
                <?php endif; ?>
            </div>
            <div class="cert-status-badge <?php echo $certificate_status === 'Complete' ? 'done' : ($certificate_status === 'In Progress' ? 'in-progress' : 'not-started'); ?>">
                <?php echo htmlspecialchars($certificate_status); ?>
            </div>
            <p class="dashboard-section-sub" style="margin-top:8px;"><?php echo htmlspecialchars($certificate_status_note); ?></p>
        </div>

      </div>

    </div>
    </div>

<?php include '_footer.php'; ?>
</body>
</html>