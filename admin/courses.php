<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/enrollment.php';
require_once '../includes/course_log.php';
require_once '../includes/course_image.php';
require_once '../includes/offline_courses.php';
require_once '../includes/course_delete.php';
require_once '../includes/course_readiness.php';

// Admins and Facilitators can both create and build courses. From this page an
// admin can add a course, open its content builder, publish / unpublish it
// (publishing runs the same completeness check as the facilitator page), and
// archive or restore it, or permanently delete it (via the Delete modal).
enrollment_ensure_schema($conn);
course_log_ensure_schema($conn);

$notice = '';
$notice_is_error = false;
$blocked_id = 0;
$blocked_issues = [];
$blocked_validation = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['archive', 'restore', 'publish', 'unpublish', 'delete'], true)) {
    if (!enroll_csrf_ok($_POST['csrf'] ?? '')) {
        $notice = 'Your session check expired. Refresh and try again.';
        $notice_is_error = true;
    } else {
        $mid = (int) ($_POST['module_id'] ?? 0);
        $act = $_POST['action'];
        $new = null;
        if ($act === 'delete') {
            // Deleting needs the explicit confirmation tick from the modal.
            if (empty($_POST['confirm_delete'])) {
                $notice = 'Please tick the confirmation box to permanently delete a course.';
                $notice_is_error = true;
            } else {
                [$deleted, $notice] = delete_course_permanently($conn, $mid);
                $notice_is_error = !$deleted;
            }
        } elseif ($act === 'archive') {
            $new = 'archived';
        } elseif ($act === 'restore' || $act === 'unpublish') {
            $new = 'draft';
        } else { // publish: the course must be complete first
            $check = course_publish_validation($conn, $mid);
            if ($check['ready']) {
                $new = 'published';
            } else {
                $blocked_id = $mid;
                log_course_event($conn, $mid, 'publish_blocked', count($check['issues']));
                $blocked_issues = $check['issues'];
                $blocked_validation = $check;
                $notice = 'This course is not ready to publish yet. Click its progress chip to see what is missing.';
                $notice_is_error = true;
            }
        }
        if ($new !== null) {
            $stmt = mysqli_prepare($conn, "UPDATE modules SET status = ? WHERE module_id = ?");
            mysqli_stmt_bind_param($stmt, "si", $new, $mid);
            mysqli_stmt_execute($stmt);
            $changed = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);
            if ($changed) {
                $messages = [
                    'archive'   => ['Archived by admin - hidden from everyone', 'Archived course', 'Course archived.'],
                    'restore'   => ['Restored by admin as a draft', 'Restored course', 'Course restored as a draft. You can publish it again when it is ready.'],
                    'unpublish' => ['Unpublished - hidden from learners', 'Unpublished course', 'Course unpublished. Learners can no longer see it.'],
                    'publish'   => ['Published - now visible to learners', 'Published course', 'Course published. It is now visible to learners.'],
                ][$act];
                log_course_event($conn, $mid, ['archive' => 'archived', 'restore' => 'restored', 'unpublish' => 'unpublished', 'publish' => 'published'][$act]);
                log_activity($conn, $messages[1], "Course #$mid");
                $notice = $messages[2];
            }
        }
    }
}

