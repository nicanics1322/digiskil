<?php
require_once '../includes/auth_check.php';
require_role('facilitator');
require_once '../includes/db_connect.php';

// ======================================================================
// PER-ASSESSMENT RESULTS
// One row per quiz: how many learners have passed it (mastered the
// competency it belongs to) vs are still attempting it.
// ======================================================================
$assessment_rows = mysqli_query($conn,
    "SELECT a.assessment_id, a.title AS assessment_title, a.passing_score, a.max_attempts,
            c.competency_id, c.title AS competency_title,
            m.module_id, m.title AS module_title, m.status AS module_status,
            (SELECT COUNT(*) FROM assessment_questions aq WHERE aq.assessment_id = a.assessment_id) AS question_count,
            -- Learners enrolled in this course (the group that can take the quiz)
            (SELECT COUNT(*) FROM enrollments e WHERE e.module_id = m.module_id) AS enrolled_count,
            -- Enrolled learners who passed (skill mastered)
            (SELECT COUNT(*) FROM enrollments e
               JOIN learner_competency_progress lcp
                 ON lcp.learner_id = e.learner_id AND lcp.competency_id = c.competency_id
                AND lcp.status = 'mastered'
              WHERE e.module_id = m.module_id) AS passed_count,
            -- Enrolled learners who really tried this quiz (has an attempt) but have not passed yet
            (SELECT COUNT(*) FROM enrollments e
              WHERE e.module_id = m.module_id
                AND EXISTS (SELECT 1 FROM assessment_attempts att
                             WHERE att.learner_id = e.learner_id AND att.assessment_id = a.assessment_id)
                AND NOT EXISTS (SELECT 1 FROM learner_competency_progress lcp
                                 WHERE lcp.learner_id = e.learner_id
                                   AND lcp.competency_id = c.competency_id
                                   AND lcp.status = 'mastered')) AS attempting_count
     FROM assessments a
     JOIN competencies c ON a.competency_id = c.competency_id
     JOIN modules m ON c.module_id = m.module_id
     ORDER BY m.title ASC, c.display_order ASC"
)->fetch_all(MYSQLI_ASSOC);

$total_assessments = count($assessment_rows);

// Overall pass rate = passes / chances to pass (one enrolled learner in a published course's quiz).
// Draft courses are left out so unfinished courses don't drag the rate down.
$overall_passed = 0;
$overall_possible = 0;
foreach ($assessment_rows as $ar) {
    if ($ar['module_status'] === 'published') {
        $overall_passed   += (int) $ar['passed_count'];
        $overall_possible += (int) $ar['enrolled_count'];
    }
}
$overall_pass_rate = $overall_possible > 0 ? round(($overall_passed / $overall_possible) * 100) : 0;

$total_mastered_org = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM learner_competency_progress WHERE status = 'mastered'"))['total'];

// Course certificates are stored in module_certificates (the old `certificates` table is never written).
$total_certificates = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM module_certificates"))['total'];

// Group the per-assessment rows by course, so the results table shows
// each course once (as a collapsible section) instead of repeating a
// long course name on every row.
$assessment_courses = [];
foreach ($assessment_rows as $a) {
    $key = $a['module_title'];
    if (!isset($assessment_courses[$key])) {
        $assessment_courses[$key] = ['module_title' => $key, 'assessments' => []];
    }
    $assessment_courses[$key]['assessments'][] = $a;
}

// ======================================================================
// SKILLS WITHOUT AN ASSESSMENT YET
// Operational alert: these competencies can't produce results because
// there's nothing to take.
// ======================================================================
$missing_assessments = mysqli_query($conn,
    "SELECT c.competency_id, c.title AS competency_title, m.title AS module_title
     FROM competencies c
     JOIN modules m ON c.module_id = m.module_id
     LEFT JOIN assessments a ON a.competency_id = c.competency_id
     WHERE a.assessment_id IS NULL
     ORDER BY m.title ASC, c.display_order ASC"
)->fetch_all(MYSQLI_ASSOC);

