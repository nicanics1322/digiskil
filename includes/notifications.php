<?php
require_once __DIR__ . '/functions.php';
/**
 * Persistent course-update notifications.
 * All actor identity comes from the authenticated session and is snapshotted
 * into each row so historical records remain meaningful after account changes.
 */
function notifications_ensure_schema($conn) {
    static $ready = false;
    if ($ready) return;
    $ready = true;

    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notifications (
        notification_id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        module_id INT NULL,
        title VARCHAR(180) NOT NULL DEFAULT 'Course update',
        message VARCHAR(500) NOT NULL,
        notification_type VARCHAR(50) NOT NULL DEFAULT 'course_update',
        related_url VARCHAR(500) NULL,
        actor_id INT NULL,
        actor_name VARCHAR(150) NULL,
        actor_role VARCHAR(40) NULL,
        dedupe_key VARCHAR(190) NULL,
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_notifications_user_read (user_id, is_read, created_at),
        INDEX idx_notifications_module (module_id),
        UNIQUE KEY uq_notifications_dedupe (user_id, dedupe_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Upgrade the original minimal notifications table in-place when this
    // project is running against an older database export.
    $columns = [];
    $result = mysqli_query($conn, "SHOW COLUMNS FROM notifications");
    while ($row = mysqli_fetch_assoc($result)) $columns[$row['Field']] = true;
    $adds = [
        'module_id' => "ADD COLUMN module_id INT NULL AFTER user_id",
        'title' => "ADD COLUMN title VARCHAR(180) NOT NULL DEFAULT 'Course update' AFTER module_id",
        'notification_type' => "ADD COLUMN notification_type VARCHAR(50) NOT NULL DEFAULT 'course_update' AFTER message",
        'related_url' => "ADD COLUMN related_url VARCHAR(500) NULL AFTER notification_type",
        'actor_id' => "ADD COLUMN actor_id INT NULL AFTER related_url",
        'actor_name' => "ADD COLUMN actor_name VARCHAR(150) NULL AFTER actor_id",
        'actor_role' => "ADD COLUMN actor_role VARCHAR(40) NULL AFTER actor_name",
        'dedupe_key' => "ADD COLUMN dedupe_key VARCHAR(190) NULL AFTER actor_role",
        'is_read' => "ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER dedupe_key",
        'created_at' => "ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_read"
    ];
    foreach ($adds as $field => $sql) {
        if (!isset($columns[$field])) mysqli_query($conn, "ALTER TABLE notifications $sql");
    }
    $has_dedupe_index = false;
    $indexes = mysqli_query($conn, "SHOW INDEX FROM notifications");
    while ($index = mysqli_fetch_assoc($indexes)) {
        if (($index['Key_name'] ?? '') === 'uq_notifications_dedupe') { $has_dedupe_index = true; break; }
    }
    if (!$has_dedupe_index) {
        mysqli_query($conn, "ALTER TABLE notifications ADD UNIQUE KEY uq_notifications_dedupe (user_id, dedupe_key)");
    }
    // Learners must never see who did what. Rows created before this rule existed are neutralised in place.
    mysqli_query($conn, "UPDATE notifications n JOIN users u ON u.user_id = n.user_id
           SET n.message = IF(n.actor_name IS NOT NULL, 'Course content you are enrolled in was updated.', n.message),
               n.actor_id = NULL, n.actor_name = NULL, n.actor_role = NULL,
               n.related_url = IF(n.related_url IS NULL OR n.related_url NOT IN ('modules.php','assessments.php'), 'modules.php', n.related_url)
         WHERE u.role = 'learner' AND (n.actor_name IS NOT NULL OR n.related_url LIKE 'manage\\_%' OR n.related_url LIKE 'course\\_%')");
}

function notifications_ensure_readiness_table($conn) {
    static $ok = false;
    if ($ok) return;
    $ok = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS course_readiness_state (
        module_id INT NOT NULL PRIMARY KEY,
        is_ready TINYINT(1) NOT NULL DEFAULT 0,
        checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_readiness_module FOREIGN KEY (module_id) REFERENCES modules(module_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function notification_actor() {
    start_session_once();
    return [
        'id' => isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
        'name' => (string) ($_SESSION['full_name'] ?? 'System'),
        'role' => (string) ($_SESSION['user_role'] ?? 'system')
    ];
}

function notification_actor_label($actor = null) {
    $actor = $actor ?: notification_actor();
    return $actor['name'] . ' (' . ucfirst($actor['role']) . ')';
}

function notification_ensure_course_history_schema($conn) {
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS course_activity_logs (
        activity_id INT AUTO_INCREMENT PRIMARY KEY,
        module_id INT NULL,
        course_title VARCHAR(150) NULL,
        actor_id INT NULL,
        actor_name VARCHAR(150) NOT NULL,
        actor_username VARCHAR(150) NULL,
        actor_role VARCHAR(40) NULL,
        action VARCHAR(120) NOT NULL,
        item_type VARCHAR(40) NOT NULL,
        item_id INT NULL,
        item_title VARCHAR(255) NULL,
        previous_value TEXT NULL,
        new_value TEXT NULL,
        details TEXT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_course_activity_module (module_id),
        INDEX idx_course_activity_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    static $repaired = false;
    if ($repaired) return;
    $repaired = true;
    $legacy = mysqli_query($conn, "SHOW TABLES LIKE 'course_change_log'");
    if (!$legacy || mysqli_num_rows($legacy) === 0) return;
    // One-time, idempotent repairs:
    // 1) rows saved with item_type '0' by an old parameter-binding bug get their real type
    //    back from the matching legacy change-log row.
    mysqli_query($conn, "UPDATE course_activity_logs a
        JOIN course_change_log c ON c.module_id <=> a.module_id AND c.created_at = a.created_at AND c.user_name = a.actor_name
           SET a.item_type = c.item_type
         WHERE a.item_type IN ('0','')");
    // 2) history that only exists in the older change log is copied in so nothing is missing.
    mysqli_query($conn, "INSERT INTO course_activity_logs
            (module_id, course_title, actor_id, actor_name, actor_role, action, item_type, item_title, details, created_at)
        SELECT c.module_id, c.course_title, c.user_id, c.user_name, u.role, c.action, c.item_type, c.item_title, c.details, c.created_at
          FROM course_change_log c LEFT JOIN users u ON u.user_id = c.user_id
         WHERE NOT EXISTS (SELECT 1 FROM course_activity_logs a
                            WHERE a.module_id <=> c.module_id AND a.created_at = c.created_at AND a.actor_name = c.user_name
                              AND a.item_type = c.item_type AND IFNULL(a.item_title,'') = IFNULL(c.item_title,''))");
}

// Where a notification should send each role. Stored URLs are role-neutral
// ("course", "lessons", "quizzes", ...) and resolved per recipient so a learner
// is never pointed at an admin page.
function notification_url_for_role($role, $target, $module_id = 0) {
    $module_id = (int) $module_id;
    $map = [
        'admin' => [
            'course'   => 'manage_modules.php?edit=' . $module_id,
            'skills'   => 'manage_competencies.php?module_id=' . $module_id,
            'lessons'  => 'manage_competencies.php?module_id=' . $module_id,
            'quizzes'  => 'manage_competencies.php?module_id=' . $module_id,
            'material' => 'learning_materials.php',
            'courses'  => 'courses.php',
            'history'  => 'course_activity.php?module_id=' . $module_id,
        ],
        'facilitator' => [
            'course'   => 'manage_modules.php?edit=' . $module_id,
            'skills'   => 'manage_competencies.php?module_id=' . $module_id,
            'lessons'  => 'manage_competencies.php?module_id=' . $module_id,
            'quizzes'  => 'manage_competencies.php?module_id=' . $module_id,
            'material' => 'learning_materials.php',
            'courses'  => 'courses.php',
            'history'  => 'course_activity.php?module_id=' . $module_id,
        ],
        'learner' => [
            'course' => 'modules.php', 'skills' => 'modules.php', 'lessons' => 'modules.php',
            'quizzes' => 'assessments.php', 'material' => 'modules.php', 'courses' => 'modules.php',
            'history' => 'modules.php',
        ],
    ];
    $role = isset($map[$role]) ? $role : 'learner';
    return $map[$role][$target] ?? $map[$role]['courses'];
}

// Which recipients get which kind of event.
//  admin       : every course-management event.
//  facilitator : every course-management event (facilitators share the course builder).
//  learner     : only content-visible events on a PUBLISHED course they are enrolled in.
const NOTIFICATION_LEARNER_VISIBLE = ['lesson', 'quiz', 'question', 'material', 'skill', 'published'];

function notification_recipients_for_course($conn, $module_id, $learner_visible = false) {
    $staff = [];
    $stmt = mysqli_prepare($conn, "SELECT user_id, role FROM users WHERE role IN ('admin','facilitator') AND status <> 'suspended'");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        foreach (mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC) as $row) $staff[(int) $row['user_id']] = $row['role'];
        mysqli_stmt_close($stmt);
    }
    $learners = [];
    if ($learner_visible && $module_id) {
        $stmt = mysqli_prepare($conn, "SELECT DISTINCT e.learner_id AS user_id FROM enrollments e
                                         JOIN users u ON u.user_id = e.learner_id
                                        WHERE e.module_id = ? AND u.role = 'learner' AND u.status <> 'suspended'");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $module_id);
            mysqli_stmt_execute($stmt);
            foreach (mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC) as $row) $learners[(int) $row['user_id']] = 'learner';
            mysqli_stmt_close($stmt);
        }
    }
    return $staff + $learners;   // [user_id => role]
}

function create_notification($conn, $user_id, $title, $message, $type = 'course_update', $module_id = null, $url = null, $dedupe_key = null, $hide_actor = false) {
    notifications_ensure_schema($conn);
    $actor = notification_actor();
    $aid = $hide_actor ? null : $actor['id'];
    $aname = $hide_actor ? null : $actor['name'];
    $arole = $hide_actor ? null : $actor['role'];
    $stmt = mysqli_prepare($conn, "INSERT INTO notifications
        (user_id, module_id, title, message, notification_type, related_url, actor_id, actor_name, actor_role, dedupe_key)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE notification_id = notification_id");
    if (!$stmt) return false;
    mysqli_stmt_bind_param($stmt, 'iissssisss', $user_id, $module_id, $title, $message, $type, $url, $aid, $aname, $arole, $dedupe_key);
    $ok = mysqli_stmt_execute($stmt);
    $created = $ok && mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);
    return $created;
}

/**
 * Fan one course event out to the right people.
 *  $event     : short event key ('lesson','quiz','published','archived',...)
 *  $staff_msg : full wording for admins/facilitators (actor appended)
 *  $learner_msg : wording for learners, or null = learners are not told
 *  $target    : role-neutral link target (see notification_url_for_role)
 * Returns number of notifications actually created (duplicates are skipped).
 */
function notify_course_event($conn, $module_id, $event, $title, $staff_msg, $learner_msg = null, $target = 'course', $dedupe_basis = '') {
    notifications_ensure_schema($conn);
    $actor = notification_actor();
    $staff_msg = rtrim($staff_msg, '.') . '. Updated by ' . notification_actor_label($actor) . '.';
    $published = false;
    if ($module_id) {
        $s = mysqli_prepare($conn, "SELECT status FROM modules WHERE module_id = ?");
        mysqli_stmt_bind_param($s, 'i', $module_id);
        mysqli_stmt_execute($s);
        $row = mysqli_stmt_get_result($s)->fetch_assoc();
        mysqli_stmt_close($s);
        $published = (($row['status'] ?? '') === 'published');
    }
    // 2-minute bucket: rapid repeat saves of the same item do not spam anyone.
    $bucket = (string) floor(time() / 120);
    $base = $module_id . ':' . $event . ':' . sha1($dedupe_basis . '|' . $staff_msg) . ':' . $bucket;
    $created = 0;
    $recipients = notification_recipients_for_course($conn, $module_id, $published && $learner_msg !== null);
    foreach ($recipients as $user_id => $role) {
        if ($actor['id'] && (int) $user_id === (int) $actor['id']) continue;
        $is_learner = ($role === 'learner');
        $msg = $is_learner ? $learner_msg : $staff_msg;
        if ($msg === null) continue;
        $url = notification_url_for_role($role, $target, (int) $module_id);
        if (create_notification($conn, $user_id, $title, $msg, 'course_' . $event, $module_id, $url, $base, $is_learner)) $created++;
    }
    return $created;
}

// Back-compat wrapper for any older caller.
function notify_course_change($conn, $module_id, $title, $message, $type = 'course_update', $url = null, $dedupe_suffix = null) {
    return notify_course_event($conn, $module_id, preg_replace('/^course_/', '', $type), $title, $message, null, 'course', (string) $dedupe_suffix);
}

// Tell staff when a draft course newly becomes (or stops being) publishable.
// Called after every content change; only notifies when the state FLIPS.
function notify_readiness_change($conn, $module_id) {
    if (!$module_id) return;
    require_once __DIR__ . '/offline_courses.php';
    notifications_ensure_readiness_table($conn);
    $s = mysqli_prepare($conn, "SELECT title, status FROM modules WHERE module_id = ?");
    mysqli_stmt_bind_param($s, 'i', $module_id);
    mysqli_stmt_execute($s);
    $m = mysqli_stmt_get_result($s)->fetch_assoc();
    mysqli_stmt_close($s);
    if (!$m || $m['status'] !== 'draft') return;
    $check = course_publish_requirements($conn, $module_id);
    $ready = $check['ready'] ? 1 : 0;
    $q = mysqli_prepare($conn, "SELECT is_ready FROM course_readiness_state WHERE module_id = ?");
    mysqli_stmt_bind_param($q, 'i', $module_id);
    mysqli_stmt_execute($q);
    $prev = mysqli_stmt_get_result($q)->fetch_assoc();
    mysqli_stmt_close($q);
    $u = mysqli_prepare($conn, "INSERT INTO course_readiness_state (module_id, is_ready) VALUES (?, ?)
                                ON DUPLICATE KEY UPDATE is_ready = VALUES(is_ready), checked_at = NOW()");
    mysqli_stmt_bind_param($u, 'ii', $module_id, $ready);
    mysqli_stmt_execute($u);
    mysqli_stmt_close($u);
    // First observation is recorded silently; later flips notify.
    if ($prev === null || (int) $prev['is_ready'] === $ready) return;
    if ($ready) {
        notify_course_event($conn, $module_id, 'ready', 'Ready to publish',
            $m['title'] . ' is now ready to publish.', null, 'courses', 'ready');
    } else {
        $n = count($check['issues']);
        notify_course_event($conn, $module_id, 'not_ready', 'Course needs attention',
            $m['title'] . ' is no longer ready to publish. ' . $n . ' required ' . ($n === 1 ? 'item is' : 'items are') . ' missing.', null, 'courses', 'notready');
    }
}


// ======================================================================
// Role-aware notifications for everything that is NOT a course-content edit
// (offline access, enrollment, announcements, certificates, feedback, accounts).
//
// Who hears about what follows what each role is entitled to know:
//   learner     : changes to THEIR OWN access/results (enrolled, removed, request decided,
//                 certificate, feedback answered, announcements addressed to them).
//                 Learners never see who made a change.
//   facilitator : learner activity they manage (enrollments, certificates, feedback, course
//                 availability) and announcements addressed to them.
//   admin       : everything above, plus things only an admin can act on (offline download
//                 requests, account administration) and a copy of what facilitators do.
// Nobody is notified about an action they performed themselves.
// ======================================================================

// [user_id => role] for every ACTIVE user holding one of $roles.
function notification_users_by_role($conn, array $roles) {
    $roles = array_values(array_intersect($roles, ['admin', 'facilitator', 'learner']));
    if (!$roles) return [];
    $in = "'" . implode("','", $roles) . "'";
    $out = [];
    $rs = mysqli_query($conn, "SELECT user_id, role FROM users
                                WHERE role IN ($in) AND account_status = 'active' AND status <> 'suspended'");
    if ($rs) foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $out[(int) $r['user_id']] = $r['role'];
    return $out;
}

// [user_id => role] for the given ids (active users only).
function notification_users_by_ids($conn, array $ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $out = [];
    $rs = mysqli_query($conn, "SELECT user_id, role FROM users
                                WHERE user_id IN ($in) AND account_status = 'active' AND status <> 'suspended'");
    if ($rs) foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $out[(int) $r['user_id']] = $r['role'];
    return $out;
}

// [learner_id => 'learner'] for everyone currently enrolled in a course (active accounts).
function notification_enrolled_learners($conn, $module_id) {
    $module_id = (int) $module_id;
    $out = [];
    $rs = mysqli_query($conn, "SELECT DISTINCT e.learner_id AS user_id FROM enrollments e
                                 JOIN users u ON u.user_id = e.learner_id
                                WHERE e.module_id = $module_id AND u.role = 'learner'
                                  AND u.account_status = 'active' AND u.status <> 'suspended'");
    if ($rs) foreach ($rs->fetch_all(MYSQLI_ASSOC) as $r) $out[(int) $r['user_id']] = 'learner';
    return $out;
}

function notification_course_title($conn, $module_id) {
    $module_id = (int) $module_id;
    $rs = mysqli_query($conn, "SELECT title FROM modules WHERE module_id = $module_id");
    $row = $rs ? mysqli_fetch_assoc($rs) : null;
    return $row ? (string) $row['title'] : 'a course';
}

/**
 * Send one event to an explicit audience.
 *  $recipients    : [user_id => role]
 *  $messages      : [role => text]   a role with no entry (or null) is skipped
 *  $urls          : [role => url]    link opened from the bell, relative to that role's folder
 *  $dedupe_basis  : identifies the event; the same event within 2 minutes is only delivered once
 *  $append_actor  : staff messages end with "By <name> (<role>)". Learners never see the actor.
 *  $self_roles    : roles that DO get the notification even when they triggered the event themselves
 *                   (e.g. a learner finishing a course still gets their certificate notification).
 * Returns how many notifications were created.
 */
function notify_audience($conn, array $recipients, $type, $title, array $messages, array $urls, $dedupe_basis, $module_id = null, $append_actor = true, array $self_roles = []) {
    notifications_ensure_schema($conn);
    $actor = notification_actor();
    $bucket = (string) floor(time() / 120);
    $created = 0;
    foreach ($recipients as $user_id => $role) {
        $user_id = (int) $user_id;
        if ($actor['id'] && $user_id === (int) $actor['id'] && !in_array($role, $self_roles, true)) continue;
        $msg = $messages[$role] ?? null;
        if ($msg === null || $msg === '') continue;
        $is_learner = ($role === 'learner');
        if ($append_actor && !$is_learner) $msg = rtrim($msg, '.') . '. By ' . notification_actor_label($actor) . '.';
        $msg = mb_substr($msg, 0, 500);
        $key = $type . ':' . sha1($dedupe_basis . '|' . $role . '|' . $msg) . ':' . $bucket;
        if (create_notification($conn, $user_id, mb_substr($title, 0, 180), $msg, $type, $module_id,
                                $urls[$role] ?? null, $key, $is_learner)) $created++;
    }
    return $created;
}

// ---- Offline download access ------------------------------------------------------

// A learner asked to download a course for offline use. Only an admin can review it, so only admins hear.
function notify_offline_requested($conn, $learner_name, $module_id, $request_id) {
    $course = notification_course_title($conn, $module_id);
    return notify_audience($conn, notification_users_by_role($conn, ['admin']), 'offline_request',
        'Offline download request',
        ['admin' => $learner_name . ' requested offline access to "' . $course . '". Review it in Offline Requests.'],
        ['admin' => 'offline_course_requests.php'], 'offreq:' . (int) $request_id, (int) $module_id, false);
}

// An admin approved/rejected a request: the learner is told the outcome; the other admins are told who decided.
function notify_offline_decided($conn, $learner_id, $learner_name, $module_id, $approved, $note = '') {
    $course = notification_course_title($conn, $module_id);
    $note = trim((string) $note);
    $learner_msg = $approved
        ? 'Your offline download request for "' . $course . '" was approved. You can now save the course for offline use.'
        : 'Your offline download request for "' . $course . '" was declined.' . ($note !== '' ? ' Note: ' . $note : '');
    $admin_msg = 'Offline download request from ' . $learner_name . ' for "' . $course . '" was ' . ($approved ? 'approved' : 'declined') . '.';
    $recipients = notification_users_by_role($conn, ['admin']) + notification_users_by_ids($conn, [$learner_id]);
    return notify_audience($conn, $recipients, 'offline_decision',
        $approved ? 'Offline download approved' : 'Offline download declined',
        ['learner' => $learner_msg, 'admin' => $admin_msg],
        ['learner' => 'modules.php', 'admin' => 'offline_course_requests.php'],
        'offdec:' . (int) $learner_id . ':' . (int) $module_id . ':' . ($approved ? 'a' : 'r'), (int) $module_id);
}

// ---- Enrollment (course access) ---------------------------------------------------

// To the learner whose access changed. $event: 'enrolled' | 'unenrolled'.
function notify_learner_enrollment($conn, $learner_id, $module_id, $event) {
    $course = notification_course_title($conn, $module_id);
    $msg = $event === 'enrolled'
        ? 'You have been enrolled in "' . $course . '". You can start learning now.'
        : 'You were removed from "' . $course . '". Your progress is kept if you are enrolled again.';
    return notify_audience($conn, notification_users_by_ids($conn, [$learner_id]), 'enrollment',
        $event === 'enrolled' ? 'Course enrollment' : 'Removed from course',
        ['learner' => $msg], ['learner' => 'modules.php'], 'enr:' . $event . ':' . (int) $learner_id . ':' . (int) $module_id, (int) $module_id);
}

// To admins + facilitators: a learner enrolled THEMSELVES (staff-made changes use the summary below).
function notify_staff_self_enrolled($conn, $learner_id, $module_id) {
    $name = (string) ($_SESSION['full_name'] ?? 'A learner');
    $course = notification_course_title($conn, $module_id);
    $url = 'enrollments.php?module_id=' . (int) $module_id;
    return notify_audience($conn, notification_users_by_role($conn, ['admin', 'facilitator']), 'enrollment',
        'Learner self-enrolled',
        ['admin' => $name . ' enrolled in "' . $course . '".', 'facilitator' => $name . ' enrolled in "' . $course . '".'],
        ['admin' => $url, 'facilitator' => $url], 'selfenr:' . (int) $learner_id . ':' . (int) $module_id, (int) $module_id, false);
}

// To the OTHER admins + facilitators: one summary per enroll/remove action (not one per learner).
function notify_enrollment_summary($conn, $module_id, $event, array $learner_names) {
    $learner_names = array_values(array_filter($learner_names));
    $n = count($learner_names);
    if ($n === 0) return 0;
    $course = notification_course_title($conn, $module_id);
    $shown = implode(', ', array_slice($learner_names, 0, 3)) . ($n > 3 ? ' and ' . ($n - 3) . ' more' : '');
    $msg = $event === 'enrolled'
        ? $n . ' learner' . ($n === 1 ? '' : 's') . ' enrolled in "' . $course . '": ' . $shown . '.'
        : $shown . ' ' . ($n === 1 ? 'was' : 'were') . ' removed from "' . $course . '".';
    $url = 'enrollments.php?module_id=' . (int) $module_id;
    return notify_audience($conn, notification_users_by_role($conn, ['admin', 'facilitator']), 'enrollment',
        $event === 'enrolled' ? 'Learners enrolled' : 'Learner removed',
        ['admin' => $msg, 'facilitator' => $msg], ['admin' => $url, 'facilitator' => $url],
        'enrsum:' . $event . ':' . (int) $module_id . ':' . implode(',', $learner_names), (int) $module_id);
}

// ---- Course availability (learners lose/regain access) -----------------------------

function notify_enrolled_learners($conn, $module_id, $type, $title, $message, $basis) {
    return notify_audience($conn, notification_enrolled_learners($conn, $module_id), $type, $title,
        ['learner' => $message], ['learner' => 'modules.php'], $basis, (int) $module_id);
}

// ---- Certificates -------------------------------------------------------------------

// $by_staff = true when an admin issued it by hand (then staff messages say who).
function notify_certificate_issued($conn, $learner_id, $learner_name, $module_id, $by_staff = false) {
    $course = notification_course_title($conn, $module_id);
    $recipients = notification_users_by_role($conn, ['admin', 'facilitator']) + notification_users_by_ids($conn, [$learner_id]);
    $staff_msg = $by_staff
        ? 'A course certificate was issued to ' . $learner_name . ' for "' . $course . '".'
        : $learner_name . ' completed "' . $course . '" and earned a certificate.';
    return notify_audience($conn, $recipients, 'certificate', 'Certificate issued',
        ['learner' => 'You earned your Certificate of Competency for "' . $course . '".', 'admin' => $staff_msg, 'facilitator' => $staff_msg],
        ['learner' => 'certificates.php', 'admin' => 'certificates.php', 'facilitator' => 'assessment_results.php'],
        'cert:' . (int) $learner_id . ':' . (int) $module_id, (int) $module_id, $by_staff, ['learner']);
}

function notify_certificate_revoked($conn, $learner_id, $learner_name, $module_id) {
    $course = notification_course_title($conn, $module_id);
    $recipients = notification_users_by_role($conn, ['admin', 'facilitator']) + notification_users_by_ids($conn, [$learner_id]);
    $staff_msg = 'The course certificate of ' . $learner_name . ' for "' . $course . '" was revoked.';
    return notify_audience($conn, $recipients, 'certificate', 'Certificate revoked',
        ['learner' => 'Your certificate for "' . $course . '" was revoked. Please contact your facilitator if you have questions.', 'admin' => $staff_msg, 'facilitator' => $staff_msg],
        ['learner' => 'certificates.php', 'admin' => 'certificates.php', 'facilitator' => 'assessment_results.php'],
        'certrev:' . (int) $learner_id . ':' . (int) $module_id, (int) $module_id);
}

// ---- Feedback -------------------------------------------------------------------------

// The author of a feedback item hears when staff mark it Reviewed/Resolved.
function notify_feedback_status($conn, $feedback_id, $new_status) {
    if (!in_array($new_status, ['reviewed', 'resolved'], true)) return 0;
    $feedback_id = (int) $feedback_id;
    $rs = mysqli_query($conn, "SELECT user_id, subject FROM feedback WHERE feedback_id = $feedback_id");
    $row = $rs ? mysqli_fetch_assoc($rs) : null;
    if (!$row) return 0;
    $msg = 'Your feedback "' . mb_substr($row['subject'], 0, 120) . '" was marked ' . $new_status . '.';
    return notify_audience($conn, notification_users_by_ids($conn, [(int) $row['user_id']]), 'feedback',
        'Feedback ' . $new_status,
        ['learner' => $msg, 'facilitator' => $msg], ['learner' => 'feedback.php', 'facilitator' => 'feedback.php'],
        'fbstatus:' . $feedback_id . ':' . $new_status, null);
}

// A facilitator's feedback goes to the admins (learner feedback goes to admins + facilitators, see learner/feedback.php).
function notify_feedback_from_staff($conn, $feedback_id, $subject) {
    $name = (string) ($_SESSION['full_name'] ?? 'A facilitator');
    return notify_audience($conn, notification_users_by_role($conn, ['admin']), 'feedback', 'New facilitator feedback',
        ['admin' => $name . ' sent feedback: "' . mb_substr($subject, 0, 150) . '".'],
        ['admin' => 'feedback.php?view=' . (int) $feedback_id], 'fbstaff:' . (int) $feedback_id, null, false);
}

// ---- Accounts (admin-only domain) -------------------------------------------------------

// Other admins are told about every account change; the affected person is told when it concerns them
// and they can still sign in ($user_msg = null means the person is not told).
function notify_account_event($conn, $target_id, $title, $admin_msg, $user_msg = null) {
    $recipients = notification_users_by_role($conn, ['admin']);
    $messages = ['admin' => $admin_msg];
    $urls = ['admin' => 'user_roles.php'];
    if ($user_msg !== null) {
        $recipients += notification_users_by_ids($conn, [(int) $target_id]);
        // Learners and facilitators share one wording; admins affected by it see the admin wording.
        $messages['learner'] = $user_msg;
        $messages['facilitator'] = $user_msg;
        $urls['learner'] = 'profile.php';
        $urls['facilitator'] = 'dashboard.php';
    }
    return notify_audience($conn, $recipients, 'account', $title, $messages, $urls,
        'acct:' . (int) $target_id . ':' . $title);
}