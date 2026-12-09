<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';
require_once '../includes/functions.php';
require_once '../includes/course_log.php';

course_log_ensure_schema($conn);

$tab = $_GET['tab'] ?? 'lessons';
if (!in_array($tab, ['lessons', 'quizzes', 'logs'], true)) $tab = 'lessons';
$filter_module = (int) ($_GET['module_id'] ?? 0);

// ---------- Lessons / Quizzes: every non-archived course with its skills ----------
$courses = [];
if ($tab !== 'logs') {
    $rows = mysqli_query($conn,
        "SELECT m.module_id, m.title AS module_title, m.difficulty_level, m.status,
                c.competency_id, c.title AS competency_title,
                (SELECT COUNT(*) FROM lessons l WHERE l.competency_id = c.competency_id) AS lesson_count,
                (SELECT COUNT(*) FROM assessment_questions aq JOIN assessments a ON a.assessment_id = aq.assessment_id
                  WHERE a.competency_id = c.competency_id) AS question_count
           FROM modules m LEFT JOIN competencies c ON c.module_id = m.module_id
          WHERE m.status <> 'archived'
          ORDER BY m.display_order ASC, m.created_at DESC, c.display_order ASC, c.competency_id ASC")->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $r) {
        $mid = $r['module_id'];
        if (!isset($courses[$mid])) $courses[$mid] = ['title' => $r['module_title'], 'status' => $r['status'], 'level' => $r['difficulty_level'], 'skills' => []];
        if ($r['competency_id']) $courses[$mid]['skills'][] = $r;
    }
}