// Group these by course too, same reason as the results table above:
// one course name shown once instead of on every row.
$missing_by_course = [];
foreach ($missing_assessments as $m) {
    $key = $m['module_title'];
    if (!isset($missing_by_course[$key])) {
        $missing_by_course[$key] = ['module_title' => $key, 'skills' => []];
    }
    $missing_by_course[$key]['skills'][] = $m;
}

// ======================================================================
// CERTIFICATES LOG (search)
// The actual recorded pass results — one certificate per learner per
// competency they've mastered.
// ======================================================================
$q = trim($_GET['q'] ?? '');

$where = "1=1";
$params = [];
$types = '';
if ($q !== '') {
    $where = "(u.full_name LIKE ? OR m.title LIKE ? OR c.certificate_code LIKE ?)";
    $like = "%$q%";
    $params = [$like, $like, $like];
    $types = 'sss';
}

$cert_stmt = mysqli_prepare($conn,
    "SELECT c.certificate_code, c.issued_at, u.user_id, u.full_name, m.title AS module_title
     FROM module_certificates c
     JOIN users u ON c.learner_id = u.user_id
     JOIN modules m ON c.module_id = m.module_id
     WHERE $where
     ORDER BY c.issued_at DESC"
);
if ($types !== '') {
    mysqli_stmt_bind_param($cert_stmt, $types, ...$params);
}
mysqli_stmt_execute($cert_stmt);
$certificate_rows = mysqli_stmt_get_result($cert_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($cert_stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Assessment Results - DigiSkil</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css?v=assessment-results-layout-20260928">
    <style>
        .assessment-course-row { width:100%; display:flex; align-items:center; justify-content:space-between; gap:16px; padding:13px 14px; border:1px solid #e2e8f0; border-radius:8px; background:#fff; color:#0f172a; text-align:left; cursor:pointer; }
        .assessment-course-row:hover, .assessment-course-row:focus-visible { border-color:#7dd3fc; background:#f8fcff; outline:none; }
        .assessment-course-row .accordion-meta { color:#64748b; }
        .assessment-course-modal { display:none; position:fixed; inset:0; z-index:1200; align-items:center; justify-content:center; padding:20px; background:rgba(15,23,42,.52); }
        .assessment-course-modal.open { display:flex; }
        .assessment-course-dialog { width:min(78vw,1120px); max-height:86vh; display:flex; flex-direction:column; overflow:hidden; background:#fff; border:1px solid #dbeafe; border-radius:10px; box-shadow:0 18px 45px rgba(15,23,42,.22); }
        .assessment-course-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; padding:18px 22px 14px; border-bottom:1px solid #e2e8f0; }
        .assessment-course-modal-head h3 { margin:0; color:#0f172a; font-size:18px; }
        .assessment-course-modal-head p { margin:5px 0 0; color:#64748b; font-size:13px; }
        .assessment-course-close { width:32px; height:32px; border:0; border-radius:6px; background:#f1f5f9; color:#475569; font-size:20px; line-height:1; cursor:pointer; }
        .assessment-course-modal-body { overflow:auto; padding:18px 22px 22px; }
        .assessment-course-modal .admin-table { width:100%; margin:0; }
        .assessment-course-modal .admin-table th, .assessment-course-modal .admin-table td { padding:13px 14px; }
        @media (max-width:800px) { .assessment-course-dialog { width:min(96vw,760px); } }
        @media (max-width:600px) { .assessment-course-row { align-items:flex-start; flex-direction:column; } }
    </style>
</head>
<body>

<?php include '_sidebar.php'; ?>

    <div class="dashboard-header">
        <h1>Assessment Results</h1>
        <p>How learners are performing on each mastery quiz.</p>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_assessments; ?></span>
            <span class="stat-label">Assessments</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_mastered_org; ?></span>
            <span class="stat-label">Skills Mastered</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $total_certificates; ?></span>
            <span class="stat-label">Certificates Issued</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo $overall_pass_rate; ?>%</span>
            <span class="stat-label">Overall Pass Rate</span>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?php echo count($missing_assessments); ?></span>
            <span class="stat-label">Skills With No Quiz</span>
        </div>
    </div>

    <div class="dashboard-panel" style="margin-bottom:24px;">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:14px;">
            <h2 style="margin:0;">Results by Assessment</h2>
            <?php if ($total_assessments > 0): ?>
                <input type="text" id="assessmentCourseSearch" onkeyup="filterAssessmentCourses()"
                       class="panel-search-input" placeholder="Search course&hellip;">
            <?php endif; ?>
        </div>
        <?php if ($total_assessments === 0): ?>
            <p class="empty-note">No assessments have been created yet. Go to
                <a href="manage_quizzes.php">Quiz Management</a> to add one.</p>
        <?php else: ?>
            <div id="assessmentCourseList" class="assessment-course-list" style="display:grid;gap:8px;">
                <?php foreach ($assessment_courses as $course_title => $course):
                    $course_count = count($course['assessments']);
                    $course_passed   = array_sum(array_column($course['assessments'], 'passed_count'));
                    $course_enrolled = array_sum(array_column($course['assessments'], 'enrolled_count'));
                    $course_rate = $course_enrolled > 0 ? round(($course_passed / $course_enrolled) * 100) : 0;
                ?>
                <div class="assessment-course-item" data-course-title="<?php echo htmlspecialchars(strtolower($course_title)); ?>">
                    <button type="button" class="assessment-course-row" data-course-key="<?php echo htmlspecialchars($course_title, ENT_QUOTES); ?>" aria-haspopup="dialog">
                        <span><strong><?php echo htmlspecialchars($course_title); ?></strong></span>
                        <span class="accordion-meta">
                            <?php echo $course_count; ?> assessment<?php echo $course_count === 1 ? '' : 's'; ?>
                            &middot; <?php echo $course_rate; ?>% avg. pass rate
                        </span>
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
            <p id="assessmentCourseEmpty" class="empty-note" style="display:none;">No courses match your search.</p>
        <?php endif; ?>
    </div>

    <div class="assessment-course-modal" id="assessmentCourseModal" role="dialog" aria-modal="true" aria-labelledby="assessmentCourseModalTitle" hidden>
        <div class="assessment-course-dialog">
            <div class="assessment-course-modal-head"><div><h3 id="assessmentCourseModalTitle"></h3><p id="assessmentCourseModalSummary"></p></div><button type="button" class="assessment-course-close" id="assessmentCourseModalClose" aria-label="Close">&times;</button></div>
            <div class="assessment-course-modal-body">
                <table class="admin-table assessment-results-table"><thead><tr><th>Skill</th><th>Assessment</th><th>Questions</th><th>Passing Score</th><th>Enrolled</th><th>Passed</th><th>Attempting</th><th>Pass Rate</th><th>Actions</th></tr></thead><tbody id="assessmentCourseModalRows"></tbody></table>
            </div>
        </div>
    </div>

    <?php if (count($missing_assessments) > 0): ?>
    <div class="dashboard-panel" style="margin-bottom:24px;">
        <h2>Skills Without an Assessment Yet</h2>
        <?php foreach ($missing_by_course as $course_title => $course): ?>
        <div class="course-breakdown-block">
            <h3 class="course-breakdown-title"><?php echo htmlspecialchars($course_title); ?></h3>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Skill</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($course['skills'] as $m): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($m['competency_title']); ?></td>
                        <td class="action-links">
                            <a href="manage_quizzes.php?competency_id=<?php echo $m['competency_id']; ?>">Create Assessment</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="dashboard-panel">
        <h2>Certificates Issued (<?php echo count($certificate_rows); ?>)</h2>
        <form method="GET" action="assessment_results.php" class="stacked-form" style="display:flex; gap:12px; align-items:flex-end; flex-wrap:wrap; margin-bottom:18px;">
            <div style="flex:1; min-width:220px;">
                <label>Search</label>
                <input type="text" name="q" placeholder="Learner, course, or certificate code"
                       value="<?php echo htmlspecialchars($q); ?>">
            </div>
            <button type="submit">Filter</button>
            <?php if ($q !== ''): ?>
                <a href="assessment_results.php" class="cancel-link">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (count($certificate_rows) === 0): ?>
            <p class="empty-note">No certificates have been issued yet.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Learner</th>
                        <th>Course</th>
                        <th>Code</th>
                        <th>Issued</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($certificate_rows as $c): ?>
                    <tr>
                        <td><a href="learner_progress.php?view=<?php echo (int) $c['user_id']; ?>"><?php echo htmlspecialchars($c['full_name']); ?></a></td>
                        <td><?php echo htmlspecialchars($c['module_title']); ?></td>
                        <td><code><?php echo htmlspecialchars($c['certificate_code']); ?></code></td>
                        <td><?php echo date('M d, Y', strtotime($c['issued_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <script>
        const assessmentCourseData = <?php echo json_encode($assessment_courses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const assessmentCourseModal = document.getElementById('assessmentCourseModal');
        const assessmentCourseRows = document.getElementById('assessmentCourseModalRows');

        function closeAssessmentCourseModal() {
            assessmentCourseModal.classList.remove('open');
            assessmentCourseModal.hidden = true;
            document.body.style.overflow = '';
        }

        function openAssessmentCourseModal(courseKey) {
            const course = assessmentCourseData[courseKey];
            if (!course) return;
            const assessments = course.assessments || [];
            const passed = assessments.reduce(function (sum, item) { return sum + Number(item.passed_count || 0); }, 0);
            const enrolledTotal = assessments.reduce(function (sum, item) { return sum + Number(item.enrolled_count || 0); }, 0);
            const rate = enrolledTotal > 0 ? Math.round((passed / enrolledTotal) * 100) : 0;
            document.getElementById('assessmentCourseModalTitle').textContent = course.module_title;
            document.getElementById('assessmentCourseModalSummary').textContent = assessments.length + ' assessment' + (assessments.length === 1 ? '' : 's') + ' · ' + rate + '% average pass rate';
            assessmentCourseRows.textContent = '';
            assessments.forEach(function (item) {
                const itemEnrolled = Number(item.enrolled_count || 0);
                const itemRate = itemEnrolled > 0 ? Math.round((Number(item.passed_count || 0) / itemEnrolled) * 100) : 0;
                const tr = document.createElement('tr');
                tr.innerHTML = '<td></td><td></td><td class="col-numeric">' + item.question_count + '</td><td class="col-numeric">' + item.passing_score + '%</td><td class="col-numeric">' + itemEnrolled + '</td><td class="col-numeric">' + item.passed_count + '</td><td class="col-numeric">' + item.attempting_count + '</td><td><div class="progress-bar-wrap"><div class="progress-bar-track"><div class="progress-bar-fill" style="width:' + itemRate + '%"></div></div><span class="progress-bar-percent">' + itemRate + '%</span></div></td><td class="action-links"><a href="manage_quizzes.php?competency_id=' + encodeURIComponent(item.competency_id) + '">Manage</a></td>';
                tr.children[0].textContent = item.competency_title;
                tr.children[1].textContent = item.assessment_title;
                assessmentCourseRows.appendChild(tr);
            });
            assessmentCourseModal.hidden = false;
            assessmentCourseModal.classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        document.querySelectorAll('.assessment-course-row').forEach(function (row) {
            row.addEventListener('click', function () { openAssessmentCourseModal(row.dataset.courseKey); });
        });
        document.getElementById('assessmentCourseModalClose').addEventListener('click', closeAssessmentCourseModal);
        assessmentCourseModal.addEventListener('click', function (event) { if (event.target === assessmentCourseModal) closeAssessmentCourseModal(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeAssessmentCourseModal(); });

        function filterAssessmentCourses() {
            const query = document.getElementById('assessmentCourseSearch').value.trim().toLowerCase();
            const items = document.querySelectorAll('#assessmentCourseList .assessment-course-item');
            let visibleCount = 0;
            items.forEach(function (item) {
                const matches = item.dataset.courseTitle.includes(query);
                item.style.display = matches ? '' : 'none';
                if (matches) visibleCount++;
            });
            document.getElementById('assessmentCourseEmpty').style.display = visibleCount === 0 ? 'block' : 'none';
        }
    </script>

<?php include '_footer.php'; ?>
</body>
</html>