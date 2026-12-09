<?php

require_once __DIR__ . '/notifications.php';

function course_log_ensure_schema($conn) {
    static $done = false;
    if ($done) return;
    $done = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS course_change_log (
        log_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        module_id INT NULL,
        course_title VARCHAR(150) NULL,
        user_id INT NULL,
        user_name VARCHAR(150) NOT NULL,
        action ENUM('added','edited','removed','moved','imported') NOT NULL,
        item_type ENUM('course','skill','lesson','material','quiz','question') NOT NULL,
        item_title VARCHAR(255) NULL,
        details VARCHAR(500) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ccl_module (module_id),
        KEY idx_ccl_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// Look up a module (and its title) from a competency id.
function course_log_module_of_competency($conn, $competency_id) {
    $stmt = mysqli_prepare($conn,
        "SELECT m.module_id, m.title, c.title AS skill_title
           FROM competencies c JOIN modules m ON m.module_id = c.module_id
          WHERE c.competency_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $competency_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ?: ['module_id' => null, 'title' => null, 'skill_title' => null];
}

// Writes the two history rows (legacy change log + full activity log) and returns context.
function course_log_write($conn, $module_id, $action, $item_type, $item_title, $details, $previous_value, $new_value, $item_id, $history_type = null) {
    course_log_ensure_schema($conn);
    notification_ensure_course_history_schema($conn);
    start_session_once();
    $user_id = $_SESSION['user_id'] ?? null;
    $name    = $_SESSION['full_name'] ?? 'Unknown';
    $role    = $_SESSION['user_role'] ?? 'system';
    $username = null;

    $course_title = null;
    if ($module_id) {
        $s = mysqli_prepare($conn, "SELECT title FROM modules WHERE module_id = ?");
        mysqli_stmt_bind_param($s, "i", $module_id);
        mysqli_stmt_execute($s);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
        mysqli_stmt_close($s);
        $course_title = $r['title'] ?? null;
    }

    $item_title = mb_substr(html_entity_decode((string) $item_title, ENT_QUOTES, 'UTF-8'), 0, 255);
    $details    = mb_substr(html_entity_decode((string) $details, ENT_QUOTES, 'UTF-8'), 0, 500);
    $previous_value = (string) $previous_value;
    $new_value = (string) $new_value;

    $legacy_action = in_array($action, ['added','edited','removed','moved','imported'], true) ? $action : 'edited';
    $stmt = mysqli_prepare($conn,
        "INSERT INTO course_change_log (module_id, course_title, user_id, user_name, action, item_type, item_title, details)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isisssss", $module_id, $course_title, $user_id, $name, $legacy_action, $item_type, $item_title, $details);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($user_id) {
        $actor_stmt = mysqli_prepare($conn, "SELECT username, email FROM users WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($actor_stmt, 'i', $user_id);
        mysqli_stmt_execute($actor_stmt);
        $actor_row = mysqli_stmt_get_result($actor_stmt)->fetch_assoc();
        mysqli_stmt_close($actor_stmt);
        $username = $actor_row['username'] ?? ($actor_row['email'] ?? null);
    }
    $stored_type = $history_type ?: $item_type;
    // Types: i s i s s s s s i s s s s  (item_type is a string -- it used to be bound as int and saved as 0)
    $history = mysqli_prepare($conn,
        "INSERT INTO course_activity_logs
            (module_id, course_title, actor_id, actor_name, actor_username, actor_role, action, item_type, item_id, item_title, previous_value, new_value, details)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    mysqli_stmt_bind_param($history, 'isisssssissss', $module_id, $course_title, $user_id, $name, $username, $role, $action, $stored_type, $item_id, $item_title, $previous_value, $new_value, $details);
    mysqli_stmt_execute($history);
    mysqli_stmt_close($history);
    return ['course_title' => $course_title, 'item_title' => $item_title];
}

// Module id for a lesson (lesson -> competency -> module); null if not found.
function course_log_module_of_lesson($conn, $lesson_id) {
    $stmt = mysqli_prepare($conn, "SELECT c.module_id FROM lessons l JOIN competencies c ON c.competency_id = l.competency_id WHERE l.lesson_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $lesson_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ? (int) $row['module_id'] : null;
}

function log_course_change($conn, $module_id, $action, $item_type, $item_title = '', $details = '', $previous_value = '', $new_value = '', $item_id = null) {
    $ctx = course_log_write($conn, $module_id, $action, $item_type, $item_title, $details, $previous_value, $new_value, $item_id);
    $course = $ctx['course_title'] ?: 'the course';
    $item = $ctx['item_title'];
    $label = ['skill' => 'competency', 'course' => 'course'][$item_type] ?? $item_type;

    // Staff + learner wording, per the spec's examples.
    $title = ucfirst($action) . ' ' . $label;
    $staff = null; $learner = null; $target = 'course';
    switch ($item_type) {
        case 'course':
            $target = 'course';
            if ($action === 'added')       { $title = 'New course created'; $staff = $course . ' was created as a draft'; }
            elseif ($action === 'removed') { $title = 'Course deleted';     $staff = 'Course "' . ($item ?: $course) . '" was permanently deleted'; $target = 'courses'; }
            else                           { $title = 'Course updated';     $staff = $course . ' has been updated'; }
            break;
        case 'skill':
            $target = 'skills';
            if ($action === 'added')       { $title = 'Competency added';   $staff = 'A new competency was added to ' . $course; $learner = 'New competency added to ' . $course . '.'; }
            elseif ($action === 'removed') { $title = 'Competency removed'; $staff = 'A competency was removed from ' . $course; }
            else                           { $title = 'Competency updated'; $staff = 'A competency in ' . $course . ' has been updated'; }
            break;
        case 'lesson':
            $target = 'lessons';
            $lt = $item !== '' ? 'Lesson "' . $item . '"' : 'A lesson';
            if ($action === 'added')       { $title = 'Lesson added';   $staff = $lt . ' was added to ' . $course; $learner = 'A new lesson is available in ' . $course . '.'; }
            elseif ($action === 'removed') { $title = 'Lesson removed'; $staff = $lt . ' was removed from ' . $course; }
            elseif ($action === 'moved')   { $title = 'Lesson moved';   $staff = $lt . ' was reordered in ' . $course; }
            else                           { $title = 'Lesson updated'; $staff = $lt . ' has been updated in ' . $course; $learner = 'A lesson in ' . $course . ' was updated.'; }
            break;
        case 'quiz':
            $target = 'quizzes';
            if ($action === 'added')       { $title = 'Quiz added';   $staff = 'A new quiz was added to ' . $course; $learner = 'A new quiz is available in ' . $course . '.'; }
            elseif ($action === 'removed') { $title = 'Quiz removed'; $staff = 'A quiz was removed from ' . $course; }
            else                           { $title = 'Quiz updated'; $staff = 'A quiz in ' . $course . ' has been updated'; $learner = 'A quiz in ' . $course . ' was updated.'; }
            break;
        case 'question':
            $target = 'quizzes';
            if ($action === 'removed')     { $title = 'Quiz questions removed'; $staff = 'Quiz question(s) were removed in ' . $course; }
            else                           { $title = 'Quiz questions updated'; $staff = 'Quiz questions were ' . ($action === 'imported' ? 'imported into' : 'updated in') . ' ' . $course; $learner = 'Quiz questions in ' . $course . ' were updated.'; }
            break;
        case 'material':
            $target = 'material';
            if ($action === 'added')       { $title = 'Learning materials uploaded'; $staff = 'New learning materials were uploaded to ' . $course; $learner = 'New learning materials are available in ' . $course . '.'; }
            elseif ($action === 'removed') { $title = 'Learning material removed';   $staff = 'A learning material was removed from ' . $course; }
            else                           { $title = 'Learning material updated';   $staff = 'A learning material in ' . $course . ' was updated'; $learner = 'A learning material in ' . $course . ' was updated.'; }
            break;
    }
    if ($staff === null) $staff = ($item !== '' ? $item . ' in ' : '') . $course . ' was ' . $action;
    // Learners only hear about additions and edits that change what they can learn.
    if ($action === 'removed' || $action === 'moved') $learner = null;

    $basis = $action . ':' . $item_type . ':' . ($item_id ?: $item);
    notify_course_event($conn, $module_id, $item_type, $title, $staff, $learner, $target, $basis);
    if ($module_id) notify_readiness_change($conn, $module_id);
}

/**
 * Publishing-lifecycle events: published, unpublished, archived, restored,
 * publish_blocked. These are logged under the "Publishing status" filter.
 * $missing = number of missing mandatory items (publish_blocked only).
 */
function log_course_event($conn, $module_id, $event, $missing = 0) {
    $labels = [
        'published'       => ['Published',        'Published - now visible to learners'],
        'unpublished'     => ['Unpublished',      'Unpublished - hidden from learners'],
        'archived'        => ['Archived',         'Archived - hidden from everyone'],
        'restored'        => ['Restored',         'Restored as a draft'],
        'publish_blocked' => ['Publish blocked',  'Publishing blocked - ' . (int) $missing . ' required item(s) missing'],
    ];
    if (!isset($labels[$event])) return;
    $ctx = course_log_write($conn, $module_id, $event, 'course', '', $labels[$event][1], '', $event, null, 'publishing');
    $course = $ctx['course_title'] ?: 'The course';
    $n = (int) $missing;
    $num = [1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five'][$n] ?? (string) $n;
    switch ($event) {
        case 'published':
            notify_course_event($conn, $module_id, $event, 'Course published', $course . ' has been successfully published.',
                $course . ' is now available.', 'courses', $event);
            break;
        case 'unpublished':
            notify_course_event($conn, $module_id, $event, 'Course unpublished', $course . ' has been unpublished.', null, 'courses', $event);
            // Enrolled learners lose access to it, so they are told (the helper above only reaches published courses).
            notify_enrolled_learners($conn, $module_id, 'course_access', 'Course unavailable',
                '"' . $course . '" is temporarily unavailable while it is being updated. You will be notified when it is available again.', 'unpub:' . $module_id);
            break;
        case 'archived':
            notify_course_event($conn, $module_id, $event, 'Course archived', $course . ' was archived.', null, 'courses', $event);
            notify_enrolled_learners($conn, $module_id, 'course_access', 'Course unavailable',
                '"' . $course . '" is no longer available.', 'arch:' . $module_id);
            break;
        case 'restored':
            notify_course_event($conn, $module_id, $event, 'Course restored', $course . ' was restored as a draft.', null, 'courses', $event);
            break;
        case 'publish_blocked':
            notify_course_event($conn, $module_id, $event, 'Publishing blocked',
                $course . ' cannot be published. ' . $num . ' required ' . ($n === 1 ? 'item is' : 'items are') . ' missing.', null, 'courses', $event . ':' . $n);
            break;
    }
    // Publishing state changed, so readiness bookkeeping must follow it.
    if (in_array($event, ['unpublished', 'restored'], true)) notify_readiness_change($conn, $module_id);
}