// ---------- Logs: what every facilitator changed, newest first ----------
$logs = [];
$log_courses = [];
$page = max(1, (int) ($_GET['page'] ?? 1));
$per = 40;
$total_logs = 0;
if ($tab === 'logs') {
    $log_courses = mysqli_query($conn,
        "SELECT module_id, MAX(course_title) AS title FROM course_change_log WHERE module_id IS NOT NULL GROUP BY module_id ORDER BY title")->fetch_all(MYSQLI_ASSOC);
    $where = $filter_module > 0 ? "WHERE module_id = $filter_module" : '';
    $total_logs = (int) mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM course_change_log $where"))['n'];
    $offset = ($page - 1) * $per;
    $logs = mysqli_query($conn, "SELECT * FROM course_change_log $where ORDER BY created_at DESC, log_id DESC LIMIT $per OFFSET $offset")->fetch_all(MYSQLI_ASSOC);
}
$pages = max(1, (int) ceil($total_logs / $per));
$me = (int) $_SESSION['user_id'];
$verbs = ['added' => 'added', 'edited' => 'edited', 'removed' => 'removed', 'moved' => 'moved', 'imported' => 'imported'];
$badge = ['added' => 'badge-published', 'imported' => 'badge-published', 'edited' => 'badge-draft', 'moved' => 'badge-draft', 'removed' => 'badge-suspended'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Course Content - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .cc-tabs{display:flex;gap:6px;border-bottom:2px solid #e2e8f0;margin-bottom:22px;flex-wrap:wrap;}
        .cc-tabs a{padding:10px 18px;text-decoration:none;color:#475569;font-weight:600;border-bottom:3px solid transparent;margin-bottom:-2px;}
        .cc-tabs a.on{color:#1264a3;border-color:#1264a3;}
        .cc-course-row { width:100%; display:flex; align-items:center; justify-content:space-between; gap:16px; padding:13px 14px; border:1px solid #e2e8f0; border-radius:8px; background:#fff; color:#0f172a; text-align:left; cursor:pointer; font:inherit; }
        .cc-course-row:hover, .cc-course-row:focus-visible { border-color:#7dd3fc; background:#f8fcff; outline:none; }
        .cc-modal { display:none; position:fixed; inset:0; z-index:1200; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.52); }
        .cc-modal.open { display:flex; }
        .cc-dialog { width:min(78vw,1120px); max-height:86vh; display:flex; flex-direction:column; overflow:hidden; background:#fff; border:1px solid #dbeafe; border-radius:10px; box-shadow:0 18px 45px rgba(15,23,42,.22); }
        .cc-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; padding:18px 22px 14px; border-bottom:1px solid #e2e8f0; }
        .cc-modal-head h3 { margin:0; color:#0f172a; font-size:18px; }
        .cc-modal-head p { margin:5px 0 0; color:#64748b; font-size:13px; }
        .cc-close { width:32px; height:32px; border:0; border-radius:6px; background:#f1f5f9; color:#475569; font-size:20px; line-height:1; cursor:pointer; }
        .cc-modal-body { overflow:auto; padding:18px 22px 22px; }
        .cc-modal .admin-table { width:100%; margin:0; }
        .cc-modal .admin-table th, .cc-modal .admin-table td { padding:13px 14px; }
        @media (max-width:800px) { .cc-dialog { width:min(96vw,760px); } }
        @media (max-width:600px) { .cc-course-row { align-items:flex-start; flex-direction:column; } }
    </style>
</head>
<body>
<?php include '_sidebar.php'; ?>

    <h1>Course Content</h1>
    <p class="welcome-text">Lessons, quizzes and the change log for every course, in one place.</p>

    <nav class="cc-tabs">
        <a href="?tab=lessons" class="<?php echo $tab === 'lessons' ? 'on' : ''; ?>"><i class="fa-solid fa-layer-group"></i> Lessons</a>
        <a href="?tab=quizzes" class="<?php echo $tab === 'quizzes' ? 'on' : ''; ?>"><i class="fa-solid fa-circle-question"></i> Quizzes</a>
        <a href="?tab=logs" class="<?php echo $tab === 'logs' ? 'on' : ''; ?>"><i class="fa-solid fa-clock-rotate-left"></i> Logs</a>
    </nav>

<?php if ($tab === 'logs'): ?>
    <div class="dashboard-panel">
        <form method="GET" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:14px;">
            <input type="hidden" name="tab" value="logs">
            <label for="lf" style="margin:0;">Course</label>
            <select id="lf" name="module_id" onchange="this.form.submit()">
                <option value="0">All courses</option>
                <?php foreach ($log_courses as $c): ?>
                    <option value="<?php echo (int) $c['module_id']; ?>" <?php echo $filter_module === (int) $c['module_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['title'] ?? 'Deleted course'); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php if (!$logs): ?>
            <p class="empty-note">No changes recorded yet. Edits made from now on will show up here for every facilitator.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead><tr><th>When</th><th>Who</th><th>Change</th><th>Course</th><th>Details</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?php echo date('M j, Y g:i A', strtotime($l['created_at'])); ?></td>
                        <td><?php echo (int) $l['user_id'] === $me ? 'You' : htmlspecialchars($l['user_name']); ?></td>
                        <td>
                            <span class="badge <?php echo $badge[$l['action']] ?? 'badge-draft'; ?>"><?php echo htmlspecialchars($l['action']); ?></span>
                            <?php echo htmlspecialchars($l['item_type']); ?>
                            <?php if ($l['item_title'] !== null && $l['item_title'] !== ''): ?><strong>&ldquo;<?php echo htmlspecialchars($l['item_title']); ?>&rdquo;</strong><?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($l['course_title'] ?? '—'); ?></td>
                        <td class="row-note"><?php echo htmlspecialchars($l['details'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($pages > 1): ?>
                <p style="margin-top:14px;">
                    <?php if ($page > 1): ?><a href="?tab=logs&module_id=<?php echo $filter_module; ?>&page=<?php echo $page - 1; ?>">&larr; Newer</a><?php endif; ?>
                    Page <?php echo $page; ?> of <?php echo $pages; ?>
                    <?php if ($page < $pages): ?><a href="?tab=logs&module_id=<?php echo $filter_module; ?>&page=<?php echo $page + 1; ?>">Older &rarr;</a><?php endif; ?>
                </p>
            <?php endif; ?>
        <?php endif; ?>
    </div>

<?php else: ?>
    <?php
    // What the page counts on this tab: lessons, or quiz questions.
    $is_lessons = ($tab === 'lessons');
    $count_key  = $is_lessons ? 'lesson_count' : 'question_count';
    $unit_one   = $is_lessons ? 'lesson' : 'quiz question';
    $unit_many  = $is_lessons ? 'lessons' : 'quiz questions';

    // Summary for each course row + the data the popup needs.
    $modal_data = [];
    foreach ($courses as $mid => $course) {
        $skill_total = count($course['skills']);
        $item_total = 0;
        $skills_out = [];
        foreach ($course['skills'] as $sk) {
            $n = (int) $sk[$count_key];
            $item_total += $n;
            $skills_out[] = [
                'competency_id' => (int) $sk['competency_id'],
                'title' => $sk['competency_title'],
                'count' => $n,
                'lessons' => (int) $sk['lesson_count'],
            ];
        }
        $courses[$mid]['skill_total'] = $skill_total;
        $courses[$mid]['item_total'] = $item_total;
        $modal_data[$mid] = [
            'title' => $course['title'],
            'status' => $course['status'],
            'skills' => $skills_out,
            'item_total' => $item_total,
        ];
    }
    ?>
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
            <h2 style="margin:0;"><?php echo $is_lessons ? 'Lessons by Course' : 'Quizzes by Course'; ?></h2>
            <?php if ($courses): ?>
                <input type="text" id="ccCourseSearch" onkeyup="filterCcCourses()" class="panel-search-input" placeholder="Search course&hellip;">
            <?php endif; ?>
        </div>
        <?php if (!$courses): ?>
            <p class="empty-note">No courses yet. <a href="manage_modules.php">Create one</a> to start adding lessons and quizzes.</p>
        <?php else: ?>
            <div id="ccCourseList" style="display:grid;gap:8px;">
                <?php foreach ($courses as $mid => $course): ?>
                <div class="cc-course-item" data-course-title="<?php echo htmlspecialchars(strtolower($course['title'])); ?>">
                    <button type="button" class="cc-course-row" data-course-key="<?php echo (int) $mid; ?>" aria-haspopup="dialog">
                        <span style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                            <strong><?php echo htmlspecialchars($course['title']); ?></strong>
                            <span class="badge badge-<?php echo $course['status'] === 'published' ? 'published' : 'draft'; ?>"><?php echo ucfirst($course['status']); ?></span>
                        </span>
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
            <p id="ccCourseEmpty" class="empty-note" style="display:none;">No courses match your search.</p>
        <?php endif; ?>
    </div>

    <div class="cc-modal" id="ccModal" role="dialog" aria-modal="true" aria-labelledby="ccModalTitle" hidden>
        <div class="cc-dialog">
            <div class="cc-modal-head">
                <div><h3 id="ccModalTitle"></h3><p id="ccModalSummary"></p></div>
                <button type="button" class="cc-close" id="ccModalClose" aria-label="Close">&times;</button>
            </div>
            <div class="cc-modal-body">
                <table class="admin-table">
                    <thead><tr><th>Skill</th><th><?php echo $is_lessons ? 'Lessons' : 'Quiz questions'; ?></th><th>Actions</th></tr></thead>
                    <tbody id="ccModalRows"></tbody>
                </table>
                <p id="ccModalEmpty" class="empty-note" style="display:none;">No skills yet. <a id="ccModalAddSkills" href="#">Add skills</a> first.</p>
            </div>
        </div>
    </div>

    <script>
        const ccData = <?php echo json_encode($modal_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const ccIsLessons = <?php echo $is_lessons ? 'true' : 'false'; ?>;
        const ccUnitOne = <?php echo json_encode($unit_one); ?>;
        const ccUnitMany = <?php echo json_encode($unit_many); ?>;
        const ccManagePage = ccIsLessons ? 'manage_lessons.php' : 'manage_quizzes.php';
        const ccManageLabel = ccIsLessons ? 'Manage lessons' : 'Manage quiz / import GIFT';
        const ccModal = document.getElementById('ccModal');
        const ccRows = document.getElementById('ccModalRows');

        // Tells the editor which tab (and course) to return to when the user clicks Back.
        function ccFrom(courseKey) {
            return '&from=' + (ccIsLessons ? 'lessons' : 'quizzes') + '&open=' + encodeURIComponent(courseKey);
        }

        function closeCcModal() {
            ccModal.classList.remove('open');
            ccModal.hidden = true;
            document.body.style.overflow = '';
        }

        function openCcModal(courseKey) {
            const course = ccData[courseKey];
            if (!course) return;
            const skills = course.skills || [];
            document.getElementById('ccModalTitle').textContent = course.title;
            document.getElementById('ccModalSummary').textContent =
                (course.status === 'published' ? 'Published' : 'Draft') + ' · ' + skills.length + ' skill' + (skills.length === 1 ? '' : 's') +
                ' · ' + course.item_total + ' ' + (course.item_total === 1 ? ccUnitOne : ccUnitMany);

            ccRows.textContent = '';
            const emptyNote = document.getElementById('ccModalEmpty');
            emptyNote.style.display = skills.length ? 'none' : '';
            document.getElementById('ccModalAddSkills').href = 'manage_competencies.php?module_id=' + encodeURIComponent(courseKey);
            ccRows.closest('table').style.display = skills.length ? '' : 'none';

            skills.forEach(function (skill) {
                const tr = document.createElement('tr');

                const tdSkill = document.createElement('td');
                tdSkill.textContent = skill.title;

                const tdCount = document.createElement('td');
                if (skill.count === 0) {
                    const badge = document.createElement('span');
                    badge.className = 'badge badge-warning';
                    badge.textContent = '0';
                    tdCount.appendChild(badge);
                } else {
                    tdCount.textContent = skill.count;
                }

                const tdAction = document.createElement('td');
                tdAction.className = 'action-links';
                const link = document.createElement('a');
                if (!ccIsLessons && skill.lessons === 0) {
                    // A quiz needs at least one lesson first, so send the facilitator to the lessons instead.
                    link.href = 'manage_lessons.php?competency_id=' + encodeURIComponent(skill.competency_id) + ccFrom(courseKey);
                    link.textContent = 'Add a lesson first';
                } else {
                    link.href = ccManagePage + '?competency_id=' + encodeURIComponent(skill.competency_id) + ccFrom(courseKey);
                    link.textContent = ccManageLabel;
                }
                tdAction.appendChild(link);

                tr.appendChild(tdSkill);
                tr.appendChild(tdCount);
                tr.appendChild(tdAction);
                ccRows.appendChild(tr);
            });

            ccModal.hidden = false;
            ccModal.classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        document.querySelectorAll('.cc-course-row').forEach(function (row) {
            row.addEventListener('click', function () { openCcModal(row.dataset.courseKey); });
        });
        document.getElementById('ccModalClose').addEventListener('click', closeCcModal);
        ccModal.addEventListener('click', function (event) { if (event.target === ccModal) closeCcModal(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeCcModal(); });

        // Coming back from an editor: reopen the course the user was working on.
        (function () {
            const open = new URLSearchParams(window.location.search).get('open');
            if (open && ccData[open]) openCcModal(open);
        })();

        function filterCcCourses() {
            const query = document.getElementById('ccCourseSearch').value.trim().toLowerCase();
            let visible = 0;
            document.querySelectorAll('#ccCourseList .cc-course-item').forEach(function (item) {
                const match = item.dataset.courseTitle.includes(query);
                item.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            document.getElementById('ccCourseEmpty').style.display = visible === 0 ? '' : 'none';
        }
    </script>
<?php endif; ?>

<?php include '_footer.php'; ?>
</body>
</html>