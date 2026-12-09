<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_log.php';
require_once '../includes/course_image.php';
require_once '../includes/enrollment.php';
require_once '../includes/offline_courses.php';
require_once '../includes/course_delete.php';
require_once '../includes/course_readiness.php';

// ---------- HANDLE PUBLISH / UNPUBLISH ----------
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $module_id = (int) $_GET['id'];

    $result = mysqli_query($conn, "SELECT status FROM modules WHERE module_id = $module_id");
    $row = mysqli_fetch_assoc($result);

    if ($row) {
        if ($row['status'] === 'published') {
            $new_status = 'draft';
        } else {
            // Publishing requirements: the course must be complete (lessons, local videos,
            // quizzes, materials). Nothing incomplete can reach "Published".
            $publish_check = course_publish_requirements($conn, $module_id);
            if (!$publish_check['ready']) {
                log_course_event($conn, $module_id, 'publish_blocked', count($publish_check['issues']));
                redirect_to('courses.php?incomplete=' . $module_id . '#course-' . $module_id);
            }
            $new_status = 'published';
        }
        $stmt = mysqli_prepare($conn, "UPDATE modules SET status = ? WHERE module_id = ?");
        mysqli_stmt_bind_param($stmt, "si", $new_status, $module_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        log_course_event($conn, $module_id, $new_status === 'published' ? 'published' : 'unpublished');
    }
    redirect_to('courses.php?status_updated=' . $module_id . '#course-' . $module_id);
}

// ---------- HANDLE ARCHIVE / RESTORE / DELETE (from the Delete modal) ----------
$remove_notice = '';
$remove_error = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['archive', 'restore', 'delete'], true)) {
    enrollment_ensure_schema($conn);
    course_log_ensure_schema($conn);
    if (!enroll_csrf_ok($_POST['csrf'] ?? '')) {
        $remove_notice = 'Your session check expired. Refresh and try again.';
        $remove_error = true;
    } else {
        $module_id = (int) ($_POST['module_id'] ?? 0);
        $act = $_POST['action'];
        if ($act === 'delete') {
            if (empty($_POST['confirm_delete'])) {
                $remove_notice = 'Please tick the confirmation box to permanently delete a course.';
                $remove_error = true;
            } else {
                [$deleted, $remove_notice] = delete_course_permanently($conn, $module_id);
                $remove_error = !$deleted;
            }
        } else {
            $new = $act === 'archive' ? 'archived' : 'draft';
            $stmt = mysqli_prepare($conn, "UPDATE modules SET status = ? WHERE module_id = ?");
            mysqli_stmt_bind_param($stmt, "si", $new, $module_id);
            mysqli_stmt_execute($stmt);
            $changed = mysqli_stmt_affected_rows($stmt) > 0;
            mysqli_stmt_close($stmt);
            if ($changed) {
                log_course_event($conn, $module_id, $act === 'archive' ? 'archived' : 'restored');
                log_activity($conn, $act === 'archive' ? 'Archived course' : 'Restored course', "Course #$module_id");
                $remove_notice = $act === 'archive' ? 'Course archived.' : 'Course restored as a draft. You can publish it again when it is ready.';
            }
        }
    }
}