$courses = mysqli_query($conn,
    "SELECT m.module_id, m.title, m.status, m.difficulty_level, m.image_url, u.full_name AS creator,
            (SELECT COUNT(*) FROM competencies c WHERE c.module_id = m.module_id) AS skills,
            (SELECT COUNT(*) FROM enrollments e WHERE e.module_id = m.module_id) AS enrolled,
            (SELECT MAX(l.created_at) FROM course_change_log l WHERE l.module_id = m.module_id) AS last_change
       FROM modules m LEFT JOIN users u ON u.user_id = m.created_by
      ORDER BY FIELD(m.status,'published','draft','archived'), m.title")->fetch_all(MYSQLI_ASSOC);
$validations = [];
foreach ($courses as $course) {
    // Only drafts get a readiness check (published/archived courses have no progress chip).
    if ($course['status'] === 'draft') {
        $validations[(int) $course['module_id']] = course_publish_validation($conn, (int) $course['module_id']);
    }
}
$csrf = enroll_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Courses - DigiSkil Admin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
<?php include '_sidebar.php'; ?>
    <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
        <div>
            <h1 style="margin-bottom:6px;">Courses</h1>
            <p class="welcome-text">Create courses, build their content, and publish, archive, restore or delete them. Videos, PDFs, images, links, and other materials are optional.</p>
        </div>
        <a href="manage_modules.php" class="btn-secondary">+ Add Course</a>
    </div>

    <?php if ($notice): ?><div class="<?php echo $notice_is_error ? 'error-box' : 'success-box'; ?>"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>

    <div class="dashboard-panel">
        <?php if (!$courses): ?>
            <p class="empty-note">No courses have been created yet. Click "+ Add Course" above to create the first one.</p>
        <?php else: ?>
        <table class="admin-table">
            <thead><tr><th>Course</th><th>Status</th><th>Created by</th><th>Skills</th><th>Enrolled</th><th>Last change</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($courses as $c): ?>
                <tr id="course-<?php echo (int) $c['module_id']; ?>">
                    <td><?php echo htmlspecialchars($c['title']); ?> <span class="row-note"><?php echo ucfirst($c['difficulty_level']); ?></span></td>
                    <td><span class="badge badge-<?php echo $c['status']; ?>"><?php echo ucfirst($c['status']); ?></span><?php if ($c['status'] === 'draft') echo course_readiness_chip($c['module_id'], $validations[(int) $c['module_id']]); ?></td>
                    <td><?php echo htmlspecialchars($c['creator'] ?? '—'); ?></td>
                    <td><?php echo (int) $c['skills']; ?></td>
                    <td><?php echo (int) $c['enrolled']; ?></td>
                    <td><?php echo $c['last_change'] ? date('M j, Y', strtotime($c['last_change'])) : '—'; ?></td>
                    <td class="action-links">
                        <a href="manage_modules.php?edit=<?php echo (int) $c['module_id']; ?>" style="margin-right:12px;">Edit</a>
                        <a href="manage_competencies.php?module_id=<?php echo (int) $c['module_id']; ?>" style="margin-right:12px;">Build content</a>
                        <a href="course_activity.php?module_id=<?php echo (int) $c['module_id']; ?>" style="margin-right:12px;">Activity history</a>
                        <a href="enrollments.php?module_id=<?php echo (int) $c['module_id']; ?>" style="margin-right:12px;">Enroll learners</a>
                        <?php if ($c['status'] === 'draft'): ?>
                            <?php if ($validations[(int) $c['module_id']]['ready']): ?>
                            <form method="POST" style="display:inline;margin:0 12px 0 0;" onsubmit="return confirm('Publish this course? Learners will be able to see it.');">
                                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="module_id" value="<?php echo (int) $c['module_id']; ?>">
                                <input type="hidden" name="action" value="publish">
                                <button type="submit" style="background:none;border:0;cursor:pointer;color:#1264a3;">Publish</button>
                            </form>
                            <?php else: // not ready: show the checklist instead of a doomed publish attempt ?>
                            <button type="button" data-rd-open="rd-<?php echo (int) $c['module_id']; ?>" style="background:none;border:0;cursor:pointer;color:#1264a3;margin:0 12px 0 0;">Publish</button>
                            <?php endif; ?>
                        <?php elseif ($c['status'] === 'published'): ?>
                            <form method="POST" style="display:inline;margin:0 12px 0 0;" onsubmit="return confirm('Unpublish this course? It will be hidden from learners.');">
                                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="module_id" value="<?php echo (int) $c['module_id']; ?>">
                                <input type="hidden" name="action" value="unpublish">
                                <button type="submit" style="background:none;border:0;cursor:pointer;color:#1264a3;">Unpublish</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($c['status'] === 'archived'): ?>
                            <form method="POST" style="display:inline;margin:0 12px 0 0;" onsubmit="return confirm('Restore this course as a draft?');">
                                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                                <input type="hidden" name="module_id" value="<?php echo (int) $c['module_id']; ?>">
                                <input type="hidden" name="action" value="restore">
                                <button type="submit" style="background:none;border:0;cursor:pointer;color:#1264a3;">Restore</button>
                            </form>
                        <?php endif; ?>
                        <button type="button" class="js-course-remove" style="background:none;border:0;cursor:pointer;color:#dc2626;"
                                data-id="<?php echo (int) $c['module_id']; ?>"
                                data-title="<?php echo htmlspecialchars($c['title'], ENT_QUOTES); ?>"
                                data-status="<?php echo htmlspecialchars($c['status']); ?>"
                                data-enrolled="<?php echo (int) $c['enrolled']; ?>"
                                data-skills="<?php echo (int) $c['skills']; ?>">Delete</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Course readiness modals (one per draft course) -->
    <?php foreach ($courses as $c): if ($c['status'] !== 'draft') continue;
        $mid = (int) $c['module_id'];
        $publishBtn = '<form method="POST" style="display:inline;margin:0;" onsubmit="return confirm(\'Publish this course? Learners will be able to see it.\');">'
            . '<input type="hidden" name="csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="module_id" value="' . $mid . '">'
            . '<input type="hidden" name="action" value="publish">'
            . '<button type="submit" class="btn-fix-all btn-publish-ok">Publish course</button></form>';
        echo course_readiness_modal($mid, $c['title'], $validations[$mid], $publishBtn);
    endforeach; ?>

    <!-- Delete / Archive modal -->
    <div class="course-modal-overlay" id="removeOverlay" role="dialog" aria-modal="true" aria-labelledby="removeTitle">
        <div class="course-modal" style="max-width:520px;">
            <button type="button" class="course-modal-close" id="removeClose" aria-label="Close">&times;</button>
            <h2 class="course-modal-title" id="removeTitle">Remove course</h2>
            <form method="POST" id="removeForm">
                <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                <input type="hidden" name="module_id" id="removeId" value="">
                <p style="margin:0 0 14px;">What do you want to do with <strong id="removeName"></strong>?</p>

                <label class="remove-choice" id="choiceArchive">
                    <input type="radio" name="action" value="archive" checked>
                    <span><strong>Archive it</strong><br>
                    <small>Hidden from everyone, but nothing is lost. You can restore it later.</small></span>
                </label>
                <label class="remove-choice remove-choice-danger" id="choiceDelete">
                    <input type="radio" name="action" value="delete">
                    <span><strong>Delete permanently</strong><br>
                    <small>Removes the course and all of its skills, lessons, quizzes, uploaded files, enrollments, progress and certificates. This cannot be undone.</small></span>
                </label>

                <div id="deleteConfirm" style="display:none;margin-top:12px;">
                    <p id="deleteImpact" class="row-note" style="margin:0 0 8px;"></p>
                    <label style="display:flex;gap:8px;align-items:flex-start;cursor:pointer;">
                        <input type="checkbox" name="confirm_delete" value="1" id="confirmBox" style="margin-top:3px;">
                        <span>I understand this course will be deleted forever.</span>
                    </label>
                </div>

                <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:20px;">
                    <button type="button" class="btn-secondary" id="removeCancel">Cancel</button>
                    <button type="submit" class="btn-secondary" id="removeSubmit">Archive course</button>
                </div>
            </form>
        </div>
    </div>
    <style>
        .remove-choice { display:flex; gap:10px; align-items:flex-start; padding:12px 14px; margin-bottom:10px;
            border:1px solid #e2e8f0; border-radius:8px; cursor:pointer; }
        .remove-choice:has(input:checked) { border-color:#1264a3; background:#f0f7ff; }
        .remove-choice-danger:has(input:checked) { border-color:#dc2626; background:#fef2f2; }
        .remove-choice input { margin-top:4px; }
        .remove-choice.is-disabled { opacity:.5; cursor:not-allowed; }
        #removeSubmit.is-danger { background:#dc2626; border-color:#dc2626; color:#fff; }
        #removeSubmit:disabled { opacity:.5; cursor:not-allowed; }
    </style>
    <script>
    (function () {
        var overlay = document.getElementById('removeOverlay');
        var form = document.getElementById('removeForm');
        var radios = form.querySelectorAll('input[name="action"]');
        var archiveRadio = radios[0], deleteRadio = radios[1];
        var confirmWrap = document.getElementById('deleteConfirm');
        var confirmBox = document.getElementById('confirmBox');
        var submit = document.getElementById('removeSubmit');

        function refresh() {
            var del = deleteRadio.checked;
            confirmWrap.style.display = del ? 'block' : 'none';
            submit.textContent = del ? 'Delete permanently' : 'Archive course';
            submit.classList.toggle('is-danger', del);
            submit.disabled = del && !confirmBox.checked;
        }
        function close() { overlay.classList.remove('active'); }

        document.querySelectorAll('.js-course-remove').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var archived = btn.dataset.status === 'archived';
                document.getElementById('removeId').value = btn.dataset.id;
                document.getElementById('removeName').textContent = btn.dataset.title;
                document.getElementById('removeTitle').textContent = archived ? 'Delete course' : 'Archive or delete course';
                // An archived course can't be archived again - only deleted.
                document.getElementById('choiceArchive').style.display = archived ? 'none' : 'flex';
                archiveRadio.checked = !archived;
                deleteRadio.checked = archived;
                confirmBox.checked = false;
                document.getElementById('deleteImpact').textContent =
                    btn.dataset.skills + ' skill(s) and ' + btn.dataset.enrolled + ' enrolled learner(s) will be affected.';
                refresh();
                overlay.classList.add('active');
            });
        });
        radios.forEach(function (r) { r.addEventListener('change', refresh); });
        confirmBox.addEventListener('change', refresh);
        document.getElementById('removeClose').addEventListener('click', close);
        document.getElementById('removeCancel').addEventListener('click', close);
        overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    })();
    </script>
<?php course_readiness_script($blocked_id); ?>
<?php include '_footer.php'; ?>
</body>
</html>