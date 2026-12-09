<?php
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/enrollment.php';
enrollment_ensure_schema($conn);
require_once '../includes/functions.php';

$learner_id = (int) $_SESSION['user_id'];

// ==================== FETCH PUBLISHED COURSES ====================
$modules_stmt = mysqli_prepare($conn,
    "SELECT module_id, title FROM modules WHERE status = 'published' AND module_id IN (SELECT e.module_id FROM enrollments e WHERE e.learner_id = $learner_id) ORDER BY display_order ASC, created_at DESC"
);
mysqli_stmt_execute($modules_stmt);
$modules = mysqli_fetch_all(mysqli_stmt_get_result($modules_stmt), MYSQLI_ASSOC);
mysqli_stmt_close($modules_stmt);

// ==================== FOR EACH COURSE, FETCH ITS SKILLS + ASSESSMENT INFO ====================
// We need every competency (not just ones with a quiz) to correctly work out
// the sequential lock chain, then only display the rows that actually have
// an assessment attached.
$comp_stmt = mysqli_prepare($conn,
    "SELECT c.competency_id, c.title,
            lcp.status AS progress_status,
            (SELECT a.assessment_id  FROM assessments a WHERE a.competency_id = c.competency_id LIMIT 1) AS assessment_id,
            (SELECT a.passing_score FROM assessments a WHERE a.competency_id = c.competency_id LIMIT 1) AS passing_score
     FROM competencies c
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = ?
     WHERE c.module_id = ?
     ORDER BY c.display_order ASC, c.competency_id ASC"
);
$qcount_stmt = mysqli_prepare($conn,
    "SELECT COUNT(*) AS n FROM assessment_questions WHERE assessment_id = ?"
);

$total_assessments = 0;
$passed_count       = 0;
$available_count    = 0;
$locked_count       = 0;

foreach ($modules as &$mod) {
    mysqli_stmt_bind_param($comp_stmt, "ii", $learner_id, $mod['module_id']);
    mysqli_stmt_execute($comp_stmt);
    $comps = mysqli_fetch_all(mysqli_stmt_get_result($comp_stmt), MYSQLI_ASSOC);

    $prev_mastered = true; // the first skill in a course is always reachable
    foreach ($comps as &$c) {
        $status = $c['progress_status'] ?: 'not_started';
        $c['is_locked']    = ($status === 'not_started') && !$prev_mastered;
        $c['status']       = $status;
        $c['has_quiz']     = $c['assessment_id'] !== null;

        if ($c['has_quiz']) {
            mysqli_stmt_bind_param($qcount_stmt, "i", $c['assessment_id']);
            mysqli_stmt_execute($qcount_stmt);
            $c['question_count'] = (int) mysqli_stmt_get_result($qcount_stmt)->fetch_assoc()['n'];
        } else {
            $c['question_count'] = 0;
        }

        $prev_mastered = ($status === 'mastered');
    }
    unset($c);

    // Only keep the skills that actually have a quiz attached.
    $mod['assessable'] = array_values(array_filter($comps, fn($c) => $c['has_quiz']));

    foreach ($mod['assessable'] as $c) {
        $total_assessments++;
        if ($c['status'] === 'mastered') {
            $passed_count++;
        } elseif ($c['is_locked']) {
            $locked_count++;
        } else {
            $available_count++;
        }
    }
}
unset($mod);
mysqli_stmt_close($comp_stmt);
mysqli_stmt_close($qcount_stmt);

// Only show courses that have at least one quiz in them.
$modules_with_assessments = array_values(array_filter($modules, fn($m) => count($m['assessable']) > 0));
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
    <title>Assessments - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/learner.css?v=<?php echo filemtime('../assets/css/learner.css'); ?>">
</head>
<body>

<?php include '_header.php'; ?>

    <div class="page-header">
        <h1>Assessments</h1>
        <p>Take the quiz for a skill once you've finished its lessons to mark it as mastered.</p>
    </div>

    <?php if ($total_assessments > 0): ?>
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-card-label">Passed</div>
                <div class="stat-card-value"><?php echo $passed_count; ?> / <?php echo $total_assessments; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Available Now</div>
                <div class="stat-card-value"><?php echo $available_count; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Locked</div>
                <div class="stat-card-value"><?php echo $locked_count; ?></div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (count($modules_with_assessments) === 0): ?>
        <div class="empty-state">
            <p>No quizzes are available yet. Check back once your facilitator publishes some.</p>
        </div>
    <?php else: ?>
        <?php foreach ($modules_with_assessments as $mod): ?>
            <details class="resource-group" open>
                <summary class="resource-group-summary">
                    <span class="resource-group-title"><?php echo htmlspecialchars($mod['title']); ?></span>
                    <span class="resource-group-count"><?php echo count($mod['assessable']); ?></span>
                </summary>
                <div>
                    <?php foreach ($mod['assessable'] as $c):
                        $status      = $c['status'];
                        $icon_class  = $status === 'mastered' ? 'mastered' : ($status === 'in_progress' ? 'in-progress' : 'not-started');
                        $icon        = $status === 'mastered' ? 'fa-check' : ($status === 'in_progress' ? 'fa-spinner' : ($c['is_locked'] ? 'fa-lock' : 'fa-lock-open'));
                        $status_label = $status === 'mastered' ? 'Passed' : ($status === 'in_progress' ? 'In progress' : ($c['is_locked'] ? 'Locked' : 'Not started'));
                        $btn_label   = $status === 'mastered' ? 'Retake Quiz' : 'Take Quiz';
                        $btn_class   = $status === 'mastered' ? 'review' : 'start';
                    ?>
                        <div class="competency-row">
                            <div class="competency-info">
                                <span class="competency-status-icon <?php echo $icon_class; ?>">
                                    <i class="fa-solid <?php echo $icon; ?>"></i>
                                </span>
                                <div>
                                    <div class="competency-title"><?php echo htmlspecialchars($c['title']); ?></div>
                                    <div class="competency-sub">
                                        <?php echo $status_label; ?> &middot;
                                        <?php echo (int) $c['question_count']; ?> question<?php echo $c['question_count'] == 1 ? '' : 's'; ?> &middot;
                                        <?php echo (int) $c['passing_score']; ?>% to pass
                                    </div>
                                </div>
                            </div>
                            <?php if ($c['is_locked']): ?>
                                <span class="btn-competency locked" aria-disabled="true" title="Master the previous skill in this course to unlock this quiz.">
                                    <i class="fa-solid fa-lock"></i> Locked
                                </span>
                            <?php else: ?>
                                <a href="assessment.php?competency_id=<?php echo $c['competency_id']; ?>" class="btn-competency <?php echo $btn_class; ?>">
                                    <?php echo $btn_label; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>