// ---------- FETCH ALL COURSES + THEIR COMPETENCIES ----------
// Merged view: course-level info (status, actions) plus the per-competency
// content breakdown that used to live on its own "Course Content" page.
// Supports an optional ?q= search so this stays usable as the course list grows.
$created_course_id = isset($_GET['created']) ? (int) $_GET['created'] : 0;
$incomplete_course_id = isset($_GET['incomplete']) ? (int) $_GET['incomplete'] : 0;
$status_updated_id = isset($_GET['status_updated']) ? (int) $_GET['status_updated'] : 0;
$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $like = "%$q%";
    $stmt = mysqli_prepare($conn,
        "SELECT m.module_id, m.title AS module_title, m.difficulty_level, m.status,
                c.competency_id, c.title AS competency_title, c.display_order,
                (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count,
                (SELECT COUNT(*) FROM assessment_questions aq JOIN assessments a ON a.assessment_id = aq.assessment_id WHERE a.competency_id = c.competency_id) AS question_count
         FROM modules m
         LEFT JOIN competencies c ON c.module_id = m.module_id
         WHERE m.title LIKE ?
         ORDER BY m.display_order ASC, m.created_at DESC, c.display_order ASC"
    );
    mysqli_stmt_bind_param($stmt, "s", $like);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
} else {
    $rows = mysqli_query($conn,
        "SELECT m.module_id, m.title AS module_title, m.difficulty_level, m.status,
                c.competency_id, c.title AS competency_title, c.display_order,
                (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count,
                (SELECT COUNT(*) FROM assessment_questions aq JOIN assessments a ON a.assessment_id = aq.assessment_id WHERE a.competency_id = c.competency_id) AS question_count
         FROM modules m
         LEFT JOIN competencies c ON c.module_id = m.module_id
         ORDER BY m.display_order ASC, m.created_at DESC, c.display_order ASC"
    )->fetch_all(MYSQLI_ASSOC);
}

enrollment_ensure_schema($conn);
$enrolled_counts = [];
$ec = mysqli_query($conn, "SELECT module_id, COUNT(*) AS n FROM enrollments GROUP BY module_id");
if ($ec) foreach (mysqli_fetch_all($ec, MYSQLI_ASSOC) as $r) $enrolled_counts[(int) $r['module_id']] = (int) $r['n'];
$csrf = enroll_csrf_token();

$courses = [];
foreach ($rows as $row) {
    $mid = $row['module_id'];
    if (!isset($courses[$mid])) {
        $courses[$mid] = [
            'title' => $row['module_title'],
            'difficulty_level' => $row['difficulty_level'],
            'status' => $row['status'],
            'competencies' => [],
            'incomplete_competency_count' => 0,
        ];
    }
    if ($row['competency_id']) {
        $courses[$mid]['competencies'][] = $row;
        if ((int) $row['lesson_count'] < 1 || (int) $row['question_count'] < 1) {
            $courses[$mid]['incomplete_competency_count']++;
        }
    }
}
foreach ($courses as $mid_key => &$course) {
    if ($course['status'] === 'draft') {
        // Structured check (percentage + per-issue fix links) for the readiness modal.
        $check = course_publish_validation($conn, (int) $mid_key);
        $course['validation'] = $check;
    } else {
        $check = course_publish_requirements($conn, (int) $mid_key);
    }
    $course['ready_for_publish'] = $check['ready'];
    $course['publish_issues'] = $check['issues'];
}
unset($course);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>All Courses - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
<style>
.admin-layout .dashboard-panel.course-list{padding:0 22px;}
.course-row{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:18px 0;}
.course-row + .course-row{border-top:1px solid #e2e8f0;}
.course-row-main{min-width:0;flex:1 1 360px;}
.course-row-title{display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:16px;font-weight:700;color:#0f172a;}
.course-row-stats{margin:6px 0 0;color:#64748b;font-size:14px;}
.course-row-stats strong{color:#0f172a;}
.course-row-actions{display:flex;align-items:center;gap:14px;flex-shrink:0;}
.course-open-btn{display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#0f172a;font-weight:600;font-size:14px;cursor:pointer;}
.course-open-btn:hover{background:#f1f5f9;border-color:#94a3b8;}

.cm-overlay{display:none;position:fixed;inset:0;z-index:300;background:rgba(15,23,42,.5);align-items:center;justify-content:center;padding:24px;}
.cm-overlay.open{display:flex;}
.cm-modal{background:#fff;border-radius:12px;width:100%;max-width:680px;max-height:84vh;display:flex;flex-direction:column;box-shadow:0 20px 48px rgba(15,23,42,.28);overflow:hidden;}
.cm-header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:18px 22px;border-bottom:1px solid #e2e8f0;}
.cm-header h3{margin:0;font-size:17px;color:#0f172a;line-height:1.35;}
.cm-header p{margin:4px 0 0;font-size:13px;color:#64748b;}
.cm-close{flex-shrink:0;width:32px;height:32px;border:0;border-radius:6px;background:#f1f5f9;color:#475569;font-size:20px;line-height:1;cursor:pointer;}
.cm-close:hover{background:#e2e8f0;color:#0f172a;}
.cm-body{overflow-y:auto;padding:6px 22px;}
.cm-skill{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;}
.cm-skill + .cm-skill{border-top:1px solid #eef2f7;}
.cm-skill-info{min-width:0;}
.cm-skill-title{font-size:14.5px;font-weight:600;color:#0f172a;line-height:1.4;}
.cm-skill-meta{display:flex;gap:12px;margin-top:4px;font-size:12.5px;color:#64748b;}
.cm-skill-meta .warn{color:#b45309;font-weight:600;}
.cm-skill-actions{display:flex;gap:8px;flex-shrink:0;}
.cm-link{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;color:#1264a3;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer;}
.cm-link:hover{background:#f1f5f9;}
.cm-link.danger{color:#dc2626;border-color:#fecaca;}
.cm-link.danger:hover{background:#fef2f2;}
.cm-empty{margin:18px 0;color:#64748b;font-size:14px;text-align:center;}
.cm-footer{padding:14px 22px;background:#f8fafc;border-top:1px solid #e2e8f0;}
@media (max-width:560px){.cm-skill{flex-direction:column;align-items:flex-start;}}
</style>
<script>
document.addEventListener('click', function (e) {
    var opener = e.target.closest('[data-modal]');
    if (opener) {
        var m = document.getElementById(opener.dataset.modal);
        if (m) { m.classList.add('open'); document.body.style.overflow = 'hidden'; }
        return;
    }
    var ov = e.target.closest('.cm-overlay');
    if (ov && (e.target === ov || e.target.closest('.cm-close'))) { ov.classList.remove('open'); document.body.style.overflow = ''; }
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        var o = document.querySelector('.cm-overlay.open');
        if (o) { o.classList.remove('open'); document.body.style.overflow = ''; }
    }
});
</script>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div style="display:flex; align-items:center; justify-content:space-between;">
        <div>
            <h1 style="margin-bottom:6px;">All Courses</h1>
            <p class="welcome-text">Browse every course, and manage its competencies, lessons, materials &amp; quizzes.</p>
        </div>
        <a href="manage_modules.php" class="btn-secondary">+ Add Course</a>
    </div>
    <?php if ($remove_notice): ?><div class="<?php echo $remove_error ? 'error-box' : 'success-box'; ?>"><?php echo htmlspecialchars($remove_notice); ?></div><?php endif; ?>
    <?php if ($created_course_id > 0): ?>
        <div class="success-box">Course created successfully. It is listed below; add competencies to start building its content.</div>
    <?php endif; ?>
    <?php if ($incomplete_course_id > 0): ?>
        <?php $blocked = course_publish_requirements($conn, $incomplete_course_id); ?>
        <?php if ($blocked['ready']): ?>
            <div class="success-box">This course now meets every publishing requirement. Click the publish (eye) button again to publish it.</div>
        <?php endif; // not ready: its readiness modal opens automatically below ?>
    <?php elseif ($status_updated_id > 0): ?>
        <div class="success-box">Course status updated.</div>
    <?php endif; ?>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Search Courses</h2>
        <form method="GET" action="courses.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
            <div style="flex:1; min-width:240px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Search by course title"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <button type="submit">Search</button>
            <?php if ($q !== ''): ?>
                <a href="courses.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (count($courses) === 0): ?>
        <div class="dashboard-panel">
            <?php if ($q !== ''): ?>
                <p class="empty-note">No courses match "<?php echo htmlspecialchars($q); ?>".</p>
            <?php else: ?>
                <p class="empty-note">No courses created yet. Click "+ Add Course" above to add your first one.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="dashboard-panel course-list">
        <?php foreach ($courses as $mid => $course):
            $is_empty_but_published = $course['status'] === 'published' && count($course['competencies']) === 0;
            $is_course_ready = $course['ready_for_publish'];
        ?>
        <div id="course-<?php echo (int) $mid; ?>" class="course-row">
            <div class="course-row-main">
                <div class="course-row-title">
                    <?php echo htmlspecialchars($course['title']); ?>
                    <span class="badge"><?php echo ucfirst($course['difficulty_level']); ?></span>
                    <span class="badge <?php echo $is_empty_but_published ? 'badge-warning' : 'badge-' . $course['status']; ?>">
                        <?php echo $is_empty_but_published ? 'Empty' : ucfirst($course['status']); ?>
                    </span>
                    <?php if ($course['status'] === 'draft'): // readiness only matters before publishing ?>
                        <?php echo course_readiness_chip($mid, $course['validation']); ?>
                    <?php endif; ?>
                </div>
                <?php
                    $n_skills = count($course['competencies']);
                    $n_lessons = $n_questions = 0;
                    foreach ($course['competencies'] as $cc) { $n_lessons += (int) $cc['lesson_count']; $n_questions += (int) $cc['question_count']; }
                ?>
            </div>

            <div class="course-row-actions">
                <button type="button" class="course-open-btn" data-modal="skills-<?php echo (int) $mid; ?>">
                    <i class="fa-solid fa-list-check"></i> View skills
                </button>
                <div class="icon-actions">
                    <a class="icon-btn" title="Activity history"
                       href="course_activity.php?module_id=<?php echo $mid; ?>">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </a>
                    <a class="icon-btn" title="Edit course details"
                       href="manage_modules.php?edit=<?php echo $mid; ?>">
                        <i class="fa-solid fa-pen"></i>
                    </a>
                    <a class="icon-btn" title="Add or edit competencies"
                       href="manage_competencies.php?module_id=<?php echo $mid; ?>">
                        <i class="fa-solid fa-layer-group"></i>
                    </a>
                    <a class="icon-btn" title="Enroll learners in this course"
                       href="enrollments.php?module_id=<?php echo $mid; ?>">
                        <i class="fa-solid fa-user-plus"></i>
                    </a>
                    <?php if ($course['status'] === 'draft' && !$is_course_ready): ?>
                    <button type="button" class="icon-btn" title="Complete the course content before publishing" style="cursor:pointer;" data-rd-open="rd-<?php echo (int) $mid; ?>">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                    <?php elseif ($course['status'] !== 'archived'): ?>
                    <a class="icon-btn" title="<?php echo $course['status'] === 'published' ? 'Unpublish (hide from learners)' : ($is_course_ready ? 'Publish course' : 'Complete the course content before publishing'); ?>"
                       href="courses.php?toggle_status=1&id=<?php echo $mid; ?>">
                        <i class="fa-solid <?php echo $course['status'] === 'published' ? 'fa-eye-slash' : 'fa-eye'; ?>"></i>
                    </a>
                    <?php else: ?>
                    <form method="POST" style="display:inline;margin:0;" onsubmit="return confirm('Restore this course as a draft?');">
                        <input type="hidden" name="csrf" value="<?php echo $csrf; ?>">
                        <input type="hidden" name="module_id" value="<?php echo (int) $mid; ?>">
                        <input type="hidden" name="action" value="restore">
                        <button type="submit" class="icon-btn" title="Restore course as a draft" style="cursor:pointer;"><i class="fa-solid fa-rotate-left"></i></button>
                    </form>
                    <?php endif; ?>
                    <span class="divider"></span>
                    <button type="button" class="icon-btn danger js-course-remove" title="Archive or delete course" style="cursor:pointer;"
                            data-id="<?php echo (int) $mid; ?>"
                            data-title="<?php echo htmlspecialchars($course['title'], ENT_QUOTES); ?>"
                            data-status="<?php echo htmlspecialchars($course['status']); ?>"
                            data-enrolled="<?php echo (int) ($enrolled_counts[$mid] ?? 0); ?>"
                            data-skills="<?php echo count($course['competencies']); ?>">
                        <i class="fa-solid fa-trash"></i>
                    </button>
                </div>
            </div>

            <?php if (true): ?>
                <div class="cm-overlay" id="skills-<?php echo (int) $mid; ?>" role="dialog" aria-modal="true" aria-label="Skills in <?php echo htmlspecialchars($course['title']); ?>">
                    <div class="cm-modal">
                        <div class="cm-header">
                            <div>
                                <h3><?php echo htmlspecialchars($course['title']); ?></h3>
                                <p><?php echo $n_skills; ?> skill<?php echo $n_skills === 1 ? '' : 's'; ?> &middot; manage each skill's lessons and quiz</p>
                            </div>
                            <button type="button" class="cm-close" aria-label="Close">&times;</button>
                        </div>
                        <div class="cm-body">
                            <?php if ($course['status'] === 'published' && !empty($course['publish_issues'])): ?>
                                <div class="error-box" style="margin:0 0 14px;">
                                    <strong>This published course is missing:</strong>
                                    <ul style="margin:6px 0 0 18px;max-height:200px;overflow:auto;">
                                        <?php foreach ($course['publish_issues'] as $issue): ?><li><?php echo htmlspecialchars($issue); ?></li><?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            <?php if ($n_skills === 0): ?>
                                <p class="cm-empty">No skills added yet. Use "Add or edit skills" below to start building this course.</p>
                            <?php endif; ?>
                            <?php foreach ($course['competencies'] as $comp): ?>
                                <div class="cm-skill">
                                    <div class="cm-skill-info">
                                        <div class="cm-skill-title"><?php echo htmlspecialchars($comp['competency_title']); ?></div>
                                        <div class="cm-skill-meta">
                                            <span class="<?php echo (int) $comp['lesson_count'] === 0 ? 'warn' : ''; ?>"><?php echo (int) $comp['lesson_count']; ?> lesson<?php echo (int) $comp['lesson_count'] === 1 ? '' : 's'; ?></span>
                                            <span class="<?php echo (int) $comp['question_count'] === 0 ? 'warn' : ''; ?>"><?php echo (int) $comp['question_count']; ?> quiz question<?php echo (int) $comp['question_count'] === 1 ? '' : 's'; ?></span>
                                        </div>
                                    </div>
                                    <div class="cm-skill-actions">
                                        <a class="cm-link" href="manage_lessons.php?competency_id=<?php echo $comp['competency_id']; ?>">Lessons</a>
                                        <a class="cm-link" href="manage_quizzes.php?competency_id=<?php echo $comp['competency_id']; ?>">Quiz</a>
                                        <a class="cm-link danger" href="manage_competencies.php?module_id=<?php echo $mid; ?>&delete=1&id=<?php echo $comp['competency_id']; ?>"
                                           onclick="return confirm('Delete this skill/competency? This will also delete its lessons and quiz.');">Delete</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="cm-footer">
                            <a class="cm-link" href="manage_competencies.php?module_id=<?php echo $mid; ?>"><i class="fa-solid fa-plus"></i> Add or edit skills</a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Course readiness modals (one per draft course) -->
    <?php foreach ($courses as $mid => $course): if ($course['status'] !== 'draft') continue;
        $publishLink = '<a class="btn-fix-all btn-publish-ok" href="courses.php?toggle_status=1&amp;id=' . (int) $mid . '" onclick="return confirm(\'Publish this course? Learners will be able to see it.\');">Publish course</a>';
        echo course_readiness_modal($mid, $course['title'], $course['validation'], $publishLink);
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
<?php course_readiness_script($incomplete_course_id); ?>
<?php include '_footer.php'; ?>
</body>
</html>