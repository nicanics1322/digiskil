<?php
// Course enrollment: a learner only sees / can open a course they are enrolled in.
// A learner can self-enroll from "My Courses", or a facilitator/admin can enroll them.
// An enrollment is created ONLY by one of those actions - progress records never
// create or restore an enrollment. Tables are created lazily (same pattern as
// includes/offline_courses.php).

require_once __DIR__ . '/notifications.php';

function enrollment_ensure_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS enrollments (
        enrollment_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        module_id INT NOT NULL,
        learner_id INT NOT NULL,
        enrolled_by INT NULL,
        enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_enrollment (module_id, learner_id),
        KEY idx_enrollment_learner (learner_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function is_enrolled($conn, $learner_id, $module_id) {
    enrollment_ensure_schema($conn);
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM enrollments WHERE learner_id = ? AND module_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "ii", $learner_id, $module_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (bool) $row;
}

// $by = facilitator's user_id, or null when the learner enrolled themselves.
function enroll_learner($conn, $learner_id, $module_id, $by = null) {
    enrollment_ensure_schema($conn);
    $stmt = mysqli_prepare($conn,
        "INSERT IGNORE INTO enrollments (module_id, learner_id, enrolled_by) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "iii", $module_id, $learner_id, $by);
    $ok = mysqli_stmt_execute($stmt);
    $added = $ok && mysqli_stmt_affected_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    if ($added) {
        // Staff enrolled the learner -> tell the learner. The learner enrolled themselves -> tell staff.
        // Notifications must never break enrolling, so a failure here is ignored.
        try {
            if ($by === null) {
                notify_staff_self_enrolled($conn, $learner_id, $module_id);
            } else {
                notify_learner_enrollment($conn, $learner_id, $module_id, 'enrolled');
            }
        } catch (Throwable $e) { /* ignore */ }
    }
    return $added;
}

function unenroll_learner($conn, $learner_id, $module_id) {
    enrollment_ensure_schema($conn);
    $stmt = mysqli_prepare($conn, "DELETE FROM enrollments WHERE learner_id = ? AND module_id = ?");
    mysqli_stmt_bind_param($stmt, "ii", $learner_id, $module_id);
    mysqli_stmt_execute($stmt);
    $removed = mysqli_stmt_affected_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    if ($removed) {
        try { notify_learner_enrollment($conn, $learner_id, $module_id, 'unenrolled'); } catch (Throwable $e) { /* ignore */ }
    }
    return $removed;
}

// Redirect a learner away from a course they are not enrolled in.
function require_enrollment($conn, $learner_id, $module_id, $redirect = 'modules.php?not_enrolled=1') {
    if (!is_enrolled($conn, $learner_id, (int) $module_id)) {
        redirect_to($redirect);
    }
}

function enroll_csrf_token() {
    start_session_once();
    if (empty($_SESSION['enroll_csrf'])) $_SESSION['enroll_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['enroll_csrf'];
}
function enroll_csrf_ok($t) {
    start_session_once();
    return is_string($t) && !empty($_SESSION['enroll_csrf']) && hash_equals($_SESSION['enroll_csrf'], $t);
}