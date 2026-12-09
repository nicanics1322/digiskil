<?php
// Shared by admin/courses.php and facilitator/courses.php.
// Needs: db_connect, functions (log_activity), course_log, course_image, enrollment and offline_courses includes.

// Permanently remove a course and everything that belongs to it. Skills, lessons,
// quizzes, practice questions, certificates and progress are removed by the
// database's ON DELETE CASCADE rules; the tables below have no foreign key, so
// they are cleaned up here. Uploaded files are deleted only after the DB commit.
// Returns [bool ok, string message].
function delete_course_permanently($conn, $mid) {
    $stmt = mysqli_prepare($conn, "SELECT title, image_url FROM modules WHERE module_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $mid);
    mysqli_stmt_execute($stmt);
    $course = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$course) return [false, 'That course no longer exists.'];

    try { offline_ensure_schema($conn); } catch (Throwable $e) { /* offline tables are optional */ }

    // Enrollments are deleted with the course, so remember who was enrolled in order to tell them afterwards.
    $enrolled_before = notification_enrolled_learners($conn, $mid);

    // Remember the material files so they can be removed from disk afterwards.
    $files = [];
    $stmt = mysqli_prepare($conn,
        "SELECT lm.file_path FROM learning_materials lm
           JOIN lessons l ON l.lesson_id = lm.lesson_id
           JOIN competencies c ON c.competency_id = l.competency_id
          WHERE c.module_id = ? AND lm.file_path IS NOT NULL AND lm.file_path <> ''");
    mysqli_stmt_bind_param($stmt, "i", $mid);
    mysqli_stmt_execute($stmt);
    foreach (mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC) as $r) $files[] = $r['file_path'];
    mysqli_stmt_close($stmt);

    $queries = [
        "DELETE llp FROM learner_lesson_progress llp
           JOIN lessons l ON l.lesson_id = llp.lesson_id
           JOIN competencies c ON c.competency_id = l.competency_id
          WHERE c.module_id = ?",
        "DELETE FROM enrollments WHERE module_id = ?",
        "DELETE FROM offline_course_requests WHERE module_id = ?",
        "DELETE FROM offline_sync_events WHERE module_id = ?",
        "DELETE FROM modules WHERE module_id = ?",
    ];

    mysqli_begin_transaction($conn);
    $ok = true;
    foreach ($queries as $sql) {
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            // Optional offline tables may be missing on older installs - skip those only.
            if (strpos($sql, 'offline_') !== false) continue;
            $ok = false; break;
        }
        mysqli_stmt_bind_param($stmt, "i", $mid);
        if (!mysqli_stmt_execute($stmt)) $ok = false;
        mysqli_stmt_close($stmt);
        if (!$ok) break;
    }
    if (!$ok) {
        mysqli_rollback($conn);
        return [false, 'The course could not be deleted. Nothing was changed.'];
    }
    mysqli_commit($conn);

    // The course row is gone, so log with the title kept in the details.
    log_course_change($conn, $mid, 'removed', 'course', $course['title'], 'Permanently deleted by admin: ' . $course['title']);
    log_activity($conn, 'Deleted course', 'Course: ' . $course['title'] . " (ID $mid)");
    try {
        notify_audience($conn, $enrolled_before, 'course_access', 'Course removed',
            ['learner' => '"' . $course['title'] . '" is no longer available. It was removed.'],
            ['learner' => 'modules.php'], 'coursedel:' . $mid, null);
    } catch (Throwable $e) { /* the course is already deleted; the notice is best-effort */ }

    foreach ($files as $f) {
        $path = __DIR__ . '/../uploads/materials/' . basename($f);
        if (is_file($path)) @unlink($path);
    }
    delete_course_image($course['image_url'] ?? '');
    return [true, 'Course "' . $course['title'] . '" was permanently deleted.'];
}