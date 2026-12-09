<?php
require_once '../includes/auth_check.php';
require_role('admin');
require_once '../includes/db_connect.php';

// ======================================================================
// ORG-WIDE SUMMARY
// ======================================================================
$total_learners = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users WHERE role = 'learner'"))['total'];

$total_mastered_org = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

$total_in_progress_org = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'in_progress'"))['total'];

$not_started_count = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM users u
     WHERE u.role = 'learner'
       AND NOT EXISTS (SELECT 1 FROM learner_competency_progress lcp WHERE lcp.learner_id = u.user_id)"))['total'];

$total_certificates = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM certificates"))['total'];

$total_published_competencies = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     WHERE m.status = 'published'"))['total'];

// Overall completion = mastered skills / skills learners could actually master.
// "Could master" = every (enrolled learner, competency of that published course) pair.
$overall_possible = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM enrollments e
     JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
     JOIN competencies c ON c.module_id = m.module_id"))['total'];

$overall_mastered = (int) mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM enrollments e
     JOIN modules m ON m.module_id = e.module_id AND m.status = 'published'
     JOIN competencies c ON c.module_id = m.module_id
     JOIN learner_competency_progress lcp
          ON lcp.learner_id = e.learner_id AND lcp.competency_id = c.competency_id
         AND lcp.status = 'mastered'"))['total'];

$overall_rate = $overall_possible > 0
    ? round(($overall_mastered / $overall_possible) * 100)
    : 0;

// ======================================================================
// COURSE / COMPETENCY BREAKDOWN
// Aggregate, across every learner, how far each competency has been
// taken. This is the "where are people getting stuck" view.
// ======================================================================
$breakdown_rows = mysqli_query($conn,
    "SELECT m.module_id, m.title AS module_title, m.status AS module_status,
            c.competency_id, c.title AS competency_title, c.display_order,
            COUNT(DISTINCT e.learner_id) AS enrolled,
            COUNT(DISTINCT CASE WHEN lcp.status = 'mastered' THEN lcp.learner_id END) AS mastered,
            COUNT(DISTINCT CASE WHEN lcp.status = 'in_progress' THEN lcp.learner_id END) AS in_progress
     FROM modules m
     JOIN competencies c ON c.module_id = m.module_id
     LEFT JOIN enrollments e ON e.module_id = m.module_id
     LEFT JOIN learner_competency_progress lcp
            ON lcp.competency_id = c.competency_id AND lcp.learner_id = e.learner_id
     GROUP BY c.competency_id
     ORDER BY m.display_order ASC, m.created_at DESC, c.display_order ASC"
)->fetch_all(MYSQLI_ASSOC);

$courses = [];
foreach ($breakdown_rows as $row) {
    $mid = $row['module_id'];
    if (!isset($courses[$mid])) {
        $courses[$mid] = [
            'title' => $row['module_title'],
            'status' => $row['module_status'],
            'competencies' => [],
        ];
    }
    $courses[$mid]['competencies'][] = [
        'title' => $row['competency_title'],
        'enrolled' => (int) $row['enrolled'],
        'mastered' => (int) $row['mastered'],
        'in_progress' => (int) $row['in_progress'],
        'not_started' => max(0, (int) $row['enrolled'] - (int) $row['mastered'] - (int) $row['in_progress']),
    ];
}

// Roll up a quick summary per course (competency count + average mastery
// rate) so the collapsed accordion header is useful on its own, without
// having to open every course to see how it's doing.
foreach ($courses as $mid => &$course) {
    $comp_count = count($course['competencies']);
    $rate_sum = 0;
    foreach ($course['competencies'] as $comp) {
        $rate_sum += $comp['enrolled'] > 0 ? ($comp['mastered'] / $comp['enrolled']) * 100 : 0;
    }
    $course['competency_count'] = $comp_count;
    $course['avg_rate'] = $comp_count > 0 ? round($rate_sum / $comp_count) : 0;
}
unset($course);

