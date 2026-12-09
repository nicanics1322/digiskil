<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/enrollment.php';
require_once '../includes/course_log.php';

enrollment_ensure_schema($conn);
$facilitator_id = (int) $_SESSION['user_id'];
$errors = [];
$success_msg = '';

// Learners can only be enrolled in PUBLISHED courses. An unpublished course is
// listed only while it still has enrolled learners, so they can be removed.
$courses = mysqli_query($conn,
    "SELECT m.module_id, m.title, m.status FROM modules m
      WHERE m.status = 'published'
         OR (m.status = 'draft' AND EXISTS (SELECT 1 FROM enrollments e WHERE e.module_id = m.module_id))
      ORDER BY (m.status = 'published') DESC, m.title ASC")->fetch_all(MYSQLI_ASSOC);
$module_id = (int) ($_GET['module_id'] ?? $_POST['module_id'] ?? ($courses[0]['module_id'] ?? 0));
$course = null;
foreach ($courses as $c) if ((int) $c['module_id'] === $module_id) $course = $c;
// Asked for a course that isn't listed (e.g. a draft)? Fall back to a published one and never act on it.
$fallback = false;
if (!$course && $courses) { $fallback = true; $course = $courses[0]; $module_id = (int) $course['module_id']; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $course) {
    if ($fallback) {
        $errors[] = 'That course is not published, so learners cannot be enrolled in it. Publish the course first.';
    } elseif (!enroll_csrf_ok($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session check expired. Refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'enroll' && $course['status'] !== 'published') {
            $errors[] = 'This course is not published, so learners cannot be enrolled in it. Publish the course first.';
        } elseif ($action === 'enroll') {
            $ids = array_map('intval', (array) ($_POST['learner_ids'] ?? []));
            $group_id = (int) ($_POST['group_id'] ?? 0);
            if ($group_id > 0) {
                $g = mysqli_prepare($conn, "SELECT gm.learner_id FROM group_members gm JOIN learner_groups lg ON lg.group_id = gm.group_id WHERE gm.group_id = ? AND lg.facilitator_id = ?");
                mysqli_stmt_bind_param($g, "ii", $group_id, $facilitator_id);
                mysqli_stmt_execute($g);
                foreach (mysqli_fetch_all(mysqli_stmt_get_result($g), MYSQLI_ASSOC) as $r) $ids[] = (int) $r['learner_id'];
                mysqli_stmt_close($g);
            }
            $added = 0;
            $added_names = [];
            foreach (array_unique($ids) as $lid) {
                $u = mysqli_fetch_assoc(mysqli_query($conn, "SELECT user_id, full_name FROM users WHERE user_id = $lid AND role = 'learner'"));
                if ($u && enroll_learner($conn, $lid, $module_id, $facilitator_id)) { $added++; $added_names[] = $u['full_name']; }
            }
            if ($added > 0) {
                $success_msg = "$added learner" . ($added === 1 ? '' : 's') . " enrolled.";
                log_activity($conn, 'Enrolled learners', "$added learner(s) into \"{$course['title']}\"");
                try { notify_enrollment_summary($conn, $module_id, 'enrolled', $added_names); } catch (Throwable $e) { /* ignore */ }
            } else {
                $errors[] = 'Pick at least one learner (or a group) who is not already enrolled.';
            }
        } elseif ($action === 'unenroll') {
            $lid = (int) ($_POST['learner_id'] ?? 0);
            $gone = mysqli_fetch_assoc(mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = $lid AND role = 'learner'"));
            $was_removed = unenroll_learner($conn, $lid, $module_id);
            log_activity($conn, 'Removed enrollment', "Learner #$lid from \"{$course['title']}\"");
            if ($was_removed && $gone) {
                try { notify_enrollment_summary($conn, $module_id, 'unenrolled', [$gone['full_name']]); } catch (Throwable $e) { /* ignore */ }
            }
            $success_msg = 'Learner removed from the course. Their progress is kept if they are enrolled again.';
        }
    }
}

$enrolled = $available = $groups = [];
if ($course) {
    $enrolled = mysqli_fetch_all(mysqli_query($conn,
        "SELECT u.user_id, u.full_name, u.username, e.enrolled_at, e.enrolled_by, f.full_name AS by_name
           FROM enrollments e JOIN users u ON u.user_id = e.learner_id
           LEFT JOIN users f ON f.user_id = e.enrolled_by
          WHERE e.module_id = $module_id ORDER BY u.full_name ASC"), MYSQLI_ASSOC);
    $q = trim($_GET['q'] ?? '');
    $like = '%' . $q . '%';
    $st = mysqli_prepare($conn,
        "SELECT user_id, full_name, username FROM users
          WHERE role = 'learner' AND account_status = 'active'
            AND user_id NOT IN (SELECT learner_id FROM enrollments WHERE module_id = ?)
            AND (full_name LIKE ? OR username LIKE ?)
          ORDER BY full_name ASC LIMIT 300");
    mysqli_stmt_bind_param($st, "iss", $module_id, $like, $like);
    mysqli_stmt_execute($st);
    $available = mysqli_fetch_all(mysqli_stmt_get_result($st), MYSQLI_ASSOC);
    mysqli_stmt_close($st);
    $groups = mysqli_fetch_all(mysqli_query($conn,
        "SELECT g.group_id, g.group_name, (SELECT COUNT(*) FROM group_members gm WHERE gm.group_id = g.group_id) AS n
           FROM learner_groups g WHERE g.facilitator_id = $facilitator_id ORDER BY g.group_name"), MYSQLI_ASSOC);
}
$csrf = enroll_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Enrollments - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<?php include '_sidebar.php'; ?>
    <p class="breadcrumb"><a href="courses.php">&larr; Courses</a></p>
    <h1>Enrollments</h1>
    <p class="welcome-text">Learners only see the courses they are enrolled in. Enroll them here, or they can enroll themselves from My Courses.</p>

    <?php if ($errors): ?><div class="error-box"><ul><?php foreach ($errors as $e) echo '<li>' . htmlspecialchars($e) . '</li>'; ?></ul></div><?php endif; ?>
    <?php if ($success_msg): ?><div class="success-box"><?php echo htmlspecialchars($success_msg); ?></div><?php endif; ?>

    <?php if (!$courses): ?>
        <div class="dashboard-panel"><p class="empty-note">No published courses yet. Publish a course first, then you can enroll learners in it.</p></div>
    <?php else: ?>
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="GET" class="stacked-form" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
            <label style="margin:0;">Course</label>
            <select name="module_id" onchange="this.form.submit()">
                <?php foreach ($courses as $c): ?>
                    <option value="<?php echo (int) $c['module_id']; ?>" <?php echo (int) $c['module_id'] === $module_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['title']) . ($c['status'] !== 'published' ? ' (unpublished)' : ''); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($course['status'] === 'published'): ?>
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Enroll learners</h2>
        <form method="GET" style="display:flex;gap:10px;margin-bottom:12px;">
            <input type="hidden" name="module_id" value="<?php echo $module_id; ?>">
            <input type="text" name="q" class="panel-search-input" style="max-width:300px;" placeholder="Search learners by name or username" value="<?php echo htmlspecialchars($q); ?>">
            <button type="submit" class="btn-secondary" style="margin:0;">Search</button>
        </form>
        <form method="POST" class="stacked-form">
            <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
            <input type="hidden" name="action" value="enroll">
            <input type="hidden" name="module_id" value="<?php echo $module_id; ?>">
            <?php if ($available): ?>
                <label style="display:flex;gap:6px;align-items:center;font-weight:normal;">
                    <input type="checkbox" onclick="document.querySelectorAll('.lc').forEach(c=>c.checked=this.checked)"> Select all shown
                </label>
                <div style="max-height:260px;overflow:auto;border:1px solid #e2e8f0;border-radius:8px;padding:8px 12px;">
                    <?php foreach ($available as $l): ?>
                        <label style="display:flex;gap:8px;align-items:center;font-weight:normal;margin:4px 0;">
                            <input type="checkbox" class="lc" name="learner_ids[]" value="<?php echo (int) $l['user_id']; ?>">
                            <?php echo htmlspecialchars($l['full_name']); ?>
                            <span style="color:#888;font-size:12px;"><?php echo htmlspecialchars($l['username'] ?? ''); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-note">No unenrolled learners<?php echo $q !== '' ? ' match that search' : ''; ?>.</p>
            <?php endif; ?>
            <?php if ($groups): ?>
                <label>Or enroll a whole group</label>
                <select name="group_id">
                    <option value="0">— none —</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['group_id']; ?>"><?php echo htmlspecialchars($g['group_name']); ?> (<?php echo (int) $g['n']; ?>)</option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button type="submit">Enroll</button>
        </form>
    </div>

    <?php else: ?>
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Enroll learners</h2>
        <p class="empty-note">This course is not published, so new learners cannot be enrolled in it. Publish it first. You can still remove learners who are already enrolled below.</p>
    </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <h2>Enrolled (<?php echo count($enrolled); ?>)</h2>
        <?php if (!$enrolled): ?>
            <p class="empty-note">Nobody is enrolled in this course yet.</p>
        <?php else: ?>
        <table class="admin-table">
            <thead><tr><th>Learner</th><th>Enrolled</th><th>By</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($enrolled as $r): ?>
                <tr>
                    <td><?php echo htmlspecialchars($r['full_name']); ?></td>
                    <td><?php echo date('M j, Y', strtotime($r['enrolled_at'])); ?></td>
                    <td><?php echo $r['enrolled_by'] ? htmlspecialchars($r['by_name'] ?? 'Facilitator') : 'Self-enrolled'; ?></td>
                    <td class="action-links">
                        <form method="POST" style="margin:0;" onsubmit="return confirm('Remove this learner from the course?');">
                            <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                            <input type="hidden" name="action" value="unenroll">
                            <input type="hidden" name="module_id" value="<?php echo $module_id; ?>">
                            <input type="hidden" name="learner_id" value="<?php echo (int) $r['user_id']; ?>">
                            <button type="submit" class="delete-link" style="background:none;border:0;cursor:pointer;">Remove</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php include '_footer.php'; ?>
</body>
</html>