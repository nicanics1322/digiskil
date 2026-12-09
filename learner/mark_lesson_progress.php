<?php
// Persists a single lesson as "completed" for the logged-in learner.
// Called by lesson.php's JS the moment a video finishes (no skipping) or the
// learner scrolls through a non-video lesson's content. This is what makes the
// quiz lock in assessment.php impossible to bypass by refreshing or re-visiting.
require_once '../includes/auth_check.php';
require_role('learner');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/enrollment.php';

header('Content-Type: application/json');

$learner_id = (int) $_SESSION['user_id'];
$lesson_id  = isset($_POST['lesson_id']) ? (int) $_POST['lesson_id'] : 0;

if ($lesson_id <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_lesson_id']);
    exit();
}

// Confirm this is a real lesson before recording anything against it, and
// grab its title + parent skill so a fresh completion can be logged for
// the learner's "Recent Activity" feed on the dashboard.
$check_stmt = mysqli_prepare($conn,
    "SELECT l.lesson_id, l.title AS lesson_title, c.title AS competency_title, c.module_id
     FROM lessons l
     JOIN competencies c ON l.competency_id = c.competency_id
     WHERE l.lesson_id = ?"
);
mysqli_stmt_bind_param($check_stmt, "i", $lesson_id);
mysqli_stmt_execute($check_stmt);
$lesson_row = mysqli_stmt_get_result($check_stmt)->fetch_assoc();
mysqli_stmt_close($check_stmt);

if (!$lesson_row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'lesson_not_found']);
    exit();
}

// Progress may only be recorded for a course the learner is enrolled in.
// (is_enrolled() rather than require_enrollment(): this is an AJAX endpoint, so
// it must answer with JSON, not redirect.) Nothing is inserted or enrolled here.
if (!is_enrolled($conn, $learner_id, (int) $lesson_row['module_id'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'not_enrolled']);
    exit();
}

$stmt = mysqli_prepare($conn,
    "INSERT INTO learner_lesson_progress (learner_id, lesson_id, completed_at)
     VALUES (?, ?, NOW())
     ON DUPLICATE KEY UPDATE completed_at = completed_at" // first completion wins; don't overwrite the timestamp on repeat visits
);
mysqli_stmt_bind_param($stmt, "ii", $learner_id, $lesson_id);
mysqli_stmt_execute($stmt);
// With "completed_at = completed_at" the row's own value never actually changes,
// so MySQL reports 1 affected row for a brand-new INSERT and 0 for a revisit —
// which is exactly how we tell "first time completing this lesson" apart from
// "already completed, just reopened it" without a second SELECT.
$is_first_completion = mysqli_stmt_affected_rows($stmt) === 1;
mysqli_stmt_close($stmt);

if ($is_first_completion) {
    log_activity($conn, 'Completed lesson', $lesson_row['lesson_title'] . ' — ' . $lesson_row['competency_title']);
}

echo json_encode(['ok' => true]);