// ======================================================================
// PER-LEARNER TABLE (search + course filter)
// ======================================================================
$q = trim($_GET['q'] ?? '');
$module_filter = isset($_GET['module_id']) ? (int) $_GET['module_id'] : 0;

$modules_list = mysqli_query($conn,
    "SELECT module_id, title FROM modules ORDER BY display_order ASC, created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

if ($module_filter > 0) {
    $list_denominator = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM competencies WHERE module_id = " . $module_filter))['total'];
} else {
    $list_denominator = $total_published_competencies;
}

$where = ["role = 'learner'"];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = "(full_name LIKE ? OR username LIKE ? OR community LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like]);
    $types .= 'sss';
}

$sql = "SELECT user_id, full_name, username, community, account_status
        FROM users
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (account_status = 'active') DESC, full_name ASC";

$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$learners = mysqli_stmt_get_result($stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

foreach ($learners as &$l) {
    $module_clause = $module_filter > 0 ? "AND c.module_id = " . $module_filter : "";

    $counts = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT
            SUM(CASE WHEN lcp.status = 'mastered' THEN 1 ELSE 0 END) AS mastered,
            SUM(CASE WHEN lcp.status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress
         FROM learner_competency_progress lcp
         JOIN competencies c ON lcp.competency_id = c.competency_id
         WHERE lcp.learner_id = " . (int) $l['user_id'] . " " . $module_clause
    ));

    $l['mastered'] = (int) ($counts['mastered'] ?? 0);
    $l['in_progress'] = (int) ($counts['in_progress'] ?? 0);
    $l['percent'] = $list_denominator > 0 ? round(($l['mastered'] / $list_denominator) * 100) : 0;
}
unset($l);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Progress Monitoring - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .progress-course-row { width:100%; display:flex; align-items:center; justify-content:space-between; gap:16px; padding:13px 14px; border:1px solid #e2e8f0; border-radius:8px; background:#fff; color:#0f172a; text-align:left; cursor:pointer; }
        .progress-course-row:hover, .progress-course-row:focus-visible { border-color:#7dd3fc; background:#f8fcff; outline:none; }
        .progress-course-row .accordion-meta { color:#64748b; }
        .progress-course-row .accordion-meta i { margin-left:8px; color:#1264a3; }
        .progress-course-modal { display:none; position:fixed; inset:0; z-index:1200; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.52); }
        .progress-course-modal.open { display:flex; }
        .progress-course-dialog { width:min(78vw,1120px); max-height:86vh; display:flex; flex-direction:column; overflow:hidden; background:#fff; border:1px solid #dbeafe; border-radius:10px; box-shadow:0 18px 45px rgba(15,23,42,.22); }
        .progress-course-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; padding:18px 22px 14px; border-bottom:1px solid #e2e8f0; }
        .progress-course-modal-head h3 { margin:0; color:#0f172a; font-size:18px; }
        .progress-course-modal-head p { margin:5px 0 0; color:#64748b; font-size:13px; }
        .progress-course-close { width:32px; height:32px; border:0; border-radius:6px; background:#f1f5f9; color:#475569; font-size:20px; line-height:1; cursor:pointer; }
        .progress-course-close:hover { background:#e2e8f0; color:#0f172a; }
        .progress-course-modal-body { overflow:auto; padding:18px 22px 22px; }
        .progress-course-summary { display:flex; gap:18px; margin-bottom:16px; color:#475569; font-size:14px; }
        .progress-course-summary strong { color:#1264a3; }
        .progress-course-modal .admin-table { width:100%; margin:0; table-layout:auto; }
        .progress-course-modal .admin-table th, .progress-course-modal .admin-table td { padding:13px 14px; }
        .progress-course-modal .admin-table th:first-child, .progress-course-modal .admin-table td:first-child { width:52%; }
        @media (max-width:800px) { .progress-course-dialog { width:min(96vw,760px); } }
        @media (max-width:600px) { .progress-course-row { align-items:flex-start; flex-direction:column; } .progress-course-summary { flex-direction:column; gap:6px; } }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>Progress Monitoring</h1>
        <p>See how learners are moving through every course, and where they're getting stuck.</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_learners; ?></span>
            <span class="stat-label">Learners</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_in_progress_org; ?></span>
            <span class="stat-label">Skills In Progress</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_mastered_org; ?></span>
            <span class="stat-label">Skills Mastered</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $not_started_count; ?></span>
            <span class="stat-label">Learners Not Started</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_certificates; ?></span>
            <span class="stat-label">Certificates Issued</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $overall_rate; ?>%</span>
            <span class="stat-label">Overall Completion</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
            <h2 style="margin:0;">Course Breakdown</h2>
            <?php if (count($courses) > 0): ?>
                <input type="text" id="courseBreakdownSearch" onkeyup="filterCourseBreakdown()"
                       class="panel-search-input" placeholder="Search courses&hellip;">
            <?php endif; ?>
        </div>
        <?php if (count($courses) === 0): ?>
            <p class="empty-note">No courses have been created yet.</p>
        <?php else: ?>
            <div id="courseBreakdownList" class="progress-course-list" style="display:grid;gap:8px;">
                <?php foreach ($courses as $mid => $course): ?>
                    <div class="course-breakdown-item" data-course-title="<?php echo htmlspecialchars(strtolower($course['title'])); ?>">
                        <button type="button" class="progress-course-row" data-course-id="<?php echo (int) $mid; ?>" aria-haspopup="dialog">
                            <span>
                                <strong><?php echo htmlspecialchars($course['title']); ?></strong>
                                <span class="badge badge-<?php echo $course['status']; ?>" style="margin-left:6px;">
                                    <?php echo ucfirst($course['status']); ?>
                                </span>
                            </span>
                            <span class="accordion-meta">
                                <?php echo $course['competency_count']; ?> competenc<?php echo $course['competency_count'] === 1 ? 'y' : 'ies'; ?>
                                &middot; <?php echo $course['avg_rate']; ?>% avg. mastery
                            </span>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
            <p id="courseBreakdownEmpty" class="empty-note" style="display:none;">No courses match your search.</p>
        <?php endif; ?>
    </div>

    <div class="progress-course-modal" id="progressCourseModal" role="dialog" aria-modal="true" aria-labelledby="progressCourseModalTitle" hidden>
        <div class="progress-course-dialog">
            <div class="progress-course-modal-head">
                <div><h3 id="progressCourseModalTitle"></h3><p id="progressCourseModalStatus"></p></div>
                <button type="button" class="progress-course-close" id="progressCourseModalClose" aria-label="Close">&times;</button>
            </div>
            <div class="progress-course-modal-body">
                <div class="progress-course-summary"><span><strong id="progressCourseCompetencyCount"></strong> competencies</span><span><strong id="progressCourseAverage"></strong> average mastery</span></div>
                <table class="admin-table"><thead><tr><th>Competency</th><th>Not Started</th><th>In Progress</th><th>Mastered</th><th>Mastery Rate</th></tr></thead><tbody id="progressCourseModalRows"></tbody></table>
            </div>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <form method="GET" action="progress_monitoring.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap;">
            <div style="flex:1; min-width:220px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Name, username, or community"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <div style="min-width:220px;">
                <label>Course</label>
                <select name="module_id">
                    <option value="0">All courses</option>
                    <?php foreach ($modules_list as $m): ?>
                        <option value="<?php echo $m['module_id']; ?>" <?php echo $module_filter === (int) $m['module_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($m['title']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Filter</button>
            <?php if ($q !== '' || $module_filter > 0): ?>
                <a href="progress_monitoring.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-panel">
        <h2>Learners (<?php echo count($learners); ?>)</h2>
        <?php if (count($learners) === 0): ?>
            <p class="empty-note">No learners match your search.</p>
        <?php elseif ($list_denominator === 0): ?>
            <p class="empty-note">No competencies to measure progress against yet for this filter.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Community</th>
                        <th>In Progress</th>
                        <th>Mastered</th>
                        <th>Completion</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($learners as $l): ?>
                    <tr>
                        <td class="learner-name-cell">
                            <strong><?php echo htmlspecialchars($l['full_name']); ?></strong>
                            <span><?php echo htmlspecialchars($l['username']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($l['community'] ?: '—'); ?></td>
                        <td><?php echo $l['in_progress']; ?></td>
                        <td><?php echo $l['mastered']; ?> / <?php echo $list_denominator; ?></td>
                        <td>
                            <div class="progress-bar-wrap">
                                <div class="progress-bar-track">
                                    <div class="progress-bar-fill" style="width:<?php echo $l['percent']; ?>%;"></div>
                                </div>
                                <span class="progress-bar-percent"><?php echo $l['percent']; ?>%</span>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?php echo $l['account_status'] === 'active' ? 'badge-published' : 'badge-suspended'; ?>">
                                <?php echo ucfirst($l['account_status']); ?>
                            </span>
                        </td>
                        <td class="action-links">
                            <a href="manage_users.php?view=<?php echo $l['user_id']; ?>">View Detail</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <script>
        const courseBreakdownData = <?php echo json_encode($courses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const progressCourseModal = document.getElementById('progressCourseModal');
        const progressCourseRows = document.getElementById('progressCourseModalRows');

        function closeProgressCourseModal() {
            progressCourseModal.classList.remove('open');
            progressCourseModal.hidden = true;
            document.body.style.overflow = '';
        }

        function openProgressCourseModal(moduleId) {
            const course = courseBreakdownData[moduleId];
            if (!course) return;
            document.getElementById('progressCourseModalTitle').textContent = course.title;
            document.getElementById('progressCourseModalStatus').textContent = course.status.charAt(0).toUpperCase() + course.status.slice(1);
            document.getElementById('progressCourseCompetencyCount').textContent = course.competency_count;
            document.getElementById('progressCourseAverage').textContent = course.avg_rate + '%';
            progressCourseRows.textContent = '';
            course.competencies.forEach(function (comp) {
                const rate = comp.enrolled > 0 ? Math.round((comp.mastered / comp.enrolled) * 100) : 0;
                const tr = document.createElement('tr');
                tr.innerHTML = '<td></td><td>' + comp.not_started + '</td><td>' + comp.in_progress + '</td><td>' + comp.mastered + '</td><td><div class="progress-bar-wrap"><div class="progress-bar-track"><div class="progress-bar-fill" style="width:' + rate + '%"></div></div><span class="progress-bar-percent">' + rate + '%</span></div></td>';
                tr.firstElementChild.textContent = comp.title;
                progressCourseRows.appendChild(tr);
            });
            progressCourseModal.hidden = false;
            progressCourseModal.classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        document.querySelectorAll('.progress-course-row').forEach(function (row) {
            row.addEventListener('click', function () { openProgressCourseModal(row.dataset.courseId); });
        });
        document.getElementById('progressCourseModalClose').addEventListener('click', closeProgressCourseModal);
        progressCourseModal.addEventListener('click', function (event) { if (event.target === progressCourseModal) closeProgressCourseModal(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeProgressCourseModal(); });

        function filterCourseBreakdown() {
            const query = document.getElementById('courseBreakdownSearch').value.trim().toLowerCase();
            const items = document.querySelectorAll('#courseBreakdownList .course-breakdown-item');
            let visibleCount = 0;
            items.forEach(function (item) {
                const matches = item.dataset.courseTitle.includes(query);
                item.style.display = matches ? '' : 'none';
                if (matches) visibleCount++;
            });
            document.getElementById('courseBreakdownEmpty').style.display = visibleCount === 0 ? 'block' : 'none';
        }
    </script>

<?php include '_footer.php'; ?>
</body>
</html>